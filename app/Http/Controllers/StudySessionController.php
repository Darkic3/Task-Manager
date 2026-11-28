<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Models\TimeEntry;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StudySessionController extends Controller
{
    /**
     * Record a study session against a leaf study task.
     * Creates exactly one stopped study TimeEntry (no duplicate time rows).
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'task_id' => 'required|integer|exists:tasks,id',
            'pages_read' => 'nullable|numeric|min:0|max:9999',
            'duration_minutes' => 'nullable|numeric|min:0|max:100000',
            'studied_at' => 'nullable|date',
            'activity_type' => ['nullable', Rule::in(TimeEntry::STUDY_ACTIVITIES)],
            'notes' => 'nullable|string|max:2000',
        ]);

        $task = Task::where('id', $data['task_id'])->where('user_id', Auth::id())->first();
        abort_if(! $task, 403);

        // v1 guard: no NEW direct sessions on parents (prevents double-counting).
        // Existing parent-direct rows remain counted; annotate path stays open.
        if (Task::where('parent_id', $task->id)->exists()) {
            return response()->json([
                'ok' => false,
                'message' => __('Record study sessions on a leaf subtask, not on a parent with children.'),
            ], 422);
        }

        $hasPages = array_key_exists('pages_read', $data) && $data['pages_read'] !== null;
        $hasDuration = array_key_exists('duration_minutes', $data) && $data['duration_minutes'] !== null;
        if (! $hasPages && ! $hasDuration && empty($data['activity_type']) && empty($data['notes'])) {
            return response()->json([
                'ok' => false,
                'message' => __('Provide pages, duration, or a note for the study session.'),
            ], 422);
        }

        $minutes = $hasDuration ? (float) $data['duration_minutes'] : 0.0;
        $seconds = (int) round($minutes * 60);
        $end = isset($data['studied_at']) ? Carbon::parse($data['studied_at']) : now();
        $start = (clone $end)->subSeconds($seconds);

        $entry = TimeEntry::create([
            'user_id' => Auth::id(),
            'project_id' => $task->project_id,
            'task_id' => $task->id,
            'started_at' => $start,
            'ended_at' => $end,
            'duration_seconds' => $seconds,
            'status' => TimeEntry::STATUS_STOPPED,
            'description' => $data['notes'] ?? null,
            'is_study' => true,
            'pages_read' => $hasPages ? round((float) $data['pages_read'], 1) : null,
            'activity_type' => $data['activity_type'] ?? null,
        ]);

        $task = $task->fresh(['children']);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'entry' => $entry->fresh(),
                'study' => $this->studyPayload($task),
            ], 201);
        }

        return back()->with('success', __('Study session recorded.'));
    }

    /**
     * Annotate an existing stopped entry with study data (timer compatibility).
     * Never changes duration: actual timer data is preserved verbatim.
     */
    public function annotate(Request $request, TimeEntry $entry)
    {
        abort_if($entry->user_id !== Auth::id(), 403);
        abort_if($entry->status !== TimeEntry::STATUS_STOPPED, 422, __('Only stopped entries can be annotated.'));

        $data = $request->validate([
            'pages_read' => 'nullable|numeric|min:0|max:9999',
            'activity_type' => ['nullable', Rule::in(TimeEntry::STUDY_ACTIVITIES)],
            'is_study' => 'nullable|boolean',
        ]);

        $entry->update([
            'pages_read' => array_key_exists('pages_read', $data) && $data['pages_read'] !== null
                ? round((float) $data['pages_read'], 1) : $entry->pages_read,
            'activity_type' => $data['activity_type'] ?? $entry->activity_type,
            'is_study' => array_key_exists('is_study', $data) ? (bool) $data['is_study'] : true,
        ]);

        return response()->json(['ok' => true, 'entry' => $entry->fresh()]);
    }

    public static function studyPayload(Task $task): array
    {
        $task->loadMissing('children');

        return [
            'planned_pages' => $task->subtreePlannedPages(),
            'actual_pages' => $task->actualStudyPages(),
            'actual_minutes' => (int) floor($task->actualStudySeconds() / 60),
            'remaining_pages' => $task->remainingStudyPages(),
            'progress' => $task->studyProgressPercent(),
            'legacy_parent_direct' => $task->hasLegacyParentDirectSessions(),
        ];
    }
}
