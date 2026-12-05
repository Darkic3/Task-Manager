<?php

namespace App\Http\Controllers;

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

        // Workout blocks for today..weekEnd (past days are skipped inside).
        // Runs before the loads so fresh blocks are already included.
        $weekEnd = $week->copy()->addDays(6);
        app(\App\Services\WorkoutBlockService::class)->ensureBlocks($user, $week, $weekEnd);

        $plan = WeeklyPlan::where('user_id', $user->id)
            ->whereDate('week_start', $week->toDateString())
            ->with([
                'expectations',
                'items' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'items.task' => fn ($q) => $q->select('id', 'user_id', 'project_id', 'title', 'status', 'priority', 'due_date'),
                'items.task.project' => fn ($q) => $q->select('id', 'name'),
                'items.members.task' => fn ($q) => $q->select('id', 'title', 'project_id', 'status'),
                'items.members.task.project' => fn ($q) => $q->select('id', 'name'),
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
        $goalShares = $activeGoal
            ? \App\Services\Goals\GoalShareService::forWeek($user, $activeGoal, $week)
            : null;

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
            'goalCard' => $goalCard,
            'goalShares' => $goalShares,
            'pickerProjects' => $pickerProjects,
            'pickerPathMap' => $pickerPathMap,
        ];

        // Workout session states for the board (one grouped query, no N+1):
        // keyed by workout_day_id + date so each block shows live state.
        $workoutDayIds = $items->whereNotNull('workout_day_id')->pluck('workout_day_id')->unique()->values();
        $shared['workoutSessions'] = ($plan && $workoutDayIds->isNotEmpty())
            ? \App\Models\WorkoutSession::where('user_id', $user->id)
                ->whereBetween('workout_date', [$week->toDateString(), $weekEnd->toDateString()])
                ->whereIn('workout_day_id', $workoutDayIds)
                ->get(['id', 'workout_day_id', 'workout_date', 'status'])
                ->keyBy(fn ($s) => $s->workout_day_id.'@'.$s->workout_date->toDateString())
            : collect();

        return view('plans.week.index', $shared);
    }
}
