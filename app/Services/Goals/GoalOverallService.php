<?php

namespace App\Services\Goals;

use App\Models\Goal;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Measure\ProjectMeasureResolver;
use Illuminate\Support\Facades\Cache;

/**
 * Whole-goal progress (R5.4): every leaf task in the goal subtree weighs its
 * effort minutes (volume ÷ project rate, TaskEstimator rule, manual rates
 * only). Tasks without a weight stay out of both sums ("coverage").
 *
 * Split parts (S1): a reading leaf counts proportionally to done
 * pages/volume (done ÷ total, clamped), not as a one-time tick.
 *
 * Cached 60s under the GoalCache version (invalidated per B7-8).
 */
final class GoalOverallService
{
    /**
     * @return array{total_weight:float,done_weight:float,overall_pct:float,coverage_pct:float,task_count:int,weightable_count:int,weights:array<int,float>,statuses:array<int,string>}
     */
    public static function data(User $user, Goal $goal): array
    {
        $key = 'goaloverall:'.GoalCache::version($user->id).":{$user->id}:{$goal->id}";

        return Cache::remember($key, 60, fn () => self::compute($user, $goal));
    }

    public static function forget(User $user, Goal $goal): void
    {
        Cache::forget('goaloverall:'.GoalCache::version($user->id).":{$user->id}:{$goal->id}");
    }

    private static function compute(User $user, Goal $goal): array
    {
        $empty = ['total_weight' => 0.0, 'done_weight' => 0.0, 'overall_pct' => 0.0,
            'coverage_pct' => 0.0, 'task_count' => 0, 'weightable_count' => 0,
            'weights' => [], 'statuses' => []];
        if ($goal->project_id === null) {
            return $empty;
        }
        $root = (int) $goal->project_id;

        // Subtree ids (fixed walk, same definition as done metrics).
        $allProjects = Project::where('user_id', $user->id)->get(['id', 'parent_id']);
        $childrenOf = [];
        foreach ($allProjects as $p) {
            if ($p->parent_id !== null) {
                $childrenOf[(int) $p->parent_id][] = (int) $p->id;
            }
        }
        $subtree = [$root];
        $stack = [$root];
        $guard = 0;
        while ($stack !== [] && $guard++ < 1000) {
            $cur = array_pop($stack);
            foreach ($childrenOf[$cur] ?? [] as $ch) {
                if (! in_array($ch, $subtree, true)) {
                    $subtree[] = $ch;
                    $stack[] = $ch;
                }
            }
        }

        $tasks = Task::where('user_id', $user->id)
            ->whereIn('project_id', $subtree)
            ->get(['id', 'parent_id', 'project_id', 'user_id', 'status', 'volume', 'planned_pages']);
        if ($tasks->isEmpty()) {
            return $empty;
        }
        $hasChild = $tasks->pluck('parent_id')->filter()->map(fn ($v) => (int) $v)->unique()->flip();
        $leaves = $tasks->filter(fn ($t) => ! isset($hasChild[(int) $t->id]))->values();
        if ($leaves->isEmpty()) {
            return $empty;
        }

        // Batch profiles (1 query) — manual rates only, no history branch.
        $resolved = ProjectMeasureResolver::forTasks($leaves);

        // K3: bundle member states for proportional non-reading credit
        // (done = full like S1 parts, partial = done_quantity/planned).
        $memberFrac = [];
        if ($leaves->isNotEmpty()) {
            $mrows = \App\Models\PlanItemTask::where('user_id', $user->id)
                ->whereIn('task_id', $leaves->pluck('id')->all())
                ->get(['task_id', 'status', 'done_quantity', 'planned_quantity']);
            foreach ($mrows as $mr) {
                $tid = (int) $mr->task_id;
                $f = 0.0;
                if ($mr->status === 'done') {
                    $f = 1.0;
                } elseif ($mr->status === 'partial' && $mr->planned_quantity !== null && (float) $mr->planned_quantity > 0) {
                    $f = min(1.0, max(0.0, (float) ($mr->done_quantity ?? 0) / (float) $mr->planned_quantity));
                }
                $memberFrac[$tid] = max($memberFrac[$tid] ?? 0.0, $f);
            }
        }

        // Done pages per task (1 group-by query) for proportional reading shares.
        $donePages = TimeEntry::where('user_id', $user->id)
            ->whereIn('task_id', $leaves->pluck('id')->all())
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->where('is_study', true)
            ->whereNotNull('pages_read')
            ->selectRaw('task_id, COALESCE(SUM(pages_read),0) as p')
            ->groupBy('task_id')
            ->pluck('p', 'task_id');

        // K3: bundle shares add done pages for member leaves (entries carry
        // task_id=null so they are absent above: no double count).
        $sharePages = \App\Models\TimeEntryTaskShare::where('user_id', $user->id)
            ->whereIn('task_id', $leaves->pluck('id')->all())
            ->selectRaw('task_id, COALESCE(SUM(pages),0) as p')
            ->groupBy('task_id')
            ->pluck('p', 'task_id');
        foreach ($sharePages as $tid => $p) {
            $donePages[$tid] = (float) ($donePages->get($tid, 0)) + (float) $p;
        }

        $weights = [];
        $statuses = [];
        $doneWeight = 0.0;
        $totalWeight = 0.0;
        $weightable = 0;
        foreach ($leaves as $t) {
            $statuses[(int) $t->id] = $t->status;
            $prof = $resolved[(int) $t->id] ?? null;
            $w = self::effortMinutes($t, $prof);
            if ($w === null) {
                continue;
            }
            $weightable++;
            $totalWeight += $w;
            $weights[(int) $t->id] = round($w, 2);
            $kind = $prof['kind'] ?? null;
            if ($kind === 'reading') {
                $planned = $t->planned_pages !== null ? max(0.0, (float) $t->planned_pages) : 0.0;
                $done = max(0.0, (float) ($donePages->get($t->id, 0)));
                $fraction = $planned > 0 ? min(1.0, $done / $planned) : ($t->status === 'completed' ? 1.0 : 0.0);
            } else {
                $fraction = $t->status === 'completed' ? 1.0 : ($memberFrac[(int) $t->id] ?? 0.0);
            }
            $doneWeight += $w * $fraction;
        }

        $n = $leaves->count();

        return [
            'total_weight' => round($totalWeight, 1),
            'done_weight' => round($doneWeight, 1),
            'overall_pct' => $totalWeight > 0 ? round($doneWeight / $totalWeight * 100, 1) : 0.0,
            'coverage_pct' => $n > 0 ? round($weightable / $n * 100, 1) : 0.0,
            'task_count' => $n,
            'weightable_count' => $weightable,
            'weights' => $weights,
            'statuses' => $statuses,
        ];
    }

    /** Effort minutes for one leaf (TaskEstimator volume/rate rule, manual only). */
    private static function effortMinutes(Task $task, ?array $prof): ?float
    {
        if (! $prof) {
            return null;
        }
        $kind = $prof['kind'] ?? null;
        if ($kind === 'reading' || $kind === 'practice' || $kind === 'items') {
            $rate = $prof['rate_per_hour'] ?? null;
            $volume = $kind === 'reading'
                ? ($task->planned_pages !== null ? max(0.0, (float) $task->planned_pages) : null)
                : ($task->volume !== null ? max(0.0, (float) $task->volume) : null);
            if ($rate === null || (float) $rate <= 0 || $volume === null || $volume <= 0) {
                return null;
            }

            return $volume / (float) $rate * 60;
        }
        if ($kind === 'checkoff') {
            $mpu = $prof['minutes_per_unit'] ?? null;
            $volume = $task->volume !== null ? max(0.0, (float) $task->volume) : null;
            if ($mpu === null || (float) $mpu <= 0 || $volume === null || $volume <= 0) {
                return null;
            }

            return $volume * (float) $mpu;
        }
        if ($kind === 'duration') {
            $volume = $task->volume !== null ? max(0.0, (float) $task->volume) : null;
            if ($volume === null || $volume <= 0) {
                return null;
            }

            return $volume;
        }

        return null;
    }
}
