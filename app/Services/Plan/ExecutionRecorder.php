<?php

namespace App\Services\Plan;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Measure\ProjectMeasureResolver;
use App\Services\Measure\TaskEstimator;

/**
 * H3: recording actual work on completion is never optional and never asks
 * the user. Priority: measured timer > existing record > assumed (planned)
 * record. Assumed records carry source=assumed so speed statistics can
 * exclude them while goal/report consumers keep counting them.
 */
final class ExecutionRecorder
{
    /**
     * Ensure a stopped TimeEntry exists for a completed item.
     * Returns the entry to show in the toast, or null when no planned
     * duration exists at all (status-only completion, no fake record).
     */
    public static function recordCompletion(User $user, PlanItem $item, ?Task $task = null): ?TimeEntry
    {
        if (! empty($item->is_bundle) || ! empty($item->workout_day_id)) {
            return null; // bundles are recorded by BundleSessionService
        }
        if ($item->date && $item->date->toDateString() > today()->toDateString()) {
            return null; // actuals never land on future allocations
        }

        $task ??= $item->task;

        // 1) An existing stopped record for this item wins (timer, manual or
        //    a previous assumed record) — never create a second one.
        $existing = TimeEntry::where('user_id', $user->id)
            ->where('plan_item_id', $item->id)
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->orderByDesc('id')
            ->first();
        if ($existing) {
            return $existing;
        }

        // 2) A live timer for this item (or this task) is measured data:
        //    stop it and tag it source=timer.
        $active = TimeEntry::where('user_id', $user->id)
            ->whereIn('status', [TimeEntry::STATUS_RUNNING, TimeEntry::STATUS_PAUSED])
            ->where(function ($w) use ($item, $task) {
                $w->where('plan_item_id', $item->id);
                if ($task) {
                    $w->orWhere(function ($w2) use ($task) {
                        $w2->where('task_id', $task->id)->whereNull('plan_item_id');
                    });
                }
            })
            ->orderByDesc('id')
            ->get();
        if ($active->isNotEmpty()) {
            foreach ($active as $entry) {
                $entry->stop();
                $entry->update(['source' => TimeEntry::SOURCE_TIMER, 'plan_item_id' => $item->id]);
            }

            return $active->first()->fresh();
        }

        // 3) A stopped timer record for the task on the item's date (e.g.
        //    started from the planner grid) is adopted instead of doubled.
        if ($task) {
            $adopted = TimeEntry::where('user_id', $user->id)
                ->where('task_id', $task->id)
                ->whereNull('plan_item_id')
                ->where('status', TimeEntry::STATUS_STOPPED)
                ->whereDate('started_at', $item->date->toDateString())
                ->where('duration_seconds', '>', 0)
                ->orderByDesc('id')
                ->first();
            if ($adopted) {
                $adopted->update(['plan_item_id' => $item->id, 'source' => TimeEntry::SOURCE_TIMER]);

                return $adopted->fresh();
            }
        }

        // 4) No measured data: record the planned duration as assumed.
        $minutes = (int) ($item->expected_minutes ?? 0) ?: null;
        $est = null;
        if ($minutes === null && $task) {
            try {
                $est = TaskEstimator::estimate($user, $task->fresh(), $item->expected_quantity);
            } catch (\Throwable $e) {
                $est = null;
            }
            $minutes = isset($est['minutes']) && (int) $est['minutes'] > 0 ? (int) $est['minutes'] : null;
        }
        if ($minutes === null || $minutes <= 0) {
            return null; // no plan estimate at all: status only, no fake record
        }

        $isStudy = $task ? self::isStudyProjectTask($user, $task) : false;
        $pages = null;
        if ($isStudy && $task) {
            $qty = $item->expected_quantity !== null ? (float) $item->expected_quantity : ($est['quantity'] ?? null);
            $unit = (string) ($item->quantity_unit ?? $est['unit_label'] ?? '');
            $kind = null;
            try {
                $kind = ProjectMeasureResolver::forTask($task)['kind'] ?? null;
            } catch (\Throwable $e) {
                $kind = null;
            }
            $isReading = $kind === 'reading' || str_contains($unit, 'page') || str_contains($unit, 'صفحه');
            if ($isReading && $qty !== null && (float) $qty > 0) {
                $pages = round((float) $qty, 1);
            }
        }

        $end = now();

        return TimeEntry::create([
            'user_id' => $user->id,
            'project_id' => $task?->project_id,
            'task_id' => $item->task_id,
            'plan_item_id' => $item->id,
            'started_at' => $end->copy()->subMinutes($minutes),
            'ended_at' => $end,
            'duration_seconds' => $minutes * 60,
            'status' => TimeEntry::STATUS_STOPPED,
            'description' => $task ? null : $item->title,
            'is_study' => $isStudy,
            'pages_read' => $pages,
            'source' => TimeEntry::SOURCE_ASSUMED,
        ]);
    }

    /** API payload for the post-completion toast + edit sheet. */
    public static function payload(?TimeEntry $entry): ?array
    {
        if (! $entry) {
            return null;
        }
        $minutes = (int) round(((int) ($entry->duration_seconds ?? 0)) / 60);
        $pages = $entry->pages_read !== null ? (float) $entry->pages_read : null;

        return [
            'id' => (int) $entry->id,
            'source' => $entry->source ?? TimeEntry::SOURCE_TIMER,
            'duration_minutes' => $minutes,
            'pages' => $pages,
            'summary' => self::summaryText($minutes, $pages),
        ];
    }

    public static function summaryText(int $minutes, ?float $pages): string
    {
        $text = app_num($minutes).' '.__('min');
        if ($pages !== null && $pages > 0) {
            $text .= ' · '.app_num(rtrim(rtrim(number_format($pages, 1, '.', ''), '0'), '.')).' '.__('pages');
        }

        return $text.' '.__('recorded');
    }

    private static function isStudyProjectTask(User $user, Task $task): bool
    {
        if (! $task->project_id) {
            return false;
        }

        return in_array((int) $task->project_id, \App\Models\Goal::studyProjectIdsForUser((int) $user->id), true);
    }
}
