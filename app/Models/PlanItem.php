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

    /**
     * Standalone execution state (independent of decision_status).
     * Task-linked items derive their display state from the task instead,
     * so the two can never contradict each other.
     */
    public const EXEC_NOT_STARTED = 'not_started';

    public const EXEC_IN_PROGRESS = 'in_progress';

    public const EXEC_PARTIAL = 'partial';

    public const EXEC_COMPLETED = 'completed';

    public const EXECUTIONS = [
        self::EXEC_NOT_STARTED,
        self::EXEC_IN_PROGRESS,
        self::EXEC_PARTIAL,
        self::EXEC_COMPLETED,
    ];

    protected $fillable = [
        'weekly_plan_id',
        'user_id',
        'task_id',
        'parent_task_id',
        'title',
        'date',
        'period',
        'start_time',
        'end_time',
        'day_zone_id',
        'workout_day_id',
        'is_bundle',
        'continued_from_id',
        'expected_minutes',
        'expected_quantity',
        'quantity_unit',
        'sort_order',
        'decision_status',
        'execution_status',
        'session_closed_at',
    ];

    protected $casts = [
        'date' => 'date',
        'expected_quantity' => 'decimal:2',
        'is_bundle' => 'boolean',
        'session_closed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // A plan item is either linked to a task, carries its own title,
        // or references a workout day. The legacy `period` string is kept
        // as a read fallback only (never written by the new zone flow).
        // Bundles link many tasks via plan_item_tasks: task_id/workout_day_id must be null + title required.
        static::saving(function (PlanItem $item) {
            if (! empty($item->is_bundle)) {
                if ($item->task_id !== null || $item->workout_day_id !== null) {
                    throw new \InvalidArgumentException('A bundle cannot link a single task or workout day.');
                }
                if (trim((string) $item->title) === '') {
                    throw new \InvalidArgumentException('A bundle requires a title.');
                }
            } elseif ($item->task_id === null && trim((string) $item->title) === '' && $item->workout_day_id === null) {
                throw new \InvalidArgumentException('A plan item requires either a task, a title, or a workout day.');
            }

            // The section a box stands for must belong to the plan owner.
            if ($item->parent_task_id !== null && $item->user_id !== null) {
                $owned = Task::where('id', $item->parent_task_id)
                    ->where('user_id', $item->user_id)
                    ->exists();
                if (! $owned) {
                    throw new \InvalidArgumentException('The parent task does not belong to the plan owner.');
                }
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

            // A workout day from another user (or another plan) is rejected.
            if ($item->workout_day_id !== null && $item->user_id !== null) {
                $owned = \App\Models\WorkoutDay::where('id', $item->workout_day_id)
                    ->whereHas('plan', fn ($q) => $q->where('user_id', $item->user_id))
                    ->exists();
                if (! $owned) {
                    throw new \InvalidArgumentException('The workout day does not belong to the plan owner.');
                }
            }

            if ($item->day_zone_id !== null && $item->user_id !== null) {
                $owned = DayZone::where('id', $item->day_zone_id)
                    ->where('user_id', $item->user_id)
                    ->exists();
                if (! $owned) {
                    throw new \InvalidArgumentException('The day zone does not belong to the plan owner.');
                }
            }
        });
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DayZone::class, 'day_zone_id');
    }

    public function workoutDay(): BelongsTo
    {
        return $this->belongsTo(\App\Models\WorkoutDay::class, 'workout_day_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(WeeklyPlan::class, 'weekly_plan_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** Section a study box stands for (never a member of the box). */
    public function parentTask(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_task_id');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(PlanMove::class)->orderBy('id');
    }

    /**
     * Actual time records linked to this allocation (newest last).
     */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /**
     * Actual quantity records linked to this allocation (newest last).
     */
    public function dayLogs(): HasMany
    {
        return $this->hasMany(DayLog::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(PlanItemTask::class, 'plan_item_id')->orderBy('sort_order')->orderBy('id');
    }

    public function continuedFrom(): BelongsTo
    {
        return $this->belongsTo(PlanItem::class, 'continued_from_id');
    }

    public function isBundle(): bool
    {
        return (bool) $this->is_bundle;
    }

    /**
     * Execution display state.
     *
     * Bundles derive from members (never persisted): running timer on the
     * item → in_progress; all members done → completed; any done/partial →
     * partial; else not_started. Task-linked items derive from the task.
     * Standalone items use persisted execution_status.
     *
     * @return array{key: string, label: string}
     */
    public function executionState(): array
    {
        if ($this->is_bundle) {
            if ($this->relationLoaded('timeEntries')) {
                $running = $this->timeEntries->firstWhere(fn ($e) => in_array($e->status, [\App\Models\TimeEntry::STATUS_RUNNING, \App\Models\TimeEntry::STATUS_PAUSED], true));
                if ($running) {
                    return ['key' => 'in_progress', 'label' => __('In progress')];
                }
            }
            if ($this->relationLoaded('members')) {
                $statuses = $this->members->pluck('status')->all();
                if ($statuses !== [] && collect($statuses)->every(fn ($s) => $s === PlanItemTask::STATUS_DONE)) {
                    return ['key' => 'completed', 'label' => __('Completed')];
                }
                if (collect($statuses)->contains(fn ($s) => in_array($s, [PlanItemTask::STATUS_DONE, PlanItemTask::STATUS_PARTIAL], true))) {
                    return ['key' => 'partial', 'label' => __('Partially done')];
                }

                return ['key' => 'not_started', 'label' => __('Not started')];
            }

            return match ($this->execution_status) {
                self::EXEC_IN_PROGRESS => ['key' => 'in_progress', 'label' => __('In progress')],
                self::EXEC_PARTIAL => ['key' => 'partial', 'label' => __('Partially done')],
                self::EXEC_COMPLETED => ['key' => 'completed', 'label' => __('Completed')],
                default => ['key' => 'not_started', 'label' => __('Not started')],
            };
        }
        if ($this->task) {
            return match ($this->task->status) {
                'completed' => ['key' => 'completed', 'label' => __('Completed')],
                'in_progress', 'in_review' => ['key' => 'in_progress', 'label' => __('In progress')],
                default => ['key' => 'not_started', 'label' => __('Not started')],
            };
        }

        return match ($this->execution_status) {
            self::EXEC_IN_PROGRESS => ['key' => 'in_progress', 'label' => __('In progress')],
            self::EXEC_PARTIAL => ['key' => 'partial', 'label' => __('Partially done')],
            self::EXEC_COMPLETED => ['key' => 'completed', 'label' => __('Completed')],
            default => ['key' => 'not_started', 'label' => __('Not started')],
        };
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
     * Needs-attention query: pending items whose planned date is in the past
     * and that still need a decision. Finished work never belongs here: an
     * item is resolved when its execution is completed or its task is done.
     */
    public function scopeUnresolved($query)
    {
        return $query->where('plan_items.decision_status', self::DECISION_PENDING)
            ->whereDate('plan_items.date', '<', today()->toDateString())
            ->where(function ($q) {
                $q->whereNull('plan_items.execution_status')
                    ->orWhere('plan_items.execution_status', '!=', self::EXEC_COMPLETED);
            })
            ->whereDoesntHave('task', fn ($task) => $task->where('status', 'completed'));
    }

    /**
     * Exclude workout blocks: training is never "overdue". Missed sessions
     * simply end (auto-cancelled with history); they never join the
     * needs-attention queue, whether performed or not. Covers real blocks
     * (workout_day_id) and pre-column legacy title shadows whose titles
     * match the user's active workout days.
     */
    public function scopeWithoutWorkouts($query, array $workoutTitles = [])
    {
        return $query->where(function ($q) use ($workoutTitles) {
            $q->whereNull('plan_items.workout_day_id');
            if (! empty($workoutTitles)) {
                $q->whereNotIn('plan_items.title', $workoutTitles);
            }
        });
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
