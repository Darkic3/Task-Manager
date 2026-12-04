<?php

namespace App\Services;

use App\Models\Goal;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class GoalService
{
    /**
     * Create a goal; only one active goal per user.
     * Set $archiveOthers=true from the confirmed form to archive the old one.
     */
    public static function create(User $user, array $data, bool $archiveOthers = false): Goal
    {
        $existing = Goal::forUser($user->id)->active()->first();
        if ($existing && ! $archiveOthers) {
            throw ValidationException::withMessages([
                'goal' => [__('You already have an active goal. Archive it first or confirm replacing it.')],
            ]);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($user, $data, $existing, $archiveOthers) {
            if ($existing && $archiveOthers) {
                $existing->update(['status' => Goal::STATUS_ARCHIVED]);
            }

            $data['user_id'] = $user->id;
            $data['status'] = Goal::STATUS_ACTIVE;
            $kind = $data['kind'] ?? Goal::KIND_EXAM;
            $data['kind'] = in_array($kind, Goal::KINDS, true) ? $kind : Goal::KIND_EXAM;
            if (($data['kind'] ?? null) === Goal::KIND_HABIT) {
                $data['exam_date'] = $data['exam_date'] ?? null;
                $data['ramp_end_date'] = $data['ramp_end_date'] ?? null;
            }
            if (empty($data['ramp_end_date']) && ! empty($data['exam_date'])) {
                $data['ramp_end_date'] = Carbon::parse($data['exam_date'])->subDays(21)->toDateString();
            }

            return Goal::create($data);
        });
    }
}
