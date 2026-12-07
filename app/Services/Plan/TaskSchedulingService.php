<?php

namespace App\Services\Plan;

use App\Models\DayZone;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\DayZoneService;
use App\Services\Measure\TaskEstimator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * S1′: single write point for task day-scheduling.
 *
 * Invariant: Task.due_date/time_period(/due_time) is the execution day;
 * PlanItem is its structured counterpart (one active single-task item per
 * task+date). Bundles (is_bundle) and workout blocks never move due_date.
 *
 * Loop guard: while the service writes a Task row, self::$syncing is true
 * so no observer/writer may re-enter the service.
 */
final class TaskSchedulingService
{
    public static bool $syncing = false;

    /**
     * Schedule a task onto a day (task ⇄ item written together).
     *
     * $opts keys: period (?string, presence matters), zoneId (?int),
     * start/end (?H:i), minutes (?int), quantity (?float), quantityUnit (?string),
     * dueTime (?H:i|null, presence matters), source (?string), reason (?string).
     */
    public static function schedule(User $user, Task $task, Carbon|string $date, array $opts = []): PlanItem
    {
        abort_if((int) $task->user_id !== (int) $user->id, 403);
        // G1: parents are no longer rejected — they become bundles (or the
        // single remaining leaf) via the unified add service. Leaves keep
        // the original single-write behaviour below.
        if (Task::where('parent_id', $task->id)->exists()) {
            $items = AddToPlanService::add(
                $user,
                [(int) $task->id],
                $date instanceof Carbon ? $date->toDateString() : (string) $date,
                $opts['zoneId'] ?? null,
                $opts['start'] ?? null,
                $opts['end'] ?? null,
                'auto',
                $opts['period'] ?? null
            );
            abort_if($items === [], 422, __('No open topics to bundle.'));

            return $items[0];
        }

        $day = $date instanceof Carbon ? $date->copy()->startOfDay() : Carbon::parse($date)->startOfDay();
        $dateKey = $day->toDateString();

        return DB::transaction(function () use ($user, $task, $day, $dateKey, $opts) {
            self::$syncing = true;
            try {
                $task->due_date = $dateKey;
                if (array_key_exists('period', $opts)) {
                    $task->time_period = $opts['period'];
                }
                if (array_key_exists('dueTime', $opts)) {
                    $task->due_time = $opts['dueTime'] !== null && $opts['dueTime'] !== ''
                        ? substr((string) $opts['dueTime'], 0, 5).':00'
                        : null;
                }
                $task->save();
            } finally {
                self::$syncing = false;
            }

            $item = self::activeItemFor($user->id, (int) $task->id, $dateKey);
            if ($item) {
                $update = [];
                if (array_key_exists('period', $opts)) {
                    $update['period'] = $opts['period'];
                }
                if (array_key_exists('zoneId', $opts)) {
                    $update['day_zone_id'] = $opts['zoneId'];
                }
                if (array_key_exists('start', $opts)) {
                    $update['start_time'] = $opts['start'];
                }
                if (array_key_exists('end', $opts)) {
                    $update['end_time'] = $opts['end'];
                }
                if (array_key_exists('minutes', $opts)) {
                    $update['expected_minutes'] = $opts['minutes'];
                }
                if (array_key_exists('quantity', $opts)) {
                    $update['expected_quantity'] = $opts['quantity'];
                    $update['quantity_unit'] = $opts['quantityUnit'] ?? $item->quantity_unit;
                }
                if ($update !== []) {
                    $item->update($update);
                }

                return $item->fresh();
            }

            return self::createItem($user, $task, $day, $opts);
        });
    }

    /**
     * Move a task to another day: schedule() + a PlanMove history row when
     * the item's date actually changes.
     */
    public static function reschedule(User $user, Task $task, Carbon|string $newDate, array $opts = []): PlanItem
    {
        abort_if((int) $task->user_id !== (int) $user->id, 403);

        $oldDate = $task->due_date ? Carbon::parse($task->due_date)->toDateString() : null;
        $oldPeriod = $task->time_period;

        // A pre-existing item on another date is the move source, if any.
        $before = self::activeItemFor($user->id, (int) $task->id, null);

        $item = self::schedule($user, $task, $newDate, $opts);
        $item->refresh();

        $fromDate = $before?->date?->toDateString() ?? $oldDate;
        if ($fromDate !== null && $fromDate !== $item->date->toDateString()) {
            $item->moves()->create([
                'from_date' => $fromDate,
                'to_date' => $item->date->toDateString(),
                'from_period' => $before?->period ?? $oldPeriod,
                'to_period' => $item->period,
                'from_time' => $before && $before->start_time ? substr((string) $before->start_time, 0, 5) : null,
                'to_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
                'from_zone_id' => $before?->day_zone_id,
                'to_zone_id' => $item->day_zone_id,
                'move_type' => PlanMove::TYPE_MOVE,
                'reason' => $opts['reason'] ?? 'reschedule',
            ]);
        }

        return $item->fresh();
    }

    /**
     * Unschedule: only due_date is nulled. Future pending items are NOT
     * backlogged — they are reported so the caller (or a later step) can decide.
     *
     * @return array{unlinked_future_items:int}
     */
    public static function clear(User $user, Task $task): array
    {
        abort_if((int) $task->user_id !== (int) $user->id, 403);

        self::$syncing = true;
        try {
            $task->due_date = null;
            $task->save();
        } finally {
            self::$syncing = false;
        }

        $count = PlanItem::forUser($user->id)
            ->where('task_id', $task->id)
            ->where('decision_status', PlanItem::DECISION_PENDING)
            ->whereDate('date', '>=', today()->toDateString())
            ->count();

        return ['unlinked_future_items' => (int) $count];
    }

    /**
     * Re-derive due_date from the nearest active single-task item
     * (today or future). Untouched when no active item remains.
     */
    public static function syncDueDateFromItems(User $user, Task $task): ?string
    {
        abort_if((int) $task->user_id !== (int) $user->id, 403);

        $item = self::activeItemsQuery($user->id, (int) $task->id)
            ->whereDate('date', '>=', today()->toDateString())
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->first();

        if (! $item) {
            return null;
        }

        self::$syncing = true;
        try {
            $task->due_date = $item->date->toDateString();
            $task->time_period = $item->period;
            $task->save();
        } finally {
            self::$syncing = false;
        }

        return $task->due_date->toDateString();
    }

    /**
     * Mirror an item onto its task (item → task direction).
     * No-ops for bundles, workout blocks, and task-less items.
     * Never creates PlanMove rows (history belongs to item-side flows).
     */
    public static function syncTaskFromItem(PlanItem $item): void
    {
        if (self::$syncing) {
            return;
        }
        if (empty($item->task_id) || ! empty($item->is_bundle) || ! empty($item->workout_day_id)) {
            return;
        }

        $task = Task::where('id', $item->task_id)->where('user_id', $item->user_id)->first();
        if (! $task) {
            return;
        }

        self::$syncing = true;
        try {
            $task->due_date = $item->date->toDateString();
            $task->time_period = $item->period;
            if ($item->start_time) {
                $task->due_time = substr((string) $item->start_time, 0, 5).':00';
            }
            if ($task->isDirty()) {
                $task->save();
            }
        } finally {
            self::$syncing = false;
        }
    }

    /**
     * Mirror a My-Day period move onto the active same-day item.
     * S1″: reorderTasks changes time_period; the item keeps period/zone
     * in sync. No item is created when none is active; no history rows.
     */
    public static function syncPeriod(User $user, Task $task, ?string $period): void
    {
        abort_if((int) $task->user_id !== (int) $user->id, 403);

        self::$syncing = true;
        try {
            $task->time_period = $period;
            $task->save();
        } finally {
            self::$syncing = false;
        }

        $dateKey = $task->due_date ? Carbon::parse($task->due_date)->toDateString() : null;
        if ($dateKey === null) {
            return;
        }
        $item = self::activeItemFor((int) $user->id, (int) $task->id, $dateKey);
        if (! $item) {
            return;
        }
        $zoneId = null;
        if ($period !== null && $period !== '') {
            $day = Carbon::parse($dateKey)->startOfDay();
            $resolved = app(DayZoneService::class)->resolveForDate($user, $day);
            foreach ($resolved as $row) {
                if (($row['zone']->legacy_period ?? null) === $period) {
                    $zoneId = $row['zone']->id;
                    break;
                }
            }
        }
        $item->update(['period' => $period, 'day_zone_id' => $zoneId]);
    }

    /**
     * Active single-task item for (task, date?) — excludes bundles,
     * workout blocks, cancelled and backlogged decisions.
     */
    public static function activeItemFor(int $userId, int $taskId, ?string $date): ?PlanItem
    {
        return self::activeItemsQuery($userId, $taskId)
            ->when($date !== null, fn ($q) => $q->whereDate('date', $date))
            ->orderBy('sort_order')->orderBy('id')
            ->first();
    }

    private static function activeItemsQuery(int $userId, int $taskId)
    {
        return PlanItem::forUser($userId)
            ->where('task_id', $taskId)
            ->whereNull('workout_day_id')
            ->where(function ($w) {
                $w->whereNull('is_bundle')->orWhere('is_bundle', false);
            })
            ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG]);
    }

    private static function createItem(User $user, Task $task, Carbon $day, array $opts): PlanItem
    {
        $dateKey = $day->toDateString();
        $weekStart = WeeklyPlan::weekStartFor($dateKey)->toDateString();
        $plan = WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => $weekStart],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );
        abort_unless($plan->contains($dateKey), 422, __('The date is outside the selected week.'));

        $zoneId = $opts['zoneId'] ?? null;
        $zone = null;
        if ($zoneId !== null) {
            $zone = DayZone::where('id', $zoneId)->where('user_id', $user->id)->first();
            abort_if(! $zone, 422, __('Invalid day zone.'));
        } elseif (! empty($opts['start'])) {
            $resolved = app(DayZoneService::class)->resolveForDate($user, $day);
            $probe = new PlanItem(['user_id' => $user->id, 'date' => $dateKey, 'start_time' => $opts['start']]);
            $zone = app(DayZoneService::class)->zoneFor($probe, $resolved);
        }

        $period = array_key_exists('period', $opts) ? $opts['period'] : null;
        if ($period === null && $zone) {
            $period = $zone->legacy_period;
        }

        $minutes = $opts['minutes'] ?? null;
        $quantity = $opts['quantity'] ?? null;
        $unit = $opts['quantityUnit'] ?? null;
        if ($minutes === null || $quantity === null || $unit === null) {
            try {
                $est = TaskEstimator::estimate($user, $task->fresh(), $quantity);
                $minutes ??= $est['minutes'];
                $quantity ??= $est['quantity'];
                $unit ??= $est['unit_label'];
            } catch (\Throwable $e) {
            }
        }

        return $plan->items()->create([
            'user_id' => $user->id,
            'task_id' => $task->id,
            'title' => null,
            'date' => $dateKey,
            'period' => $period,
            'start_time' => $opts['start'] ?? null,
            'end_time' => $opts['end'] ?? null,
            'day_zone_id' => $zone?->id,
            'workout_day_id' => null,
            'expected_minutes' => $minutes,
            'expected_quantity' => $quantity,
            'quantity_unit' => $unit,
            'sort_order' => self::nextSortOrder($plan->id, $dateKey, $period),
        ]);
    }

    private static function nextSortOrder(int $planId, string $date, ?string $period, ?int $exceptId = null): int
    {
        $query = PlanItem::where('weekly_plan_id', $planId)->whereDate('date', $date);
        if ($period === null) {
            $query->whereNull('period');
        } else {
            $query->where('period', $period);
        }
        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        return (int) ($query->max('sort_order') ?? -1) + 1;
    }
}
