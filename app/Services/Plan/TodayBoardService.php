<?php

namespace App\Services\Plan;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\RoutinePlannerService;
use App\Services\WorkoutBlockService;
use Carbon\Carbon;

/**
 * Read model of the merged «Today» board.
 *
 * One row per thing: the timeline already folds linked time entries and day
 * logs into their plan item, and this service folds the full routine payload
 * into the read-only routine rows of the timeline. Tasks with an active plan
 * item are never emitted twice.
 */
class TodayBoardService
{
    public function __construct(
        private readonly PlanDayViewService $view,
        private readonly TodayRowFactory $factory,
        private readonly RoutinePlannerService $routines,
    ) {}

    /**
     * Live Now/Next slice (polled by the board every 60s).
     */
    public function nowNext(User $user, Carbon $day): array
    {
        $timeline = $this->view->timeline($user, $day, true);

        return NowNextService::forDay($user, $day, $timeline);
    }

    /**
     * Light counters for the unified «needs a decision» strip.
     * DECISION: the overdue-tasks and needs-attention queues are merged here;
     * revisit the merge after the review panel ships.
     */
    public function decisionQueue(User $user): array
    {
        $pastItems = PlanItem::forUser($user->id)
            ->unresolved()
            ->withoutWorkouts(app(WorkoutBlockService::class)->activeDayTitles($user))
            ->get(['id', 'task_id']);
        $pastTaskIds = $pastItems->pluck('task_id')->filter()->unique()->map(fn ($v) => (int) $v)->all();
        $overdue = Task::where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->whereDate('due_date', '<', today()->toDateString())
            ->where(function ($w) use ($user) {
                $w->whereNull('project_id')->orWhereIn('project_id', Project::activeIdsForUser($user->id));
            })
            ->when($pastTaskIds !== [], fn ($q) => $q->whereNotIn('id', $pastTaskIds))
            ->count();

        return [
            'unresolved_items' => (int) $pastItems->count(),
            'overdue_tasks' => (int) $overdue,
            'total' => (int) $pastItems->count() + (int) $overdue,
        ];
    }

    /** Goal card only (cheap part: no timeline or routines query). */
    public function goalForDay(User $user, Carbon $day): array
    {
        return $this->goalFrom($this->view->dayData($user, $day));
    }

    private function goalFrom(array $dayData): array
    {
        return [
            'card' => $dayData['goalCard'] ?? null,
            'day_targets' => $dayData['goalDayTargets'] ?? [],
            'day_projects' => $dayData['goalDayProjects'] ?? [],
            'rest' => $dayData['goalRest'] ?? null,
        ];
    }

    public function forDay(User $user, Carbon $day, bool $gaps = true): array
    {
        $timeline = $this->view->timeline($user, $day, $gaps);
        $dayData = $this->view->dayData($user, $day);
        $routinesData = $this->routines->getDayRoutinesData($user, $day);
        app(TodayRoutineStore::class)->setMany($routinesData['today']);

        $routineRows = [];
        $all = [];
        $sort = 0;

        $zones = [];
        foreach ($timeline['zones'] as $zone) {
            $zoneId = isset($zone['zone']['id']) ? (int) $zone['zone']['id'] : null;
            $rows = [];
            foreach ($zone['rows'] as $raw) {
                $row = $this->factory->fromTimeline($raw, $zoneId, $sort++, $day->toDateString(), true);
                $rows[] = $row;
                $all[] = $row;
                if ($row->kind === TodayRow::KIND_ROUTINE && ! empty($row->payload['routine_id'])) {
                    $routineRows[(int) $row->payload['routine_id']] = $row;
                }
            }
            $zones[] = [
                'id' => $zoneId,
                'name' => $zone['zone']['name'] ?? '',
                'kind' => $zone['zone']['kind'] ?? null,
                'legacy_period' => $zone['zone']['legacy_period'] ?? null,
                'start_time' => $zone['zone']['start_time'] ?? null,
                'end_time' => $zone['zone']['end_time'] ?? null,
                'capacity_minutes' => (int) ($zone['zone']['capacity_minutes'] ?? 0),
                'planned_minutes' => (int) ($zone['planned_minutes'] ?? 0),
                'actual_minutes' => (int) ($zone['actual_minutes'] ?? 0),
                'item_count' => count($rows),
                'gaps' => $zone['gaps'] ?? [],
                'rows' => $rows,
            ];
        }

        $unzoned = [];
        foreach ($timeline['unzoned'] as $raw) {
            $row = $this->factory->fromTimeline($raw, null, $sort++, $day->toDateString(), false);
            $unzoned[] = $row;
            $all[] = $row;
            if ($row->kind === TodayRow::KIND_ROUTINE && ! empty($row->payload['routine_id'])) {
                $routineRows[(int) $row->payload['routine_id']] = $row;
            }
        }

        $routineOnly = [];
        foreach ($routinesData['today'] as $routine) {
            $routineRow = $this->factory->fromRoutine($routine, $day, $sort++);
            $id = (int) $routine->id;
            if (isset($routineRows[$id])) {
                $this->factory->mergeRoutine($routineRows[$id], $routineRow);
            } else {
                $routineOnly[] = $routineRow;
                $all[] = $routineRow;
            }
        }
        /* Untimed routines follow the clock of the day, not the query order. */
        usort($routineOnly, function (TodayRow $a, TodayRow $b): int {
            return ($a->start ?? '99:99') <=> ($b->start ?? '99:99');
        });

        /* Routines with a start_time or a time_period live inside their zone.
           Only routines with neither stay in the separate routines group. */
        if ($routineOnly !== [] && $zones !== []) {
            $periodAt = [];
            foreach ((array) config('routines.periods', []) as $key => $period) {
                $periodAt[$key] = (int) ($period['at'] ?? 0) * 60;
            }
            $toMin = fn ($t) => ((int) substr((string) $t, 0, 2)) * 60 + (int) substr((string) $t, 3, 2);
            $placed = [];
            foreach ($routineOnly as $idx => $row) {
                $target = null;
                foreach ($zones as $zi => $zone) {
                    if (empty($zone['start_time']) || empty($zone['end_time'])) {
                        continue;
                    }
                    $zs = $toMin($zone['start_time']);
                    $ze = $toMin($zone['end_time']);
                    if ($ze <= $zs) {
                        $ze = 24 * 60;
                    }
                    if ($row->start !== null) {
                        $rs = $toMin($row->start);
                        if ($rs >= $zs && $rs < $ze) {
                            $target = $zi;
                            break;
                        }
                    } elseif ($row->period && isset($periodAt[$row->period])) {
                        $rp = $periodAt[$row->period];
                        if ($rp >= $zs && $rp < $ze) {
                            $target = $zi;
                            break;
                        }
                    }
                }
                if ($target !== null) {
                    $row->zoneId = $zones[$target]['id'];
                    $row->group = $row->zoneId ? TodayRow::GROUP_ZONE.':'.$row->zoneId : TodayRow::GROUP_UNZONED;
                    $zones[$target]['rows'][] = $row;
                    $placed[$idx] = true;
                }
            }
            if ($placed !== []) {
                $routineOnly = array_values(array_filter($routineOnly, fn ($k) => ! isset($placed[$k]), ARRAY_FILTER_USE_KEY));
                foreach ($zones as &$zone) {
                    usort($zone['rows'], fn (TodayRow $a, TodayRow $b) => ($a->start ?? '99:99') <=> ($b->start ?? '99:99') ?: ($a->sort <=> $b->sort));
                    $zone['item_count'] = count($zone['rows']);
                }
                unset($zone);
            }
        }

        /* A bundle already contains its member tasks: never list them twice. */
        $bundleMemberIds = collect($all)
            ->filter(fn (TodayRow $row) => $row->kind === TodayRow::KIND_BUNDLE)
            ->flatMap(fn (TodayRow $row) => collect($row->meta['members'] ?? [])->pluck('task_id'))
            ->filter()
            ->map(fn ($v) => (int) $v)
            ->flip()
            ->all();
        if ($bundleMemberIds !== []) {
            $keep = fn (TodayRow $row) => ! (in_array($row->kind, [TodayRow::KIND_TASK, TodayRow::KIND_PLAN], true)
                && isset($bundleMemberIds[(int) ($row->payload['task_id'] ?? 0)]));
            $all = array_values(array_filter($all, $keep));
            foreach ($zones as &$zone) {
                $zone['rows'] = array_values(array_filter($zone['rows'], $keep));
                $zone['item_count'] = count($zone['rows']);
            }
            unset($zone);
            $unzoned = array_values(array_filter($unzoned, $keep));
            $routineOnly = array_values(array_filter($routineOnly, $keep));
        }

        /* Safety net: one row per identity. A plan item is one row, and a task
           is one row even if both a task row and a plan row exist. Several
           plan items of the same task on one day also fold into one row.
           Dead rows (cancelled/skipped) with the same title are one row too:
           a duplicated cancelled box must never show up twice. */
        $seen = [];
        $dedupe = function (array $rows) use (&$seen): array {
            return array_values(array_filter($rows, function (TodayRow $row) use (&$seen): bool {
                $taskId = (int) ($row->payload['task_id'] ?? 0);
                $itemId = (int) ($row->payload['plan_item_id'] ?? 0);
                $byTask = in_array($row->kind, [TodayRow::KIND_TASK, TodayRow::KIND_PLAN, TodayRow::KIND_BUNDLE, TodayRow::KIND_STANDALONE], true) && $taskId > 0;
                $key = $byTask
                    ? 'task:'.$taskId
                    : ($itemId > 0 ? 'item:'.$itemId : $row->key);
                if (in_array($row->state, ['cancelled', 'skipped'], true)) {
                    $key = 'dead:'.$row->kind.'|'.trim((string) $row->title);
                }
                if (isset($seen[$key])) {
                    return false;
                }
                $seen[$key] = true;

                return true;
            }));
        };

        foreach ($zones as &$zone) {
            $zone['rows'] = $dedupe($zone['rows']);
            $zone['item_count'] = count($zone['rows']);
        }
        unset($zone);
        $unzoned = $dedupe($unzoned);
        $routineOnly = $dedupe($routineOnly);
        $all = [];
        foreach ($zones as $zone) {
            foreach ($zone['rows'] as $row) {
                $all[] = $row;
            }
        }
        $all = array_merge($all, $unzoned, $routineOnly);

        /* T3: inside every zone order by start, then untimed rows by sort. */
        foreach ($zones as &$zone) {
            usort($zone['rows'], fn (TodayRow $a, TodayRow $b) => ($a->start ?? '99:99') <=> ($b->start ?? '99:99') ?: ($a->sort <=> $b->sort));
            $zone['item_count'] = count($zone['rows']);
        }
        unset($zone);

        $nowNext = NowNextService::forDay($user, $day, $timeline);

        $counts = [
            'items' => count($all),
            'open' => count(array_filter($all, fn (TodayRow $row) => ! $row->isSettled())),
            'done' => count(array_filter($all, fn (TodayRow $row) => $row->state === 'completed')),
            'routines_done' => (int) ($routinesData['done'] ?? 0),
            'routines_total' => (int) ($routinesData['total'] ?? 0),
        ];

        return [
            'date' => $day->toDateString(),
            'zones' => array_map(fn (array $zone) => array_merge($zone, [
                'rows' => array_map(fn (TodayRow $row) => $row->toArray(), $zone['rows']),
            ]), $zones),
            'unzoned' => array_map(fn (TodayRow $row) => $row->toArray(), $unzoned),
            'routines' => array_map(fn (TodayRow $row) => $row->toArray(), $routineOnly),
            'summary' => $timeline['summary'] ?? [],
            'pending_past_count' => (int) ($timeline['pending_past_count'] ?? 0),
            'counts' => $counts,
            'goal' => $this->goalFrom($dayData),
            'now_next' => $nowNext,
            'decision_queue' => $this->decisionQueue($user),
            'periods' => $dayData['periodMeta'] ?? [],
        ];
    }
}
