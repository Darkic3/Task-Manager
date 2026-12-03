<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoalWeekTarget extends Model
{
    use HasFactory;

    public const ORIGINS = ['manual', 'suggestion', 'edited_suggestion'];

    protected $fillable = [
        'user_id',
        'goal_id',
        'week_start',
        'levels',
        'rest_dates',
        'note',
        'origin',
    ];

    protected $casts = [
        'week_start' => 'date',
        'levels' => 'array',
        'rest_dates' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (GoalWeekTarget $t) {
            if ($t->week_start !== null) {
                $t->week_start = Goal::weekStartFor($t->week_start)->toDateString();
            }
            if ($t->goal_id !== null && $t->user_id !== null) {
                $owned = Goal::where('id', $t->goal_id)->where('user_id', $t->user_id)->exists();
                if (! $owned) {
                    throw new \InvalidArgumentException('The goal does not belong to the owner.');
                }
            }
        });
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('goal_week_targets.user_id', $userId);
    }
}
