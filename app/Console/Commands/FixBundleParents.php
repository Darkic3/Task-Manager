<?php

namespace App\Console\Commands;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\User;
use App\Services\Plan\BundleService;
use App\Services\Study\TaskCompletionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * V0 data fix for existing study boxes.
 *
 * 1) A box whose members are all children of one parent gets that parent in
 *    plan_items.parent_task_id, and an old auto title ("… (3 topics)") becomes
 *    the parent title.
 * 2) A closed box whose parent still has every child completed gets the parent
 *    completed by the canonical path (plus its ready ancestors).
 *
 * Idempotent: a second run changes nothing.
 */
class FixBundleParents extends Command
{
    protected $signature = 'plans:fix-bundle-parents {--user= : Only this user id} {--dry-run : Report only, change nothing}';

    protected $description = 'Backfill the parent task of study boxes and close parents whose children are all done. Idempotent.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $users = $this->option('user')
            ? User::whereKey((int) $this->option('user'))->get(['id'])
            : User::query()->get(['id']);

        $scanned = 0;
        $parentSet = 0;
        $titleFixed = 0;
        $parentsCompleted = 0;

        foreach ($users as $user) {
            $items = PlanItem::forUser($user->id)
                ->where('is_bundle', true)
                ->with(['members.task:id,parent_id,title,status'])
                ->get();

            foreach ($items as $item) {
                $scanned++;
                $members = $item->members->pluck('task')->filter()->values();
                if ($members->isEmpty()) {
                    continue;
                }
                $parentId = $item->parent_task_id ?: BundleService::dominantParentId($members);

                if ($item->parent_task_id === null && $parentId !== null) {
                    $parentSet++;
                    if ($dry) {
                        $this->line("[dry-run] user {$user->id} box {$item->id}: parent_task_id = {$parentId}");
                    } else {
                        $item->update(['parent_task_id' => $parentId]);
                    }
                }

                if ($parentId === null) {
                    continue;
                }
                $parentTask = Task::where('id', $parentId)->where('user_id', $user->id)->first(['id', 'title', 'status']);
                if (! $parentTask) {
                    continue;
                }

                if ($this->hasAutoCountSuffix((string) $item->title) && $item->title !== $parentTask->title) {
                    $titleFixed++;
                    if ($dry) {
                        $this->line("[dry-run] user {$user->id} box {$item->id}: \"{$item->title}\" → \"{$parentTask->title}\"");
                    } else {
                        $item->update(['title' => $parentTask->title]);
                    }
                }

                if ($item->session_closed_at === null || $parentTask->status === 'completed') {
                    continue;
                }
                $children = Task::where('parent_id', $parentId)->where('user_id', $user->id);
                if (! $children->exists()) {
                    continue;
                }
                if ((clone $children)->where('status', '!=', 'completed')->exists()) {
                    continue;
                }

                $parentsCompleted++;
                if ($dry) {
                    $this->line("[dry-run] user {$user->id} box {$item->id}: complete parent {$parentId} \"{$parentTask->title}\"");
                } else {
                    DB::transaction(function () use ($parentTask) {
                        TaskCompletionService::complete($parentTask->fresh());
                        TaskCompletionService::completeReadyAncestors($parentTask->fresh());
                    });
                }
            }
        }

        $this->info($dry
            ? "would scan {$scanned} boxes, set {$parentSet} parents, fix {$titleFixed} titles, complete {$parentsCompleted} parents"
            : "scanned {$scanned} boxes, set {$parentSet} parents, fixed {$titleFixed} titles, completed {$parentsCompleted} parents");

        return self::SUCCESS;
    }

    /** Old auto titles ended with a topic count: "… (3 topics)" / "… (۳ مبحث)". */
    private function hasAutoCountSuffix(string $title): bool
    {
        return (bool) preg_match('/\(\s*[\d\x{06F0}-\x{06F9}]+\s+(topics?|مبحث)\s*\)\s*$/u', $title);
    }
}
