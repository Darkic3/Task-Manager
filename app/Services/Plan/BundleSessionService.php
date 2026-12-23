<?php

namespace App\Services\Plan;

use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryTaskShare;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Goals\GoalCache;
use App\Services\Measure\ProjectRateStatsService;
use App\Services\Study\TaskCompletionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * K2 bundle session finish. Single place for: share split, task completion,
 * remainder creation. One DB transaction; idempotent via idempotency key.
 */
final class BundleSessionService
{
    /**
     * @param array{members:array<int,array{task_id:int,state:string,quantity?:?float}>,total_pages?:?float,duration_minutes?:?int,activity_type?:?string,remainder?:?array{action:string,date?:?string,day_zone_id?:?int,start_time?:?string,end_time?:?string},idempotency_key?:?string} $payload
     * @return array{summary:array,remainder_item_id:?int}
     */
    public static function finish(User $user, PlanItem $item, array $payload): array
    {
        abort_if(! $item->is_bundle || $item->user_id !== $user->id, 422, __('Not a bundle.'));
        $key = $payload['idempotency_key'] ?? null;
        $cacheKey = $key ? "bundle:finish:{$item->id}:{$key}" : null;
        if ($cacheKey && Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        return DB::transaction(function () use ($user, $item, $payload, $cacheKey) {
            $locked = PlanItem::where('id', $item->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->user_id !== $user->id, 403);

            $isRefinish = $locked->session_closed_at !== null;
            if ($isRefinish) {
                self::assertRefinishAllowed($locked);
                self::deleteUnusedRemainders($locked);
                TimeEntryTaskShare::where('user_id', $user->id)
                    ->whereIn('time_entry_id', TimeEntry::where('user_id', $user->id)->where('plan_item_id', $locked->id)->pluck('id'))
                    ->delete();
            }

            $members = $locked->members()->with('task:id,user_id,project_id,status,parent_id')->orderBy('sort_order')->orderBy('id')->get();
            $previousStates = [];
            foreach ($members as $m) {
                $previousStates[(int) $m->task_id] = $m->status;
            }
            abort_if($members->isEmpty(), 422, __('A bundle needs at least one topic.'));
            $byTask = [];
            foreach ($payload['members'] ?? [] as $m) {
                $byTask[(int) $m['task_id']] = $m;
            }
            abort_if($byTask === [], 422, __('Choose the result of each topic.'));

            // Validate + weights.
            $states = [];
            $weights = [];
            $explicitQty = [];
            foreach ($members as $m) {
                $tid = (int) $m->task_id;
                abort_if(! isset($byTask[$tid]), 422, __('Choose the result of each topic.'));
                $st = $byTask[$tid]['state'] ?? null;
                abort_if(! in_array($st, ['done', 'partial', 'skipped'], true), 422, __('Choose the result of each topic.'));
                $q = $byTask[$tid]['quantity'] ?? null;
                $q = $q === null ? null : round((float) $q, 1);
                if ($q !== null && $q < 0) {
                    abort(422, __('Quantities cannot be negative.'));
                }
                if ($st === 'done' && $q !== null && $q <= 0) {
                    abort(422, __('Done topics need a positive amount.'));
                }
                $states[$tid] = $st;
                if ($q !== null) {
                    $explicitQty[$tid] = $q;
                }
                $planned = $m->planned_quantity !== null ? (float) $m->planned_quantity : null;
                $w = $q ?? ($st === 'done' ? $planned : ($m->done_quantity !== null ? (float) $m->done_quantity : null)) ?? $planned;
                $weights[$tid] = ($w !== null && $w > 0) ? $w : 1.0;
            }

            $activeIds = array_keys(array_filter($states, fn ($s) => $s !== 'skipped'));
            if ($isRefinish && $activeIds === []) {
                // Clearing every topic of a recorded box = undo the result.
                self::resetRecordedSession($user, $locked, $members);
                self::forgetGoalCaches($user, $locked);
                return [
                    'summary' => ['done' => 0, 'total' => count($states), 'minutes' => 0, 'pages' => 0],
                    'remainder_item_id' => null,
                    'entry' => null,
                ];
            }

            // Entries: stop running, take unstopped-without-shares or create manual.
            $running = TimeEntry::where('user_id', $user->id)->where('plan_item_id', $locked->id)
                ->whereIn('status', [TimeEntry::STATUS_RUNNING, TimeEntry::STATUS_PAUSED])->get();
            foreach ($running as $r) {
                $r->stop();
            }
            $entries = TimeEntry::where('user_id', $user->id)->where('plan_item_id', $locked->id)
                ->where('status', TimeEntry::STATUS_STOPPED)->orderBy('started_at')->orderBy('id')->get();
            // Refinish with an emptied duration removes the recorded time of the
            // box instead of keeping the old minutes.
            $clearTime = $isRefinish && array_key_exists('duration_minutes', $payload)
                && ($payload['duration_minutes'] === null || (int) $payload['duration_minutes'] <= 0);
            if ($clearTime) {
                TimeEntryTaskShare::where('user_id', $user->id)->whereIn('time_entry_id', $entries->pluck('id'))->delete();
                TimeEntry::where('user_id', $user->id)->where('plan_item_id', $locked->id)->delete();
                $entries = collect();
            }
            $sharedIds = TimeEntryTaskShare::where('user_id', $user->id)->whereIn('time_entry_id', $entries->pluck('id'))->pluck('time_entry_id')->unique()->flip();
            $fresh = $entries->reject(fn ($e) => isset($sharedIds[$e->id]))->values();
            $entrySource = null;
            $requestedMinutes = ! $clearTime && array_key_exists('duration_minutes', $payload) && $payload['duration_minutes'] !== null
                ? (int) $payload['duration_minutes']
                : null;
            if (! $clearTime && $fresh->isEmpty() && $requestedMinutes !== null) {
                $mins = $requestedMinutes;
                abort_if($mins <= 0, 422, __('Enter a valid duration.'));
                $end = now();
                $fresh = collect([TimeEntry::create([
                    'user_id' => $user->id,
                    'project_id' => null,
                    'task_id' => null,
                    'plan_item_id' => $locked->id,
                    'started_at' => (clone $end)->subMinutes($mins),
                    'ended_at' => $end,
                    'duration_seconds' => $mins * 60,
                    'status' => TimeEntry::STATUS_STOPPED,
                    'source' => TimeEntry::SOURCE_MANUAL,
                    'is_study' => true,
                ])]);
                $entries = $entries->concat($fresh)->values();
                $entrySource = TimeEntry::SOURCE_MANUAL;
            } elseif (! $clearTime && $fresh->isEmpty()) {
                // H3: no timer ran and no typed duration — record the planned
                // duration as assumed instead of failing the finish.
                class_exists(BundleService::class);
                $plannedMins = (int) ($locked->expected_minutes ?? 0) ?: (int) $members->sum('planned_minutes');
                if ($plannedMins <= 0) {
                    $memberTasks = $members->map(fn ($m) => $m->task)->filter()->values();
                    if ($memberTasks->isNotEmpty()) {
                        $plannedMins = (int) collect(TaskEstimatorMany::estimateMany($user, $memberTasks))->sum('minutes');
                    }
                }
                if ($plannedMins > 0) {
                    $end = now();
                    $fresh = collect([TimeEntry::create([
                        'user_id' => $user->id,
                        'project_id' => null,
                        'task_id' => null,
                        'plan_item_id' => $locked->id,
                        'started_at' => (clone $end)->subMinutes($plannedMins),
                        'ended_at' => $end,
                        'duration_seconds' => $plannedMins * 60,
                        'status' => TimeEntry::STATUS_STOPPED,
                        'source' => TimeEntry::SOURCE_ASSUMED,
                        'is_study' => true,
                    ])]);
                    $entries = $entries->concat($fresh)->values();
                    $entrySource = TimeEntry::SOURCE_ASSUMED;
                }
            } elseif (! $clearTime && $requestedMinutes !== null) {
                // Refinish/edit: apply the edited duration instead of keeping the
                // old (possibly assumed) total, so the displayed time matches.
                $desired = max(0, $requestedMinutes) * 60;
                abort_if($desired <= 0, 422, __('Enter a valid duration.'));
                $current = (int) $fresh->sum('duration_seconds');
                if ($current !== $desired) {
                    $sum = max(1, $current);
                    $acc = 0;
                    $values = $fresh->values();
                    foreach ($values as $i => $e) {
                        $sec = ($i === $values->count() - 1)
                            ? ($desired - $acc)
                            : (int) round($desired * ((int) $e->duration_seconds) / $sum);
                        $sec = max(0, $sec);
                        $acc += $sec;
                        $endAt = $e->ended_at ? Carbon::parse($e->ended_at) : now();
                        $e->forceFill([
                            'started_at' => (clone $endAt)->subSeconds($sec),
                            'ended_at' => $endAt,
                            'duration_seconds' => $sec,
                            'source' => $e->source === TimeEntry::SOURCE_ASSUMED ? TimeEntry::SOURCE_MANUAL : ($e->source ?: TimeEntry::SOURCE_MANUAL),
                        ])->save();
                    }
                    $fresh = TimeEntry::where('user_id', $user->id)->where('plan_item_id', $locked->id)
                        ->where('status', TimeEntry::STATUS_STOPPED)->orderBy('started_at')->orderBy('id')->get();
                    $sharedIds = TimeEntryTaskShare::where('user_id', $user->id)->whereIn('time_entry_id', $fresh->pluck('id'))->pluck('time_entry_id')->unique()->flip();
                    $fresh = $fresh->reject(fn ($e) => isset($sharedIds[$e->id]))->values();
                    $entries = TimeEntry::where('user_id', $user->id)->where('plan_item_id', $locked->id)
                        ->where('status', TimeEntry::STATUS_STOPPED)->orderBy('started_at')->orderBy('id')->get();
                }
            }
            abort_if(! $clearTime && $fresh->isEmpty(), 422, __('No recorded time for this session.'));
            if ($fresh->isNotEmpty()) {
                $entrySource ??= (($fresh->first()->source ?? null) ?: TimeEntry::SOURCE_TIMER);
            }

            // Total pages distribution.
            $activeIds = array_keys(array_filter($states, fn ($s) => $s !== 'skipped'));
            abort_if($activeIds === [], 422, __('Mark at least one topic done or partial.'));
            $totalPages = $payload['total_pages'] ?? null;
            $totalPages = $totalPages === null ? null : round((float) $totalPages, 1);
            if ($totalPages === null) {
                $allExplicit = true;
                $sum = 0.0;
                foreach ($activeIds as $tid) {
                    if (! isset($explicitQty[$tid])) {
                        $allExplicit = false;
                        break;
                    }
                    $sum += $explicitQty[$tid];
                }
                $totalPages = $allExplicit ? round($sum, 1) : null;
                if ($totalPages === null) {
                    $sumPlanned = 0.0;
                    $hasAny = false;
                    foreach ($activeIds as $tid) {
                        $pm = $members->firstWhere('task_id', $tid);
                        if ($pm && $pm->planned_quantity !== null) {
                            $sumPlanned += (float) $pm->planned_quantity;
                            $hasAny = true;
                        }
                    }
                    $totalPages = $hasAny ? round($sumPlanned, 1) : 0.0;
                }
            }
            abort_if($totalPages < 0, 422, __('Quantities cannot be negative.'));

            // Per-member pages: explicit wins; remainder of total_pages split by weight among non-explicit.
            $memberPages = [];
            foreach ($activeIds as $tid) {
                if (isset($explicitQty[$tid])) {
                    $memberPages[$tid] = $explicitQty[$tid];
                }
            }
            $assigned = array_sum($memberPages);
            $rest = array_diff($activeIds, array_keys($memberPages));
            if (! empty($rest)) {
                $wsum = 0.0;
                foreach ($rest as $tid) {
                    $wsum += $weights[$tid];
                }
                $wsum = max(0.0001, $wsum);
                $left = max(0.0, $totalPages - $assigned);
                $acc = 0.0;
                foreach (array_values($rest) as $i => $tid) {
                    $share = ($i === count($rest) - 1) ? round($left - $acc, 1) : round($left * $weights[$tid] / $wsum, 1);
                    $acc += $share;
                    $memberPages[$tid] = max(0.0, $share);
                }
            }

            // Write shares (invariant: seconds/pages conserved).
            $sumDur = max(1, (int) $fresh->sum('duration_seconds'));
            $wActive = 0.0;
            foreach ($activeIds as $tid) {
                $wActive += $weights[$tid];
            }
            $wActive = max(0.0001, $wActive);
            foreach ($fresh as $entry) {
                $entryPages = round($totalPages * ((int) $entry->duration_seconds / $sumDur), 1);
                $acc = 0;
                $accPg = 0.0;
                $list = array_values($activeIds);
                foreach ($list as $i => $tid) {
                    $last = $i === count($list) - 1;
                    $sec = $last
                        ? (int) $entry->duration_seconds - $acc
                        : (int) round((int) $entry->duration_seconds * $weights[$tid] / $wActive);
                    $acc += $sec;
                    $pg = $last
                        ? round($entryPages - $accPg, 1)
                        : round($entryPages * $weights[$tid] / $wActive, 1);
                    $accPg += $pg;
                    TimeEntryTaskShare::create([
                        'user_id' => $user->id,
                        'time_entry_id' => $entry->id,
                        'task_id' => $tid,
                        'seconds' => max(0, $sec),
                        'pages' => max(0.0, $pg),
                    ]);
                }
                $entry->update([
                    'is_study' => true,
                    'activity_type' => $payload['activity_type'] ?? $entry->activity_type ?? 'reading',
                    'pages_read' => $entryPages,
                ]);
            }

            // Edit: topics that were done before and are no longer done reopen,
            // so the topic and its section do not stay completed by mistake.
            if ($isRefinish) {
                foreach ($members as $m) {
                    $tid = (int) $m->task_id;
                    if (($previousStates[$tid] ?? null) !== 'done' || $states[$tid] === 'done') {
                        continue;
                    }
                    $prevTask = Task::where('id', $tid)->where('user_id', $user->id)->first();
                    if ($prevTask && $prevTask->status === 'completed') {
                        self::reopenTask($prevTask);
                    }
                }
            }

            // Complete done tasks via canonical path (no separate study entries).
            // Then walk up: a section whose children are all completed closes
            // here too, in the same transaction.
            foreach ($activeIds as $tid) {
                if ($states[$tid] !== 'done') {
                    continue;
                }
                $task = Task::where('id', $tid)->where('user_id', $user->id)->firstOrFail();
                TaskCompletionService::complete($task->fresh());
                TaskCompletionService::completeReadyAncestors($task->fresh());
            }
            foreach ($members as $m) {
                $tid = (int) $m->task_id;
                $m->update([
                    'status' => $states[$tid] === 'done' ? 'done' : ($states[$tid] === 'partial' ? 'partial' : 'skipped'),
                    'done_quantity' => $memberPages[$tid] ?? null,
                ]);
            }
            foreach (array_unique(array_merge($activeIds, array_keys($states))) as $tid) {
                $t = Task::where('id', $tid)->where('user_id', $user->id)->first();
                if ($t) {
                    ProjectRateStatsService::markStaleForTask($t);
                }
            }
            /* Optional note: one record per box keeps the project history and
               the speed average fed by the same numbers (minutes + pages). */
            $note = isset($payload['note']) ? trim((string) $payload['note']) : '';
            if ($note === '' && $isRefinish) {
                \App\Models\DayLog::where('user_id', $user->id)
                    ->where('plan_item_id', $locked->id)
                    ->where('kind', \App\Models\DayLog::KIND_ACTIVITY)
                    ->delete();
            }
            if ($note !== '') {
                $guardMinutes = (int) round(((int) $fresh->sum('duration_seconds')) / 60);
                \App\Models\DayLog::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'plan_item_id' => $locked->id,
                        'kind' => \App\Models\DayLog::KIND_ACTIVITY,
                    ],
                    [
                        'date' => $locked->date->toDateString(),
                        'title' => $locked->title ?: __('Study session'),
                        'note' => $note,
                        'period' => $locked->period,
                        'duration_seconds' => $guardMinutes > 0 ? $guardMinutes * 60 : null,
                        'amount' => $totalPages > 0 ? $totalPages : null,
                        'amount_unit' => $totalPages > 0 ? 'page' : null,
                        'logged_at' => now()->format('H:i'),
                    ]
                );
            }

            $locked->update(['session_closed_at' => now(), 'execution_status' => PlanItem::EXEC_PARTIAL]);
            $doneCount = count(array_filter($states, fn ($s) => $s === 'done'));
            if ($doneCount === count($states)) {
                $locked->update(['execution_status' => PlanItem::EXEC_COMPLETED]);
            }

            // Remainder bundle.
            $remainderId = null;
            $rem = $payload['remainder'] ?? null;
            if ($rem && in_array($rem['action'] ?? '', ['tomorrow_same_zone', 'today_other'], true)) {
                $left = $members->filter(fn ($m) => in_array($states[(int) $m->task_id], ['partial', 'skipped', 'pending'], true))->values();
                // partial/skipped/pending that are not done
                $leftIds = [];
                foreach ($members as $m) {
                    if ($states[(int) $m->task_id] !== 'done') {
                        $leftIds[] = $m;
                    }
                }
                if (! empty($leftIds)) {
                    $date = $rem['action'] === 'tomorrow_same_zone'
                        ? Carbon::parse($locked->date->toDateString())->addDay()->toDateString()
                        : ($rem['date'] ?? today()->toDateString());
                    $rm = [];
                    foreach ($leftIds as $m) {
                        $tid = (int) $m->task_id;
                        $planned = $m->planned_quantity !== null ? (float) $m->planned_quantity : null;
                        $done = $memberPages[$tid] ?? ($m->done_quantity !== null ? (float) $m->done_quantity : 0.0);
                        $rest = $planned !== null ? max(0.0, round($planned - $done, 1)) : null;
                        $rm[] = [
                            'task_id' => $tid,
                            'planned_quantity' => ($states[$tid] === 'partial' && $rest !== null && $rest > 0) ? $rest : $planned,
                            'quantity_unit' => $m->quantity_unit,
                            'planned_minutes' => null,
                        ];
                    }
                    // The remainder keeps the same section, so the next
                    // session can finish the parent by the same rule.
                    $continueBase = $locked->parent_task_id
                        ? (Task::where('id', $locked->parent_task_id)->where('user_id', $user->id)->value('title') ?: $locked->title)
                        : $locked->title;
                    $new = BundleService::create(
                        $user, $date,
                        $rem['action'] === 'tomorrow_same_zone' ? $locked->period : ($payload['remainder']['period'] ?? $locked->period),
                        $rem['action'] === 'tomorrow_same_zone' ? ($locked->start_time ? substr((string) $locked->start_time, 0, 5) : null) : ($rem['start_time'] ?? null),
                        $rem['action'] === 'tomorrow_same_zone' ? ($locked->end_time ? substr((string) $locked->end_time, 0, 5) : null) : ($rem['end_time'] ?? null),
                        $rem['action'] === 'tomorrow_same_zone' ? $locked->day_zone_id : ($rem['day_zone_id'] ?? null),
                        'ادامه: '.($continueBase ?? ''),
                        $rm,
                        null,
                        null,
                        $locked->parent_task_id
                    );
                    $new->update(['continued_from_id' => $locked->id]);
                    $new->moves()->create([
                        'from_date' => $locked->date->toDateString(), 'to_date' => $date,
                        'from_period' => $locked->period, 'to_period' => $new->period,
                        'move_type' => PlanMove::TYPE_MOVE, 'reason' => 'bundle_remainder',
                    ]);
                    $remainderId = $new->id;
                }
            }

            GoalCache::bump($user->id);
            if ($goal = \App\Models\Goal::forUser($user->id)->active()->first()) {
                \App\Services\Goals\GoalWeekCardService::forget($user, $goal, WeeklyPlan::weekStartFor($locked->date));
            }

            $summary = [
                'done' => $doneCount,
                'total' => count($states),
                'minutes' => (int) $fresh->sum('duration_seconds') / 60,
                'pages' => $totalPages,
            ];
            $result = ['summary' => $summary, 'remainder_item_id' => $remainderId];
            $entryMinutes = (int) round(((int) $fresh->sum('duration_seconds')) / 60);
            if ($fresh->isNotEmpty()) {
                $result['entry'] = [
                    'id' => (int) $fresh->first()->id,
                    'source' => $entrySource,
                    'duration_minutes' => $entryMinutes,
                    'pages' => $totalPages,
                    'summary' => ExecutionRecorder::summaryText($entryMinutes, $totalPages),
                ];
            } else {
                $result['entry'] = null;
            }
            if ($cacheKey) {
                Cache::put($cacheKey, $result, now()->addMinutes(10));
            }

            return $result;
        });
    }

    /**
     * Undo a recorded bundle session. Removes the session's time, pages, note
     * and unused remainder box, resets the topics to pending and reopens the
     * topics/sections this session had completed. The box returns to not done.
     *
     * @return array{ok:bool}
     */
    public static function revert(User $user, PlanItem $item): array
    {
        abort_if(! $item->is_bundle || (int) $item->user_id !== (int) $user->id, 422, __('Not a bundle.'));

        return DB::transaction(function () use ($user, $item) {
            $locked = PlanItem::where('id', $item->id)->lockForUpdate()->firstOrFail();
            abort_if((int) $locked->user_id !== (int) $user->id, 403);
            abort_if($locked->session_closed_at === null, 422, __('This session is not recorded.'));
            self::assertRefinishAllowed($locked);
            self::deleteUnusedRemainders($locked);

            $members = $locked->members()->with('task')->orderBy('sort_order')->orderBy('id')->get();
            self::resetRecordedSession($user, $locked, $members);
            self::forgetGoalCaches($user, $locked);

            return ['ok' => true];
        });
    }

    /** Remove the recorded result of a box, reset topics and reopen its tasks. */
    private static function resetRecordedSession(User $user, PlanItem $locked, $members): void
    {
        $entryIds = TimeEntry::where('user_id', $user->id)->where('plan_item_id', $locked->id)->pluck('id');
        TimeEntryTaskShare::where('user_id', $user->id)->whereIn('time_entry_id', $entryIds)->delete();
        TimeEntry::where('user_id', $user->id)->where('plan_item_id', $locked->id)->delete();
        \App\Models\DayLog::where('user_id', $user->id)->where('plan_item_id', $locked->id)
            ->where('kind', \App\Models\DayLog::KIND_ACTIVITY)->delete();

        foreach ($members as $m) {
            $wasDone = $m->status === 'done';
            $m->update(['status' => 'pending', 'done_quantity' => null]);
            if ($m->task && (int) $m->task->user_id === (int) $user->id) {
                ProjectRateStatsService::markStaleForTask($m->task);
                if ($wasDone && $m->task->status === 'completed') {
                    self::reopenTask($m->task);
                }
            }
        }

        $locked->update([
            'session_closed_at' => null,
            'execution_status' => PlanItem::EXEC_NOT_STARTED,
        ]);
    }

    private static function forgetGoalCaches(User $user, PlanItem $locked): void
    {
        GoalCache::bump($user->id);
        if ($goal = \App\Models\Goal::forUser($user->id)->active()->first()) {
            \App\Services\Goals\GoalWeekCardService::forget($user, $goal, WeeklyPlan::weekStartFor($locked->date));
        }
    }

    /** Reopen a topic completed by mistake and reopen its completed ancestors. */
    private static function reopenTask(Task $task): void
    {
        $task->forceFill(['status' => 'to_do', 'completed_at' => null])->save();
        $task->reopenCompletedAncestors();
        ProjectRateStatsService::markStaleForTask($task->fresh());
    }

    /** Refinish/revert: drop the remainder box of an earlier finish when it was never used. */
    private static function deleteUnusedRemainders(PlanItem $locked): void
    {
        $rems = PlanItem::where('continued_from_id', $locked->id)->get();
        foreach ($rems as $r) {
            $r->members()->get()->each->delete();
            $r->moves()->get()->each->delete();
            $r->delete();
        }
    }

    private static function assertRefinishAllowed(PlanItem $locked): void
    {
        $rem = PlanItem::where('continued_from_id', $locked->id)->withCount(['timeEntries', 'dayLogs'])->get();
        foreach ($rem as $r) {
            if ((int) ($r->time_entries_count ?? 0) > 0 || (int) ($r->day_logs_count ?? 0) > 0) {
                abort(422, __('The remainder has already been used.'));
            }
        }
    }
}
