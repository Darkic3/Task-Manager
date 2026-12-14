<?php

namespace App\Services\Plan;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Measure\ProjectMeasureResolver;
use App\Services\Study\StudySpeedService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * K1 study bundles (multi-task PlanItem). Create/display/edit only;
 * timers and session close land in K2.
 */
final class BundleService
{
    public const MAX_MEMBERS = 40;

    /**
     * Expand selection: leaf = itself (unless completed), parent = all open
     * leaves underneath in DFS (sort_order,id). No duplicates, cap 40.
     * A selected parent is never a member; `parent_id` carries it instead.
     *
     * @return array{member_ids:int[],already_done:int[],parent_id:?int}
     */
    public static function expandSelection(User $user, array $taskIds): array
    {
        $taskIds = array_values(array_unique(array_map('intval', $taskIds)));
        abort_if(count($taskIds) > self::MAX_MEMBERS * 5, 422, __('Too many tasks selected.'));

        $tasks = Task::where('user_id', $user->id)->whereIn('id', $taskIds)
            ->get(['id', 'parent_id', 'status', 'sort_order']);
        abort_if($tasks->isEmpty(), 422, __('No valid tasks selected.'));

        $all = Task::where('user_id', $user->id)->get(['id', 'parent_id', 'status', 'sort_order']);
        $kidsOf = [];
        foreach ($all as $t) {
            $kidsOf[$t->parent_id === null ? '__root' : (int) $t->parent_id][] = $t;
        }
        foreach ($kidsOf as &$g) {
            usort($g, fn ($a, $b) => ((int) ($a->sort_order ?? 0) <=> (int) ($b->sort_order ?? 0)) ?: ((int) $a->id <=> (int) $b->id));
        }
        unset($g);

        $out = [];
        $done = [];
        $walk = function ($id) use (&$walk, &$kidsOf, &$out, &$done) {
            $kids = $kidsOf[(int) $id] ?? [];
            if ($kids === []) {
                $out[] = (int) $id;

                return;
            }
            foreach ($kids as $k) {
                if ($k->status === 'completed') {
                    $done[] = (int) $k->id;
                    continue;
                }
                $walk((int) $k->id);
            }
        };
        $byId = $all->keyBy('id');
        foreach ($taskIds as $tid) {
            $t = $byId->get($tid);
            if (! $t) {
                continue;
            }
            if (($kidsOf[$tid] ?? []) === []) {
                if ($t->status === 'completed') {
                    $done[] = $tid;
                } else {
                    $out[] = $tid;
                }
                continue;
            }
            $walk($tid);
        }
        $out = array_values(array_unique($out));
        $done = array_values(array_unique($done));
        abort_if(count($out) > self::MAX_MEMBERS, 422, __('Too many topics in one bundle (max :n).', ['n' => self::MAX_MEMBERS]));

        $parentId = null;
        if ($out !== []) {
            $memberTasks = collect($out)->map(fn ($id) => $byId->get($id))->filter()->values();
            $parentId = self::dominantParentId($memberTasks);
        }

        return ['member_ids' => $out, 'already_done' => $done, 'parent_id' => $parentId];
    }

    /**
     * Preview members with estimate, volume, scheduled elsewhere, breadcrumb.
     * Fixed query count: tasks(1) + projects(1) + speeds(2 max) + planitems(1).
     */
    public static function preview(User $user, array $taskIds, array $quantities = []): array
    {
        $exp = self::expandSelection($user, $taskIds);
        $ids = $exp['member_ids'];
        abort_if($ids === [], 422, __('No open topics to bundle.'));

        $tasks = Task::where('user_id', $user->id)->whereIn('id', $ids)
            ->with(['project:id,name,parent_id'])
            ->get()->keyBy('id');
        $ordered = collect($ids)->map(fn ($id) => $tasks->get($id))->filter()->values();

        $estimates = TaskEstimatorMany::estimateMany($user, $ordered, $quantities);
        $pathMap = Project::pathMap($user->id);

        // Nearest scheduled PlanItem/member per task (one query).
        $sched = PlanItem::forUser($user->id)
            ->where(function ($w) use ($ids) {
                $w->whereIn('task_id', $ids)
                    ->orWhereHas('members', fn ($q) => $q->whereIn('task_id', $ids));
            })
            ->whereDate('date', '>=', today()->toDateString())
            ->with('members:id,plan_item_id,task_id')
            ->orderBy('date')->orderBy('id')
            ->get();
        $schedByTask = [];
        foreach ($sched as $pi) {
            $keys = $pi->task_id ? [(int) $pi->task_id] : [];
            foreach ($pi->members as $m) {
                $keys[] = (int) $m->task_id;
            }
            foreach (array_unique($keys) as $tid) {
                $schedByTask[$tid] ??= $pi->date->toDateString();
            }
        }

        $members = [];
        $units = [];
        $totalQty = 0.0;
        $totalMin = 0;
        $unestimated = 0;
        foreach ($ordered as $t) {
            $est = $estimates[(int) $t->id] ?? ['minutes' => null, 'quantity' => null, 'unit_label' => null, 'source' => null, 'has_volume' => false];
            if (($est['minutes'] ?? null) === null) {
                $unestimated++;
            } else {
                $totalMin += (int) $est['minutes'];
            }
            if (($est['quantity'] ?? null) !== null) {
                $totalQty += (float) $est['quantity'];
                $units[$est['unit_label'] ?? ''] = true;
            }
            $members[] = [
                'task_id' => (int) $t->id,
                'title' => $t->title,
                'breadcrumb' => $t->project_id ? ($pathMap[(int) $t->project_id] ?? $t->project?->name) : null,
                'quantity' => $est['quantity'],
                'unit_label' => $est['unit_label'],
                'minutes' => $est['minutes'],
                'source' => $est['source'],
                'has_volume' => (bool) ($est['has_volume'] ?? false),
                'scheduled_elsewhere' => $schedByTask[(int) $t->id] ?? null,
                'status' => 'pending',
            ];
        }
        $singleUnit = count($units) === 1 ? array_key_first($units) : null;

        return [
            'members' => $members,
            'already_done' => $exp['already_done'],
            'members_count' => count($members),
            'total_quantity' => $singleUnit !== null ? round($totalQty, 1) : null,
            'quantity_unit' => $singleUnit !== null ? ($singleUnit !== '' ? $singleUnit : null) : null,
            'mixed_units' => $singleUnit === null && $totalQty > 0,
            'total_minutes' => $totalMin > 0 ? $totalMin : null,
            'unestimated_count' => $unestimated,
        ];
    }

    /** @param array<int,array{task_id:int,planned_quantity?:?float,planned_minutes?:?int}> $members */
    public static function create(User $user, string $date, ?string $period, ?string $start, ?string $end, ?int $zoneId, ?string $title, array $members, ?int $totalMinutes = null, ?string $weekStart = null, ?int $parentTaskId = null): PlanItem
    {
        abort_if($members === [], 422, __('A bundle needs at least one topic.'));
        abort_if(count($members) > self::MAX_MEMBERS, 422, __('Too many topics in one bundle (max :n).', ['n' => self::MAX_MEMBERS]));

        $taskIds = array_map(fn ($m) => (int) $m['task_id'], $members);
        $tasks = Task::where('user_id', $user->id)->whereIn('id', $taskIds)->get()->keyBy('id');
        // One batched parent check (was one query per member).
        abort_if(Task::whereIn('parent_id', $taskIds)->exists(), 422, __('Only leaf topics can join a bundle.'));
        foreach ($taskIds as $tid) {
            $t = $tasks->get($tid);
            abort_if(! $t, 403);
        }

        return DB::transaction(function () use ($user, $date, $period, $start, $end, $zoneId, $title, $members, $tasks, $totalMinutes, $weekStart, $parentTaskId) {
            $weekStart ??= WeeklyPlan::weekStartFor($date)->toDateString();
            // The box stands for one section: its parent task, never a member.
            $parentTaskId ??= self::dominantParentId($tasks->values());
            $title = $title ?: self::defaultTitle($tasks->values(), $parentTaskId);
            $plan = WeeklyPlan::firstOrCreate(
                ['user_id' => $user->id, 'week_start' => $weekStart],
                ['status' => WeeklyPlan::STATUS_DRAFT]
            );
            abort_unless($plan->contains($date), 422, __('The date is outside the selected week.'));

            $totals = self::distributeMinutes($members, $totalMinutes);
            $units = [];
            foreach ($totals as $row) {
                if (($row['planned_quantity'] ?? null) !== null) {
                    $units[$row['quantity_unit'] ?? ''] = true;
                }
            }
            $singleUnit = count($units) === 1 ? array_key_first($units) : null;
            $sumQty = array_sum(array_map(fn ($r) => (float) ($r['planned_quantity'] ?? 0), $totals));
            $sumMin = array_sum(array_map(fn ($r) => (int) ($r['planned_minutes'] ?? 0), $totals));

            $item = $plan->items()->create([
                'user_id' => $user->id,
                'task_id' => null,
                'parent_task_id' => $parentTaskId,
                'title' => $title,
                'date' => $date,
                'period' => $period,
                'start_time' => $start,
                'end_time' => $end,
                'day_zone_id' => $zoneId,
                'workout_day_id' => null,
                'is_bundle' => true,
                'expected_minutes' => $sumMin > 0 ? $sumMin : null,
                'expected_quantity' => $singleUnit !== null && $sumQty > 0 ? round($sumQty, 1) : null,
                'quantity_unit' => $singleUnit !== null && $singleUnit !== '' ? $singleUnit : null,
                'sort_order' => self::nextSortOrder($plan->id, $date, $period),
            ]);
            foreach ($totals as $i => $row) {
                $item->members()->create([
                    'user_id' => $user->id,
                    'task_id' => $row['task_id'],
                    'planned_quantity' => $row['planned_quantity'] ?? null,
                    'quantity_unit' => $row['quantity_unit'] ?? null,
                    'planned_minutes' => $row['planned_minutes'] ?? null,
                    'status' => 'pending',
                    'sort_order' => $i,
                ]);
            }

            return $item->fresh()->load(['members.task:id,title,project_id,status']);
        });
    }

    /**
     * Split a manual total (or per-member minutes) proportionally by quantity,
     * else equally. Single place for the rule (create + update).
     *
     * @param array<int,array{task_id:int,planned_quantity?:?float,quantity_unit?:?string,planned_minutes?:?int}> $members
     */
    public static function distributeMinutes(array $members, ?int $totalMinutes): array
    {
        if ($totalMinutes === null) {
            return array_values($members);
        }
        $weights = [];
        foreach ($members as $m) {
            $weights[] = isset($m['planned_quantity']) && (float) $m['planned_quantity'] > 0 ? (float) $m['planned_quantity'] : 1.0;
        }
        $sum = max(0.0001, array_sum($weights));
        $out = [];
        $acc = 0;
        foreach ($members as $i => $m) {
            $share = $i === count($members) - 1 ? $totalMinutes - $acc : (int) round($totalMinutes * $weights[$i] / $sum);
            $acc += $share;
            $m['planned_minutes'] = max(0, $share);
            $out[] = $m;
        }

        return $out;
    }

    /**
     * Add or remove topics of an open box (bundle).
     *
     * Rule: every topic of one box belongs to the same project, and — when the
     * box already sits under one section (parent task) — to that same section.
     * Kept members keep their planned values; new members get an estimate;
     * removed members are deleted. A folded single row of an added topic on the
     * same day is dropped so the box never shows it twice.
     */
    public static function syncMembers(User $user, PlanItem $item, array $taskIds): PlanItem
    {
        abort_if((int) $item->user_id !== (int) $user->id, 403);
        abort_if(! $item->is_bundle, 422, __('Not a box.'));
        abort_if($item->session_closed_at !== null, 422, __('This box is already closed.'));

        $taskIds = array_values(array_unique(array_filter(array_map('intval', $taskIds), fn ($v) => $v > 0)));
        abort_if($taskIds === [], 422, __('A box needs at least one topic.'));
        abort_if(count($taskIds) > self::MAX_MEMBERS, 422, __('Too many topics in one box (max :n).', ['n' => self::MAX_MEMBERS]));

        $tasks = Task::where('user_id', $user->id)->whereIn('id', $taskIds)->get(['id', 'title', 'parent_id', 'project_id'])->keyBy('id');
        abort_if($tasks->count() !== count($taskIds), 403);
        abort_if(Task::whereIn('parent_id', $taskIds)->exists(), 422, __('Only leaf topics can join a box.'));

        $projects = $tasks->pluck('project_id')->map(fn ($v) => $v === null ? null : (int) $v)->unique();
        abort_if($projects->count() > 1, 422, __('All topics of a box must belong to one project.'));

        $parents = $tasks->pluck('parent_id')->map(fn ($v) => $v === null ? null : (int) $v)->unique();
        abort_if($parents->count() > 1 && ! $parents->contains(null), 422, __('All topics of a box must belong to one section.'));

        $today = $item->date->toDateString();

        return DB::transaction(function () use ($user, $item, $taskIds, $tasks, $today) {
            $existing = $item->members()->get()->keyBy('task_id');
            $removed = $existing->keys()->map(fn ($v) => (int) $v)->diff($taskIds);
            foreach ($removed as $tid) {
                $member = $existing->get($tid);
                if ($member) {
                    $member->delete();
                }
            }

            $estimates = TaskEstimatorMany::estimateMany($user, $tasks->values());
            foreach ($taskIds as $i => $tid) {
                $member = $existing->get($tid);
                if ($member) {
                    $member->update(['sort_order' => $i]);

                    continue;
                }
                $est = $estimates[$tid] ?? [];
                $item->members()->create([
                    'user_id' => $user->id,
                    'task_id' => $tid,
                    'planned_quantity' => $est['quantity'] ?? null,
                    'quantity_unit' => $est['unit_label'] ?? null,
                    'planned_minutes' => $est['minutes'] ?? null,
                    'status' => 'pending',
                    'sort_order' => $i,
                ]);
            }

            // Fold untouched single rows of these topics into the box.
            PlanItem::forUser($user->id)
                ->whereDate('date', $today)
                ->where('id', '!=', $item->id)
                ->whereIn('task_id', $taskIds)
                ->whereNull('workout_day_id')
                ->where(function ($w) {
                    $w->whereNull('is_bundle')->orWhere('is_bundle', false);
                })
                ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
                ->where(function ($w) {
                    $w->whereNull('execution_status')->orWhere('execution_status', PlanItem::EXEC_NOT_STARTED);
                })
                ->whereDoesntHave('timeEntries')
                ->whereDoesntHave('dayLogs')
                ->delete();

            $members = $item->members()->get();
            $units = $members->pluck('quantity_unit')->filter()->unique();
            $item->update([
                'parent_task_id' => self::dominantParentId($tasks->values()),
                'expected_minutes' => (int) $members->sum('planned_minutes') ?: null,
                'expected_quantity' => $units->count() === 1 ? round((float) $members->sum('planned_quantity'), 1) : null,
                'quantity_unit' => $units->count() === 1 ? $units->first() : null,
            ]);

            return $item->fresh()->load('members.task:id,title,parent_id,project_id');
        });
    }

    /**
     * Open leaf topics that may still join this box (same project, same
     * section when it has one). Used by the today box editor.
     */
    public static function candidates(User $user, PlanItem $item, int $limit = 60): array
    {
        abort_if((int) $item->user_id !== (int) $user->id, 403);
        abort_if(! $item->is_bundle, 422, __('Not a box.'));

        $memberTasks = $item->members()->with('task:id,title,project_id,parent_id')->get()
            ->pluck('task')->filter();
        $memberIds = $memberTasks->pluck('id')->map(fn ($v) => (int) $v)->all();
        $parentIds = $memberTasks->pluck('parent_id')->filter()->unique();
        $parentId = $parentIds->count() === 1 ? (int) $parentIds->first() : null;
        $projectId = $memberTasks->pluck('project_id')->filter()->unique()->first();
        abort_if($parentId === null && $projectId === null, 422, __('This box has no project or section to look in.'));

        $rows = Task::where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->when($memberIds !== [], fn ($q) => $q->whereNotIn('id', $memberIds))
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))->from('tasks as kids')->whereColumn('kids.parent_id', 'tasks.id');
            })
            ->when($parentId !== null, fn ($q) => $q->where('parent_id', $parentId))
            ->when($parentId === null, fn ($q) => $q->where('project_id', $projectId))
            ->orderBy('sort_order')->orderBy('id')
            ->limit($limit)
            ->get(['id', 'title', 'parent_id']);

        $parents = Task::whereIn('id', $rows->pluck('parent_id')->filter()->unique()->all())
            ->pluck('title', 'id');

        return $rows->map(fn ($t) => [
            'id' => (int) $t->id,
            'title' => $t->title,
            'parent_title' => $t->parent_id ? ($parents[$t->parent_id] ?? null) : null,
        ])->values()->all();
    }

    /**
     * Default box name: the shared parent task, else the dominant project.
     * The topic count stays out of the title — the card subtitle shows it.
     *
     * @param  Collection  $tasks  member tasks with id, parent_id, project_id
     */
    public static function defaultTitle(Collection $tasks, ?int $parentTaskId = null): string
    {
        $parentTaskId ??= self::dominantParentId($tasks);
        if ($parentTaskId !== null) {
            $title = Task::where('id', $parentTaskId)->value('title');
            if (is_string($title) && trim($title) !== '') {
                return $title;
            }
        }
        $projectId = self::dominantProjectId($tasks);
        if ($projectId !== null) {
            $name = Project::where('id', $projectId)->value('name');
            if (is_string($name) && trim($name) !== '') {
                return $name;
            }
        }

        return __('Study bundle');
    }

    /**
     * Parent task shared by most members. Unique winner only; a tie is null.
     *
     * @param  Collection  $tasks  tasks with id, parent_id
     */
    public static function dominantParentId(Collection $tasks): ?int
    {
        $counts = [];
        foreach ($tasks as $t) {
            if ($t->parent_id === null) {
                continue;
            }
            $pid = (int) $t->parent_id;
            $counts[$pid] = ($counts[$pid] ?? 0) + 1;
        }

        return self::uniqueTop($counts);
    }

    /** Project shared by most members. Unique winner only; a tie is null. */
    private static function dominantProjectId(Collection $tasks): ?int
    {
        $counts = [];
        foreach ($tasks as $t) {
            if ($t->project_id === null) {
                continue;
            }
            $pid = (int) $t->project_id;
            $counts[$pid] = ($counts[$pid] ?? 0) + 1;
        }

        return self::uniqueTop($counts);
    }

    /** @param  array<int,int>  $counts */
    private static function uniqueTop(array $counts): ?int
    {
        if ($counts === []) {
            return null;
        }
        $top = array_keys($counts, max($counts), true);

        return count($top) === 1 ? (int) $top[0] : null;
    }

    private static function nextSortOrder(int $planId, string $date, ?string $period): int
    {
        $q = PlanItem::where('weekly_plan_id', $planId)->whereDate('date', $date);
        $period === null ? $q->whereNull('period') : $q->where('period', $period);

        return (int) ($q->max('sort_order') ?? -1) + 1;
    }
}

/**
 * Batched estimator for bundle previews (fixed query count).
 */
final class TaskEstimatorMany
{
    public static function estimateMany(User $user, Collection $tasks, array $quantities = []): array
    {
        $tasks = $tasks->values();
        if ($tasks->isEmpty()) {
            return [];
        }
        $resolved = ProjectMeasureResolver::forTasks($tasks);
        $speeds = StudySpeedService::forProjects($user, $tasks->pluck('project_id')->filter()->unique()->map(fn ($v) => (int) $v)->values()->all());
        $out = [];
        foreach ($tasks as $t) {
            $tid = (int) $t->id;
            $qty = array_key_exists($tid, $quantities) && $quantities[$tid] !== null ? (float) $quantities[$tid] : null;
            $volume = $qty ?? $t->volumeOrNull();
            $profile = $resolved[$tid] ?? null;
            $unit = $profile['unit_label'] ?? null;
            $kind = $profile['kind'] ?? null;
            $minutes = null;
            $source = null;
            if ($volume !== null && $volume > 0 && $profile !== null) {
                $minutes = self::minutesFromRate($kind, $volume, $profile);
                $source = $minutes !== null ? 'measure' : null;
            }
            if ($minutes === null && $volume !== null && $volume > 0) {
                $spd = $t->project_id ? ($speeds[(int) $t->project_id] ?? null) : null;
                $pph = $spd['pages_per_hour'] ?? null;
                if ($pph && in_array($spd['confidence'] ?? 'low', ['medium', 'high'], true)) {
                    $minutes = max(1, (int) round($volume / (float) $pph * 60));
                    $source = 'history';
                }
            }
            if ($minutes === null && $t->estimated_hours !== null && (float) $t->estimated_hours > 0) {
                $minutes = max(1, (int) round((float) $t->estimated_hours * 60));
                $source = 'task';
            }
            $out[$tid] = [
                'minutes' => $minutes,
                'quantity' => $volume !== null ? round($volume, 1) : null,
                'unit_label' => $unit,
                'source' => $source,
                'has_volume' => $volume !== null && $volume > 0,
            ];
        }

        return $out;
    }

    private static function minutesFromRate(?string $kind, float $volume, array $profile): ?int
    {
        if ($kind === 'checkoff') {
            $mpu = $profile['minutes_per_unit'] ?? null;

            return $mpu !== null && (float) $mpu > 0 ? max(1, (int) round($volume * (float) $mpu)) : null;
        }
        if ($kind === 'duration') {
            return max(1, (int) round($volume));
        }
        $rate = $profile['rate_per_hour'] ?? null;

        return $rate !== null && (float) $rate > 0 ? max(1, (int) round($volume / (float) $rate * 60)) : null;
    }
}
