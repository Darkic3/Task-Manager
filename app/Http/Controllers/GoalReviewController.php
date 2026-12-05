<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use App\Models\GoalReview;
use App\Models\GoalWeekTarget;
use App\Models\PlanItem;
use App\Models\Task;
use App\Models\WeeklyPlan;
use App\Services\Goals\GoalMetricsService;
use App\Services\Goals\GoalPlanMetricsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GoalReviewController extends Controller
{
    public function show(?string $weekStart = null)
    {
        $user = Auth::user();
        $goal = Goal::forUser($user->id)->active()->first()
            ?? Goal::forUser($user->id)->latest('id')->first();
        abort_if(! $goal, 404, __('No goal yet.'));

        try {
            $week = $weekStart === null
                ? WeeklyPlan::weekStartFor(today()->subWeek())
                : WeeklyPlan::weekStartFor($weekStart);
        } catch (\Throwable $e) {
            return redirect()->route('goals.review.show');
        }

        $metrics = GoalMetricsService::week($user, $goal, $week);
        $target = GoalWeekTarget::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereDate('week_start', $week->toDateString())
            ->first();
        $review = GoalReview::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereDate('week_start', $week->toDateString())
            ->first();

        $nextWeek = $week->copy()->addDays(7);
        $nextTarget = GoalWeekTarget::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereDate('week_start', $nextWeek->toDateString())
            ->first(['levels']);

        // Best day + carried items + leaks.
        $best = collect($metrics['daily'])->sortByDesc('minutes')->first();
        $carried = PlanItem::forUser($user->id)
            ->whereBetween('date', [$week->toDateString(), $week->copy()->addDays(6)->toDateString()])
            ->withCount('moves')
            ->with(['task:id,title'])
            ->get()
            ->filter(fn ($i) => ((int) ($i->moves_count ?? 0)) >= 3)
            ->map(fn ($i) => ['title' => $i->task?->title ?? $i->title ?? ('#'.$i->id), 'moves' => (int) $i->moves_count])
            ->values();
        $leaks = \App\Models\DayLog::where('user_id', $user->id)
            ->where('goal_class', 'leak')
            ->whereBetween('date', [$week->toDateString(), $week->copy()->addDays(6)->toDateString()])
            ->get(['title', 'duration_seconds', 'amount', 'amount_unit'])
            ->groupBy(fn ($l) => \App\Models\DayLog::normalizedTitle($l->title))
            ->map(function ($g) {
                $mins = (int) floor(((int) $g->sum('duration_seconds')) / 60);
                foreach ($g as $l) {
                    if ($l->amount !== null && in_array($l->amount_unit, ['minute', 'hour'], true)) {
                        $mins += $l->amount_unit === 'hour' ? (int) round((float) $l->amount * 60) : (int) round((float) $l->amount);
                    }
                }

                return ['title' => $g->first()->title, 'minutes' => $mins];
            })
            ->sortByDesc('minutes')->take(5)->values();

        // B7.7: per-project summary + planned-but-undone sections.
        $planned = GoalPlanMetricsService::week($user, $goal, $week);
        $projectRows = \App\Services\Goals\GoalWeekCardService::projectRows($user, $goal, $week, $metrics, $planned);
        $undone = $this->undoneSections($user, $goal, $week);

        return view('goals.review', [
            'goal' => $goal,
            'week' => $week,
            'weekEnd' => $week->copy()->addDays(6),
            'prevWeek' => $week->copy()->subDays(7),
            'nextWeek' => $nextWeek,
            'metrics' => $metrics,
            'planned' => $planned,
            'levels' => $target?->levels ?? [],
            'review' => $review,
            'best' => $best,
            'carried' => $carried,
            'leaks' => $leaks,
            'nextLevels' => $nextTarget?->levels ?? [],
            'projectRows' => $projectRows,
            'undone' => $undone,
        ]);
    }

    /**
     * Planned-but-undone sections in the reviewed week: allocations whose
     * task (inside the goal subtree) is still not completed, with the
     * task's study totals from one batched stats call (fixed queries).
     *
     * @return array<int, array{title:string, date:string, expected:float, unit:?string, task_status:string, done:float}>
     */
    private function undoneSections($user, Goal $goal, Carbon $week): array
    {
        if ($goal->project_id === null) {
            return [];
        }
        $pids = array_merge([(int) $goal->project_id], self::descendantsOf($user->id, (int) $goal->project_id));
        $taskIds = Task::where('user_id', $user->id)->whereIn('project_id', $pids)->pluck('id')->map(fn ($v) => (int) $v)->all();
        if ($taskIds === []) {
            return [];
        }
        $items = PlanItem::forUser($user->id)
            ->whereIn('task_id', $taskIds)
            ->whereBetween('date', [$week->toDateString(), $week->copy()->addDays(6)->toDateString()])
            ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
            ->with(['task:id,title,status'])
            ->orderBy('date')->orderBy('id')
            ->get();
        $open = $items->filter(fn ($i) => ($i->task?->status ?? '') !== 'completed')->values();
        if ($open->isEmpty()) {
            return [];
        }
        $stats = \App\Services\Study\TaskPlanStatsService::forTasks($user, $open->map(fn ($i) => (int) $i->task_id)->unique()->values()->all());
        $rows = [];
        foreach ($open as $it) {
            $st = $stats[(int) $it->task_id] ?? null;
            $rows[] = [
                'title' => $it->task?->title ?? $it->title ?? ('#'.$it->id),
                'date' => $it->date->toDateString(),
                'expected' => $it->expected_quantity !== null ? round((float) $it->expected_quantity, 1) : 0.0,
                'unit' => $it->quantity_unit,
                'task_status' => $it->task?->status ?? '',
                'done' => round((float) ($st['done_pages'] ?? 0.0), 1),
            ];
        }

        return array_slice($rows, 0, 30);
    }

    /** @return array<int> */
    private static function descendantsOf(int $userId, int $root): array
    {
        $childrenOf = [];
        foreach (\App\Models\Project::where('user_id', $userId)->get(['id', 'parent_id']) as $p) {
            if ($p->parent_id !== null) {
                $childrenOf[(int) $p->parent_id][] = (int) $p->id;
            }
        }
        $ids = [];
        $stack = [$root];
        $guard = 0;
        while ($stack !== [] && $guard++ < 1000) {
            $cur = array_pop($stack);
            foreach ($childrenOf[$cur] ?? [] as $ch) {
                if (! in_array($ch, $ids, true)) {
                    $ids[] = $ch;
                    $stack[] = $ch;
                }
            }
        }

        return $ids;
    }

    public function store(Request $request, string $weekStart)
    {
        $user = Auth::user();
        $goal = Goal::forUser($user->id)->active()->first()
            ?? Goal::forUser($user->id)->latest('id')->first();
        abort_if(! $goal, 404);
        abort_if($goal->user_id !== $user->id, 403);
        try {
            $week = WeeklyPlan::weekStartFor($weekStart);
        } catch (\Throwable $e) {
            abort(422, __('Invalid week.'));
        }

        $data = $request->validate([
            'what_worked' => 'nullable|string|max:2000',
            'what_didnt' => 'nullable|string|max:2000',
            'next_focus' => 'nullable|string|max:2000',
        ]);

        $review = GoalReview::updateOrCreate(
            ['goal_id' => $goal->id, 'week_start' => $week->toDateString()],
            array_merge(['user_id' => $user->id], $data)
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'id' => $review->id, 'updated_at' => $review->updated_at?->toIso8601String()]);
        }

        return back()->with('success', __('Review saved.'));
    }
}
