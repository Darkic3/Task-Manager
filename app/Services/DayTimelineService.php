<?php

namespace App\Services;

use App\Models\DayLog;
use App\Models\DayZone;
use App\Models\DayZoneOverride;
use App\Models\PlanItem;
use App\Models\Routine;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WorkoutExerciseLog;
use App\Models\WorkoutSession;
use App\Models\WorkoutSetLog;
use App\Services\Measure\TaskEstimator;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * A2 read-only day/week timeline.
 *
 * Single source for A3/A6: one structured shape per day, built with a
 * fixed number of queries (eager loads + group-by, never queries in loops).
 * The legacy `period` string is only a zone fallback inside DayZoneService.
 */
class DayTimelineService
{
    public function __construct(private readonly DayZoneService $zones) {}

    /**
     * Structured timeline for one date.
     *
     * @param  array{ gaps?: bool }  $opts
     */
    public function day(User $user, Carbon $date, array $opts = []): array
    {
        $day = $date->copy()->startOfDay();
        $bundle = $this->fetchRange($user, $day, $day->copy()->endOfDay());

        return $this->buildDay($user, $day, $bundle, $opts);
    }

    /**
     * Same shape for 7 days (Saturday..Friday) from ONE fetch round,
     * not 7 × day(). Query count stays flat regardless of day count.
     *
     * @return array{week_start: string, days: array<string, array>}
     */
    public function week(User $user, Carbon $weekStart): array
    {
        $start = $weekStart->copy()->startOfDay();
        $end = $start->copy()->addDays(6)->endOfDay();
        $bundle = $this->fetchRange($user, $start, $end);

        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $start->copy()->addDays($i);
            $days[$day->toDateString()] = $this->buildDay($user, $day, $bundle, []);
        }

        return ['week_start' => $start->toDateString(), 'days' => $days];
    }

    // ── Fetch (fixed query count per range) ──────────────────────────

    /**
     * @return array{items: Collection, entries: Collection, logs: Collection, sessions: Collection, routines: Collection, zones: Collection, overrides: Collection, pending: int}
     */
    private function fetchRange(User $user, Carbon $from, Carbon $to): array
    {
        $fromKey = $from->copy()->startOfDay()->toDateString();
        $toKey = $to->copy()->startOfDay()->toDateString();

        $items = PlanItem::forUser($user->id)
            ->whereBetween('plan_items.date', [$fromKey, $toKey])
            ->with(['task:id,user_id,project_id,title,status,parent_id', 'task.parent:id,title', 'task.project:id,name', 'timeEntries', 'dayLogs', 'zone:id,name', 'workoutDay:id,title', 'members.task:id,title,project_id,status', 'members.task.project:id,name'])
            ->withCount('moves')
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->get();

        $entries = TimeEntry::where('user_id', $user->id)
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->with(['task:id,user_id,project_id,title', 'task.project:id,name'])
            ->orderBy('started_at')
            ->get();

        $logs = DayLog::where('user_id', $user->id)
            ->where('kind', DayLog::KIND_ACTIVITY)
            ->whereBetween('date', [$fromKey, $toKey])
            ->with(['project:id,name', 'goal:id,title'])
            ->get();

        $sessions = WorkoutSession::where('user_id', $user->id)
            ->whereBetween('workout_date', [$fromKey, $toKey])
            ->with(['day:id,title'])
            ->withCount('exerciseLogs')
            ->get();

        // Set totals per session (one grouped query, no per-session queries).
        $setsBySession = [];
        if ($sessions->isNotEmpty()) {
            $logSession = WorkoutExerciseLog::whereIn('workout_session_id', $sessions->pluck('id'))->pluck('workout_session_id', 'id');
            if ($logSession->isNotEmpty()) {
                $setsBySession = WorkoutSetLog::whereIn('workout_exercise_log_id', $logSession->keys())
                    ->selectRaw('workout_exercise_log_id, COUNT(*) as c')
                    ->groupBy('workout_exercise_log_id')
                    ->pluck('c', 'workout_exercise_log_id')
                    ->reduce(function ($carry, $count, $logId) use ($logSession) {
                        $sid = $logSession[$logId];
                        $carry[$sid] = ($carry[$sid] ?? 0) + (int) $count;

                        return $carry;
                    }, []);
            }
            $sessions->each(fn ($s) => $s->setAttribute('sets_total', (int) ($setsBySession[$s->id] ?? 0)));
        }

        $planner = app(RoutinePlannerService::class);
        $routines = $planner->fetchRoutines($user);
        $planner->preloadRoutineCompletions($user->id, $routines, $from->copy()->startOfDay(), $to->copy()->startOfDay());

        $zones = DayZone::forUser($user->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $overrides = DayZoneOverride::forUser($user->id)->whereBetween('date', [$fromKey, $toKey])->get();

        $pending = PlanItem::forUser($user->id)->unresolved()->withoutWorkouts(app(WorkoutBlockService::class)->activeDayTitles($user))->count();

        // H2: due tasks without a PlanItem join the day list (unzoned or by
        // their due_time clock) so today has exactly one list.
        // Keep a task that was completed for this range on the day list, so
        // the tick can show its checked state and can be undone.
        $dueTasks = Task::where('user_id', $user->id)
            ->whereBetween('due_date', [$fromKey, $toKey])
            ->where(function ($q) use ($from, $to) {
                $q->where('status', '!=', 'completed')
                    ->orWhereBetween('completed_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);
            })
            ->where(fn ($w) => $w->whereNull('project_id')->orWhereIn('project_id', \App\Models\Project::activeIdsForUser($user->id)))
            ->with(['project:id,name', 'parent:id,title'])
            ->get(['id', 'user_id', 'project_id', 'title', 'status', 'due_date', 'due_time', 'estimated_hours', 'volume', 'planned_pages', 'weight', 'parent_id', 'failed_at', 'fail_note']);

        return compact('items', 'entries', 'logs', 'sessions', 'routines', 'zones', 'overrides', 'pending', 'dueTasks');
    }

    // ── Build one day from the prefetched bundle ─────────────────────

    private function buildDay(User $user, Carbon $day, array $bundle, array $opts): array
    {
        $dayKey = $day->copy()->toDateString();
        $tz = config('app.timezone', 'UTC');

        $resolved = $this->resolvedFromPrefetch($bundle['zones'], $bundle['overrides'], $day);

        $items = $bundle['items']->where(fn ($i) => $i->date?->toDateString() === $dayKey)->values();
        $entries = $bundle['entries']->filter(fn ($e) => $this->inAppTz($e->started_at, $tz)->toDateString() === $dayKey)->values();
        $logs = $bundle['logs']->where(fn ($l) => $l->date?->toDateString() === $dayKey)->values();
        $sessions = $bundle['sessions']->filter(fn ($s) => ($s->workout_date instanceof Carbon ? $s->workout_date->toDateString() : substr((string) $s->workout_date, 0, 10)) === $dayKey)->values();

        // Index linked actuals by plan item (dedupe: linked rows never stand alone).
        $entriesByItem = $entries->where(fn ($e) => $e->plan_item_id !== null)->groupBy('plan_item_id');
        $logsByItem = $logs->where(fn ($l) => $l->plan_item_id !== null)->groupBy('plan_item_id');
        $freeEntries = $entries->where(fn ($e) => $e->plan_item_id === null)->values();
        $logTimeEntryIds = $logs->where(fn ($l) => $l->time_entry_id !== null)->pluck('time_entry_id')->flip();
        $freeLogs = $logs->where(fn ($l) => $l->plan_item_id === null && $l->time_entry_id === null)->values();

        $sessionsByDay = $sessions->keyBy('workout_day_id');
        $usedSessionIds = [];

        $rows = [];
        foreach ($items as $item) {
            $rows[] = $this->planRow($item, $entriesByItem->get($item->id, collect()), $logsByItem->get($item->id, collect()), $sessionsByDay, $usedSessionIds, $resolved, $tz);
        }

        foreach ($freeEntries as $entry) {
            $rows[] = $this->timeRow($entry, $tz, $resolved);
        }
        foreach ($freeLogs as $log) {
            $rows[] = $this->dayLogRow($log, $resolved);
        }
        foreach ($sessions as $session) {
            if (in_array($session->id, $usedSessionIds, true)) {
                continue;
            }
            $rows[] = $this->standaloneWorkoutRow($session, $tz, $resolved);
        }

        // H2: due tasks with no PlanItem on this day join the same list.
        // A task already inside a box counts as scheduled: the box shows it.
        $scheduledTaskIds = [];
        foreach ($items as $item) {
            if (! empty($item->is_bundle)) {
                foreach (($item->members ?? collect()) as $member) {
                    if ($member->task_id) {
                        $scheduledTaskIds[(int) $member->task_id] = true;
                    }
                }

                continue;
            }
            if ($item->task_id) {
                $scheduledTaskIds[(int) $item->task_id] = true;
            }
        }
        $entriesByTask = $freeEntries->groupBy(fn ($e) => $e->task_id !== null ? (int) $e->task_id : '__none');
        foreach (($bundle['dueTasks'] ?? collect()) as $dueTask) {
            if (! $dueTask->due_date || $dueTask->due_date->toDateString() !== $dayKey) {
                continue;
            }
            if (isset($scheduledTaskIds[(int) $dueTask->id])) {
                continue;
            }
            $rows[] = $this->taskDueRow($user, $dueTask, $entriesByTask->get((int) $dueTask->id, collect()), $resolved, $tz);
        }
        foreach ($this->timedRoutineRows($bundle['routines'], $day, $resolved) as $row) {
            $rows[] = $row;
        }

        return $this->assemble($user, $day, $resolved, $rows, (int) $bundle['pending'], $opts);
    }

    // ── Row builders (fixed shape) ───────────────────────────────────

    private function planRow(PlanItem $item, Collection $entries, Collection $logs, Collection $sessionsByDay, array &$usedSessionIds, array $resolved, string $tz): array
    {
        $state = $this->planState($item);

        $actualSeconds = 0;
        $actualStart = null;
        $actualEnd = null;
        $pages = 0.0;
        foreach ($entries as $entry) {
            $seconds = $entry->status === TimeEntry::STATUS_STOPPED
                ? (int) ($entry->duration_seconds ?? 0)
                : $entry->elapsedSeconds();
            $actualSeconds += $seconds;
            $s = $this->inAppTz($entry->started_at, $tz);
            $e = $entry->ended_at ? $this->inAppTz($entry->ended_at, $tz) : null;
            if ($actualStart === null || $s->lt($actualStart)) {
                $actualStart = $s->copy();
            }
            if ($e !== null && ($actualEnd === null || $e->gt($actualEnd))) {
                $actualEnd = $e->copy();
            }
            $pages += max(0.0, (float) ($entry->pages_read ?? 0));
        }

        $logSeconds = 0;
        $quantity = 0.0;
        $unit = null;
        $goalClass = null;
        foreach ($logs as $log) {
            // A log anchored to a time entry is display-only here: the
            // TimeEntry is the duration reference, never double-counted.
            if ($log->time_entry_id !== null) {
                $goalClass ??= $log->goal_class;
                continue;
            }
            $logSeconds += (int) ($log->duration_seconds ?? 0);
            if ($log->amount !== null) {
                if (in_array($log->amount_unit, ['minute', 'hour'], true)) {
                    $logSeconds += $log->amount_unit === 'hour' ? (int) round((float) $log->amount * 3600) : (int) round((float) $log->amount * 60);
                } else {
                    $quantity += (float) $log->amount;
                    $unit ??= $log->amount_unit;
                }
            }
            $goalClass ??= $log->goal_class;
        }
        $actualMinutes = (int) floor(($actualSeconds + $logSeconds) / 60);

        // Workout merge: same workout_day on this date folds into this block.
        // Status and actuals always derive from the session (never stored);
        // elapsedSeconds() keeps paused time out, live or frozen.
        $sessionId = null;
        $workout = null;
        if ($item->workout_day_id !== null && $sessionsByDay->has($item->workout_day_id)) {
            $session = $sessionsByDay->get($item->workout_day_id);
            $usedSessionIds[] = $session->id;
            $sessionId = $session->id;
            $state = $this->sessionState($session);
            if ($session->started_at) {
                $actualStart = $this->inAppTz($session->started_at, $tz);
            }
            if ($session->ended_at) {
                $actualEnd = $this->inAppTz($session->ended_at, $tz);
            }
            $sessionMinutes = (int) floor($session->elapsedSeconds() / 60);
            $actualMinutes = max($actualMinutes, $sessionMinutes);
            $workout = [
                'exercises' => (int) ($session->exercise_logs_count ?? 0),
                'sets' => (int) ($session->getAttribute('sets_total') ?? 0),
            ];
        }

        $start = $this->clock($item->start_time);
        $end = $this->clock($item->end_time);

        $isBundle = (bool) ($item->is_bundle ?? false);
        $members = [];
        $membersDone = 0;
        $hasUnrecorded = false;
        if ($isBundle) {
            $projNames = [];
            foreach (($item->members ?? collect()) as $m) {
                if (($m->status ?? null) === 'done') {
                    $membersDone++;
                }
                $members[] = [
                    'task_id' => (int) $m->task_id,
                    'title' => $m->task?->title ?? ('#'.$m->task_id),
                    'quantity' => $m->planned_quantity !== null ? (float) $m->planned_quantity : null,
                    'unit' => $m->quantity_unit,
                    'minutes' => $m->planned_minutes !== null ? (int) $m->planned_minutes : null,
                    'status' => $m->status ?? 'pending',
                    'done_quantity' => $m->done_quantity !== null ? (float) $m->done_quantity : null,
                ];
                if ($m->task?->project?->name) {
                    $projNames[(int) $m->task->project->id] = (string) $m->task->project->name;
                }
            }
            $topProjectId = count($projNames) === 1 ? array_key_first($projNames) : null;
            $topProject = $topProjectId ? $projNames[$topProjectId] : null;
        }

        /* Recorded session of a bundle: what the person actually logged, so
           the card and the finish modal can show it instead of empty inputs. */
        $bundleSession = null;
        if ($isBundle) {
            $lastLog = $logs->filter(fn ($l) => trim((string) $l->note) !== '')
                ->sortByDesc(fn ($l) => (string) ($l->updated_at ?? ''))->first();
            $lastEntry = $entries->sortByDesc(fn ($e) => (string) ($e->started_at ?? ''))->first();
            /* A finished bundle writes both a time entry and a day log for the
               same minutes. Prefer the entry so the session is not doubled. */
            $sessionMinutes = $actualSeconds > 0 ? (int) floor($actualSeconds / 60) : (int) floor($logSeconds / 60);
            $bundleSession = [
                'closed_at' => $item->session_closed_at ? Carbon::parse($item->session_closed_at)->toIso8601String() : null,
                'execution_status' => $item->execution_status,
                'actual_minutes' => $sessionMinutes,
                'pages' => $pages > 0 ? round($pages, 1) : ($quantity > 0 ? round($quantity, 1) : 0),
                'quantity' => $quantity > 0 ? round($quantity, 2) : null,
                'unit' => $unit,
                'note' => $lastLog?->note,
                'activity_type' => $lastEntry?->activity_type,
                'logged_at' => $lastLog?->logged_at,
            ];
        }

        return [
            'key' => "plan:{$item->id}",
            'source' => 'plan',
            'origin' => 'planned',
            'state' => $state,
            'title' => $isBundle ? ($item->title ?? __('Study bundle')) : ($item->task?->title ?? $item->title ?? __('Workout')),
            'subtitle' => $isBundle
                ? (count($members).' '.__('topics').(isset($topProject) && $topProject ? ' · '.$topProject : ''))
                : $item->task?->project?->name,
            'project' => $isBundle
                ? (! empty($topProjectId) ? ['id' => (int) $topProjectId, 'name' => (string) $topProject] : null)
                : ($item->task?->project ? ['id' => (int) $item->task->project->id, 'name' => (string) $item->task->project->name] : null),
            'parent_id' => $item->task?->parent_id ? (int) $item->task->parent_id : null,
            'parent_title' => $item->task?->parent?->title,
            'is_bundle' => $isBundle,
            'members' => $members,
            'members_done' => $membersDone,
            'members_total' => count($members),
            'session' => $bundleSession,
            'has_unrecorded' => $isBundle && $item->session_closed_at === null && $entries->where('status', TimeEntry::STATUS_STOPPED)->isNotEmpty(),
            'start' => $start,
            'end' => $end,
            'planned_minutes' => (int) ($item->expected_minutes ?? 0),
            'expected_minutes' => $item->expected_minutes !== null ? (int) $item->expected_minutes : null,
            'expected_quantity' => $item->expected_quantity !== null ? (float) $item->expected_quantity : null,
            'period' => $item->period,
            'is_assumed' => $entries->contains(fn ($e) => ($e->source ?? null) === TimeEntry::SOURCE_ASSUMED),
            'actual_minutes' => $actualMinutes,
            'actual_start' => $actualStart?->format('H:i'),
            'actual_end' => $actualEnd?->format('H:i'),
            'pages' => round($pages, 1),
            'quantity' => $quantity > 0 ? round($quantity, 2) : null,
            'quantity_unit' => $unit,
            'zone_id' => $this->zones->zoneFor($item, $resolved)?->id,
            'goal_class' => $goalClass,
            'plan_item_id' => $item->id,
            'ids' => ['task_id' => $item->task_id, 'workout_day_id' => $item->workout_day_id, 'session_id' => $sessionId, 'time_entry_id' => null, 'daylog_id' => null],
            'time_entry_ids' => $entries->pluck('id')->map(fn ($v) => (int) $v)->values()->all(),
            'single_entry' => $this->singleEntryInfo($entries),
            'moves_count' => (int) ($item->moves_count ?? 0),
            'is_ghost' => $this->isGhost($start, $end, $actualStart?->format('H:i'), $actualEnd?->format('H:i')),
            'workout' => $workout,
        ];
    }

    /**
     * H2: a due task without a PlanItem, as one compact timeline row.
     * Assigning it a zone (drag or ⋯ menu) goes through POST /plans/add.
     */
    private function taskDueRow(User $user, Task $task, Collection $entries, array $resolved, string $tz): array
    {
        $actualSeconds = 0;
        $pages = 0.0;
        $actualStart = null;
        $actualEnd = null;
        foreach ($entries as $entry) {
            $seconds = $entry->status === TimeEntry::STATUS_STOPPED
                ? (int) ($entry->duration_seconds ?? 0)
                : $entry->elapsedSeconds();
            $actualSeconds += $seconds;
            $pages += max(0.0, (float) ($entry->pages_read ?? 0));
            $s = $this->inAppTz($entry->started_at, $tz);
            $e = $entry->ended_at;
            if ($actualStart === null || $s->lt($actualStart)) {
                $actualStart = $s->copy();
            }
            if ($e !== null) {
                $e = $this->inAppTz($e, $tz);
                if ($actualEnd === null || $e->gt($actualEnd)) {
                    $actualEnd = $e->copy();
                }
            }
        }

        $plannedMinutes = 0;
        try {
            $plannedMinutes = (int) (TaskEstimator::estimate($user, $task, null)['minutes'] ?? 0);
        } catch (\Throwable $e) {
        }
        if ($plannedMinutes <= 0 && $task->estimated_hours) {
            $plannedMinutes = (int) round((float) $task->estimated_hours * 60);
        }

        $start = $task->due_time ? substr((string) $task->due_time, 0, 5) : null;

        return [
            'key' => "task:{$task->id}",
            'source' => 'task',
            'origin' => 'planned',
            'state' => $task->status === 'completed'
                ? 'completed'
                : (in_array($task->status, ['in_progress', 'in_review'], true) ? 'in_progress' : 'pending'),
            'title' => $task->title,
            'subtitle' => $task->project?->name,
            'project' => $task->project ? ['id' => (int) $task->project->id, 'name' => (string) $task->project->name] : null,
            'parent_id' => $task->parent_id ? (int) $task->parent_id : null,
            'parent_title' => $task->parent?->title,
            'is_bundle' => false,
            'members' => [],
            'members_done' => 0,
            'members_total' => 0,
            'has_unrecorded' => false,
            'start' => $start,
            'end' => null,
            'planned_minutes' => $plannedMinutes,
            'expected_minutes' => null,
            'expected_quantity' => null,
            'period' => $task->time_period,
            'is_assumed' => $entries->contains(fn ($e) => ($e->source ?? null) === TimeEntry::SOURCE_ASSUMED),
            'actual_minutes' => (int) floor($actualSeconds / 60),
            'actual_start' => $actualStart?->format('H:i'),
            'actual_end' => $actualEnd?->format('H:i'),
            'pages' => round($pages, 1),
            'quantity' => null,
            'quantity_unit' => null,
            'zone_id' => $start ? $this->clockZoneId($start, $resolved) : null,
            'goal_class' => null,
            'plan_item_id' => null,
            'ids' => ['task_id' => $task->id, 'workout_day_id' => null, 'session_id' => null, 'time_entry_id' => null, 'daylog_id' => null],
            'time_entry_ids' => $entries->pluck('id')->map(fn ($v) => (int) $v)->values()->all(),
            'single_entry' => null,
            'moves_count' => 0,
            'is_ghost' => false,
            'workout' => null,
            'is_failed' => $task->failed_at !== null,
            'fail_note' => $task->fail_note,
        ];
    }

    private function timeRow(TimeEntry $entry, string $tz, array $resolved): array
    {
        $s = $this->inAppTz($entry->started_at, $tz);
        $e = $entry->ended_at ? $this->inAppTz($entry->ended_at, $tz) : null;
        $seconds = $entry->status === TimeEntry::STATUS_STOPPED ? (int) ($entry->duration_seconds ?? 0) : $entry->elapsedSeconds();

        return [
            'key' => "te:{$entry->id}",
            'source' => 'time',
            'origin' => 'unplanned',
            'state' => $entry->status === TimeEntry::STATUS_STOPPED ? 'completed' : 'in_progress',
            'title' => $entry->description ?: ($entry->task?->title ?? __('Time entry')),
            'subtitle' => $entry->task?->project?->name,
            'project' => $entry->task?->project ? ['id' => (int) $entry->task->project->id, 'name' => (string) $entry->task->project->name] : null,
            'start' => $s->format('H:i'),
            'end' => $e?->format('H:i'),
            'planned_minutes' => 0,
            'actual_minutes' => (int) floor($seconds / 60),
            'actual_start' => $s->format('H:i'),
            'actual_end' => $e?->format('H:i'),
            'pages' => round(max(0.0, (float) ($entry->pages_read ?? 0)), 1),
            'quantity' => null,
            'quantity_unit' => null,
            'zone_id' => $this->clockZoneId($s->format('H:i'), $resolved),
            'goal_class' => null,
            'plan_item_id' => null,
            'ids' => ['task_id' => $entry->task_id, 'workout_day_id' => null, 'session_id' => null, 'time_entry_id' => $entry->id, 'daylog_id' => null],
            'block_override' => self::overrideKey($entry->getAttribute('block_override')),
            'moves_count' => 0,
            'is_ghost' => false,
        ];
    }

    /**
     * Single-entry info for the block-override button (B7.5): only rows
     * with exactly one stopped time entry get the toggle.
     */
    private function singleEntryInfo(Collection $entries): ?array
    {
        $stopped = $entries->where('status', TimeEntry::STATUS_STOPPED)->values();
        if ($stopped->count() !== 1) {
            return null;
        }
        $e = $stopped->first();

        return ['id' => (int) $e->id, 'override' => self::overrideKey($e->getAttribute('block_override'))];
    }

    private static function overrideKey(mixed $raw): string
    {
        if ($raw === null) {
            return 'auto';
        }

        return (bool) $raw ? 'block' : 'skip';
    }

    private function dayLogRow(DayLog $log, array $resolved): array
    {
        $seconds = (int) ($log->duration_seconds ?? 0);
        $quantity = 0.0;
        $unit = $log->amount_unit;
        if ($log->amount !== null) {
            if (in_array($log->amount_unit, ['minute', 'hour'], true)) {
                $seconds += $log->amount_unit === 'hour' ? (int) round((float) $log->amount * 3600) : (int) round((float) $log->amount * 60);
            } else {
                $quantity = (float) $log->amount;
            }
        }

        $project = $log->project ? ['id' => (int) $log->project->id, 'name' => (string) $log->project->name] : null;
        $goal = $log->goal ? ['id' => (int) $log->goal->id, 'title' => (string) $log->goal->title] : null;
        $subtitleParts = [];
        if ($goal) {
            $subtitleParts[] = $goal['title'];
        }
        if ($project) {
            $subtitleParts[] = $project['name'];
        }

        return [
            'key' => "dl:{$log->id}",
            'source' => 'daylog',
            'origin' => 'unplanned',
            'state' => 'completed',
            'title' => $log->title,
            'subtitle' => $subtitleParts ? implode(' · ', $subtitleParts) : null,
            'project' => $project,
            'goal' => $goal,
            'start' => $this->clock($log->start_time),
            'end' => $this->clock($log->end_time),
            'planned_minutes' => 0,
            'actual_minutes' => (int) floor($seconds / 60),
            'actual_start' => $this->clock($log->start_time),
            'actual_end' => $this->clock($log->end_time),
            'pages' => 0.0,
            'quantity' => $quantity > 0 ? round($quantity, 2) : null,
            'quantity_unit' => $unit,
            'zone_id' => $this->zones->zoneFor($log, $resolved)?->id,
            'goal_class' => $log->goal_class,
            'plan_item_id' => null,
            'ids' => ['task_id' => null, 'workout_day_id' => null, 'session_id' => null, 'time_entry_id' => null, 'daylog_id' => $log->id],
            'moves_count' => 0,
            'is_ghost' => false,
        ];
    }

    private function standaloneWorkoutRow(WorkoutSession $session, string $tz, array $resolved): array
    {
        $s = $session->started_at ? $this->inAppTz($session->started_at, $tz)->format('H:i') : null;
        $e = $session->ended_at ? $this->inAppTz($session->ended_at, $tz)->format('H:i') : null;
        $minutes = (int) floor($session->elapsedSeconds() / 60);

        return [
            'key' => "ws:{$session->id}",
            'source' => 'workout',
            'origin' => 'unplanned',
            'state' => $this->sessionState($session),
            'title' => $session->displayDayTitle(),
            'subtitle' => $session->displayPlanTitle(),
            'start' => $s,
            'end' => $e,
            'planned_minutes' => 0,
            'actual_minutes' => $minutes,
            'actual_start' => $s,
            'actual_end' => $e,
            'pages' => 0.0,
            'quantity' => null,
            'quantity_unit' => null,
            'zone_id' => $s !== null ? $this->clockZoneId($s, $resolved) : null,
            'goal_class' => null,
            'plan_item_id' => null,
            'ids' => ['task_id' => null, 'workout_day_id' => $session->workout_day_id, 'session_id' => $session->id, 'time_entry_id' => null, 'daylog_id' => null],
            'moves_count' => 0,
            'is_ghost' => false,
            'workout' => [
                'exercises' => (int) ($session->exercise_logs_count ?? 0),
                'sets' => (int) ($session->getAttribute('sets_total') ?? 0),
            ],
        ];
    }

    /**
     * Read-only info rows for routines with exact clock times.
     * Uses the preloaded `completions` relation (no queries in loop).
     *
     * @return array<int, array>
     */
    private function timedRoutineRows(Collection $routines, Carbon $day, array $resolved): array
    {
        $rows = [];
        foreach ($routines as $routine) {
            if (empty($routine->start_time) || empty($routine->end_time)) {
                continue; // timeless routines never appear
            }
            if (! $routine->occursOn($day)) {
                continue;
            }
            $start = $this->clock($routine->start_time);
            $end = $this->clock($routine->end_time);
            $rows[] = [
                'key' => "rt:{$routine->id}",
                'source' => 'routine',
                'origin' => 'planned',
                'state' => $routine->completedOn($day) ? 'completed' : 'pending',
                'title' => $routine->title,
                'subtitle' => null,
                'start' => $start,
                'end' => $end,
                'planned_minutes' => 0,
                'actual_minutes' => 0,
                'actual_start' => null,
                'actual_end' => null,
                'pages' => 0.0,
                'quantity' => null,
                'quantity_unit' => null,
                'zone_id' => $start !== null ? $this->clockZoneId($start, $resolved) : null,
                'goal_class' => null,
                'plan_item_id' => null,
                'ids' => ['task_id' => null, 'workout_day_id' => null, 'session_id' => null, 'time_entry_id' => null, 'daylog_id' => null],
                'moves_count' => 0,
                'is_ghost' => false,
            ];
        }

        return $rows;
    }

    // ── Zones + summary ──────────────────────────────────────────────

    private function assemble(User $user, Carbon $day, array $resolved, array $rows, int $pendingPastCount, array $opts): array
    {
        $byZone = [];
        foreach ($resolved as $row) {
            $zone = $row['zone'];
            $byZone[$zone->id] = [
                'zone' => ['id' => $zone->id, 'name' => $row['name'], 'kind' => $zone->kind, 'start_time' => $row['start_time'], 'end_time' => $row['end_time'], 'capacity_minutes' => $zone->capacity_minutes ?? $this->spanMinutes($row['start_time'], $row['end_time'])],
                'rows' => [],
            ];
        }

        $unzoned = [];
        foreach ($rows as $row) {
            if ($row['zone_id'] !== null && isset($byZone[$row['zone_id']])) {
                $byZone[$row['zone_id']]['rows'][] = $row;
            } else {
                $unzoned[] = $row;
            }
        }

        $withGaps = ($opts['gaps'] ?? true) && $this->gapsAllowed($day);
        $zoneOut = [];
        foreach ($byZone as $zid => $bucket) {
            $planned = array_sum(array_column($bucket['rows'], 'planned_minutes'));
            $actual = array_sum(array_column($bucket['rows'], 'actual_minutes'));
            /* Keep the flat meta keys and also expose the same array under
               `zone`: older readers (board, now/next, ramp, week) read the
               nested shape. Without it every zone lost its id and clock. */
            $zoneOut[] = $bucket['zone'] + [
                'zone' => $bucket['zone'],
                'rows' => $bucket['rows'],
                'planned_minutes' => $planned,
                'actual_minutes' => $actual,
                'item_count' => count($bucket['rows']),
                'unplanned_minutes' => array_sum(array_map(fn ($r) => $r['origin'] === 'unplanned' ? $r['actual_minutes'] : 0, $bucket['rows'])),
                'gaps' => $withGaps && ($bucket['zone']['kind'] ?? null) !== 'fixed'
                    ? $this->gaps($bucket['zone'], $bucket['rows'], $day)
                    : [],
            ];
        }

        $planned = array_sum(array_column($rows, 'planned_minutes'));
        $byGoal = ['aligned' => 0, 'neutral' => 0, 'leak' => 0, 'unclassified' => 0];
        $done = 0;
        $unplanned = 0;
        foreach ($rows as $row) {
            $byGoal[$row['goal_class'] ?? 'unclassified'] = ($byGoal[$row['goal_class'] ?? 'unclassified'] ?? 0) + $row['actual_minutes'];
            if ($row['state'] === 'completed') {
                $done += $row['actual_minutes'];
            }
            if ($row['origin'] === 'unplanned') {
                $unplanned += $row['actual_minutes'];
            }
        }

        return [
            'date' => $day->toDateString(),
            'zones' => $zoneOut,
            'unzoned' => $unzoned,
            'summary' => [
                'planned_minutes' => $planned,
                'done_minutes' => $done,
                'unplanned_minutes' => $unplanned,
                'by_goal_class' => $byGoal,
            ],
            'pending_past_count' => $pendingPastCount,
        ];
    }

    /**
     * Free sub-intervals (≥20min) with no clocked row inside a zone.
     * Today is clipped at now; future days return none.
     *
     * @return array<int, array{start: string, end: string, minutes: int}>
     */
    private function gaps(array $zone, array $rows, Carbon $day): array
    {
        if ($zone['start_time'] === null || $zone['end_time'] === null) {
            return [];
        }
        $cursor = $this->minutes($zone['start_time']);
        $end = $this->minutes($zone['end_time']);
        if ($end <= $cursor) {
            return [];
        }

        if ($day->isSameDay(now())) {
            $now = (int) now()->format('H') * 60 + (int) now()->format('i');
            $end = min($end, $now);
        }

        $busy = [];
        foreach ($rows as $row) {
            foreach ([[$row['start'], $row['end']], [$row['actual_start'], $row['actual_end']]] as [$s, $e]) {
                if ($s === null || $e === null) {
                    continue;
                }
                $a = max($cursor, min($this->minutes($s), $end));
                $b = max($cursor, min($this->minutes($e), $end));
                if ($b > $a) {
                    $busy[] = [$a, $b];
                }
            }
        }
        usort($busy, fn ($a, $b) => $a[0] <=> $b[0]);

        $merged = [];
        foreach ($busy as [$a, $b]) {
            if ($merged && $a <= $merged[count($merged) - 1][1]) {
                $merged[count($merged) - 1][1] = max($merged[count($merged) - 1][1], $b);
            } else {
                $merged[] = [$a, $b];
            }
        }

        $gaps = [];
        $pos = $cursor;
        foreach (array_merge($merged, [[$end, $end]]) as [$a, $b]) {
            if ($a - $pos >= 20) {
                $gaps[] = ['start' => $this->hm($pos), 'end' => $this->hm($a), 'minutes' => $a - $pos];
            }
            $pos = max($pos, $b);
        }

        return $gaps;
    }

    // ── Helpers ──────────────────────────────────────────────────────

    /**
     * Zones + that date's overrides from the prefetched collections (no queries).
     */
    private function resolvedFromPrefetch(Collection $zones, Collection $overrides, Carbon $day): array
    {
        $dayKey = $day->toDateString();
        $byZone = $overrides->filter(fn ($o) => ($o->date instanceof Carbon ? $o->date->toDateString() : substr((string) $o->date, 0, 10)) === $dayKey)->keyBy('day_zone_id');

        $resolved = [];
        foreach ($zones as $zone) {
            if (! $zone->applicableOn($day)) {
                continue;
            }
            $override = $byZone->get($zone->id);
            if ($override && $override->is_hidden) {
                continue;
            }
            $resolved[] = [
                'zone' => $zone,
                'name' => $override?->name ?? $zone->name,
                'start_time' => $this->clock($override?->start_time ?? $zone->start_time),
                'end_time' => $this->clock($override?->end_time ?? $zone->end_time),
                'is_hidden' => false,
            ];
        }
        usort($resolved, fn ($a, $b) => strcmp((string) $a['start_time'], (string) $b['start_time']));

        return array_values($resolved);
    }

    private function planState(PlanItem $item): string
    {
        return match ($item->decision_status) {
            PlanItem::DECISION_CANCELLED => 'cancelled',
            PlanItem::DECISION_BACKLOG => 'backlog',
            PlanItem::DECISION_CARRIED => 'carried',
            default => match ($item->executionState()['key']) {
                'completed' => 'completed',
                'in_progress' => 'in_progress',
                'partial' => 'partial',
                default => 'pending',
            },
        };
    }

    private function sessionState(WorkoutSession $session): string
    {
        return match ($session->status) {
            WorkoutSession::COMPLETED => 'completed',
            WorkoutSession::SKIPPED => 'cancelled',
            default => 'in_progress',
        };
    }

    private function isGhost(?string $plannedStart, ?string $plannedEnd, ?string $actualStart, ?string $actualEnd): bool
    {
        if ($plannedStart === null || $plannedEnd === null || $actualStart === null || $actualEnd === null) {
            return false;
        }
        // No overlap at all → ghost.
        if ($actualEnd <= $plannedStart || $actualStart >= $plannedEnd) {
            return true;
        }
        // Same slot but started >30min off → ghost.
        return abs($this->minutes($actualStart) - $this->minutes($plannedStart)) > 30;
    }

    private function clockZoneId(string $clock, array $resolved): ?int
    {
        foreach ($resolved as $row) {
            if ($row['start_time'] !== null && $row['end_time'] !== null
                && $clock >= $row['start_time'] && $clock < $row['end_time']) {
                return $row['zone']->id;
            }
        }

        return null;
    }

    private function gapsAllowed(Carbon $day): bool
    {
        return ! $day->copy()->startOfDay()->gt(today()->startOfDay());
    }

    private function spanMinutes(?string $start, ?string $end): ?int
    {
        if ($start === null || $end === null) {
            return null;
        }
        $span = $this->minutes($end) - $this->minutes($start);

        return $span > 0 ? $span : null;
    }

    private function minutes(string $hm): int
    {
        return ((int) substr($hm, 0, 2)) * 60 + ((int) substr($hm, 3, 2));
    }

    private function hm(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function clock(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i');
        }
        $text = trim((string) $value);

        return strlen($text) >= 5 ? substr($text, 0, 5) : $text;
    }

    private function inAppTz(mixed $value, string $tz): Carbon
    {
        return $value instanceof Carbon ? $value->copy()->timezone($tz) : Carbon::parse($value)->timezone($tz);
    }
}
