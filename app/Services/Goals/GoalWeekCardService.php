<?php

namespace App\Services\Goals;

use App\Models\Goal;
use App\Models\GoalWeekTarget;
use App\Models\User;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Cached "goal this week" card payload (B3, 60s TTL).
 * Key: user+goal+week+CACHE VERSION. Invalidated on target update/copy
 * (forget) and on study-relevant writes (version bump via GoalCacheObserver).
 */
final class GoalWeekCardService
{
    /** @return array{goal:?Goal, week_start:string, levels:array, metrics:array, planned:array, overall:array, prev_levels:array, prev_actual:array, today:array, study_days:int, projects:array} */
    public static function data(User $user, Carbon $week): array
    {
        $weekStart = WeeklyPlan::weekStartFor($week)->startOfDay();
        $goal = Goal::forUser($user->id)->active()->first();
        if (! $goal) {
            return [
                'goal' => null, 'week_start' => $weekStart->toDateString(),
                'levels' => [], 'metrics' => [], 'planned' => [], 'overall' => [],
                'prev_levels' => [],
                'prev_actual' => [], 'today' => [], 'study_days' => 7,
                'projects' => [],
            ];
        }

        $key = 'goalcard:'.GoalCache::version($user->id).":{$user->id}:{$goal->id}:{$weekStart->toDateString()}";

        return Cache::remember($key, 60, function () use ($user, $goal, $weekStart) {
            $metrics = GoalMetricsService::week($user, $goal, $weekStart);
            $planned = GoalPlanMetricsService::week($user, $goal, $weekStart);
            $overall = GoalOverallService::data($user, $goal);
            $target = GoalWeekTarget::where('user_id', $user->id)
                ->where('goal_id', $goal->id)
                ->whereDate('week_start', $weekStart->toDateString())
                ->first(['levels']);
            $prevStart = $weekStart->copy()->subDays(7);
            $prevTarget = GoalWeekTarget::where('user_id', $user->id)
                ->where('goal_id', $goal->id)
                ->whereDate('week_start', $prevStart->toDateString())
                ->first(['levels']);
            $prevMetrics = GoalMetricsService::week($user, $goal, $prevStart);

            return [
                'goal' => $goal,
                'week_start' => $weekStart->toDateString(),
                'levels' => $target?->levels ?? [],
                'metrics' => $metrics,
                'planned' => $planned,
                'overall' => $overall,
                'prev_levels' => $prevTarget?->levels ?? [],
                'prev_actual' => [
                    'minutes' => $prevMetrics['minutes'],
                    'blocks' => $prevMetrics['blocks'],
                    'pages' => $prevMetrics['pages'],
                    'tasks' => $prevMetrics['tasks_done_leaf'],
                ],
                'today' => GoalMetricsService::today($user, $goal, today()),
                'study_days' => (int) ($metrics['study_days'] ?? 7),
                'projects' => self::projectRows($user, $goal, $weekStart, $metrics),
            ];
        });
    }

    /**
     * Per-project rows for the card/review: actual vs that project's levels.
     *
     * @return array<int, array{project_id:int, name:string, minutes:int, blocks:int, pages:float, tasks:int, volume:float, planned_minutes:int, planned_volume:float, planned_tasks:int, levels:array}>
     */
    public static function projectRows(User $user, Goal $goal, Carbon $weekStart, array $metrics, ?array $planned = null): array
    {
        if ($goal->project_id === null) {
            return [];
        }
        $planned ??= GoalPlanMetricsService::week($user, $goal, $weekStart);
        $levels = \App\Models\GoalWeekProjectTarget::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereDate('week_start', $weekStart->toDateString())
            ->get(['project_id', 'levels'])
            ->keyBy('project_id');
        // Direct children of the goal project (stable order).
        $children = \App\Models\Project::where('user_id', $user->id)
            ->where('parent_id', $goal->project_id)
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'name']);
        $actual = collect($metrics['by_project'] ?? [])->keyBy('project_id');
        $plannedBy = collect($planned['by_project'] ?? [])->keyBy('project_id');
        $rows = [];
        foreach ($children as $ch) {
            $a = $actual->get($ch->id, ['minutes' => 0, 'blocks' => 0, 'pages' => 0.0, 'tasks' => 0, 'volume' => 0.0]);
            $p = $plannedBy->get($ch->id, ['minutes' => 0, 'volume' => 0.0, 'tasks' => 0]);
            $rows[] = [
                'project_id' => (int) $ch->id,
                'name' => $ch->name,
                'minutes' => (int) ($a['minutes'] ?? 0),
                'blocks' => (int) ($a['blocks'] ?? 0),
                'pages' => round((float) ($a['pages'] ?? 0.0), 1),
                'tasks' => (int) ($a['tasks'] ?? 0),
                'volume' => round((float) ($a['volume'] ?? 0.0), 1),
                'planned_minutes' => (int) ($p['minutes'] ?? 0),
                'planned_volume' => round((float) ($p['volume'] ?? 0.0), 1),
                'planned_tasks' => (int) ($p['tasks'] ?? 0),
                'levels' => $levels->get($ch->id)?->levels ?? [],
            ];
        }

        return $rows;
    }

    public static function forget(User $user, Goal $goal, Carbon $weekStart): void
    {
        $key = 'goalcard:'.GoalCache::version($user->id).':'.$user->id.':'.$goal->id.':'.WeeklyPlan::weekStartFor($weekStart)->toDateString();
        Cache::forget($key);
    }
}
