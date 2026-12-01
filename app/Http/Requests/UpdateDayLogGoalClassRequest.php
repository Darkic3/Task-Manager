<?php

namespace App\Http\Requests;

use App\Models\DayLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDayLogGoalClassRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('goal_class') && trim((string) $this->input('goal_class')) === '') {
            $this->merge(['goal_class' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'goal_class' => ['nullable', Rule::in(DayLog::GOAL_CLASSES)],
        ];
    }
}
