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

    /**
     * Walk up from a freshly completed task and complete every ancestor whose
     * children are all completed (max 100 levels). The first ancestor that
     * still has an open child stops the walk and stays untouched. Law scores
     * follow through the canonical complete() path.
     *
     * @return int[] ids of the ancestors completed here
     */
    public static function completeReadyAncestors(Task $task): array
    {
        $done = [];
        $current = $task;

        for ($depth = 0; $depth < 100; $depth++) {
            $parent = $current->parent;
            if (! $parent || (int) $parent->user_id !== (int) $task->user_id) {
                break;
            }
            if ($parent->status !== 'completed') {
                if ($parent->children()->where('status', '!=', 'completed')->exists()) {
                    break;
                }
                self::complete($parent);
                $done[] = (int) $parent->id;
            }
            $current = $parent;
        }

        return $done;
    }
}
