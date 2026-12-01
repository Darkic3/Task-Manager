<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DayZone extends Model
{
    use HasFactory;

    public const KIND_FOCUS = 'focus';

    public const KIND_FIXED = 'fixed';

    public const KIND_FREE = 'free';

    public const KINDS = [self::KIND_FOCUS, self::KIND_FIXED, self::KIND_FREE];

    protected $fillable = [
        'user_id',
        'name',
        'kind',
        'color',
        'icon',
        'start_time',
        'end_time',
        'weekdays',
        'capacity_minutes',
        'legacy_period',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'weekdays' => 'array',
        'capacity_minutes' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function overrides(): HasMany
    {
        return $this->hasMany(DayZoneOverride::class);
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('day_zones.user_id', $userId);
    }

    /**
     * Active zones only. Weekday index: 0=Saturday .. 6=Friday
     * (matches WeeklyPlan Saturday start).
     */
    public function activeOnWeekday(int $weekdayIndex): bool
    {
        if (! $this->is_active) {
            return false;
        }
        if ($this->weekdays === null) {
            return true;
        }

        return in_array($weekdayIndex, array_map('intval', (array) $this->weekdays), true);
    }

    /**
     * Whether this zone definition covers the given date (ignores overrides).
     */
    public function applicableOn(Carbon $date): bool
    {
        // Carbon: dayOfWeek 0=Sunday..6=Saturday. Map to 0=Saturday..6=Friday.
        $weekdayIndex = ($date->copy()->startOfDay()->dayOfWeek + 1) % 7;

        return $this->activeOnWeekday($weekdayIndex);
    }

    public static function weekdayIndexFor(Carbon $date): int
    {
        return ($date->copy()->startOfDay()->dayOfWeek + 1) % 7;
    }
}
