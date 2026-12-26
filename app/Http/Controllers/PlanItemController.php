<?php

namespace App\Http\Controllers;

use App\Http\Requests\MovePlanItemRequest;
use App\Http\Requests\StorePlanItemRequest;
use App\Http\Requests\UpdatePlanItemRequest;
use App\Models\PlanItem;
use App\Models\DayZone;
use App\Models\PlanMove;
use App\Models\Project;
use App\Models\Task;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanItemController extends Controller
{
    /**
     * Server-side task search for the allocation picker.
     * Only the user's own open tasks in active projects.
     * Ordered exactly like the Tasks > Projects view:
     * project sort_order, then task sort_order, then id (ascending).
     * Supports ?q= for text search and ?project_id= to browse one
     * project subtree (e.g. open 6-1 inside autism and tick its tasks).
     */
    public function searchTasks(Request $request)
    {
        $user = Auth::user();
        $q = trim((string) $request->input('q', ''));
        $rawPid = $request->input('project_id');
        $isOrphanScope = ($rawPid === '0' || $rawPid === 0);
        $projectId = ($rawPid === null || $rawPid === '') ? null : (int) $rawPid;

        $allowedProjectIds = Project::activeIdsForUser($user->id);
        if ($projectId !== null && $projectId !== 0 && ! in_array($projectId, $allowedProjectIds, true)) {
            return response()->json(['ok' => true, 'tasks' => [], 'projects' => []]);
        }

        // When browsing a project, include its whole subtree (chapters,
        // sections, lessons) so 6-1 / 6-2 / 6-3 are reachable in one place.
        // project_id 0 = orphan folder (tasks without project only).
        $scopeIds = null;
        $orphanOnly = false;
        if ($isOrphanScope) {
            $orphanOnly = true;
        } elseif ($projectId !== null) {
            $root = Project::where('id', $projectId)->where('user_id', $user->id)->first();
            $scopeIds = $root ? $root->descendantProjectIds() : [$projectId];
        }

        $query = Task::where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->where(function ($w) use ($allowedProjectIds) {
                $w->whereNull('project_id')
                    ->orWhereIn('project_id', $allowedProjectIds);
            })
            ->with(['project:id,name,parent_id,sort_order', 'parent:id,title']);

        if ($scopeIds !== null) {
            $query->whereIn('project_id', $scopeIds);
        }
        if ($orphanOnly) {
            $query->whereNull('project_id');
        }

        if ($q !== '') {
            $query->where('title', 'like', "%{$q}%");
        }

        // Same order as Tasks page: project order first, then manual
        // task order (drag & drop = sort_order), then id. Never desc.
        $tasks = $query->get()->sort(fn ($a, $b) => (
            ((int) ($a->project?->sort_order ?? 999999) <=> (int) ($b->project?->sort_order ?? 999999))
            ?: ((int) ($a->sort_order ?? 0) <=> (int) ($b->sort_order ?? 0))
            ?: ((int) $a->id <=> (int) $b->id)
        ))->values()->take($projectId !== null || $q !== '' ? 100 : 20);

        // G1 picker fields: parent rows need an open-leaf count (one light
        // tree load, then pure-PHP counting; completed subtrees skipped).
        $lightKids = [];
        foreach (Task::where('user_id', $user->id)->get(['id', 'parent_id', 'status']) as $lt) {
            $lightKids[$lt->parent_id === null ? '__root' : (int) $lt->parent_id][] = $lt;
        }
        $openLeafCount = function (int $id) use (&$openLeafCount, $lightKids): int {
            $n = 0;
            foreach (($lightKids[$id] ?? []) as $kid) {
                if (($kid->status ?? null) === 'completed') {
                    continue;
                }
                $n += (($lightKids[(int) $kid->id] ?? []) === []) ? 1 : $openLeafCount((int) $kid->id);
            }

            return $n;
        };

        $pathMap = Project::pathMap($user->id);

        return response()->json([
            'ok' => true,
            'tasks' => $tasks->map(fn (Task $t) => [
                'id' => $t->id,
                'title' => $t->title,
                'project_id' => $t->project_id,
                'project' => $t->project?->name,
                'project_path' => $t->project_id ? ($pathMap[(int) $t->project_id] ?? $t->project?->name) : null,
                'parent_id' => $t->parent_id,
                'parent_title' => $t->parent?->title,
                'is_parent' => (($lightKids[(int) $t->id] ?? []) !== []) && $openLeafCount((int) $t->id) > 0,
                'open_subtask_count' => $openLeafCount((int) $t->id),
                'priority' => $t->priority,
                'status' => $t->status,
                'due_date' => $t->due_date?->toDateString(),
                'sort_order' => (int) ($t->sort_order ?? 0),
                'weight' => $t->weight !== null ? (float) $t->weight : null,
                'planned_pages' => $t->planned_pages !== null ? (float) $t->planned_pages : null,
                'volume' => $t->volume !== null ? (float) $t->volume : null,
                'estimated_hours' => $t->estimated_hours !== null ? (float) $t->estimated_hours : null,
            ])->values(),
        ]);
    }

    /**
     * Hierarchical browser for the allocation picker.
     * GET /plans/browse?project_id=X (null = roots).
     * Returns breadcrumb + direct child projects + direct tasks,
     * all in Tasks-page order (sort_order, id). Selection persists
     * client-side so ticks from 6-1 and 6-2 can be added together.
     */
    public function browse(Request $request)
    {
        $user = Auth::user();
        $raw = $request->input('project_id');
        $isOrphan = ($raw === '0' || $raw === 0);
        $projectId = ($raw === null || $raw === '') ? null : (int) $raw;

        $allowed = Project::activeIdsForUser($user->id);
        if ($projectId !== null && $projectId !== 0 && ! in_array($projectId, $allowed, true)) {
            return response()->json(['ok' => true, 'current' => null, 'breadcrumb' => [], 'child_projects' => [], 'tasks' => []]);
        }

        $noProjectLabel = __('No project');

        // Orphan folder contents: tasks without any project (tree order).
        if ($isOrphan) {
            $orphanTasks = Task::where('user_id', $user->id)
                ->where('status', '!=', 'completed')
                ->whereNull('project_id')
                ->with('parent:id,title')
                ->orderBy('sort_order')->orderBy('id')
                ->get();
            $byId = $orphanTasks->keyBy('id');
            $kidsOf = [];
            foreach ($orphanTasks as $t) {
                $pk = $t->parent_id === null ? '__root' : (int) $t->parent_id;
                if ($pk !== '__root' && ! $byId->has($pk)) {
                    $pk = '__root';
                }
                $kidsOf[$pk][] = $t;
            }
            foreach ($kidsOf as &$grp) {
                usort($grp, fn ($a, $b) => ((int) ($a->sort_order ?? 0) <=> (int) ($b->sort_order ?? 0)) ?: ((int) $a->id <=> (int) $b->id));
            }
            unset($grp);
            $ordered = [];
            $walkO = function ($pk, $depth) use (&$walkO, &$kidsOf, &$ordered) {
                foreach ($kidsOf[$pk] ?? [] as $t) {
                    $t->setAttribute('_depth', $depth);
                    $ordered[] = $t;
                    $walkO((int) $t->id, $depth + 1);
                }
            };
            $walkO('__root', 0);
            $cc = [];
            foreach ($orphanTasks as $t) {
                if ($t->parent_id !== null) {
                    $cc[(int) $t->parent_id] = ($cc[(int) $t->parent_id] ?? 0) + 1;
                }
            }
            $tasks = collect($ordered)->values()->map(fn (Task $t) => [
                'id' => $t->id,
                'title' => $t->title,
                'project_id' => null,
                'parent_id' => $t->parent_id,
                'parent_title' => $t->parent?->title,
                'depth' => (int) ($t->getAttribute('_depth') ?? 0),
                'priority' => $t->priority,
                'status' => $t->status,
                'due_date' => $t->due_date?->toDateString(),
                'sort_order' => (int) ($t->sort_order ?? 0),
                'weight' => $t->weight !== null ? (float) $t->weight : null,
                'planned_pages' => $t->planned_pages !== null ? (float) $t->planned_pages : null,
                'volume' => $t->volume !== null ? (float) $t->volume : null,
                'estimated_hours' => $t->estimated_hours !== null ? (float) $t->estimated_hours : null,
                'has_children' => ($cc[(int) $t->id] ?? 0) > 0,
                'children_count' => (int) ($cc[(int) $t->id] ?? 0),
            ])->values();

            return response()->json([
                'ok' => true,
                'current' => ['id' => 0, 'name' => $noProjectLabel, 'type' => 'orphan'],
                'breadcrumb' => [['id' => 0, 'name' => $noProjectLabel]],
                'child_projects' => [],
                'tasks' => $tasks,
            ]);
        }

        $current = null;
        $breadcrumb = [];
        if ($projectId !== null) {
            $current = Project::where('id', $projectId)->where('user_id', $user->id)->first(['id', 'name', 'parent_id', 'type']);
            if (! $current) {
                return response()->json(['ok' => true, 'current' => null, 'breadcrumb' => [], 'child_projects' => [], 'tasks' => []]);
            }
            // Ancestor chain root → parent via breadcrumb() (uses parent relation).
            $current->load('parent');
            foreach ($current->breadcrumb() as $anc) {
                $breadcrumb[] = ['id' => (int) $anc->id, 'name' => $anc->name];
            }
            $breadcrumb[] = ['id' => (int) $current->id, 'name' => $current->name];
        }

        $children = Project::where('user_id', $user->id)
            ->whereIn('id', $allowed)
            ->when($projectId === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $projectId))
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'name', 'parent_id', 'type', 'sort_order']);

        // Open-task counts per project subtree (for folder badges).
        // One grouped query for totals + dones, summed over descendants.
        $rows = Task::where('user_id', $user->id)
            ->where(function ($w) use ($allowed) {
                $w->whereNull('project_id')->orWhereIn('project_id', $allowed);
            })
            ->selectRaw('project_id, COUNT(*) as total, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as done', ['completed'])
            ->groupBy('project_id')
            ->get();
        $totalByPid = [];
        $doneByPid = [];
        foreach ($rows as $r) {
            $totalByPid[$r->project_id] = (int) $r->total;
            $doneByPid[$r->project_id] = (int) ($r->done ?? 0);
        }
        $allOpen = [];
        foreach ($totalByPid as $pid => $tot) {
            $allOpen[$pid] = $tot - ($doneByPid[$pid] ?? 0);
        }
        $childPayload = [];
        foreach ($children as $child) {
            $desc = $child->descendantProjectIds();
            $total = 0;
            $done = 0;
            foreach ($desc as $did) {
                $total += (int) ($totalByPid[$did] ?? 0);
                $done += (int) ($doneByPid[$did] ?? 0);
            }
            $open = $total - $done;
            $hasKids = Project::where('user_id', $user->id)->where('parent_id', $child->id)->exists();
            $childPayload[] = [
                'id' => (int) $child->id,
                'name' => $child->name,
                'type' => $child->type,
                'open_tasks' => $open,
                'total_tasks' => $total,
                'done_tasks' => $done,
                'progress' => $total > 0 ? (int) round($done / $total * 100) : 0,
                'has_children' => (bool) $hasKids,
            ];
        }

        // Direct tasks only — subtasks stay attached to their parent via depth.
        // Roots show ONLY folders (no mixed orphan rows): orphan tasks live
        // inside the dedicated "No project" folder (id 0).
        if ($projectId === null) {
            $orphanTotal = (int) ($totalByPid[null] ?? 0);
            // whereNull groups under null key differently; count directly.
            $orphanTotal = Task::where('user_id', $user->id)
                ->where('status', '!=', 'completed')
                ->whereNull('project_id')
                ->count();
            $orphanDone = 0;
            if ($orphanTotal > 0) {
                $childPayload[] = [
                    'id' => 0,
                    'name' => $noProjectLabel,
                    'type' => 'orphan',
                    'open_tasks' => (int) $orphanTotal,
                    'total_tasks' => (int) $orphanTotal,
                    'done_tasks' => 0,
                    'progress' => 0,
                    'has_children' => false,
                ];
            }

            return response()->json([
                'ok' => true,
                'current' => null,
                'breadcrumb' => [],
                'child_projects' => $childPayload,
                'tasks' => [],
            ]);
        }

        $taskQuery = Task::where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->where('project_id', $projectId)
            ->with('parent:id,title')
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        // Tree order exactly like Tasks page: parent then its subtree (DFS),
        // siblings by (sort_order, id). Flat sort_order alone mixes children
        // of different parents — DFS keeps 6-1 / 6-2 / chapters grouped.
        $byId = $taskQuery->keyBy('id');
        $kidsOf = [];
        foreach ($taskQuery as $t) {
            $pk = $t->parent_id === null ? '__root' : (int) $t->parent_id;
            // Orphaned parent (outside this project) treated as root.
            if ($pk !== '__root' && ! $byId->has($pk)) {
                $pk = '__root';
            }
            $kidsOf[$pk][] = $t;
        }
        foreach ($kidsOf as &$grp) {
            usort($grp, fn ($a, $b) => ((int) ($a->sort_order ?? 0) <=> (int) ($b->sort_order ?? 0)) ?: ((int) $a->id <=> (int) $b->id));
        }
        unset($grp);
        $ordered = [];
        $walkTask = function ($pk, $depth) use (&$walkTask, &$kidsOf, &$ordered) {
            foreach ($kidsOf[$pk] ?? [] as $t) {
                $t->setAttribute('_depth', $depth);
                $ordered[] = $t;
                $walkTask((int) $t->id, $depth + 1);
            }
        };
        $walkTask('__root', 0);
        $childrenCount = [];
        foreach ($taskQuery as $t) {
            if ($t->parent_id !== null) {
                $childrenCount[(int) $t->parent_id] = ($childrenCount[(int) $t->parent_id] ?? 0) + 1;
            }
        }
        // Depth within this project's task tree (for indent).
        // Completed sink already filtered; keep manual order, open first is implicit.
        $tasks = collect($ordered)->values()->map(fn (Task $t) => [
            'id' => $t->id,
            'title' => $t->title,
            'project_id' => $t->project_id,
            'parent_id' => $t->parent_id,
            'parent_title' => $t->parent?->title,
            'depth' => (int) ($t->getAttribute('_depth') ?? 0),
            'priority' => $t->priority,
            'status' => $t->status,
            'due_date' => $t->due_date?->toDateString(),
            'sort_order' => (int) ($t->sort_order ?? 0),
            'weight' => $t->weight !== null ? (float) $t->weight : null,
            'planned_pages' => $t->planned_pages !== null ? (float) $t->planned_pages : null,
            'volume' => $t->volume !== null ? (float) $t->volume : null,
            'estimated_hours' => $t->estimated_hours !== null ? (float) $t->estimated_hours : null,
            'has_children' => ($childrenCount[(int) $t->id] ?? 0) > 0,
            'children_count' => (int) ($childrenCount[(int) $t->id] ?? 0),
        ])->values();

        // Orphan count for root badge is tasks count itself.
        $curTotal = 0;
        $curDone = 0;
        if ($current) {
            foreach ($current->descendantProjectIds() as $did) {
                $curTotal += (int) ($totalByPid[$did] ?? 0);
                $curDone += (int) ($doneByPid[$did] ?? 0);
            }
        }
        $pathMap = Project::pathMap($user->id);
        return response()->json([
            'ok' => true,
            'current' => $current ? [
                'id' => (int) $current->id,
                'name' => $current->name,
                'type' => $current->type,
                'path' => $pathMap[(int) $current->id] ?? $current->name,
                'open_tasks' => $curTotal - $curDone,
                'total_tasks' => $curTotal,
                'progress' => $curTotal > 0 ? (int) round($curDone / $curTotal * 100) : 0,
            ] : null,
            'breadcrumb' => $breadcrumb,
            'child_projects' => $childPayload,
            'tasks' => $tasks,
        ]);
    }

    /**
     * Project tree for the allocation picker dropdown.
     * Same order as Tasks > Projects view (sort_order, id).
     */
    public function searchProjects()
    {
        $user = Auth::user();
        $projects = Project::where('user_id', $user->id)
            ->whereIn('id', Project::activeIdsForUser($user->id))
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'name', 'parent_id', 'type', 'sort_order']);
        $pathMap = Project::pathMap($user->id);
        $counts = Task::where('user_id', $user->id)
            ->where('status', '!=', 'completed')
            ->selectRaw('project_id, COUNT(*) as c')
            ->groupBy('project_id')
            ->pluck('c', 'project_id');

        return response()->json([
            'ok' => true,
            'projects' => $projects->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'path' => $pathMap[(int) $p->id] ?? $p->name,
                'depth' => substr_count($pathMap[(int) $p->id] ?? $p->name, '/'),
                'type' => $p->type,
                'open_tasks' => (int) ($counts[$p->id] ?? 0),
            ])->values(),
        ]);
    }

    /**
     * G1: unified add-to-plan endpoint. Parents auto-bundle, same-parent
     * leaves group into one bundle, unrelated leaves stay single items.
     */
    public function add(Request $request)
    {
        $user = Auth::user();
        $data = $request->validate([
            'task_ids' => 'required|array|min:1|max:200',
            'task_ids.*' => ['integer'],
            'date' => 'required|date',
            'day_zone_id' => ['nullable', 'integer'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            'period' => ['nullable', \Illuminate\Validation\Rule::in(StorePlanItemRequest::periodKeys())],
            'mode' => ['nullable', \Illuminate\Validation\Rule::in(['auto', 'single', 'bundle'])],
            'expected_minutes' => 'nullable|integer|min:1|max:10080',
        ]);

        $items = \App\Services\Plan\AddToPlanService::add(
            $user,
            $data['task_ids'],
            Carbon::parse($data['date'])->toDateString(),
            $data['day_zone_id'] ?? null,
            $data['start_time'] ?? null,
            $data['end_time'] ?? null,
            $data['mode'] ?? 'auto',
            $data['period'] ?? null,
            $data['expected_minutes'] ?? null
        );

        $this->forgetGoalWeekCard($user, $data['date']);

        $goalShares = null;
        if ($activeGoal = \App\Models\Goal::forUser($user->id)->active()->first()) {
            $goalShares = \App\Services\Goals\GoalShareService::forWeek($user, $activeGoal, WeeklyPlan::weekStartFor($data['date']));
        }

        $payload = collect($items)->map(function ($item) use ($goalShares) {
            $item->load(['task:id,title,project_id,status,parent_id', 'task.project:id,name', 'members.task:id,title']);

            return array_merge($this->serialize($item), [
                'is_bundle' => (bool) $item->is_bundle,
                'html' => view('plans.week._item', ['item' => $item, 'goalShares' => $goalShares])->render(),
            ]);
        })->values();

        return response()->json([
            'ok' => true,
            'items' => $payload,
            'count' => $payload->count(),
            'bundle' => $payload->contains('is_bundle', true),
            'message' => __('Saved.'),
        ], 201);
    }

    public function store(StorePlanItemRequest $request)
    {
        $user = Auth::user();
        $data = $request->validated();

        $plan = WeeklyPlan::firstOrCreate(
            [
                'user_id' => $user->id,
                'week_start' => WeeklyPlan::weekStartFor($data['week_start'])->toDateString(),
            ],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );

        $date = Carbon::parse($data['date'])->toDateString();
        abort_unless($plan->contains($date), 422, __('The date is outside the selected week.'));

        // Zone is the source of truth: when only a zone is picked, mirror its
        // legacy period so the card lands in the matching day group.
        if (! empty($data['day_zone_id']) && empty($data['period'])) {
            $zone = DayZone::where('id', $data['day_zone_id'])->where('user_id', $user->id)->first();
            if ($zone && $zone->legacy_period) {
                $data['period'] = $zone->legacy_period;
            }
        }

        // G1: a parent task becomes a bundle (or its single remaining leaf)
        // instead of a plain single-task card.
        if (! empty($data['task_id']) && Task::where('parent_id', $data['task_id'])->exists()) {
            $created = \App\Services\Plan\AddToPlanService::add(
                $user,
                [(int) $data['task_id']],
                $date,
                $data['day_zone_id'] ?? null,
                $data['start_time'] ?? null,
                $data['end_time'] ?? null,
                'auto',
                $data['period'] ?? null
            );
            abort_if($created === [], 422, __('No open topics to bundle.'));
            $item = $created[0];
        } else {
            $item = $plan->items()->create([
            'user_id' => $user->id,
            'task_id' => $data['task_id'] ?? null,
            'title' => isset($data['title']) ? trim($data['title']) ?: null : null,
            'date' => $date,
            'period' => $data['period'] ?? null,
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'day_zone_id' => $data['day_zone_id'] ?? null,
            'workout_day_id' => $data['workout_day_id'] ?? null,
            'expected_minutes' => $data['expected_minutes'] ?? null,
            'expected_quantity' => $data['expected_quantity'] ?? null,
            'quantity_unit' => isset($data['quantity_unit']) ? trim($data['quantity_unit']) ?: null : null,
            'sort_order' => $this->nextSortOrder($plan->id, $date, $data['period'] ?? null),
            ]);
        }

        $item->load(['task:id,title,project_id,status', 'task.project:id,name']);

        $this->forgetGoalWeekCard($user, $data['week_start']);

        // S1′: the structured write mirrors onto the task's execution day.
        \App\Services\Plan\TaskSchedulingService::syncTaskFromItem($item->fresh());

        $goalShares = null;
        if ($activeGoal = \App\Models\Goal::forUser($user->id)->active()->first()) {
            $goalShares = \App\Services\Goals\GoalShareService::forWeek($user, $activeGoal, \App\Models\WeeklyPlan::weekStartFor($data['date']));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'item' => $this->serialize($item),
                'items' => [array_merge($this->serialize($item), ['is_bundle' => (bool) $item->is_bundle])],
                'bundle' => (bool) $item->is_bundle,
                'html' => view('plans.week._item', ['item' => $item, 'goalShares' => $goalShares])->render(),
            ], 201);
        }

        return redirect()
            ->route('plans.week.index', ['weekStart' => $plan->week_start->toDateString()])
            ->with('success', __('Activity allocated.'));
    }

    /**
     * Bulk allocate several tasks to the same day/period with one click.
     * Each task becomes its own PlanItem (one card per task), preserving
     * the order the user ticked them in.
     */
    public function storeBulk(Request $request)
    {
        $user = Auth::user();
        $data = $request->validate([
            'week_start' => 'required|date',
            'date' => 'required|date',
            'period' => ['nullable', \Illuminate\Validation\Rule::in(StorePlanItemRequest::periodKeys())],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i', 'after:start_time'],
            'day_zone_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('day_zones', 'id')->where('user_id', $user->id)],
            'expected_minutes' => 'nullable|integer|min:1|max:10080',
            'expected_quantity' => 'nullable|numeric|gt:0|max:99999999.99',
            'quantity_unit' => 'nullable|string|max:30',
            'task_ids' => 'required|array|min:1|max:50',
            'task_ids.*' => ['integer', \Illuminate\Validation\Rule::exists('tasks', 'id')->where('user_id', $user->id)],
        ]);

        $plan = WeeklyPlan::firstOrCreate(
            [
                'user_id' => $user->id,
                'week_start' => WeeklyPlan::weekStartFor($data['week_start'])->toDateString(),
            ],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );

        $date = Carbon::parse($data['date'])->toDateString();
        abort_unless($plan->contains($date), 422, __('The date is outside the selected week.'));

        if (! empty($data['day_zone_id']) && empty($data['period'])) {
            $zone = DayZone::where('id', $data['day_zone_id'])->where('user_id', $user->id)->first();
            if ($zone && $zone->legacy_period) {
                $data['period'] = $zone->legacy_period;
            }
        }

        // Only open tasks in active projects (or no project) can be allocated.
        $allowedIds = Project::activeIdsForUser($user->id);
        $tasks = Task::where('user_id', $user->id)
            ->whereIn('id', $data['task_ids'])
            ->where('status', '!=', 'completed')
            ->where(fn ($w) => $w->whereNull('project_id')->orWhereIn('project_id', $allowedIds))
            ->get()->keyBy('id');
        abort_if($tasks->isEmpty(), 422, __('No valid tasks selected.'));

        $orderedIds = collect($data['task_ids'])->map(fn ($v) => (int) $v)->filter(fn ($id) => $tasks->has($id))->values()->all();
        $needsService = Task::whereIn('parent_id', $orderedIds)->exists()
            || $tasks->filter(fn ($t) => $t->parent_id)->groupBy('parent_id')->contains(fn ($g) => $g->count() >= 2);

        $created = [];
        if ($needsService) {
            // G1: parents / same-parent siblings auto-bundle via the unified service.
            $created = \App\Services\Plan\AddToPlanService::add($user, $orderedIds, $date, $data['day_zone_id'] ?? null, $data['start_time'] ?? null, $data['end_time'] ?? null, 'auto', $data['period'] ?? null);
        } else {
        DB::transaction(function () use ($plan, $user, $date, $data, $tasks, &$created) {
            foreach ($data['task_ids'] as $tid) {
                $task = $tasks->get($tid);
                if (! $task) {
                    continue;
                }
                $created[] = $plan->items()->create([
                    'user_id' => $user->id,
                    'task_id' => $task->id,
                    'title' => null,
                    'date' => $date,
                    'period' => $data['period'] ?? null,
                    'start_time' => $data['start_time'] ?? null,
                    'end_time' => $data['end_time'] ?? null,
                    'day_zone_id' => $data['day_zone_id'] ?? null,
                    'expected_minutes' => $data['expected_minutes'] ?? null,
                    'expected_quantity' => $data['expected_quantity'] ?? null,
                    'quantity_unit' => isset($data['quantity_unit']) ? trim($data['quantity_unit']) ?: null : null,
                    'sort_order' => $this->nextSortOrder($plan->id, $date, $data['period'] ?? null),
                ]);
            }
        });
        }

        $this->forgetGoalWeekCard($user, $data['week_start']);

        // S1′: every structured write mirrors onto the task's execution day.
        foreach ($created as $item) {
            \App\Services\Plan\TaskSchedulingService::syncTaskFromItem($item->fresh());
        }

        $goalShares = null;
        if ($activeGoal = \App\Models\Goal::forUser($user->id)->active()->first()) {
            $goalShares = \App\Services\Goals\GoalShareService::forWeek($user, $activeGoal, WeeklyPlan::weekStartFor($date));
        }

        foreach ($created as $item) {
            $item->load(['task:id,title,project_id,status', 'task.project:id,name']);
        }

        return response()->json([
            'ok' => true,
            'count' => count($created),
            'bundle' => collect($created)->contains(fn ($i) => (bool) $i->is_bundle),
            'html' => view('plans.week._bulk-items', ['items' => $created, 'goalShares' => $goalShares])->render(),
            'items' => collect($created)->map(fn ($i) => array_merge($this->serialize($i), ['is_bundle' => (bool) $i->is_bundle]))->values(),
        ], 201);
    }

    public function update(UpdatePlanItemRequest $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        abort_if($item->is_bundle, 422, __('Bundles are edited via the bundle editor.'));
        $data = $request->validated();
        $oldTaskId = $item->task_id ? (int) $item->task_id : null;

        $date = Carbon::parse($data['date'])->toDateString();
        $period = $data['period'] ?? null;
        $dateChanged = $date !== $item->date->toDateString();
        $periodChanged = $period !== $item->period;
        $oldWeek = WeeklyPlan::weekStartFor($item->date);

        DB::transaction(function () use ($request, $item, $data, $date, $period, $dateChanged, $periodChanged) {
            if ($dateChanged || $periodChanged) {
                // Moving across weeks re-homes the item (transactional).
                $targetWeek = WeeklyPlan::weekStartFor($date)->toDateString();
                $targetPlan = $item->weekly_plan_id;
                if ($targetWeek !== $item->plan->week_start->toDateString()) {
                    $targetPlan = WeeklyPlan::firstOrCreate(
                        ['user_id' => $item->user_id, 'week_start' => $targetWeek],
                        ['status' => WeeklyPlan::STATUS_DRAFT]
                    )->id;
                }

                $item->moves()->create([
                    'from_date' => $item->date->toDateString(),
                    'to_date' => $date,
                    'from_period' => $item->period,
                    'to_period' => $period,
                    'move_type' => PlanMove::TYPE_MOVE,
                ]);

                $item->weekly_plan_id = $targetPlan;
                $item->date = $date;
                $item->period = $period;
                $item->sort_order = $this->nextSortOrder($targetPlan, $date, $period, $item->id);
            }

            $item->task_id = $data['task_id'] ?? null;
            $item->title = isset($data['title']) ? trim($data['title']) ?: null : null;
            // Partial-update semantics: fields the client did not send keep
            // their values (the week modal has no zone/time inputs for every
            // row — resaving must not wipe the clock or detach workouts).
            // An explicit null still clears (exists() is true for nulls).
            if ($request->exists('start_time')) {
                $item->start_time = $data['start_time'] ?? null;
            }
            if ($request->exists('end_time')) {
                $item->end_time = $data['end_time'] ?? null;
            }
            if ($request->exists('day_zone_id')) {
                $item->day_zone_id = $data['day_zone_id'] ?? null;
            } elseif ($periodChanged && $period !== null) {
                // Period edited without a zone: mirror it so day and week
                // views keep agreeing (same rule as move()).
                if ($mirrorZone = $this->mirrorZoneForPeriod($item->user_id, $period, $date)) {
                    $item->day_zone_id = $mirrorZone->id;
                }
            }
            if ($request->exists('workout_day_id')) {
                $item->workout_day_id = $data['workout_day_id'] ?? null;
            }
            $item->expected_minutes = $data['expected_minutes'] ?? null;
            $item->expected_quantity = $data['expected_quantity'] ?? null;
            $item->quantity_unit = isset($data['quantity_unit']) ? trim($data['quantity_unit']) ?: null : null;
            $item->save();
        });

        $item->refresh()->load(['task:id,title,project_id,status', 'task.project:id,name']);
        // S1′: mirror onto the task; a changed-away task re-derives its day.
        \App\Services\Plan\TaskSchedulingService::syncTaskFromItem($item->fresh());
        if ($oldTaskId && $oldTaskId !== (int) ($item->task_id ?? 0)) {
            $oldTask = Task::where('id', $oldTaskId)->where('user_id', Auth::id())->first();
            if ($oldTask) {
                \App\Services\Plan\TaskSchedulingService::syncDueDateFromItems(Auth::user(), $oldTask);
            }
        }
        $this->forgetGoalWeekCard(Auth::user(), $oldWeek);
        try {
            $this->forgetGoalWeekCard(Auth::user(), Carbon::parse($data['date']));
        } catch (\Throwable $e) {
        }

        $goalShares = null;
        if ($activeGoal = \App\Models\Goal::forUser(Auth::id())->active()->first()) {
            $goalShares = \App\Services\Goals\GoalShareService::forWeek(Auth::user(), $activeGoal, \App\Models\WeeklyPlan::weekStartFor($item->date));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'item' => $this->serialize($item),
                'html' => view('plans.week._item', ['item' => $item, 'goalShares' => $goalShares])->render(),
                'weekStart' => $item->plan->week_start->toDateString(),
                'moved' => $dateChanged || $periodChanged,
            ]);
        }

        return redirect()
            ->route('plans.week.index', ['weekStart' => $item->plan->week_start->toDateString()])
            ->with('success', __('Allocation updated.'));
    }

    /**
     * Move an item to another date/period/zone with optional clock times.
     * No-op moves (same date, period, times and zone) create no history.
     * Every real change writes one PlanMove with from/to date, period,
     * time and zone. Times never cross midnight (validated).
     */
    public function move(MovePlanItemRequest $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        $data = $request->validated();

        $date = Carbon::parse($data['date'])->toDateString();
        $period = $data['period'] ?? null;
        $zone = null;
        if (array_key_exists('to_zone_id', $data)) {
            if ($data['to_zone_id'] !== null) {
                $zone = DayZone::where('id', $data['to_zone_id'])->where('user_id', $item->user_id)->first();
                abort_if(! $zone, 422, __('Invalid day zone.'));
                // Zone is the source of truth; the legacy period mirrors it read-only.
                $period = $zone->legacy_period;
            }
            $zoneId = $data['to_zone_id'];
        } else {
            $zone = $item->day_zone_id ? DayZone::where('id', $item->day_zone_id)->where('user_id', $item->user_id)->first() : null;
            $zoneId = $item->day_zone_id;
            if (array_key_exists('period', $data) && $data['period'] !== null && $data['period'] !== $item->period) {
                // Week-board drops carry only a period: mirror it to the
                // matching zone so day and week views never disagree.
                if ($mirror = $this->mirrorZoneForPeriod($item->user_id, $data['period'], $date)) {
                    $zone = $mirror;
                    $zoneId = $mirror->id;
                }
            }
            $period = array_key_exists('period', $data) ? $data['period'] : $item->period;
        }

        [$start, $end] = $this->resolveMoveTimes($item, $data, $zone, $zoneId);

        if ($date === $item->date->toDateString()
            && $period === $item->period
            && $this->clock($start) === $this->clock($item->start_time)
            && $this->clock($end) === $this->clock($item->end_time)
            && (int) ($zoneId ?? 0) === (int) ($item->day_zone_id ?? 0)) {
            return response()->json(['ok' => true, 'moved' => false]);
        }

        $move = null;
        $targetPlanId = $item->weekly_plan_id;
        $sourcePlanId = $item->weekly_plan_id;
        $oldWeek = WeeklyPlan::weekStartFor($item->date);

        DB::transaction(function () use ($item, $date, $period, $start, $end, $zoneId, $data, &$move, &$targetPlanId) {
            $targetWeek = WeeklyPlan::weekStartFor($date)->toDateString();
            if ($targetWeek !== $item->plan->week_start->toDateString()) {
                $targetPlanId = WeeklyPlan::firstOrCreate(
                    ['user_id' => $item->user_id, 'week_start' => $targetWeek],
                    ['status' => WeeklyPlan::STATUS_DRAFT]
                )->id;
            }

            $move = $item->moves()->create([
                'from_date' => $item->date->toDateString(),
                'to_date' => $date,
                'from_period' => $item->period,
                'to_period' => $period,
                'from_time' => $this->clock($item->start_time),
                'to_time' => $this->clock($start),
                'from_zone_id' => $item->day_zone_id,
                'to_zone_id' => $zoneId,
                'move_type' => $data['move_type'] ?? PlanMove::TYPE_MOVE,
                'reason' => $data['reason'] ?? null,
            ]);

            $item->update([
                'weekly_plan_id' => $targetPlanId,
                'date' => $date,
                'period' => $period,
                'start_time' => $start,
                'end_time' => $end,
                'day_zone_id' => $zoneId,
                'sort_order' => $this->nextSortOrder($targetPlanId, $date, $period, $item->id),
            ]);
        });

        $item->refresh();
        // S1′: the item moved — the task's execution day follows it.
        \App\Services\Plan\TaskSchedulingService::syncTaskFromItem($item->fresh());
        $this->forgetGoalWeekCard(Auth::user(), $oldWeek);
        try {
            $this->forgetGoalWeekCard(Auth::user(), Carbon::parse($date));
        } catch (\Throwable $e) {
        }

        return response()->json([
            'ok' => true,
            'moved' => true,
            'cross_week' => $targetPlanId !== $sourcePlanId,
            'weekStart' => $item->plan->week_start->toDateString(),
            'date' => $item->date->toDateString(),
            'period' => $item->period,
            'start_time' => $this->clock($item->start_time),
            'end_time' => $this->clock($item->end_time),
            'day_zone_id' => $item->day_zone_id,
            'move_id' => $move?->id,
        ]);
    }

    /**
     * One-click carry to the next actionable day (tomorrow at the earliest).
     * Mirrors the needs-attention backlog pattern: history + carried state.
     */
    public function carry(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        abort_unless($item->isPending(), 422, __('Only pending items can be decided.'));
        abort_if($item->workout_day_id !== null, 422, __('Workout blocks cannot be carried.'));
        $data = $request->validate(['reason' => 'nullable|string|max:2000']);

        $target = max($item->date->toDateString(), today()->toDateString());
        $date = Carbon::parse($target)->addDay()->toDateString();

        $this->rehome($item, $date, PlanMove::TYPE_CARRY, $data['reason'] ?? 'carry');
        $item->update(['decision_status' => PlanItem::DECISION_CARRIED]);
        // S1′: carried item stays the task's execution day.
        \App\Services\Plan\TaskSchedulingService::syncTaskFromItem($item->fresh());
        $this->forgetGoalWeekCard(Auth::user(), $target);
        $this->forgetGoalWeekCard(Auth::user(), $date);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'date' => $item->fresh()->date->toDateString()]);
        }

        return back()->with('success', __('Carried to tomorrow.'));
    }

    /**
     * Pull a pending future item into today (optional zone/times allowed).
     * Only the move is recorded; no over-plan metric is derived here.
     */
    public function pullForward(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        abort_unless($item->isPending(), 422, __('Only pending items can be decided.'));
        abort_if($item->workout_day_id !== null, 422, __('Workout blocks cannot be pulled forward.'));
        abort_unless($item->date->toDateString() > today()->toDateString(), 422, __('Only future items can be pulled forward.'));
        $data = $request->validate([
            'period' => ['nullable', \Illuminate\Validation\Rule::in(StorePlanItemRequest::periodKeys())],
            'to_start_time' => ['nullable', 'date_format:H:i'],
            'to_end_time' => ['nullable', 'date_format:H:i', 'after:to_start_time'],
            'to_zone_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('day_zones', 'id')->where('user_id', Auth::id())],
            'reason' => 'nullable|string|max:2000',
        ]);

        $zone = null;
        if (! empty($data['to_zone_id'])) {
            $zone = DayZone::where('id', $data['to_zone_id'])->where('user_id', $item->user_id)->first();
            abort_if(! $zone, 422, __('Invalid day zone.'));
        }
        $zoneId = array_key_exists('to_zone_id', $data) ? $data['to_zone_id'] : $item->day_zone_id;
        $period = $zone ? $zone->legacy_period : (array_key_exists('period', $data) ? $data['period'] : $item->period);
        [$start, $end] = $this->resolveMoveTimes($item, $data, $zone, $zoneId);

        $date = today()->toDateString();
        $oldWeek = WeeklyPlan::weekStartFor($item->date);
        $this->rehome($item, $date, PlanMove::TYPE_MOVE, $data['reason'] ?? 'pull_forward', [
            'period' => $period, 'start_time' => $start, 'end_time' => $end, 'day_zone_id' => $zoneId,
        ]);
        // S1′: pulled item becomes today's execution day.
        \App\Services\Plan\TaskSchedulingService::syncTaskFromItem($item->fresh());
        $this->forgetGoalWeekCard(Auth::user(), $oldWeek);
        $this->forgetGoalWeekCard(Auth::user(), $date);

        return response()->json(['ok' => true, 'date' => $item->fresh()->date->toDateString()]);
    }

    /**
     * Move an item across weeks: history row + re-homed allocation.
     */
    private function rehome(PlanItem $item, string $date, string $moveType, ?string $reason, array $extra = []): PlanMove
    {
        $targetPlanId = $item->weekly_plan_id;
        $targetWeek = WeeklyPlan::weekStartFor($date)->toDateString();
        if ($targetWeek !== $item->plan->week_start->toDateString()) {
            $targetPlanId = WeeklyPlan::firstOrCreate(
                ['user_id' => $item->user_id, 'week_start' => $targetWeek],
                ['status' => WeeklyPlan::STATUS_DRAFT]
            )->id;
        }

        $move = null;
        DB::transaction(function () use ($item, $date, $moveType, $reason, $extra, $targetPlanId, &$move) {
            $move = $item->moves()->create([
                'from_date' => $item->date->toDateString(),
                'to_date' => $date,
                'from_period' => $item->period,
                'to_period' => $extra['period'] ?? $item->period,
                'from_time' => $this->clock($item->start_time),
                'to_time' => $this->clock($extra['start_time'] ?? $item->start_time),
                'from_zone_id' => $item->day_zone_id,
                'to_zone_id' => $extra['day_zone_id'] ?? $item->day_zone_id,
                'move_type' => $moveType,
                'reason' => $reason,
            ]);

            $item->update(array_merge([
                'weekly_plan_id' => $targetPlanId,
                'date' => $date,
                'sort_order' => $this->nextSortOrder($targetPlanId, $date, $extra['period'] ?? $item->period, $item->id),
            ], $extra));
        });

        return $move;
    }

    /**
     * Resolve the post-move clock times:
     * - explicit to_* wins; otherwise the current times are kept;
     * - entering a new zone without explicit times auto-fits the clock
     *   into the zone (duration preserved, lands at zone start); only a
     *   duration that cannot fit clears the clock for manual set;
     * - an explicit start without end extends by expected_minutes
     *   (midnight crossing is rejected, zones never span midnight).
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function resolveMoveTimes(PlanItem $item, array $data, ?DayZone $zone, mixed $zoneId): array
    {
        $startGiven = array_key_exists('to_start_time', $data) && $data['to_start_time'] !== null;
        $endGiven = array_key_exists('to_end_time', $data) && $data['to_end_time'] !== null;

        $start = $startGiven ? $data['to_start_time'] : $this->clock($item->start_time);
        $end = $endGiven ? $data['to_end_time'] : $this->clock($item->end_time);

        $zoneChanged = (int) ($zoneId ?? 0) !== (int) ($item->day_zone_id ?? 0);
        if ($zoneChanged && ! $startGiven && ! $endGiven && $zone && $start !== null) {
            $zStart = $this->clock($zone->start_time);
            $zEnd = $this->clock($zone->end_time);
            if ($zStart !== null && $zEnd !== null && ($start < $zStart || $start >= $zEnd)) {
                // Auto-fit into the new zone, preserving duration: the moved
                // card lands at the zone start instead of losing its time.
                // Only when it cannot fit is the clock cleared for manual set.
                $duration = $item->expected_minutes
                    ? (int) $item->expected_minutes
                    : ($end !== null ? $this->diffMinutes($start, $end) : null);
                $fitEnd = $duration ? $this->addMinutes($zStart, $duration) : null;
                if ($fitEnd !== null && $fitEnd <= $zEnd) {
                    $start = $zStart;
                    $end = $fitEnd;
                } elseif ($duration === null) {
                    $start = $zStart;
                    $end = null;
                } else {
                    $start = null;
                    $end = null;
                }
            }
        }

        if ($startGiven && ! $endGiven && $item->expected_minutes) {
            $derived = $this->addMinutes($start, (int) $item->expected_minutes);
            abort_if($derived === null, 422, __('The derived end time crosses midnight. Set an explicit end time.'));
            $end = $derived;
        }

        return [$start, $end];
    }

    private function addMinutes(string $clock, int $minutes): ?string
    {
        $total = ((int) substr($clock, 0, 2)) * 60 + ((int) substr($clock, 3, 2)) + $minutes;
        if ($total >= 24 * 60) {
            return null;
        }

        return sprintf('%02d:%02d', intdiv($total, 60), $total % 60);
    }

    private function diffMinutes(string $start, string $end): ?int
    {
        $span = ((int) substr($end, 0, 2)) * 60 + ((int) substr($end, 3, 2))
            - (((int) substr($start, 0, 2)) * 60 + ((int) substr($start, 3, 2)));

        return $span > 0 ? $span : null;
    }

    /**
     * First active zone carrying the given legacy period, preferring one
     * applicable on the date. Used to mirror week-board period drops/edits
     * onto zones so both views agree.
     */
    private function mirrorZoneForPeriod(int $userId, string $period, string $date): ?DayZone
    {
        $candidates = DayZone::where('user_id', $userId)
            ->where('is_active', true)
            ->where('legacy_period', $period)
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        return $candidates->first(fn (DayZone $z) => $z->applicableOn(Carbon::parse($date)))
            ?? $candidates->first();
    }

    private function clock(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i');
        }

        return substr(trim((string) $value), 0, 5);
    }

    /**
     * Persist drag & drop order inside one date+zone group.
     * Zone grouping is primary; the legacy date+period grouping still
     * passes so old boards keep working. Reordering never touches the
     * task and creates no move history.
     */
    public function reorder(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.id' => 'required|integer',
            'items.*.sort_order' => 'required|integer|min:0|max:99999',
        ]);

        $items = PlanItem::forUser(Auth::id())
            ->whereIn('id', collect($data['items'])->pluck('id'))
            ->get()->keyBy('id');

        if ($items->isEmpty()) {
            return response()->json(['ok' => false], 422);
        }

        // One date is mandatory; the group may be one zone or one period.
        $dates = $items->map(fn ($i) => $i->date->toDateString())->unique();
        $periods = $items->map(fn ($i) => (string) ($i->period ?? ''))->unique();
        $zones = $items->map(fn ($i) => (string) ($i->day_zone_id ?? ''))->unique();
        abort_if($dates->count() > 1 || ($zones->count() > 1 && $periods->count() > 1), 422, __('Reordering is only allowed within one day and zone.'));

        $updated = 0;
        foreach ($data['items'] as $row) {
            $item = $items->get($row['id']);
            if (! $item) {
                continue;
            }
            $item->sort_order = $row['sort_order'];
            $item->save();
            $updated++;
        }
        if ($items->isNotEmpty()) {
            $this->forgetGoalWeekCard(Auth::id(), $items->first()->date);
        }

        return response()->json(['ok' => true, 'updated' => $updated]);
    }

    public function destroy(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);

        if ($item->workout_day_id !== null) {
            // Workout blocks are never hard-deleted: cancelling keeps the
            // history and stops ensureBlocks from regenerating the slot.
            $reason = $request->input('reason');
            DB::transaction(function () use ($item, $reason) {
                $item->moves()->create([
                    'from_date' => $item->date->toDateString(),
                    'to_date' => $item->date->toDateString(),
                    'from_period' => $item->period,
                    'to_period' => $item->period,
                    'from_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
                    'to_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
                    'from_zone_id' => $item->day_zone_id,
                    'to_zone_id' => $item->day_zone_id,
                    'move_type' => PlanMove::TYPE_CANCEL,
                    'reason' => $reason,
                ]);
                $item->update(['decision_status' => PlanItem::DECISION_CANCELLED]);
            });
            $this->forgetGoalWeekCard(Auth::user(), $item->date);

            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'cancelled' => true]);
            }

            return redirect()
                ->route('plans.week.index', ['weekStart' => $item->plan->week_start->toDateString()])
                ->with('success', __('Workout block cancelled.'));
        }

        $week = $item->plan->week_start->toDateString();
        $linkedTask = $item->task_id
            ? \App\Models\Task::where('id', $item->task_id)->where('user_id', Auth::id())->first()
            : null;
        // Deleting an allocation never deletes the task (FK is nullOnDelete
        // in the other direction). Linked time entries and day logs survive
        // too — their plan_item_id is nulled, preserving the actuals.
        $item->delete();
        // The task's execution day follows its remaining allocations; with
        // none left the due date no longer pulls it into this day.
        if ($linkedTask) {
            \App\Services\Plan\TaskSchedulingService::syncDueDateFromItems(Auth::user(), $linkedTask);
        }
        $this->forgetGoalWeekCard(Auth::user(), $week);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()
            ->route('plans.week.index', ['weekStart' => $week])
            ->with('success', __('Allocation removed.'));
    }

    /**
     * Append-only movement history of one item, newest last.
     * Includes clock times and zone endpoints (A4).
     */
    public function history(PlanItem $item)
    {
        $this->authorizeItem($item);

        return response()->json([
            'ok' => true,
            'moves' => $item->moves()->with(['fromZone:id,name', 'toZone:id,name'])->orderBy('id')->get()->map(fn (PlanMove $m) => [
                'id' => $m->id,
                'from_date' => $m->from_date?->toDateString(),
                'to_date' => $m->to_date?->toDateString(),
                'from_period' => $m->from_period,
                'to_period' => $m->to_period,
                'from_time' => $m->from_time ? substr((string) $m->from_time, 0, 5) : null,
                'to_time' => $m->to_time ? substr((string) $m->to_time, 0, 5) : null,
                'from_zone' => $m->fromZone ? ['id' => $m->fromZone->id, 'name' => $m->fromZone->name] : null,
                'to_zone' => $m->toZone ? ['id' => $m->toZone->id, 'name' => $m->toZone->name] : null,
                'move_type' => $m->move_type,
                'reason' => $m->reason,
                'at' => $m->created_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    private function authorizeItem(PlanItem $item): void
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if($item->plan === null || $item->plan->user_id !== Auth::id(), 403);
    }

    /** R5.7: plan writes refresh the cached goal card (planned side). */
    private function forgetGoalWeekCard(mixed $user, mixed $weekish): void
    {
        try {
            $userId = $user instanceof \App\Models\User ? (int) $user->id : (int) $user;
            $u = $user instanceof \App\Models\User ? $user : \App\Models\User::find($userId);
            if (! $u) {
                return;
            }
            $goal = \App\Models\Goal::forUser($userId)->active()->first();
            if (! $goal) {
                return;
            }
            $week = $weekish instanceof Carbon
                ? WeeklyPlan::weekStartFor($weekish)
                : WeeklyPlan::weekStartFor((string) $weekish);
            \App\Services\Goals\GoalWeekCardService::forget($u, $goal, $week);
        } catch (\Throwable $e) {
        }
    }

    private function nextSortOrder(int $planId, string $date, ?string $period, ?int $exceptId = null): int
    {
        $query = PlanItem::where('weekly_plan_id', $planId)
            ->whereDate('date', $date);

        if ($period === null) {
            $query->whereNull('period');
        } else {
            $query->where('period', $period);
        }

        if ($exceptId !== null) {
            $query->where('id', '!=', $exceptId);
        }

        return (int) ($query->max('sort_order') ?? -1) + 1;
    }

    private function serialize(PlanItem $item): array
    {
        return [
            'id' => $item->id,
            'title' => $item->task?->title ?? $item->title,
            'task_id' => $item->task_id,
            'project' => $item->task?->project?->name,
            'task_status' => $item->task?->status,
            'date' => $item->date->toDateString(),
            'period' => $item->period,
            'start_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
            'end_time' => $item->end_time ? substr((string) $item->end_time, 0, 5) : null,
            'day_zone_id' => $item->day_zone_id,
            'expected_minutes' => $item->expected_minutes,
            'expected_quantity' => $item->expected_quantity !== null ? (float) $item->expected_quantity : null,
            'quantity_unit' => $item->quantity_unit,
            'decision_status' => $item->decision_status,
        ];
    }
}
