<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoalReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'goal_id',
        'week_start',
        'what_worked',
        'what_didnt',
        'next_focus',
        'suggestion_snapshot',
    ];

    protected $casts = [
        'week_start' => 'date',
        'suggestion_snapshot' => 'array',
    ];

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }
}
