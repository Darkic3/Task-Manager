<?php

namespace App\Services\Plan;

use App\Models\PlanItem;
use App\Models\PlanItemTask;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;

/**
 * K4 read-only schedule lookup for task pages and lists.
 * PlanItem.start/end_time is the truth; Task.due_date is never touched.
 * Fixed query count regardless of task count.
 *
 * @return array<int, array{schedules:array<int,array{item_id:int,date:string,zone_name:?string,start_time:?string,end_time:?string,quantity:?float,unit:?string,state:string,is_bundle:bool,bundle_title:?string,members_done:int,members_total:int,session_closed:bool}>,next:?array,count:int}>
 */
final class TaskScheduleService
{
    public static function forTasks(User $user, array $taskIds): array
    {
        $taskIds = array_values(array_unique(array_map('intval', $taskIds)));
        $out = [];
        foreach ($taskIds as $tid) {
            $out[$tid] = ['schedules' => [], 'next' => null, 'count' => 0];
        }
        if ($taskIds === []) {
            return $out;
        }
        $uid = (int) $user->id;

        // Subtree expansion (1 query): parents also report descendants' items.
        $allChildren = Task::where('user_id', $uid)->get(['id', 'parent_id']);
        $kidsOf = [];
        foreach ($allChildren as $c) {
            if ($c->parent_id !== null) {
                $kidsOf[(int) $c->parent_id][] = (int) $c->id;
            }
        }
        $subtreeOf = function (int $root) use ($kidsOf): array {
            $ids = [$root];
            $stack = [$root];
            $guard = 0;
            while ($stack !== [] && $guard++ < 1000) {
                $cur = array_pop($stack);
                foreach ($kidsOf[$cur] ?? [] as $ch) {
                    if (! in_array($ch, $ids, true)) {
                        $ids[] = $ch;
                        $stack[] = $ch;
                    }
                }
            }

            return $ids;
        };
        $subtrees = [];
        $allSub = [];
        foreach ($taskIds as $tid) {
            $subtrees[$tid] = $subtreeOf($tid);
            foreach ($subtrees[$tid] as $sid) {
                $allSub[$sid] = true;
            }
        }
        $allSubIds = array_keys($allSub);

        // Direct items (1 query + eager zone/task for state).
        $direct = PlanItem::where('user_id', $uid)
            ->whereIn('task_id', $allSubIds)
            ->with(['zone:id,name', 'task:id,status'])
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'user_id', 'task_id', 'title', 'date', 'period', 'start_time', 'end_time', 'day_zone_id', 'expected_quantity', 'quantity_unit', 'decision_status', 'execution_status', 'session_closed_at']);

        // Bundle memberships (1 query) + their items (1 query, eager members for counts).
        $memberships = PlanItemTask::where('user_id', $uid)
            ->whereIn('task_id', $allSubIds)
            ->with(['item:id,title,date,period,start_time,end_time,day_zone_id,decision_status,session_closed_at,expected_quantity,quantity_unit', 'item.zone:id,name', 'item.members:id,plan_item_id,task_id,status'])
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'task_id', 'plan_item_id', 'planned_quantity', 'quantity_unit', 'planned_minutes', 'status', 'sort_order']);

        $today = today()->toDateString();
        $rowsByOwner = [];
        foreach ($direct as $pi) {
            $rowsByOwner[(int) $pi->task_id][] = [
                'item_id' => (int) $pi->id,
                'date' => $pi->date->toDateString(),
                'zone_name' => $pi->zone?->name,
                'start_time' => $pi->start_time ? substr((string) $pi->start_time, 0, 5) : null,
                'end_time' => $pi->end_time ? substr((string) $pi->end_time, 0, 5) : null,
                'quantity' => $pi->expected_quantity !== null ? (float) $pi->expected_quantity : null,
                'unit' => $pi->quantity_unit,
                'state' => $pi->executionState()['key'],
                'is_bundle' => false,
                'bundle_title' => null,
                'members_done' => 0,
                'members_total' => 0,
                'session_closed' => $pi->session_closed_at !== null,
            ];
        }
        foreach ($memberships as $m) {
            $it = $m->item;
            if (! $it) {
                continue;
            }
            $total = $it->members->count();
            $done = $it->members->where('status', 'done')->count();
            $rowsByOwner[(int) $m->task_id][] = [
                'item_id' => (int) $it->id,
                'date' => $it->date->toDateString(),
                'zone_name' => $it->zone?->name,
                'start_time' => $it->start_time ? substr((string) $it->start_time, 0, 5) : null,
                'end_time' => $it->end_time ? substr((string) $it->end_time, 0, 5) : null,
                'quantity' => $m->planned_quantity !== null ? (float) $m->planned_quantity : null,
                'unit' => $m->quantity_unit,
                'state' => $done === $total && $total > 0 ? 'completed' : 'not_started',
                'is_bundle' => true,
                'bundle_title' => $it->title,
                'members_done' => $done,
                'members_total' => $total,
                'session_closed' => $it->session_closed_at !== null,
            ];
        }

        foreach ($taskIds as $tid) {
            $seen = [];
            $list = [];
            foreach ($subtrees[$tid] as $sid) {
                foreach ($rowsByOwner[$sid] ?? [] as $row) {
                    $k = ($row['is_bundle'] ? 'b' : 'd').$row['item_id'];
                    if (isset($seen[$k])) {
                        continue;
                    }
                    $seen[$k] = true;
                    $list[] = $row;
                }
            }
            usort($list, fn ($a, $b) => [$a['date'], $a['item_id']] <=> [$b['date'], $b['item_id']]);
            $next = null;
            foreach ($list as $row) {
                if ($row['date'] >= $today) {
                    $next = $row;
                    break;
                }
            }
            $out[$tid] = ['schedules' => $list, 'next' => $next ?? ($list !== [] ? end($list) : null), 'count' => count($list)];
        }

        return $out;
    }

    /** Short one-line label for chips: «امروز ۱۶:۰۰» / «فردا» / weekday. */
    public static function nextLabel(?array $next): ?string
    {
        if ($next === null) {
            return null;
        }
        $today = today()->toDateString();
        $day = $next['date'] === $today ? __('Today')
            : ($next['date'] === Carbon::parse($today)->addDay()->toDateString() ? __('Tomorrow')
            : app_date(Carbon::parse($next['date'])));
        $time = $next['start_time'] ?? null;

        return trim($day.($time ? ' '.$time : ''));
    }
}
