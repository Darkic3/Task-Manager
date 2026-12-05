<?php

namespace App\Services\Goals;

use App\Models\Goal;
use App\Models\GoalWeekTarget;
use App\Models\User;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * One-shot share data for the per-item chips (R5.5): week-level denominators
 * (first available target) + whole-goal weights, all from cached/fixed
 * queries so plan loops stay N+1 free.
 *
 * @return array{denoms:array<string,float>,block_min:int,overall_total:float,weights:array<int,float>,statuses:array<int,string>|null}
 */
final class GoalShareService
{
    public static function forWeek(User $user, Goal $goal, Carbon $weekStart): array
    {
        $week = WeeklyPlan::weekStartFor($weekStart)->toDateString();
        $key = 'goalshares:'.GoalCache::version($user->id).":{$user->id}:{$goal->id}:{$week}";

        return Cache::remember($key, 60, function () use ($user, $goal, $week) {
            $levels = GoalWeekTarget::where('user_id', $user->id)
                ->where('goal_id', $goal->id)
                ->whereDate('week_start', $week)
                ->first(['levels'])?->levels ?? [];
            $denoms = [];
            foreach (['minutes', 'blocks', 'pages', 'tasks', 'active_days'] as $m) {
                $t = $levels[$m]['target'] ?? null;
                if ($t !== null && (float) $t > 0) {
                    $denoms[$m] = (float) $t;
                }
            }
            $overall = GoalOverallService::data($user, $goal);

            return [
                'denoms' => $denoms,
                'block_min' => max(1, (int) ($goal->block_min_minutes ?? 25)),
                'overall_total' => (float) ($overall['total_weight'] ?? 0),
                'weights' => $overall['weights'] ?? [],
                'statuses' => $overall['statuses'] ?? [],
            ];
        });
    }
}
