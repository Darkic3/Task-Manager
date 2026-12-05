<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');
        if (! $project || $this->user() === null) {
            return false;
        }
        // Route binding is by slug and unscoped: enforce ownership here (403 otherwise).
        abort_unless((int) $project->user_id === (int) $this->user()->id, 403);

        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'status' => 'required|in:not_started,in_progress,completed,closed',
            'budget' => 'nullable|numeric',
            'parent_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $this->user()?->id)],
            'type' => 'nullable|in:project,subproject,lesson,chapter,section',
            'sort_order' => 'nullable|integer|min:0',
            'daily_goal_value' => 'nullable|integer|min:1|max:10000',
            'daily_goal_unit' => 'nullable|in:tasks,pages,minutes',
            'measure_kind' => 'nullable|in:reading,practice,items,duration,checkoff',
            'measure_unit_label' => 'nullable|string|max:30',
            'rate_per_hour' => 'nullable|numeric|gt:0|max:100000',
            'minutes_per_unit' => 'nullable|numeric|gt:0|max:100000',
            'total_volume' => 'nullable|numeric|min:0|max:10000000',
            'rate_source' => 'nullable|in:manual,suggestion',
        ];
    }
}
