<?php

namespace App\Services;

use App\Models\DayZone;
use App\Models\DayZoneOverride;
use App\Models\DayLog;
use App\Models\PlanItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * A1 day-zone foundation: user-owned time buckets + per-date overrides.
 * Legacy `period` strings are read-only fallback (zoneFor priority 3).
 */
class DayZoneService
{
    /**
     * Default clock ranges for the five config/routines.php buckets.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const DEFAULT_RANGES = [
        'morning' => ['06:00', '12:00'],
        'noon' => ['12:00', '15:00'],
        'afternoon' => ['15:00', '18:00'],
        'evening' => ['18:00', '21:00'],
        'night' => ['21:00', '23:59'],
    ];

    /**
     * Seed five zones from config when the user has none. Idempotent.
     *
     * @return Collection<int, DayZone>
     */
    public function ensureDefaults(User $user): Collection
    {
        $existing = DayZone::forUser($user->id)->count();
        if ($existing > 0) {
            return DayZone::forUser($user->id)->orderBy('sort_order')->orderBy('id')->get();
        }

        $periods = config('routines.periods', []);
        $order = 0;
        foreach ($periods as $key => $meta) {
            [$start, $end] = self::DEFAULT_RANGES[$key] ?? ['08:00', '09:00'];
            DayZone::create([
                'user_id' => $user->id,
                'name' => __($meta['label'] ?? $key),
                'kind' => DayZone::KIND_FOCUS,
                'color' => $meta['color'] ?? null,
                'icon' => $meta['icon'] ?? null,
                'start_time' => $start,
                'end_time' => $end,
                'weekdays' => null,
                'capacity_minutes' => null,
                'legacy_period' => $key,
                'sort_order' => $order++,
                'is_active' => true,
            ]);
        }

        return DayZone::forUser($user->id)->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * Active zones for a date, merged with that date's overrides.
     * Exactly two queries (zones + overrides), no N+1.
     *
     * @return array<int, array{zone: DayZone, name: string, start_time: ?string, end_time: ?string, is_hidden: bool}>
     */
    public function resolveForDate(User $user, Carbon $date): array
    {
        $dayKey = $date->copy()->startOfDay()->toDateString();
        $weekdayIndex = DayZone::weekdayIndexFor($date);

        $zones = DayZone::forUser($user->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $overrides = DayZoneOverride::forUser($user->id)
            ->whereDate('date', $dayKey)
            ->get()
            ->keyBy('day_zone_id');

        $resolved = [];
        foreach ($zones as $zone) {
            if (! $zone->applicableOn($date)) {
                continue;
            }
            /** @var DayZoneOverride|null $override */
            $override = $overrides->get($zone->id);
            if ($override && $override->is_hidden) {
                continue;
            }
            $resolved[] = [
                'zone' => $zone,
                'name' => $override?->name ?? $zone->name,
                'start_time' => $this->clock($override?->start_time ?? $zone->start_time),
                'end_time' => $this->clock($override?->end_time ?? $zone->end_time),
                'is_hidden' => false,
                'weekday' => $weekdayIndex,
            ];
        }

        usort($resolved, fn ($a, $b) => strcmp((string) $a['start_time'], (string) $b['start_time']));

        return array_values($resolved);
    }

    /**
     * Pick the matching zone for an item/log. Priority:
     * 1) start_time inside a zone 2) day_zone_id 3) legacy period 4) null.
     *
     * @param  array  $resolved  Rows from resolveForDate().
     */
    public function zoneFor(PlanItem|DayLog $model, array $resolved): ?DayZone
    {
        if (empty($resolved)) {
            return null;
        }
        $byId = [];
        foreach ($resolved as $row) {
            $byId[(int) $row['zone']->id] = $row['zone'];
        }

        // 1) Clock match wins over an explicit zone id.
        $clock = $this->clock($model->start_time ?? null);
        if ($clock !== null) {
            foreach ($resolved as $row) {
                if ($row['start_time'] !== null && $row['end_time'] !== null
                    && $clock >= $row['start_time'] && $clock < $row['end_time']) {
                    return $row['zone'];
                }
            }
        }

        // 2) Explicit assignment.
        if (! empty($model->day_zone_id) && isset($byId[(int) $model->day_zone_id])) {
            return $byId[(int) $model->day_zone_id];
        }

        // 3) Legacy period fallback (read-only; never written by the zone flow).
        $period = $model->period ?? null;
        if ($period !== null && $period !== '') {
            foreach ($resolved as $row) {
                if ($row['zone']->legacy_period === $period) {
                    return $row['zone'];
                }
            }
        }

        return null;
    }

    private function clock(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i');
        }
        $text = trim((string) $value);

        return strlen($text) >= 5 ? substr($text, 0, 5) : $text;
    }
}
