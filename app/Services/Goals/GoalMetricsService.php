<?php

namespace App\Services\Goals;

use App\Models\Goal;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use Carbon\Carbon;

/**
 * Read-only goal metrics (B2).
 *
 * Definitions (fixed):
 * - "Study record" = TimeEntry status=stopped AND (is_study=true OR task_id
 *   inside the subtree of goal.project_id). Without project_id: is_study only.
 *   NOTE (reported): PlanExecutionController actual_minutes / startTimer rows
 *   do NOT set is_study (defaults false) — they are covered by the
 *   project-subtree branch, not by is_study.
 * - Minutes = duration_seconds/60. duration_seconds already excludes pauses
 *   (TimeEntry::stop(): ended-started-paused_seconds — verified).
 * - Day/week bucketing by started_at converted to app timezone.
 * - Block = study record with duration_seconds >= goal.block_min_minutes*60.
 * - Pages = SUM(pages_read) (never weight).
 * - tasks_done_leaf = tasks completed in range (completed_at, fallback
 *   updated_at like StudyReportService) inside the goal project subtree that
 *   have no children; parent = has children.
 * - active_day = day minutes >= goal.active_day_min_minutes.
 *
 * Query count is fixed (independent of record count): projects(1) +
 * tasks(1) + entries(1+1 with) + moves(1) + week target(1).
 */
final class GoalMetricsService
{
    /**
     * @return array{week_start:string, days:array, minutes:int, blocks:int, pages:float, tasks_done_leaf:int, tasks_done_parent:int, active_days:int, by_activity_type:array, by_zone:array, moving_avg_7d:array, pull_forward_count:int, carried_count:int, last_study_at:?string}
     */
    public static function week(User $user, Goal $goal, Carbon $weekStart): array
    {
        $start = WeeklyPlan::weekStartFor($weekStart)->startOfDay();
        $end = $start->copy()->addDays(6)->endOfDay();

        return self::aggregate($user, $goal, $start, $end);
    }

    /**
     * Same aggregate for an arbitrary range (ramp chart: caller loops weeks,
     * each week reuses the same fixed-query path; single group-by is used
     * inside for the entries fetch).
     */
    public static function range(User $user, Goal $goal, Carbon $from, Carbon $to): array
    {
        return self::aggregate(
            $user,
            $goal,
            $from->copy()->startOfDay(),
            $to->copy()->endOfDay()
        );
    }

    /**
     * Today totals + per-level "today share" from the same week's GoalWeekTarget.
     * share_today = ceil(remaining_week / remaining_days_till_friday).
     *
     * @return array{date:string, minutes:int, blocks:int, pages:float, share:array}
     */
    public static function today(User $user, Goal $goal, Carbon $date): array
    {
        $day = $date->copy()->startOfDay();
        $weekStart = WeeklyPlan::weekStartFor($day);
        $week = self::aggregate($user, $goal, $weekStart->copy()->startOfDay(), $weekStart->copy()->addDays(6)->endOfDay());

        $dayKey = $day->toDateString();
        $row = collect($week['daily'])->firstWhere('date', $dayKey)
            ?? ['minutes' => 0, 'blocks' => 0, 'pages' => 0.0];

        $target = \App\Models\GoalWeekTarget::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereDate('week_start', $weekStart->toDateString())
            ->first(['levels']);
        $levels = $target?->levels ?? [];

        // Remaining days today..Friday inclusive (week is Sat..Fri).
        $friday = $weekStart->copy()->addDays(6)->startOfDay();
        $remainingDays = max(1, (int) ($day->copy()->startOfDay()->diffInDays($friday, false) + 1));

        $share = [];
        foreach (['minutes', 'blocks', 'pages'] as $metric) {
            $lv = $levels[$metric] ?? null;
            if (! is_array($lv)) {
                $share[$metric] = null;
                continue;
            }
            $actual = $metric === 'minutes' ? $week['minutes'] : ($metric === 'blocks' ? $week['blocks'] : $week['pages']);
            $per = [];
            foreach (['floor', 'target', 'stretch'] as $k) {
                $lvl = isset($lv[$k]) && $lv[$k] !== null ? (float) $lv[$k] : null;
                if ($lvl === null) {
                    $per[$k] = null;
                    continue;
                }
                $remaining = max(0.0, $lvl - $actual);
                $per[$k] = [
                    'level' => $lvl,
                    'actual_week' => $actual,
                    'remaining_week' => round($remaining, 1),
                    'remaining_days' => $remainingDays,
                    'share_today' => (int) ceil($remaining / $remainingDays),
                ];
            }
            $share[$metric] = $per;
        }

        return [
            'date' => $dayKey,
            'minutes' => (int) ($row['minutes'] ?? 0),
            'blocks' => (int) ($row['blocks'] ?? 0),
            'pages' => round((float) ($row['pages'] ?? 0.0), 1),
            'share' => $share,
        ];
    }

    /**
     * @param  array{floor?:?float,target?:?float,stretch?:?float}|array  $levels
     * @return array{status:string, next:?string, gap:?float}
     */
    public static function levelStatus(float $actual, array $levels): array
    {
        $floor = $levels['floor'] ?? null;
        $target = $levels['target'] ?? null;
        $stretch = $levels['stretch'] ?? null;
        $floor = $floor !== null ? (float) $floor : null;
        $target = $target !== null ? (float) $target : null;
        $stretch = $stretch !== null ? (float) $stretch : null;

        if ($stretch !== null && $actual >= $stretch) {
            return ['status' => 'stretch', 'next' => null, 'gap' => 0.0];
        }
        if ($target !== null && $actual >= $target) {
            return ['status' => 'target', 'next' => $stretch !== null ? 'stretch' : null, 'gap' => $stretch !== null ? round($stretch - $actual, 1) : null];
        }
        if ($floor !== null && $actual >= $floor) {
            return ['status' => 'floor', 'next' => $target !== null ? 'target' : ($stretch !== null ? 'stretch' : null), 'gap' => ($target ?? $stretch) !== null ? round((float) ($target ?? $stretch) - $actual, 1) : null];
        }

        return ['status' => 'below_floor', 'next' => $floor !== null ? 'floor' : ($target !== null ? 'target' : ($stretch !== null ? 'stretch' : null)), 'gap' => ($floor ?? $target ?? $stretch) !== null ? round((float) ($floor ?? $target ?? $stretch) - $actual, 1) : null];
    }

    private static function aggregate(User $user, Goal $goal, Carbon $start, Carbon $end): array
    {
        $tz = config('app.timezone', 'UTC');
        $blockMin = max(1, (int) ($goal->block_min_minutes ?? 25));
        $activeMin = max(0, (int) ($goal->active_day_min_minutes ?? 20));

        // 1 query: all user projects (id+parent) → subtree in PHP.
        $allProjects = Project::where('user_id', $user->id)->get(['id', 'parent_id']);
        $childrenOf = [];
        foreach ($allProjects as $p) {
            if ($p->parent_id !== null) {
                $childrenOf[(int) $p->parent_id][] = (int) $p->id;
            }
        }
        $projectIds = null;
        if ($goal->project_id !== null) {
            $root = (int) $goal->project_id;
            $projectIds = [$root];
            $stack = [$root];
            $guard = 0;
            while ($stack !== [] && $guard++ < 1000) {
                $cur = array_pop($stack);
                foreach ($childrenOf[$cur] ?? [] as $ch) {
                    if (! in_array($ch, $projectIds, true)) {
                        $projectIds[] = $ch;
                        $stack[] = $ch;
                    }
                }
            }
        }

        // 1 query: tasks in scope (for leaf/parent done counts + subtree task ids).
        $taskQuery = Task::where('user_id', $user->id);
        if ($projectIds !== null) {
            $taskQuery->whereIn('project_id', $projectIds);
        }
        $tasks = $taskQuery->get(['id', 'project_id', 'parent_id', 'status', 'completed_at', 'updated_at']);
        $taskIds = $tasks->pluck('id')->map(fn ($v) => (int) $v)->all();
        $hasChild = [];
        foreach ($tasks as $t) {
            if ($t->parent_id !== null) {
                $hasChild[(int) $t->parent_id] = true;
            }
        }

        // Completion in range (completed_at fallback updated_at), app-tz day key.
        $tasksDoneLeaf = 0;
        $tasksDoneParent = 0;
        $fromKey = $start->copy()->timezone($tz)->toDateString();
        $toKey = $end->copy()->timezone($tz)->toDateString();
        foreach ($tasks as $t) {
            if ($t->status !== 'completed') {
                continue;
            }
            $at = $t->completed_at ?? $t->updated_at;
            if ($at === null) {
                continue;
            }
            $day = $at instanceof Carbon ? $at->copy()->timezone($tz)->toDateString() : Carbon::parse($at)->timezone($tz)->toDateString();
            if ($day < $fromKey || $day > $toKey) {
                continue;
            }
            if (isset($hasChild[(int) $t->id])) {
                $tasksDoneParent++;
            } else {
                $tasksDoneLeaf++;
            }
        }

        // 1 (+1 with) queries: stopped entries in extended window.
        // Extended 6 days back for moving averages at week start.
        $extStart = $start->copy()->subDays(6);
        $q = TimeEntry::where('user_id', $user->id)
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->whereBetween('started_at', [$extStart, $end]);
        if ($projectIds !== null) {
            $q->where(function ($w) use ($projectIds, $taskIds) {
                $w->where('is_study', true);
                $w->orWhereIn('project_id', $projectIds);
                if ($taskIds !== []) {
                    $w->orWhereIn('task_id', $taskIds);
                }
            });
        } else {
            $q->where('is_study', true);
        }
        // Single group-by-friendly fetch (+1 eager query for zones).
        $entries = $q->with('planItem:id,day_zone_id')
            ->get(['id', 'task_id', 'project_id', 'plan_item_id', 'started_at', 'duration_seconds', 'is_study', 'pages_read', 'activity_type']);

        // In-range study records only (extended part is for moving avg).
        $inRange = [];
        $extMinutesByDay = [];
        foreach ($entries as $e) {
            $day = $e->started_at instanceof Carbon
                ? $e->started_at->copy()->timezone($tz)->toDateString()
                : Carbon::parse($e->started_at)->timezone($tz)->toDateString();
            $minutes = (int) floor(((int) ($e->duration_seconds ?? 0)) / 60);
            $extMinutesByDay[$day] = ($extMinutesByDay[$day] ?? 0) + $minutes;
            $s = $e->started_at instanceof Carbon ? $e->started_at->copy()->timezone($tz) : Carbon::parse($e->started_at)->timezone($tz);
            if ($s->lt($start) || $s->gt($end)) {
                continue;
            }
            $inRange[] = ['e' => $e, 'day' => $day, 'minutes' => $minutes];
        }

        // Day buckets across the range.
        $days = [];
        $cursor = $start->copy()->timezone($tz)->startOfDay();
        $endDay = $end->copy()->timezone($tz)->startOfDay();
        while ($cursor->lte($endDay)) {
            $days[$cursor->toDateString()] = ['date' => $cursor->toDateString(), 'minutes' => 0, 'blocks' => 0, 'pages' => 0.0];
            $cursor->addDay();
        }

        $minutes = 0;
        $blocks = 0;
        $pages = 0.0;
        $byActivity = [];
        $byZone = [];
        $lastStudyAt = null;
        foreach ($inRange as $row) {
            /** @var TimeEntry $e */
            $e = $row['e'];
            $day = $row['day'];
            if (! isset($days[$day])) {
                continue;
            }
            $sec = (int) ($e->duration_seconds ?? 0);
            $m = (int) floor($sec / 60);
            $minutes += $m;
            $days[$day]['minutes'] += $m;
            $pg = $e->pages_read !== null ? max(0.0, (float) $e->pages_read) : 0.0;
            $pages += $pg;
            $days[$day]['pages'] = round($days[$day]['pages'] + $pg, 1);
            if ($sec >= $blockMin * 60) {
                $blocks++;
                $days[$day]['blocks']++;
            }
            $act = $e->activity_type ?? 'none';
            $byActivity[$act] = ($byActivity[$act] ?? 0) + $m;
            $zid = $e->planItem?->day_zone_id;
            if ($zid !== null) {
                $byZone[$zid] = ($byZone[$zid] ?? 0) + $m;
            }
            $at = $e->started_at instanceof Carbon ? $e->started_at->toIso8601String() : (string) $e->started_at;
            if ($lastStudyAt === null || strcmp($at, $lastStudyAt) > 0) {
                $lastStudyAt = $at;
            }
        }

        $activeDays = 0;
        foreach ($days as $d) {
            if ($d['minutes'] >= $activeMin) {
                $activeDays++;
            }
        }

        // Moving avg 7d per day (uses extended window).
        $moving = [];
        $orderedKeys = array_keys($days);
        foreach ($orderedKeys as $key) {
            $sum = 0;
            $cur = Carbon::parse($key)->startOfDay();
            for ($i = 6; $i >= 0; $i--) {
                $k = $cur->copy()->subDays($i)->toDateString();
                $sum += $extMinutesByDay[$k] ?? 0;
            }
            $moving[] = ['date' => $key, 'avg_minutes_7d' => round($sum / 7, 1)];
        }

        // 1 query: moves in range (carry vs pull-forward by reason).
        $itemIds = PlanItem::where('user_id', $user->id)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->pluck('id');
        $pull = 0;
        $carried = 0;
        if ($itemIds->isNotEmpty()) {
            $moves = PlanMove::whereIn('plan_item_id', $itemIds)->get(['reason', 'move_type']);
            foreach ($moves as $mv) {
                if (($mv->reason ?? null) === 'pull_forward') {
                    $pull++;
                }
                if (($mv->reason ?? null) === 'carry' || ($mv->move_type ?? null) === PlanMove::TYPE_CARRY) {
                    $carried++;
                }
            }
        }

        return [
            'week_start' => $start->copy()->toDateString(),
            'from' => $start->copy()->toDateString(),
            'to' => $end->copy()->toDateString(),
            'minutes' => $minutes,
            'blocks' => $blocks,
            'pages' => round($pages, 1),
            'tasks_done_leaf' => $tasksDoneLeaf,
            'tasks_done_parent' => $tasksDoneParent,
            'active_days' => $activeDays,
            'daily' => array_values($days),
            'by_activity_type' => $byActivity,
            'by_zone' => $byZone,
            'moving_avg_7d' => $moving,
            'pull_forward_count' => $pull,
            'carried_count' => $carried,
            'last_study_at' => $lastStudyAt,
        ];
    }
}
