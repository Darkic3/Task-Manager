<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanMove extends Model
{
    use HasFactory;

    public const TYPE_MOVE = 'move';

    public const TYPE_CARRY = 'carry';

    public const TYPE_BACKLOG = 'backlog';

    public const TYPE_CANCEL = 'cancel';

    public const TYPES = [
        self::TYPE_MOVE,
        self::TYPE_CARRY,
        self::TYPE_BACKLOG,
        self::TYPE_CANCEL,
    ];

    protected $fillable = [
        'plan_item_id',
        'from_date',
        'to_date',
        'from_period',
        'to_period',
        'from_time',
        'to_time',
        'from_zone_id',
        'to_zone_id',
        'move_type',
        'reason',
    ];

    protected $casts = [
        'from_date' => 'date',
        'to_date' => 'date',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(PlanItem::class, 'plan_item_id');
    }

    public function fromZone(): BelongsTo
    {
        return $this->belongsTo(DayZone::class, 'from_zone_id');
    }

    public function toZone(): BelongsTo
    {
        return $this->belongsTo(DayZone::class, 'to_zone_id');
    }
}
