<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Models\PlanItemTask;

class UpdateBundleMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([PlanItemTask::STATUS_DONE, PlanItemTask::STATUS_PENDING, PlanItemTask::STATUS_PARTIAL, PlanItemTask::STATUS_SKIPPED])],
        ];
    }
}
