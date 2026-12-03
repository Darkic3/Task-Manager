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
 * Key: user+goal+week. Invalidated on target update/copy (forget);
 * TimeEntry/task changes rely on TTL (documented decision).
 */
final class GoalWeekCardService
{
    /** @return array{goal:?Goal, week_start:string, levels:array, metrics:array, prev_levels:array, prev_actual:array, today:array} */
    public static function data(User $user, Carbon $week): array
    {
        $weekStart = WeeklyPlan::weekStartFor($week)->startOfDay();
        $goal = Goal::forUser($user->id)->active()->first();
        if (! $goal) {
            return [
                'goal' => null, 'week_start' => $weekStart->toDateString(),
                'levels' => [], 'metrics' => [], 'prev_levels' => [],
                'prev_actual' => [], 'today' => [],
            ];
        }

        $key = "goalcard:{$user->id}:{$goal->id}:{$weekStart->toDateString()}";

        return Cache::remember($key, 60, function () use ($user, $goal, $weekStart) {
            $metrics = GoalMetricsService::week($user, $goal, $weekStart);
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
                'prev_levels' => $prevTarget?->levels ?? [],
                'prev_actual' => [
                    'minutes' => $prevMetrics['minutes'],
                    'blocks' => $prevMetrics['blocks'],
                    'pages' => $prevMetrics['pages'],
                    'tasks' => $prevMetrics['tasks_done_leaf'],
                ],
                'today' => GoalMetricsService::today($user, $goal, today()),
            ];
        });
    }

    public static function forget(User $user, Goal $goal, Carbon $weekStart): void
    {
        $key = 'goalcard:'.$user->id.':'.$goal->id.':'.WeeklyPlan::weekStartFor($weekStart)->toDateString();
        Cache::forget($key);
    }
}
