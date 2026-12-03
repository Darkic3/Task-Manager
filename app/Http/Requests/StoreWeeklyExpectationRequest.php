<?php

namespace App\Http\Requests;

use App\Models\WeeklyExpectation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWeeklyExpectationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'metric_type' => ['required', Rule::in(WeeklyExpectation::METRICS)],
            'target_value' => 'required|numeric|gt:0|max:99999999.99',
            'unit' => 'nullable|string|max:30',
            'metric_source' => ['nullable', Rule::in(array_merge([null, ''], WeeklyExpectation::SOURCES))],
            'routine_id' => [
                'nullable', 'integer',
                Rule::exists('routines', 'id')->where('user_id', $this->user()?->id),
            ],
            'sort_order' => 'nullable|integer|min:0|max:99999',
        ];
    }
}
