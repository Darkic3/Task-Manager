<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimeEntryTaskShare extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'time_entry_id',
        'task_id',
        'seconds',
        'pages',
    ];

    protected $casts = [
        'pages' => 'decimal:1',
    ];

    public function entry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class, 'time_entry_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
