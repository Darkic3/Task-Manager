<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlanItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public static function periodKeys(): array
    {
        return array_keys(config('routines.periods', []));
    }

    public function rules(): array
    {
        return [
            'week_start' => 'required|date',
            'task_id' => [
                'nullable', 'integer',
                Rule::exists('tasks', 'id')->where('user_id', $this->user()?->id),
            ],
            'title' => 'nullable|string|max:255',
            'date' => 'required|date',
            'period' => ['nullable', Rule::in(self::periodKeys())],
            'expected_minutes' => 'nullable|integer|min:1|max:10080',
            'expected_quantity' => 'nullable|numeric|gt:0|max:99999999.99',
            'quantity_unit' => 'nullable|string|max:30',
        ];
    }

    public function withValidator($validator): void
    {
        // Identity rule (mirrors PlanItem::booted): a task or a title is required.
        $validator->after(function ($validator) {
            if ($this->input('task_id') === null && trim((string) $this->input('title')) === '') {
                $validator->errors()->add('title', __('Provide a task or a standalone title.'));
            }
        });
    }
}
