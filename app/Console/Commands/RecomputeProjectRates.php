<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Measure\ProjectRateStatsService;
use Illuminate\Console\Command;

class RecomputeProjectRates extends Command
{
    protected $signature = 'measures:recompute-rates {--user= : Only this user id} {--all : Recompute all profiles, not only stale ones}';

    protected $description = 'Recompute real-rate stats for measure profiles (lazy path also runs on profile open when stale).';

    public function handle(): int
    {
        $q = Project::whereNotNull('measure_kind');
        if ($this->option('user')) {
            $q->where('user_id', (int) $this->option('user'));
        }
        $n = 0;
        $skipped = 0;
        foreach ($q->get(['id', 'user_id', 'measure_kind']) as $p) {
            if (! ProjectRateStatsService::supportsKind($p->measure_kind)) {
                $skipped++;
                continue;
            }
            $full = Project::find($p->id);
            if (! $full) {
                continue;
            }
            $stat = \App\Models\ProjectRateStat::where('project_id', $full->id)->first();
            if (! $this->option('all') && $stat && ! $stat->is_stale) {
                $skipped++;
                continue;
            }
            ProjectRateStatsService::recompute($full);
            $n++;
        }
        $this->info("Recomputed {$n} profile(s), skipped {$skipped}.");

        return self::SUCCESS;
    }
}
