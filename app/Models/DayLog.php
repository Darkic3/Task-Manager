<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DayLog extends Model
{
    use HasFactory;

    public const KIND_ACTIVITY = 'activity';
    public const KIND_JOURNAL = 'journal';

    public const UNITS = ['minute', 'hour', 'page', 'verse', 'count', 'km'];

    public const GOAL_ALIGNED = 'aligned';

    public const GOAL_NEUTRAL = 'neutral';

    public const GOAL_LEAK = 'leak';

    public const GOAL_CLASSES = [self::GOAL_ALIGNED, self::GOAL_NEUTRAL, self::GOAL_LEAK];

    protected $fillable = [
        'user_id',
        'date',
        'kind',
        'title',
        'note',
        'period',
        'duration_seconds',
        'amount',
        'amount_unit',
        'start_time',
        'end_time',
        'logged_at',
        'mood',
        'mood_picked',
        'is_quit',
        'time_entry_id',
        'plan_item_id',
        'project_id',
        'goal_id',
        'law_id',
        'law_direction',
        'goal_class',
    ];

    protected $casts = [
        'date' => 'date',
        'duration_seconds' => 'integer',
        'amount' => 'decimal:2',
        'mood' => 'integer',
        'mood_picked' => 'boolean',
        'is_quit' => 'boolean',
        'law_direction' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function law()
    {
        return $this->belongsTo(Law::class);
    }

    /**
     * The manual XP event this entry scored (if linked to a law).
     */
    public function lawEvent()
    {
        return $this->morphOne(LawEvent::class, 'linkable');
    }

    public function timeEntry()
    {
        return $this->belongsTo(TimeEntry::class);
    }

    /**
     * The allocation these actuals were recorded for, if any.
     */
    public function planItem()
    {
        return $this->belongsTo(PlanItem::class);
    }

    /** Project this activity is attributed to (optional). */
    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    /** Goal this activity is attributed to (optional). */
    public function goal()
    {
        return $this->belongsTo(Goal::class);
    }

    /**
     * Normalized title used for grouping repeats (case-insensitive, trimmed).
     */
    public static function normalizedTitle(?string $title): string
    {
        return mb_strtolower(trim((string) $title));
    }

    /**
     * Display mode derived from the stored fields (mirrors the planner UI).
     */
    public function mode(): string
    {
        if ($this->start_time && $this->end_time) {
            return 'range';
        }
        if ($this->duration_seconds || $this->amount !== null) {
            return 'duration';
        }
        if ($this->period) {
            return 'period';
        }

        return 'none';
    }

    public function toClientArray(): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date?->toDateString(),
            'kind' => $this->kind,
            'title' => $this->title,
            'note' => $this->note,
            'period' => $this->period,
            'mode' => $this->mode(),
            'duration_seconds' => $this->duration_seconds,
            'amount' => $this->amount !== null ? (float) $this->amount : null,
            'amount_unit' => $this->amount_unit,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'logged_at' => $this->logged_at,
            'mood' => $this->mood,
            'mood_picked' => (bool) $this->mood_picked,
            'is_quit' => (bool) $this->is_quit,
            'time_entry_id' => $this->time_entry_id,
            'project_id' => $this->project_id !== null ? (int) $this->project_id : null,
            'goal_id' => $this->goal_id !== null ? (int) $this->goal_id : null,
            'law_id' => $this->law_id,
            'law_direction' => $this->law_direction !== null ? (int) $this->law_direction : null,
            'law' => $this->relationLoaded('law') && $this->law ? [
                'id' => $this->law->id,
                'title' => $this->law->title,
                'coefficient' => (int) $this->law->coefficient,
                'color' => $this->law->color,
                'icon' => $this->law->icon,
            ] : null,
            'law_xp' => $this->relationLoaded('lawEvent') && $this->lawEvent
                ? (int) $this->lawEvent->xp_delta
                : null,
        ];
    }
}
