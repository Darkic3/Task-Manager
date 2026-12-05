<?php

namespace App\Services\Study;

use App\Models\Task;
use App\Services\LawEventService;

/**
 * Canonical leaf-task completion (extracted from PlannerController@completeStudy).
 * Single place for hierarchy guard + completed stamp + law sync.
 * Behavior identical to the original: completed tasks require all
 * descendants completed first; failed markers are cleared.
 */
final class TaskCompletionService
{
    public static function complete(Task $task): void
    {
        if ($task->hasIncompleteDescendants()) {
            abort(422, __('Complete all subtasks before completing this task.'));
        }
        $task->status = 'completed';
        $task->completed_at = now();
        $task->failed_at = null;
        $task->fail_note = null;
        $task->save();

        app(LawEventService::class)->syncTaskTree($task);
    }
}
