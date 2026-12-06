<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GroupsPlanItems;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanDayController extends Controller
{
    use GroupsPlanItems;

    /**
     * Daily execution page for one date (today by default).
     * A3 renders the DayTimelineService timeline; ?legacy=1 keeps the
     * pre-A3 board until A6. All legacy view data is still passed so
     * existing consumers/tests keep working.
     */
    public function day(Request $request, ?string $date = null)
    {
        $user = Auth::user();

        // Users without any zone get the five default bands (idempotent):
        // workout blocks and the timeline need a band to land in.
        app(\App\Services\DayZoneService::class)->ensureDefaults($user);

        try {
            $day = $date === null ? today()->startOfDay() : Carbon::parse($date)->startOfDay();
        } catch (\Throwable $e) {
            return redirect()->route('plans.day.index');
        }

        if ($request->boolean('legacy', false)) {
            return $this->legacyDay($user, $day);
        }

        app(\App\Services\WorkoutBlockService::class)->ensureBlocks($user, $day, $day);

        $timeline = app(\App\Services\DayTimelineService::class)->day($user, $day, [
            'gaps' => $request->boolean('gaps', true),
        ]);

        // Enrich timeline plan rows with study part labels (no extra
        // per-row queries: one batched stats call for the day's tasks).
        $tlTaskIds = collect($timeline['zones'] ?? [])->flatMap(fn ($z) => $z['rows'] ?? [])
            ->merge($timeline['unzoned'] ?? [])
            ->pluck('ids.task_id')->filter()->unique()->map(fn ($v) => (int) $v)->values()->all();
        $tlStats = $tlTaskIds !== [] ? \App\Services\Study\TaskPlanStatsService::forTasks($user, $tlTaskIds) : [];
        $partByItem = [];
        foreach ($tlStats as $tid => $st) {
            foreach ($st['parts'] ?? [] as $pt) {
                $partByItem[$pt['plan_item_id']] = $pt;
            }
        }
        $enrich = function ($rows) use ($partByItem) {
            foreach ($rows as &$r) {
                if (($r['source'] ?? null) === 'plan' && isset($r['plan_item_id']) && isset($partByItem[$r['plan_item_id']])) {
                    $r['study_part'] = $partByItem[$r['plan_item_id']];
                }
            }
            unset($r);

            return $rows;
        };
        foreach (($timeline['zones'] ?? []) as $zi => $z) {
            $timeline['zones'][$zi]['rows'] = $enrich($z['rows'] ?? []);
        }
        $timeline['unzoned'] = $enrich($timeline['unzoned'] ?? []);

        // Pending allocations of the next 3 days for the pull-forward drawer.
        // Workouts are excluded: tomorrow's training can never be done today.
        $upcoming = PlanItem::forUser($user->id)->pending()
            ->whereNull('workout_day_id')
            ->whereDate('date', '>', $day->toDateString())
            ->whereDate('date', '<=', $day->copy()->addDays(3)->toDateString())
            ->with(['task:id,title'])
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->limit(30)
            ->get();

        return view('plans.day.timeline', array_merge($this->dayData($user, $day), [
            'timeline' => $timeline,
            'gapsOn' => $request->boolean('gaps', true),
            'upcoming' => $upcoming,
        ]));
    }

    /**
     * Pre-A3 board (period groups). Kept for ?legacy=1 until A6.
     */
    private function legacyDay($user, Carbon $day)
    {
        return view('plans.day.index', $this->dayData($user, $day));
    }

    /**
     * Rest state for the viewed date (B7.4): gentle indicator + one-tap
     * toggle target. Null when no active goal.
     *
     * @return array{is_rest:bool, date:string, week_start:string}|null
     */
    private function goalRestFor($user, $goal, Carbon $day): ?array
    {
        if (! $goal) {
            return null;
        }
        $week = WeeklyPlan::weekStartFor($day);
        $target = \App\Models\GoalWeekTarget::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereDate('week_start', $week->toDateString())
            ->first(['rest_dates']);
        $dates = array_map(fn ($d) => substr((string) $d, 0, 10), (array) ($target?->rest_dates ?? []));
        $restWeekdays = array_map('intval', (array) ($goal->rest_weekdays ?? []));
        $key = $day->toDateString();
        $isRest = in_array($key, $dates, true)
            || in_array(($day->dayOfWeek + 1) % 7, $restWeekdays, true);

        return ['is_rest' => $isRest, 'date' => $key, 'week_start' => $week->toDateString()];
    }
    /**
     * Shared day payload: plan + items + groups + counters.
     * View-data keys are frozen (WeeklyExecutionTest asserts them).
     */
    private function dayData($user, Carbon $day): array
    {
        $plan = WeeklyPlan::where('user_id', $user->id)
            ->whereDate('week_start', WeeklyPlan::weekStartFor($day)->toDateString())
            ->first();

        $items = $plan
            ? PlanItem::forUser($user->id)
                ->where('weekly_plan_id', $plan->id)
                ->whereDate('date', $day->toDateString())
                ->with([
                    'task' => fn ($q) => $q->select('id', 'user_id', 'project_id', 'title', 'status', 'priority', 'due_date', 'completed_at'),
                    'task.project' => fn ($q) => $q->select('id', 'name'),
                    'timeEntries' => fn ($q) => $q->orderBy('started_at'),
                    'dayLogs' => fn ($q) => $q->orderBy('id'),
                    'moves' => fn ($q) => $q->orderByDesc('id')->limit(1),
                    'members.task' => fn ($q) => $q->select('id', 'title', 'project_id', 'status'),
                    'members.task.project' => fn ($q) => $q->select('id', 'name'),
                ])
                ->orderBy('sort_order')->orderBy('id')
                ->get()
            : collect();

        // User-wide unresolved count: banner must not miss allocations
        // whose week differs from the viewed day's plan. Workouts never
        // count here, performed or not.
        $pendingPastCount = $plan
            ? PlanItem::forUser($user->id)->unresolved()->withoutWorkouts(app(\App\Services\WorkoutBlockService::class)->activeDayTitles($user))->count()
            : 0;

        // Actuals already recorded against this day's allocations.
        $actualSeconds = (int) $items->flatMap->timeEntries
            ->where('status', \App\Models\TimeEntry::STATUS_STOPPED)
            ->sum('duration_seconds');
        $actualQuantity = (float) $items->flatMap->dayLogs->sum('amount');

        $taskIds = $items->whereNotNull('task_id')->pluck('task_id')->unique()->map(fn ($v) => (int) $v)->values()->all();
        $planStats = $taskIds !== []
            ? \App\Services\Study\TaskPlanStatsService::forTasks($user, $taskIds)
            : [];

        // K2: open bundles with stopped-but-unshared entries (one query, no N+1).
        $unrecordedBundles = [];
        $bundleIds = $items->where('is_bundle', true)->filter(fn ($i) => $i->session_closed_at === null)->pluck('id')->values()->all();
        if ($bundleIds !== []) {
            $sharedIds = \App\Models\TimeEntryTaskShare::where('user_id', $user->id)
                ->whereIn('time_entry_id', \App\Models\TimeEntry::where('user_id', $user->id)->whereIn('plan_item_id', $bundleIds)->pluck('id'))
                ->pluck('time_entry_id')->unique()->flip();
            $stopped = \App\Models\TimeEntry::where('user_id', $user->id)
                ->whereIn('plan_item_id', $bundleIds)->where('status', \App\Models\TimeEntry::STATUS_STOPPED)
                ->get(['id', 'plan_item_id'])->groupBy('plan_item_id');
            foreach ($stopped as $pid => $rows) {
                foreach ($rows as $r) {
                    if (! isset($sharedIds[$r->id])) {
                        $unrecordedBundles[(int) $pid] = true;
                        break;
                    }
                }
            }
        }

        // B3: compact goal summary (cached 60s, week of the viewed day).
        $goalCard = \App\Services\Goals\GoalWeekCardService::data($user, $day);

        // B7.3/B7.4: day-targets + project options + rest state for the VIEWED day.
        $activeGoal = \App\Models\Goal::forUser($user->id)->active()->first();
        $dayKey = $day->toDateString();
        $goalDayTargets = $activeGoal
            ? \App\Models\GoalDayTarget::where('user_id', $user->id)->where('goal_id', $activeGoal->id)
                ->whereDate('date', $dayKey)->with('project:id,name')->get()
            : collect();
        if ($activeGoal) {
            // The widget follows the viewed day, not the real today.
            $goalCard['today'] = \App\Services\Goals\GoalMetricsService::today($user, $activeGoal, $day);
        }
        $goalDayProjects = ($activeGoal && $activeGoal->project_id !== null)
            ? \App\Models\Project::where('user_id', $user->id)->where('parent_id', $activeGoal->project_id)
                ->orderBy('sort_order')->orderBy('id')->pluck('name', 'id')
            : collect();
        $goalRest = $this->goalRestFor($user, $activeGoal, $day);

        return [
            'day' => $day,
            'dayLabel' => app()->getLocale() === 'fa'
                ? app_human_date($day)
                : $day->format('l, F j, Y'),
            'isToday' => $day->isSameDay(now()),
            'isPast' => $day->lt(today()->startOfDay()),
            'prevDay' => $day->copy()->subDay(),
            'nextDay' => $day->copy()->addDay(),
            'plan' => $plan,
            'weekStart' => WeeklyPlan::weekStartFor($day),
            'items' => $items,
            'groups' => $this->groupItemsByPeriod($items),
            'pendingPastCount' => $pendingPastCount,
            'actualSeconds' => $actualSeconds,
            'actualQuantity' => $actualQuantity,
            'planStats' => $planStats,
            'unrecordedBundles' => $unrecordedBundles,
            'goalCard' => $goalCard,
            'goalShares' => $activeGoal
                ? \App\Services\Goals\GoalShareService::forWeek($user, $activeGoal, $day)
                : null,
            'goalDayTargets' => $goalDayTargets,
            'goalDayProjects' => $goalDayProjects,
            'goalRest' => $goalRest,
            'periodMeta' => $this->planPeriodMeta(),
            'periodOrder' => $this->planPeriodOrder(),
        ];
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

        app(\App\Services\DayZoneService::class)->ensureDefaults($user);
        app(\App\Services\WorkoutBlockService::class)->ensureBlocks($user, $day, $day);

        $gaps = $request->boolean('gaps', true);
        $timeline = app(\App\Services\DayTimelineService::class)->day($user, $day, ['gaps' => $gaps]);

        $tlTaskIds = collect($timeline['zones'] ?? [])->flatMap(fn ($z) => $z['rows'] ?? [])
            ->merge($timeline['unzoned'] ?? [])
            ->pluck('ids.task_id')->filter()->unique()->map(fn ($v) => (int) $v)->values()->all();
        $tlStats = $tlTaskIds !== [] ? \App\Services\Study\TaskPlanStatsService::forTasks($user, $tlTaskIds) : [];
        $partByItem = [];
        foreach ($tlStats as $tid => $st) {
            foreach ($st['parts'] ?? [] as $pt) {
                $partByItem[$pt['plan_item_id']] = $pt;
            }
        }
        $enrich = function ($rows) use ($partByItem) {
            foreach ($rows as &$r) {
                if (($r['source'] ?? null) === 'plan' && isset($r['plan_item_id']) && isset($partByItem[$r['plan_item_id']])) {
                    $r['study_part'] = $partByItem[$r['plan_item_id']];
                }
            }
            unset($r);

            return $rows;
        };
        foreach (($timeline['zones'] ?? []) as $zi => $z) {
            $timeline['zones'][$zi]['rows'] = $enrich($z['rows'] ?? []);
        }
        $timeline['unzoned'] = $enrich($timeline['unzoned'] ?? []);

        $hm = fn ($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);
        $html = view('plans.day._fragment', array_merge($this->dayData($user, $day), [
            'timeline' => $timeline,
            'gapsOn' => $gaps,
            'hm' => $hm,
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
