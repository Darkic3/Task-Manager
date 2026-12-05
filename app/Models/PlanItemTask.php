<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanItemTask extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_DONE = 'done';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_SKIPPED = 'skipped';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_DONE,
        self::STATUS_PARTIAL,
        self::STATUS_SKIPPED,
    ];

    protected $fillable = [
        'user_id',
        'plan_item_id',
        'task_id',
        'planned_quantity',
        'quantity_unit',
        'planned_minutes',
        'status',
        'done_quantity',
        'sort_order',
    ];

    protected $casts = [
        'planned_quantity' => 'decimal:1',
        'done_quantity' => 'decimal:1',
    ];

    protected static function booted(): void
    {
        static::deleted(function (PlanItemTask $member) {
            $item = $member->item()->withCount(['members', 'timeEntries'])->first();
            if (! $item || ! $item->is_bundle) {
                return;
            }
            if ((int) ($item->members_count ?? 0) === 0 && (int) ($item->time_entries_count ?? 0) === 0) {
                $item->delete();
            }
        });
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PlanItem::class, 'plan_item_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
