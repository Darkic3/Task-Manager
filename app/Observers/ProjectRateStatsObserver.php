<?php

namespace App\Observers;

use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Measure\ProjectRateStatsService;
use Illuminate\Database\Eloquent\Model;

/**
 * Incremental real-rate stats (O(1) per event, sync inline — no job).
 *
 * - Task transitions INTO completed → append that task's sample.
 * - Task reopened (completed → other) → mark its profile stats stale.
 * - Volume/planned_pages edited on a completed task → stale.
 * - TimeEntry created/updated/deleted on a completed task → stale.
 */
class ProjectRateStatsObserver
{
    public function updated(Model $model): void
    {
        if ($model instanceof Task) {
            $this->taskUpdated($model);
        } elseif ($model instanceof TimeEntry) {
            $this->touchEntry($model);
        } elseif ($model instanceof \App\Models\TimeEntryTaskShare) {
            $this->touchShare($model);
        }
    }

    public function created(Model $model): void
    {
        if ($model instanceof TimeEntry) {
            $this->touchEntry($model);
        } elseif ($model instanceof \App\Models\TimeEntryTaskShare) {
            $this->touchShare($model);
        }
    }

    public function deleted(Model $model): void
    {
        if ($model instanceof TimeEntry) {
            $this->touchEntry($model);
        } elseif ($model instanceof \App\Models\TimeEntryTaskShare) {
            $this->touchShare($model);
        }
    }

    private function taskUpdated(Task $task): void
    {
        if ($task->wasChanged('status')) {
            if ($task->status === 'completed') {
                ProjectRateStatsService::addTask($task);
            } elseif ($task->getOriginal('status') === 'completed') {
                ProjectRateStatsService::markStaleForTask($task);
            }

            return;
        }
        if ($task->status === 'completed'
            && ($task->wasChanged('volume') || $task->wasChanged('planned_pages'))) {
            ProjectRateStatsService::markStaleForTask($task);
        }
    }

    private function touchEntry(TimeEntry $entry): void
    {
        $taskId = (int) ($entry->getAttribute('task_id') ?? 0);
        if ($taskId <= 0) {
            return;
        }
        $task = Task::find($taskId, ['id', 'user_id', 'project_id', 'status']);
        if ($task && $task->status === 'completed') {
            ProjectRateStatsService::markStaleForTask($task);
        }
    }

    private function touchShare(\App\Models\TimeEntryTaskShare $share): void
    {
        $taskId = (int) ($share->getAttribute('task_id') ?? 0);
        if ($taskId <= 0) {
            return;
        }
        $task = Task::find($taskId, ['id', 'user_id', 'project_id', 'status']);
        if ($task && $task->status === 'completed') {
            ProjectRateStatsService::markStaleForTask($task);
        }
    }
}
