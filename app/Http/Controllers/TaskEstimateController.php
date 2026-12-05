<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Services\Measure\ProjectMeasureResolver;
use App\Services\Measure\TaskEstimator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TaskEstimateController extends Controller
{
    /** GET /plans/tasks/{task}/estimate?quantity= — read-only, user-scoped. */
    public function show(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);
        $data = $request->validate([
            'quantity' => 'nullable|numeric|min:0|max:10000000',
        ]);
        $quantity = array_key_exists('quantity', $data) && $data['quantity'] !== null
            ? (float) $data['quantity']
            : null;

        return response()->json(array_merge(['ok' => true], TaskEstimator::estimate(Auth::user(), $task, $quantity)));
    }

    /**
     * POST /plans/tasks/{task}/estimate-save — persists the Swal inputs.
     * volume → Task::setVolume (reading → planned_pages), minutes → estimated_hours.
     * Optionally applies the suggested project rate (explicit confirm only).
     */
    public function save(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);
        $data = $request->validate([
            'volume' => 'nullable|numeric|min:0|max:10000000',
            'minutes' => 'nullable|numeric|min:0|max:100800',
            'save_on_task' => 'nullable|boolean',
            'apply_rate' => 'nullable|boolean',
        ]);

        $volume = array_key_exists('volume', $data) && $data['volume'] !== null ? (float) $data['volume'] : null;
        $minutes = array_key_exists('minutes', $data) && $data['minutes'] !== null ? (float) $data['minutes'] : null;
        if (($volume === null || $volume <= 0) && ($minutes === null || $minutes <= 0)) {
            return response()->json(['ok' => false, 'message' => __('Nothing to save.')], 422);
        }

        if (! empty($data['save_on_task'])) {
            if ($volume !== null && $volume > 0) {
                $task->setVolume($volume);
            }
            if ($minutes !== null && $minutes > 0) {
                $task->estimated_hours = round($minutes / 60, 2);
                $task->save();
            }
        }

        // Suggest a project rate when the project has none and both inputs exist.
        $suggestedRate = null;
        $profile = ProjectMeasureResolver::forTask($task->fresh());
        $projectRateMissing = $profile === null
            || (($profile['rate_per_hour'] ?? null) === null && in_array($profile['kind'] ?? null, ['reading', 'practice', 'items'], true));
        if ($projectRateMissing && $volume !== null && $volume > 0 && $minutes !== null && $minutes > 0) {
            $suggestedRate = round($volume / $minutes * 60, 2);
        }

        $appliedRate = null;
        if (! empty($data['apply_rate']) && $suggestedRate !== null) {
            $project = $task->project_id
                ? Project::where('user_id', Auth::id())->find($task->project_id)
                : null;
            // Apply on the source project when the task inherits, else on its own project.
            $targetId = $profile['project_id'] ?? $task->project_id;
            $target = $targetId ? Project::where('user_id', Auth::id())->find($targetId) : null;
            $target = $target ?? $project;
            if ($target && in_array($profile['kind'] ?? $target->measure_kind, ['reading', 'practice', 'items'], true)) {
                $target->rate_per_hour = $suggestedRate;
                $target->rate_source = 'manual';
                $target->rate_updated_at = now();
                $target->save();
                $appliedRate = $suggestedRate;
            }
        }

        return response()->json([
            'ok' => true,
            'task' => ['id' => $task->id, 'volume' => $task->fresh()->volumeOrNull(), 'estimated_hours' => $task->fresh()->estimated_hours],
            'suggested_rate' => $suggestedRate,
            'applied_rate' => $appliedRate,
        ]);
    }
}
