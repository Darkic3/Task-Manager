<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BulkTasksRequest extends FormRequest
{
    public function authorize(): bool
    {
        $project = $this->route('project');
        if (! $project || $this->user() === null) {
            return false;
        }
        // Route binding is slug-based and unscoped: enforce ownership here (403 otherwise).
        abort_unless((int) $project->user_id === (int) $this->user()->id, 403);

        return true;
    }

    public function rules(): array
    {
        return [
            'content' => 'required|string|max:60000',
            'idempotency_key' => 'nullable|string|max:64',
        ];
    }
}
