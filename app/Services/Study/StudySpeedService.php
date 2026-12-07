<?php

namespace App\Services\Study;

use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only study speed estimator (S1).
 *
 * Chain: task subtree → same project → whole user → none.
 * Each level is accepted only with >= min_samples valid sessions
 * and >= min_total_minutes total. Window: last 60 days, recent
 * 14 days weighted x2. Outliers (> 5x median) are dropped.
 * Source: stopped study TimeEntries with pages_read > 0;
 * duration_seconds already excludes pauses (TimeEntry::stop()).
 */
final class StudySpeedService
{
    /**
     * @return array{pages_per_hour: ?float, sample_count: int, total_minutes: int, source: string, confidence: string, activity_type: ?string}
     */
    public static function forTask(User $user, Task $task, ?string $activityType = 'reading'): array
    {
        $projectId = $task->project_id !== null ? (int) $task->project_id : null;

        $levels = [
            'task' => fn () => $task->studySubtreeIds(),
            'project' => $projectId !== null ? fn () => Task::where('user_id', $user->id)
                ->where('project_id', $projectId)->pluck('id')->map(fn ($v) => (int) $v)->all() : null,
            'user' => fn () => null, // null = all user entries
        ];

        foreach ($levels as $source => $idsFn) {
            if ($idsFn === null) {
                continue;
            }
            $taskIds = $idsFn();
            $result = self::speedFor($user->id, $taskIds, $activityType);
            if ($result !== null) {
                $result['source'] = $source;

                return $result;
            }
        }

        // Whole-user level (no task restriction).
        $result = self::speedFor($user->id, null, $activityType);
        if ($result !== null) {
            $result['source'] = 'user';

            return $result;
        }

        return [
            'pages_per_hour' => null,
            'sample_count' => 0,
            'total_minutes' => 0,
            'source' => 'none',
            'confidence' => 'low',
            'activity_type' => $activityType,
        ];
    }

    /**
     * Batch variant with a fixed query count (2 queries total):
     * one for task ids per project, one for all speed entries.
     *
     * @param  array<int>  $projectIds
     * @return array<int, array>
     */
    public static function forProjects(User $user, array $projectIds): array
    {
        $projectIds = array_values(array_unique(array_map('intval', $projectIds)));
        $out = [];
        foreach ($projectIds as $pid) {
            $out[$pid] = [
                'pages_per_hour' => null, 'sample_count' => 0, 'total_minutes' => 0,
                'source' => 'none', 'confidence' => 'low', 'activity_type' => 'reading',
            ];
        }
        if ($projectIds === []) {
            return $out;
        }

        // 1 query: all task ids grouped by project.
        $rows = Task::where('user_id', $user->id)
            ->whereIn('project_id', $projectIds)
            ->get(['id', 'project_id']);
        $byProject = [];
        foreach ($rows as $r) {
            $byProject[(int) $r->project_id][] = (int) $r->id;
        }

        // 1 query: all candidate entries for these tasks (60-day window).
        $allTaskIds = $rows->pluck('id')->map(fn ($v) => (int) $v)->all();
        if ($allTaskIds === []) {
            return $out;
        }
        $entriesByTask = self::fetchEntries($user->id, $allTaskIds, 'reading');

        foreach ($projectIds as $pid) {
            $ids = $byProject[$pid] ?? [];
            $pool = collect();
            foreach ($ids as $tid) {
                foreach ($entriesByTask->get($tid, []) as $e) {
                    $pool->push($e);
                }
            }
            $computed = self::computeFromRows($pool);
            if ($computed !== null) {
                // Project level accepted → source project; else fall back to user level.
                $computed['source'] = 'project';
                $out[$pid] = $computed;
            } else {
                // Fall back to whole-user speed (computed once, shared).
                $out[$pid] = [
                    'pages_per_hour' => null, 'sample_count' => 0, 'total_minutes' => 0,
                    'source' => 'none', 'confidence' => 'low', 'activity_type' => 'reading',
                ];
            }
        }

        // Whole-user fallback in one extra query only if some project missed.
        $needsUser = collect($out)->contains(fn ($v) => $v['source'] === 'none');
        if ($needsUser) {
            $userSpeed = self::speedFor($user->id, null, 'reading');
            foreach ($out as $pid => $v) {
                if ($v['source'] === 'none' && $userSpeed !== null) {
                    $userSpeed['source'] = 'user';
                    $out[$pid] = $userSpeed;
                }
            }
        }

        return $out;
    }

    /**
     * Suggested split counts.
     *
     * @return array{parts: int, pages_per_part: float}
     */
    public static function estimateParts(float $pages, int $partMinutes, ?float $speed): array
    {
        $pages = max(0.0, $pages);
        $partMinutes = max(1, $partMinutes);
        if ($pages <= 0 || $speed === null || $speed <= 0) {
            return ['parts' => 0, 'pages_per_part' => 0.0];
        }
        $perPart = $speed * $partMinutes / 60;
        if ($perPart <= 0) {
            return ['parts' => 0, 'pages_per_part' => 0.0];
        }
        $parts = (int) max(1, (int) ceil($pages / $perPart));

        return ['parts' => $parts, 'pages_per_part' => round($pages / $parts, 1)];
    }

    /**
     * Compute speed for one level. Returns null when thresholds fail.
     *
     * @param  ?array<int>  $taskIds  null = whole user
     */
    private static function speedFor(int $userId, ?array $taskIds, ?string $activityType): ?array
    {
        $grouped = self::fetchEntries($userId, $taskIds ?? [], $activityType, $taskIds === null);
        $pool = collect();
        foreach ($grouped as $list) {
            foreach ($list as $e) {
                $pool->push($e);
            }
        }
        $computed = self::computeFromRows($pool);
        if ($computed === null) {
            return null;
        }
        $computed['activity_type'] = $activityType;

        return $computed;
    }

    /**
     * Fetch candidate entries grouped by task_id (or single group for user level).
     * K3: single source (direct + bundle shares), one sample per share-holding
     * member. Fixed query count via StudySampleSource.
     *
     * @return Collection<int, array>
     */
    private static function fetchEntries(int $userId, array $taskIds, ?string $activityType, bool $allUser = false): Collection
    {
        $windowDays = (int) config('study.window_days', 60);
        $minSeconds = (int) config('study.min_seconds', 60);
        $since = Carbon::now()->subDays($windowDays);

        $user = User::find($userId);
        if (! $user) {
            return collect();
        }
        if (! $allUser && $taskIds === []) {
            return collect();
        }

        $rows = $allUser
            ? self::fetchAllUser($user, $since, $activityType, $minSeconds)
            : StudySampleSource::forTasks($user, array_map('intval', $taskIds), $since, null);

        $grouped = collect();
        foreach ($rows as $r) {
            if (! $r['is_study'] || $r['pages'] <= 0 || $r['seconds'] < $minSeconds) {
                continue;
            }
            if ($activityType !== null) {
                if ($activityType === 'reading') {
                    if (! ($r['activity_type'] === 'reading' || $r['activity_type'] === null)) {
                        continue;
                    }
                } elseif ($r['activity_type'] !== $activityType) {
                    continue;
                }
            }
            $key = $allUser ? 0 : (int) $r['task_id'];
            $list = $grouped->get($key, []);
            $list[] = [
                'pages' => (float) $r['pages'],
                'seconds' => (int) $r['seconds'],
                'started_at' => $r['started_at'] instanceof Carbon ? $r['started_at']->copy() : Carbon::parse($r['started_at']),
            ];
            $grouped->put($key, $list);
        }

        return $grouped;
    }

    /**
     * Whole-user level: direct is_study rows + bundle shares (fixed queries).
     *
     * @return Collection<int, array>
     */
    private static function fetchAllUser(User $user, Carbon $since, ?string $activityType, int $minSeconds): Collection
    {
        $uid = (int) $user->id;
        $direct = TimeEntry::where('user_id', $uid)
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->where('source', '!=', TimeEntry::SOURCE_ASSUMED)
            ->where('is_study', true)
            ->whereNotNull('pages_read')
            ->where('pages_read', '>', 0)
            ->where('duration_seconds', '>=', $minSeconds)
            ->where('started_at', '>=', $since)
            ->get(['id', 'task_id', 'duration_seconds', 'pages_read', 'started_at', 'activity_type', 'is_study']);
        $out = collect();
        foreach ($direct as $e) {
            $out->push([
                'task_id' => $e->task_id !== null ? (int) $e->task_id : 0,
                'seconds' => (int) ($e->duration_seconds ?? 0),
                'pages' => max(0.0, (float) $e->pages_read),
                'started_at' => $e->started_at instanceof Carbon ? $e->started_at->copy() : Carbon::parse($e->started_at),
                'activity_type' => $e->activity_type,
                'entry_id' => (int) $e->id,
                'is_study' => true,
            ]);
        }
        $shares = \App\Models\TimeEntryTaskShare::where('user_id', $uid)
            ->whereHas('entry', fn ($q) => $q->where('status', TimeEntry::STATUS_STOPPED)
                ->where('source', '!=', TimeEntry::SOURCE_ASSUMED)
                ->where('is_study', true)->where('started_at', '>=', $since))
            ->with(['entry:id,started_at,activity_type,duration_seconds'])
            ->get(['id', 'task_id', 'seconds', 'pages', 'time_entry_id']);
        foreach ($shares as $s) {
            if (! $s->entry || (int) ($s->seconds ?? 0) < $minSeconds || (float) ($s->pages ?? 0) <= 0) {
                continue;
            }
            $out->push([
                'task_id' => (int) $s->task_id,
                'seconds' => (int) $s->seconds,
                'pages' => max(0.0, (float) $s->pages),
                'started_at' => $s->entry->started_at instanceof Carbon ? $s->entry->started_at->copy() : Carbon::parse($s->entry->started_at),
                'activity_type' => $s->entry->activity_type,
                'entry_id' => (int) $s->time_entry_id,
                'is_study' => true,
            ]);
        }

        return $out;
    }

    /**
     * @param  Collection<int, array{pages: float, seconds: int, started_at: Carbon}>  $pool
     */
    private static function computeFromRows(Collection $pool): ?array
    {
        $minSamples = (int) config('study.min_samples', 3);
        $minMinutes = (int) config('study.min_total_minutes', 30);
        $recentDays = (int) config('study.recent_days', 14);
        $recentWeight = (float) config('study.recent_weight', 2);
        $outlierMult = (float) config('study.outlier_multiplier', 5);

        if ($pool->isEmpty()) {
            return null;
        }

        $totalMinutes = (int) floor($pool->sum(fn ($e) => $e['seconds']) / 60);
        if ($pool->count() < $minSamples || $totalMinutes < $minMinutes) {
            return null;
        }

        // Per-session speeds.
        $speeds = $pool->map(fn ($e) => $e['pages'] / ($e['seconds'] / 3600))->sort()->values();
        $n = $speeds->count();
        $median = $n % 2 === 1
            ? $speeds[intdiv($n, 2)]
            : ($speeds[$n / 2 - 1] + $speeds[$n / 2]) / 2;
        if ($median <= 0) {
            return null;
        }

        // Drop clear outliers (> multiplier × median).
        $cutoff = Carbon::now()->subDays($recentDays);
        $weighted = [];
        $kept = 0;
        foreach ($pool as $e) {
            $rate = $e['pages'] / ($e['seconds'] / 3600);
            if ($rate > $median * $outlierMult) {
                continue;
            }
            $kept++;
            $w = $e['started_at']->gte($cutoff) ? $recentWeight : 1.0;
            $weighted[] = ['rate' => $rate, 'w' => $w];
        }

        $keptMinutes = (int) floor($pool->sum(fn ($e) => ($e['pages'] / ($e['seconds'] / 3600)) > $median * $outlierMult ? 0 : $e['seconds']) / 60);
        if ($kept < $minSamples || $keptMinutes < $minMinutes) {
            return null;
        }

        usort($weighted, fn ($a, $b) => $a['rate'] <=> $b['rate']);
        $totalW = array_sum(array_column($weighted, 'w'));
        $acc = 0.0;
        $weightedMedian = $weighted[count($weighted) - 1]['rate'];
        foreach ($weighted as $item) {
            $acc += $item['w'];
            if ($acc >= $totalW / 2) {
                $weightedMedian = $item['rate'];
                break;
            }
        }

        $confidence = $kept >= 8 ? 'high' : ($kept >= 3 ? 'medium' : 'low');

        return [
            'pages_per_hour' => round($weightedMedian, 1),
            'sample_count' => $kept,
            'total_minutes' => $keptMinutes,
            'confidence' => $confidence,
        ];
    }
}
