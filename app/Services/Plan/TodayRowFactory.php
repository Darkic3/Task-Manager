<?php

namespace App\Services\Plan;

use App\Models\Routine;
use Carbon\Carbon;

/**
 * Maps the low-level timeline/routine payloads into TodayRow objects.
 *
 * Kept separate from TodayBoardService so the identity rules and the
 * capability lists can be unit tested without a database.
 */
class TodayRowFactory
{
    public function fromTimeline(array $raw, ?int $zoneId, int $sort, string $date, bool $inZone = true): TodayRow
    {
        $source = (string) ($raw['source'] ?? 'plan');
        $ids = (array) ($raw['ids'] ?? []);
        $isBundle = ! empty($raw['is_bundle']);
        $isWorkout = ! empty($ids['workout_day_id']);
        $kind = $this->kindFor($source, $isBundle, $isWorkout, ! empty($ids['task_id']));
        $routineId = $source === 'routine' ? $this->routineIdFromKey((string) ($raw['key'] ?? '')) : null;
        $start = $raw['start'] ?? null;
        $end = $raw['end'] ?? null;
        $planned = (int) ($raw['planned_minutes'] ?? 0);
        $actual = (int) ($raw['actual_minutes'] ?? 0);
        $pages = (float) ($raw['pages'] ?? 0);
        $quantity = $raw['quantity'] ?? null;
        $unit = $raw['quantity_unit'] ?? null;
        $workout = $raw['workout'] ?? null;
        $study = $raw['study_part'] ?? null;
        $origin = (string) ($raw['origin'] ?? 'planned');
        $moves = (int) ($raw['moves_count'] ?? 0);
        $goal = $raw['goal_class'] ?? null;
        $project = is_array($raw['project'] ?? null) ? $raw['project'] : null;
        $projectName = isset($project['name']) && trim((string) $project['name']) !== '' ? trim((string) $project['name']) : null;
        $projectColor = $projectName ? $this->projectColor($projectName) : null;

        $chips = [];
        if ($start && $end) {
            $chips[] = $this->chip($start.'–'.$end, 'time', numeric: true);
        } elseif ($start) {
            $chips[] = $this->chip($start, 'time', numeric: true);
        }
        if ($planned > 0) {
            $chips[] = $this->chip(__('Plan').' '.$this->hm($planned), 'plan', numeric: true);
        }
        if ($actual > 0) {
            $chips[] = $this->chip($this->hm($actual), 'actual', numeric: true);
        }
        if ($pages > 0) {
            $chips[] = $this->chip(app_num($pages).' '.__('pages'), 'info');
        }
        /* Skip the raw quantity chip when it only repeats the pages chip
           (same value, or a page unit that is already translated above). */
        $pageUnits = ['page', 'pages', 'p', 'صفحه', 'صفحات'];
        $quantityIsPages = $quantity !== null && $pages > 0
            && ((float) $quantity === (float) $pages
                || in_array(mb_strtolower(trim((string) $unit)), $pageUnits, true));
        if ($quantity !== null && ! $quantityIsPages) {
            $chips[] = $this->chip(app_num($quantity).($unit ? ' '.$unit : ''), 'info');
        }
        if ($workout) {
            $chips[] = $this->chip(
                app_num($workout['exercises'] ?? 0).' '.__('moves').' · '.app_num($workout['sets'] ?? 0).' '.__('sets'),
                'info'
            );
        }
        if ($study) {
            $text = __('Part :pos of :total', ['pos' => app_num($study['position'] ?? 0), 'total' => app_num($study['total'] ?? 0)]);
            if (($study['percent'] ?? null) !== null) {
                $text .= ' · '.app_num($study['percent']).'%';
            }
            $chips[] = $this->chip($text, 'info');
        }
        if ($isBundle) {
            $chips[] = $this->chip(
                app_num($raw['members_done'] ?? 0).'/'.app_num($raw['members_total'] ?? 0).' '.__('topics'),
                'bundle'
            );
        }
        if (! empty($raw['is_assumed'])) {
            $chips[] = $this->chip(__('Approximate'), 'warn');
        }
        if ($moves >= 3) {
            $chips[] = $this->chip(__('Moved :n times', ['n' => app_num($moves)]), 'muted');
        }
        if ($origin === 'unplanned') {
            $chips[] = $this->chip(__('Unplanned'), 'unplanned');
        }
        if (! empty($raw['is_failed'])) {
            $chips[] = $this->chip(__('Failed'), 'danger');
        }
        if (! empty($raw['is_ghost']) && $start && $end) {
            $chips[] = $this->chip(__('Slot').' '.$start.'–'.$end, 'warn', numeric: true);
        }
        if ($goal) {
            $chips[] = $this->chip(__($this->goalLabel((string) $goal)), 'goal-'.$goal);
        }

        $payload = [
            'date' => $date,
            'zone_id' => $zoneId,
            'task_id' => isset($ids['task_id']) ? (int) $ids['task_id'] : null,
            'plan_item_id' => isset($raw['plan_item_id']) ? (int) $raw['plan_item_id'] : null,
            'time_entry_id' => isset($ids['time_entry_id']) ? (int) $ids['time_entry_id'] : null,
            'daylog_id' => isset($ids['daylog_id']) ? (int) $ids['daylog_id'] : null,
            'project_id' => ! empty($raw['project']['id']) ? (int) $raw['project']['id'] : null,
            'goal_id' => ! empty($raw['goal']['id']) ? (int) $raw['goal']['id'] : null,
            'workout_day_id' => isset($ids['workout_day_id']) ? (int) $ids['workout_day_id'] : null,
            'session_id' => isset($ids['session_id']) ? (int) $ids['session_id'] : null,
            'routine_id' => $routineId,
            'time_entry_ids' => array_map('intval', (array) ($raw['time_entry_ids'] ?? [])),
            'single_entry' => $raw['single_entry'] ?? null,
        ];

        $meta = [
            'source' => $source,
            'origin' => $origin,
            'period' => $raw['period'] ?? null,
            'expected_minutes' => isset($raw['expected_minutes'])
                ? (int) $raw['expected_minutes']
                : ((int) ($raw['planned_minutes'] ?? 0) > 0 ? (int) $raw['planned_minutes'] : null),
            'expected_quantity' => $raw['expected_quantity'] ?? null,
            'quantity_unit' => $raw['quantity_unit'] ?? null,
            'project_id' => ! empty($project['id']) ? (int) $project['id'] : null,
            'project_name' => $projectName,
            'project_color' => $projectColor,
            'is_bundle' => $isBundle,
            'members' => $raw['members'] ?? [],
            'members_done' => (int) ($raw['members_done'] ?? 0),
            'members_total' => (int) ($raw['members_total'] ?? 0),
            'has_unrecorded' => (bool) ($raw['has_unrecorded'] ?? false),
            'moves_count' => $moves,
            'goal_class' => $goal,
            'block_override' => $raw['block_override'] ?? null,
            'is_ghost' => (bool) ($raw['is_ghost'] ?? false),
            'is_assumed' => (bool) ($raw['is_assumed'] ?? false),
            'actual_start' => $raw['actual_start'] ?? null,
            'actual_end' => $raw['actual_end'] ?? null,
            'parent_id' => $raw['parent_id'] ?? null,
            'parent_title' => $raw['parent_title'] ?? null,
            'study_part' => $study,
            'workout' => $workout,
            'is_failed' => (bool) ($raw['is_failed'] ?? false),
            'fail_note' => $raw['fail_note'] ?? null,
            'session' => $raw['session'] ?? null,
        ];

        return new TodayRow(
            key: $this->normalizeKey((string) ($raw['key'] ?? $kind.':'.$sort)),
            kind: $kind,
            title: (string) ($raw['title'] ?? ''),
            subtitle: $raw['subtitle'] ?? null,
            group: $inZone && $zoneId ? TodayRow::GROUP_ZONE.':'.$zoneId : TodayRow::GROUP_UNZONED,
            zoneId: $zoneId,
            period: $raw['period'] ?? null,
            start: $start,
            end: $end,
            sort: $sort,
            state: (string) ($raw['state'] ?? 'pending'),
            chips: $chips,
            actions: $this->actionsFor($kind, $raw, $ids, $isBundle, $isWorkout),
            payload: $payload,
            meta: $meta,
        );
    }

    public function fromRoutine(Routine $routine, Carbon $day, int $sort): TodayRow
    {
        $record = $routine->completionRecord($day);
        $isDone = $record !== null && ($record->status ?? 'done') === 'done';
        $isSkipped = $record !== null && $record->status === 'skipped';
        $isAvoid = $routine->isAvoid();
        $violated = $isAvoid && ! empty($routine->avoidDayViolated);
        $active = $routine->activeStepSchedule ?? null;
        $start = $this->clock($routine->start_time ?? null);
        $end = $this->clock($routine->end_time ?? null);
        $state = $violated ? 'violated' : ($isDone ? 'completed' : ($isSkipped ? 'skipped' : 'pending'));

        $chips = [];
        if ($active) {
            $chips[] = $this->chip(
                $active['period_label'] ? __($active['period_label']) : (string) ($active['time_label'] ?? ''),
                'period',
                icon: $active['period_icon'] ?? null,
                color: $active['period_color'] ?? null
            );
        } elseif ($routine->time_period) {
            $chips[] = $this->chip($routine->periodLabel(), 'period', icon: $routine->periodIcon(), color: $routine->periodColor());
        } else {
            $chips[] = $this->chip($routine->recurrenceLabel(), 'period');
        }
        if ($start && $end) {
            $chips[] = $this->chip($start.'–'.$end, 'time', numeric: true);
        } elseif ($routine->timeLabel()) {
            $chips[] = $this->chip($routine->timeLabel(), 'time');
        }
        if ($isAvoid) {
            $chips[] = $this->chip($violated ? __('Slip logged') : __('Clean so far'), $violated ? 'danger' : 'success');
        }
        if (! empty($routine->ringStreak)) {
            $chips[] = $this->chip(($isAvoid ? '🛡️' : '🔥').app_num($routine->ringStreak), 'streak');
        }
        $steps = $routine->ringSteps ?? [];
        if (count($steps)) {
            $stepsDone = collect($steps)->where('completed', true)->count();
            $chips[] = $this->chip(app_num($stepsDone).'/'.app_num(count($steps)), 'steps');
        }

        $trackMode = $routine->tracking_mode ?? 'none';
        $logValues = $routine->logValues ?? [];
        $canPostpone = in_array($routine->frequency, ['every_n_days', 'weekly'], true);

        $actions = ['toggle', 'routine_log', 'routine_slip', 'open'];
        if (! $isAvoid || $isSkipped) {
            $actions[] = 'routine_skip';
        }
        if ($canPostpone) {
            $actions[] = 'routine_postpone';
        }

        return new TodayRow(
            key: 'routine:'.$routine->id,
            kind: TodayRow::KIND_ROUTINE,
            title: (string) $routine->title,
            subtitle: null,
            group: TodayRow::GROUP_ROUTINES,
            zoneId: null,
            period: $active['time_period'] ?? $routine->time_period,
            start: $start,
            end: $end,
            sort: $sort,
            state: $state,
            chips: $chips,
            actions: $actions,
            payload: [
                'date' => $day->toDateString(),
                'routine_id' => (int) $routine->id,
                'zone_id' => null,
                'tracking_mode' => $trackMode,
                'is_avoid' => $isAvoid,
                'frequency' => $routine->frequency,
                'can_postpone' => $canPostpone,
                'log_values' => $logValues,
            ],
            meta: [
                'source' => 'routine',
                'origin' => 'planned',
                'streak' => $routine->ringStreak ?? null,
                'rate' => $routine->ringRate ?? null,
                'last7' => $routine->ringLast7 ?? null,
                'steps' => $steps,
                'avoid_qty' => (int) ($routine->avoidDayQty ?? 0),
                'completed' => $isDone,
                'skipped' => $isSkipped,
                'is_avoid' => $isAvoid,
                'log_values' => $logValues,
                'has_details' => count($steps) > 0 || $trackMode !== 'none',
            ],
        );
    }

    /**
     * Fold the full routine payload into the read-only timeline routine row.
     * Identity, zone and clock stay with the timeline row.
     */
    public function mergeRoutine(TodayRow $existing, TodayRow $routine): void
    {
        $existing->title = $routine->title;
        $existing->state = $routine->state;
        $existing->period = $routine->period ?: $existing->period;
        $existing->actions = array_values(array_unique(array_merge($existing->actions, $routine->actions)));
        $existing->meta = array_merge($existing->meta, $routine->meta);
        $existing->payload = array_merge($existing->payload, array_filter(
            $routine->payload,
            fn ($value) => $value !== null
        ));

        $seen = array_map(fn (array $chip) => $chip['text'], $existing->chips);
        foreach ($routine->chips as $chip) {
            if (! in_array($chip['text'], $seen, true)) {
                $existing->chips[] = $chip;
                $seen[] = $chip['text'];
            }
        }
    }

    private function kindFor(string $source, bool $isBundle, bool $isWorkout, bool $hasTask): string
    {
        return match ($source) {
            'routine' => TodayRow::KIND_ROUTINE,
            'task' => TodayRow::KIND_TASK,
            'time' => TodayRow::KIND_TIME,
            'daylog' => TodayRow::KIND_DAYLOG,
            'workout' => TodayRow::KIND_WORKOUT,
            default => $isBundle
                ? TodayRow::KIND_BUNDLE
                : ($isWorkout ? TodayRow::KIND_WORKOUT : ($hasTask ? TodayRow::KIND_PLAN : TodayRow::KIND_STANDALONE)),
        };
    }

    private function actionsFor(string $kind, array $raw, array $ids, bool $isBundle, bool $isWorkout): array
    {
        $state = (string) ($raw['state'] ?? 'pending');
        $open = in_array($state, ['pending', 'in_progress', 'partial'], true);
        $actions = [];

        if ($kind === TodayRow::KIND_TASK) {
            $actions = ['toggle', 'timer', 'focus', 'study', 'postpone', 'clear_day', 'open', 'rename', 'estimate', 'assign_zone', 'destroy'];
            $actions[] = ! empty($raw['is_failed']) ? 'unfail' : 'fail';

            return $actions;
        }
        if ($kind === TodayRow::KIND_ROUTINE) {
            return ['toggle', 'routine_log', 'routine_skip', 'routine_slip', 'open'];
        }
        if ($kind === TodayRow::KIND_TIME) {
            if (! empty($raw['single_entry']) || ! empty($ids['time_entry_id'])) {
                $actions[] = 'block';
            }

            return array_merge($actions, ['open']);
        }
        if ($kind === TodayRow::KIND_DAYLOG) {
            return ['goal_class', 'daylog_move', 'daylog_link', 'daylog_destroy', 'open'];
        }

        if (! empty($raw['single_entry'])) {
            $actions[] = 'block';
        }
        if ($isBundle) {
            $actions[] = 'bundle_members';
            $actions[] = 'bundle_finish';
        } elseif ($isWorkout) {
            $actions[] = 'workout_start';
        } elseif ($open) {
            $actions[] = 'timer';
            $actions[] = 'complete';
        }
        $actions[] = 'edit_actuals';
        if ($open) {
            $actions[] = 'set_time';
            $actions[] = 'carry';
            $actions[] = 'skip';
        }
        if (! empty($ids['task_id'])) {
            $actions[] = 'replace';
            $actions[] = 'destroy';
        }

        return $actions;
    }

    private function projectColor(string $name): string
    {
        $colors = ['#6366f1', '#8b5cf6', '#06b6d4', '#10b981', '#f59e0b', '#ef4444', '#ec4899'];

        return $colors[strlen($name) % count($colors)];
    }

    private function chip(string $text, string $tone = 'muted', bool $numeric = false, ?string $icon = null, ?string $color = null): array
    {
        $chip = ['text' => $text, 'tone' => $tone];
        if ($numeric) {
            $chip['numeric'] = true;
        }
        if ($icon) {
            $chip['icon'] = $icon;
        }
        if ($color) {
            $chip['color'] = $color;
        }

        return $chip;
    }

    private function hm(int $minutes): string
    {
        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function clock(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i');
        }

        return substr((string) $value, 0, 5);
    }

    private function goalLabel(string $goal): string
    {
        return match ($goal) {
            'aligned' => 'On track',
            'neutral' => 'Neutral',
            'leak' => 'Off track',
            default => ucfirst($goal),
        };
    }

    private function routineIdFromKey(string $key): ?int
    {
        return preg_match('/^rt:(\d+)$/', $key, $m) ? (int) $m[1] : null;
    }

    private function normalizeKey(string $key): string
    {
        [$prefix, $id] = array_pad(explode(':', $key, 2), 2, null);
        $map = ['te' => 'time', 'dl' => 'daylog', 'ws' => 'workout', 'rt' => 'routine'];

        return isset($map[$prefix]) ? $map[$prefix].':'.$id : $key;
    }
}
