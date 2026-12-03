<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoalRoutineLink extends Model
{
    use HasFactory;

    public const ROLES = ['wake', 'sleep', 'avoid', 'build', 'other'];

    protected $fillable = [
        'user_id',
        'goal_id',
        'routine_id',
        'role',
        'target_note',
        'sort_order',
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
