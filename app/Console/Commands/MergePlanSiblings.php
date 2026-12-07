<?php

namespace App\Console\Commands;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\User;
use App\Services\Plan\AddToPlanService;
use Illuminate\Console\Command;

/**
 * G1: merge existing single sibling items (same day, same parent task, no
 * execution/time records) into one bundle. Idempotent: merged singles are
 * gone, so a second run finds nothing to do.
 */
class MergePlanSiblings extends Command
{
    protected $signature = 'plans:merge-siblings {--user= : Only this user id} {--dry-run : Report only, change nothing}';

    protected $description = 'Merge single sibling plan items of the same day/parent into bundles. Idempotent.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $users = $this->option('user')
            ? User::whereKey((int) $this->option('user'))->get(['id'])
            : User::query()->get(['id']);

        $totalGroups = 0;
        $totalMerged = 0;

        foreach ($users as $user) {
            $items = PlanItem::forUser($user->id)
                ->whereNotNull('task_id')
                ->whereNull('workout_day_id')
                ->where(function ($w) {
                    $w->whereNull('is_bundle')->orWhere('is_bundle', false);
                })
                ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
                ->where(fn ($w) => $w->whereNull('execution_status')->orWhere('execution_status', PlanItem::EXEC_NOT_STARTED))
                ->with(['task:id,title,parent_id', 'timeEntries:id,plan_item_id', 'dayLogs:id,plan_item_id'])
                ->get()
                ->filter(fn ($i) => $i->task && $i->task->parent_id && $i->timeEntries->isEmpty() && $i->dayLogs->isEmpty());

            $groups = $items
                ->groupBy(fn ($i) => $i->date->toDateString().'|'.(int) $i->task->parent_id)
                ->filter(fn ($g) => $g->count() >= 2);

            foreach ($groups as $key => $groupItems) {
                [$date, $parentId] = explode('|', (string) $key);
                $parentTitle = Task::where('id', $parentId)->where('user_id', $user->id)->value('title');
                $ids = $groupItems->pluck('id')->all();
                $totalGroups++;

                if ($dry) {
                    $this->info("[dry-run] user {$user->id} {$date} parent \"{$parentTitle}\" items ".implode(',', $ids));

                    continue;
                }

                $result = AddToPlanService::mergeSiblings($user, $date, $ids);
                $totalMerged += count($result['merged']);
                $this->info("merged user {$user->id} {$date} parent \"{$parentTitle}\" items ".implode(',', $result['merged']).' bundles '.implode(',', $result['bundles']));
            }
        }

        $this->info($dry
            ? "would merge {$totalGroups} sibling groups"
            : "merged {$totalMerged} items in {$totalGroups} groups");

        return self::SUCCESS;
    }
}
