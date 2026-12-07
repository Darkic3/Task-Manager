<?php

namespace App\Services\Study;

use App\Models\TimeEntry;
use App\Models\TimeEntryTaskShare;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * K3 single source for study samples per task.
 *
 * Golden rule: entry-level totals always come from TimeEntry exactly once;
 * shares only split an entry across member tasks. Bundle entries carry
 * task_id=null so they never appear in the direct source.
 *
 * Fixed query count: direct(1) + shares(1) + share parents(1).
 *
 * @return Collection<int, array{task_id:int,seconds:int,pages:float,started_at:Carbon,activity_type:?string,entry_id:int,is_study:bool}>
 */
final class StudySampleSource
{
    public static function forTasks(User $user, array $taskIds, ?Carbon $from = null, ?Carbon $to = null): Collection
    {
        $taskIds = array_values(array_unique(array_map('intval', $taskIds)));
        $out = collect();
        if ($taskIds === []) {
            return $out;
        }
        $uid = (int) $user->id;

        $direct = TimeEntry::where('user_id', $uid)
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->where('source', '!=', TimeEntry::SOURCE_ASSUMED)
            ->whereIn('task_id', $taskIds)
            ->when($from !== null, fn ($q) => $q->where('started_at', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('started_at', '<=', $to))
            ->get(['id', 'task_id', 'duration_seconds', 'pages_read', 'started_at', 'activity_type', 'is_study']);
        foreach ($direct as $e) {
            $out->push([
                'task_id' => (int) $e->task_id,
                'seconds' => (int) ($e->duration_seconds ?? 0),
                'pages' => $e->pages_read !== null ? max(0.0, (float) $e->pages_read) : 0.0,
                'started_at' => $e->started_at instanceof Carbon ? $e->started_at->copy() : Carbon::parse($e->started_at),
                'activity_type' => $e->activity_type,
                'entry_id' => (int) $e->id,
                'is_study' => (bool) $e->is_study,
            ]);
        }

        $shareRows = TimeEntryTaskShare::where('user_id', $uid)
            ->whereIn('task_id', $taskIds)
            ->whereHas('entry', fn ($q) => $q->where('status', TimeEntry::STATUS_STOPPED)
                ->where('source', '!=', TimeEntry::SOURCE_ASSUMED)
                ->when($from !== null, fn ($w) => $w->where('started_at', '>=', $from))
                ->when($to !== null, fn ($w) => $w->where('started_at', '<=', $to)))
            ->with(['entry:id,started_at,activity_type,is_study'])
            ->get(['id', 'task_id', 'seconds', 'pages', 'time_entry_id']);
        foreach ($shareRows as $s) {
            $parent = $s->entry;
            if (! $parent) {
                continue;
            }
            $out->push([
                'task_id' => (int) $s->task_id,
                'seconds' => (int) ($s->seconds ?? 0),
                'pages' => max(0.0, (float) ($s->pages ?? 0)),
                'started_at' => $parent->started_at instanceof Carbon ? $parent->started_at->copy() : Carbon::parse($parent->started_at),
                'activity_type' => $parent->activity_type,
                'entry_id' => (int) $s->time_entry_id,
                'is_study' => (bool) $parent->is_study,
            ]);
        }

        return $out->values();
    }
}
