<?php

namespace App\Services\Study;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Four planning numbers per task (S1.2):
 * planned (subtreePlannedPages), scheduled (sum expected_quantity
 * unit=page of non cancelled/backlog items in subtree),
 * done (actualStudyPages), unscheduled = max(0, planned - scheduled).
 * Batch variant keeps query count fixed (no N+1).
 */
final class TaskPlanStatsService
{
    /**
     * @return array{planned_pages: ?float, scheduled_pages: float, done_pages: float, unscheduled_pages: ?float}
     */
    public static function forTask(User $user, Task $task): array
    {
        $map = self::forTasks($user, [$task->id]);

        return $map[$task->id] ?? [
            'planned_pages' => null, 'scheduled_pages' => 0.0,
            'done_pages' => 0.0, 'unscheduled_pages' => null,
        ];
    }

    /**
     * @param  array<int>  $taskIds
     * @return array<int, array{planned_pages: ?float, scheduled_pages: float, done_pages: float, unscheduled_pages: ?float, parts: array}>
     */
    public static function forTasks(User $user, array $taskIds): array
    {
        $taskIds = array_values(array_unique(array_map('intval', $taskIds)));
        $out = [];
        foreach ($taskIds as $tid) {
            $out[$tid] = [
                'planned_pages' => null, 'scheduled_pages' => 0.0,
                'done_pages' => 0.0, 'unscheduled_pages' => null, 'parts' => [],
            ];
        }
        if ($taskIds === []) {
            return $out;
        }

        $tasks = Task::where('user_id', $user->id)->whereIn('id', $taskIds)->get(['id', 'user_id', 'planned_pages']);
        if ($tasks->isEmpty()) {
            return $out;
        }

        // Subtree ids per task (one query per task would be N+1; instead
        // load all descendant edges once for this user's tasks).
        $allChildren = Task::where('user_id', $user->id)->get(['id', 'parent_id']);
        $childrenMap = [];
        foreach ($allChildren as $c) {
            if ($c->parent_id !== null) {
                $childrenMap[(int) $c->parent_id][] = (int) $c->id;
            }
        }
        $subtreeOf = function (int $root) use ($childrenMap): array {
            $ids = [$root];
            $stack = [$root];
            $guard = 0;
            while ($stack !== [] && $guard++ < 1000) {
                $cur = array_pop($stack);
                foreach ($childrenMap[$cur] ?? [] as $ch) {
                    if (! in_array($ch, $ids, true)) {
                        $ids[] = $ch;
                        $stack[] = $ch;
                    }
                }
            }

            return $ids;
        };

        $subtrees = [];
        $allSubIds = [];
        foreach ($taskIds as $tid) {
            $subtrees[$tid] = $subtreeOf($tid);
            foreach ($subtrees[$tid] as $sid) {
                $allSubIds[$sid] = true;
            }
        }
        $allSubIds = array_keys($allSubIds);

        // 1 query: planned sums per root (via subtree members).
        $plannedRows = Task::where('user_id', $user->id)
            ->whereIn('id', $allSubIds)
            ->whereNotNull('planned_pages')
            ->get(['id', 'planned_pages']);
        $plannedById = $plannedRows->keyBy('id');

        // 1 query: scheduled sums (unit=page, not cancelled/backlog) grouped by task_id.
        $schedRows = PlanItem::where('user_id', $user->id)
            ->whereIn('task_id', $allSubIds)
            ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
            ->where('quantity_unit', 'page')
            ->whereNotNull('expected_quantity')
            ->orderBy('date')->orderBy('id')
            ->get(['id', 'task_id', 'date', 'expected_quantity', 'decision_status']);

        // 1 query: done pages per task (direct study entries in subtrees).
        $doneRows = \App\Models\TimeEntry::where('user_id', $user->id)
            ->whereIn('task_id', $allSubIds)
            ->where('status', \App\Models\TimeEntry::STATUS_STOPPED)
            ->where('is_study', true)
            ->whereNotNull('pages_read')
            ->selectRaw('task_id, SUM(pages_read) as s')
            ->groupBy('task_id')
            ->get();

        // 1 query: done pages from bundle shares (same subtrees, never double-counted:
        // bundle entries carry task_id=null so they are absent above).
        $shareRows = \App\Models\TimeEntryTaskShare::where('user_id', $user->id)
            ->whereIn('task_id', $allSubIds)
            ->selectRaw('task_id, SUM(pages) as s')
            ->groupBy('task_id')
            ->get();

        $doneByTask = [];
        foreach ($doneRows as $r) {
            $doneByTask[(int) $r->task_id] = (float) $r->s;
        }
        foreach ($shareRows as $r) {
            $doneByTask[(int) $r->task_id] = ($doneByTask[(int) $r->task_id] ?? 0.0) + (float) $r->s;
        }

        // 1 query: bundle members scheduled (unit=page, bundle not cancelled/backlog).
        // Bundles carry task_id=null so they never appear in $schedRows: no double count.
        $bundleRows = \App\Models\PlanItemTask::where('user_id', $user->id)
            ->whereIn('task_id', $allSubIds)
            ->whereNotNull('planned_quantity')
            ->where('quantity_unit', 'page')
            ->whereHas('item', fn ($q) => $q->where('user_id', $user->id)
                ->where('is_bundle', true)
                ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG]))
            ->get(['task_id', 'planned_quantity']);

        $schedByTask = [];
        $partsByRoot = [];
        foreach ($taskIds as $tid) {
            $partsByRoot[$tid] = [];
        }
        foreach ($schedRows as $pi) {
            $tid = (int) $pi->task_id;
            $schedByTask[$tid] = ($schedByTask[$tid] ?? 0.0) + (float) $pi->expected_quantity;
        }
        foreach ($bundleRows as $bm) {
            $tid = (int) $bm->task_id;
            $schedByTask[$tid] = ($schedByTask[$tid] ?? 0.0) + (float) $bm->planned_quantity;
        }
        // Parts lists per root: items whose task_id is in that root's subtree.
        $schedByRootItem = [];
        foreach ($schedRows as $pi) {
            foreach ($taskIds as $root) {
                if (in_array((int) $pi->task_id, $subtrees[$root], true)) {
                    $schedByRootItem[$root][] = $pi;
                }
            }
        }

        foreach ($taskIds as $tid) {
            $sub = $subtrees[$tid];
            $planned = null;
            $hasPlanned = false;
            $psum = 0.0;
            foreach ($sub as $sid) {
                if (isset($plannedById[$sid])) {
                    $hasPlanned = true;
                    $psum += (float) $plannedById[$sid]->planned_pages;
                }
            }
            if ($hasPlanned) {
                $planned = round(max(0.0, $psum), 1);
            }
            $sched = 0.0;
            foreach ($sub as $sid) {
                $sched += $schedByTask[$sid] ?? 0.0;
            }
            $sched = round($sched, 1);
            $done = 0.0;
            foreach ($sub as $sid) {
                $done += $doneByTask[$sid] ?? 0.0;
            }
            $done = round(max(0.0, $done), 1);

            $items = $schedByRootItem[$tid] ?? [];
            usort($items, fn ($a, $b) => [$a->date->toDateString(), $a->id] <=> [$b->date->toDateString(), $b->id]);
            $parts = [];
            $total = count($items);
            foreach ($items as $i => $pi) {
                $parts[] = [
                    'plan_item_id' => $pi->id,
                    'position' => $i + 1,
                    'total' => $total,
                    'expected_quantity' => (float) $pi->expected_quantity,
                    'percent' => ($planned !== null && $planned > 0)
                        ? round(((float) $pi->expected_quantity) / $planned * 100, 1) : null,
                ];
            }

            $out[$tid] = [
                'planned_pages' => $planned,
                'scheduled_pages' => $sched,
                'done_pages' => $done,
                'unscheduled_pages' => $planned !== null ? round(max(0.0, $planned - $sched), 1) : null,
                'parts' => $parts,
            ];
        }

        // Single-task eager optimization: when one task requested, keep shape identical.
        return $out;
    }
}
