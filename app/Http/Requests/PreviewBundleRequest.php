<?php

namespace App\Http\Requests;

use App\Services\Plan\BundleService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewBundleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'task_ids' => 'required|array|min:1|max:200',
            'task_ids.*' => ['integer', Rule::exists('tasks', 'id')->where('user_id', $this->user()?->id)],
            'quantities' => 'sometimes|array',
            'quantities.*' => 'nullable|numeric|min:0|max:999999',
        ];
    }
}
