<?php

namespace App\Http\Controllers;

use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\WeeklyPlan;
use App\Services\Plan\PlanDayViewService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanDayController extends Controller
{
    public function __construct(private readonly PlanDayViewService $view) {}

    /**
     * Daily execution now lives in the planner (P4): the old standalone
     * page redirects to /planner?view=day&date=. Action endpoints
     * (/plans/day/time, /daylog, /close, /fragment, /nownext) stay.
     */
    public function day(Request $request, ?string $date = null)
    {
        $params = ['view' => 'day'];
        $raw = $date ?? $request->input('date') ?? today()->toDateString();
        if ($raw !== null && $raw !== '') {
            try {
                $params['date'] = Carbon::parse($raw)->toDateString();
            } catch (\Throwable $e) {
                // Unparseable date → today (same fallback the page had).
                $params['date'] = today()->toDateString();
            }
        }

        return redirect()->route('planner.index', $params, 302);
    }

    /**
     * P3: light now/next refresh (partial html only, no layout).
     * GET /plans/day/{date}/nownext → {ok, date, html}
     */
    public function nownext(Request $request, string $date)
    {
        $user = Auth::user();
        try {
            $day = Carbon::parse($date)->startOfDay();
        } catch (\Throwable $e) {
            abort(404);
        }

        $timeline = $this->view->timeline($user, $day, $request->boolean('gaps', true));
        $nowNext = \App\Services\Plan\NowNextService::forDay($user, $day, $timeline);
        $html = view('plans.day._nownext', ['nowNext' => $nowNext, 'day' => $day])->render();

        return response()->json(['ok' => true, 'date' => $day->toDateString(), 'html' => $html])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * P3: close the day in one batch transaction (no locks, only records).
     * POST /plans/day/{date}/close → {ok, applied}
     * items[]: {id, action: tomorrow|today_zone|backlog|cancel, zone_id?}
     */
    public function close(Request $request, string $date)
    {
        $user = Auth::user();
        try {
            $day = Carbon::parse($date)->startOfDay();
        } catch (\Throwable $e) {
            abort(404);
        }
        $dateKey = $day->toDateString();

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['required', 'integer'],
            'items.*.action' => ['required', \Illuminate\Validation\Rule::in(['tomorrow', 'today_zone', 'backlog', 'cancel'])],
            'items.*.zone_id' => ['nullable', 'integer'],
        ]);

        $ids = collect($data['items'])->pluck('id')->unique()->values()->all();
        $items = PlanItem::forUser($user->id)->whereIn('id', $ids)
            ->with('plan:id,user_id,week_start')
            ->get()->keyBy('id');
        abort_if($items->count() !== count($ids), 403);
        foreach ($items as $item) {
            abort_if($item->plan === null || (int) $item->plan->user_id !== (int) $user->id, 403);
            abort_if($item->date->toDateString() !== $dateKey, 422, __('Only items of this day can be closed.'));
        }
        $byId = collect($data['items'])->keyBy('id');

        $applied = 0;
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $items, $byId, $day, &$applied) {
            foreach ($items as $item) {
                // Idempotent re-send: already decided items are skipped.
                if (! $item->isPending()) {
                    continue;
                }
                $action = $byId[$item->id]['action'];
                $zoneId = $byId[$item->id]['zone_id'] ?? null;
                if ($action === 'tomorrow') {
                    abort_if($item->workout_day_id !== null, 422, __('Workout blocks cannot be carried.'));
                    $this->closeCarry($item, $day->copy()->addDay()->toDateString());
                } elseif ($action === 'today_zone') {
                    abort_if($zoneId === null, 422, __('A zone is required.'));
                    $zone = \App\Models\DayZone::where('id', $zoneId)->where('user_id', $user->id)->first();
                    abort_if(! $zone, 422, __('Invalid day zone.'));
                    $this->closeRehome($item, $item->date->toDateString(), \App\Models\PlanMove::TYPE_MOVE, [
                        'period' => $zone->legacy_period, 'day_zone_id' => $zone->id,
                    ]);
                } elseif ($action === 'backlog') {
                    $item->moves()->create([
                        'from_date' => $item->date->toDateString(), 'to_date' => $item->date->toDateString(),
                        'from_period' => $item->period, 'to_period' => $item->period,
                        'move_type' => \App\Models\PlanMove::TYPE_BACKLOG, 'reason' => 'day_close',
                    ]);
                    $item->update(['decision_status' => \App\Models\PlanItem::DECISION_BACKLOG]);
                } else {
                    $item->moves()->create([
                        'from_date' => $item->date->toDateString(), 'to_date' => $item->date->toDateString(),
                        'from_period' => $item->period, 'to_period' => $item->period,
                        'move_type' => \App\Models\PlanMove::TYPE_CANCEL, 'reason' => 'day_close',
                    ]);
                    $item->update(['decision_status' => \App\Models\PlanItem::DECISION_CANCELLED]);
                }
                if ($item->task_id) {
                    $task = \App\Models\Task::where('id', $item->task_id)->where('user_id', $user->id)->first();
                    if ($task) {
                        \App\Services\Plan\TaskSchedulingService::syncDueDateFromItems($user, $task);
                    }
                }
                $applied++;
            }
        });

        return response()->json(['ok' => true, 'applied' => $applied]);
    }

    /**
     * P3: carry one item to another date inside the close batch (bundles
     * included, workouts excluded by the caller).
     */
    /**
     * G1: merge existing single sibling items of one day into one bundle.
     * Items with execution/time records are excluded and reported.
     */
    public function mergeBundle(\Illuminate\Http\Request $request, string $date)
    {
        $user = Auth::user();
        $data = $request->validate([
            'item_ids' => 'required|array|min:1|max:100',
            'item_ids.*' => ['integer'],
        ]);

        $result = \App\Services\Plan\AddToPlanService::mergeSiblings(
            $user,
            Carbon::parse($date)->toDateString(),
            $data['item_ids']
        );

        return response()->json(array_merge(['ok' => true], $result));
    }

    private function closeCarry(PlanItem $item, string $date): void
    {
        $this->closeRehome($item, $date, \App\Models\PlanMove::TYPE_CARRY);
        $item->update(['decision_status' => PlanItem::DECISION_CARRIED]);
        \App\Services\Plan\TaskSchedulingService::syncTaskFromItem($item->fresh());
    }

    /**
     * P3: minimal rehome for the close batch (same-week or cross-week plan,
     * history row with reason day_close, clock preserved).
     */
    private function closeRehome(PlanItem $item, string $date, string $moveType, array $extra = []): void
    {
        $targetPlanId = $item->weekly_plan_id;
        $targetWeek = WeeklyPlan::weekStartFor($date)->toDateString();
        if ($targetWeek !== $item->plan->week_start->toDateString()) {
            $targetPlanId = WeeklyPlan::firstOrCreate(
                ['user_id' => $item->user_id, 'week_start' => $targetWeek],
                ['status' => WeeklyPlan::STATUS_DRAFT]
            )->id;
        }

        $item->moves()->create([
            'from_date' => $item->date->toDateString(),
            'to_date' => $date,
            'from_period' => $item->period,
            'to_period' => $extra['period'] ?? $item->period,
            'from_zone_id' => $item->day_zone_id,
            'to_zone_id' => $extra['day_zone_id'] ?? $item->day_zone_id,
            'move_type' => $moveType,
            'reason' => 'day_close',
        ]);

        $query = PlanItem::where('weekly_plan_id', $targetPlanId)->whereDate('date', $date);
        if (array_key_exists('period', $extra) ? $extra['period'] === null : $item->period === null) {
            $query->whereNull('period');
        } else {
            $query->where('period', $extra['period'] ?? $item->period);
        }

        $item->update(array_merge([
            'weekly_plan_id' => $targetPlanId,
            'date' => $date,
            'sort_order' => (int) ($query->max('sort_order') ?? -1) + 1,
        ], $extra));
    }

    /**
     * P1: scoped fragment for the planner "Today plan" block.
     * Same dayData + timeline as day(), partial HTML only (no layout).
     * GET /plans/day/{date}/fragment?gaps=0|1 → {ok, date, html}
     */
    public function fragment(Request $request, string $date)
    {
        $user = Auth::user();

        try {
            $day = Carbon::parse($date)->startOfDay();
        } catch (\Throwable $e) {
            abort(404);
        }

        $gaps = $request->boolean('gaps', true);
        $timeline = $this->view->timeline($user, $day, $gaps);

        $hm = fn ($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);
        $html = view('plans.day._fragment', array_merge($this->view->dayData($user, $day), [
            'timeline' => $timeline,
            'gapsOn' => $gaps,
            'hm' => $hm,
            'nowNext' => \App\Services\Plan\NowNextService::forDay($user, $day, $timeline),
            'closeData' => $this->view->closePayload($user, $day, $timeline),
        ]))->render();

        return response()->json(['ok' => true, 'date' => $day->toDateString(), 'html' => $html])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Persistent Needs Attention queue: pending items whose date is in the
     * past. Never auto-moved, never auto-deleted — the user decides.
     * Workout blocks never appear here, performed or not.
     */
    public function needsAttention()
    {
        $user = Auth::user();
        $workoutTitles = app(\App\Services\WorkoutBlockService::class)->activeDayTitles($user);

        $items = PlanItem::forUser($user->id)
            ->unresolved()
            ->withoutWorkouts($workoutTitles)
            ->with([
                'plan:id,user_id,week_start',
                'task' => fn ($q) => $q->select('id', 'user_id', 'project_id', 'title', 'status', 'due_date', 'completed_at'),
                'task.project' => fn ($q) => $q->select('id', 'name'),
                'timeEntries' => fn ($q) => $q->orderBy('started_at'),
                'dayLogs' => fn ($q) => $q->orderBy('id'),
            ])
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->get();

        return view('plans.needs.index', [
            'items' => $items,
            'today' => today()->startOfDay(),
        ]);
    }

    /**
     * Mark an unresolved allocation as "kept in backlog".
     * The item is preserved; a history record keeps the decision trace.
     */
    public function backlog(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        abort_unless($item->isPending(), 422, __('Only pending items can be decided.'));
        $data = $request->validate(['reason' => 'nullable|string|max:2000']);

        DB::transaction(function () use ($item, $data) {
            $item->moves()->create([
                'from_date' => $item->date->toDateString(),
                'to_date' => $item->date->toDateString(),
                'from_period' => $item->period,
                'to_period' => $item->period,
                'move_type' => PlanMove::TYPE_BACKLOG,
                'reason' => $data['reason'] ?? null,
            ]);
            $item->update(['decision_status' => PlanItem::DECISION_BACKLOG]);
        });
        // S1′: remaining active items re-derive the task's day (untouched if none).

        if ($item->task_id) {
            $task = \App\Models\Task::where('id', $item->task_id)->where('user_id', Auth::id())->first();
            if ($task) {
                \App\Services\Plan\TaskSchedulingService::syncDueDateFromItems(Auth::user(), $task);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', __('Moved to backlog.'));
    }

    /**
     * Cancel an unresolved allocation. History is preserved, nothing is deleted.
     */
    public function cancel(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        abort_unless($item->isPending(), 422, __('Only pending items can be decided.'));
        $data = $request->validate(['reason' => 'nullable|string|max:2000']);

        DB::transaction(function () use ($item, $data) {
            $item->moves()->create([
                'from_date' => $item->date->toDateString(),
                'to_date' => $item->date->toDateString(),
                'from_period' => $item->period,
                'to_period' => $item->period,
                'move_type' => PlanMove::TYPE_CANCEL,
                'reason' => $data['reason'] ?? null,
            ]);
            $item->update(['decision_status' => PlanItem::DECISION_CANCELLED]);
        });
        // S1′: remaining active items re-derive the task's day (untouched if none).

        if ($item->task_id) {
            $task = \App\Models\Task::where('id', $item->task_id)->where('user_id', Auth::id())->first();
            if ($task) {
                \App\Services\Plan\TaskSchedulingService::syncDueDateFromItems(Auth::user(), $task);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', __('Allocation cancelled.'));
    }

    private function authorizeItem(PlanItem $item): void
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if($item->plan === null || $item->plan->user_id !== Auth::id(), 403);
    }
}
