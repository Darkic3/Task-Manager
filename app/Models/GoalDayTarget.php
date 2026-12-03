<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoalDayTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'goal_id',
        'date',
        'project_id',
        'minutes',
        'blocks',
        'pages',
        'note',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
