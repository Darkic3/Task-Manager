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

            $projectIds = $data['project_ids'] ?? null;
            $routineIds = $data['routine_ids'] ?? null;
            $routineLinks = $data['routine_links'] ?? null;
            unset($data['project_ids'], $data['routine_ids'], $data['routine_links'], $data['archive_others']);

            $data['user_id'] = $user->id;
            $data['status'] = Goal::STATUS_ACTIVE;
            $kind = $data['kind'] ?? Goal::KIND_GENERAL;
            $data['kind'] = in_array($kind, Goal::KINDS, true) ? $kind : Goal::KIND_GENERAL;
            if (($data['kind'] ?? null) === Goal::KIND_HABIT) {
                $data['target_date'] = $data['target_date'] ?? null;
                $data['ramp_end_date'] = $data['ramp_end_date'] ?? null;
            }
            if (empty($data['ramp_end_date']) && ! empty($data['target_date'])) {
                $data['ramp_end_date'] = Carbon::parse($data['target_date'])->subDays(21)->toDateString();
            }

            // Primary project for BC = first selected (or legacy project_id).
            if (is_array($projectIds) && $projectIds !== []) {
                $projectIds = array_values(array_unique(array_map('intval', $projectIds)));
                $data['project_id'] = $projectIds[0];
            }

            $goal = Goal::create($data);

            if (is_array($projectIds)) {
                self::syncProjects($goal, $projectIds);
            }
            if (is_array($routineLinks)) {
                self::syncRoutineLinks($goal, $routineLinks);
            } elseif (is_array($routineIds)) {
                self::syncRoutines($goal, $routineIds);
            }

            return $goal;
        });
    }

    public static function syncProjects(Goal $goal, array $projectIds): void
    {
        $projectIds = array_values(array_unique(array_map('intval', array_filter($projectIds))));
        $goal->projectLinks()->whereNotIn('project_id', $projectIds)->delete();
        foreach ($projectIds as $i => $pid) {
            // Skip legacy primary — it lives on goals.project_id for BC.
            if ((int) $goal->project_id === (int) $pid) {
                continue;
            }
            $goal->projectLinks()->updateOrCreate(
                ['project_id' => $pid],
                ['user_id' => $goal->user_id, 'sort_order' => $i]
            );
        }
    }

    public static function syncRoutines(Goal $goal, array $routineIds): void
    {
        $routineIds = array_values(array_unique(array_map('intval', array_filter($routineIds))));
        // Remove links that are no longer selected (only simple build links are managed here;
        // custom role links created in edit mode are kept if they have notes).
        $goal->routineLinks()->whereIn('routine_id', $routineIds)->get();
        foreach ($routineIds as $rid) {
            $goal->routineLinks()->firstOrCreate(
                ['routine_id' => $rid],
                ['user_id' => $goal->user_id, 'role' => 'build', 'direction' => \App\Models\GoalRoutineLink::DIRECTION_FOR, 'sort_order' => (int) ($goal->routineLinks()->max('sort_order') ?? -1) + 1]
            );
        }
    }

    /**
     * Structured sync from the unified habits UI:
     * [routine_id => ['on'=>1, 'direction'=>for|against|wake|sleep, 'target_time'=>H:i, 'target_value'=>float]]
     */
    public static function syncRoutineLinks(Goal $goal, array $links): void
    {
        $wanted = [];
        foreach ($links as $rid => $row) {
            $rid = (int) $rid;
            if ($rid <= 0 || empty($row['on'])) {
                continue;
            }
            $direction = in_array($row['direction'] ?? 'for', \App\Models\GoalRoutineLink::DIRECTIONS, true)
                ? $row['direction']
                : \App\Models\GoalRoutineLink::DIRECTION_FOR;
            $wanted[$rid] = [
                'direction' => $direction,
                'role' => \App\Models\GoalRoutineLink::DIRECTION_ROLES[$direction] ?? 'build',
                'target_time' => isset($row['target_time']) && preg_match('/^\d{2}:\d{2}$/', (string) $row['target_time']) ? (string) $row['target_time'] : null,
                'target_value' => isset($row['target_value']) && is_numeric($row['target_value']) ? (float) $row['target_value'] : null,
            ];
        }
        $goal->routineLinks()->whereNotIn('routine_id', array_keys($wanted))->delete();
        foreach ($wanted as $rid => $attrs) {
            $link = $goal->routineLinks()->firstOrNew(['routine_id' => $rid]);
            $isNew = ! $link->exists;
            $link->fill(array_merge(['user_id' => $goal->user_id], $attrs));
            if ($isNew) {
                $link->sort_order = (int) ($goal->routineLinks()->max('sort_order') ?? -1) + 1;
            }
            $link->save();
        }
    }
}
