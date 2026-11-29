<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WeeklyPlan extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_ACTIVE, self::STATUS_COMPLETED];

    /**
     * Application calendar convention: weeks start on Saturday.
     * (Planner weekView + time reports both use startOfWeek(SATURDAY).)
     */
    public const WEEK_START_DAY = Carbon::SATURDAY;

    protected $fillable = [
        'user_id',
        'week_start',
        'status',
    ];

    protected $casts = [
        'week_start' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expectations(): HasMany
    {
        return $this->hasMany(WeeklyExpectation::class)->orderBy('sort_order')->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PlanItem::class);
    }

    /**
     * Saturday-normalized week start for any date.
     */
    public static function weekStartFor($date): Carbon
    {
        $day = $date instanceof Carbon ? $date->copy()->startOfDay() : Carbon::parse($date)->startOfDay();

        return $day->startOfWeek(self::WEEK_START_DAY)->startOfDay();
    }

    /**
     * Last day of the week (Friday, since weeks start on Saturday).
     */
    public function weekEnd(): Carbon
    {
        return $this->week_start->copy()->startOfDay()->addDays(6);
    }

    public function contains($date): bool
    {
        $key = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        return $key >= $this->week_start->toDateString()
            && $key <= $this->weekEnd()->toDateString();
    }

    /**
     * Unresolved items: still pending while their planned date is in the past.
     * They stay stored until the user decides (never auto-moved or deleted).
     */
    public function unresolvedItems(): HasMany
    {
        return $this->hasMany(PlanItem::class)->unresolved();
    }
}
