<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Http\Requests\StorePlanItemRequest;

class UpdateBundleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'date' => 'required|date',
            'period' => ['nullable', Rule::in(StorePlanItemRequest::periodKeys())],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            'day_zone_id' => ['nullable', 'integer', Rule::exists('day_zones', 'id')->where('user_id', $this->user()?->id)],
            'title' => 'nullable|string|max:255',
            'total_minutes' => 'nullable|integer|min:1|max:10080',
            'members' => 'sometimes|array|min:1|max:40',
            'members.*.task_id' => ['required', 'integer', Rule::exists('tasks', 'id')->where('user_id', $this->user()?->id)],
            'members.*.planned_quantity' => 'nullable|numeric|min:0|max:999999',
            'members.*.quantity_unit' => 'nullable|string|max:20',
            'members.*.planned_minutes' => 'nullable|integer|min:0|max:10080',
            'order' => 'sometimes|array|max:40',
            'order.*' => 'integer',
        ];
    }
}
