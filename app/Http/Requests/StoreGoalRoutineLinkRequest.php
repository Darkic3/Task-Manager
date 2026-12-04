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
            'role' => ['nullable', Rule::in(GoalRoutineLink::ROLES)],
            'direction' => ['nullable', Rule::in(GoalRoutineLink::DIRECTIONS)],
            'target_note' => 'nullable|string|max:255',
            'target_time' => 'nullable|date_format:H:i',
            'target_value' => 'nullable|numeric|min:0|max:100000',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $dir = $this->input('direction');
            $role = $this->input('role');
            if (empty($dir) && empty($role)) {
                $v->errors()->add('direction', __('Pick how this habit relates to your goal.'));
            }
        });
    }
}
