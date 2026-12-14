<?php

namespace App\Http\Controllers;

use App\Models\ChecklistItem;
use App\Models\JournalEntry;
use App\Models\Law;
use App\Models\LawEvent;
use App\Models\Project;
use App\Models\Routine;
use App\Models\RoutineCheckitemCompletion;
use App\Models\RoutineChecklistItem;
use App\Models\RoutineCompletion;
use App\Models\RoutineLog;
use App\Models\RoutineNote;
use App\Models\RoutineViolation;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\WorkoutDay;
use App\Models\WorkoutSession;
use App\Services\LawEventService;
use App\Support\FeatureAvailability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class PlannerController extends Controller
{
    private const PRIORITY_ORDER = ['high' => 0, 'medium' => 1, 'low' => 2];

    public function index(Request $request)
    {
        $user = Auth::user();
        $view = in_array($request->input('view'), ['day', 'week', 'month'], true)
            ? $request->input('view')
            : 'day';
        $date = $this->parseDate($request->input('date'));

        return match ($view) {
            'week' => $this->weekView($user, $date),
            'month' => $this->monthView($user, $date),
            default => $this->dayView($user, $date),
        };
    }

    private function dayView($user, Carbon $date)
    {
        $selected = $date->copy()->startOfDay();

        // MVP quarantine: skip laws queries & picker data when unpublished.
        $lawsEnabled = app(FeatureAvailability::class)->isEnabled('laws', $user);

        $tasks = Task::where('user_id', $user->id)
            ->whereDate('due_date', $selected->toDateString())
            ->where(function ($w) {
                $w->whereNull('project_id')
                  ->orWhereNotIn('project_id', Project::inactiveIds());
            })
            ->with('project:id,name')
            ->get();

        // S1′ union read (data only): active single-task PlanItems for the
        // day join by task_id (dedupe). Item wins as display source: the same
        // Task instance carries its start/end/zone as extra `planItem` relation.
        $this->mergePlanItems($user, $tasks, $selected->toDateString(), $selected->toDateString());
        $pending = $this->sortByPriority($tasks->where('status', '!=', 'completed')->values());
        $done = $tasks->where('status', 'completed')->values();

        // P2: one card per thing. The server keeps the legacy grid intact;
        // the client hides scheduled duplicates only after the fragment has
        // actually loaded (see tlx.js). tlx=0 disables the whole new block.
        $todayView = (string) request()->query('today_view', 'timeline');
        if (! in_array($todayView, ['today', 'timeline', 'tasks'], true)) {
            $todayView = 'timeline';
        }
        $tlxEnabled = (bool) request()->boolean('tlx', true);
        $legacyGrid = $todayView === 'tasks' || ! $tlxEnabled || (bool) request()->boolean('legacy_grid', false);
        $tlxDedupe = $todayView === 'timeline' && $tlxEnabled && ! $legacyGrid;
        $scheduledTaskIds = \App\Models\PlanItem::forUser($user->id)
            ->whereDate('date', $selected->toDateString())
            ->whereNotNull('task_id')
            ->whereNull('workout_day_id')
            ->where(function ($w) { $w->whereNull('is_bundle')->orWhere('is_bundle', false); })
            ->whereNotIn('decision_status', [\App\Models\PlanItem::DECISION_CANCELLED, \App\Models\PlanItem::DECISION_BACKLOG])
            ->pluck('task_id')->unique()->map(fn ($v) => (int) $v)->values()->all();
        $scheduledFlip = array_flip($scheduledTaskIds);
        $tlxScheduledTotal = $tasks->filter(fn ($t) => isset($scheduledFlip[(int) $t->id]))->count();
        $tlxHasWorkoutBlock = \App\Models\PlanItem::forUser($user->id)
            ->whereDate('date', $selected->toDateString())
            ->whereNotNull('workout_day_id')
            ->exists();

        $overdue = $this->sortByPriority(
            Task::where('user_id', $user->id)
                ->where('status', '!=', 'completed')
                ->whereDate('due_date', '<', $selected->toDateString())
                ->where(function ($w) use ($user) {
                    $w->whereNull('project_id')
                      ->orWhereHas('project', fn ($p) => $p->whereIn('id', Project::activeIdsForUser($user->id)));
                })
                ->with('project:id,name')
                ->get(),
            byDate: true
        );

        // S1′ union read: unresolved past PlanItems join the overdue strip.
        $this->mergePlanItems($user, $overdue, null, $selected->copy()->subDay()->toDateString(), true);
        $overdue = $this->sortByPriority($overdue->values(), byDate: true);

        // Single fetch for all routines + one batched completion/step fetch (no N+1).
        $routines = $this->fetchRoutines($user);
        $rangeStart = $selected->copy()->subYear()->startOfDay();
        $this->preloadRoutineCompletions($user->id, $routines, $rangeStart, $selected);
        $stepMap = $this->preloadStepCompletions($routines, $selected, $selected);
        $this->preloadRoutineLogs($user->id, $routines, $selected, $selected);
        $violationMap = $this->preloadRoutineViolations($user->id, $routines, $rangeStart, $selected);
        $this->preloadRoutineNotes($user->id, $routines, $selected, $selected);

        $routinesData = $this->splitRoutines($routines, $selected);
        $this->decorateHabitMetricsBulk($routinesData['today'], $selected, $stepMap, $violationMap);

        // Sort today's routines by their current active step's schedule.
        $routinesData['today'] = $routinesData['today']
            ->sortBy(fn ($r) => $r->sortKey())
            ->values();

        $totalEstimatedHours = $pending->sum(fn ($t) => (float) ($t->estimated_hours ?? 0));
        $dailyCapacityHours = 6.0;
        $capacityPercentage = min(round(($totalEstimatedHours / max($dailyCapacityHours, 0.1)) * 100), 150);

        $todayWeekday = strtolower($selected->format('l'));
        // Only the ACTIVE plan is executable and visible in My Day.
        // Draft (or archived) plans never leak into the daily program.
        $activeWorkoutPlan = $user->workoutPlans()->where('status', 'active')->latest()->first();

        $todayWorkoutDay = null;
        $todayWorkoutSession = null;
        if ($activeWorkoutPlan) {
            $todayWorkoutDay = $activeWorkoutPlan->days()
                ->where('weekday', $todayWeekday)
                ->with(['exercises.exercise'])
                ->first();

            if ($todayWorkoutDay) {
                $todayWorkoutSession = WorkoutSession::where('user_id', $user->id)
                    ->where('workout_day_id', $todayWorkoutDay->id)
                    ->whereDate('workout_date', $selected->toDateString())
                    ->first();
            }
        }

        // Vue island bootstrap: the day task list renders reactively from this
        // state (same rows the Blade view prints, so first paint is identical).
        $periodMeta = collect(config('routines.periods', []))
            ->mapWithKeys(fn ($p, $k) => [$k => [
                'label' => __($p['label'] ?? $k),
                'icon' => $p['icon'] ?? 'bi-clock',
                'color' => $p['color'] ?? '#64748b',
            ]])->all();
        $periodMeta['anytime'] = ['label' => __('Anytime'), 'icon' => 'bi-inbox', 'color' => '#64748b'];
        $periodOrder = array_values(array_merge(array_keys(config('routines.periods', [])), ['anytime']));
        /* The task grid is not rendered in the Today filter, so the island
           bootstrap (one rendered view per pending task) is skipped there.
           With hundreds of open tasks this is the slowest part of the page. */
        $pendingApp = $todayView === 'today' ? [] : $pending->map(fn ($t) => [
            'id' => (int) $t->id,
            'group' => $t->time_period ?: 'anytime',
            'html' => view('planner._task-row', [
                'task' => $t, 'count' => true, 'postpone' => 'tomorrow', 'hideDue' => true, 'draggable' => true,
            ])->render(),
        ])->values();

        $nextUp = $todayView === 'today' ? null : $this->buildNextUp($pending, $routinesData['today'], $selected);

        return view('planner.index', [
            'view' => 'day',
            'date' => $selected,
            'isToday' => $selected->isSameDay(now()),
            'pending' => $pending,
            'done' => $done,
            'pendingApp' => $pendingApp,
            'periodMeta' => $periodMeta,
            'periodOrder' => $periodOrder,
            'overdue' => $overdue,
            'tlxScheduledTotal' => $tlxScheduledTotal ?? 0,
            'tlxScheduledIds' => $scheduledTaskIds ?? [],
            'tlxEnabled' => $tlxEnabled ?? true,
            'tlxDedupe' => $tlxDedupe ?? false,
            'legacyGrid' => $legacyGrid ?? false,
            'todayView' => $todayView ?? 'timeline',
            'tlxHasWorkoutBlock' => $tlxHasWorkoutBlock ?? false,
            'routines' => $routinesData['today'],
            'bucketWeek' => $routinesData['week'],
            'bucketMonth' => $routinesData['month'],
            'routineDone' => $routinesData['done'],
            'routineTotal' => $routinesData['total'],
            'totalEstimatedHours' => $totalEstimatedHours,
            'dailyCapacityHours' => $dailyCapacityHours,
            'capacityPercentage' => $capacityPercentage,
            'activeWorkoutPlan' => $activeWorkoutPlan,
            'todayWorkoutDay' => $todayWorkoutDay,
            'todayWorkoutSession' => $todayWorkoutSession,
            'dayLaws' => $lawsEnabled ? $this->dayLaws($user) : [],
            'lawStrip' => $lawsEnabled ? $this->lawStrip($user, $selected) : ['active' => 0, 'plus' => 0, 'minus' => 0, 'xp' => 0],
            'lawsEnabled' => $lawsEnabled,
            'nextUp' => $nextUp,
            'quickProjects' => Project::where('user_id', $user->id)
                ->whereIn('id', Project::activeIdsForUser($user->id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'backlogProjects' => $this->backlogProjectOptions($user->id),
            'journalTodayCount' => JournalEntry::where('user_id', $user->id)
                ->whereDate('entry_date', $selected->toDateString())
                ->count(),
            'journalTodayLatest' => JournalEntry::where('user_id', $user->id)
                ->whereDate('entry_date', $selected->toDateString())
                ->latest('id')
                ->first(['id', 'title']),
            // Read-only weekly-plan indication for this day (Daily Execution link).
            'planDayCount' => \App\Models\PlanItem::forUser($user->id)
                ->whereDate('date', $selected->toDateString())
                ->count(),
        ]);
    }

    /**
     * Strip above My Day: live laws for the viewed date plus today's score.
     */
    private function lawStrip($user, Carbon $date): array
    {
        $selected = $date->toDateString();

        $events = LawEvent::where('user_id', $user->id)
            ->where('occurred_on', $selected)
            ->get(['direction', 'xp_delta']);

        $active = $user->laws()
            ->where('status', Law::STATUS_ACTIVE)
            ->get(['id', 'starts_on', 'ends_on'])
            ->filter(fn ($law) => ! $law->isExpired())
            ->count();

        return [
            'active' => $active,
            'plus' => $events->where('direction', 1)->count(),
            'minus' => $events->where('direction', -1)->count(),
            'xp' => (int) $events->sum('xp_delta'),
        ];
    }

    /**
     * Active, unexpired laws for the DayLog law picker (day view only).
     */
    private function dayLaws($user): array
    {
        return $user->laws()
            ->where('status', Law::STATUS_ACTIVE)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get(['id', 'title', 'coefficient', 'color', 'icon'])
            ->map(fn ($law) => [
                'id' => (int) $law->id,
                'title' => $law->title,
                'coefficient' => (int) $law->coefficient,
                'color' => $law->color ?: '#7c3aed',
                'icon' => $law->icon ?: 'bi-shield-check',
            ])
            ->all();
    }

    /**
     * AI Copilot: Optimize today's schedule across Morning, Afternoon, and Evening slots.
     */
    public function aiOptimize(Request $request)
    {
        $user = Auth::user();
        $tasks = Task::where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->where(function ($q) {
                $q->whereDate('due_date', today())
                    ->orWhereNull('due_date');
            })
            ->where(function ($w) {
                $w->whereNull('project_id')
                  ->orWhereNotIn('project_id', Project::inactiveIds());
            })
            ->get();

        if ($tasks->isEmpty()) {
            return response()->json([
                'ok' => true,
                'message' => __('No open tasks found for today to optimize. Add some tasks first!'),
                'count' => 0,
                'tasks' => [],
            ]);
        }

        $updates = [];
        foreach ($tasks as $task) {
            // S1′: same dates/periods as before, now also planting items.
            if ($task->priority === 'high' || ($task->estimated_hours ?? 0) >= 1.5) {
                $period = 'morning';
            } elseif ($task->priority === 'medium') {
                $period = 'afternoon';
            } else {
                $period = 'evening';
            }
            \App\Services\Plan\TaskSchedulingService::schedule(
                $user, $task, today()->toDateString(), ['period' => $period, 'source' => 'planner.aiOptimize']
            );
            $task->refresh();

            $updates[] = [
                'id' => $task->id,
                'title' => $task->title,
                'priority' => $task->priority,
                'time_period' => $task->time_period,
            ];
        }

        return response()->json([
            'ok' => true,
            'message' => __('Lina successfully organized your tasks for peak focus!'),
            'briefing' => __('Prioritized :count tasks: High-impact deep work assigned to Morning, execution to Afternoon, and light admin tasks to Evening.', ['count' => count($updates)]),
            'count' => count($updates),
            'tasks' => $updates,
        ]);
    }

    private function weekView($user, Carbon $date)
    {
        $start = $date->copy()->startOfWeek(Carbon::SATURDAY)->startOfDay();
        $end = $start->copy()->addDays(6);

        $tasks = Task::where('user_id', $user->id)
            ->whereBetween('due_date', [$start->toDateString(), $end->toDateString()])
            ->where(function ($w) {
                $w->whereNull('project_id')
                  ->orWhereNotIn('project_id', Project::inactiveIds());
            })
            ->with('project:id,name')
            ->get();

        // Fetch routines once for the whole week; ring stays enabled via bulk maps.
        $routines = $this->fetchRoutines($user);
        $rangeStart = $start->copy()->subYear()->startOfDay();
        $this->preloadRoutineCompletions($user->id, $routines, $rangeStart, $end);
        $stepMap = $this->preloadStepCompletions($routines, $start, $end);
        $this->preloadRoutineLogs($user->id, $routines, $start, $end);
        $violationMap = $this->preloadRoutineViolations($user->id, $routines, $rangeStart, $end);
        $this->preloadRoutineNotes($user->id, $routines, $start, $end);

        $periodOrder = array_keys(config('routines.periods', []));
        $days = [];
        // S1′ union read (one extra query for the whole range, data only).
        $rangeItems = $this->planItemsForRange($user, $start->toDateString(), $end->toDateString(), false);
        // P4: plan chips for the week columns (one extra query for the
        // range): standalone/bundle/workout allocations with a clock.
        // Task-linked rows already present via $dayTasks are skipped
        // (dedupe by task_id, same rule as P2).
        $chipItems = \App\Models\PlanItem::forUser($user->id)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereNotIn('decision_status', [\App\Models\PlanItem::DECISION_CANCELLED, \App\Models\PlanItem::DECISION_BACKLOG])
            ->with(['task:id,status,title'])
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->get();
        for ($i = 0; $i < 7; $i++) {
            $day = $start->copy()->addDays($i);
            $dayTasks = $tasks->filter(
                fn ($t) => $t->due_date && Carbon::parse($t->due_date)->isSameDay($day)
            );
            $this->attachPlanItems($user, $dayTasks, $rangeItems->where(
                fn ($pi) => $pi->date && Carbon::parse($pi->date)->isSameDay($day)
            )->values());
            $dayRoutines = $this->splitRoutines($routines, $day);
            // Clone per day: the same routine instance (e.g. a daily one like
            // Cobra Pose) occurs on several days, and decorateHabitMetricsBulk
            // mutates ringSteps/logValues/ring in place. Without cloning, every
            // day column would render the LAST decorated day's state (e.g. Thu
            // showing Fri's empty steps even though Thu step 1 was logged).
            $todayRoutines = $dayRoutines['today']->map(fn ($r) => clone $r);
            $this->decorateHabitMetricsBulk($todayRoutines, $day, $stepMap, $violationMap);
            $todayRoutines = $todayRoutines
                ->sortBy(fn ($r) => $r->sortKey())
                ->values();
            // Group tasks by time-of-day section (periods first, Anytime last).
            $byPeriod = $dayTasks->groupBy(fn ($t) => $t->time_period ?: 'anytime');
            $groups = [];
            foreach ($periodOrder as $key) {
                if (! $byPeriod->has($key)) {
                    continue;
                }
                $p = config("routines.periods.{$key}");
                $groups[] = [
                    'key' => $key,
                    'label' => $p['label'],
                    'icon' => $p['icon'],
                    'color' => $p['color'],
                    'tasks' => $this->sortByPriority($byPeriod->get($key)->values()),
                ];
            }
            if ($byPeriod->has('anytime')) {
                $groups[] = [
                    'key' => 'anytime',
                    'label' => 'Anytime',
                    'icon' => 'bi-inbox',
                    'color' => '#64748b',
                    'tasks' => $this->sortByPriority($byPeriod->get('anytime')->values()),
                ];
            }
            $days[] = [
                'date' => $day,
                'tasks' => $this->sortByPriority($dayTasks->values()),
                'groups' => $groups,
                'openCount' => $dayTasks->where('status', '!=', 'completed')->count(),
                'doneCount' => $dayTasks->where('status', 'completed')->count(),
                'planChips' => $this->planChipsForDay($dayTasks, $chipItems, $day),
                'routines' => $todayRoutines,
                'routineDone' => $dayRoutines['done'],
                'routineTotal' => $dayRoutines['total'],
            ];
        }

        return view('planner.index', [
            'view' => 'week',
            'date' => $date->copy(),
            'start' => $start,
            'end' => $end,
            'days' => $days,
            'isToday' => now()->between($start->copy()->startOfDay(), $end->copy()->endOfDay()),
            'backlogProjects' => $this->backlogProjectOptions($user->id),
            'activeWorkoutPlan' => $this->activeWorkoutPlanFor($user),
            'workoutWeek' => $this->workoutWeekFor($user, $start),
        ]);
    }

    /**
     * Month overview: a compact calendar grid. Each cell aggregates that
     * day's tasks (open/done + a few titles) and routine occurrences
     * (scheduled vs completed) so the whole month fits on one screen.
     * Cells link through to the day view for actual planning.
     */
    private function monthView($user, Carbon $date)
    {
        $monthStart = $date->copy()->startOfMonth()->startOfDay();
        $monthEnd = $date->copy()->endOfMonth()->startOfDay();

        // Saturday-first grid (matches the week view), 4–6 rows.
        $gridStart = $monthStart->copy()->startOfWeek(Carbon::SATURDAY)->startOfDay();
        $leadDays = $gridStart->diffInDays($monthStart);
        $weeks = (int) ceil(($leadDays + $monthStart->daysInMonth) / 7);
        $gridEnd = $gridStart->copy()->addDays($weeks * 7 - 1)->startOfDay();

        // One task query for the whole grid.
        $tasksByDate = Task::where('user_id', $user->id)
            ->whereBetween('due_date', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->where(function ($w) {
                $w->whereNull('project_id')
                  ->orWhereNotIn('project_id', Project::inactiveIds());
            })
            ->orderBy('due_date')
            ->get(['id', 'title', 'status', 'priority', 'due_date'])
            ->groupBy(fn ($t) => Carbon::parse($t->due_date)->toDateString());

        // P4: standalone/bundle allocations have no task row — count them
        // (one grouped query) so the day counters include PlanItems.
        $extraByDate = \App\Models\PlanItem::forUser($user->id)
            ->whereBetween('date', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->whereNull('task_id')
            ->whereNull('workout_day_id')
            ->whereNotIn('decision_status', [\App\Models\PlanItem::DECISION_CANCELLED, \App\Models\PlanItem::DECISION_BACKLOG])
            ->get(['date', 'title'])
            ->groupBy(fn ($pi) => $pi->date instanceof Carbon ? $pi->date->toDateString() : substr((string) $pi->date, 0, 10));

        // One routine fetch + one completions query, then pure-PHP math.
        $routines = $user->routines()->active()->get(['id', 'user_id', 'frequency', 'days', 'month_days', 'every_n_days', 'created_at']);
        $this->preloadRoutineCompletions($user->id, $routines, $gridStart, $gridEnd);

        $occurrencesByDate = [];
        foreach ($routines as $routine) {
            foreach ($routine->occurrenceDates($gridStart, $gridEnd) as $key) {
                $occurrencesByDate[$key] = ($occurrencesByDate[$key] ?? 0) + 1;
            }
        }
        // Done routines per day: a routine counts once per day it both occurs
        // on and has a done completion for.
        $doneByDate = [];
        foreach ($routines as $routine) {
            $done = array_flip($routine->completionDateKeys($gridStart, $gridEnd));
            foreach ($routine->occurrenceDates($gridStart, $gridEnd) as $key) {
                if (isset($done[$key])) {
                    $doneByDate[$key] = ($doneByDate[$key] ?? 0) + 1;
                }
            }
        }

        $today = today()->toDateString();
        $days = [];
        // S1′ union read (one extra query for the whole grid, data only).
        $gridItems = $this->planItemsForRange($user, $gridStart->toDateString(), $gridEnd->toDateString(), false);
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $key = $cursor->toDateString();
            $dayTasks = $tasksByDate->get($key, collect());
            $this->attachPlanItems($user, $dayTasks, $gridItems->where(
                fn ($pi) => $pi->date && Carbon::parse($pi->date)->toDateString() === $key
            )->values());
            $open = $dayTasks->where('status', '!=', 'completed')->values();
            // P4: standalone/bundle allocations join the counters (no task row).
            $extra = $extraByDate->get($key, collect());
            $openCount = $open->count() + $extra->count();
            $titles = $open->take(2)->pluck('title')->merge($extra->take(max(0, 2 - min(2, $open->count())))->map(fn ($pi) => $pi->title ?? __('Planned')))->values()->all();

            $days[] = [
                'date' => $cursor->copy(),
                'key' => $key,
                'inMonth' => $cursor->month === $monthStart->month,
                'isToday' => $key === $today,
                'tasksOpen' => $openCount,
                'tasksDone' => $dayTasks->count() - $open->count(),
                'taskTitles' => array_slice($titles, 0, 2),
                'taskExtra' => max(0, $openCount - 2),
                'routinesTotal' => $occurrencesByDate[$key] ?? 0,
                'routinesDone' => $doneByDate[$key] ?? 0,
            ];
            $cursor->addDay();
        }

        // Month-scope totals (padding days excluded) for the stats strip.
        $monthDays = array_filter($days, fn ($d) => $d['inMonth']);
        $monthTasksOpen = array_sum(array_column($monthDays, 'tasksOpen'));
        $monthTasksDone = array_sum(array_column($monthDays, 'tasksDone'));
        $monthRoutinesTotal = array_sum(array_column($monthDays, 'routinesTotal'));
        $monthRoutinesDone = array_sum(array_column($monthDays, 'routinesDone'));

        return view('planner.index', [
            'view' => 'month',
            'date' => $date->copy(),
            'monthStart' => $monthStart,
            'monthEnd' => $monthEnd,
            'monthDays' => $days,
            'monthStats' => [
                'tasksOpen' => $monthTasksOpen,
                'tasksDone' => $monthTasksDone,
                'routinesDone' => $monthRoutinesDone,
                'routinesTotal' => $monthRoutinesTotal,
            ],
            'backlogProjects' => $this->backlogProjectOptions($user->id),
        ]);
    }

    /**
     * The single executable workout plan: only a plan with status
     * "active" ever appears in the daily/weekly program.
     */
    private function activeWorkoutPlanFor($user)
    {
        return $user->workoutPlans()->where('status', 'active')->latest()->first();
    }

    /**
     * Active plan's seven days keyed by date string for the week grid.
     *
     * @return array<string, WorkoutDay|null>
     */
    private function workoutWeekFor($user, Carbon $start): array
    {
        $plan = $this->activeWorkoutPlanFor($user);
        if (! $plan) {
            return [];
        }

        $byWeekday = $plan->days()->with(['exercises.exercise'])->get()->keyBy('weekday');
        $week = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $start->copy()->addDays($i);
            $week[$day->toDateString()] = $byWeekday->get(strtolower($day->format('l')));
        }

        return $week;
    }

    public function toggleTask(Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        $completed = $task->status !== 'completed';
        if ($completed && $task->hasIncompleteDescendants()) {
            return response()->json([
                'ok' => false,
                'message' => __('Complete all subtasks before completing this task.'),
            ], 422);
        }
        $task->status = $completed ? 'completed' : 'to_do';
        $task->completed_at = $completed ? now() : null;
        // Completing closes the loop: any earlier fail marker is cleared.
        if ($completed) {
            $task->failed_at = null;
            $task->fail_note = null;
        }
        $task->save();
        if (! $completed) {
            $task->reopenCompletedAncestors();
        }

        // H3: ticking a task that has a plan item for its day always records
        // work (timer data when measured, otherwise the planned duration).
        $entry = null;
        if ($completed && $task->due_date) {
            $planItem = \App\Services\Plan\TaskSchedulingService::activeItemFor((int) Auth::id(), (int) $task->id, $task->due_date->toDateString());
            if ($planItem) {
                $entry = \App\Services\Plan\ExecutionRecorder::recordCompletion(Auth::user(), $planItem, $task);
            }
        }

        app(LawEventService::class)->syncTaskTree($task);

        return response()->json([
            'ok' => true,
            'status' => $task->status,
            'completed' => $completed,
            'entry' => \App\Services\Plan\ExecutionRecorder::payload($entry),
            'completed_at' => $task->completed_at?->toIso8601String(),
        ]);
    }

    /**
     * Finish a study session in one tap: optionally record studied pages as a
     * study TimeEntry (tasks.weight is NEVER overwritten; planned target lives
     * in tasks.planned_pages), complete the task, and stop any running timer
     * on it so the focus minutes land in the reports.
     *
     * Attribution is deterministic:
     * - The only entries ever annotated are the ones stopped by THIS request.
     * - Exactly one stopped entry + study data -> annotate it (duration kept verbatim).
     * - Zero or 2+ stopped entries + study data -> create one new study entry.
     * - Timer duration is authoritative: a conflicting manual duration 422s instead
     *   of silently overwriting actual timer data.
     */
    public function completeStudy(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        if ($task->hasIncompleteDescendants()) {
            return response()->json([
                'ok' => false,
                'message' => __('Complete all subtasks before completing this task.'),
            ], 422);
        }

        $data = $request->validate([
            'pages' => 'nullable|numeric|min:0|max:99',
            'duration_minutes' => 'nullable|numeric|min:0|max:100000',
            'activity_type' => ['nullable', Rule::in(TimeEntry::STUDY_ACTIVITIES)],
        ]);

        $hasStudyData = (array_key_exists('pages', $data) && $data['pages'] !== null)
            || (array_key_exists('duration_minutes', $data) && $data['duration_minutes'] !== null)
            || ! empty($data['activity_type']);

        \App\Services\Study\TaskCompletionService::complete($task);

        $stoppedSeconds = 0;
        $stopped = [];
        $active = TimeEntry::where('user_id', Auth::id())
            ->where('task_id', $task->id)
            ->whereIn('status', [TimeEntry::STATUS_RUNNING, TimeEntry::STATUS_PAUSED])
            ->get();
        foreach ($active as $entry) {
            $entry->stop();
            $stopped[] = $entry->fresh();
            $stoppedSeconds += (int) ($entry->duration_seconds ?? 0);
        }

        $studyEntry = null;
        if ($hasStudyData) {
            $pages = array_key_exists('pages', $data) && $data['pages'] !== null
                ? round((float) $data['pages'], 1) : null;
            $activity = $data['activity_type'] ?? null;

            if (count($stopped) === 1) {
                // Deterministic reuse: the entry stopped by this request.
                // Timer duration wins; a conflicting manual duration is rejected.
                $candidate = $stopped[0];
                if (array_key_exists('duration_minutes', $data) && $data['duration_minutes'] !== null) {
                    $supplied = (int) round((float) $data['duration_minutes'] * 60);
                    $actual = (int) ($candidate->duration_seconds ?? 0);
                    if (abs($supplied - $actual) > 60) {
                        return response()->json([
                            'ok' => false,
                            'message' => __('The supplied duration conflicts with the recorded timer duration. Record a separate study session instead.'),
                        ], 422);
                    }
                }
                $candidate->update([
                    'is_study' => true,
                    'pages_read' => $pages ?? $candidate->pages_read,
                    'activity_type' => $activity ?? $candidate->activity_type,
                ]);
                $studyEntry = $candidate->fresh();
            } else {
                // Zero or ambiguous (2+) timer entries: never guess, create one row.
                $minutes = array_key_exists('duration_minutes', $data) && $data['duration_minutes'] !== null
                    ? (float) $data['duration_minutes'] : 0.0;
                $seconds = (int) round($minutes * 60);
                $end = now();
                $studyEntry = TimeEntry::create([
                    'user_id' => Auth::id(),
                    'project_id' => $task->project_id,
                    'task_id' => $task->id,
                    'started_at' => (clone $end)->subSeconds($seconds),
                    'ended_at' => $end,
                    'duration_seconds' => $seconds,
                    'status' => TimeEntry::STATUS_STOPPED,
                    'is_study' => true,
                    'pages_read' => $pages,
                    'activity_type' => $activity,
                ]);
                $stoppedSeconds += $seconds;
            }
        }

        $goal = null;
        $project = $task->project()->first(['id', 'user_id', 'daily_goal_value', 'daily_goal_unit']);
        if ($project && $project->hasDailyGoal()) {
            $progress = $project->dailyGoalProgress();
            $goal = [
                'project_id' => $project->id,
                'label' => $project->dailyGoalLabel($progress),
                'percent' => $progress['percent'],
                'remaining' => $progress['remaining'],
                'met' => $progress['met'],
            ];
        }

        return response()->json([
            'ok' => true,
            'status' => $task->status,
            'completed' => true,
            'completed_at' => $task->completed_at?->toIso8601String(),
            'pages' => $task->fresh()->actualStudyPages(),
            'weight' => $task->weight,
            'study_entry_id' => $studyEntry?->id,
            'study' => \App\Http\Controllers\StudySessionController::studyPayload($task->fresh()),
            'stopped_seconds' => $stoppedSeconds,
            'goal' => $goal,
        ]);
    }

    /**
     * Mark a task as failed ("won't do it") with an optional note and an
     * optional reschedule date chosen on the spot. The task renders red with
     * its note until it is undone or completed.
     */
    public function failTask(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);
        abort_if($task->status === 'completed', 422, __('Completed tasks cannot be marked as failed.'));

        $data = $request->validate([
            'note' => 'nullable|string|max:2000',
            'reschedule_date' => 'nullable|date',
        ]);

        $task->fail($data['note'] ?? null, $data['reschedule_date'] ?? null);

        app(LawEventService::class)->syncTaskTree($task);

        return response()->json([
            'ok' => true,
            'failed' => true,
            'failed_at' => $task->failed_at?->toIso8601String(),
            'fail_note' => $task->fail_note,
            'due_date' => $task->due_date?->toDateString(),
            'rescheduled' => ! empty($data['reschedule_date']),
        ]);
    }

    /**
     * Undo a task fail marker (note is cleared too).
     */
    public function unfailTask(Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        $task->unfail();

        app(LawEventService::class)->syncTaskTree($task);

        return response()->json([
            'ok' => true,
            'failed' => false,
            'due_date' => $task->due_date?->toDateString(),
        ]);
    }

    /**
     * Reschedule a task straight from My Day: push to tomorrow, pull an
     * overdue task back to today, or drop its due date entirely.
     */
    public function postponeTask(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        $data = $request->validate([
            'action' => ['required', Rule::in(['tomorrow', 'today', 'clear', 'restore'])],
            'due_date' => ['nullable', 'date'],
        ]);
        $action = $data['action'];

        $previous = $task->due_date?->toDateString();
        $base = $task->due_date && $task->due_date->gt(today()) ? $task->due_date : today();

        // S1′: every date move flows through the single scheduling point.
        if ($action === 'clear') {
            \App\Services\Plan\TaskSchedulingService::clear(Auth::user(), $task);
            $task->refresh();
        } else {
            $target = match ($action) {
                'tomorrow' => $base->copy()->addDay()->toDateString(),
                'today' => today()->toDateString(),
                'restore' => ($data['due_date'] ?? null) ? Carbon::parse($data['due_date'])->toDateString() : null,
            };
            if ($target === null) {
                \App\Services\Plan\TaskSchedulingService::clear(Auth::user(), $task);
                $task->refresh();
            } else {
                \App\Services\Plan\TaskSchedulingService::reschedule(
                    Auth::user(), $task, $target, ['source' => 'planner.postpone', 'reason' => 'postpone']
                );
                $task->refresh();
            }
        }

        // Pulling into the day means the row must reappear in the task groups.
        if ($action === 'today') {
            $task->load('project:id,name');

            return response()->json([
                'ok' => true,
                'action' => $action,
                'due_date' => $task->due_date,
                'previous_due_date' => $previous,
                'group' => $task->time_period ?: 'anytime',
                'row_html' => view('planner._task-row', [
                    'task' => $task,
                    'count' => true,
                    'postpone' => 'tomorrow',
                    'hideDue' => true,
                    'draggable' => true,
                ])->render(),
            ]);
        }

        return response()->json([
            'ok' => true,
            'action' => $action,
            'due_date' => $task->due_date,
            'previous_due_date' => $previous,
        ]);
    }

    /**
     * Schedule an existing task onto any day (+ optional time section).
     * Powers the week view "add existing / move to day" flows.
     */
    public function scheduleTask(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        $periodKeys = array_keys(config('routines.periods', []));
        $data = $request->validate([
            'due_date' => 'required|date',
            'time_period' => 'nullable|in:'.implode(',', $periodKeys),
        ]);

        // G1: parents auto-bundle via the unified service (no 422). The
        // parent's own due_date stays untouched; bundle html is empty and
        // callers refresh the day/fragment when `bundle` is true.
        if (\App\Models\Task::where('parent_id', $task->id)->exists()) {
            $items = \App\Services\Plan\AddToPlanService::add(
                Auth::user(),
                [(int) $task->id],
                Carbon::parse($data['due_date'])->toDateString(),
                null,
                null,
                null,
                'auto',
                $opts['period'] ?? null
            );
            abort_if($items === [], 422, __('No open topics to bundle.'));
            $created = $items[0];
            $task->refresh()->load('project:id,name');

            return response()->json([
                'ok' => true,
                'id' => $task->id,
                'task' => ['id' => $task->id, 'title' => $task->title],
                'group' => $task->time_period ?: 'anytime',
                'due_date' => $created->date->toDateString(),
                'bundle' => (bool) $created->is_bundle,
                'item_id' => $created->id,
                'items' => collect($items)->map(fn ($i) => ['id' => $i->id, 'is_bundle' => (bool) $i->is_bundle, 'date' => $i->date->toDateString()])->values(),
                'html' => '',
            ]);
        }

        // S1′: schedule via the single point (writes task + item together).
        $opts = ['source' => 'planner.schedule'];
        if (array_key_exists('time_period', $request->all())) {
            $opts['period'] = $data['time_period'];
        }
        \App\Services\Plan\TaskSchedulingService::schedule(
            Auth::user(), $task, Carbon::parse($data['due_date'])->toDateString(), $opts
        );
        $task->refresh()->load('project:id,name');

        $weekView = $request->input('view') !== 'day';

        return response()->json([
            'ok' => true,
            'id' => $task->id,
            'task' => ['id' => $task->id, 'title' => $task->title],
            'group' => $task->time_period ?: 'anytime',
            'due_date' => $task->due_date->toDateString(),
            'html' => $weekView
                ? view('planner._week-task', ['task' => $task, 'currentDate' => $task->due_date->toDateString()])->render()
                : view('planner._task-row', ['task' => $task, 'count' => true, 'postpone' => 'tomorrow', 'hideDue' => true, 'draggable' => true])->render(),
        ]);
    }

    /**
     * Add-existing-task picker: open tasks that are unscheduled (no due
     * date), overdue (due before today) or have no time set (neither a
     * time-of-day period nor an exact due time). Searchable + filterable by
     * project (a project filter also covers its sub-projects). Tasks already
     * sitting on the target day are excluded. Feeds the day "add existing
     * tasks" modal and the week view picker.
     */
    public function backlog(Request $request)
    {
        $user = Auth::user();
        $q = trim((string) $request->input('q', ''));
        $today = today()->toDateString();

        $query = Task::where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->where(function ($w) use ($today) {
                $w->whereNull('due_date')
                    ->orWhereDate('due_date', '<', $today)
                    ->orWhere(function ($w) {
                        $w->whereNull('time_period')->whereNull('due_time');
                    });
            })
            ->with('project:id,name')
            ->where(function ($w) use ($user) {
                // Never offer tasks that belong to inactive (completed/closed) projects.
                $w->whereNull('project_id')
                  ->orWhereNotIn('project_id', Project::inactiveIds());
            });
        if ($q !== '') {
            $query->where('title', 'like', "%{$q}%");
        }

        // Project filter: 'none' = unassigned, numeric id = that project
        // plus every descendant (sub-project) underneath it.
        $projectFilter = $request->input('project_id');
        if ($projectFilter === 'none') {
            $query->whereNull('project_id');
        } elseif (is_numeric($projectFilter) && (int) $projectFilter > 0) {
            $root = Project::where('user_id', $user->id)->whereKey((int) $projectFilter)->first();
            if (! $root) {
                return response()->json(['ok' => false, 'message' => __('Project not found.')], 422);
            }
            $query->whereIn('project_id', $this->projectTreeIds($user->id, (int) $root->id));
        }

        // Don't offer tasks already scheduled on the target day.
        $target = null;
        if ($request->filled('date')) {
            try {
                $target = Carbon::parse($request->input('date'))->toDateString();
            } catch (\Throwable $e) {
                $target = null;
            }
        }
        if ($target) {
            $query->where(function ($w) use ($target) {
                $w->whereNull('due_date')->orWhereDate('due_date', '!=', $target);
            });
        }

        $tasks = $query
            ->orderByRaw('due_date IS NULL, due_date ASC')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'ok' => true,
            'tasks' => $tasks->map(function ($t) use ($today) {
                $due = $t->due_date ? Carbon::parse($t->due_date)->startOfDay() : null;

                return [
                    'id' => $t->id,
                    'title' => $t->title,
                    'project' => $t->project?->name,
                    'project_id' => $t->project_id,
                    'priority' => $t->priority,
                    'time_period' => $t->time_period,
                    'due_date' => $due?->toDateString(),
                    'due_label' => $due ? $due->diffForHumans() : __('No date'),
                    'is_overdue' => (bool) ($due && $due->lt($today)),
                    'has_time' => $t->time_period !== null || $t->due_time !== null,
                ];
            })->values(),
        ]);
    }

    /**
     * Flat project options for the backlog picker (id, name, parent_id so
     * the view can render the tree indented, sub-projects included).
     */
    private function backlogProjectOptions(int $userId): Collection
    {
        $today = today()->toDateString();

        // Active projects only (completed/closed are not offered).
        $projects = Project::where('user_id', $userId)
            ->whereIn('id', Project::activeIdsForUser($userId))
            ->get(['id', 'name', 'parent_id', 'sort_order']);

        $activeIds = $projects->pluck('id')->map(fn ($id) => (int) $id)->flip();

        // Count backlog-eligible open tasks per project (direct count).
        $directCounts = Task::where('user_id', $userId)
            ->where('status', '!=', 'completed')
            ->where(function ($w) use ($today) {
                $w->whereNull('due_date')
                  ->orWhereDate('due_date', '<', $today)
                  ->orWhere(function ($w) {
                      $w->whereNull('time_period')->whereNull('due_time');
                  });
            })
            ->whereNotNull('project_id')
            ->selectRaw('project_id, COUNT(*) as c')
            ->groupBy('project_id')
            ->pluck('c', 'project_id');

        // Children map among *active* projects only (inactive parents are roots).
        $children = [];
        foreach ($projects as $p) {
            $pid = (int) $p->id;
            $parent = (int) ($p->parent_id ?? 0);
            $effectiveParent = ($parent && isset($activeIds[$parent])) ? $parent : 0;
            $children[$effectiveParent][] = $p;
        }

        // Subtree eligible-task count (memoized).
        $subtreeCount = null;
        $subtreeCount = function (int $id) use (&$subtreeCount, $children, $directCounts): int {
            static $memo = [];
            if (isset($memo[$id])) {
                return $memo[$id];
            }
            $total = (int) ($directCounts[$id] ?? 0);
            foreach ($children[$id] ?? [] as $child) {
                $total += $subtreeCount((int) $child->id);
            }
            return $memo[$id] = $total;
        };

        // Only projects whose subtree has at least one eligible open task.
        $eligibleProjects = $projects->filter(fn ($p) => $subtreeCount((int) $p->id) > 0);

        // Rebuild children map after filtering? Keep original tree but skip ineligible leaves.
        // Flatten in DFS order, sorted by sort_order then name.
        $sortNodes = function (array $nodes): array {
            usort($nodes, fn ($a, $b) => [$a->sort_order ?? 0, $a->name] <=> [$b->sort_order ?? 0, $b->name]);
            return $nodes;
        };

        $options = [];
        $flatten = null;
        $flatten = function (array $nodes, int $depth, array $path, ?int $rootId) use (&$flatten, $sortNodes, $subtreeCount, &$options, $children): void {
            foreach ($sortNodes($nodes) as $node) {
                $id = (int) $node->id;
                $crumbs = array_merge($path, [$node->name]);
                $rid = $rootId ?? $id;
                $options[] = (object) [
                    'id' => $id,
                    'name' => $node->name,
                    'parent_id' => $node->parent_id,
                    'depth' => $depth,
                    'path' => implode(' / ', $crumbs),
                    'root_id' => $rid,
                    'subtree_task_count' => $subtreeCount($id),
                ];
                $flatten($children[$id] ?? [], $depth + 1, $crumbs, $rid);
            }
        };

        $rootNodes = $sortNodes($children[0] ?? []);
        // Orphaned cycles / nodes whose parent is inactive are already in children[0].
        $flatten($rootNodes, 0, [], null);

        // Drop ineligible projects from the flattened list (post-filter by count).
        $filtered = array_values(array_filter($options, fn ($o) => $o->subtree_task_count > 0));

        return collect($filtered);
    }

    /**
     * A project id plus every descendant id below it (sub-projects),
     * scoped to the user. Iterative with a guard against deep chains.
     *
     * @return array<int>
     */
    private function projectTreeIds(int $userId, int $rootId): array
    {
        $ids = [$rootId];
        $stack = [$rootId];
        $guard = 0;
        while (! empty($stack) && $guard++ < 1000) {
            $children = Project::where('user_id', $userId)
                ->whereIn('parent_id', $stack)
                ->pluck('id')
                ->all();
            $stack = array_diff($children, $ids);
            $ids = array_merge($ids, $stack);
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Inline title edit from My Day (double-click).
     */
    public function renameTask(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        $data = $request->validate([
            'title' => 'required|string|max:255',
        ]);

        $task->update(['title' => trim($data['title'])]);

        return response()->json(['ok' => true, 'title' => $task->title]);
    }

    /**
     * P2: lightweight counts for the day header (no reload).
     * Legacy counts by default; dedupe=1 applies the P2 filter after the
     * fragment has loaded (client asks for it post-success).
     * GET /planner/day-counts?date=&dedupe=1 → {ok, pending, done, overdue, scheduled}
     */
    public function dayCounts(Request $request)
    {
        $user = Auth::user();
        $selected = $this->parseDate($request->input('date'))->copy()->startOfDay();
        $dedupe = $request->boolean('dedupe', false)
            && $request->boolean('tlx', true)
            && ! $request->boolean('legacy_grid', false);
        $legacy = ! $dedupe;

        $dayTasks = Task::where('user_id', $user->id)
            ->whereDate('due_date', $selected->toDateString())
            ->where(function ($w) {
                $w->whereNull('project_id')
                  ->orWhereNotIn('project_id', Project::inactiveIds());
            })->get(['id', 'status']);

        $scheduledIds = \App\Models\PlanItem::forUser($user->id)
            ->whereDate('date', $selected->toDateString())
            ->whereNotNull('task_id')
            ->whereNull('workout_day_id')
            ->where(function ($w) { $w->whereNull('is_bundle')->orWhere('is_bundle', false); })
            ->whereNotIn('decision_status', [\App\Models\PlanItem::DECISION_CANCELLED, \App\Models\PlanItem::DECISION_BACKLOG])
            ->pluck('task_id')->unique()->map(fn ($v) => (int) $v)->values()->all();
        $flip = array_flip($scheduledIds);
        $scheduled = $legacy ? 0 : $dayTasks->filter(fn ($t) => isset($flip[(int) $t->id]))->count();
        if (! $legacy && $scheduledIds !== []) {
            $dayTasks = $dayTasks->reject(fn ($t) => isset($flip[(int) $t->id]))->values();
        }
        $pending = $dayTasks->where('status', '!=', 'completed')->count();
        $done = $dayTasks->where('status', 'completed')->count();

        $overdueTaskIds = Task::where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->whereDate('due_date', '<', $selected->toDateString())
            ->where(function ($w) use ($user) {
                $w->whereNull('project_id')
                  ->orWhereHas('project', fn ($p) => $p->whereIn('id', Project::activeIdsForUser($user->id)));
            })->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
        $pastItemTaskIds = \App\Models\PlanItem::forUser($user->id)
            ->where('decision_status', \App\Models\PlanItem::DECISION_PENDING)
            ->whereDate('date', '<', $selected->toDateString())
            ->whereNotNull('task_id')
            ->whereNull('workout_day_id')
            ->pluck('task_id')->unique()->map(fn ($v) => (int) $v)->values()->all();
        $overdue = count(array_unique(array_merge($overdueTaskIds, $pastItemTaskIds)));

        return response()->json([
            'ok' => true, 'date' => $selected->toDateString(),
            'pending' => $pending, 'done' => $done,
            'overdue' => $overdue, 'scheduled' => $scheduled,
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Quick estimate update from task row quick actions.
     */
    public function updateEstimate(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        $data = $request->validate([
            'estimated_hours' => ['required', 'numeric', 'min:0', 'max:999'],
        ]);

        $task->update(['estimated_hours' => (float) $data['estimated_hours']]);

        return response()->json([
            'ok' => true,
            'estimated_hours' => $task->estimated_hours,
            'estimated_label' => $task->estimatedLabel(),
        ]);
    }

    /**
     * One click: move every overdue open task to tomorrow.
     */
    public function postponeAllOverdue()
    {
        // S1′: each overdue task moves through the single scheduling point
        // (task date + structured item + history stay together).
        $moved = 0;
        $overdue = Task::where('user_id', Auth::id())
            ->where('status', '!=', 'completed')
            ->whereDate('due_date', '<', today())
            ->where(function ($w) {
                $w->whereNull('project_id')
                  ->orWhereNotIn('project_id', Project::inactiveIds());
            })
            ->get();
        foreach ($overdue as $task) {
            \App\Services\Plan\TaskSchedulingService::reschedule(
                Auth::user(), $task, today()->addDay()->toDateString(),
                ['source' => 'planner.postponeAll', 'reason' => 'postpone_all']
            );
            $moved++;
        }

        return response()->json(['ok' => true, 'moved' => $moved]);
    }

    /**
     * Persist My Day drag & drop: manual order inside a period group and,
     * when the row moved across groups, the new time period.
     */
    public function reorderTasks(Request $request)
    {
        $periodKeys = array_keys(config('routines.periods', []));

        $data = $request->validate([
            'items' => 'required|array|min:1|max:200',
            'items.*.id' => 'required|integer',
            'items.*.sort_order' => 'required|integer|min:0|max:99999',
            'items.*.time_period' => ['nullable', Rule::in($periodKeys)],
        ]);

        $tasks = Task::where('user_id', Auth::id())
            ->whereIn('id', collect($data['items'])->pluck('id'))
            ->where(function ($w) {
                $w->whereNull('project_id')
                  ->orWhereNotIn('project_id', Project::inactiveIds());
            })
            ->get()->keyBy('id');

        $updated = 0;
        foreach ($data['items'] as $item) {
            $task = $tasks->get($item['id']);
            if (! $task) {
                continue;
            }
            $task->sort_order = $item['sort_order'];
            if (array_key_exists('time_period', $item)) {
                // S1″: period moves flow through the single point so the
                // active same-day item mirrors period/zone; JSON unchanged.
                if ($task->time_period !== $item['time_period']) {
                    \App\Services\Plan\TaskSchedulingService::syncPeriod(Auth::user(), $task, $item['time_period']);
                } else {
                    $task->save();
                }
            } else {
                $task->save();
            }
            $updated++;
        }

        return response()->json(['ok' => true, 'updated' => $updated]);
    }

    /**
     * Toggle one checklist step of a task from My Day (ownership-checked).
     * The task auto-completes when its last step is ticked (and un-completes
     * when a step is unticked), mirroring routine step behavior.
     */
    public function toggleTaskCheckItem(Request $request, ChecklistItem $item)
    {
        abort_if($item->task->user_id !== Auth::id(), 403);

        $item->update(['completed' => ! $item->completed]);

        $task = $item->task;
        $items = $task->checklistItems()->get();
        $done = $items->where('completed', true)->count();
        $total = $items->count();
        $allDone = $total > 0 && $done === $total;

        if ($allDone && ! $task->hasIncompleteDescendants() && $task->status !== 'completed') {
            $task->status = 'completed';
            $task->completed_at = $task->completed_at ?? now();
            $task->save();
        } elseif (! $allDone && $task->status === 'completed') {
            $task->status = 'to_do';
            $task->completed_at = null;
            $task->save();
        }

        return response()->json([
            'ok' => true,
            'item_id' => $item->id,
            'completed' => (bool) $item->completed,
            'task_id' => $task->id,
            'task_completed' => $allDone,
            'steps_done' => $done,
            'steps_total' => $total,
        ]);
    }

    public function toggleRoutine(Request $request, Routine $routine)
    {
        abort_if($routine->user_id !== Auth::id(), 403);
        abort_if(! $routine->isActive(), 404);
        // Avoid habits have no check: a tick would mean doing the forbidden
        // thing. Slips are logged through the slip endpoint instead.
        abort_if($routine->isAvoid(), 422, 'Avoid habits cannot be checked off.');

        $date = $this->parseDate($request->input('date'));

        // A failed day reopens through ✗ first — a bare tick can never
        // silently convert it back to done.
        if (! $routine->completedOn($date)) {
            $this->abortIfDayClosed($routine, $date);

            // Tracked (input-based, not checkbox) routines can only complete
            // through logged numbers — a bare tick with no logged value must
            // never mark them done. Otherwise the day stays open (pending).
            // The only other way out is the explicit ✗ "did not do it".
            if ($routine->isTracked()) {
                $this->abortUnlessTrackedInputsLogged($routine, $date);
            }
        }

        $completed = $routine->toggleOn($date);

        /* Keep per-step completions in sync with the whole-routine toggle (batched). */
        $items = $routine->checklistItems()->orderBy('sort_order')->orderBy('id')->get();
        if ($items->isNotEmpty()) {
            $key = RoutineCheckitemCompletion::dateKey($date);
            $doneIds = RoutineCheckitemCompletion::whereIn('checklist_item_id', $items->pluck('id'))
                ->where('completed_date', $key)
                ->where('status', RoutineCheckitemCompletion::STATUS_DONE)
                ->pluck('checklist_item_id')
                ->map(fn ($id) => (int) $id)
                ->flip();

            foreach ($items as $item) {
                $isDone = isset($doneIds[(int) $item->id]);
                if ($isDone !== $completed) {
                    $item->toggleOn($date);
                }
            }
        }

        app(LawEventService::class)->syncRoutineOutcome($routine->fresh(), $date);

        return response()->json([
            'ok' => true,
            'completed' => $completed,
            'date' => $date->toDateString(),
            /* accurate streak so the UI never inflates counts client-side */
            'streak' => $routine->fresh()->streakStats($date)['current'],
            'items' => $items->map(fn ($it) => ['id' => $it->id, 'completed' => $completed])->values(),
        ]);
    }

    /**
     * Refuse a whole-routine tick when the day is already closed: either an
     * explicit skip row exists, or — for step routines — every step is
     * already resolved (done or skipped) so there is nothing to bulk-toggle.
     * Reopening happens step by step (unskip / log), never by re-ticking.
     */
    private function abortIfDayClosed(Routine $routine, Carbon $date): void
    {
        $key = $date->toDateString();

        $skipped = $routine->completions()
            ->where('user_id', $routine->user_id)
            ->where('completed_date', $key)
            ->where('status', RoutineCompletion::STATUS_SKIPPED)
            ->exists();
        abort_if($skipped, 422, 'Reopen the day first (undo the skip).');

        $items = $routine->checklistItems()->get();
        if ($items->isNotEmpty() && $items->every(fn ($it) => $it->completedOn($date) || $it->skippedOn($date))) {
            abort(422, 'All steps are already resolved.');
        }
    }

    /**
     * Guard for input-based routines: completing the whole routine with a
     * bare tick is refused unless the numbers behind it were actually logged.
     * Value mode needs its daily value; sets mode needs every step to carry
     * at least one logged set (mirrors the per-step tick guard).
     */
    private function abortUnlessTrackedInputsLogged(Routine $routine, Carbon $date): void
    {
        $key = $date->toDateString();

        if ($routine->tracking_mode === Routine::TRACKING_VALUE) {
            $hasValue = RoutineLog::where('user_id', $routine->user_id)
                ->where('routine_id', $routine->id)
                ->where('completed_date', $key)
                ->whereNull('checklist_item_id')
                ->exists();
            abort_if(! $hasValue, 422, 'Log a value for this routine first.');

            return;
        }

        if ($routine->tracking_mode === Routine::TRACKING_SETS) {
            $items = $routine->checklistItems()->get();
            // A sets routine with no steps has no inputs — checkbox still applies.
            if ($items->isEmpty()) {
                return;
            }
            $loggedItemIds = RoutineLog::where('user_id', $routine->user_id)
                ->where('routine_id', $routine->id)
                ->where('completed_date', $key)
                ->whereNotNull('checklist_item_id')
                ->distinct()
                ->pluck('checklist_item_id')
                ->map(fn ($id) => (int) $id)
                ->flip();
            $missing = $items->reject(fn ($it) => isset($loggedItemIds[(int) $it->id]))->count();
            abort_if($missing > 0, 422, 'Log the numbers for every step first.');
        }
    }

    /**
     * Mark a routine as "did not do it" for a date (or undo it). Lets a
     * missed day be recorded instead of silently staying open; skipped days
     * count as missed in streaks/rings but carry no completion timestamp.
     * Undoing an AUTO-closed day (all steps were skipped) also reopens the
     * step skips — otherwise the day would look untouched yet stay failed.
     */
    public function skipRoutine(Request $request, Routine $routine)
    {
        abort_if($routine->user_id !== Auth::id(), 403);
        abort_if(! $routine->isActive(), 404);
        // Avoid habits already track failure via slips; a ✗ would double-count.
        abort_if($routine->isAvoid(), 422, 'Avoid habits record slips instead of skips.');

        $data = $request->validate([
            'date' => 'nullable|date',
            'reason' => 'nullable|in:'.implode(',', array_keys(RoutineCompletion::SKIP_REASONS)),
        ]);

        $date = $this->parseDate($data['date'] ?? null);
        $key = $date->toDateString();

        $priorAuto = $routine->completions()
            ->where('user_id', $routine->user_id)
            ->where('completed_date', $key)
            ->where('status', RoutineCompletion::STATUS_SKIPPED)
            ->where('skip_reason', RoutineCompletion::AUTO_ALL_STEPS)
            ->exists();

        $skipped = $routine->skipOn($date, $data['reason'] ?? null);

        $stepsReopened = false;
        if (! $skipped && $priorAuto) {
            $itemIds = $routine->checklistItems()->pluck('id');
            if ($itemIds->isNotEmpty()) {
                $stepsReopened = (bool) RoutineCheckitemCompletion::whereIn('checklist_item_id', $itemIds)
                    ->where('completed_date', $key)
                    ->where('status', RoutineCheckitemCompletion::STATUS_SKIPPED)
                    ->delete();
            }
        }

        app(LawEventService::class)->syncRoutineOutcome($routine->fresh(), $date);

        return response()->json([
            'ok' => true,
            'skipped' => $skipped,
            'date' => $key,
            'routine_skipped' => $skipped,
            'steps_reopened' => $stepsReopened,
            'streak' => $routine->fresh()->streakStats($date)['current'],
        ]);
    }

    /**
     * Postpone an interval/weekly routine to tomorrow: today's occurrence is
     * recorded as skipped and the whole schedule re-anchors from tomorrow
     * (every_n_days -> new anchor day, weekly -> every weekday shifts +1).
     * History before tomorrow keeps the old schedule via the shift chain.
     */
    public function postponeRoutine(Request $request, Routine $routine)
    {
        abort_if($routine->user_id !== Auth::id(), 403);
        abort_if(! $routine->isActive(), 404);
        abort_if($routine->isAvoid(), 422, 'Avoid habits record slips instead of skips.');
        abort_if(! in_array($routine->frequency, ['every_n_days', 'weekly'], true),
            422, 'Only interval and weekly routines can be postponed.');

        $data = $request->validate([
            'date' => 'nullable|date',
        ]);

        $date = $this->parseDate($data['date'] ?? null)->startOfDay();
        $key = $date->toDateString();

        abort_if($date->isFuture(), 422, 'Cannot postpone a future occurrence.');
        abort_if(! $routine->occursOn($date), 422, 'Routine does not occur on that date.');

        $record = $routine->completionRecord($date);
        $isDone = $record !== null
            && ($record->status ?? RoutineCompletion::STATUS_DONE) === RoutineCompletion::STATUS_DONE;
        abort_if($isDone, 422, 'A completed day cannot be postponed.');

        if ($record !== null && $record->status === RoutineCompletion::STATUS_SKIPPED) {
            // Already skipped manually — just tag the reason; skipOn would undo it.
            $record->update(['skip_reason' => 'postponed']);
        } else {
            $routine->skipOn($date, 'postponed');
        }
        $routine->postponeFrom($date);

        // A sanctioned reschedule is not a violation: the skip record carries
        // reason 'postponed', which syncRoutineOutcome exempts (clearing any
        // earlier manual-skip score for the day).
        app(LawEventService::class)->syncRoutineOutcome($routine->fresh(), $date);

        return response()->json([
            'ok' => true,
            'skipped' => true,
            'date' => $key,
            'moved_to' => $date->copy()->addDay()->toDateString(),
            'routine_skipped' => true,
            'streak' => $routine->fresh()->streakStats($date)['current'],
        ]);
    }

    /**
     * Toggle a single step of a routine; when every step is done the routine
     * itself completes for that day (and un-completes if a step is undone).
     * Skipped steps never count as done; completing a step reopens a
     * routine-level skip for that day.
     */
    public function toggleCheckItem(Request $request, RoutineChecklistItem $item)
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if(! $item->routine->isActive(), 404);
        abort_if($item->routine->isAvoid(), 422, 'Avoid-habit steps cannot be checked off.');

        $date = $this->parseDate($request->input('date'));
        $itemCompleted = $item->toggleOn($date);

        $routine = $item->routine;

        // A fresh tick reopens the day when the whole routine was marked "not done".
        if ($itemCompleted) {
            $routine->completions()
                ->where('user_id', $routine->user_id)
                ->where('completed_date', RoutineCheckitemCompletion::dateKey($date))
                ->where('status', RoutineCompletion::STATUS_SKIPPED)
                ->delete();
        }

        // Tracked sets-mode steps need a logged number: completing the tick
        // without one is reverted (the UI must ask for the number first).
        if ($itemCompleted && $routine->tracking_mode === Routine::TRACKING_SETS) {
            $hasLog = RoutineLog::where('user_id', Auth::id())
                ->where('routine_id', $routine->id)
                ->where('checklist_item_id', $item->id)
                ->where('completed_date', RoutineCheckitemCompletion::dateKey($date))
                ->exists();
            if (! $hasLog) {
                $item->toggleOn($date); // revert to uncompleted

                return response()->json(['ok' => false, 'error' => 'Log the number for this step first.'], 422);
            }
        }
        $items = $routine->checklistItems()->orderBy('sort_order')->orderBy('id')->get();
        $key = RoutineCheckitemCompletion::dateKey($date);
        $doneIds = $items->isNotEmpty()
            ? RoutineCheckitemCompletion::whereIn('checklist_item_id', $items->pluck('id'))
                ->where('completed_date', $key)
                ->where('status', RoutineCheckitemCompletion::STATUS_DONE)
                ->pluck('checklist_item_id')
                ->map(fn ($id) => (int) $id)
                ->flip()
            : collect();
        $done = $items->filter(fn ($it) => isset($doneIds[(int) $it->id]))->count();
        $total = $items->count();
        $allDone = $total > 0 && $done === $total;

        $routineCompleted = $routine->completedOn($date);
        if ($allDone && ! $routineCompleted) {
            // Value-mode routines complete through their logged value, never
            // through bare step ticks alone.
            if ($routine->tracking_mode === Routine::TRACKING_VALUE) {
                $hasValue = RoutineLog::where('user_id', $routine->user_id)
                    ->where('routine_id', $routine->id)
                    ->where('completed_date', $key)
                    ->whereNull('checklist_item_id')
                    ->exists();
                if ($hasValue) {
                    $routine->toggleOn($date);
                    $routineCompleted = true;
                }
            } else {
                $routine->toggleOn($date);
                $routineCompleted = true;
            }
        } elseif (! $allDone && $routineCompleted) {
            $routine->toggleOn($date);
            $routineCompleted = false;
        }

        // Fresh reads: preloaded relations are stale after the writes above.
        $routineSkippedNow = $routine->completions()
            ->where('user_id', $routine->user_id)
            ->where('completed_date', $key)
            ->where('status', RoutineCompletion::STATUS_SKIPPED)
            ->exists();
        [$stepsSkippedNow] = $this->stepSkipCounts($routine, $date);

        app(LawEventService::class)->syncRoutineOutcome($routine->fresh(), $date);

        return response()->json([
            'ok' => true,
            'item_id' => $item->id,
            'completed' => $itemCompleted,
            'routine_id' => $routine->id,
            'routine_completed' => $routineCompleted,
            'routine_skipped' => $routineSkippedNow,
            'steps_done' => $done,
            'steps_total' => $total,
            'steps_skipped' => $stepsSkippedNow,
            'streak' => $routine->fresh()->streakStats($date)['current'],
        ]);
    }

    /**
     * Mark a single routine step as "did not do it" (or undo it). A skipped
     * step is settled for guidance (Next Up moves past it) but never counts
     * as done, so it can never auto-complete the routine by itself.
     * When the last open step is skipped, the whole routine closes as
     * skipped for the day (auto marker); reopening any step reopens it.
     */
    public function skipCheckItem(Request $request, RoutineChecklistItem $item)
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if(! $item->routine->isActive(), 404);
        abort_if($item->routine->isAvoid(), 422, 'Avoid-habit steps record slips instead of skips.');

        $data = $request->validate([
            'date' => 'nullable|date',
            'reason' => 'nullable|in:'.implode(',', array_keys(RoutineCompletion::SKIP_REASONS)),
        ]);

        $date = $this->parseDate($data['date'] ?? null);
        $skipped = $item->skipOn($date, $data['reason'] ?? null);
        $routineSkipped = $this->syncRoutineSkipWithSteps($item->routine, $date);

        [$stepsSkipped, $stepsTotal] = $this->stepSkipCounts($item->routine, $date);

        app(LawEventService::class)->syncRoutineOutcome($item->routine->fresh(), $date);

        return response()->json([
            'ok' => true,
            'skipped' => $skipped,
            'item_id' => $item->id,
            'routine_id' => $item->routine_id,
            'date' => $date->toDateString(),
            'routine_skipped' => $routineSkipped,
            'steps_skipped' => $stepsSkipped,
            'steps_total' => $stepsTotal,
        ]);
    }

    /**
     * Keep the routine-level skip in sync with its steps: all steps skipped
     * closes the day (auto marker, manual rows untouched); any reopened step
     * reopens an auto-closed day (manual rows stay sticky).
     *
     * @return bool whether the routine carries a skip record now
     */
    private function syncRoutineSkipWithSteps(Routine $routine, Carbon $date): bool
    {
        $key = RoutineCompletion::dateKey($date);
        $items = $routine->checklistItems()->get();

        $allSkipped = $items->isNotEmpty() && $items->every(fn ($it) => $it->skippedOn($date));

        // Fresh query: the preloaded relation is stale after skipOn writes.
        $record = $routine->completions()
            ->where('user_id', $routine->user_id)
            ->where('completed_date', $key)
            ->where('status', RoutineCompletion::STATUS_SKIPPED)
            ->first();
        $isSkipped = $record !== null;

        if ($allSkipped && ! $isSkipped) {
            $routine->skipOn($date, RoutineCompletion::AUTO_ALL_STEPS);
            $isSkipped = true;
        } elseif (! $allSkipped && $isSkipped
            && ($record->skip_reason ?? null) === RoutineCompletion::AUTO_ALL_STEPS) {
            $routine->completions()
                ->where('user_id', $routine->user_id)
                ->where('completed_date', $key)
                ->where('status', RoutineCompletion::STATUS_SKIPPED)
                ->delete();
            $isSkipped = false;
        }

        return $isSkipped;
    }

    /**
     * @return array{int, int} [skipped steps, total steps] for the date
     */
    private function stepSkipCounts(Routine $routine, Carbon $date): array
    {
        $items = $routine->checklistItems()->get();

        return [
            $items->filter(fn ($it) => $it->skippedOn($date))->count(),
            $items->count(),
        ];
    }

    /**
     * Log a slip for an avoid habit (routine-level: the whole day is lost at
     * once when the habit has no steps).
     */
    public function logViolation(Request $request, Routine $routine)
    {
        abort_if($routine->user_id !== Auth::id(), 403);
        abort_if(! $routine->isActive(), 404);
        abort_if(! $routine->isAvoid(), 422, 'Only avoid habits accept slips.');

        $date = $this->parseDate($request->input('date'));
        $data = $request->validate([
            'quantity' => 'nullable|integer|min:1|max:100000',
            'occurred_at' => 'nullable|date|before_or_equal:'.now()->addMinutes(5)->toDateTimeString(),
            'trigger' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:2000',
            'mood' => 'nullable|integer|min:1|max:10',
            'location' => 'nullable|string|max:100',
        ]);

        $at = ! empty($data['occurred_at']) ? Carbon::parse($data['occurred_at']) : now();
        // Precise time: clamp future drift to now
        if ($at->gt(now()->addMinutes(5))) {
            $at = now();
        }
        // Plain mode (count_violations = false): one slip per day is enough — dedupe.
        if (! $routine->count_violations) {
            $existing = $routine->violations()
                ->where('occurred_date', $date->toDateString())
                ->whereNull('checklist_item_id')
                ->first();
            if ($existing) {
                return response()->json([
                    'ok' => true,
                    'violation_id' => $existing->id,
                    'routine_id' => $routine->id,
                    'date' => $date->toDateString(),
                    'violated' => true,
                    'day_qty' => $routine->fresh()->violationQtyOn($date),
                    'already_violated' => true,
                ]);
            }
        }

        $violation = $routine->violations()->create([
            'checklist_item_id' => null,
            'user_id' => Auth::id(),
            'occurred_at' => $at,
            'occurred_date' => $date->toDateString(),
            'quantity' => $routine->count_violations ? max(1, (int) ($data['quantity'] ?? 1)) : 1,
            'mood' => isset($data['mood']) ? max(1, min(10, (int) $data['mood'])) : null,
            'location' => isset($data['location']) ? trim((string) $data['location']) ?: null : null,
            'trigger' => isset($data['trigger']) ? trim((string) $data['trigger']) ?: null : null,
            'note' => $data['note'] ?? null,
        ]);

        app(LawEventService::class)->recordSlip($violation);

        return response()->json([
            'ok' => true,
            'violation_id' => $violation->id,
            'routine_id' => $routine->id,
            'date' => $date->toDateString(),
            'violated' => true,
            'day_qty' => $routine->fresh()->violationQtyOn($date),
        ]);
    }

    /**
     * Log a slip for one step of an avoid habit. Other steps stay open; only
     * this step's slot takes the hit.
     */
    public function logStepViolation(Request $request, RoutineChecklistItem $item)
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if(! $item->routine->isActive(), 404);
        abort_if(! $item->routine->isAvoid(), 422, 'Only avoid-habit steps accept slips.');

        $routine = $item->routine;
        $date = $this->parseDate($request->input('date'));
        $data = $request->validate([
            'quantity' => 'nullable|integer|min:1|max:100000',
            'occurred_at' => 'nullable|date|before_or_equal:'.now()->addMinutes(5)->toDateTimeString(),
            'trigger' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:2000',
            'mood' => 'nullable|integer|min:1|max:10',
            'location' => 'nullable|string|max:100',
        ]);

        $at = ! empty($data['occurred_at']) ? Carbon::parse($data['occurred_at']) : now();
        if ($at->gt(now()->addMinutes(5))) {
            $at = now();
        }
        // Plain mode: one slip per step per day is enough — dedupe.
        if (! $routine->count_violations) {
            $existing = $routine->violations()
                ->where('checklist_item_id', $item->id)
                ->where('occurred_date', $date->toDateString())
                ->first();
            if ($existing) {
                $stepQty = (int) $routine->violations()
                    ->where('checklist_item_id', $item->id)
                    ->where('occurred_date', $date->toDateString())
                    ->sum('quantity');

                return response()->json([
                    'ok' => true,
                    'violation_id' => $existing->id,
                    'routine_id' => $routine->id,
                    'item_id' => $item->id,
                    'date' => $date->toDateString(),
                    'violated' => true,
                    'step_qty' => $stepQty,
                    'day_qty' => $routine->violationQtyOn($date),
                    'already_violated' => true,
                ]);
            }
        }

        $violation = $routine->violations()->create([
            'checklist_item_id' => $item->id,
            'user_id' => Auth::id(),
            'occurred_at' => $at,
            'occurred_date' => $date->toDateString(),
            'quantity' => $routine->count_violations ? max(1, (int) ($data['quantity'] ?? 1)) : 1,
            'mood' => isset($data['mood']) ? max(1, min(10, (int) $data['mood'])) : null,
            'location' => isset($data['location']) ? trim((string) $data['location']) ?: null : null,
            'trigger' => isset($data['trigger']) ? trim((string) $data['trigger']) ?: null : null,
            'note' => $data['note'] ?? null,
        ]);

        app(LawEventService::class)->recordSlip($violation);

        $stepQty = (int) $routine->violations()
            ->where('checklist_item_id', $item->id)
            ->where('occurred_date', $date->toDateString())
            ->sum('quantity');

        return response()->json([
            'ok' => true,
            'violation_id' => $violation->id,
            'routine_id' => $routine->id,
            'item_id' => $item->id,
            'date' => $date->toDateString(),
            'violated' => true,
            'step_qty' => $stepQty,
            'day_qty' => $routine->violationQtyOn($date),
        ]);
    }

    /**
     * Undo a slip (violation) - only within 10 minutes of creation (mistaken entry).
     * No permanent delete: this is strictly a short undo window.
     */
    public function destroyViolation(Request $request, RoutineViolation $violation)
    {
        abort_if($violation->user_id !== Auth::id(), 403);
        $violDate = $violation->occurred_date instanceof Carbon ? $violation->occurred_date->toDateString() : substr((string) $violation->occurred_date, 0, 10);

        $routineId = $violation->routine_id;
        $itemId = $violation->checklist_item_id;
        $dateKey = $violDate;

        app(LawEventService::class)->removeSlipEvents($violation);
        $violation->delete();

        // Recalculate day quantities
        $routine = Routine::where('id', $routineId)->where('user_id', Auth::id())->first();
        $dayQty = $routine ? $routine->fresh()->violationQtyOn(Carbon::parse($dateKey)) : 0;
        $stepQty = null;
        if ($itemId && $routine) {
            $stepQty = (int) $routine->violations()->where('checklist_item_id', $itemId)->where('occurred_date', $dateKey)->sum('quantity');
        }

        return response()->json([
            'ok' => true,
            'routine_id' => $routineId,
            'item_id' => $itemId,
            'date' => $dateKey,
            'day_qty' => $dayQty,
            'step_qty' => $stepQty,
            'violated' => $dayQty > 0,
        ]);
    }

     /**
      * Update (edit/move) a slip (violation). Allows correcting the day/time
      * and other details after the fact; Law events are re-scored on date change.
      */
     public function updateViolation(Request $request, RoutineViolation $violation)
     {
         abort_if($violation->user_id !== Auth::id(), 403);

         $routine = $violation->routine;
         abort_if(! $routine, 404);

         $data = $request->validate([
             'date' => 'nullable|date',
             'occurred_at' => 'nullable|date',
             'quantity' => 'nullable|integer|min:1|max:100000',
             'trigger' => 'nullable|string|max:100',
             'note' => 'nullable|string|max:2000',
             'mood' => 'nullable|integer|min:1|max:10',
             'location' => 'nullable|string|max:100',
         ]);

         $oldDate = $violation->occurred_date instanceof Carbon
             ? $violation->occurred_date->toDateString()
             : Carbon::parse($violation->occurred_date)->toDateString();

         $newDate = $oldDate;
         if (! empty($data['date'])) {
             $newDate = Carbon::parse($data['date'])->toDateString();
         } elseif (! empty($data['occurred_at'])) {
             $newDate = Carbon::parse($data['occurred_at'])->toDateString();
         }

         $at = $violation->occurred_at instanceof Carbon
             ? $violation->occurred_at->copy()
             : ($violation->occurred_at ? Carbon::parse($violation->occurred_at) : now());

         if (! empty($data['occurred_at'])) {
             $at = Carbon::parse($data['occurred_at']);
         }
         if (! empty($data['date']) && $at) {
             $d = Carbon::parse($data['date']);
             $at = $at->setDate($d->year, $d->month, $d->day);
         }
         if ($at->gt(now()->addMinutes(5))) {
             $at = now();
         }

         $violation->occurred_date = $newDate;
         $violation->occurred_at = $at;

         if (array_key_exists('quantity', $data) && $data['quantity'] !== null) {
             $violation->quantity = $routine->count_violations
                 ? max(1, (int) $data['quantity'])
                 : 1;
         }
         if (array_key_exists('trigger', $data)) {
             $violation->trigger = isset($data['trigger']) ? (trim((string) $data['trigger']) ?: null) : $violation->trigger;
         }
         if (array_key_exists('location', $data)) {
             $violation->location = isset($data['location']) ? (trim((string) $data['location']) ?: null) : $violation->location;
         }
         if (array_key_exists('mood', $data)) {
             $violation->mood = isset($data['mood']) && $data['mood'] !== '' ? max(1, min(10, (int) $data['mood'])) : null;
         }
         if (array_key_exists('note', $data)) {
             $violation->note = $data['note'] ?? null;
         }

         $violation->save();

         // Re-score Law events for the (possibly new) day.
         app(\App\Services\LawEventService::class)->removeSlipEvents($violation);
         app(\App\Services\LawEventService::class)->recordSlip($violation);

         $routine->refresh();
         $dayQty = (int) $routine->violationQtyOn(Carbon::parse($newDate));
         $stepQty = null;
         if ($violation->checklist_item_id) {
             $stepQty = (int) $routine->violations()
                 ->where('checklist_item_id', $violation->checklist_item_id)
                 ->where('occurred_date', $newDate)
                 ->sum('quantity');
         }

         return response()->json([
             'ok' => true,
             'violation_id' => $violation->id,
             'routine_id' => $routine->id,
             'item_id' => $violation->checklist_item_id,
             'date' => $newDate,
             'day_qty' => $dayQty,
             'step_qty' => $stepQty,
             'violated' => $dayQty > 0,
         ]);
     }

     /**
      * Undo a craving/note - only within 10 minutes of creation.
      */
     public function destroyNote(Request $request, RoutineNote $note)
    {
        abort_if($note->user_id !== Auth::id(), 403);
        $today = today()->toDateString();
        $noteDate = $note->occurred_at instanceof Carbon ? $note->occurred_at->toDateString() : Carbon::parse($note->occurred_at)->toDateString();
        abort_if($noteDate !== $today, 410, __('Undo window expired.'));
        $createdAt = $note->created_at instanceof Carbon ? $note->created_at : Carbon::parse($note->created_at);
        abort_if($createdAt->diffInSeconds(now()) > 600, 410, __('Undo window expired.'));
        $note->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Trigger + location suggestions for avoid forms: top values used by this
     * user for this routine (violations + notes), plus generic defaults.
     * Cached per user+routine for 5 minutes to keep the form instant.
     */
    public function avoidSuggestions(Request $request, Routine $routine)
    {
        abort_if($routine->user_id !== Auth::id(), 403);
        abort_if(! $routine->isActive(), 404);

        $q = trim((string) $request->input('q', ''));

        $cacheKey = 'avoid_suggest_'.Auth::id().'_'.$routine->id.'_'.md5(mb_strtolower($q));
        $result = Cache::remember($cacheKey, 300, function () use ($routine, $q) {
            $userId = Auth::id();

            $trigQuery = RoutineViolation::where('user_id', $userId)
                ->where('routine_id', $routine->id)
                ->whereNotNull('trigger')
                ->selectRaw('`trigger`, COUNT(*) as c')
                ->groupBy('trigger')
                ->orderByDesc('c')
                ->limit(15)
                ->pluck('trigger')
                ->filter(fn ($t) => trim((string) $t) !== '')
                ->values();

            $noteTriggers = RoutineNote::where('user_id', $userId)
                ->where('routine_id', $routine->id)
                ->whereNotNull('trigger')
                ->selectRaw('`trigger`, COUNT(*) as c')
                ->groupBy('trigger')
                ->orderByDesc('c')
                ->limit(15)
                ->pluck('trigger')
                ->filter(fn ($t) => trim((string) $t) !== '')
                ->values();

            $triggers = $trigQuery->merge($noteTriggers)->unique()->take(10)->values();

            $locQuery = RoutineViolation::where('user_id', $userId)
                ->where('routine_id', $routine->id)
                ->whereNotNull('location')
                ->selectRaw('`location`, COUNT(*) as c')
                ->groupBy('location')
                ->orderByDesc('c')
                ->limit(10)
                ->pluck('location')
                ->filter(fn ($t) => trim((string) $t) !== '')
                ->values();

            $noteLocs = RoutineNote::where('user_id', $userId)
                ->where('routine_id', $routine->id)
                ->whereNotNull('location')
                ->selectRaw('`location`, COUNT(*) as c')
                ->groupBy('location')
                ->orderByDesc('c')
                ->limit(10)
                ->pluck('location')
                ->filter(fn ($t) => trim((string) $t) !== '')
                ->values();

            $locations = $locQuery->merge($noteLocs)->unique()->take(8)->values();

            if ($q !== '') {
                $low = mb_strtolower($q);
                $triggers = $triggers->filter(fn ($t) => str_contains(mb_strtolower($t), $low))->values();
                $locations = $locations->filter(fn ($t) => str_contains(mb_strtolower($t), $low))->values();
            }

            return [
                'triggers' => $triggers,
                'locations' => $locations,
            ];
        });

        return response()->json(['ok' => true] + $result);
    }

    /**
     * Unified history for one avoid routine: slips + cravings/notes merged,
     * newest first, with type + date filters. Single organized place for the
     * user's slips/cravings (Phase 3).
     */
    public function avoidHistory(Request $request, Routine $routine)
    {
        abort_if($routine->user_id !== Auth::id(), 403);
        abort_if(! $routine->isActive(), 404);

        $data = $request->validate([
            'type' => 'nullable|in:all,slip,craving,note',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'trigger' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|min:5|max:50',
        ]);

        $type = $data['type'] ?? 'all';
        $perPage = (int) ($data['per_page'] ?? 20);
        $to = ! empty($data['to']) ? Carbon::parse($data['to'])->endOfDay() : now()->endOfDay();
        $from = ! empty($data['from']) ? Carbon::parse($data['from'])->startOfDay() : $to->copy()->subDays(29)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $items = collect();

        if (in_array($type, ['all', 'slip'])) {
            $vq = RoutineViolation::where('user_id', Auth::id())
                ->where('routine_id', $routine->id)
                ->whereBetween('occurred_at', [$from, $to])
                ->with('item:id,name')
                ->orderByDesc('occurred_at');
            if (! empty($data['trigger'])) {
                $vq->where('trigger', 'like', '%'.$data['trigger'].'%');
            }
            $vq->chunk(500, function ($rows) use (&$items) {
                foreach ($rows as $v) {
                    $items->push([
                        'id' => $v->id,
                        'entry_type' => 'slip',
                        'kind' => null,
                        'occurred_at' => $v->occurred_at?->toIso8601String(),
                        'occurred_label' => $v->occurred_at ? $v->occurred_at->format('Y-m-d H:i') : null,
                        'quantity' => (int) ($v->quantity ?? 1),
                        'mood' => $v->mood,
                        'location' => $v->location,
                        'trigger' => $v->trigger,
                        'note' => $v->note,
                        'step' => $v->item?->name,
                    ]);
                }
            });
        }

        if (in_array($type, ['all', 'craving', 'note'])) {
            $nq = RoutineNote::where('user_id', Auth::id())
                ->where('routine_id', $routine->id)
                ->whereBetween('occurred_at', [$from, $to])
                ->with('item:id,name')
                ->orderByDesc('occurred_at');
            if ($type === 'craving' || $type === 'note') {
                $nq->where('kind', $type);
            }
            if (! empty($data['trigger'])) {
                $nq->where('trigger', 'like', '%'.$data['trigger'].'%');
            }
            $nq->chunk(500, function ($rows) use (&$items) {
                foreach ($rows as $n) {
                    $items->push([
                        'id' => $n->id,
                        'entry_type' => $n->kind === 'craving' ? 'craving' : 'note',
                        'kind' => $n->kind,
                        'occurred_at' => $n->occurred_at?->toIso8601String(),
                        'occurred_label' => $n->occurred_at ? $n->occurred_at->format('Y-m-d H:i') : null,
                        'quantity' => null,
                        'mood' => $n->mood,
                        'location' => $n->location,
                        'trigger' => $n->trigger,
                        'note' => $n->note,
                        'step' => $n->item?->name,
                    ]);
                }
            });
        }

        $sorted = $items->sortByDesc('occurred_at')->values();
        $page = max(1, (int) $request->input('page', 1));
        $total = $sorted->count();
        $paged = $sorted->slice(($page - 1) * $perPage, $perPage)->values();

        return response()->json([
            'ok' => true,
            'routine_id' => $routine->id,
            'type' => $type,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'has_more' => $total > $page * $perPage,
            'items' => $paged,
        ]);
    }

    /**
     * Log a craving or free note for a routine (optionally one step), with an
     * exact timestamp so reports can use it later.
     */
    public function logRoutineNote(Request $request, Routine $routine)
    {
        abort_if($routine->user_id !== Auth::id(), 403);
        abort_if(! $routine->isActive(), 404);

        $date = $this->parseDate($request->input('date'));
        $data = $request->validate([
            'kind' => 'nullable|in:craving,note',
            'checklist_item_id' => 'nullable|integer|exists:routine_checklist_items,id',
            'occurred_at' => 'nullable|date|before_or_equal:'.now()->addMinutes(5)->toDateTimeString(),
            'note' => 'nullable|string|max:2000',
            'mood' => 'nullable|integer|min:1|max:10',
            'location' => 'nullable|string|max:100',
            'trigger' => 'nullable|string|max:100',
        ]);

        $itemId = null;
        if (! empty($data['checklist_item_id'])) {
            $item = RoutineChecklistItem::where('id', $data['checklist_item_id'])
                ->where('routine_id', $routine->id)
                ->where('user_id', Auth::id())
                ->firstOrFail();
            $itemId = $item->id;
        }

        $at = ! empty($data['occurred_at']) ? Carbon::parse($data['occurred_at']) : now();
        if ($at->gt(now()->addMinutes(5))) {
            $at = now();
        }
        $note = $routine->routineNotes()->create([
            'checklist_item_id' => $itemId,
            'user_id' => Auth::id(),
            'kind' => $data['kind'] ?? RoutineNote::KIND_NOTE,
            'mood' => isset($data['mood']) ? max(1, min(10, (int) $data['mood'])) : null,
            'location' => isset($data['location']) ? trim((string) $data['location']) ?: null : null,
            'trigger' => isset($data['trigger']) ? trim((string) $data['trigger']) ?: null : null,
            'occurred_at' => $at,
            'note' => $data['note'] ?? null,
        ]);

        return response()->json([
            'ok' => true,
            'note_id' => $note->id,
            'routine_id' => $routine->id,
            'kind' => $note->kind,
            'date' => $date->toDateString(),
        ]);
    }

    /**
     * Pick the single most important item for the "Next Up" card: the top
     * pending task (priority → time → due date), else the first undone routine.
     * Routines carry their steps so the card can point at the first unfinished
     * step instead of a bulk "Complete".
     */
    private function buildNextUp($pending, $todayRoutines, Carbon $date): ?array
    {
        // Failed tasks are closed for now (red state) — never suggested.
        $task = $pending->first(fn ($t) => ! $t->failed_at);
        if ($task) {
            $task->loadMissing('checklistItems');
            $items = $task->checklistItems;
            $firstOpen = $items->first(fn ($i) => ! $i->completed);

            return [
                'type' => 'task',
                'task' => $task,
                'date' => $date,
                'stepsDone' => $items->where('completed', true)->count(),
                'stepsTotal' => $items->count(),
                'nextStep' => $firstOpen ? ['id' => $firstOpen->id, 'name' => $firstOpen->name, 'target_sets' => 1, 'sets' => [], 'completed' => false] : null,
            ];
        }

        // Skip done and explicitly marked "did not do it" — a skipped routine
        // is closed for the day and must not resurface as the next suggestion.
        // Fully resolved step routines (every step done, skipped or slipped)
        // are settled too: there is nothing left to guide to.
        $routine = $todayRoutines->first(function ($r) use ($date) {
            // Quit-habits (avoid) are never "next work": they have no check to
            // tick, only a slip to log, so they never enter this queue.
            if ($r->isAvoid()) {
                return false;
            }
            if ($r->completedOn($date)) {
                return false;
            }
            if (($r->completionRecord($date)?->status ?? null) === RoutineCompletion::STATUS_SKIPPED) {
                return false;
            }
            $steps = collect($r->ringSteps ?? []);
            if ($steps->isNotEmpty()) {
                $open = $steps->first(fn ($s) => empty($s['completed']) && empty($s['skipped']));
                if (! $open) {
                    return false;
                }
            }

            return true;
        });
        if ($routine) {
            $steps = collect($routine->ringSteps ?? []);
            // Skipped steps are settled too — guidance moves past them.
            // (Quit-habits never reach here: filtered above.)
            $nextStep = $steps->first(fn ($s) => empty($s['completed']) && empty($s['skipped']));

            return [
                'type' => 'routine',
                'routine' => $routine,
                'date' => $date,
                'is_avoid' => false,
                'stepsDone' => $steps->where('completed', true)->count(),
                'stepsTotal' => $steps->count(),
                'nextStep' => $nextStep,
            ];
        }

        return null;
    }

    /**
     * Lightweight endpoint that re-computes the Next Up card for a given date
     * so the UI can refresh it after a completion without a full reload.
     */
    public function nextUp(Request $request)
    {
        $user = Auth::user();
        $date = $this->parseDate($request->input('date'))->startOfDay();

        $pending = $this->sortByPriority(
            Task::where('user_id', $user->id)
                ->whereDate('due_date', $date->toDateString())
                ->where('status', '!=', 'completed')
                ->whereNull('failed_at')
                ->where(function ($w) use ($user) {
                    $w->whereNull('project_id')
                      ->orWhereHas('project', fn ($p) => $p->whereIn('id', Project::activeIdsForUser($user->id)));
                })
                ->with('project:id,name')
                ->get()
        );

        $routines = $this->fetchRoutines($user);
        // Next Up only needs today's completion state. The full day view owns
        // the one-year habit metrics; refreshing this small card must stay fast.
        $this->preloadRoutineCompletions($user->id, $routines, $date, $date);
        $stepMap = $this->preloadStepCompletions($routines, $date, $date);
        $this->preloadRoutineLogs($user->id, $routines, $date, $date);
        $violationMap = $this->preloadRoutineViolations($user->id, $routines, $date, $date);
        $this->preloadRoutineNotes($user->id, $routines, $date, $date);
        $today = $routines
            ->filter(fn ($r) => $r->occursOn($date))
            ->values();
        $this->decorateNextUpRoutines($today, $date, $stepMap, $violationMap);
        $today = $today
            ->sortBy(fn ($r) => $r->sortKey())
            ->values();

        $nextUp = $this->buildNextUp($pending, $today, $date);

        return response()->json([
            'ok' => true,
            'html' => view('planner._next-up', ['nextUp' => $nextUp, 'date' => $date])->render(),
        ]);
    }

    /**
     * Decorate only the step/log state needed by the Next Up card.
     * Habit rings and one-year streak metrics are intentionally excluded from
     * this refresh path because they are not rendered by the card.
     */
    private function decorateNextUpRoutines($routines, Carbon $date, array $stepMap, array $violationMap = []): void
    {
        $dayKey = $date->toDateString();

        foreach ($routines as $routine) {
            $isAvoid = $routine->isAvoid();
            $steps = $routine->relationLoaded('checklistItems')
                ? $routine->checklistItems->sortBy(fn ($s) => $s->sortKey())->values()
                : collect();

            $routine->ringSteps = $steps->map(function ($s) use ($routine, $isAvoid, $stepMap, $violationMap, $dayKey) {
                $violatedQty = $isAvoid ? (int) ($violationMap['step'][(int) $s->id][$dayKey] ?? 0) : 0;

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'completed' => $isAvoid ? false : isset($stepMap[(int) $s->id][$dayKey]),
                    'skipped' => ! $isAvoid && $s->relationLoaded('completions')
                        && $s->completions->contains(fn ($c) => ($c->status ?? null) === RoutineCheckitemCompletion::STATUS_SKIPPED
                            && ($c->completed_date instanceof Carbon
                                ? $c->completed_date->toDateString()
                                : Carbon::parse($c->completed_date)->toDateString()) === $dayKey),
                    'violated' => $violatedQty > 0,
                    'violation_qty' => $violatedQty,
                    'target_sets' => (int) ($s->target_sets ?? 1),
                    'unit' => $s->unit,
                    'time_period' => $s->time_period,
                    'scheduled_time' => $s->scheduled_time,
                    'period_label' => $s->periodLabel(),
                    'period_icon' => $s->periodIcon(),
                    'period_color' => $s->periodColor(),
                    'time_label' => $s->scheduledTimeLabel(),
                    'sort_key' => $s->sortKey(),
                    'sets' => $routine->relationLoaded('logs')
                        ? $routine->logs
                            ->filter(fn ($l) => (int) $l->checklist_item_id === (int) $s->id
                                && (($l->completed_date instanceof Carbon)
                                    ? $l->completed_date->toDateString()
                                    : substr((string) $l->completed_date, 0, 10)) === $dayKey)
                            ->mapWithKeys(fn ($l) => [(int) $l->set_no => (float) $l->value])
                            ->all()
                        : [],
                ];
            })->values();

            $hasSchedule = fn ($s) => ! empty($s['period_label']) || ! empty($s['time_label']);
            $isSettled = $isAvoid
                ? fn ($s) => ! empty($s['violated'])
                : fn ($s) => ! empty($s['completed']) || ! empty($s['skipped']);
            $activeStep = $routine->ringSteps->first(fn ($s) => ! $isSettled($s) && $hasSchedule($s));
            $activeStep ??= $routine->ringSteps->last(fn ($s) => $hasSchedule($s));
            $routine->activeStepSortKey = $activeStep['sort_key'] ?? null;
            $routine->activeStepSchedule = $activeStep ? [
                'period_label' => $activeStep['period_label'],
                'period_icon' => $activeStep['period_icon'],
                'period_color' => $activeStep['period_color'],
                'time_label' => $activeStep['time_label'],
                'time_period' => $activeStep['time_period'] ?? null,
                'scheduled_time' => $activeStep['scheduled_time'] ?? null,
                'step_id' => $activeStep['id'] ?? null,
                'sort_order' => (int) ($steps->firstWhere('id', $activeStep['id'])?->sort_order ?? 0),
            ] : null;
            $routine->avoidDayQty = $isAvoid
                ? (int) ($violationMap['routine'][(int) $routine->id][$dayKey] ?? 0)
                : 0;
            $routine->avoidDayViolated = $routine->avoidDayQty > 0;
            $routine->logValues = $routine->isTracked() ? $routine->loggedValues($date) : [];
        }
    }

    /**
     * Quick-add a task from My Day without leaving the page: only a title is
     * required; the task lands on the selected day and may have no project.
     */
    public function quickAddTask(Request $request)
    {
        $user = Auth::user();
        $periodKeys = array_keys(config('routines.periods', []));

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $user->id)],
            'time_period' => 'nullable|in:'.implode(',', $periodKeys),
            'due_time' => 'nullable|date_format:H:i',
            'priority' => 'nullable|in:low,medium,high',
            'estimated_minutes' => 'nullable|integer|in:5,10,15,20,30,45,60,90,120',
            'date' => 'nullable|date',
            'day_zone_id' => ['nullable', 'integer', Rule::exists('day_zones', 'id')->where('user_id', $user->id)],
        ]);

        $date = ! empty($data['date']) ? Carbon::parse($data['date'])->startOfDay() : now()->startOfDay();
        $projectId = $data['project_id'] ?? null;

        $task = Task::create([
            'user_id' => $user->id,
            'project_id' => $projectId,
            'title' => trim($data['title']),
            'due_date' => $date->toDateString(),
            'time_period' => $data['time_period'] ?? null,
            'due_time' => isset($data['due_time']) && $data['due_time'] !== '' ? $data['due_time'].':00' : null,
            'priority' => $data['priority'] ?? 'medium',
            'status' => 'to_do',
            'estimated_hours' => isset($data['estimated_minutes'])
                ? round(((int) $data['estimated_minutes']) / 60, 2)
                : null,
        ]);
        $task->reopenCompletedAncestors();
        // S1′: the structured counterpart is planted at creation.
        \App\Services\Plan\TaskSchedulingService::schedule(
            $user, $task->fresh(), $date->toDateString(),
            [
                'period' => $data['time_period'] ?? null,
                'dueTime' => isset($data['due_time']) && $data['due_time'] !== '' ? $data['due_time'] : null,
                'minutes' => isset($data['estimated_minutes']) ? (int) $data['estimated_minutes'] : null,
                'zoneId' => isset($data['day_zone_id']) ? (int) $data['day_zone_id'] : null,
                'source' => 'planner.quickAdd',
            ]
        );
        $task->refresh()->load('project:id,name');

        $weekView = $request->input('view') === 'week';

        return response()->json([
            'ok' => true,
            'task' => ['id' => $task->id, 'title' => $task->title],
            'group' => $task->time_period ?: 'anytime',
            'due_date' => $task->due_date->toDateString(),
            'html' => $weekView
                ? view('planner._week-task', ['task' => $task, 'currentDate' => $date->toDateString()])->render()
                : view('planner._task-row', ['task' => $task, 'count' => true, 'postpone' => 'tomorrow', 'hideDue' => true, 'draggable' => true])->render(),
        ], 201);
    }

    /**
     * Quick-add a routine from My Day. Defaults to a daily routine so a title
     * alone is enough; weekly/monthly inherit sensible defaults.
     */
    public function quickAddRoutine(Request $request)
    {
        $user = Auth::user();
        $periodKeys = array_keys(config('routines.periods', []));

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'frequency' => 'nullable|in:daily,weekly,monthly,every_n_days',
            'days' => 'nullable|array',
            'days.*' => 'string|in:'.implode(',', Routine::WEEK_DAYS),
            'time_period' => 'nullable|in:'.implode(',', $periodKeys),
            'date' => 'nullable|date',
        ]);

        $date = ! empty($data['date']) ? Carbon::parse($data['date'])->startOfDay() : now()->startOfDay();
        $frequency = $data['frequency'] ?? 'daily';

        $attributes = [
            'title' => trim($data['title']),
            'frequency' => $frequency,
            'time_period' => $data['time_period'] ?? null,
            'tracking_mode' => Routine::TRACKING_NONE,
        ];

        if ($frequency === 'weekly') {
            $days = array_values(array_unique(array_map('strtolower', $data['days'] ?? [])));
            $attributes['days'] = $days ?: [strtolower($date->format('l'))];
            $attributes['month_days'] = null;
            $attributes['every_n_days'] = null;
        } elseif ($frequency === 'monthly') {
            $attributes['month_days'] = [$date->day];
            $attributes['days'] = null;
            $attributes['every_n_days'] = null;
        } elseif ($frequency === 'every_n_days') {
            $attributes['every_n_days'] = 2;
            $attributes['days'] = null;
            $attributes['month_days'] = null;
        } else {
            $attributes['days'] = null;
            $attributes['month_days'] = null;
            $attributes['every_n_days'] = null;
        }

        $routine = $user->routines()->create($attributes);

        return response()->json([
            'ok' => true,
            'routine' => ['id' => $routine->id, 'title' => $routine->title],
            'html' => view('planner._routine-row', [
                'routine' => $routine,
                'routineDate' => $date,
                'count' => true,
            ])->render(),
        ], 201);
    }

    /**
     * Fetch all user routines with steps eager-loaded (single query + 1 for steps).
     */
    private function fetchRoutines($user)
    {
        return $user->routines()->active()->with(['checklistItems' => function ($q) {
            $q->orderBy('sort_order')->orderBy('id');
        }])->get();
    }

    /**
     * Preload routine completions for [from..to] in ONE query and attach them
     * as the loaded `completions` relation, so completedOn()/completionRecord()
     * never query again. Returns date-key map per routine for ring math.
     */
    private function preloadRoutineCompletions(int $userId, $routines, Carbon $from, Carbon $to): array
    {
        if ($routines->isEmpty()) {
            return [];
        }

        $rows = RoutineCompletion::where('user_id', $userId)
            ->whereIn('routine_id', $routines->pluck('id'))
            ->whereBetween('completed_date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->groupBy('routine_id');

        $keysByRoutine = [];
        foreach ($routines as $routine) {
            $list = $rows->get($routine->id, collect());
            $routine->setRelation('completions', $list);
            $keysByRoutine[$routine->id] = $list
                ->map(fn ($c) => $c->completed_date instanceof Carbon
                    ? $c->completed_date->toDateString()
                    : Carbon::parse($c->completed_date)->toDateString())
                ->flip();
        }

        return $keysByRoutine;
    }

    /**
     * Preload step completions for [from..to] in ONE query, attach per-step
     * loaded relations, and return lookup [item_id][date] => true.
     */
    private function preloadStepCompletions($routines, Carbon $from, Carbon $to): array
    {
        $steps = $routines->flatMap(fn ($r) => $r->getRelation('checklistItems'));
        if ($steps->isEmpty()) {
            return [];
        }

        $rows = RoutineCheckitemCompletion::whereIn('checklist_item_id', $steps->pluck('id'))
            ->whereBetween('completed_date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->groupBy('checklist_item_id');

        $map = [];
        foreach ($steps as $step) {
            $list = $rows->get($step->id, collect());
            $step->setRelation('completions', $list);
            foreach ($list as $row) {
                // Only done rows drive the completed lookup; skipped steps
                // carry their own flag (see decorateHabitMetricsBulk).
                if (($row->status ?? RoutineCheckitemCompletion::STATUS_DONE) !== RoutineCheckitemCompletion::STATUS_DONE) {
                    continue;
                }
                $key = $row->completed_date instanceof Carbon
                    ? $row->completed_date->toDateString()
                    : Carbon::parse($row->completed_date)->toDateString();
                $map[(int) $step->id][$key] = true;
            }
        }

        return $map;
    }

    /**
     * Preload avoid-habit slips for [from..to] in ONE query: attach the loaded
     * `violations` relation per routine and return quantity lookups
     * [routine_id][date] and [item_id][date].
     */
    private function preloadRoutineViolations(int $userId, $routines, Carbon $from, Carbon $to): array
    {
        $map = ['routine' => [], 'step' => []];
        if ($routines->isEmpty()) {
            return $map;
        }

        $rows = RoutineViolation::where('user_id', $userId)
            ->whereIn('routine_id', $routines->pluck('id'))
            ->whereBetween('occurred_date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->groupBy('routine_id');

        foreach ($routines as $routine) {
            $list = $rows->get($routine->id, collect());
            $routine->setRelation('violations', $list);
            foreach ($list as $row) {
                $key = $row->occurred_date instanceof Carbon
                    ? $row->occurred_date->toDateString()
                    : Carbon::parse($row->occurred_date)->toDateString();
                $qty = (int) ($row->quantity ?? 1);
                $map['routine'][(int) $routine->id][$key]
                    = ($map['routine'][(int) $routine->id][$key] ?? 0) + $qty;
                if ($row->checklist_item_id !== null) {
                    $map['step'][(int) $row->checklist_item_id][$key]
                        = ($map['step'][(int) $row->checklist_item_id][$key] ?? 0) + $qty;
                }
            }
        }

        return $map;
    }

    private function preloadRoutineNotes(int $userId, $routines, Carbon $from, Carbon $to): void
    {
        if ($routines->isEmpty()) {
            return;
        }
        $rows = RoutineNote::where('user_id', $userId)
            ->whereIn('routine_id', $routines->pluck('id'))
            ->whereBetween('occurred_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->get()
            ->groupBy('routine_id');
        foreach ($routines as $routine) {
            $list = $rows->get($routine->id, collect());
            $routine->setRelation('routineNotes', $list);
        }
    }

    /**
     * Split routines into: occurring today, later-this-week, later-this-month,
     * plus completion counts for the selected date (pure PHP, no queries).
     */
    private function splitRoutines($routines, Carbon $date): array
    {
        // Sorting is intentionally deferred until after decoration, because the
        // visible slot is driven by the first unfinished scheduled step.
        $today = $routines
            ->filter(fn ($r) => $r->occursOn($date))
            ->values();

        // Buckets: routines NOT occurring today but still relevant this week / this month
        $weekStart = $date->copy()->startOfWeek(Carbon::SATURDAY);
        $weekEnd = $weekStart->copy()->addDays(6);

        $weekBucket = $routines
            ->filter(fn ($r) => ! $r->occursOn($date))
            ->filter(function ($r) use ($weekStart, $weekEnd) {
                if ($r->frequency === 'weekly' && empty($r->decodedDays())) {
                    return true; // weekly with no days selected → "this week" bucket
                }
                for ($i = 0; $i < 7; $i++) {
                    $d = $weekStart->copy()->addDays($i);
                    if ($d->between($weekStart, $weekEnd) && $r->occursOn($d)) {
                        return true;
                    }
                }

                return false;
            })
            ->filter(fn ($r) => ! $r->occursOn($date))
            ->values();

        $monthBucket = $routines
            ->filter(fn ($r) => $r->frequency === 'monthly')
            ->filter(function ($r) use ($date) {
                if (empty($r->decodedMonthDays())) {
                    return true; // monthly with no days selected → "this month" bucket
                }
                // occurs later this month but not today
                if ($r->occursOn($date)) {
                    return false;
                }
                $daysInMonth = $date->daysInMonth;
                for ($d = 1; $d <= $daysInMonth; $d++) {
                    $candidate = $date->copy()->startOfMonth()->addDays($d - 1);
                    if ($r->occursOn($candidate)) {
                        return true;
                    }
                }

                return false;
            })
            ->filter(fn ($r) => ! $r->occursOn($date))
            ->values();

        // Avoid duplicates in both buckets
        $weekIds = $weekBucket->pluck('id')->all();
        $monthBucket = $monthBucket->filter(fn ($r) => ! in_array($r->id, $weekIds))->values();

        // Avoid habits are counted separately from the do-able items: they can
        // never be ticked done, only slipped, so they must not sit in the
        // done/total ratio (their slips hit the day bar as a penalty instead).
        $countable = $today->reject(fn ($r) => $r->isAvoid());
        $done = $countable->filter(fn ($r) => $r->completedOn($date))->count();

        return [
            'today' => $today,
            'week' => $weekBucket,
            'month' => $monthBucket,
            'done' => $done,
            'total' => $countable->count(),
        ];
    }

    /**
     * Attach habit-ring data from already-loaded relations (no queries):
     * adherence %, streak, last-7 squares + per-day step states.
     */
    private function decorateHabitMetricsBulk($routines, Carbon $date, array $stepMap, array $violationMap = []): void
    {
        foreach ($routines as $routine) {
            $isAvoid = $routine->isAvoid();
            $dayKey = $date->toDateString();

            if ($isAvoid) {
                // Clean-day metrics: today is excluded until violated.
                $m = $routine->avoidMetrics($date);
                $routine->ringRate = $m['rate'];
                $routine->ringStreak = $m['current'];
                $routine->ringBest = $m['best'];
                $routine->ringLast7 = $m['last7'];
            } else {
                $completedSet = $routine->relationLoaded('completions')
                    ? $routine->completions
                        ->filter(fn ($c) => ($c->status ?? RoutineCompletion::STATUS_DONE) === RoutineCompletion::STATUS_DONE)
                        ->map(fn ($c) => $c->completed_date instanceof Carbon
                            ? $c->completed_date->toDateString()
                            : Carbon::parse($c->completed_date)->toDateString())
                        ->flip()
                    : [];

                $m = $this->habitMetricsFromSet($routine, $completedSet, $date);
                $routine->ringRate = $m['rate'];
                $routine->ringStreak = $m['streak'];
                $routine->ringLast7 = $m['last7'];
            }

            $steps = $routine->relationLoaded('checklistItems')
                ? $routine->checklistItems->sortBy(fn ($s) => $s->sortKey())->values()
                : collect();

            $routine->ringSteps = $steps->map(function ($s) use ($routine, $isAvoid, $stepMap, $violationMap, $dayKey) {
                $violatedQty = $isAvoid ? (int) ($violationMap['step'][(int) $s->id][$dayKey] ?? 0) : 0;

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'completed' => $isAvoid ? false : isset($stepMap[(int) $s->id][$dayKey]),
                    'skipped' => ! $isAvoid && $s->relationLoaded('completions')
                        && $s->completions->contains(fn ($c) => ($c->status ?? null) === RoutineCheckitemCompletion::STATUS_SKIPPED
                            && ($c->completed_date instanceof Carbon
                                ? $c->completed_date->toDateString()
                                : Carbon::parse($c->completed_date)->toDateString()) === $dayKey),
                    'violated' => $violatedQty > 0,
                    'violation_qty' => $violatedQty,
                    'target_sets' => (int) ($s->target_sets ?? 1),
                    'unit' => $s->unit,
                    'time_period' => $s->time_period,
                    'scheduled_time' => $s->scheduled_time,
                    'period_label' => $s->periodLabel(),
                    'period_icon' => $s->periodIcon(),
                    'period_color' => $s->periodColor(),
                    'time_label' => $s->scheduledTimeLabel(),
                    'sort_key' => $s->sortKey(),
                    'sets' => $routine->relationLoaded('logs')
                        ? $routine->logs
                            ->filter(fn ($l) => (int) $l->checklist_item_id === (int) $s->id
                                && (($l->completed_date instanceof Carbon)
                                    ? $l->completed_date->toDateString()
                                    : substr((string) $l->completed_date, 0, 10)) === $dayKey)
                            ->mapWithKeys(fn ($l) => [(int) $l->set_no => (float) $l->value])
                            ->all()
                        : [],
                ];
            })->values();

            $hasSchedule = fn ($s) => ! empty($s['period_label']) || ! empty($s['time_label']);
            // Avoid habits resolve steps by violation, not by check: a violated
            // step counts as settled for the day, the rest stay open.
            $isSettled = $isAvoid
                ? fn ($s) => ! empty($s['violated'])
                : fn ($s) => ! empty($s['completed']) || ! empty($s['skipped']);

            $activeStep = $routine->ringSteps->first(fn ($s) => ! $isSettled($s) && $hasSchedule($s));
            if (! $activeStep) {
                $activeStep = $routine->ringSteps->last(fn ($s) => $hasSchedule($s));
            }

            if ($activeStep) {
                $routine->activeStepSchedule = [
                    'period_label' => $activeStep['period_label'],
                    'period_icon' => $activeStep['period_icon'],
                    'period_color' => $activeStep['period_color'],
                    'time_label' => $activeStep['time_label'],
                    'time_period' => $activeStep['time_period'] ?? null,
                    'scheduled_time' => $activeStep['scheduled_time'] ?? null,
                    'step_id' => $activeStep['id'] ?? null,
                    'sort_order' => (int) ($steps->firstWhere('id', $activeStep['id'])?->sort_order ?? 0),
                ];
                $routine->activeStepSortKey = $activeStep['sort_key'];
            } else {
                $routine->activeStepSchedule = null;
                $routine->activeStepSortKey = null;
            }

            // Avoid day state: total slips today (routine + steps).
            $routine->avoidDayQty = $isAvoid
                ? (int) ($violationMap['routine'][(int) $routine->id][$dayKey] ?? 0)
                : 0;
            $routine->avoidDayViolated = $routine->avoidDayQty > 0;

            $routine->logValues = $routine->isTracked() ? $routine->loggedValues($date) : [];
        }
    }

    /**
     * Preload routine metric logs for [from..to] in ONE query.
     */
    private function preloadRoutineLogs(int $userId, $routines, Carbon $from, Carbon $to): void
    {
        if ($routines->isEmpty()) {
            return;
        }

        $rows = RoutineLog::where('user_id', $userId)
            ->whereIn('routine_id', $routines->pluck('id'))
            ->whereBetween('completed_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('checklist_item_id')->orderBy('set_no')
            ->get()
            ->groupBy('routine_id');

        foreach ($routines as $routine) {
            $routine->setRelation('logs', $rows->get($routine->id, collect()));
        }
    }

    /**
     * Log a tracked value for a routine day.
     * Value mode: {date, value}. Sets mode: {date, item_id, sets: {set_no: value}}.
     * Sets mode auto-completes the routine when every target set is logged.
     */
    public function logRoutine(Request $request, Routine $routine)
    {
        abort_if($routine->user_id !== Auth::id(), 403);
        abort_if(! $routine->isActive(), 404);
        abort_if(! $routine->isTracked(), 422, 'Routine is not tracked.');

        $date = $this->parseDate($request->input('date'))->startOfDay();

        if ($routine->tracking_mode === Routine::TRACKING_VALUE) {
            // Time-kind routines store minutes since midnight — clamp to a day.
            $max = $routine->isTimeValue() ? 1439 : 1000000;
            $data = $request->validate(['value' => "required|numeric|min:0|max:{$max}"]);
            RoutineLog::logValue(Auth::id(), $routine->id, $date, $data['value']);

            // A value routine has exactly one input per day: logging it
            // completes the routine, same as filling every set in sets mode.
            $fresh = $routine->fresh();
            $routineCompleted = $fresh->completedOn($date);
            if (! $routineCompleted) {
                $fresh->toggleOn($date);
                $routineCompleted = true;
            }

            app(LawEventService::class)->syncRoutineOutcome($routine->fresh(), $date);

            return response()->json([
                'ok' => true,
                'values' => $fresh->loggedValues($date),
                'routine_completed' => $routineCompleted,
                'streak' => $fresh->streakStats($date)['current'],
            ]);
        }

        // Sets mode.
        $data = $request->validate([
            'item_id' => 'required|integer',
            'sets' => 'required|array|min:1|max:20',
            'sets.*' => 'required|numeric|min:0|max:1000000',
        ]);
        $item = $routine->checklistItems()->whereKey($data['item_id'])->first();
        abort_if(! $item, 422, 'Invalid step.');

        foreach ($data['sets'] as $setNo => $value) {
            $setNo = max(1, min(20, (int) $setNo));
            RoutineLog::logValue(Auth::id(), $routine->id, $date, $value, $item->id, $setNo);
        }

        // A logged set auto-ticks its step (tick without a number is not allowed).
        $key = RoutineCheckitemCompletion::dateKey($date);
        $stepDone = RoutineCheckitemCompletion::where('checklist_item_id', $item->id)
            ->where('completed_date', $key)
            ->where('status', RoutineCheckitemCompletion::STATUS_DONE)
            ->exists();
        if (! $stepDone) {
            RoutineCheckitemCompletion::create([
                'user_id' => Auth::id(),
                'checklist_item_id' => $item->id,
                'completed_date' => $key,
                'completed_at' => now(),
            ]);
            $stepDone = true;
        }

        $fresh = $routine->fresh();
        $routineCompleted = $fresh->completedOn($date);
        if (! $routineCompleted && $this->allSetsLogged($fresh, $date)) {
            $fresh->toggleOn($date);
            $routineCompleted = true;
        }

        $stepsDone = $fresh->checklistItems()->get()
            ->mapWithKeys(function ($it) use ($key) {
                $done = RoutineCheckitemCompletion::where('checklist_item_id', $it->id)
                    ->where('completed_date', $key)
                    ->where('status', RoutineCheckitemCompletion::STATUS_DONE)
                    ->exists();

                return [(int) $it->id => $done];
            })->all();

        app(LawEventService::class)->syncRoutineOutcome($routine->fresh(), $date);

        return response()->json([
            'ok' => true,
            'routine_completed' => $routineCompleted,
            'steps_done' => $stepsDone,
            'values' => $fresh->loggedValues($date),
        ]);
    }

    /**
     * Every step has logs for set 1..target_sets on the given date.
     */
    private function allSetsLogged(Routine $routine, Carbon $date): bool
    {
        $items = $routine->checklistItems()->get();
        if ($items->isEmpty()) {
            return false;
        }
        $key = $date->toDateString();
        $logs = RoutineLog::where('user_id', $routine->user_id)
            ->where('routine_id', $routine->id)
            ->where('completed_date', $key)
            ->whereNotNull('checklist_item_id')
            ->get()
            ->groupBy('checklist_item_id');

        foreach ($items as $item) {
            $have = isset($logs[$item->id]) ? $logs[$item->id]->pluck('set_no')->map(fn ($n) => (int) $n)->all() : [];
            for ($s = 1; $s <= max(1, (int) $item->target_sets); $s++) {
                if (! in_array($s, $have, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Pure-PHP version of Routine::habitMetrics() using a preloaded completed set.
     */
    private function habitMetricsFromSet(Routine $routine, $completedSet, Carbon $date): array
    {
        $date = $date->copy()->startOfDay();
        $todayKey = $date->toDateString();

        // 30-day adherence (excluding today when still open).
        $from30 = $date->copy()->subDays(29);
        $occ30 = $routine->occurrenceDates($from30, $date);
        if ($occ30 && end($occ30) === $todayKey && ! isset($completedSet[$todayKey])) {
            array_pop($occ30);
        }
        $done30 = count(array_intersect($occ30, array_keys(is_array($completedSet) ? $completedSet : $completedSet->toArray())));
        $rate = count($occ30) ? (int) round($done30 / count($occ30) * 100) : 0;

        // Current streak over the trailing year.
        $fromYear = $date->copy()->subYear();
        $occYear = $routine->occurrenceDates($fromYear, $date);
        if ($occYear && end($occYear) === $todayKey && ! isset($completedSet[$todayKey])) {
            array_pop($occYear);
        }
        $streak = 0;
        for ($i = count($occYear) - 1; $i >= 0; $i--) {
            if (! isset($completedSet[$occYear[$i]])) {
                break;
            }
            $streak++;
        }

        // Last-7 squares.
        $now = now()->startOfDay();
        $last7 = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = $date->copy()->subDays($i);
            $key = $day->toDateString();
            $occurs = (! $routine->created_at || ! $day->lt($routine->created_at->copy()->startOfDay()))
                && $routine->occursOn($day);

            $state = 'na';
            if ($day->isFuture() || $day->isSameDay($now)) {
                $state = $day->isSameDay($now) ? 'today' : 'future';
            } elseif ($occurs) {
                $state = isset($completedSet[$key]) ? 'done' : 'missed';
            }

            $last7[] = ['date' => $key, 'state' => $state];
        }

        return ['rate' => $rate, 'streak' => $streak, 'last7' => $last7];
    }

    /**
     * P4: compact plan chips for a week column (one card per allocation).
     * Skips task-linked rows already shown as tasks (dedupe by task_id).
     * Standalone, bundle and workout allocations always show with a clock.
     *
     * @return array<int, array{kind:string, title:string, clock:?string, done:bool}>
     */
    private function planChipsForDay(Collection $dayTasks, Collection $chipItems, Carbon $day): array
    {
        $taskIds = $dayTasks->pluck('id')->map(fn ($v) => (int) $v)->flip();
        $key = $day->toDateString();
        $chips = [];
        foreach ($chipItems as $pi) {
            $piDate = $pi->date instanceof Carbon ? $pi->date->toDateString() : substr((string) $pi->date, 0, 10);
            if ($piDate !== $key) {
                continue;
            }
            if ($pi->task_id !== null && isset($taskIds[(int) $pi->task_id])) {
                continue;
            }
            $clock = $pi->start_time ? substr((string) $pi->start_time, 0, 5) : null;
            if ($pi->end_time && $clock) {
                $clock .= '–'.substr((string) $pi->end_time, 0, 5);
            }
            $chips[] = [
                'kind' => $pi->workout_day_id !== null ? 'workout' : (((bool) ($pi->is_bundle ?? false)) ? 'bundle' : 'task'),
                'title' => $pi->task?->title ?? $pi->title ?? ('#'.$pi->id),
                'clock' => $clock,
                'done' => $pi->task !== null
                    ? $pi->task->status === 'completed'
                    : $pi->decision_status === \App\Models\PlanItem::DECISION_CARRIED,
            ];
            if (count($chips) >= 8) {
                break;
            }
        }

        return $chips;
    }

    private function sortByPriority($tasks, bool $byDate = false): Collection
    {
        // Overdue lists care about dates first; the day plan uses the
        // scheduled order: period → manual drag order → priority → exact time.
        if ($byDate) {
            return $tasks->sortBy(fn ($t) => [
                $t->due_date ? Carbon::parse($t->due_date)->timestamp : PHP_INT_MAX,
                $this->periodOrder($t->time_period),
                (int) ($t->sort_order ?? 0),
                self::PRIORITY_ORDER[$t->priority] ?? 3,
            ])->values();
        }

        return $tasks->sortBy(fn ($t) => [
            $this->periodOrder($t->time_period),
            (int) ($t->sort_order ?? 0),
            self::PRIORITY_ORDER[$t->priority] ?? 3,
            $t->due_time ? substr((string) $t->due_time, 0, 5) : '99:99',
            $t->due_date ? Carbon::parse($t->due_date)->timestamp : PHP_INT_MAX,
        ])->values();
    }

    private function periodOrder(?string $period): int
    {
        if (! $period) {
            return 99;
        }

        return (int) config("routines.periods.{$period}.order", 99);
    }

    /**
     * S1′ union read helpers (data only, no Blade changes).
     * Active single-task PlanItems join Task collections by task_id
     * (dedupe). Item wins as display source: every merged task carries
     * `planItem` (start/end/zone). Bundles, workout blocks, and
     * cancelled/backlog decisions never merge.
     */
    private function planItemsForRange($user, ?string $from, string $to, bool $unresolvedPast = false)
    {
        $query = \App\Models\PlanItem::forUser($user->id)
            ->whereNotNull('task_id')
            ->whereNull('workout_day_id')
            ->where(function ($w) {
                $w->whereNull('is_bundle')->orWhere('is_bundle', false);
            });
        if ($unresolvedPast) {
            $query->where('decision_status', \App\Models\PlanItem::DECISION_PENDING)
                ->whereDate('date', '<', $to);
        } else {
            $query->whereBetween('date', [$from, $to])
                ->whereNotIn('decision_status', [\App\Models\PlanItem::DECISION_CANCELLED, \App\Models\PlanItem::DECISION_BACKLOG]);
        }

        return $query->with(['task' => fn ($t) => $t->with('project:id,name')])
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->get();
    }

    private function attachPlanItems($user, Collection $tasks, $items, bool $onlyOpen = false): void
    {
        $activeIds = Project::activeIdsForUser($user->id);
        $byTask = $tasks->keyBy('id');
        foreach ($items as $pi) {
            $t = $pi->task;
            if (! $t) {
                continue;
            }
            if ($t->project_id !== null && ! in_array($t->project_id, $activeIds, true)) {
                continue;
            }
            $existing = $byTask->get($t->id);
            if ($existing) {
                $existing->setRelation('planItem', $pi);
            } else {
                if ($onlyOpen && $t->status === 'completed') {
                    continue;
                }
                $t->setRelation('planItem', $pi);
                $tasks->push($t);
                $byTask->put($t->id, $t);
            }
        }
    }

    private function mergePlanItems($user, Collection $tasks, ?string $from, string $to, bool $unresolvedPast = false): void
    {
        $this->attachPlanItems(
            $user, $tasks,
            $this->planItemsForRange($user, $from, $to, $unresolvedPast),
            $unresolvedPast
        );
    }

    private function parseDate(?string $value): Carbon
    {
        if ($value) {
            try {
                return Carbon::parse($value);
            } catch (\Exception $e) {
                // fall through to now()
            }
        }

        return now();
    }
}
