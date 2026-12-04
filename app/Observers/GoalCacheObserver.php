<?php

namespace App\Observers;

use App\Services\Goals\GoalCache;
use Illuminate\Database\Eloquent\Model;

/**
 * Bumps the goal cache version on study-relevant writes so the week card
 * and dashboard never serve stale numbers: timer stop (TimeEntry saved),
 * DayLog create/edit, task complete/reopen (Task saved), and PlanExecution
 * actuals (which create TimeEntry/DayLog rows, covered by those observers).
 */
class GoalCacheObserver
{
    public function saved(Model $model): void
    {
        $this->bump($model);
    }

    public function deleted(Model $model): void
    {
        $this->bump($model);
    }

    private function bump(Model $model): void
    {
        $userId = (int) ($model->getAttribute('user_id') ?? 0);
        if ($userId > 0) {
            GoalCache::bump($userId);
        }
    }
}
