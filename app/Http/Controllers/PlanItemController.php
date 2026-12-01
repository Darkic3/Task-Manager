<?php

namespace App\Http\Controllers;

use App\Http\Requests\MovePlanItemRequest;
use App\Http\Requests\StorePlanItemRequest;
use App\Http\Requests\UpdatePlanItemRequest;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Project;
use App\Models\Task;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanItemController extends Controller
{
    /**
     * Server-side task search for the allocation picker.
     * Only the user's own open tasks in active projects, max 20 rows.
     */
    public function searchTasks(Request $request)
    {
        $user = Auth::user();
        $q = trim((string) $request->input('q', ''));

        $query = Task::where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->where(function ($w) use ($user) {
                $w->whereNull('project_id')
                    ->orWhereIn('project_id', Project::activeIdsForUser($user->id));
            })
            ->with('project:id,name');

        if ($q !== '') {
            $query->where('title', 'like', "%{$q}%");
        }

        $tasks = $query->orderByDesc('id')->limit(20)->get();

        return response()->json([
            'ok' => true,
            'tasks' => $tasks->map(fn (Task $t) => [
                'id' => $t->id,
                'title' => $t->title,
                'project' => $t->project?->name,
                'priority' => $t->priority,
                'status' => $t->status,
                'due_date' => $t->due_date?->toDateString(),
            ])->values(),
        ]);
    }

    public function store(StorePlanItemRequest $request)
    {
        $user = Auth::user();
        $data = $request->validated();

        $plan = WeeklyPlan::firstOrCreate(
            [
                'user_id' => $user->id,
                'week_start' => WeeklyPlan::weekStartFor($data['week_start'])->toDateString(),
            ],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );

        $date = Carbon::parse($data['date'])->toDateString();
        abort_unless($plan->contains($date), 422, __('The date is outside the selected week.'));

        $item = $plan->items()->create([
            'user_id' => $user->id,
            'task_id' => $data['task_id'] ?? null,
            'title' => isset($data['title']) ? trim($data['title']) ?: null : null,
            'date' => $date,
            'period' => $data['period'] ?? null,
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'day_zone_id' => $data['day_zone_id'] ?? null,
            'workout_day_id' => $data['workout_day_id'] ?? null,
            'expected_minutes' => $data['expected_minutes'] ?? null,
            'expected_quantity' => $data['expected_quantity'] ?? null,
            'quantity_unit' => isset($data['quantity_unit']) ? trim($data['quantity_unit']) ?: null : null,
            'sort_order' => $this->nextSortOrder($plan->id, $date, $data['period'] ?? null),
        ]);

        $item->load(['task:id,title,project_id,status', 'task.project:id,name']);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'item' => $this->serialize($item),
                'html' => view('plans.week._item', ['item' => $item])->render(),
            ], 201);
        }

        return redirect()
            ->route('plans.week.index', ['weekStart' => $plan->week_start->toDateString()])
            ->with('success', __('Activity allocated.'));
    }

    public function update(UpdatePlanItemRequest $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        $data = $request->validated();

        $date = Carbon::parse($data['date'])->toDateString();
        $period = $data['period'] ?? null;
        $dateChanged = $date !== $item->date->toDateString();
        $periodChanged = $period !== $item->period;

        DB::transaction(function () use ($item, $data, $date, $period, $dateChanged, $periodChanged) {
            if ($dateChanged || $periodChanged) {
                // Moving across weeks re-homes the item (transactional).
                $targetWeek = WeeklyPlan::weekStartFor($date)->toDateString();
                $targetPlan = $item->weekly_plan_id;
                if ($targetWeek !== $item->plan->week_start->toDateString()) {
                    $targetPlan = WeeklyPlan::firstOrCreate(
                        ['user_id' => $item->user_id, 'week_start' => $targetWeek],
                        ['status' => WeeklyPlan::STATUS_DRAFT]
                    )->id;
                }

                $item->moves()->create([
                    'from_date' => $item->date->toDateString(),
                    'to_date' => $date,
                    'from_period' => $item->period,
                    'to_period' => $period,
                    'move_type' => PlanMove::TYPE_MOVE,
                ]);

                $item->weekly_plan_id = $targetPlan;
                $item->date = $date;
                $item->period = $period;
                $item->sort_order = $this->nextSortOrder($targetPlan, $date, $period, $item->id);
            }

            $item->task_id = $data['task_id'] ?? null;
            $item->title = isset($data['title']) ? trim($data['title']) ?: null : null;
            $item->start_time = $data['start_time'] ?? null;
            $item->end_time = $data['end_time'] ?? null;
            $item->day_zone_id = $data['day_zone_id'] ?? null;
            $item->workout_day_id = $data['workout_day_id'] ?? null;
            $item->expected_minutes = $data['expected_minutes'] ?? null;
            $item->expected_quantity = $data['expected_quantity'] ?? null;
            $item->quantity_unit = isset($data['quantity_unit']) ? trim($data['quantity_unit']) ?: null : null;
            $item->save();
        });

        $item->refresh()->load(['task:id,title,project_id,status', 'task.project:id,name']);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'item' => $this->serialize($item),
                'html' => view('plans.week._item', ['item' => $item])->render(),
                'weekStart' => $item->plan->week_start->toDateString(),
                'moved' => $dateChanged || $periodChanged,
            ]);
        }

        return redirect()
            ->route('plans.week.index', ['weekStart' => $item->plan->week_start->toDateString()])
            ->with('success', __('Allocation updated.'));
    }

    /**
     * Move an item to another date/period (drag & drop or date picker).
     * No-op moves (same date and period) create no history.
     */
    public function move(MovePlanItemRequest $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        $data = $request->validated();

        $date = Carbon::parse($data['date'])->toDateString();
        $period = $data['period'] ?? null;

        if ($date === $item->date->toDateString() && $period === $item->period) {
            return response()->json(['ok' => true, 'moved' => false]);
        }

        $move = null;
        $targetPlanId = $item->weekly_plan_id;
        $sourcePlanId = $item->weekly_plan_id;

        DB::transaction(function () use ($item, $date, $period, $data, &$move, &$targetPlanId) {
            $targetWeek = WeeklyPlan::weekStartFor($date)->toDateString();
            if ($targetWeek !== $item->plan->week_start->toDateString()) {
                $targetPlanId = WeeklyPlan::firstOrCreate(
                    ['user_id' => $item->user_id, 'week_start' => $targetWeek],
                    ['status' => WeeklyPlan::STATUS_DRAFT]
                )->id;
            }

            $move = $item->moves()->create([
                'from_date' => $item->date->toDateString(),
                'to_date' => $date,
                'from_period' => $item->period,
                'to_period' => $period,
                'move_type' => $data['move_type'] ?? PlanMove::TYPE_MOVE,
                'reason' => $data['reason'] ?? null,
            ]);

            $item->update([
                'weekly_plan_id' => $targetPlanId,
                'date' => $date,
                'period' => $period,
                'sort_order' => $this->nextSortOrder($targetPlanId, $date, $period, $item->id),
            ]);
        });

        $item->refresh();

        return response()->json([
            'ok' => true,
            'moved' => true,
            'cross_week' => $targetPlanId !== $sourcePlanId,
            'weekStart' => $item->plan->week_start->toDateString(),
            'date' => $item->date->toDateString(),
            'period' => $item->period,
            'move_id' => $move?->id,
        ]);
    }

    /**
     * Persist drag & drop order inside one date+period group.
     * Reordering never touches the task and creates no move history.
     */
    public function reorder(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.id' => 'required|integer',
            'items.*.sort_order' => 'required|integer|min:0|max:99999',
        ]);

        $items = PlanItem::forUser(Auth::id())
            ->whereIn('id', collect($data['items'])->pluck('id'))
            ->get()->keyBy('id');

        if ($items->isEmpty()) {
            return response()->json(['ok' => false], 422);
        }

        // All reordered items must already share one date+period group.
        $dates = $items->map(fn ($i) => $i->date->toDateString())->unique();
        $periods = $items->map(fn ($i) => (string) ($i->period ?? ''))->unique();
        abort_if($dates->count() > 1 || $periods->count() > 1, 422, __('Reordering is only allowed within one day and period.'));

        $updated = 0;
        foreach ($data['items'] as $row) {
            $item = $items->get($row['id']);
            if (! $item) {
                continue;
            }
            $item->sort_order = $row['sort_order'];
            $item->save();
            $updated++;
        }

        return response()->json(['ok' => true, 'updated' => $updated]);
    }

    public function destroy(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        $week = $item->plan->week_start->toDateString();
        // Deleting an allocation never deletes the task (FK is nullOnDelete
        // in the other direction). Linked time entries and day logs survive
        // too — their plan_item_id is nulled, preserving the actuals.
        $item->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()
            ->route('plans.week.index', ['weekStart' => $week])
            ->with('success', __('Allocation removed.'));
    }

    /**
     * Append-only movement history of one item, newest last.
     */
    public function history(PlanItem $item)
    {
        $this->authorizeItem($item);

        return response()->json([
            'ok' => true,
            'moves' => $item->moves()->orderBy('id')->get()->map(fn (PlanMove $m) => [
                'id' => $m->id,
                'from_date' => $m->from_date?->toDateString(),
                'to_date' => $m->to_date?->toDateString(),
                'from_period' => $m->from_period,
                'to_period' => $m->to_period,
                'move_type' => $m->move_type,
                'reason' => $m->reason,
                'at' => $m->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    private function authorizeItem(PlanItem $item): void
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if($item->plan === null || $item->plan->user_id !== Auth::id(), 403);
    }

    private function nextSortOrder(int $planId, string $date, ?string $period, ?int $exceptId = null): int
    {
        $query = PlanItem::where('weekly_plan_id', $planId)
            ->whereDate('date', $date);

        if ($period === null) {
            $query->whereNull('period');
        } else {
            $query->where('period', $period);
        }

        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        return (int) ($query->max('sort_order') ?? -1) + 1;
    }

    private function serialize(PlanItem $item): array
    {
        return [
            'id' => $item->id,
            'title' => $item->task?->title ?? $item->title,
            'task_id' => $item->task_id,
            'project' => $item->task?->project?->name,
            'task_status' => $item->task?->status,
            'date' => $item->date->toDateString(),
            'period' => $item->period,
            'expected_minutes' => $item->expected_minutes,
            'expected_quantity' => $item->expected_quantity !== null ? (float) $item->expected_quantity : null,
            'quantity_unit' => $item->quantity_unit,
            'decision_status' => $item->decision_status,
        ];
    }
}
