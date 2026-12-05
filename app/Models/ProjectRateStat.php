<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectRateStat extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'project_id',
        'user_id',
        'sample_count',
        'units_sum',
        'seconds_sum',
        'last_suggested_count',
        'is_stale',
        'updated_at',
    ];

    protected $casts = [
        'is_stale' => 'boolean',
        'updated_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
