<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanItem extends Model
{
    use HasFactory;

    public const DECISION_PENDING = 'pending';

    public const DECISION_CARRIED = 'carried';

    public const DECISION_BACKLOG = 'backlog';

    public const DECISION_CANCELLED = 'cancelled';

    public const DECISIONS = [
        self::DECISION_PENDING,
        self::DECISION_CARRIED,
        self::DECISION_BACKLOG,
        self::DECISION_CANCELLED,
    ];

    protected $fillable = [
        'weekly_plan_id',
        'user_id',
        'task_id',
        'title',
        'date',
        'period',
        'expected_minutes',
        'expected_quantity',
        'quantity_unit',
        'sort_order',
        'decision_status',
    ];

    protected $casts = [
        'date' => 'date',
        'expected_quantity' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        // A plan item is either linked to a task or carries its own title.
        // This guard lives in the model (not a DB CHECK) to match the
        // existing codebase convention of validating in PHP, and to stay
        // compatible with older MySQL versions that ignore CHECK constraints.
        static::saving(function (PlanItem $item) {
            if ($item->task_id === null && trim((string) $item->title) === '') {
                throw new \InvalidArgumentException('A plan item requires either a task or a title.');
            }

            // A task from another user can never be allocated here.
            if ($item->task_id !== null && $item->user_id !== null) {
                $owned = Task::where('id', $item->task_id)
                    ->where('user_id', $item->user_id)
                    ->exists();
                if (! $owned) {
                    throw new \InvalidArgumentException('The task does not belong to the plan owner.');
                }
            }
        });
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(WeeklyPlan::class, 'weekly_plan_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function moves(): HasMany
    {
        return $this->hasMany(PlanMove::class)->orderBy('id');
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('plan_items.user_id', $userId);
    }

    public function scopePending($query)
    {
        return $query->where('plan_items.decision_status', self::DECISION_PENDING);
    }

    /**
     * Needs-attention query: pending items whose planned date is in the past.
     * Pending items are never auto-moved, so they stay retrievable here
     * indefinitely until the user decides (carry / backlog / cancel).
     */
    public function scopeUnresolved($query)
    {
        return $query->where('plan_items.decision_status', self::DECISION_PENDING)
            ->whereDate('plan_items.date', '<', today()->toDateString());
    }

    public function scopeForDateRange($query, $from, $to)
    {
        return $query->whereBetween('plan_items.date', [
            $from instanceof Carbon ? $from->toDateString() : Carbon::parse($from)->toDateString(),
            $to instanceof Carbon ? $to->toDateString() : Carbon::parse($to)->toDateString(),
        ]);
    }

    public function isPending(): bool
    {
        return $this->decision_status === self::DECISION_PENDING;
    }

    public function isUnresolved(): bool
    {
        return $this->isPending()
            && $this->date !== null
            && $this->date->toDateString() < today()->toDateString();
    }
}
