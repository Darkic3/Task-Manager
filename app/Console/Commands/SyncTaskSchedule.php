<?php

namespace App\Console\Commands;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\User;
use App\Services\Plan\TaskSchedulingService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SyncTaskSchedule extends Command
{
    protected $signature = 'tasks:sync-schedule {--user= : Only this user id} {--dry-run : Report only, change nothing}';

    protected $description = 'S1′ backfill: open tasks with due_date get a structured PlanItem; drifted due_dates re-sync from active items. Idempotent.';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $users = $this->option('user')
            ? User::whereKey((int) $this->option('user'))->get()
            : User::query()->get(['id']);

        $created = 0;
        $resynced = 0;
        $skipped = 0;

        foreach ($users as $u) {
            $user = $u instanceof User && $u->exists ? $u : User::find($u->id);
            if (! $user) {
                continue;
            }
            Task::where('user_id', $user->id)
                ->where('status', '!=', 'completed')
                ->whereNotNull('due_date')
                ->chunkById(200, function ($tasks) use ($user, $dry, &$created, &$resynced, &$skipped) {
                    $ids = $tasks->pluck('id')->all();
                    $activeByTask = PlanItem::forUser($user->id)
                        ->whereIn('task_id', $ids)
                        ->whereNull('workout_day_id')
                        ->where(function ($w) {
                            $w->whereNull('is_bundle')->orWhere('is_bundle', false);
                        })
                        ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
                        ->orderBy('date')
                        ->get(['task_id', 'date'])
                        ->groupBy('task_id');
                    foreach ($tasks as $task) {
                        $items = $activeByTask->get($task->id, collect());
                        $today = today()->toDateString();
                        $nearest = $items->first(fn ($i) => $i->date->toDateString() >= $today)
                            ?? $items->first();
                        if (! $nearest) {
                            if (! $dry) {
                                TaskSchedulingService::schedule($user, $task->fresh(), Carbon::parse($task->due_date)->toDateString(), ['source' => 'tasks.sync-schedule']);
                            }
                            $created++;
                            continue;
                        }
                        if ($nearest->date->toDateString() >= $today
                            && $nearest->date->toDateString() !== Carbon::parse($task->due_date)->toDateString()) {
                            if (! $dry) {
                                TaskSchedulingService::syncDueDateFromItems($user, $task->fresh());
                            }
                            $resynced++;
                        } else {
                            $skipped++;
                        }
                    }
                });
        }

        // Read-only counts stay exact in dry-run: no write path runs above.
        if ($dry) {
            $this->info("Dry run: {$created} missing item(s) would be created, {$resynced} drifted due_date(s) would re-sync, {$skipped} already coherent.");
        } else {
            $this->info("Synced: {$created} item(s) created, {$resynced} due_date(s) re-synced, {$skipped} already coherent.");
        }

        return self::SUCCESS;
    }
}
