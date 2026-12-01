<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlanItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'task_id' => [
                'nullable', 'integer',
                Rule::exists('tasks', 'id')->where('user_id', $this->user()?->id),
            ],
            'title' => 'nullable|string|max:255',
            'date' => 'required|date',
            'period' => ['nullable', Rule::in(StorePlanItemRequest::periodKeys())],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            'day_zone_id' => [
                'nullable', 'integer',
                Rule::exists('day_zones', 'id')->where('user_id', $this->user()?->id),
            ],
            'workout_day_id' => ['nullable', 'integer', Rule::exists('workout_days', 'id')],
            'expected_minutes' => 'nullable|integer|min:1|max:10080',
            'expected_quantity' => 'nullable|numeric|gt:0|max:99999999.99',
            'quantity_unit' => 'nullable|string|max:30',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->input('task_id') === null && trim((string) $this->input('title')) === '' && $this->input('workout_day_id') === null) {
                $validator->errors()->add('title', __('Provide a task, a title, or a workout day.'));
            }
        });
    }
}
