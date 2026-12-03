<?php

namespace App\Http\Controllers;

use App\Http\Requests\SplitTaskRequest;
use App\Models\PlanItem;
use App\Models\Task;
use App\Models\WeeklyPlan;
use App\Services\Study\StudySpeedService;
use App\Services\Study\TaskPlanStatsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PlanTaskSplitController extends Controller
{
    public function create(Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);
        $stats = TaskPlanStatsService::forTask(Auth::user(), $task);
        $speed = StudySpeedService::forTask(Auth::user(), $task, 'reading');

        return view('plans.tasks.split', compact('task', 'stats', 'speed'));
    }

    /** JSON preview: speed + suggested distribution (no writes). */
    public function preview(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);
        $data = $request->validate([
            'mode' => 'required|in:parts_count,pages_per_part,minutes_per_part,custom_percents',
            'parts_count' => 'nullable|integer|min:1|max:50',
            'pages_per_part' => 'nullable|numeric|min:0.5|max:9999',
            'minutes_per_part' => 'nullable|integer|min:1|max:10080',
            'custom_percents' => 'nullable|array|min:1|max:50',
            'custom_percents.*' => 'numeric|min:0.1|max:100',
            'speed_pages_per_hour' => 'nullable|numeric|min:0.1|max:1000',
            'activity_type' => 'nullable|in:reading,review,test_analysis,memorization',
        ]);

        $speed = StudySpeedService::forTask(Auth::user(), $task, $data['activity_type'] ?? 'reading');
        $effective = $data['speed_pages_per_hour'] ?? $speed['pages_per_hour'];

        $stats = TaskPlanStatsService::forTask(Auth::user(), $task);
        $planned = $stats['planned_pages'];

        $mode = $data['mode'];
        $quantities = $this->distribute($planned ?? 0.0, $mode, $data, $effective);

        $parts = [];
        foreach ($quantities as $i => $q) {
            $minutes = ($effective && $effective > 0) ? (int) round($q / $effective * 60) : null;
            $parts[] = ['index' => $i + 1, 'pages' => $q, 'expected_minutes' => $minutes];
        }

        return response()->json([
            'ok' => true,
            'speed' => $speed,
            'stats' => $stats,
            'effective_speed' => $effective,
            'parts' => $parts,
        ]);
    }

    public function store(SplitTaskRequest $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        // Double-click guard: same idempotency key returns the first result.
        $key = $request->input('idempotency_key');
        $cacheKey = $key ? 'split:'.$task->user_id.':'.$task->id.':'.$key : null;
        if ($cacheKey && Cache::has($cacheKey)) {
            return response()->json(Cache::get($cacheKey), 200);
        }

        $data = $request->validated();
        $user = Auth::user();

        $speed = StudySpeedService::forTask($user, $task, 'reading');
        $effective = $data['speed_pages_per_hour'] ?? $speed['pages_per_hour'];

        $stats = TaskPlanStatsService::forTask($user, $task);

        // Parent-children guard: task already has children AND has direct
        // study sessions or direct plan items → refuse (would break the
        // no-direct-on-parent rule / double counting).
        $task->loadMissing('children');
        if ($task->children->isNotEmpty()) {
            $hasDirectSessions = \App\Models\TimeEntry::where('task_id', $task->id)
                ->where('status', \App\Models\TimeEntry::STATUS_STOPPED)
                ->where('is_study', true)->exists();
            $hasDirectItems = PlanItem::where('user_id', $user->id)
                ->where('task_id', $task->id)
                ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
                ->exists();
            if (($hasDirectSessions || $hasDirectItems) && empty($data['make_subtasks'])) {
                return response()->json([
                    'ok' => false,
                    'message' => __('This task has subtasks and direct sessions/allocations. Enable “make subtasks” or split a leaf subtask instead.'),
                ], 422);
            }
            if (! empty($data['make_subtasks'])) {
                // With make_subtasks on a parent that already has children AND
                // direct rows, still refuse: re-homing direct rows is ambiguous.
                if ($hasDirectSessions || $hasDirectItems) {
                    return response()->json([
                        'ok' => false,
                        'message' => __('This parent has direct sessions/allocations; move them to a subtask first.'),
                    ], 422);
                }
            }
        }

        // Resolve total pages: existing planned, else from input/parts sum.
        $partsInput = $data['parts'];
        $partsSum = round(array_sum(array_map(fn ($p) => (float) ($p['expected_quantity'] ?? 0), $partsInput)), 1);
        $planned = $stats['planned_pages'];
        if (! empty($data['set_planned_pages']) && isset($data['planned_pages'])) {
            $planned = round(max(0.0, (float) $data['planned_pages']), 1);
        } elseif ($planned === null) {
            $planned = $partsSum > 0 ? $partsSum : null;
            if ($planned === null) {
                return response()->json(['ok' => false, 'message' => __('Set the total pages first.')], 422);
            }
        }

        // Normalize quantities to sum exactly to planned (remainder to last part).
        $n = count($partsInput);
        $quantities = array_map(fn ($p) => (float) ($p['expected_quantity'] ?? 0), $partsInput);
        if (array_sum($quantities) <= 0) {
            // Derive from mode when client sent no quantities.
            $quantities = $this->distribute($planned, $data['mode'], $data, $effective);
            $n = count($quantities);
            // Rebuild parts rows to match derived count if needed.
            if (count($partsInput) !== $n) {
                return response()->json(['ok' => false, 'message' => __('Parts rows do not match the requested split.')], 422);
            }
        } else {
            $quantities = $this->snapToTotal($quantities, $planned);
        }

        $result = DB::transaction(function () use ($user, $task, $data, $partsInput, $quantities, $effective, $planned) {
            if (! empty($data['set_planned_pages']) && isset($data['planned_pages'])) {
                $task->planned_pages = $planned;
                $task->save();
            } elseif ($task->planned_pages === null && $planned !== null) {
                // Optional auto-set when task had no target: keep NULL unless
                // explicitly asked? Spec allows setting from input — only when asked.
            }

            $createdSubtasks = [];
            $targetTaskIds = [];
            if (! empty($data['make_subtasks'])) {
                $titles = $data['subtask_titles'] ?? [];
                foreach ($quantities as $i => $q) {
                    $sub = Task::create([
                        'user_id' => $user->id,
                        'project_id' => $task->project_id,
                        'parent_id' => $task->id,
                        'title' => trim($titles[$i] ?? '') !== '' ? trim($titles[$i]) : ($task->title.' · '.($i + 1).'/'.count($quantities)),
                        'priority' => $task->priority ?? 'medium',
                        'status' => 'to_do',
                        'planned_pages' => $q,
                        'sort_order' => $i,
                    ]);
                    $createdSubtasks[] = $sub;
                    $targetTaskIds[] = $sub->id;
                }
            } else {
                $targetTaskIds = array_fill(0, count($quantities), $task->id);
            }

            // Resolve weekly plans once per week_start (avoids duplicate
            // firstOrCreate inserts inside one transaction).
            $plansByWeek = [];
            $planFor = function (string $date) use ($user, &$plansByWeek) {
                $weekStart = WeeklyPlan::weekStartFor($date)->toDateString();
                if (! isset($plansByWeek[$weekStart])) {
                    $plansByWeek[$weekStart] = WeeklyPlan::firstOrCreate(
                        ['user_id' => $user->id, 'week_start' => $weekStart],
                        ['status' => WeeklyPlan::STATUS_DRAFT]
                    );
                }

                return $plansByWeek[$weekStart];
            };

            $items = [];
            foreach ($partsInput as $i => $row) {
                $date = \Carbon\Carbon::parse($row['date'])->toDateString();
                $plan = $planFor($date);
                abort_unless($plan->contains($date), 422, __('The date is outside the selected week.'));
                $pages = $quantities[$i] ?? 0.0;
                $minutes = $row['expected_minutes'] ?? null;
                if ($minutes === null && $effective && $effective > 0 && $pages > 0) {
                    $minutes = (int) max(1, round($pages / $effective * 60));
                }
                $items[] = $plan->items()->create([
                    'user_id' => $user->id,
                    'task_id' => $targetTaskIds[$i],
                    'date' => $date,
                    'day_zone_id' => $row['day_zone_id'] ?? null,
                    'start_time' => $row['start_time'] ?? null,
                    'expected_minutes' => $minutes,
                    'expected_quantity' => round($pages, 1),
                    'quantity_unit' => 'page',
                    'sort_order' => 0,
                ]);
            }

            return [
                'items' => $items,
                'subtasks' => $createdSubtasks,
                'quantities' => $quantities,
            ];
        });

        $payload = [
            'ok' => true,
            'planned_pages' => $planned,
            'items' => collect($result['items'])->map(fn ($it) => [
                'id' => $it->id, 'task_id' => $it->task_id, 'date' => $it->date->toDateString(),
                'expected_quantity' => (float) $it->expected_quantity, 'quantity_unit' => $it->quantity_unit,
                'expected_minutes' => $it->expected_minutes, 'week_start' => $it->plan?->week_start?->toDateString(),
            ])->values(),
            'subtasks' => collect($result['subtasks'])->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'planned_pages' => (float) $t->planned_pages])->values(),
            'speed' => ['pages_per_hour' => $effective, 'source' => $speed['source'], 'confidence' => $speed['confidence']],
        ];
        if ($cacheKey) {
            Cache::put($cacheKey, $payload, now()->addMinutes(10));
        }

        return response()->json($payload, 201);
    }

    /** @return array<int, float> */
    private function distribute(float $planned, string $mode, array $data, mixed $effective): array
    {
        if ($planned <= 0) {
            return [];
        }
        if ($mode === 'parts_count') {
            $n = max(1, (int) ($data['parts_count'] ?? 1));
            $base = floor($planned * 10 / $n) / 10;
            $out = array_fill(0, $n, $base);

            return $this->snapToTotal($out, $planned);
        }
        if ($mode === 'pages_per_part') {
            $ppp = max(0.5, (float) ($data['pages_per_part'] ?? $planned));
            $n = (int) max(1, (int) ceil($planned / $ppp));
            $out = array_fill(0, $n, $ppp);

            return $this->snapToTotal($out, $planned);
        }
        if ($mode === 'minutes_per_part') {
            $est = StudySpeedService::estimateParts($planned, (int) ($data['minutes_per_part'] ?? 30), $effective ? (float) $effective : null);
            $n = max(1, $est['parts']);
            $base = floor($planned * 10 / $n) / 10;
            $out = array_fill(0, $n, $base);

            return $this->snapToTotal($out, $planned);
        }
        // custom_percents
        $pcts = array_map('floatval', $data['custom_percents'] ?? []);
        $out = array_map(fn ($p) => round($planned * $p / 100, 1), $pcts);

        return $this->snapToTotal($out, $planned);
    }

    /** @param  array<int, float>  $parts */
    private function snapToTotal(array $parts, float $total): array
    {
        $parts = array_values(array_map(fn ($v) => round(max(0.0, (float) $v), 1), $parts));
        $sum = round(array_sum($parts), 1);
        $diff = round($total - $sum, 1);
        if ($parts !== [] && abs($diff) > 0.0001) {
            $parts[count($parts) - 1] = round($parts[count($parts) - 1] + $diff, 1);
        }

        return $parts;
    }
}
