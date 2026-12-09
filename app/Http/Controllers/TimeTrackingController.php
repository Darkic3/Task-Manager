<?php

namespace App\Http\Controllers;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\TimeEntryOutcomeService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class TimeTrackingController extends Controller
{
    public function active()
    {
        $entry = $this->currentEntry();
        if (! $entry) {
            return response()->json(['active' => null]);
        }

        return response()->json(['active' => $this->serialize($entry)]);
    }

    public function start(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'task_id' => 'nullable|integer|exists:tasks,id',
            'plan_item_id' => ['nullable', 'integer', Rule::exists('plan_items', 'id')->where('user_id', Auth::id())],
            'description' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:50',
        ]);

        $planItem = null;
        if (! empty($data['plan_item_id'])) {
            $planItem = PlanItem::where('id', $data['plan_item_id'])->where('user_id', Auth::id())->first();
            abort_if(! $planItem, 422, 'Invalid plan item.');
            if (empty($data['task_id']) && $planItem->task_id) {
                $data['task_id'] = $planItem->task_id;
            }
        }

        $task = null;
        if (! empty($data['task_id'])) {
            $task = Task::where('id', $data['task_id'])->where('user_id', Auth::id())->first();
            abort_if(! $task, 422, 'Invalid task.');
            if (empty($data['project_id'])) {
                $data['project_id'] = $task->project_id;
            }
            abort_if((int) $task->project_id !== (int) $data['project_id'], 422, 'Task does not belong to the project.');
        }

        $current = $this->currentEntry();
        if ($current) {
            $current->stop();
        }

        $entry = Auth::user()->timeEntries()->create([
            'project_id' => $data['project_id'] ?? null,
            'task_id' => $task?->id,
            'plan_item_id' => $planItem?->id,
            'description' => $data['description'] ?? null,
            'category' => $data['category'] ?? null,
            'status' => TimeEntry::STATUS_RUNNING,
            'started_at' => now(),
        ]);

        return response()->json(['ok' => true, 'active' => $this->serialize($entry->fresh())], 201);
    }

    /**
     * Tasks for the time-tracking dropdowns. With a project_id: that
     * project's open tasks; without one: the user's open tasks that have no
     * project at all.
     */
    public function tasksForProject(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
        ]);

        $tasks = Task::where('user_id', Auth::id())
            ->where('status', '!=', 'completed')
            ->when(isset($data['project_id']),
                fn ($query) => $query->where('project_id', $data['project_id']),
                fn ($query) => $query->whereNull('project_id'))
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'title', 'status', 'parent_id']);

        return response()->json(['tasks' => $tasks]);
    }

    public function pause(TimeEntry $entry)
    {
        $this->authorizeEntry($entry);
        $entry->pause();

        return response()->json(['ok' => true, 'active' => $this->serialize($entry->fresh())]);
    }

    public function resume(TimeEntry $entry)
    {
        $this->authorizeEntry($entry);
        $entry->resume();

        return response()->json(['ok' => true, 'active' => $this->serialize($entry->fresh())]);
    }

    public function stop(Request $request, TimeEntry $entry, TimeEntryOutcomeService $outcomes)
    {
        $this->authorizeEntry($entry);
        $entry->stop();

        if ($request->expectsJson()) {
            $entry->load(['task:id,title,project_id,planned_pages', 'project:id,name', 'planItem:id,user_id,task_id,expected_quantity,quantity_unit,is_bundle,session_closed_at']);

            return response()->json([
                'ok' => true,
                'active' => null,
                'duration' => $entry->duration_seconds,
                'entry' => $this->serialize($entry),
                'outcome' => $outcomes->choices($entry),
                'study_prompt' => $this->studyPrompt($entry),
                'bundle_prompt' => $this->bundlePrompt($entry),
            ]);
        }

        return back()->with('success', __('Time entry stopped.'));
    }

    /**
     * K2: bundle finish prompt. Open bundles (session not closed) route to
     * the «finish session» sheet instead of the single-task study prompt.
     */
    private function bundlePrompt(TimeEntry $entry): array
    {
        $none = ['show' => false, 'plan_item_id' => $entry->plan_item_id];
        $item = $entry->planItem;
        if (! $item || ! ((bool) ($item->is_bundle ?? false))) {
            return $none;
        }
        if ($item->user_id !== $entry->user_id || $item->session_closed_at !== null) {
            return $none;
        }

        return ['show' => true, 'plan_item_id' => $item->id];
    }

    /**
     * S1.4: small post-stop prompt when the timer looks like study.
     * Never blocks stopping; frontend may skip it. No writes here.
     */
    private function studyPrompt(TimeEntry $entry): array
    {
        $none = ['show' => false, 'suggested_pages' => null, 'activity_type' => null, 'plan_item_id' => $entry->plan_item_id];
        if ($entry->task_id === null && $entry->project_id === null) {
            return $none;
        }
        $isStudy = (bool) $entry->is_study
            || ($entry->category === 'study')
            || ($entry->planItem && $entry->planItem->quantity_unit === 'page' && $entry->planItem->expected_quantity !== null);
        $planned = null;
        if ($entry->task_id !== null) {
            $task = \App\Models\Task::where('id', $entry->task_id)->where('user_id', $entry->user_id)->first(['id', 'user_id', 'project_id', 'planned_pages']);
            if ($task) {
                $planned = $task->subtreePlannedPages();
            }
        }
        if (! $isStudy && $planned === null) {
            return $none;
        }
        $suggested = null;
        if ($entry->planItem && $entry->planItem->quantity_unit === 'page' && $entry->planItem->expected_quantity !== null) {
            $suggested = (float) $entry->planItem->expected_quantity;
        } elseif ($entry->task_id !== null) {
            $candidate = \App\Models\PlanItem::where('user_id', $entry->user_id)
                ->where('task_id', $entry->task_id)
                ->where('quantity_unit', 'page')
                ->whereNotIn('decision_status', [\App\Models\PlanItem::DECISION_CANCELLED, \App\Models\PlanItem::DECISION_BACKLOG])
                ->orderBy('date')->orderBy('id')
                ->first(['id', 'expected_quantity']);
            if ($candidate && $candidate->expected_quantity !== null) {
                $suggested = (float) $candidate->expected_quantity;
            }
        }

        return [
            'show' => true,
            'suggested_pages' => $suggested,
            'activity_type' => $entry->activity_type ?? 'reading',
            'plan_item_id' => $entry->plan_item_id,
        ];
    }

    public function outcome(Request $request, TimeEntry $entry, TimeEntryOutcomeService $outcomes)
    {
        $this->authorizeEntry($entry);
        $data = $request->validate([
            'completed_task_ids' => 'nullable|array|max:500',
            'completed_task_ids.*' => 'required|integer|distinct',
            'completed_project_ids' => 'nullable|array|max:500',
            'completed_project_ids.*' => 'required|integer|distinct',
            'complete_root' => 'nullable|boolean',
            'target_type' => 'required|in:task,project',
            'target_id' => 'required|integer|min:1',
        ]);

        $outcomes->apply($entry, $data);

        return response()->json([
            'ok' => true,
            'entry' => $entry->fresh(['task:id,title,project_id', 'project:id,name']),
        ]);
    }

    /**
     * B7.5: manual block override for one entry (3-state cycle handled
     * client-side; here we just store auto|block|skip).
     */
    public function block(Request $request, TimeEntry $entry)
    {
        $this->authorizeEntry($entry);
        $data = $request->validate([
            'state' => ['required', Rule::in(['auto', 'block', 'skip'])],
        ]);

        $entry->update(['block_override' => match ($data['state']) {
            'block' => true,
            'skip' => false,
            default => null,
        }]);

        return response()->json([
            'ok' => true,
            'block_override' => $entry->fresh()->block_override,
        ]);
    }

    /**
     * H3: edit duration/quantity of a recorded entry (toast edit sheet).
     * Editing marks the record manual — it was user-confirmed, not assumed.
     */
    public function updateDuration(Request $request, TimeEntry $entry)
    {
        $this->authorizeEntry($entry);
        $data = $request->validate([
            'minutes' => 'required|integer|min:1|max:1440',
            'quantity' => 'nullable|numeric|min:0|max:99999999.99',
        ]);

        $entry->duration_seconds = (int) $data['minutes'] * 60;
        if ($entry->started_at) {
            $entry->ended_at = $entry->started_at->copy()->addSeconds($entry->duration_seconds);
        }
        if (array_key_exists('quantity', $data) && $data['quantity'] !== null) {
            $entry->pages_read = round((float) $data['quantity'], 1);
        }
        $entry->source = TimeEntry::SOURCE_MANUAL;
        $entry->save();

        return response()->json([
            'ok' => true,
            'entry' => \App\Services\Plan\ExecutionRecorder::payload($entry->fresh()),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'task_id' => 'nullable|integer|exists:tasks,id',
            'started_at' => 'required|date',
            'ended_at' => 'required|date|after_or_equal:started_at',
            'description' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:50',
        ]);

        if (! empty($data['task_id'])) {
            $task = Task::where('id', $data['task_id'])->where('user_id', Auth::id())->first();
            abort_if(! $task, 422, 'Invalid task.');
            if (empty($data['project_id'])) {
                $data['project_id'] = $task->project_id;
            }
            abort_if((int) $task->project_id !== (int) $data['project_id'], 422, 'Task does not belong to the project.');
        }

        $start = Carbon::parse($data['started_at']);
        $end = Carbon::parse($data['ended_at']);

        $entry = Auth::user()->timeEntries()->create([
            'project_id' => $data['project_id'] ?? null,
            'task_id' => $data['task_id'] ?? null,
            'description' => $data['description'] ?? null,
            'category' => $data['category'] ?? null,
            'status' => TimeEntry::STATUS_STOPPED,
            'source' => TimeEntry::SOURCE_MANUAL,
            'started_at' => $start,
            'ended_at' => $end,
            'duration_seconds' => (int) max(0, $end->diffInSeconds($start, true)),
        ]);

        return redirect()->route('time.reports')->with('success', __('Time entry added.'));
    }

    public function destroy(TimeEntry $entry)
    {
        $this->authorizeEntry($entry);
        $entry->delete();

        return redirect()->route('time.reports')->with('success', __('Time entry deleted.'));
    }

    public function reports(Request $request)
    {
        $user = Auth::user();
        $range = in_array($request->input('range'), ['today', 'week', 'month'], true)
            ? $request->input('range')
            : 'week';

        $start = match ($range) {
            'today' => now()->startOfDay(),
            'month' => now()->startOfMonth(),
            default => now()->startOfWeek(Carbon::SATURDAY)->startOfDay(),
        };

        $projectFilter = $request->input('project_id');

        $entries = $user->timeEntries()
            ->with(['project:id,name', 'task:id,title'])
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->where('started_at', '>=', $start)
            ->when($projectFilter, fn ($q) => $q->where('project_id', $projectFilter))
            ->orderByDesc('started_at')
            ->get();

        $total = (int) $entries->sum('duration_seconds');

        $perProject = $entries->groupBy(fn ($e) => $e->project?->name ?? 'No project')
            ->map(fn ($g) => (int) $g->sum('duration_seconds'))
            ->sortDesc();

        $days = [];
        $cursor = $start->copy()->startOfDay();
        $endDay = now()->startOfDay();
        $guard = 0;
        while ($cursor->lte($endDay) && $guard++ < 62) {
            $days[] = [
                'label' => $cursor->format('D'),
                'date' => $cursor->format('M j'),
                'seconds' => 0,
                'key' => $cursor->toDateString(),
            ];
            $cursor->addDay();
        }
        $byDay = $entries->groupBy(fn ($e) => $e->started_at->toDateString());
        foreach ($days as $i => $day) {
            $days[$i]['seconds'] = isset($byDay[$day['key']]) ? (int) $byDay[$day['key']]->sum('duration_seconds') : 0;
        }
        $maxDay = max(1, max(array_column($days, 'seconds')));

        $projects = $user->projects()->orderBy('name')->get(['id', 'name']);

        return view('time.reports', compact('entries', 'total', 'perProject', 'days', 'maxDay', 'range', 'projects', 'projectFilter'));
    }

    private function currentEntry(): ?TimeEntry
    {
        return Auth::user()->timeEntries()
            ->whereIn('status', [TimeEntry::STATUS_RUNNING, TimeEntry::STATUS_PAUSED])
            ->with(['project:id,name', 'task:id,title'])
            ->latest()
            ->first();
    }

    private function authorizeEntry(TimeEntry $entry): void
    {
        abort_if($entry->user_id !== Auth::id(), 403);
    }

    private function serialize(TimeEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'status' => $entry->status,
            'project' => $entry->project ? ['id' => $entry->project->id, 'name' => $entry->project->name] : null,
            'task' => $entry->task ? ['id' => $entry->task->id, 'title' => $entry->task->title] : null,
            'description' => $entry->description,
            'category' => $entry->category,
            'started_at' => $entry->started_at->toIso8601String(),
            'elapsed' => $entry->elapsedSeconds(),
        ];
    }
}
