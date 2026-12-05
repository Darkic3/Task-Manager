<?php

namespace App\Services\Goals;

use App\Models\Goal;
use App\Models\PlanItem;
use App\Models\PlanItemTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Measure\ProjectMeasureResolver;
use Carbon\Carbon;

/**
 * "Planned" side of the goal card (R5.1): allocations of the week whose
 * task sits inside the goal project subtree (cancelled/backlog excluded).
 *
 * Fixed query count: plan(1) + items(1) + projects(1) + tasks(1) + resolver(1).
 *
 * @return array{week_start:string,planned_minutes:int,planned_blocks:int,planned_pages:float,planned_tasks:int,planned_active_days:int,by_project:array}
 */
final class GoalPlanMetricsService
{
    public static function week(User $user, Goal $goal, Carbon $weekStart): array
    {
        $start = WeeklyPlan::weekStartFor($weekStart)->startOfDay();
        $end = $start->copy()->addDays(6)->endOfDay();
        $empty = [
            'week_start' => $start->toDateString(),
            'planned_minutes' => 0, 'planned_blocks' => 0, 'planned_pages' => 0.0,
            'planned_tasks' => 0, 'planned_active_days' => 0, 'by_project' => [],
        ];
        if ($goal->project_id === null) {
            return $empty;
        }
        $root = (int) $goal->project_id;

        $plan = WeeklyPlan::where('user_id', $user->id)
            ->whereDate('week_start', $start->toDateString())
            ->first(['id']);
        if (! $plan) {
            return $empty;
        }

        // 1 query: allocations of the week (cancelled/backlog never count).
        $items = PlanItem::where('user_id', $user->id)
            ->where('weekly_plan_id', $plan->id)
            ->whereBetween('date', [$start->toDateString(), $start->copy()->addDays(6)->toDateString()])
            ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
            ->whereNotNull('task_id')
            ->get(['id', 'task_id', 'date', 'expected_minutes', 'expected_quantity', 'quantity_unit']);

        // 1 query: bundle members of the week (bundles carry task_id=null,
        // so they never appear above: no double count).
        $bundleMembers = PlanItemTask::where('user_id', $user->id)
            ->whereHas('item', fn ($q) => $q->where('user_id', $user->id)
                ->where('weekly_plan_id', $plan->id)
                ->whereBetween('date', [$start->toDateString(), $start->copy()->addDays(6)->toDateString()])
                ->where('is_bundle', true)
                ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG]))
            ->with(['item:id,date,expected_minutes'])
            ->get(['id', 'task_id', 'planned_quantity', 'quantity_unit', 'planned_minutes', 'plan_item_id']);
        if ($items->isEmpty() && $bundleMembers->isEmpty()) {
            return $empty;
        }

        // 1 query: project tree → goal subtree (same definition as done metrics).
        $allProjects = Project::where('user_id', $user->id)->get(['id', 'parent_id', 'name']);
        $childrenOf = [];
        $parentOf = [];
        $nameOf = [];
        foreach ($allProjects as $p) {
            $parentOf[(int) $p->id] = $p->parent_id !== null ? (int) $p->parent_id : null;
            $nameOf[(int) $p->id] = $p->name;
            if ($p->parent_id !== null) {
                $childrenOf[(int) $p->parent_id][] = (int) $p->id;
            }
        }
        $subtree = [$root];
        $stack = [$root];
        $guard = 0;
        while ($stack !== [] && $guard++ < 1000) {
            $cur = array_pop($stack);
            foreach ($childrenOf[$cur] ?? [] as $ch) {
                if (! in_array($ch, $subtree, true)) {
                    $subtree[] = $ch;
                    $stack[] = $ch;
                }
            }
        }
        $inSubtree = array_flip($subtree);

        // 1 query: the allocated tasks (project + user for the batch resolver).
        // Bundle member tasks join the same set (bundles themselves have no task).
        $memberTaskIds = $bundleMembers->pluck('task_id')->unique()->all();
        $taskModels = Task::where('user_id', $user->id)
            ->whereIn('id', array_unique(array_merge($items->pluck('task_id')->unique()->all(), $memberTaskIds)))
            ->get(['id', 'user_id', 'project_id']);
        $taskProject = [];
        foreach ($taskModels as $t) {
            $taskProject[(int) $t->id] = $t->project_id !== null ? (int) $t->project_id : null;
        }
        $items = $items->filter(fn ($it) => isset($taskProject[(int) $it->task_id])
            && isset($inSubtree[$taskProject[(int) $it->task_id]]))->values();
        if ($items->isEmpty() && $bundleMembers->isEmpty()) {
            return $empty;
        }

        // 1 query (fixed): effective kinds for the page rule.
        $resolved = ProjectMeasureResolver::forTasks(
            $taskModels->keyBy('id')->only(array_unique(array_merge($items->pluck('task_id')->unique()->all(), $memberTaskIds)))->values()
        );
        $isReading = fn (int $taskId) => ($resolved[$taskId]['kind'] ?? null) === 'reading';
        $isPageQty = function ($it) use ($isReading): bool {
            $u = strtolower(trim((string) ($it->quantity_unit ?? '')));
            if ($u === 'page') {
                return true;
            }

            return $u === '' && $isReading((int) $it->task_id);
        };
        $topKeyOf = function (?int $pid) use ($root, $parentOf): ?int {
            if ($pid === null) {
                return null;
            }
            if ($pid === $root) {
                return $root;
            }
            $cur = $pid;
            $guard = 0;
            while ($guard++ < 50) {
                $par = $parentOf[$cur] ?? null;
                if ($par === null) {
                    return null;
                }
                if ($par === $root) {
                    return $cur;
                }
                $cur = $par;
            }

            return null;
        };

        // Bundles: one block per bundle when its expected minutes clear the bar;
        // minutes/pages/tasks split to member tasks whose project is in-subtree.
        $blockMin = max(1, (int) ($goal->block_min_minutes ?? 25));
        $minutes = 0;
        $blocks = 0;
        $pages = 0.0;
        $taskSet = [];
        $daySet = [];
        $byProject = [];
        $memberIsPageQty = function ($quantityUnit, ?int $taskId) use ($isReading): bool {
            $u = strtolower(trim((string) ($quantityUnit ?? '')));
            if ($u === 'page') {
                return true;
            }

            return $taskId !== null && $u === '' && $isReading($taskId);
        };
        $bundleItemIds = [];
        foreach ($bundleMembers as $bm) {
            $tid = (int) $bm->task_id;
            if (! isset($taskProject[$tid]) || ! isset($inSubtree[$taskProject[$tid]])) {
                continue;
            }
            $bundleItemIds[(int) $bm->plan_item_id] = true;
            $m = $bm->planned_minutes !== null ? (int) $bm->planned_minutes : 0;
            $minutes += $m;
            if ($bm->planned_quantity !== null && $memberIsPageQty($bm->quantity_unit, $tid)) {
                $pages += max(0.0, (float) $bm->planned_quantity);
            }
            $taskSet[$tid] = true;
            if ($bm->item) {
                $daySet[substr((string) $bm->item->date, 0, 10)] = true;
            }
            $tk = $topKeyOf($taskProject[$tid] ?? null);
            if ($tk !== null) {
                if (! isset($byProject[$tk])) {
                    $byProject[$tk] = ['project_id' => $tk, 'name' => $nameOf[$tk] ?? ('#'.$tk), 'minutes' => 0, 'volume' => 0.0, 'tasks' => []];
                }
                $byProject[$tk]['minutes'] += $m;
                if ($bm->planned_quantity !== null && $memberIsPageQty($bm->quantity_unit, $tid)) {
                    $byProject[$tk]['volume'] = round($byProject[$tk]['volume'] + max(0.0, (float) $bm->planned_quantity), 1);
                }
                $byProject[$tk]['tasks'][$tid] = true;
            }
        }
        $bundleDates = [];
        foreach ($bundleMembers as $bm) {
            if ($bm->item && isset($bundleItemIds[(int) $bm->plan_item_id])) {
                $bundleDates[(int) $bm->plan_item_id] = $bm->item;
            }
        }
        foreach ($bundleDates as $bid => $bItem) {
            $bm = (int) ($bItem->expected_minutes ?? 0);
            if ($bm >= $blockMin) {
                $blocks++;
            }
        }

        foreach ($items as $it) {
            $m = $it->expected_minutes !== null ? (int) $it->expected_minutes : 0;
            $minutes += $m;
            if ($m >= $blockMin) {
                $blocks++;
            }
            if ($it->expected_quantity !== null && $isPageQty($it)) {
                $pages += max(0.0, (float) $it->expected_quantity);
            }
            $taskSet[(int) $it->task_id] = true;
            $daySet[substr((string) $it->date, 0, 10)] = true;
            $tk = $topKeyOf($taskProject[(int) $it->task_id] ?? null);
            if ($tk !== null) {
                if (! isset($byProject[$tk])) {
                    $byProject[$tk] = ['project_id' => $tk, 'name' => $nameOf[$tk] ?? ('#'.$tk), 'minutes' => 0, 'volume' => 0.0, 'tasks' => []];
                }
                $byProject[$tk]['minutes'] += $m;
                if ($it->expected_quantity !== null && $isPageQty($it)) {
                    $byProject[$tk]['volume'] = round($byProject[$tk]['volume'] + max(0.0, (float) $it->expected_quantity), 1);
                }
                $byProject[$tk]['tasks'][(int) $it->task_id] = true;
            }
        }
        $byProject = array_values(array_map(fn ($r) => [
            'project_id' => $r['project_id'], 'name' => $r['name'],
            'minutes' => $r['minutes'], 'volume' => round($r['volume'], 1),
            'tasks' => count($r['tasks']),
        ], $byProject));

        return [
            'week_start' => $start->toDateString(),
            'planned_minutes' => $minutes,
            'planned_blocks' => $blocks,
            'planned_pages' => round($pages, 1),
            'planned_tasks' => count($taskSet),
            'planned_active_days' => count($daySet),
            'by_project' => $byProject,
        ];
    }
}
