<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SplitTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::in(['parts_count', 'pages_per_part', 'minutes_per_part', 'custom_percents'])],
            'parts_count' => 'nullable|integer|min:1|max:50',
            'pages_per_part' => 'nullable|numeric|min:0.5|max:9999',
            'minutes_per_part' => 'nullable|integer|min:1|max:10080',
            'custom_percents' => 'nullable|array|min:1|max:50',
            'custom_percents.*' => 'required|numeric|min:0.1|max:100',
            'speed_pages_per_hour' => 'nullable|numeric|min:0.1|max:1000',
            'planned_pages' => 'nullable|numeric|min:0|max:99999',
            'set_planned_pages' => 'nullable|boolean',
            'make_subtasks' => 'nullable|boolean',
            'subtask_titles' => 'nullable|array|max:50',
            'subtask_titles.*' => 'nullable|string|max:255',
            'parts' => 'required|array|min:1|max:50',
            'parts.*.date' => 'required|date',
            'parts.*.day_zone_id' => ['nullable', 'integer', Rule::exists('day_zones', 'id')->where('user_id', $this->user()?->id)],
            'parts.*.start_time' => ['nullable', 'date_format:H:i'],
            'parts.*.expected_quantity' => 'nullable|numeric|min:0|max:99999',
            'parts.*.expected_minutes' => 'nullable|integer|min:1|max:10080',
            'idempotency_key' => 'nullable|string|max:64',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $mode = $this->input('mode');
            if ($mode === 'parts_count' && ! $this->input('parts_count')) {
                $v->errors()->add('parts_count', __('Parts count is required.'));
            }
            if ($mode === 'pages_per_part' && ! $this->input('pages_per_part')) {
                $v->errors()->add('pages_per_part', __('Pages per part is required.'));
            }
            if ($mode === 'minutes_per_part' && ! $this->input('minutes_per_part')) {
                $v->errors()->add('minutes_per_part', __('Minutes per part is required.'));
            }
            if ($mode === 'custom_percents') {
                $arr = $this->input('custom_percents', []);
                if (! is_array($arr) || $arr === []) {
                    $v->errors()->add('custom_percents', __('Custom percents are required.'));
                } elseif (abs(array_sum(array_map('floatval', $arr)) - 100) > 0.01) {
                    $v->errors()->add('custom_percents', __('Custom percents must sum to 100.'));
                }
                if (count($this->input('parts', [])) !== count($arr)) {
                    $v->errors()->add('parts', __('Parts count must match custom percents.'));
                }
            } else {
                $n = match ($mode) {
                    'parts_count' => (int) $this->input('parts_count', 0),
                    'pages_per_part', 'minutes_per_part' => count($this->input('parts', [])),
                    default => count($this->input('parts', [])),
                };
                if ($n > 0 && count($this->input('parts', [])) !== $n && in_array($mode, ['parts_count'], true)) {
                    $v->errors()->add('parts', __('Parts rows must match parts count.'));
                }
            }
        });
    }
}
