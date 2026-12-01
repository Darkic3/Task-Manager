<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DayZoneOverride extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'day_zone_id',
        'date',
        'name',
        'start_time',
        'end_time',
        'is_hidden',
    ];

    protected $casts = [
        'date' => 'date',
        'is_hidden' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DayZone::class, 'day_zone_id');
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('day_zone_overrides.user_id', $userId);
    }
}
