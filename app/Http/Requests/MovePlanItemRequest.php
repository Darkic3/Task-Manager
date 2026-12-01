<?php

namespace App\Http\Requests;

use App\Models\PlanMove;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MovePlanItemRequest extends FormRequest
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
            'to_start_time' => ['nullable', 'date_format:H:i'],
            'to_end_time' => ['nullable', 'date_format:H:i', 'after:to_start_time'],
            'to_zone_id' => [
                'nullable', 'integer',
                Rule::exists('day_zones', 'id')->where('user_id', $this->user()?->id),
            ],
            'move_type' => ['sometimes', Rule::in(PlanMove::TYPES)],
            'reason' => 'nullable|string|max:2000',
        ];
    }
}
