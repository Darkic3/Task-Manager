<?php

namespace App\Providers;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Services\Plan\TodayRoutineStore::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Goal payloads (week card + dashboard) are versioned per user;
        // study-relevant writes bump the version (60s TTL stays as fallback).
        \App\Models\TimeEntry::observe(\App\Observers\GoalCacheObserver::class);
        \App\Models\DayLog::observe(\App\Observers\GoalCacheObserver::class);
        \App\Models\Task::observe(\App\Observers\GoalCacheObserver::class);
        \App\Models\TimeEntryTaskShare::observe(\App\Observers\GoalCacheObserver::class);
        \App\Models\PlanItemTask::observe(\App\Observers\GoalCacheObserver::class);

        // Real-rate stats (R4): O(1) incremental append on completion,
        // stale-marking on reopen/volume/entry edits. Sync inline, no queue.
        \App\Models\Task::observe(\App\Observers\ProjectRateStatsObserver::class);
        \App\Models\TimeEntry::observe(\App\Observers\ProjectRateStatsObserver::class);
        \App\Models\TimeEntryTaskShare::observe(\App\Observers\ProjectRateStatsObserver::class);

        // DB cascades member rows silently on task delete (no PlanItemTask
        // events fire), so prune emptied bundles here: open bundles with no
        // members and no recorded entries vanish; the rest stay.
        \App\Models\Task::deleted(function ($task) {
            $uid = (int) ($task->user_id ?? 0);
            if ($uid <= 0) {
                return;
            }
            \App\Models\PlanItem::where('user_id', $uid)
                ->where('is_bundle', true)
                ->whereNull('session_closed_at')
                ->whereDoesntHave('members')
                ->withCount('timeEntries')
                ->get()
                ->filter(fn ($i) => (int) ($i->time_entries_count ?? 0) === 0)
                ->each(fn ($i) => $i->delete());
        });

        // Safety guard: destructive DB commands (fresh/refresh/wipe/reset)
        // are REFUSED when the resolved database is the main dev database
        // (`task`). Real data was wiped before because `--env=testing` had
        // no .env.testing file and silently fell back to the main DB.
        // Tests and --env=testing resolve to `task_test` and stay allowed.
        // Escape hatch (explicit only): ALLOW_DESTRUCTIVE_DB=true.
        Event::listen(CommandStarting::class, function (CommandStarting $event) {
            static $destructive = ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'db:wipe'];

            if (! in_array($event->command, $destructive, true)) {
                return;
            }
            $flag = env('ALLOW_DESTRUCTIVE_DB', false);
            if ($flag === true || $flag === 'true' || $flag === 1 || $flag === '1') {
                return;
            }
            try {
                $db = DB::connection()->getDatabaseName();
            } catch (\Throwable $e) {
                return; // DB unreachable — nothing to protect.
            }
            if ($db === 'task') {
                throw new \RuntimeException(
                    "Refused: '{$event->command}' targets the main database `task` with real data. "
                    .'Use --env=testing (resolves to `task_test`) or set ALLOW_DESTRUCTIVE_DB=true explicitly.'
                );
            }
        });
    }
}
