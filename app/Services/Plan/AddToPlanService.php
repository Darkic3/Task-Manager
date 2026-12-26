<?php

namespace App\Services\Plan;

use App\Models\DayZone;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * G1: single entry point for adding existing tasks to a day plan.
 *
 * Auto grouping (mode=auto):
 *  - a selected parent expands to its open leaves; with ≥2 leaves they become
 *    one bundle titled after the parent, with exactly 1 leaf it stays a
 *    single item for that leaf;
 *  - several selected leaves sharing the same immediate parent become one
 *    bundle; leaves whose parent was also selected join that parent's group;
 *  - unrelated leaves (and leaves without a parent) stay single items.
 * mode=single forces singles, mode=bundle forces one bundle for all leaves.
 * Estimates are prefilled once via TaskEstimatorMany::estimateMany.
 * The selected parent's own due_date is never touched.
 */
final class AddToPlanService
{
    /**
     * TaskEstimatorMany lives in BundleService.php (not PSR-4 autoloadable on
     * its own); loading BundleService first declares both classes.
     */
    private static function ensureEstimatorLoaded(): void
    {
        if (! class_exists(TaskEstimatorMany::class, false)) {
            class_exists(BundleService::class);
        }
    }
    /**
     * @param  int[]  $taskIds
     * @return PlanItem[] created items (singles and/or bundles), in group order
     */
    public static function add(User $user, array $taskIds, string $date, ?int $zoneId = null, ?string $start = null, ?string $end = null, string $mode = 'auto', ?string $period = null, ?int $minutes = null): array
    {
        self::ensureEstimatorLoaded();
        $taskIds = array_values(array_unique(array_filter(array_map('intval', $taskIds), fn ($v) => $v > 0)));
        abort_if($taskIds === [], 422, __('No valid tasks selected.'));

        // Ownership: any existing task of another user is a hard 403.
        $foreign = Task::query()->whereIn('id', $taskIds)->where('user_id', '!=', $user->id)->exists();
        abort_if($foreign, 403);

        $dateKey = Carbon::parse($date)->toDateString();

        if ($zoneId !== null) {
            $zone = DayZone::where('id', $zoneId)->where('user_id', $user->id)->first();
            abort_if(! $zone, 422, __('Invalid day zone.'));
            $period ??= $zone->legacy_period;
        }

        // One light load of the user's whole tree (same fixed-cost expansion
        // BundleService::expandSelection uses), then pure-PHP grouping.
        $all = Task::where('user_id', $user->id)->get();
        $byId = $all->keyBy('id');
        $selected = collect($taskIds)->map(fn ($id) => $byId->get($id))->filter()->values();
        abort_if($selected->isEmpty(), 422, __('No valid tasks selected.'));

        $kidsOf = [];
        foreach ($all as $t) {
            $kidsOf[$t->parent_id === null ? '__root' : (int) $t->parent_id][] = $t;
        }
        foreach ($kidsOf as &$group) {
            usort($group, fn ($a, $b) => ((int) ($a->sort_order ?? 0) <=> (int) ($b->sort_order ?? 0)) ?: ((int) $a->id <=> (int) $b->id));
        }
        unset($group);

        $selectedSet = $selected->pluck('id')->map(fn ($v) => (int) $v)->flip();

        // Open leaves under a task (DFS; completed subtrees are skipped,
        // mirroring BundleService::expandSelection).
        $openLeavesUnder = function (int $id) use (&$openLeavesUnder, $kidsOf, $byId): array {
            $out = [];
            foreach (($kidsOf[$id] ?? []) as $kid) {
                if (($kid->status ?? null) === 'completed') {
                    continue;
                }
                if (($kidsOf[(int) $kid->id] ?? []) === []) {
                    $out[] = (int) $kid->id;
                } else {
                    $out = array_merge($out, $openLeavesUnder((int) $kid->id));
                }
            }

            return $out;
        };

        /** @var array<string,array{title:?string,member_ids:int[],from_parent:bool,parent_id:?int}> $groups */
        $groups = [];
        $order = [];
        $addLeaves = function (string $key, ?string $title, array $leaves, bool $fromParent, ?int $parentId) use (&$groups, &$order) {
            if (! isset($groups[$key])) {
                $groups[$key] = ['title' => $title, 'member_ids' => [], 'from_parent' => $fromParent, 'parent_id' => $parentId];
                $order[] = $key;
            }
            foreach ($leaves as $lid) {
                if (! in_array($lid, $groups[$key]['member_ids'], true)) {
                    $groups[$key]['member_ids'][] = $lid;
                }
            }
            $groups[$key]['from_parent'] = $groups[$key]['from_parent'] || $fromParent;
        };

        foreach ($selected as $t) {
            $tid = (int) $t->id;
            $kids = $kidsOf[$tid] ?? [];
            if ($kids !== []) {
                $leaves = $openLeavesUnder($tid);
                if ($leaves !== []) {
                    $addLeaves('sel:'.$tid, $t->title, $leaves, true, $tid);
                }

                continue;
            }

            if (($t->status ?? null) === 'completed') {
                // A directly selected completed leaf keeps the old single-item behaviour.
                $addLeaves('self:'.$tid, null, [$tid], false, null);

                continue;
            }

            $pid = $t->parent_id !== null ? (int) $t->parent_id : null;
            if ($pid !== null && isset($selectedSet[$pid]) && (($kidsOf[$pid] ?? []) !== [])) {
                $addLeaves('sel:'.$pid, $byId->get($pid)?->title, [$tid], false, $pid);
            } elseif ($pid !== null) {
                $addLeaves('par:'.$pid, $byId->get($pid)?->title, [$tid], false, $pid);
            } else {
                $addLeaves('self:'.$tid, null, [$tid], false, null);
            }
        }

        $allLeafIds = [];
        foreach ($groups as $g) {
            $allLeafIds = array_merge($allLeafIds, $g['member_ids']);
        }
        $allLeafIds = array_values(array_unique($allLeafIds));

        /* Duplicates: a leaf that is already on today must not get a second
           row. Its untouched single item is folded into the new item/box.
           A leaf with recorded actuals stays as it is and is skipped here. */
        $kept = [];
        $fold = [];
        if ($allLeafIds !== []) {
            $existing = PlanItem::forUser($user->id)
                ->whereDate('date', $dateKey)
                ->whereIn('task_id', $allLeafIds)
                ->whereNull('workout_day_id')
                ->where(function ($w) {
                    $w->whereNull('is_bundle')->orWhere('is_bundle', false);
                })
                ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
                ->withCount(['timeEntries', 'dayLogs'])
                ->get();
            foreach ($existing as $old) {
                $hasActuals = (int) $old->time_entries_count > 0
                    || (int) $old->day_logs_count > 0
                    || ($old->execution_status !== null && $old->execution_status !== PlanItem::EXEC_NOT_STARTED);
                if ($hasActuals) {
                    $kept[(int) $old->task_id] = true;
                } else {
                    $fold[] = (int) $old->id;
                }
            }
        }
        if ($kept !== []) {
            foreach ($groups as $key => $group) {
                $groups[$key]['member_ids'] = array_values(array_filter(
                    $group['member_ids'],
                    fn ($id) => ! isset($kept[(int) $id])
                ));
            }
            $groups = array_filter($groups, fn ($group) => $group['member_ids'] !== []);
            $order = array_values(array_filter($order, fn ($key) => isset($groups[$key])));
            $allLeafIds = [];
            foreach ($groups as $group) {
                $allLeafIds = array_merge($allLeafIds, $group['member_ids']);
            }
            $allLeafIds = array_values(array_unique($allLeafIds));
        }

        $leafTasks = collect($allLeafIds)->map(fn ($id) => $byId->get($id))->filter()->values();
        $estimates = $leafTasks->isEmpty() ? [] : TaskEstimatorMany::estimateMany($user, $leafTasks);

        $makeSingle = function (int $taskId) use ($user, $byId, $dateKey, $zoneId, $start, $end, $period, $estimates, $minutes): PlanItem {
            $task = $byId->get($taskId);
            $est = $estimates[$taskId] ?? [];
            $opts = ['source' => 'plans.add'];
            if ($period !== null) {
                $opts['period'] = $period;
            }
            if ($zoneId !== null) {
                $opts['zoneId'] = $zoneId;
            }
            if ($start !== null) {
                $opts['start'] = $start;
            }
            if ($end !== null) {
                $opts['end'] = $end;
            }
            if ($minutes !== null) {
                $opts['minutes'] = $minutes;
            } elseif (($est['minutes'] ?? null) !== null) {
                $opts['minutes'] = $est['minutes'];
            }
            if (($est['quantity'] ?? null) !== null) {
                $opts['quantity'] = $est['quantity'];
                $opts['quantityUnit'] = $est['unit_label'] ?? null;
            }

            return TaskSchedulingService::schedule($user, $task, $dateKey, $opts);
        };

        $makeBundle = function (array $memberIds, ?string $title) use ($user, $dateKey, $period, $start, $end, $zoneId, $byId, $estimates): PlanItem {
            $members = [];
            foreach ($memberIds as $mid) {
                $est = $estimates[$mid] ?? [];
                $members[] = [
                    'task_id' => $mid,
                    'planned_quantity' => $est['quantity'] ?? null,
                    'quantity_unit' => $est['unit_label'] ?? null,
                    'planned_minutes' => $est['minutes'] ?? null,
                ];
            }
            $memberTasks = collect($memberIds)->map(fn ($id) => $byId->get($id))->filter()->values();

            return BundleService::create($user, $dateKey, $period, $start, $end, $zoneId, $title ?: BundleService::defaultTitle($memberTasks), $members);
        };

        return DB::transaction(function () use ($mode, $groups, $order, $allLeafIds, $byId, $makeSingle, $makeBundle, $fold) {
            $items = [];

            if ($fold !== []) {
                PlanItem::whereIn('id', $fold)->delete();
            }

            if ($mode === 'bundle' && count($allLeafIds) >= 2) {
                $parentIds = collect($allLeafIds)->map(fn ($id) => $byId->get($id)?->parent_id)->filter()->unique()->values();
                $title = $parentIds->count() === 1 ? $byId->get((int) $parentIds->first())?->title : null;
                $items[] = $makeBundle($allLeafIds, $title);

                return $items;
            }

            foreach ($order as $key) {
                $g = $groups[$key];
                $members = $g['member_ids'];
                if ($members === []) {
                    continue;
                }
                $asBundle = $mode !== 'single'
                    && count($members) >= 2
                    && ($g['from_parent'] || str_starts_with($key, 'par:') || str_starts_with($key, 'sel:'));

                if ($asBundle) {
                    $memberTasks = collect($members)->map(fn ($id) => $byId->get($id))->filter()->values();
                    $title = $g['from_parent']
                        ? $g['title']
                        : BundleService::defaultTitle($memberTasks);
                    $items[] = $makeBundle($members, $title);
                } else {
                    foreach ($members as $mid) {
                        $items[] = $makeSingle($mid);
                    }
                }
            }

            return $items;
        });
    }

    /**
     * Merge existing single sibling items of one day into one bundle.
     * Items with execution/time records are excluded and reported.
     * Idempotent: already-merged (missing) ids are reported, never re-created.
     *
     * @param  int[]  $itemIds
     * @return array{merged:int[],skipped:array<int,array{id:int,reason:string}>,bundles:int[]}
     */
    public static function mergeSiblings(User $user, string $date, array $itemIds): array
    {
        self::ensureEstimatorLoaded();
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), fn ($v) => $v > 0)));
        abort_if($itemIds === [], 422, __('No valid tasks selected.'));

        $dateKey = Carbon::parse($date)->toDateString();

        return DB::transaction(function () use ($user, $dateKey, $itemIds) {
            $items = PlanItem::forUser($user->id)
                ->whereDate('date', $dateKey)
                ->whereIn('id', $itemIds)
                ->with(['task:id,title,parent_id,project_id', 'timeEntries', 'dayLogs'])
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $result = ['merged' => [], 'skipped' => [], 'bundles' => []];

            $eligible = [];
            foreach ($itemIds as $id) {
                $item = $items->get($id);
                if (! $item) {
                    $result['skipped'][] = ['id' => $id, 'reason' => 'missing'];

                    continue;
                }
                if (empty($item->task_id) || ! empty($item->is_bundle) || ! empty($item->workout_day_id)) {
                    $result['skipped'][] = ['id' => $id, 'reason' => 'not_single'];

                    continue;
                }
                if (in_array($item->decision_status, [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG], true)) {
                    $result['skipped'][] = ['id' => $id, 'reason' => 'inactive'];

                    continue;
                }
                $exec = $item->execution_status;
                if ($exec !== null && $exec !== PlanItem::EXEC_NOT_STARTED) {
                    $result['skipped'][] = ['id' => $id, 'reason' => 'has_execution'];

                    continue;
                }
                if ($item->timeEntries->isNotEmpty() || $item->dayLogs->isNotEmpty()) {
                    $result['skipped'][] = ['id' => $id, 'reason' => 'has_actuals'];

                    continue;
                }
                if (! $item->task || ! $item->task->parent_id) {
                    $result['skipped'][] = ['id' => $id, 'reason' => 'no_parent'];

                    continue;
                }
                $eligible[] = $item;
            }

            $byParent = collect($eligible)->groupBy(fn ($i) => (int) $i->task->parent_id);
            foreach ($byParent as $parentId => $groupItems) {
                if ($groupItems->count() < 2) {
                    foreach ($groupItems as $item) {
                        $result['skipped'][] = ['id' => (int) $item->id, 'reason' => 'not_enough_siblings'];
                    }

                    continue;
                }

                $memberTasks = $groupItems->map(fn ($i) => $i->task)->values();
                $estimates = TaskEstimatorMany::estimateMany($user, $memberTasks);
                $members = [];
                foreach ($groupItems as $item) {
                    $est = $estimates[(int) $item->task_id] ?? [];
                    $members[] = [
                        'task_id' => (int) $item->task_id,
                        'planned_quantity' => $est['quantity'] ?? null,
                        'quantity_unit' => $est['unit_label'] ?? null,
                        'planned_minutes' => $est['minutes'] ?? null,
                    ];
                }

                $starts = $groupItems->pluck('start_time')->filter()->map(fn ($v) => substr((string) $v, 0, 5))->sort()->values();
                $ends = $groupItems->pluck('end_time')->filter()->map(fn ($v) => substr((string) $v, 0, 5))->sort()->values();
                $first = $groupItems->first();
                $parentTitle = Task::where('id', $parentId)->where('user_id', $user->id)->value('title');

                $bundle = BundleService::create(
                    $user,
                    $dateKey,
                    $first->period,
                    $starts->first(),
                    $ends->last(),
                    $first->day_zone_id,
                    $parentTitle ?: BundleService::defaultTitle($memberTasks),
                    $members
                );

                $bundle->moves()->create([
                    'from_date' => $dateKey,
                    'to_date' => $dateKey,
                    'from_period' => $first->period,
                    'to_period' => $bundle->period,
                    'from_time' => $starts->first(),
                    'to_time' => $bundle->start_time ? substr((string) $bundle->start_time, 0, 5) : null,
                    'from_zone_id' => $first->day_zone_id,
                    'to_zone_id' => $bundle->day_zone_id,
                    'move_type' => PlanMove::TYPE_MOVE,
                    'reason' => 'merge_bundle',
                ]);

                foreach ($groupItems as $item) {
                    $result['merged'][] = (int) $item->id;
                    $item->delete();
                }
                $result['bundles'][] = (int) $bundle->id;
            }

            return $result;
        });
    }
}
