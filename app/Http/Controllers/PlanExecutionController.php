<?php

namespace App\Http\Controllers;

use App\Models\DayLog;
use App\Models\PlanItem;
use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Execution writes for weekly-plan allocations.
 *
 * Reads the existing timer/TimeEntry/DayLog systems; never duplicates them.
 * Task completion itself is left to the existing task routes — completing a
 * task never writes to decision_status or execution_status here.
 */
class PlanExecutionController extends Controller
{
    /**
     * Update a standalone item's execution state and/or record actuals.
     *
     * - execution_status is only stored for standalone items; task-linked
     *   items derive their display state from the task.
     * - actual_minutes creates a stopped TimeEntry linked to the item.
     * - actual_quantity creates a DayLog linked to the item.
     */
    public function update(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);

        $data = $request->validate([
            'execution_status' => ['sometimes', Rule::in(PlanItem::EXECUTIONS)],
            'actual_minutes' => 'nullable|integer|min:1|max:1440',
            'actual_quantity' => 'nullable|numeric|gt:0|max:99999999.99',
            'quantity_unit' => 'nullable|string|max:30',
            'note' => 'nullable|string|max:2000',
        ]);

        // Actuals are work that already happened: they can never be recorded
        // against a future-dated allocation (the manual DayLog flow enforces
        // the same date <= today rule). Status-only changes stay allowed.
        $hasActuals = ! empty($data['actual_minutes']) || ! empty($data['actual_quantity']);
        abort_if(
            $hasActuals && $item->date->toDateString() > today()->toDateString(),
            422,
            __('Actual work cannot be recorded for a future date.')
        );

        $entry = null;

        DB::transaction(function () use ($item, $data, &$entry) {
            if ($item->task_id === null && isset($data['execution_status'])) {
                $item->execution_status = $data['execution_status'];
                $item->save();
            }

            /* A task-linked item derives its state from the task. When the
               Today tick sends execution_status=completed, complete the
               linked task here so the row really turns checked. */
            if ($item->task_id !== null && ($data['execution_status'] ?? null) === PlanItem::EXEC_COMPLETED) {
                $task = $item->task;
                if ($task && $task->status !== 'completed') {
                    abort_if($task->hasIncompleteDescendants(), 422, __('Complete all subtasks before completing this task.'));
                    $task->status = 'completed';
                    $task->completed_at = now();
                    $task->failed_at = null;
                    $task->fail_note = null;
                    $task->save();
                    app(\App\Services\LawEventService::class)->syncTaskTree($task);
                }
            }

            if (! empty($data['actual_minutes'])) {
                $seconds = (int) $data['actual_minutes'] * 60;
                $entry = $this->recordActualMinutes($item, $seconds);
            }

            if (! empty($data['actual_quantity'])) {
                $item->dayLogs()->create([
                    'user_id' => $item->user_id,
                    'date' => $item->date->toDateString(),
                    'kind' => DayLog::KIND_ACTIVITY,
                    'title' => $item->task?->title ?? $item->title,
                    'note' => $data['note'] ?? null,
                    'period' => $item->period,
                    'amount' => $data['actual_quantity'],
                    'amount_unit' => $data['quantity_unit'] ?? $item->quantity_unit,
                    'logged_at' => now()->format('H:i'),
                ]);
            } elseif (! empty($data['note']) && empty($data['actual_minutes'])) {
                // A bare note is kept as a journal-free activity line without amounts.
                $item->dayLogs()->create([
                    'user_id' => $item->user_id,
                    'date' => $item->date->toDateString(),
                    'kind' => DayLog::KIND_ACTIVITY,
                    'title' => $item->task?->title ?? $item->title,
                    'note' => $data['note'],
                    'period' => $item->period,
                    'logged_at' => now()->format('H:i'),
                ]);
            }

            // H3: ✓ (completed without typed actuals) always records — timer
            // data when a timer ran, otherwise the planned duration as an
            // assumed record. Never twice for the same item.
            if (empty($data['actual_minutes']) && ($data['execution_status'] ?? null) === PlanItem::EXEC_COMPLETED) {
                $entry ??= \App\Services\Plan\ExecutionRecorder::recordCompletion(Auth::user(), $item->fresh(), $item->task);
            }
        });

        $item->refresh()->load(['task:id,title,status,completed_at', 'timeEntries', 'dayLogs']);

        return response()->json([
            'ok' => true,
            'execution' => $item->executionState(),
            'entry' => \App\Services\Plan\ExecutionRecorder::payload($entry),
            'actual_seconds' => (int) $item->timeEntries
                ->where('status', TimeEntry::STATUS_STOPPED)->sum('duration_seconds'),
            'actual_quantity' => (float) $item->dayLogs->sum('amount'),
        ]);
    }

    /**
     * Start the global timer linked to this allocation.
     * Uses the existing single-timer mechanism (auto-stops the current one).
     */
    public function startTimer(PlanItem $item)
    {
        $this->authorizeItem($item);

        $task = $item->task;
        if ($task) {
            abort_if($task->user_id !== Auth::id(), 422, 'Invalid task.');
        }

        $current = TimeEntry::where('user_id', Auth::id())
            ->whereIn('status', [TimeEntry::STATUS_RUNNING, TimeEntry::STATUS_PAUSED])
            ->latest()->first();
        if ($current) {
            $current->stop();
        }

        $projectId = $task?->project_id;
        $isStudy = $this->isStudyProjectTask($task);
        if ($item->is_bundle) {
            $projectId = $this->bundleProjectId($item);
            $isStudy = true;
        }

        $entry = Auth::user()->timeEntries()->create([
            'project_id' => $projectId,
            'task_id' => $task?->id,
            'plan_item_id' => $item->id,
            'description' => $task ? null : $item->title,
            'status' => TimeEntry::STATUS_RUNNING,
            'started_at' => now(),
            // B7.9: timers on study-project tasks are flagged study sessions.
            // Bundles are always study sessions (K2).
            'is_study' => $isStudy,
        ]);

        return response()->json(['ok' => true, 'active' => [
            'id' => $entry->id,
            'status' => $entry->status,
            'started_at' => $entry->started_at->toIso8601String(),
            'elapsed' => 0,
        ]], 201);
    }

    /**
     * Manual time record without any plan link (work outside the plan).
     * The weekly plan is never touched by extra work.
     */
    public function storeTime(Request $request)
    {
        $data = $request->validate([
            'task_id' => ['nullable', 'integer', Rule::exists('tasks', 'id')->where('user_id', Auth::id())],
            'description' => 'nullable|string|max:500',
            'started_at' => 'required|date',
            'ended_at' => 'required|date|after_or_equal:started_at',
        ]);

        $task = null;
        if (! empty($data['task_id'])) {
            $task = Task::where('id', $data['task_id'])->where('user_id', Auth::id())->first();
            abort_if(! $task, 422, 'Invalid task.');
        }

        $start = Carbon::parse($data['started_at']);
        $end = Carbon::parse($data['ended_at']);

        $entry = Auth::user()->timeEntries()->create([
            'project_id' => $task?->project_id,
            'task_id' => $task?->id,
            'description' => $data['description'] ?? null,
            'status' => TimeEntry::STATUS_STOPPED,
            'source' => TimeEntry::SOURCE_MANUAL,
            'started_at' => $start,
            'ended_at' => $end,
            'duration_seconds' => (int) max(0, $end->diffInSeconds($start, true)),
        ]);

        return response()->json(['ok' => true, 'entry_id' => $entry->id], 201);
    }

    /**
     * Quick DayLog without any plan link (quantity outside the plan).
     * Optional clock fields let the A3 timeline quick-form record
     * start/end or a duration; amount-only callers are unchanged.
     */
    public function storeDayLog(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'amount' => 'nullable|numeric|min:0|max:100000',
            'amount_unit' => ['nullable', Rule::in(DayLog::UNITS)],
            'date' => 'sometimes|date|before_or_equal:today',
            'note' => 'nullable|string|max:2000',
            'goal_class' => ['nullable', Rule::in(DayLog::GOAL_CLASSES)],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'goal_id' => ['nullable', 'integer', Rule::exists('goals', 'id')->where('user_id', Auth::id())],
        ]);

        $log = Auth::user()->dayLogs()->create([
            'date' => isset($data['date']) ? Carbon::parse($data['date'])->toDateString() : today()->toDateString(),
            'kind' => DayLog::KIND_ACTIVITY,
            'title' => trim($data['title']),
            'note' => $data['note'] ?? null,
            'amount' => $data['amount'] ?? null,
            'amount_unit' => $data['amount_unit'] ?? null,
            'project_id' => $data['project_id'] ?? null,
            'goal_id' => $data['goal_id'] ?? null,
            'goal_class' => $data['goal_class'] ?? null,
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'duration_seconds' => $data['duration_seconds'] ?? null,
            'logged_at' => now()->format('H:i'),
        ]);

        return response()->json(['ok' => true, 'entry_id' => $log->id], 201);
    }

    /**
     * Record or edit the actual minutes of an item. When a stopped record
     * already exists (timer, assumed completion or a previous edit) the
     * minutes are changed on that record instead of adding a second one,
     * so editing the time never makes the total grow.
     */
    private function recordActualMinutes(PlanItem $item, int $seconds): TimeEntry
    {
        $entries = $item->timeEntries()
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->orderBy('started_at')->orderBy('id')->get()->values();

        if ($entries->isEmpty()) {
            $end = now();

            return $item->timeEntries()->create([
                'user_id' => $item->user_id,
                'project_id' => $item->task?->project_id,
                'task_id' => $item->task_id,
                'started_at' => $end->copy()->subSeconds($seconds),
                'ended_at' => $end,
                'duration_seconds' => $seconds,
                'status' => TimeEntry::STATUS_STOPPED,
                'description' => $item->task ? null : $item->title,
                'source' => TimeEntry::SOURCE_MANUAL,
                // B7.9: work on a task inside an active goal's study
                // project counts as a flagged study session.
                'is_study' => $this->isStudyProjectTask($item->task),
            ]);
        }

        $current = (int) $entries->sum('duration_seconds');
        $sum = max(1, $current);
        $acc = 0;
        $lastIndex = $entries->count() - 1;
        $updated = null;
        foreach ($entries as $i => $row) {
            $sec = $i === $lastIndex
                ? $seconds - $acc
                : (int) round($seconds * ((int) $row->duration_seconds) / $sum);
            $sec = max(0, $sec);
            $acc += $sec;
            $end = $row->ended_at ?: now();
            $row->forceFill([
                'started_at' => $end->copy()->subSeconds($sec),
                'ended_at' => $end,
                'duration_seconds' => $sec,
                'source' => TimeEntry::SOURCE_MANUAL,
            ])->save();

            // Keep bundle shares conserving the entry duration.
            $shares = $row->taskShares()->orderBy('id')->get()->values();
            if ($shares->isNotEmpty()) {
                $shareSum = max(1, (int) $shares->sum('seconds'));
                $shareAcc = 0;
                $lastShare = $shares->count() - 1;
                foreach ($shares as $j => $share) {
                    $ssec = $j === $lastShare
                        ? $sec - $shareAcc
                        : (int) round($sec * ((int) $share->seconds) / $shareSum);
                    $ssec = max(0, $ssec);
                    $shareAcc += $ssec;
                    $share->update(['seconds' => $ssec]);
                }
            }
            $updated = $row;
        }

        return $updated;
    }

    private function authorizeItem(PlanItem $item): void
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if($item->plan === null || $item->plan->user_id !== Auth::id(), 403);
    }

    /**
     * Bundle project: single shared project_id, else shared first-level
     * root project, else null. Members are leaves; parents give the root.
     */
    private function bundleProjectId(PlanItem $item): ?int
    {
        $item->loadMissing(['members.task:id,project_id,parent_id']);
        $pids = $item->members->map(fn ($m) => $m->task?->project_id)->filter()->map(fn ($v) => (int) $v)->unique()->values();
        if ($pids->count() === 1) {
            return (int) $pids->first();
        }
        if ($pids->isEmpty()) {
            return null;
        }
        $roots = [];
        foreach ($pids as $pid) {
            $roots[] = $this->topProjectId((int) $pid, (int) $item->user_id);
        }
        $roots = array_values(array_unique(array_filter($roots)));
        if (count($roots) === 1) {
            return (int) $roots[0];
        }

        return null;
    }

    private function topProjectId(int $projectId, int $userId): ?int
    {
        $guard = 0;
        $cur = $projectId;
        while ($guard++ < 50) {
            $parent = \App\Models\Project::where('user_id', $userId)->where('id', $cur)->value('parent_id');
            if ($parent === null) {
                return $cur;
            }
            $cur = (int) $parent;
        }

        return $cur;
    }

    /**
     * True when the task sits inside an active goal's study project (B7.9).
     * Standalone items (no task) are never auto-flagged.
     */
    private function isStudyProjectTask(?Task $task): bool
    {
        if (! $task || ! $task->project_id) {
            return false;
        }
        static $cache = [];
        $uid = (int) $task->user_id;
        if (! array_key_exists($uid, $cache)) {
            $cache[$uid] = \App\Models\Goal::studyProjectIdsForUser($uid);
        }

        return in_array((int) $task->project_id, $cache[$uid], true);
    }
}
