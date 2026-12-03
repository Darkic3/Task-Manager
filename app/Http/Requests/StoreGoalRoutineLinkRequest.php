<?php

namespace App\Http\Requests;

use App\Models\GoalRoutineLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGoalRoutineLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'routine_id' => [
                'required', 'integer',
                Rule::exists('routines', 'id')->where('user_id', $this->user()?->id)->whereNull('deleted_at'),
            ],
            'role' => ['required', Rule::in(GoalRoutineLink::ROLES)],
            'target_note' => 'nullable|string|max:255',
        ];
    }
}
