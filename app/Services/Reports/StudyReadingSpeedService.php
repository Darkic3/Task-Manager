<?php

namespace App\Services\Reports;

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;

/**
 * Reading-speed estimator (v1): median of recent valid per-session pages/hour.
 *
 * - Uses only stopped study entries with pages_read > 0 and enough duration.
 * - Zero-page sessions count toward study duration but never toward speed.
 * - Insufficient data returns reliable=false instead of a misleading number.
 */
final class StudyReadingSpeedService
{
    public const SAMPLE_LIMIT = 10;

    public const MIN_SAMPLES = 2;

    public const MIN_TOTAL_MINUTES = 30;

    public static function forTask(Task $task): array
    {
        return self::fromTaskIds($task->user_id, $task->studySubtreeIds());
    }

    public static function forProject(Project $project): array
    {
        $taskIds = Task::where('user_id', $project->user_id)
            ->whereIn('project_id', $project->descendantProjectIds())
            ->pluck('id')->all();

        return self::fromTaskIds($project->user_id, array_map('intval', $taskIds));
    }

    private static function fromTaskIds(int $userId, array $taskIds): array
    {
        $empty = [
            'pages_per_hour' => null,
            'sessions_used' => 0,
            'total_sessions' => 0,
            'total_pages' => 0.0,
            'total_minutes' => 0,
            'reliable' => false,
            'reason' => 'insufficient_data',
        ];

        if ($taskIds === []) {
            return $empty;
        }

        $entries = TimeEntry::where('user_id', $userId)
            ->whereIn('task_id', $taskIds)
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->where('is_study', true)
            ->orderByDesc('started_at')
            ->get(['pages_read', 'duration_seconds', 'started_at']);

        if ($entries->isEmpty()) {
            return $empty;
        }

        $totalSeconds = (int) $entries->sum(fn ($e) => (int) ($e->duration_seconds ?? 0));
        $totalPages = round((float) $entries->sum(fn ($e) => $e->pages_read !== null ? (float) $e->pages_read : 0.0), 1);

        // Valid speed samples: positive pages + minimum duration.
        $rates = [];
        foreach ($entries->take(500) as $entry) {
            $pages = $entry->pages_read !== null ? (float) $entry->pages_read : null;
            $seconds = (int) ($entry->duration_seconds ?? 0);
            if ($pages === null || $pages <= 0 || $seconds < TimeEntry::SPEED_MIN_SECONDS) {
                continue;
            }
            if (count($rates) >= self::SAMPLE_LIMIT * 5) {
                break;
            }
            $rates[] = $pages / ($seconds / 3600);
            if (count($rates) >= 200) {
                break;
            }
        }

        // Most recent N valid samples for the median.
        $recent = [];
        $count = 0;
        foreach ($entries as $entry) {
            $pages = $entry->pages_read !== null ? (float) $entry->pages_read : null;
            $seconds = (int) ($entry->duration_seconds ?? 0);
            if ($pages === null || $pages <= 0 || $seconds < TimeEntry::SPEED_MIN_SECONDS) {
                continue;
            }
            $recent[] = $pages / ($seconds / 3600);
            if (++$count >= self::SAMPLE_LIMIT) {
                break;
            }
        }

        $totalMinutes = (int) floor($totalSeconds / 60);

        if (count($recent) < self::MIN_SAMPLES || $totalMinutes < self::MIN_TOTAL_MINUTES) {
            return [
                'pages_per_hour' => null,
                'sessions_used' => count($recent),
                'total_sessions' => $entries->count(),
                'total_pages' => $totalPages,
                'total_minutes' => $totalMinutes,
                'reliable' => false,
                'reason' => 'insufficient_data',
            ];
        }

        sort($recent);
        $n = count($recent);
        $median = $n % 2 === 1
            ? $recent[intdiv($n, 2)]
            : ($recent[$n / 2 - 1] + $recent[$n / 2]) / 2;

        return [
            'pages_per_hour' => round($median, 1),
            'sessions_used' => $n,
            'total_sessions' => $entries->count(),
            'total_pages' => $totalPages,
            'total_minutes' => $totalMinutes,
            'reliable' => true,
            'reason' => null,
        ];
    }
}
