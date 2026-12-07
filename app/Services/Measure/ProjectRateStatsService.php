<?php

namespace App\Services\Measure;

use App\Models\Project;
use App\Models\ProjectRateStat;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Goals\GoalCache;
use Illuminate\Support\Facades\DB;

/**
 * Cumulative real-rate stats per measure profile root.
 *
 * Sample = leaf completed task with ≥1 stopped TimeEntry.
 * rate = units_sum / (seconds_sum / 3600) — ratio of totals, never
 * re-applied automatically; the profile page only *suggests* it.
 */
final class ProjectRateStatsService
{
    public static function minSamples(): int
    {
        return max(1, (int) config('measures.min_samples', 5));
    }

    public static function thresholdRatio(): float
    {
        return (float) config('measures.suggest_threshold_ratio', 0.15);
    }

    public static function supportsKind(?string $kind): bool
    {
        if (! $kind) {
            return false;
        }

        return (bool) config("measures.kinds.{$kind}.supports_history_suggestion", false);
    }

    /** Profile-root project for a task (null when no usable profile). */
    public static function rootForTask(Task $task): ?Project
    {
        try {
            $res = ProjectMeasureResolver::forTask($task);
        } catch (\Throwable $e) {
            return null;
        }
        if (! $res || ! self::supportsKind($res['kind'] ?? null)) {
            return null;
        }

        return Project::where('user_id', $task->user_id)->find($res['project_id']);
    }

    /** Profile-root project for any project in the tree. */
    public static function rootForProject(Project $project): ?Project
    {
        try {
            $res = ProjectMeasureResolver::forProject($project);
        } catch (\Throwable $e) {
            return null;
        }
        if (! $res || ! self::supportsKind($res['kind'] ?? null)) {
            return null;
        }

        return Project::where('user_id', $project->user_id)->find($res['project_id']);
    }

    /**
     * @return array{units:float,seconds:int}|null
     */
    public static function sampleForTask(Task $task): ?array
    {
        if ($task->status !== 'completed') {
            return null;
        }
        if (Task::where('parent_id', $task->id)->exists()) {
            return null; // only leaves
        }
        $agg = TimeEntry::where('user_id', $task->user_id)
            ->where('task_id', $task->id)
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->where('source', '!=', TimeEntry::SOURCE_ASSUMED)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(duration_seconds),0) as s, COALESCE(SUM(pages_read),0) as p')
            ->first();
        // K2: bundle shares (entries carry plan_item_id, task_id null).
        $shareAgg = \App\Models\TimeEntryTaskShare::where('user_id', $task->user_id)
            ->where('task_id', $task->id)
            ->whereHas('entry', fn ($q) => $q->where('status', TimeEntry::STATUS_STOPPED)->where('source', '!=', TimeEntry::SOURCE_ASSUMED))
            ->selectRaw('COALESCE(SUM(seconds),0) as s, COALESCE(SUM(pages),0) as p')
            ->first();
        $totalSeconds = (int) ($agg->s ?? 0) + (int) ($shareAgg->s ?? 0);
        $totalPages = (float) ($agg->p ?? 0) + (float) ($shareAgg->p ?? 0);
        $totalCount = (int) ($agg->c ?? 0) + ((int) ($shareAgg->s ?? 0) > 0 || (float) ($shareAgg->p ?? 0) > 0 ? 1 : 0);
        if (! $agg || $totalCount === 0 || $totalSeconds <= 0) {
            return null;
        }
        $kind = null;
        try {
            $kind = ProjectMeasureResolver::forTask($task)['kind'] ?? null;
        } catch (\Throwable $e) {
            $kind = null;
        }
        if ($kind === 'reading') {
            $units = $totalPages > 0 ? $totalPages : $task->volumeOrNull();
        } else {
            $units = $task->volumeOrNull();
        }
        if ($units === null || (float) $units <= 0) {
            return null;
        }

        return ['units' => round((float) $units, 2), 'seconds' => $totalSeconds];
    }

    /** O(1) incremental append on task completion (single entry query + upsert). */
    public static function addTask(Task $task): void
    {
        $root = self::rootForTask($task);
        if (! $root) {
            return;
        }
        $sample = self::sampleForTask($task);
        if (! $sample) {
            return;
        }
        $stat = ProjectRateStat::firstOrNew(['project_id' => $root->id]);
        $stat->fill([
            'user_id' => $root->user_id,
            'sample_count' => (int) ($stat->sample_count ?? 0) + 1,
            'units_sum' => (float) ($stat->units_sum ?? 0) + $sample['units'],
            'seconds_sum' => (int) ($stat->seconds_sum ?? 0) + $sample['seconds'],
            'updated_at' => now(),
        ]);
        $stat->save();
    }

    public static function markStaleForTask(Task $task): void
    {
        $root = self::rootForTask($task);
        if (! $root) {
            return;
        }
        self::markStaleForProjectId((int) $root->user_id, (int) $root->id);
    }

    public static function markStaleForProjectId(int $userId, int $projectId): void
    {
        ProjectRateStat::where('project_id', $projectId)->where('user_id', $userId)
            ->update(['is_stale' => true, 'updated_at' => now()]);
    }

    /**
     * Canonical rebuild with one group-by query + in-PHP outlier drop
     * (per-task rate > 5× median is discarded).
     */
    public static function recompute(Project $project): ?ProjectRateStat
    {
        $root = $project->measure_kind !== null && self::supportsKind($project->measure_kind)
            ? $project
            : self::rootForProject($project);
        if (! $root) {
            return null;
        }
        $kind = $root->measure_kind;

        $ids = $root->descendantProjectIds();
        $tasks = Task::where('user_id', $root->user_id)
            ->whereIn('project_id', $ids)
            ->where('status', 'completed')
            ->get(['id', 'parent_id', 'project_id', 'volume', 'planned_pages']);
        $parentSet = $tasks->pluck('parent_id')->filter()->map(fn ($v) => (int) $v)->unique()->flip();
        $leaves = $tasks->filter(fn ($t) => ! isset($parentSet[(int) $t->id]))->values();
        if ($leaves->isEmpty()) {
            return self::storeRow($root, 0, 0.0, 0);
        }

        // Single group-by query over the whole subtree.
        $rows = TimeEntry::where('user_id', $root->user_id)
            ->whereIn('task_id', $leaves->pluck('id')->all())
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->where('source', '!=', TimeEntry::SOURCE_ASSUMED)
            ->selectRaw('task_id, COUNT(*) as c, COALESCE(SUM(duration_seconds),0) as s, COALESCE(SUM(pages_read),0) as p')
            ->groupBy('task_id')
            ->get()
            ->keyBy('task_id');

        // K3: bundle shares merged per task (bundle entries carry task_id=null).
        $shareRows = \App\Models\TimeEntryTaskShare::where('user_id', $root->user_id)
            ->whereIn('task_id', $leaves->pluck('id')->all())
            ->whereHas('entry', fn ($q) => $q->where('status', TimeEntry::STATUS_STOPPED)->where('source', '!=', TimeEntry::SOURCE_ASSUMED))
            ->selectRaw('task_id, COALESCE(SUM(seconds),0) as s, COALESCE(SUM(pages),0) as p')
            ->groupBy('task_id')
            ->get()
            ->keyBy('task_id');
        foreach ($shareRows as $tid => $sr) {
            if (isset($rows[$tid])) {
                $rows[$tid]->s = (int) $rows[$tid]->s + (int) $sr->s;
                $rows[$tid]->p = (float) $rows[$tid]->p + (float) $sr->p;
                $rows[$tid]->c = (int) $rows[$tid]->c + 1;
            } else {
                $rows[$tid] = (object) ['task_id' => $tid, 'c' => 1, 's' => (int) $sr->s, 'p' => (float) $sr->p];
            }
        }

        $byId = $leaves->keyBy('id');
        $samples = [];
        foreach ($rows as $taskId => $row) {
            if ((int) $row->s <= 0) {
                continue;
            }
            $task = $byId->get($taskId);
            if (! $task) {
                continue;
            }
            $units = $kind === 'reading'
                ? ((float) $row->p > 0 ? (float) $row->p : self::leafVolume($task, $kind))
                : self::leafVolume($task, $kind);
            if ($units === null || $units <= 0) {
                continue;
            }
            $samples[] = ['units' => $units, 'seconds' => (int) $row->s, 'rate' => $units / ((int) $row->s / 3600)];
        }

        // Outlier drop (> 5× median), same rule family as StudySpeedService.
        if (count($samples) >= 2) {
            $rates = array_column($samples, 'rate');
            sort($rates);
            $n = count($rates);
            $median = $n % 2 === 1 ? $rates[intdiv($n, 2)] : ($rates[$n / 2 - 1] + $rates[$n / 2]) / 2;
            if ($median > 0) {
                $samples = array_values(array_filter($samples, fn ($s) => $s['rate'] <= $median * 5));
            }
        }

        $unitsSum = round(array_sum(array_column($samples, 'units')), 2);
        $secondsSum = (int) array_sum(array_column($samples, 'seconds'));

        return self::storeRow($root, count($samples), $unitsSum, $secondsSum);
    }

    private static function leafVolume(Task $task, ?string $kind): ?float
    {
        if ($kind === 'reading') {
            return $task->planned_pages !== null ? max(0.0, (float) $task->planned_pages) : null;
        }

        return $task->volume !== null ? max(0.0, (float) $task->volume) : null;
    }

    private static function storeRow(Project $root, int $count, float $units, int $seconds): ProjectRateStat
    {
        $stat = ProjectRateStat::firstOrNew(['project_id' => $root->id]);
        $stat->fill([
            'user_id' => $root->user_id,
            'sample_count' => $count,
            'units_sum' => $units,
            'seconds_sum' => $seconds,
            'is_stale' => false,
            'updated_at' => now(),
        ]);
        $stat->save();

        return $stat;
    }

    /**
     * Card data for the profile page. Lazy-recomputes only when stale.
     *
     * @return array{state:string,rate:?float,sample_count:int,unit_label:?string,current:?float,remaining:int,threshold:float}
     */
    public static function suggestionData(Project $project): array
    {
        $root = $project->measure_kind !== null && self::supportsKind($project->measure_kind)
            ? $project
            : self::rootForProject($project);
        if (! $root) {
            return ['state' => 'none', 'rate' => null, 'sample_count' => 0, 'unit_label' => null, 'current' => null, 'remaining' => 0, 'threshold' => self::thresholdRatio()];
        }

        $stat = ProjectRateStat::where('project_id', $root->id)->first();
        if ($stat && $stat->is_stale) {
            $stat = self::recompute($root);
        }

        $count = (int) ($stat->sample_count ?? 0);
        $min = self::minSamples();
        $unit = $root->measure_unit_label ?: (string) config("measures.kinds.{$root->measure_kind}.unit_label_fa", '');
        $current = $root->rate_per_hour !== null ? (float) $root->rate_per_hour : null;
        $rate = ((int) ($stat->seconds_sum ?? 0) > 0)
            ? round((float) $stat->units_sum / ((int) $stat->seconds_sum / 3600), 2)
            : null;

        if ($count < $min) {
            return ['state' => 'collecting', 'rate' => $rate, 'sample_count' => $count, 'unit_label' => $unit, 'current' => $current, 'remaining' => $min - $count, 'threshold' => self::thresholdRatio()];
        }
        if ($rate === null) {
            return ['state' => 'collecting', 'rate' => null, 'sample_count' => $count, 'unit_label' => $unit, 'current' => $current, 'remaining' => $min - $count, 'threshold' => self::thresholdRatio()];
        }
        // Cool-down after apply/dismiss: wait for +5 new samples.
        if ($count < (int) ($stat->last_suggested_count ?? 0) + $min) {
            return ['state' => 'waiting', 'rate' => $rate, 'sample_count' => $count, 'unit_label' => $unit, 'current' => $current, 'remaining' => ((int) $stat->last_suggested_count + $min) - $count, 'threshold' => self::thresholdRatio()];
        }
        if ($current !== null && $current > 0 && abs($rate - $current) / $current < self::thresholdRatio()) {
            return ['state' => 'current', 'rate' => $rate, 'sample_count' => $count, 'unit_label' => $unit, 'current' => $current, 'remaining' => 0, 'threshold' => self::thresholdRatio()];
        }

        return ['state' => 'suggest', 'rate' => $rate, 'sample_count' => $count, 'unit_label' => $unit, 'current' => $current, 'remaining' => 0, 'threshold' => self::thresholdRatio()];
    }

    /** Applies the suggested rate (explicit user action only). */
    public static function apply(Project $project): ?float
    {
        $data = self::suggestionData($project);
        if (($data['state'] ?? null) !== 'suggest' || $data['rate'] === null) {
            return null;
        }
        $root = self::rootForProject($project) ?? $project;
        DB::transaction(function () use ($root, $data) {
            $root->rate_per_hour = $data['rate'];
            $root->rate_source = 'suggestion';
            $root->rate_updated_at = now();
            $root->save();
            ProjectRateStat::where('project_id', $root->id)->update([
                'last_suggested_count' => $data['sample_count'],
                'is_stale' => false,
                'updated_at' => now(),
            ]);
            GoalCache::bump((int) $root->user_id);
        });

        return $data['rate'];
    }

    public static function dismiss(Project $project): void
    {
        $root = self::rootForProject($project) ?? $project;
        $stat = ProjectRateStat::where('project_id', $root->id)->first();
        if ($stat) {
            $stat->update(['last_suggested_count' => $stat->sample_count, 'updated_at' => now()]);
        }
    }
}
