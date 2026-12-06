<?php

namespace App\Services\Plan;

use App\Models\TimeEntry;
use App\Models\User;
use Carbon\Carbon;

/**
 * P3: read-only "now / next" derived from a DayTimelineService::day() payload.
 *
 * - "now"  = running timer (with live elapsed) else a pending plan row whose
 *            clock contains the current time (today only).
 * - "next" = nearest pending row after now (clocked first, else the first
 *            pending row in timeline order).
 * - zone   = current zone name + remaining minutes + free capacity.
 *
 * No writes, no new queries except the single running-timer lookup.
 *
 * @return array{now:?array, next:?array, zone:?array, timer:?array}
 */
final class NowNextService
{
    public static function forDay(User $user, Carbon $day, array $timeline): array
    {
        $isToday = $day->copy()->startOfDay()->isSameDay(today()->startOfDay());
        $clock = $isToday ? now()->format('H:i') : null;

        $timer = TimeEntry::where('user_id', $user->id)
            ->whereIn('status', [TimeEntry::STATUS_RUNNING, TimeEntry::STATUS_PAUSED])
            ->with('task:id,title')
            ->latest('id')
            ->first(['id', 'status', 'started_at', 'task_id', 'plan_item_id', 'description']);

        $rows = collect($timeline['zones'] ?? [])
            ->flatMap(fn ($z) => $z['rows'] ?? [])
            ->merge($timeline['unzoned'] ?? [])
            ->filter(fn ($r) => ($r['source'] ?? null) === 'plan'
                && in_array($r['state'] ?? null, ['pending', 'in_progress', 'partial'], true))
            ->values();

        $now = null;
        $timerArr = null;
        if ($timer) {
            $timerArr = [
                'id' => (int) $timer->id,
                'status' => $timer->status,
                'elapsed' => (int) $timer->elapsedSeconds(),
                'title' => $timer->description ?: ($timer->task?->title),
                'plan_item_id' => $timer->plan_item_id,
            ];
            if ($timer->status === TimeEntry::STATUS_RUNNING) {
                $now = $timer->plan_item_id
                    ? $rows->firstWhere('plan_item_id', (int) $timer->plan_item_id)
                    : null;
                $now ??= [
                    'key' => 'te:'.$timer->id,
                    'source' => 'time',
                    'state' => 'in_progress',
                    'title' => $timerArr['title'] ?? __('Time entry'),
                    'start' => null, 'end' => null,
                    'plan_item_id' => $timer->plan_item_id,
                    'ids' => ['task_id' => $timer->task_id, 'time_entry_id' => (int) $timer->id],
                ];
            }
        }

        if ($now === null && $clock !== null) {
            $now = $rows->first(fn ($r) => ! empty($r['start']) && ! empty($r['end'])
                && $r['start'] <= $clock && $clock < $r['end']);
        }

        $next = null;
        $after = $rows->filter(fn ($r) => ($r['key'] ?? null) !== ($now['key'] ?? "\0"));
        if ($clock !== null) {
            $next = $after->filter(fn ($r) => ! empty($r['start']) && $r['start'] > $clock)
                ->sortBy(fn ($r) => $r['start'])->first();
        }
        $next ??= $after->first();

        $zone = null;
        if ($clock !== null) {
            foreach (($timeline['zones'] ?? []) as $z) {
                $zoneDef = $z['zone'] ?? [];
                $zs = $zoneDef['start_time'] ?? null;
                $ze = $zoneDef['end_time'] ?? null;
                if ($zs !== null && $ze !== null && $zs <= $clock && $clock < $ze) {
                    $zone = [
                        'name' => $zoneDef['name'] ?? null,
                        'remaining_minutes' => max(0, self::minutes($ze) - self::minutes($clock)),
                        'free_minutes' => max(0, (int) ($zoneDef['capacity_minutes'] ?? 0) - (int) ($z['planned_minutes'] ?? 0)),
                    ];
                    break;
                }
            }
        }

        return ['now' => $now, 'next' => $next, 'zone' => $zone, 'timer' => $timerArr];
    }

    private static function minutes(string $hm): int
    {
        return ((int) substr($hm, 0, 2)) * 60 + ((int) substr($hm, 3, 2));
    }
}
