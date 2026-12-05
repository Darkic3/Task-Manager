<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGoalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string|max:120',
            'kind' => ['nullable', 'string', Rule::in(['general', 'exam', 'skill', 'habit', 'project'])],
            'target_date' => 'nullable|date',
            'start_date' => 'required|date',
            'ramp_end_date' => 'nullable|date',
            'project_id' => [
                'nullable', 'integer',
                Rule::exists('projects', 'id')->where('user_id', $this->user()?->id),
            ],
            'project_ids' => 'nullable|array|max:20',
            'project_ids.*' => [
                'integer',
                Rule::exists('projects', 'id')->where('user_id', $this->user()?->id),
            ],
            'routine_ids' => 'nullable|array|max:20',
            'routine_ids.*' => [
                'integer',
                Rule::exists('routines', 'id')->where('user_id', $this->user()?->id),
            ],
            'routine_links' => 'nullable|array|max:40',
            'routine_links.*.on' => 'nullable|boolean',
            'routine_links.*.direction' => ['nullable', Rule::in(\App\Models\GoalRoutineLink::DIRECTIONS)],
            'routine_links.*.target_time' => 'nullable|date_format:H:i',
            'routine_links.*.target_value' => 'nullable|numeric|min:0|max:100000',
            'baseline_daily_minutes' => 'required|integer|min:0|max:1440',
            'ideal_daily_minutes' => 'required|integer|min:0|max:1440',
            'ramp_curve' => ['nullable', Rule::in(['linear', 'ease_in', 'ease_out'])],
            'block_min_minutes' => 'nullable|integer|min:1|max:255',
            'active_day_min_minutes' => 'nullable|integer|min:1|max:255',
            'rest_weekdays' => 'nullable|array|max:7',
            'rest_weekdays.*' => 'integer|min:0|max:6',
            'archive_others' => 'nullable|boolean',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $kind = $this->input('kind', 'general');
            $target = $this->input('target_date');
            $start = $this->input('start_date');
            if (in_array($kind, ['general', 'exam', 'project', 'skill'], true) && empty($target)) {
                $v->errors()->add('target_date', __('A target date is needed for this goal type.'));
            }
            if ($target && $start && $target <= $start) {
                $v->errors()->add('target_date', __('Target date must be after start date.'));
            }
            if ((int) $this->input('ideal_daily_minutes', 0) < (int) $this->input('baseline_daily_minutes', 0)) {
                $v->errors()->add('ideal_daily_minutes', __('Ideal must be greater than or equal to baseline.'));
            }
        });
    }
}
