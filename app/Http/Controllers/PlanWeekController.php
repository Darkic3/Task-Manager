<?php

namespace App\Http\Controllers;

use App\Models\PlanItem;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PlanWeekController extends Controller
{
    use Concerns\GroupsPlanItems;
    public function index(Request $request, ?string $weekStart = null)
    {
        $user = Auth::user();

        // Users without any zone get the five default bands (idempotent).
        app(\App\Services\DayZoneService::class)->ensureDefaults($user);

        try {
            $week = $weekStart === null
                ? WeeklyPlan::weekStartFor(today())
                : WeeklyPlan::weekStartFor($weekStart);
        } catch (\Throwable $e) {
            return redirect()->route('plans.week.index');
        }

        $mode = $request->input('mode');
        if (! in_array($mode, ['planning', 'review'], true)) {
            // Review only for weeks that already ended; the current week
            // stays in planning so each day keeps its add button.
            $mode = $week->copy()->addDays(6)->startOfDay()->lt(today()->startOfDay()) ? 'review' : 'planning';
        }

        // U1: single-column fragment for no-reload updates (same _day
        // partial as the full board, so markup can never drift).
        if ($request->input('partial') === 'day' && $request->filled('date')) {
            $data = $this->boardData($user, $week, $mode);
            $day = collect($data['days'])->firstWhere(fn ($d) => $d['date']->toDateString() === (string) $request->input('date'));
            abort_if(! $day, 404);
            $html = view('plans.week._day', array_merge($data, ['day' => $day, 'mode' => $data['mode']]))->render();

            return response()->json(['ok' => true, 'date' => $day['date']->toDateString(), 'html' => $html]);
        }

        return view('plans.week.index', $this->boardData($user, $week, $mode));
    }

    /**
     * Shared board payload for the full page and the day fragment.
     */
    private function boardData($user, Carbon $week, string $mode): array
    {
        $weekEnd = $week->copy()->addDays(6);
        // Workout blocks for today..weekEnd (past days are skipped inside).
        // Runs before the loads so fresh blocks are already included.
        app(\App\Services\WorkoutBlockService::class)->ensureBlocks($user, $week, $weekEnd);

        $plan = WeeklyPlan::where('user_id', $user->id)
            ->whereDate('week_start', $week->toDateString())
            ->with([
                'expectations',
                'items' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'items.task' => fn ($q) => $q->select('id', 'user_id', 'project_id', 'title', 'status', 'priority', 'due_date', 'parent_id'),
                'items.task.parent' => fn ($q) => $q->select('id', 'title'),
                'items.timeEntries' => fn ($q) => $q->select('id', 'plan_item_id'),
                'items.task.project' => fn ($q) => $q->select('id', 'name'),
                'items.members.task' => fn ($q) => $q->select('id', 'title', 'project_id', 'status'),
                'items.members.task.project' => fn ($q) => $q->select('id', 'name'),
                'items.zone' => fn ($q) => $q->select('id', 'name', 'legacy_period'),
            ])
            ->first();

        $items = $plan ? $plan->items : collect();
        $currentWeek = WeeklyPlan::weekStartFor(today());

        // Seven day columns (Saturday → Friday).
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $week->copy()->addDays($i);
            $dayItems = $items->filter(
                fn ($item) => $item->date && $item->date->toDateString() === $date->toDateString()
            )->values();
            $days[] = [
                'date' => $date,
                'items' => $dayItems,
                'groups' => $this->groupItemsByPeriod($dayItems),
                'isToday' => $date->isSameDay(now()),
            ];
        }

        // Static planned totals (labelled planned, never actual).
        $plannedMinutes = (int) $items->sum('expected_minutes');
        // User-wide unresolved count: allocations from older weeks stay
        // visible here until the user decides, independently of this board.
        // Workouts never count here, performed or not.
        $pendingPastCount = \App\Models\PlanItem::forUser($user->id)->unresolved()->withoutWorkouts(app(\App\Services\WorkoutBlockService::class)->activeDayTitles($user))->count();

        // Workout session states for the board (one grouped query, no N+1):
        // keyed by workout_day_id + date so each block shows live state.
        $workoutDayIds = $items->whereNotNull('workout_day_id')->pluck('workout_day_id')->unique()->values();
        $workoutSessions = ($plan && $workoutDayIds->isNotEmpty())
            ? \App\Models\WorkoutSession::where('user_id', $user->id)
                ->whereBetween('workout_date', [$week->toDateString(), $weekEnd->toDateString()])
                ->whereIn('workout_day_id', $workoutDayIds)
                ->get(['id', 'workout_day_id', 'workout_date', 'status'])
                ->keyBy(fn ($s) => $s->workout_day_id.'@'.$s->workout_date->toDateString())
            : collect();

        // Study plan stats for task-linked cards (fixed 3 queries, no N+1).
        $taskIds = $items->whereNotNull('task_id')->pluck('task_id')->unique()->map(fn ($v) => (int) $v)->values()->all();
        $planStats = $taskIds !== []
            ? \App\Services\Study\TaskPlanStatsService::forTasks($user, $taskIds)
            : [];

        // K2: open bundles with stopped-but-unshared entries (one query, no N+1).
        $bundleIds = $items->where('is_bundle', true)->filter(fn ($i) => $i->session_closed_at === null)->pluck('id')->values()->all();
        $unrecordedBundles = [];
        if ($bundleIds !== []) {
            $sharedEntryIds = \App\Models\TimeEntryTaskShare::where('user_id', $user->id)
                ->whereIn('time_entry_id', \App\Models\TimeEntry::where('user_id', $user->id)->whereIn('plan_item_id', $bundleIds)->pluck('id'))
                ->pluck('time_entry_id')->unique()->flip();
            $stoppedByItem = \App\Models\TimeEntry::where('user_id', $user->id)
                ->whereIn('plan_item_id', $bundleIds)->where('status', \App\Models\TimeEntry::STATUS_STOPPED)
                ->get(['id', 'plan_item_id'])->groupBy('plan_item_id');
            foreach ($stoppedByItem as $pid => $rows) {
                foreach ($rows as $r) {
                    if (! isset($sharedEntryIds[$r->id])) {
                        $unrecordedBundles[(int) $pid] = true;
                        break;
                    }
                }
            }
        }

        // B3: goal this week (cached 60s).
        $goalCard = \App\Services\Goals\GoalWeekCardService::data($user, $week);
        $activeGoal = \App\Models\Goal::forUser($user->id)->active()->first();

        // U1: one timeline round for capacities + (in review) unplanned rows
        // and the week summary. Fixed query count by design.
        $timeline = app(\App\Services\DayTimelineService::class)->week($user, $week);
        $dayCapacity = [];
        $weekSummary = ['planned' => 0, 'done' => 0, 'unplanned' => 0, 'leak' => 0];
        $reviewDays = [];
        foreach (($timeline['days'] ?? []) as $dateKey => $tDay) {
            $cap = 0;
            foreach (($tDay['zones'] ?? []) as $z) {
                if (($z['zone']['kind'] ?? null) === \App\Models\DayZone::KIND_FOCUS) {
                    $cap += (int) ($z['zone']['capacity_minutes'] ?? 0);
                }
            }
            $dayCapacity[$dateKey] = $cap;
            $s = $tDay['summary'] ?? [];
            $weekSummary['planned'] += (int) ($s['planned_minutes'] ?? 0);
            $weekSummary['done'] += (int) ($s['done_minutes'] ?? 0);
            $weekSummary['unplanned'] += (int) ($s['unplanned_minutes'] ?? 0);
            $weekSummary['leak'] += (int) (($s['by_goal_class']['leak'] ?? 0));
            $reviewDays[$dateKey] = array_values(array_filter(
                array_merge($tDay['rows'] ?? [], $tDay['unzoned'] ?? []),
                fn ($r) => ($r['origin'] ?? null) === 'unplanned'
            ));
        }

        // U1: rest-day markers from the active goal (same rule as PlanDayController).
        $restDays = [];
        if ($activeGoal) {
            $restWeekdays = array_map('intval', (array) ($activeGoal->rest_weekdays ?? []));
            $restDates = \App\Models\GoalWeekTarget::where('user_id', $user->id)
                ->where('goal_id', $activeGoal->id)
                ->whereDate('week_start', $week->toDateString())
                ->value('rest_dates');
            $restDateKeys = array_flip(array_map(fn ($d) => substr((string) $d, 0, 10), (array) ($restDates ?? [])));
            for ($i = 0; $i < 7; $i++) {
                $d = $week->copy()->addDays($i);
                if (isset($restDateKeys[$d->toDateString()]) || in_array(($d->dayOfWeek + 1) % 7, $restWeekdays, true)) {
                    $restDays[$d->toDateString()] = true;
                }
            }
        }
        $goalShares = $activeGoal
            ? \App\Services\Goals\GoalShareService::forWeek($user, $activeGoal, $week)
            : null;

        // U1: per-day capacity / rest / unplanned ride on the day entries
        // so the _day partial renders everything from $day alone.
        foreach ($days as $k => $d) {
            $key = $d['date']->toDateString();
            $days[$k]['capacity'] = (int) ($dayCapacity[$key] ?? 0);
            $days[$k]['isRest'] = ! empty($restDays[$key]);
            $days[$k]['unplanned'] = $reviewDays[$key] ?? [];
            $days[$k]['planned'] = (int) $d['items']->sum('expected_minutes');
            // Zones applicable on this date (weekday rules + overrides), so
            // the add/edit modal can offer the right zone per day.
            $days[$k]['zones'] = collect(app(\App\Services\DayZoneService::class)->resolveForDate($user, $d['date']))
                ->map(fn ($row) => [
                    'id' => (int) $row['zone']->id,
                    'name' => (string) $row['name'],
                    'start_time' => $row['start_time'],
                    'end_time' => $row['end_time'],
                    'period' => $row['zone']->legacy_period,
                ])->values()->all();
        }

        // Project picker for pw-modal: same order as Tasks > Projects view
        // (sort_order, id) with full path so 6-1 inside autism is findable.
        $pickerProjects = \App\Models\Project::where('user_id', $user->id)
            ->whereIn('id', \App\Models\Project::activeIdsForUser($user->id))
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'name', 'parent_id']);
        $pickerPathMap = \App\Models\Project::pathMap($user->id);

        $shared = [
            'week' => $week,
            'weekEnd' => $weekEnd,
            'weekLabel' => app()->getLocale() === 'fa'
                ? app_human_date($week).' تا '.app_human_date($weekEnd)
                : $week->format('D, M j').' – '.$weekEnd->format('D, M j, Y'),
            'prevWeek' => $week->copy()->subDays(7),
            'nextWeek' => $week->copy()->addDays(7),
            'isCurrentWeek' => $week->isSameDay($currentWeek),
            'plan' => $plan,
            'days' => $days,
            'expectations' => $plan ? $plan->expectations : collect(),
            'plannedMinutes' => $plannedMinutes,
            'pendingPastCount' => $pendingPastCount,
            'periodMeta' => $this->planPeriodMeta(),
            'periodOrder' => $this->planPeriodOrder(),
            'workoutSessions' => $workoutSessions,
            'planStats' => $planStats,
            'unrecordedBundles' => $unrecordedBundles,
            'mode' => $mode,
            'dayCapacity' => $dayCapacity,
            'restDays' => $restDays,
            'weekSummary' => $weekSummary,
            'reviewDays' => $reviewDays,
            'goalCard' => $goalCard,
            'goalShares' => $goalShares,
            'pickerProjects' => $pickerProjects,
            'pickerPathMap' => $pickerPathMap,
        ];

        return $shared;
    }

    /**
     * U1: single-column refresh for no-reload mutations.
     * GET /plans/week/partial?weekStart=...&date=... → {ok, html}
     * Renders the same _day partial as the board (identical markup).
     */
    public function partial(Request $request)
    {
        $user = Auth::user();
        $week = $request->filled('weekStart')
            ? WeeklyPlan::weekStartFor($request->input('weekStart'))
            : WeeklyPlan::weekStartFor(today());
        $dateKey = (string) $request->input('date', '');
        $mode = $request->input('mode');
        if (! in_array($mode, ['planning', 'review'], true)) {
            // Review only for weeks that already ended; the current week
            // stays in planning so each day keeps its add button.
            $mode = $week->copy()->addDays(6)->startOfDay()->lt(today()->startOfDay()) ? 'review' : 'planning';
        }

        $data = $this->boardData($user, $week, $mode);
        $day = collect($data['days'])->firstWhere(fn ($d) => $d['date']->toDateString() === $dateKey);
        abort_if(! $day, 404);

        $html = view('plans.week._day', array_merge($data, [
            'day' => $day,
            'mode' => $data['mode'],
        ]))->render();

        return response()->json(['ok' => true, 'date' => $dateKey, 'html' => $html]);
    }

    /**
     * U1: read-only unscheduled pool for the drawer.
     * GET /plans/pool?week=&q=&project_id= → {ok, goal_tasks, overdue, bundles}
     * One query round per tab, always user-scoped.
     */
    public function pool(Request $request)
    {
        $user = Auth::user();
        $week = $request->filled('week')
            ? WeeklyPlan::weekStartFor($request->input('week'))
            : WeeklyPlan::weekStartFor(today());
        $q = trim((string) $request->input('q', ''));
        $projectId = $request->input('project_id');
        $projectId = ($projectId === null || $projectId === '') ? null : (int) $projectId;

        $taskQuery = function () use ($user, $q, $projectId) {
            $qry = \App\Models\Task::where('user_id', $user->id)
                ->where('status', '!=', 'completed')
                ->with(['project:id,name']);
            if ($q !== '') {
                $qry->where('title', 'like', "%{$q}%");
            }
            if ($projectId !== null) {
                if ($projectId === 0) {
                    $qry->whereNull('project_id');
                } else {
                    $root = \App\Models\Project::where('id', $projectId)->where('user_id', $user->id)->first();
                    $scope = $root ? $root->descendantProjectIds() : [$projectId];
                    $qry->whereIn('project_id', $scope);
                }
            }

            return $qry;
        };

        // Tab 1: open leaves with no pending item on/after this week.
        $pendingTaskIds = PlanItem::forUser($user->id)
            ->where('decision_status', PlanItem::DECISION_PENDING)
            ->whereDate('date', '>=', $week->toDateString())
            ->whereNotNull('task_id')
            ->pluck('task_id');
        $goalTasks = (clone $taskQuery())
            ->whereNotIn('id', $pendingTaskIds)
            ->whereNotExists(function ($w) {
                $w->selectRaw(1)->from('tasks as children')
                    ->whereColumn('children.parent_id', 'tasks.id');
            })
            ->orderBy('sort_order')->orderBy('id')
            ->limit(50)
            ->get(['id', 'title', 'project_id', 'priority', 'due_date', 'estimated_hours']);

        // Tab 2: overdue + backlog (unresolved past items + backlog decisions).
        $overdue = PlanItem::forUser($user->id)
            ->where(function ($w) use ($week) {
                $w->where(function ($w2) use ($week) {
                    $w2->where('decision_status', PlanItem::DECISION_PENDING)
                        ->whereDate('date', '<', $week->toDateString());
                })->orWhere('decision_status', PlanItem::DECISION_BACKLOG);
            })
            ->whereNull('workout_day_id')
            ->with(['task:id,title,project_id,status', 'task.project:id,name'])
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->limit(50)
            ->get(['id', 'user_id', 'task_id', 'title', 'date', 'period', 'start_time', 'end_time', 'expected_minutes', 'decision_status']);

        // Tab 3: unfinished bundles (open, session not closed).
        $bundles = PlanItem::forUser($user->id)
            ->where('is_bundle', true)
            ->whereNull('session_closed_at')
            ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
            ->withCount(['members as members_total', 'members as members_done' => fn ($w) => $w->where('status', 'done')])
            ->orderBy('date')->orderBy('id')
            ->limit(30)
            ->get(['id', 'user_id', 'title', 'date', 'expected_minutes', 'decision_status']);

        return response()->json([
            'ok' => true,
            'goal_tasks' => $goalTasks,
            'overdue' => $overdue,
            'bundles' => $bundles,
        ]);
    }
}
