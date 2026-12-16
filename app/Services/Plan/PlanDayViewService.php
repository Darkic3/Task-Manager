<?php

namespace App\Services\Plan;

use App\Http\Controllers\Concerns\GroupsPlanItems;
use App\Models\DayLog;
use App\Models\DayZone;
use App\Models\Goal;
use App\Models\GoalDayTarget;
use App\Models\GoalRoutineLink;
use App\Models\GoalWeekTarget;
use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Routine;
use App\Models\RoutineLog;
use App\Models\WeeklyPlan;
use App\Services\DayTimelineService;
use App\Services\DayZoneService;
use App\Services\Goals\GoalMetricsService;
use App\Services\Goals\GoalShareService;
use App\Services\Goals\GoalWeekCardService;
use App\Services\Study\TaskPlanStatsService;
use App\Services\WorkoutBlockService;
use Carbon\Carbon;

/**
 * Shared read model for the planner day views.
 *
 * Owns the payload builders that used to live as private methods on
 * PlanDayController so the existing "Today plan" fragment and the new
 * merged "Today" board read from exactly one place.
 */
class PlanDayViewService
{
    use GroupsPlanItems;

    /**
     * Rest state for the viewed date (B7.4): gentle indicator + one-tap
     * toggle target. Null when no active goal.
     *
     * @return array{is_rest:bool, date:string, week_start:string}|null
     */
    public function goalRestFor($user, $goal, Carbon $day): ?array
    {
        if (! $goal) {
            return null;
        }
        $week = WeeklyPlan::weekStartFor($day);
        $target = GoalWeekTarget::where('user_id', $user->id)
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
     * Shared day payload for the day views (goal widgets, period metadata).
     */
    public function dayData($user, Carbon $day): array
    {
        // B3: compact goal summary (cached 60s, week of the viewed day).
        $goalCard = GoalWeekCardService::data($user, $day);

        // B7.3/B7.4: day-targets + project options + rest state for the VIEWED day.
        $activeGoal = Goal::forUser($user->id)->active()->first();
        $dayKey = $day->toDateString();
        $goalDayTargets = $activeGoal
            ? GoalDayTarget::where('user_id', $user->id)->where('goal_id', $activeGoal->id)
                ->whereDate('date', $dayKey)->with('project:id,name')->get()
            : collect();
        if ($activeGoal) {
            // The widget follows the viewed day, not the real today.
            $goalCard['today'] = GoalMetricsService::today($user, $activeGoal, $day);
        }
        $goalDayProjects = ($activeGoal && $activeGoal->project_id !== null)
            ? Project::where('user_id', $user->id)->where('parent_id', $activeGoal->project_id)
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
            'plan' => null,
            'weekStart' => WeeklyPlan::weekStartFor($day),
            'items' => collect(),
            'groups' => [],
            'pendingPastCount' => 0,
            'actualSeconds' => 0,
            'actualQuantity' => 0.0,
            'planStats' => [],
            'unrecordedBundles' => [],
            'goalCard' => $goalCard,
            'goalShares' => $activeGoal
                ? GoalShareService::forWeek($user, $activeGoal, $day)
                : null,
            'goalDayTargets' => $goalDayTargets,
            'goalDayProjects' => $goalDayProjects,
            'goalRest' => $goalRest,
            'periodMeta' => $this->planPeriodMeta(),
            'periodOrder' => $this->planPeriodOrder(),
        ];
    }

    /**
     * Timeline payload shared by the day fragment and now/next.
     */
    public function timeline($user, Carbon $day, bool $gaps = true): array
    {
        app(DayZoneService::class)->ensureDefaults($user);
        app(WorkoutBlockService::class)->ensureBlocks($user, $day, $day);

        $timeline = app(DayTimelineService::class)->day($user, $day, ['gaps' => $gaps]);

        $tlTaskIds = collect($timeline['zones'] ?? [])->flatMap(fn ($z) => $z['rows'] ?? [])
            ->merge($timeline['unzoned'] ?? [])
            ->pluck('ids.task_id')->filter()->unique()->map(fn ($v) => (int) $v)->values()->all();
        $tlStats = $tlTaskIds !== [] ? TaskPlanStatsService::forTasks($user, $tlTaskIds) : [];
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

        return $timeline;
    }

    /**
     * Close-day panel data (unfinished, gaps, sleep, reflection, summary, tomorrow).
     */
    public function closePayload($user, Carbon $day, array $timeline): array
    {
        $dateKey = $day->toDateString();

        $unfinished = PlanItem::forUser($user->id)
            ->whereDate('date', $dateKey)
            ->where('decision_status', PlanItem::DECISION_PENDING)
            ->where(function ($q) {
                $q->whereNull('execution_status')
                    ->orWhere('execution_status', '!=', PlanItem::EXEC_COMPLETED);
            })
            ->whereDoesntHave('task', fn ($task) => $task->where('status', 'completed'))
            ->with(['task:id,title', 'workoutDay:id,title'])
            ->orderBy('sort_order')->orderBy('id')
            ->get();
        $zoneNames = DayZone::where('user_id', $user->id)
            ->whereIn('id', $unfinished->pluck('day_zone_id')->filter()->unique()->values()->all())
            ->pluck('name', 'id');
        $unfinished = $unfinished->map(fn ($i) => [
            'id' => (int) $i->id,
            'title' => $i->task?->title ?? $i->title ?? ('#'.$i->id),
            'kind' => $i->workout_day_id !== null ? 'workout' : ((bool) ($i->is_bundle ?? false) ? 'bundle' : 'task'),
            'task_id' => $i->task_id !== null ? (int) $i->task_id : null,
            'workout_day_id' => $i->workout_day_id !== null ? (int) $i->workout_day_id : null,
            'is_bundle' => (bool) ($i->is_bundle ?? false),
            'period' => $i->period,
            'zone_id' => $i->day_zone_id,
            'zone' => $i->day_zone_id ? ($zoneNames[$i->day_zone_id] ?? null) : null,
            'start' => $i->start_time ? substr((string) $i->start_time, 0, 5) : null,
            'end' => $i->end_time ? substr((string) $i->end_time, 0, 5) : null,
        ])->values()->all();

        $gaps = [];
        foreach (($timeline['zones'] ?? []) as $z) {
            foreach (($z['gaps'] ?? []) as $g) {
                if (count($gaps) >= 5) {
                    break 2;
                }
                $gaps[] = ['start' => $g['start'], 'end' => $g['end'], 'minutes' => (int) $g['minutes']];
            }
        }

        $sleep = null;
        $activeGoal = Goal::forUser($user->id)->active()->first(['id']);
        if ($activeGoal) {
            $link = GoalRoutineLink::where('user_id', $user->id)
                ->where('goal_id', $activeGoal->id)
                ->where('direction', GoalRoutineLink::DIRECTION_SLEEP)
                ->first();
            if ($link) {
                $routine = Routine::where('id', $link->routine_id)->where('user_id', $user->id)->first();
                if ($routine && $routine->isTimeValue()) {
                    $logged = RoutineLog::where('user_id', $user->id)
                        ->where('routine_id', $routine->id)->where('completed_date', $dateKey)
                        ->latest('id')->first();
                    $sleep = [
                        'routine_id' => (int) $routine->id,
                        'title' => $routine->title,
                        'value' => $logged ? (int) $logged->value : null,
                        'target_time' => $link->target_time,
                    ];
                }
            }
        }

        $reflection = DayLog::where('user_id', $user->id)
            ->where('date', $dateKey)->where('kind', DayLog::KIND_JOURNAL)
            ->where('title', 'بازتاب روز')->latest('id')->first(['id', 'note']);

        $s = $timeline['summary'] ?? [];
        $tomorrow = $day->copy()->addDay();
        $tomItems = PlanItem::forUser($user->id)
            ->whereDate('date', $tomorrow->toDateString())
            ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
            ->with(['task:id,title'])
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        return [
            'unfinished' => $unfinished,
            'gaps' => $gaps,
            'sleep' => $sleep,
            'zones' => collect($timeline['zones'] ?? [])->map(fn ($z) => [
                'id' => $z['zone']['id'] ?? null, 'name' => $z['zone']['name'] ?? null,
            ])->filter(fn ($z) => $z['id'] !== null)->values()->all(),
            'reflection' => $reflection ? ['id' => (int) $reflection->id, 'note' => $reflection->note] : null,
            'summary' => [
                'planned' => (int) ($s['planned_minutes'] ?? 0),
                'done' => (int) ($s['done_minutes'] ?? 0),
                'unplanned' => (int) ($s['unplanned_minutes'] ?? 0),
            ],
            'tomorrow' => [
                'date' => $tomorrow->toDateString(),
                'total' => $tomItems->count(),
                'first' => $tomItems->take(3)->map(fn ($i) => $i->task?->title ?? $i->title ?? ('#'.$i->id))->values()->all(),
            ],
        ];
    }
}
