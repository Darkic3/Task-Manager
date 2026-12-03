<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoalWeekProjectTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'goal_id',
        'week_start',
        'project_id',
        'levels',
    ];

    protected $casts = [
        'week_start' => 'date',
        'levels' => 'array',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $t) {
            if ($t->week_start !== null) {
                $t->week_start = Goal::weekStartFor($t->week_start)->toDateString();
            }
        });
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
