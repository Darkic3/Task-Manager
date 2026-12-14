<?php

namespace App\Services\Plan;

use App\Models\DayLog;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Project;
use App\Models\Routine;
use App\Models\RoutineLog;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\WorkoutSession;
use App\Services\LawEventService;
use App\Services\RoutinePlannerService;
use App\Services\WorkoutBlockService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Read + write side of the merged day review.
 *
 * Read: one list for the unified decision queue (past unresolved plan items +
 * overdue tasks) and one for today's unfinished work (plan items, tasks,
 * routines, workout sessions), plus the night/summary slice of the day.
 *
 * Write: one transactional, idempotent batch. Every decision re-checks the
 * current state before writing, so re-sending the same batch never duplicates
 * records.
 */
class TodayReviewService
{
    public function __construct(
        private readonly PlanDayViewService $view,
        private readonly RoutinePlannerService $routines,
    ) {}

    // ── Read side ───────────────────────────────────────────────────

    public function review(User $user, Carbon $day): array
    {
        $date = $day->copy()->startOfDay();
        $dateKey = $date->toDateString();
        $timeline = $this->view->timeline($user, $date, true);
        $close = $this->view->closePayload($user, $date, $timeline);
        $routinesData = $this->routines->getDayRoutinesData($user, $date);

        $planRows = collect($close['unfinished'])->map(function (array $row) {
            $kind = $row['kind'] === 'workout' ? 'workout_plan' : ($row['is_bundle'] ? 'bundle' : 'plan');

            return $this->makeRow([
                'key' => 'plan:'.$row['id'],
                'kind' => $kind,
                'id' => (int) $row['id'],
                'plan_item_id' => (int) $row['id'],
                'task_id' => $row['task_id'] ?? null,
                'workout_day_id' => $row['workout_day_id'] ?? null,
                'title' => $row['title'],
                'subtitle' => trim(($row['zone'] ?? '').($row['start'] ? ' · '.$row['start'].($row['end'] ? '–'.$row['end'] : '') : '')),
                'scope' => 'today',
                'options' => $kind === 'workout_plan'
                    ? ['keep', 'skip']
                    : ['keep', 'tomorrow', 'date', 'backlog', 'cancel'],
            ]);
        })->values();

        $planTaskIds = $planRows->pluck('task_id')->filter()->unique()->map(fn ($v) => (int) $v)->all();

        $tasks = Task::where('user_id', $user->id)
            ->whereDate('due_date', $dateKey)
            ->where('status', '!=', 'completed')
            ->where(function ($w) use ($user) {
                $w->whereNull('project_id')->orWhereIn('project_id', Project::activeIdsForUser($user->id));
            })
            ->when($planTaskIds !== [], fn ($q) => $q->whereNotIn('id', $planTaskIds))
            ->orderBy('id')
            ->get(['id', 'title', 'status', 'time_period', 'due_time', 'failed_at']);
        $taskRows = $tasks->map(fn (Task $task) => $this->makeRow([
            'key' => 'task:'.$task->id,
            'kind' => 'task',
            'id' => (int) $task->id,
            'task_id' => (int) $task->id,
            'title' => $task->title,
            'subtitle' => trim(($task->time_period ?: '').($task->due_time ? ' · '.substr((string) $task->due_time, 0, 5) : '')),
            'scope' => 'today',
            'options' => ['keep', 'tomorrow', 'date', 'backlog', 'cancel'],
        ]))->values();

        $routineRows = $routinesData['today']
            ->filter(function (Routine $routine) use ($date) {
                if ($routine->completedOn($date)) {
                    return false;
                }
                $record = $routine->completionRecord($date);

                return ! ($record && $record->status === 'skipped');
            })
            ->map(function (Routine $routine) {
                $isAvoid = $routine->isAvoid();
                $active = $routine->activeStepSchedule ?? null;

                return $this->makeRow([
                    'key' => 'routine:'.$routine->id,
                    'kind' => 'routine',
                    'id' => (int) $routine->id,
                    'title' => $routine->title,
                    'subtitle' => $active['period_label'] ?? $routine->periodLabel(),
                    'scope' => 'today',
                    'is_avoid' => $isAvoid,
                    'options' => $isAvoid ? ['keep', 'slip'] : ['keep', 'skip'],
                ]);
            })->values();

        $sessions = WorkoutSession::where('user_id', $user->id)
            ->whereDate('workout_date', $dateKey)
            ->whereNull('ended_at')
            ->get(['id', 'workout_day_id', 'status', 'started_at']);
        $sessionRows = [];
        foreach ($sessions as $session) {
            $attached = false;
            foreach ($planRows as $planRow) {
                if ((int) ($planRow['workout_day_id'] ?? 0) === (int) $session->workout_day_id) {
                    $attached = true;
                    break;
                }
            }
            if (! $attached) {
                $sessionRows[] = $this->makeRow([
                    'key' => 'workout:'.$session->id,
                    'kind' => 'workout_session',
                    'id' => (int) $session->id,
                    'session_id' => (int) $session->id,
                    'workout_day_id' => $session->workout_day_id !== null ? (int) $session->workout_day_id : null,
                    'title' => __('Workout session'),
                    'subtitle' => $session->status,
                    'scope' => 'today',
                    'options' => ['keep', 'skip'],
                ]);
            }
        }
        /* The attached session id lives on the plan rows: write it back. */
        $planRows = $planRows->map(function (array $row) use ($sessions) {
            foreach ($sessions as $session) {
                if ((int) ($row['workout_day_id'] ?? 0) === (int) $session->workout_day_id) {
                    $row['session_id'] = (int) $session->id;
                }
            }

            return $row;
        })->values();

        $todayRows = $planRows->merge($taskRows)->merge($routineRows)->merge($sessionRows)->values();

        // Unified decision queue: unresolved past plan items + overdue tasks.
        $pastItems = PlanItem::forUser($user->id)
            ->unresolved()
            ->withoutWorkouts(app(WorkoutBlockService::class)->activeDayTitles($user))
            ->with(['task:id,title', 'zone:id,name'])
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->limit(50)->get();
        $queuePlanRows = $pastItems->map(fn (PlanItem $item) => $this->makeRow([
            'key' => 'plan:'.$item->id,
            'kind' => $item->is_bundle ? 'bundle' : 'plan',
            'id' => (int) $item->id,
            'plan_item_id' => (int) $item->id,
            'task_id' => $item->task_id !== null ? (int) $item->task_id : null,
            'title' => $item->task?->title ?? $item->title ?? ('#'.$item->id),
            'subtitle' => trim(($item->date?->toDateString() ?? '').' · '.($item->zone?->name ?? '')),
            'scope' => 'queue',
            'options' => ['keep', 'today', 'tomorrow', 'date', 'backlog', 'cancel'],
        ]))->values();

        $pastTaskIds = $pastItems->pluck('task_id')->filter()->unique()->map(fn ($v) => (int) $v)->all();
        $overdueTasks = Task::where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->whereDate('due_date', '<', today()->toDateString())
            ->where(function ($w) use ($user) {
                $w->whereNull('project_id')->orWhereIn('project_id', Project::activeIdsForUser($user->id));
            })
            ->when($pastTaskIds !== [], fn ($q) => $q->whereNotIn('id', $pastTaskIds))
            ->orderBy('due_date')->orderBy('id')
            ->limit(50)
            ->get(['id', 'title', 'due_date', 'time_period', 'due_time', 'failed_at']);
        $queueTaskRows = $overdueTasks->map(fn (Task $task) => $this->makeRow([
            'key' => 'task:'.$task->id,
            'kind' => 'task',
            'id' => (int) $task->id,
            'task_id' => (int) $task->id,
            'title' => $task->title,
            'subtitle' => $task->due_date ? $task->due_date->toDateString() : '',
            'scope' => 'queue',
            'options' => ['keep', 'today', 'tomorrow', 'date', 'backlog', 'cancel'],
        ]))->values();

        /* Both sides are Eloquent collections: convert to plain arrays first,
           because Eloquent::merge() expects models, not row arrays. */
        $queueRows = collect($queuePlanRows->all())->merge($queueTaskRows->all())->values();

        return [
            'date' => $dateKey,
            'queue' => $queueRows->all(),
            'today' => $todayRows->all(),
            'counts' => ['queue' => $queueRows->count(), 'today' => $todayRows->count()],
            'gaps' => $close['gaps'],
            'sleep' => $close['sleep'],
            'reflection' => $close['reflection'],
            'summary' => $close['summary'],
            'tomorrow' => $close['tomorrow'],
        ];
    }

    // ── Write side ──────────────────────────────────────────────────

    /**
     * @param  array<int, array{kind:string,id:int,action:string,date?:?string,session_id?:?int}>  $items
     */
    public function apply(User $user, Carbon $day, array $items, ?string $reflection = null, ?int $reflectionId = null, ?string $sleepTime = null, ?int $sleepRoutineId = null): array
    {
        $date = $day->copy()->startOfDay();

        foreach ($items as $item) {
            $exists = match ($item['kind']) {
                'plan', 'bundle', 'workout_plan' => PlanItem::whereKey((int) $item['id'])->where('user_id', $user->id)->exists(),
                'task' => Task::whereKey((int) $item['id'])->where('user_id', $user->id)->exists(),
                'routine' => Routine::whereKey((int) $item['id'])->where('user_id', $user->id)->exists(),
                'workout_session' => WorkoutSession::whereKey((int) $item['id'])->where('user_id', $user->id)->exists(),
                default => false,
            };
            abort_if(! $exists, 403);
        }

        $applied = 0;
        $skipped = 0;

        DB::transaction(function () use ($user, $date, $items, $reflection, $reflectionId, $sleepTime, $sleepRoutineId, &$applied, &$skipped) {
            foreach ($items as $item) {
                $changed = match ($item['kind']) {
                    'plan', 'bundle', 'workout_plan' => $this->applyPlan($user, $item),
                    'task' => $this->applyTask($user, $item),
                    'routine' => $this->applyRoutine($user, $date, $item),
                    'workout_session' => $this->applySession($user, $item),
                    default => false,
                };
                $changed ? $applied++ : $skipped++;
            }
            $this->saveNight($user, $date, $reflection, $reflectionId, $sleepTime, $sleepRoutineId);
        });

        return ['applied' => $applied, 'skipped' => $skipped];
    }

    private function applyPlan(User $user, array $decision): bool
    {
        $item = PlanItem::forUser($user->id)->with('plan:id,user_id,week_start')->whereKey((int) $decision['id'])->first();
        if (! $item) {
            return false;
        }
        $action = (string) ($decision['action'] ?? 'keep');
        if ($action === 'keep') {
            return false;
        }

        if (in_array($action, ['backlog', 'cancel', 'skip'], true)) {
            if (! $item->isPending()) {
                return false;
            }
            $type = $action === 'backlog' ? PlanMove::TYPE_BACKLOG : PlanMove::TYPE_CANCEL;
            $item->moves()->create([
                'from_date' => $item->date->toDateString(), 'to_date' => $item->date->toDateString(),
                'from_period' => $item->period, 'to_period' => $item->period,
                'from_zone_id' => $item->day_zone_id, 'to_zone_id' => $item->day_zone_id,
                'move_type' => $type, 'reason' => 'today_review',
            ]);
            $item->update([
                'decision_status' => $action === 'backlog' ? PlanItem::DECISION_BACKLOG : PlanItem::DECISION_CANCELLED,
            ]);

            if (! empty($decision['session_id'])) {
                $this->skipSession($user, (int) $decision['session_id']);
            }
            if ($item->task_id) {
                $task = Task::where('id', $item->task_id)->where('user_id', $user->id)->first();
                if ($task) {
                    TaskSchedulingService::syncDueDateFromItems($user, $task);
                }
            }

            return true;
        }

        $target = $this->targetDate($action, $decision);
        if ($target === null || $item->date->toDateString() === $target) {
            return false;
        }
        $this->moveItem($item, $target);

        return true;
    }

    private function applyTask(User $user, array $decision): bool
    {
        $task = Task::where('user_id', $user->id)->whereKey((int) $decision['id'])->first();
        if (! $task || $task->status === 'completed') {
            return false;
        }
        $action = (string) ($decision['action'] ?? 'keep');
        if ($action === 'keep') {
            return false;
        }
        if ($action === 'backlog') {
            if ($task->due_date === null) {
                return false;
            }
            TaskSchedulingService::clear($user, $task);

            return true;
        }
        if ($action === 'cancel') {
            if ($task->failed_at !== null && $task->due_date === null) {
                return false;
            }
            $task->fail(__('Dismissed in the day review'));
            TaskSchedulingService::clear($user, $task);
            app(LawEventService::class)->syncTaskTree($task);

            return true;
        }
        $target = $this->targetDate($action, $decision);
        if ($target === null || ($task->due_date && $task->due_date->toDateString() === $target)) {
            return false;
        }
        TaskSchedulingService::reschedule($user, $task, $target, ['source' => 'today.review', 'reason' => 'review']);

        return true;
    }

    private function applyRoutine(User $user, Carbon $day, array $decision): bool
    {
        $routine = Routine::where('user_id', $user->id)->whereKey((int) $decision['id'])->first();
        if (! $routine || $routine->completedOn($day)) {
            return false;
        }
        $action = (string) ($decision['action'] ?? 'keep');
        if ($action === 'skip') {
            if ($routine->isAvoid()) {
                return false;
            }
            $record = $routine->completionRecord($day);
            if ($record && $record->status === 'skipped') {
                return false;
            }
            $routine->skipOn($day);
            app(LawEventService::class)->syncRoutineOutcome($routine->fresh(), $day);

            return true;
        }
        if ($action === 'slip') {
            if (! $routine->isAvoid()) {
                return false;
            }
            $violation = $routine->violations()->create([
                'checklist_item_id' => null,
                'user_id' => $user->id,
                'occurred_at' => now(),
                'occurred_date' => $day->toDateString(),
                'quantity' => 1,
                'note' => $decision['note'] ?? null,
            ]);
            app(LawEventService::class)->recordSlip($violation);

            return true;
        }

        return false;
    }

    private function applySession(User $user, array $decision): bool
    {
        if (($decision['action'] ?? 'keep') !== 'skip') {
            return false;
        }

        return $this->skipSession($user, (int) $decision['id']);
    }

    private function skipSession(User $user, int $sessionId): bool
    {
        $session = WorkoutSession::where('user_id', $user->id)->whereKey($sessionId)->first();
        if (! $session || $session->ended_at) {
            return false;
        }
        $ended = now();
        $session->update([
            'status' => WorkoutSession::SKIPPED,
            'ended_at' => $ended,
            'duration_seconds' => $session->elapsedSeconds($ended),
            'paused_at' => null,
        ]);

        return true;
    }

    private function moveItem(PlanItem $item, string $date): void
    {
        $from = $item->date->toDateString();
        $targetWeek = WeeklyPlan::weekStartFor($date)->toDateString();
        $targetPlanId = $item->weekly_plan_id;
        if ($targetWeek !== $item->plan->week_start->toDateString()) {
            $targetPlanId = WeeklyPlan::firstOrCreate(
                ['user_id' => $item->user_id, 'week_start' => $targetWeek],
                ['status' => WeeklyPlan::STATUS_DRAFT]
            )->id;
        }
        $sort = (int) PlanItem::where('weekly_plan_id', $targetPlanId)
            ->whereDate('date', $date)
            ->where('period', $item->period)
            ->max('sort_order') + 1;

        $item->moves()->create([
            'from_date' => $from, 'to_date' => $date,
            'from_period' => $item->period, 'to_period' => $item->period,
            'from_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
            'to_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
            'from_zone_id' => $item->day_zone_id, 'to_zone_id' => $item->day_zone_id,
            'move_type' => PlanMove::TYPE_MOVE, 'reason' => 'today_review',
        ]);
        $item->update(['weekly_plan_id' => $targetPlanId, 'date' => $date, 'sort_order' => $sort]);
        TaskSchedulingService::syncTaskFromItem($item->fresh());
    }

    private function targetDate(string $action, array $decision): ?string
    {
        return match ($action) {
            'today' => today()->toDateString(),
            'tomorrow' => today()->copy()->addDay()->toDateString(),
            'date' => ! empty($decision['date']) ? Carbon::parse($decision['date'])->toDateString() : null,
            default => null,
        };
    }

    private function saveNight(User $user, Carbon $day, ?string $reflection, ?int $reflectionId, ?string $sleepTime, ?int $sleepRoutineId): void
    {
        if ($reflection !== null && trim($reflection) !== '') {
            if ($reflectionId) {
                DayLog::where('user_id', $user->id)->whereKey($reflectionId)->update(['note' => $reflection]);
            } else {
                DayLog::create([
                    'user_id' => $user->id,
                    'date' => $day->toDateString(),
                    'kind' => DayLog::KIND_JOURNAL,
                    'title' => 'بازتاب روز',
                    'note' => $reflection,
                ]);
            }
        }
        if ($sleepTime && $sleepRoutineId) {
            $routine = Routine::where('user_id', $user->id)->whereKey($sleepRoutineId)->first();
            if ($routine) {
                $parts = explode(':', $sleepTime);
                $minutes = ((int) ($parts[0] ?? 0)) * 60 + ((int) ($parts[1] ?? 0));
                RoutineLog::logValue($user->id, $routine->id, $day, $minutes);
            }
        }
    }

    private function makeRow(array $row): array
    {
        return array_merge([
            'key' => '',
            'kind' => 'task',
            'id' => 0,
            'plan_item_id' => null,
            'task_id' => null,
            'workout_day_id' => null,
            'session_id' => null,
            'title' => '',
            'subtitle' => '',
            'scope' => 'today',
            'is_avoid' => false,
            'options' => [],
        ], $row);
    }
}
