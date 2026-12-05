<?php

namespace App\Http\Controllers;

use App\Http\Requests\MovePlanItemRequest;
use App\Http\Requests\StorePlanItemRequest;
use App\Http\Requests\UpdatePlanItemRequest;
use App\Models\PlanItem;
use App\Models\DayZone;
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

        $this->forgetGoalWeekCard($user, $data['week_start']);

        $goalShares = null;
        if ($activeGoal = \App\Models\Goal::forUser($user->id)->active()->first()) {
            $goalShares = \App\Services\Goals\GoalShareService::forWeek($user, $activeGoal, \App\Models\WeeklyPlan::weekStartFor($data['date']));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'item' => $this->serialize($item),
                'html' => view('plans.week._item', ['item' => $item, 'goalShares' => $goalShares])->render(),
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
        $oldWeek = WeeklyPlan::weekStartFor($item->date);

        DB::transaction(function () use ($request, $item, $data, $date, $period, $dateChanged, $periodChanged) {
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
            // Partial-update semantics: fields the client did not send keep
            // their values (the week modal has no zone/time inputs for every
            // row — resaving must not wipe the clock or detach workouts).
            // An explicit null still clears (exists() is true for nulls).
            if ($request->exists('start_time')) {
                $item->start_time = $data['start_time'] ?? null;
            }
            if ($request->exists('end_time')) {
                $item->end_time = $data['end_time'] ?? null;
            }
            if ($request->exists('day_zone_id')) {
                $item->day_zone_id = $data['day_zone_id'] ?? null;
            } elseif ($periodChanged && $period !== null) {
                // Period edited without a zone: mirror it so day and week
                // views keep agreeing (same rule as move()).
                if ($mirrorZone = $this->mirrorZoneForPeriod($item->user_id, $period, $date)) {
                    $item->day_zone_id = $mirrorZone->id;
                }
            }
            if ($request->exists('workout_day_id')) {
                $item->workout_day_id = $data['workout_day_id'] ?? null;
            }
            $item->expected_minutes = $data['expected_minutes'] ?? null;
            $item->expected_quantity = $data['expected_quantity'] ?? null;
            $item->quantity_unit = isset($data['quantity_unit']) ? trim($data['quantity_unit']) ?: null : null;
            $item->save();
        });

        $item->refresh()->load(['task:id,title,project_id,status', 'task.project:id,name']);
        $this->forgetGoalWeekCard(Auth::user(), $oldWeek);
        try {
            $this->forgetGoalWeekCard(Auth::user(), Carbon::parse($data['date']));
        } catch (\Throwable $e) {
        }

        $goalShares = null;
        if ($activeGoal = \App\Models\Goal::forUser(Auth::id())->active()->first()) {
            $goalShares = \App\Services\Goals\GoalShareService::forWeek(Auth::user(), $activeGoal, \App\Models\WeeklyPlan::weekStartFor($item->date));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'item' => $this->serialize($item),
                'html' => view('plans.week._item', ['item' => $item, 'goalShares' => $goalShares])->render(),
                'weekStart' => $item->plan->week_start->toDateString(),
                'moved' => $dateChanged || $periodChanged,
            ]);
        }

        return redirect()
            ->route('plans.week.index', ['weekStart' => $item->plan->week_start->toDateString()])
            ->with('success', __('Allocation updated.'));
    }

    /**
     * Move an item to another date/period/zone with optional clock times.
     * No-op moves (same date, period, times and zone) create no history.
     * Every real change writes one PlanMove with from/to date, period,
     * time and zone. Times never cross midnight (validated).
     */
    public function move(MovePlanItemRequest $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        $data = $request->validated();

        $date = Carbon::parse($data['date'])->toDateString();
        $period = $data['period'] ?? null;
        $zone = null;
        if (array_key_exists('to_zone_id', $data)) {
            if ($data['to_zone_id'] !== null) {
                $zone = DayZone::where('id', $data['to_zone_id'])->where('user_id', $item->user_id)->first();
                abort_if(! $zone, 422, __('Invalid day zone.'));
                // Zone is the source of truth; the legacy period mirrors it read-only.
                $period = $zone->legacy_period;
            }
            $zoneId = $data['to_zone_id'];
        } else {
            $zone = $item->day_zone_id ? DayZone::where('id', $item->day_zone_id)->where('user_id', $item->user_id)->first() : null;
            $zoneId = $item->day_zone_id;
            if (array_key_exists('period', $data) && $data['period'] !== null && $data['period'] !== $item->period) {
                // Week-board drops carry only a period: mirror it to the
                // matching zone so day and week views never disagree.
                if ($mirror = $this->mirrorZoneForPeriod($item->user_id, $data['period'], $date)) {
                    $zone = $mirror;
                    $zoneId = $mirror->id;
                }
            }
            $period = array_key_exists('period', $data) ? $data['period'] : $item->period;
        }

        [$start, $end] = $this->resolveMoveTimes($item, $data, $zone, $zoneId);

        if ($date === $item->date->toDateString()
            && $period === $item->period
            && $this->clock($start) === $this->clock($item->start_time)
            && $this->clock($end) === $this->clock($item->end_time)
            && (int) ($zoneId ?? 0) === (int) ($item->day_zone_id ?? 0)) {
            return response()->json(['ok' => true, 'moved' => false]);
        }

        $move = null;
        $targetPlanId = $item->weekly_plan_id;
        $sourcePlanId = $item->weekly_plan_id;
        $oldWeek = WeeklyPlan::weekStartFor($item->date);

        DB::transaction(function () use ($item, $date, $period, $start, $end, $zoneId, $data, &$move, &$targetPlanId) {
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
                'from_time' => $this->clock($item->start_time),
                'to_time' => $this->clock($start),
                'from_zone_id' => $item->day_zone_id,
                'to_zone_id' => $zoneId,
                'move_type' => $data['move_type'] ?? PlanMove::TYPE_MOVE,
                'reason' => $data['reason'] ?? null,
            ]);

            $item->update([
                'weekly_plan_id' => $targetPlanId,
                'date' => $date,
                'period' => $period,
                'start_time' => $start,
                'end_time' => $end,
                'day_zone_id' => $zoneId,
                'sort_order' => $this->nextSortOrder($targetPlanId, $date, $period, $item->id),
            ]);
        });

        $item->refresh();
        $this->forgetGoalWeekCard(Auth::user(), $oldWeek);
        try {
            $this->forgetGoalWeekCard(Auth::user(), Carbon::parse($date));
        } catch (\Throwable $e) {
        }

        return response()->json([
            'ok' => true,
            'moved' => true,
            'cross_week' => $targetPlanId !== $sourcePlanId,
            'weekStart' => $item->plan->week_start->toDateString(),
            'date' => $item->date->toDateString(),
            'period' => $item->period,
            'start_time' => $this->clock($item->start_time),
            'end_time' => $this->clock($item->end_time),
            'day_zone_id' => $item->day_zone_id,
            'move_id' => $move?->id,
        ]);
    }

    /**
     * One-click carry to the next actionable day (tomorrow at the earliest).
     * Mirrors the needs-attention backlog pattern: history + carried state.
     */
    public function carry(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        abort_unless($item->isPending(), 422, __('Only pending items can be decided.'));
        abort_if($item->workout_day_id !== null, 422, __('Workout blocks cannot be carried.'));
        $data = $request->validate(['reason' => 'nullable|string|max:2000']);

        $target = max($item->date->toDateString(), today()->toDateString());
        $date = Carbon::parse($target)->addDay()->toDateString();

        $this->rehome($item, $date, PlanMove::TYPE_CARRY, $data['reason'] ?? 'carry');
        $item->update(['decision_status' => PlanItem::DECISION_CARRIED]);
        $this->forgetGoalWeekCard(Auth::user(), $target);
        $this->forgetGoalWeekCard(Auth::user(), $date);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'date' => $item->fresh()->date->toDateString()]);
        }

        return back()->with('success', __('Carried to tomorrow.'));
    }

    /**
     * Pull a pending future item into today (optional zone/times allowed).
     * Only the move is recorded; no over-plan metric is derived here.
     */
    public function pullForward(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        abort_unless($item->isPending(), 422, __('Only pending items can be decided.'));
        abort_if($item->workout_day_id !== null, 422, __('Workout blocks cannot be pulled forward.'));
        abort_unless($item->date->toDateString() > today()->toDateString(), 422, __('Only future items can be pulled forward.'));
        $data = $request->validate([
            'period' => ['nullable', \Illuminate\Validation\Rule::in(StorePlanItemRequest::periodKeys())],
            'to_start_time' => ['nullable', 'date_format:H:i'],
            'to_end_time' => ['nullable', 'date_format:H:i', 'after:to_start_time'],
            'to_zone_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('day_zones', 'id')->where('user_id', Auth::id())],
            'reason' => 'nullable|string|max:2000',
        ]);

        $zone = null;
        if (! empty($data['to_zone_id'])) {
            $zone = DayZone::where('id', $data['to_zone_id'])->where('user_id', $item->user_id)->first();
            abort_if(! $zone, 422, __('Invalid day zone.'));
        }
        $zoneId = array_key_exists('to_zone_id', $data) ? $data['to_zone_id'] : $item->day_zone_id;
        $period = $zone ? $zone->legacy_period : (array_key_exists('period', $data) ? $data['period'] : $item->period);
        [$start, $end] = $this->resolveMoveTimes($item, $data, $zone, $zoneId);

        $date = today()->toDateString();
        $oldWeek = WeeklyPlan::weekStartFor($item->date);
        $this->rehome($item, $date, PlanMove::TYPE_MOVE, $data['reason'] ?? 'pull_forward', [
            'period' => $period, 'start_time' => $start, 'end_time' => $end, 'day_zone_id' => $zoneId,
        ]);
        $this->forgetGoalWeekCard(Auth::user(), $oldWeek);
        $this->forgetGoalWeekCard(Auth::user(), $date);

        return response()->json(['ok' => true, 'date' => $item->fresh()->date->toDateString()]);
    }

    /**
     * Move an item across weeks: history row + re-homed allocation.
     */
    private function rehome(PlanItem $item, string $date, string $moveType, ?string $reason, array $extra = []): PlanMove
    {
        $targetPlanId = $item->weekly_plan_id;
        $targetWeek = WeeklyPlan::weekStartFor($date)->toDateString();
        if ($targetWeek !== $item->plan->week_start->toDateString()) {
            $targetPlanId = WeeklyPlan::firstOrCreate(
                ['user_id' => $item->user_id, 'week_start' => $targetWeek],
                ['status' => WeeklyPlan::STATUS_DRAFT]
            )->id;
        }

        $move = null;
        DB::transaction(function () use ($item, $date, $moveType, $reason, $extra, $targetPlanId, &$move) {
            $move = $item->moves()->create([
                'from_date' => $item->date->toDateString(),
                'to_date' => $date,
                'from_period' => $item->period,
                'to_period' => $extra['period'] ?? $item->period,
                'from_time' => $this->clock($item->start_time),
                'to_time' => $this->clock($extra['start_time'] ?? $item->start_time),
                'from_zone_id' => $item->day_zone_id,
                'to_zone_id' => $extra['day_zone_id'] ?? $item->day_zone_id,
                'move_type' => $moveType,
                'reason' => $reason,
            ]);

            $item->update(array_merge([
                'weekly_plan_id' => $targetPlanId,
                'date' => $date,
                'sort_order' => $this->nextSortOrder($targetPlanId, $date, $extra['period'] ?? $item->period, $item->id),
            ], $extra));
        });

        return $move;
    }

    /**
     * Resolve the post-move clock times:
     * - explicit to_* wins; otherwise the current times are kept;
     * - entering a new zone without explicit times auto-fits the clock
     *   into the zone (duration preserved, lands at zone start); only a
     *   duration that cannot fit clears the clock for manual set;
     * - an explicit start without end extends by expected_minutes
     *   (midnight crossing is rejected, zones never span midnight).
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function resolveMoveTimes(PlanItem $item, array $data, ?DayZone $zone, mixed $zoneId): array
    {
        $startGiven = array_key_exists('to_start_time', $data) && $data['to_start_time'] !== null;
        $endGiven = array_key_exists('to_end_time', $data) && $data['to_end_time'] !== null;

        $start = $startGiven ? $data['to_start_time'] : $this->clock($item->start_time);
        $end = $endGiven ? $data['to_end_time'] : $this->clock($item->end_time);

        $zoneChanged = (int) ($zoneId ?? 0) !== (int) ($item->day_zone_id ?? 0);
        if ($zoneChanged && ! $startGiven && ! $endGiven && $zone && $start !== null) {
            $zStart = $this->clock($zone->start_time);
            $zEnd = $this->clock($zone->end_time);
            if ($zStart !== null && $zEnd !== null && ($start < $zStart || $start >= $zEnd)) {
                // Auto-fit into the new zone, preserving duration: the moved
                // card lands at the zone start instead of losing its time.
                // Only when it cannot fit is the clock cleared for manual set.
                $duration = $item->expected_minutes
                    ? (int) $item->expected_minutes
                    : ($end !== null ? $this->diffMinutes($start, $end) : null);
                $fitEnd = $duration ? $this->addMinutes($zStart, $duration) : null;
                if ($fitEnd !== null && $fitEnd <= $zEnd) {
                    $start = $zStart;
                    $end = $fitEnd;
                } elseif ($duration === null) {
                    $start = $zStart;
                    $end = null;
                } else {
                    $start = null;
                    $end = null;
                }
            }
        }

        if ($startGiven && ! $endGiven && $item->expected_minutes) {
            $derived = $this->addMinutes($start, (int) $item->expected_minutes);
            abort_if($derived === null, 422, __('The derived end time crosses midnight. Set an explicit end time.'));
            $end = $derived;
        }

        return [$start, $end];
    }

    private function addMinutes(string $clock, int $minutes): ?string
    {
        $total = ((int) substr($clock, 0, 2)) * 60 + ((int) substr($clock, 3, 2)) + $minutes;
        if ($total >= 24 * 60) {
            return null;
        }

        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }

    private function diffMinutes(string $start, string $end): ?int
    {
        $span = ((int) substr($end, 0, 2)) * 60 + ((int) substr($end, 3, 2))
            - (((int) substr($start, 0, 2)) * 60 + ((int) substr($start, 3, 2)));

        return $span > 0 ? $span : null;
    }

    /**
     * First active zone carrying the given legacy period, preferring one
     * applicable on the date. Used to mirror week-board period drops/edits
     * onto zones so both views agree.
     */
    private function mirrorZoneForPeriod(int $userId, string $period, string $date): ?DayZone
    {
        $candidates = DayZone::where('user_id', $userId)
            ->where('is_active', true)
            ->where('legacy_period', $period)
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        return $candidates->first(fn (DayZone $z) => $z->applicableOn(Carbon::parse($date)))
            ?? $candidates->first();
    }

    private function clock(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i');
        }

        return substr(trim((string) $value), 0, 5);
    }

    /**
     * Persist drag & drop order inside one date+zone group.
     * Zone grouping is primary; the legacy date+period grouping still
     * passes so old boards keep working. Reordering never touches the
     * task and creates no move history.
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

        // One date is mandatory; the group may be one zone or one period.
        $dates = $items->map(fn ($i) => $i->date->toDateString())->unique();
        $periods = $items->map(fn ($i) => (string) ($i->period ?? ''))->unique();
        $zones = $items->map(fn ($i) => (string) ($i->day_zone_id ?? ''))->unique();
        abort_if($dates->count() > 1 || ($zones->count() > 1 && $periods->count() > 1), 422, __('Reordering is only allowed within one day and zone.'));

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
        if ($items->isNotEmpty()) {
            $this->forgetGoalWeekCard(Auth::id(), $items->first()->date);
        }

        return response()->json(['ok' => true, 'updated' => $updated]);
    }

    public function destroy(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);

        if ($item->workout_day_id !== null) {
            // Workout blocks are never hard-deleted: cancelling keeps the
            // history and stops ensureBlocks from regenerating the slot.
            $reason = $request->input('reason');
            DB::transaction(function () use ($item, $reason) {
                $item->moves()->create([
                    'from_date' => $item->date->toDateString(),
                    'to_date' => $item->date->toDateString(),
                    'from_period' => $item->period,
                    'to_period' => $item->period,
                    'from_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
                    'to_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
                    'from_zone_id' => $item->day_zone_id,
                    'to_zone_id' => $item->day_zone_id,
                    'move_type' => PlanMove::TYPE_CANCEL,
                    'reason' => $reason,
                ]);
                $item->update(['decision_status' => PlanItem::DECISION_CANCELLED]);
            });
            $this->forgetGoalWeekCard(Auth::user(), $item->date);

            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'cancelled' => true]);
            }

            return redirect()
                ->route('plans.week.index', ['weekStart' => $item->plan->week_start->toDateString()])
                ->with('success', __('Workout block cancelled.'));
        }

        $week = $item->plan->week_start->toDateString();
        // Deleting an allocation never deletes the task (FK is nullOnDelete
        // in the other direction). Linked time entries and day logs survive
        // too — their plan_item_id is nulled, preserving the actuals.
        $item->delete();
        $this->forgetGoalWeekCard(Auth::user(), $week);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()
            ->route('plans.week.index', ['weekStart' => $week])
            ->with('success', __('Allocation removed.'));
    }

    /**
     * Append-only movement history of one item, newest last.
     * Includes clock times and zone endpoints (A4).
     */
    public function history(PlanItem $item)
    {
        $this->authorizeItem($item);

        return response()->json([
            'ok' => true,
            'moves' => $item->moves()->with(['fromZone:id,name', 'toZone:id,name'])->orderBy('id')->get()->map(fn (PlanMove $m) => [
                'id' => $m->id,
                'from_date' => $m->from_date?->toDateString(),
                'to_date' => $m->to_date?->toDateString(),
                'from_period' => $m->from_period,
                'to_period' => $m->to_period,
                'from_time' => $m->from_time ? substr((string) $m->from_time, 0, 5) : null,
                'to_time' => $m->to_time ? substr((string) $m->to_time, 0, 5) : null,
                'from_zone' => $m->fromZone ? ['id' => $m->fromZone->id, 'name' => $m->fromZone->name] : null,
                'to_zone' => $m->toZone ? ['id' => $m->toZone->id, 'name' => $m->toZone->name] : null,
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

    /** R5.7: plan writes refresh the cached goal card (planned side). */
    private function forgetGoalWeekCard(mixed $user, mixed $weekish): void
    {
        try {
            $userId = $user instanceof \App\Models\User ? (int) $user->id : (int) $user;
            $u = $user instanceof \App\Models\User ? $user : \App\Models\User::find($userId);
            if (! $u) {
                return;
            }
            $goal = \App\Models\Goal::forUser($userId)->active()->first();
            if (! $goal) {
                return;
            }
            $week = $weekish instanceof Carbon
                ? WeeklyPlan::weekStartFor($weekish)
                : WeeklyPlan::weekStartFor((string) $weekish);
            \App\Services\Goals\GoalWeekCardService::forget($u, $goal, $week);
        } catch (\Throwable $e) {
        }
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
