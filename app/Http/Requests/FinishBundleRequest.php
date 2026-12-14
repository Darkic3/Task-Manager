<?php

namespace App\Http\Requests;

use App\Models\TimeEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinishBundleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'members' => 'required|array|min:1|max:40',
            'members.*.task_id' => ['required', 'integer', Rule::exists('tasks', 'id')->where('user_id', $this->user()?->id)],
            'members.*.state' => ['required', Rule::in(['done', 'partial', 'skipped'])],
            'members.*.quantity' => 'nullable|numeric|min:0|max:999999',
            'total_pages' => 'nullable|numeric|min:0|max:999999',
            'duration_minutes' => 'nullable|integer|min:1|max:1440',
            'activity_type' => ['nullable', Rule::in(TimeEntry::STUDY_ACTIVITIES)],
            'note' => 'nullable|string|max:2000',
            'remainder.action' => ['nullable', Rule::in(['none', 'tomorrow_same_zone', 'today_other', 'later'])],
            'remainder.date' => 'nullable|date',
            'remainder.day_zone_id' => ['nullable', 'integer', Rule::exists('day_zones', 'id')->where('user_id', $this->user()?->id)],
            'remainder.start_time' => ['nullable', 'date_format:H:i'],
            'remainder.end_time' => ['nullable', 'date_format:H:i', 'after:remainder.start_time'],
            'idempotency_key' => 'nullable|string|max:64',
        ];
    }
}
