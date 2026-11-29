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
            'move_type' => ['sometimes', Rule::in(PlanMove::TYPES)],
            'reason' => 'nullable|string|max:2000',
        ];
    }
}
