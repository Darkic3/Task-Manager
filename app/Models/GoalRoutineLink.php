<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoalRoutineLink extends Model
{
    use HasFactory;

    public const ROLES = ['wake', 'sleep', 'avoid', 'build', 'other'];

    /** Unified relation of a habit to its goal. */
    public const DIRECTION_FOR = 'for';
    public const DIRECTION_AGAINST = 'against';
    public const DIRECTION_WAKE = 'wake';
    public const DIRECTION_SLEEP = 'sleep';

    public const DIRECTIONS = [
        self::DIRECTION_FOR,
        self::DIRECTION_AGAINST,
        self::DIRECTION_WAKE,
        self::DIRECTION_SLEEP,
    ];

    /** direction → legacy role (kept for BC). */
    public const DIRECTION_ROLES = [
        self::DIRECTION_FOR => 'build',
        self::DIRECTION_AGAINST => 'avoid',
        self::DIRECTION_WAKE => 'wake',
        self::DIRECTION_SLEEP => 'sleep',
    ];

    protected $fillable = [
        'user_id',
        'goal_id',
        'routine_id',
        'role',
        'direction',
        'target_note',
        'target_time',
        'target_value',
        'sort_order',
    ];

    protected $casts = [
        'target_value' => 'float',
    ];

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function routine(): BelongsTo
    {
        // Routine is soft-deletable: trashed routines resolve here so the
        // link list can show "removed" instead of vanishing silently.
        return $this->belongsTo(Routine::class)->withTrashed();
    }
}
