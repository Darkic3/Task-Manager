<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Services\LawEventService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TaskController extends Controller
{
    public function index(?Project $project = null)
    {
        return view('tasks.index', $this->buildIndexData($project));
    }

    /**
     * Render a single view fragment (kanban/list/tree/chapters/projects)
     * for lazy-loading on the tasks page, avoiding a full 5-view render.
     */
    public function viewFragment(Request $request, ?Project $project = null, string $view = 'projects')
    {
        $allowed = ['kanban', 'list', 'tree', 'chapters', 'projects'];
        abort_unless(in_array($view, $allowed, true), 404);

        return view('tasks._view-fragment', array_merge(
            $this->buildIndexData($project),
            ['view' => $view]
        ));
    }

    /**
     * Lazy-load completed tasks for a given project (or "no project" when
     * project_id is missing/0). Returns rendered chapter rows (first page)
     * plus pagination metadata, so the Projects view can keep completed tasks
     * out of the initial page payload.
     */
    public function completedTasks(Request $request)
    {
        $user = Auth::user();

        $rawProjectId = $request->input('project_id');
        if ($rawProjectId === null || $rawProjectId === '' || $rawProjectId === 0 || $rawProjectId === '0') {
            $projectId = null;
        } else {
            $projectId = (int) $rawProjectId;
            abort_unless(
                Project::where('id', $projectId)->where('user_id', $user->id)->exists(),
                404
            );
        }

        $page = max(1, (int) $request->input('page', 1));
        $perPage = 5;

        $tasks = Task::where('user_id', $user->id)
            ->where('status', 'completed')
            ->when($projectId === null, fn ($q) => $q->whereNull('project_id'), fn ($q) => $q->where('project_id', $projectId))
            ->with(['project:id,name,slug', 'childrenRecursive'])
            ->get();

        $flat = $tasks;
        $taskIds = $flat->pluck('id')->map(fn ($v) => (string) $v)->all();
        $idSet = array_flip($taskIds);

        // Roots = completed tasks whose parent is not in the completed set.
        $roots = $flat->filter(function ($t) use ($idSet) {
            if ($t->parent_id === null) {
                return true;
            }
            return ! isset($idSet[(string) $t->parent_id]);
        })->values();

        $roots = $roots->sort(function ($a, $b) {
            $av = $a->completed_at ?? $a->updated_at;
            $bv = $b->completed_at ?? $b->updated_at;
            if ($av == $bv) {
                return (int) $b->id <=> (int) $a->id;
            }
            return $bv <=> $av;
        })->values();

        $total = $roots->count();
        $pageRoots = $roots->forPage($page, $perPage)->values();

        $grouped = $flat->groupBy('parent_id');

        $html = view('tasks._completed-list', [
            'roots'   => $pageRoots,
            'grouped' => $grouped,
            'projectId' => $projectId,
        ])->render();

        return response()->json([
            'ok'        => true,
            'html'      => $html,
            'page'      => $page,
            'per_page'  => $perPage,
            'total'     => $total,
            'has_more'  => ($page * $perPage) < $total,
        ]);
    }

    private function buildIndexData(?Project $project = null): array
    {
        $user = Auth::user();

        // Load every project up front so we can resolve *ancestor* status:
        // a sub-project / chapter / lesson inherits closed (or completed)
        // from any ancestor, even when its own status is still open/active.
        $allProjects = Project::where('user_id', $user->id)
            ->get(['id', 'name', 'slug', 'status', 'parent_id', 'type', 'sort_order']);

        $activeProjectIds = Project::activeIdsForUser($user->id);

        if ($project) {
            // Show tasks for a specific project (closed projects still accessible directly)
            $tasks = Task::where('user_id', $user->id)
                ->where('project_id', $project->id)
                ->with(['project:id,name,slug', 'childrenRecursive'])
                ->orderBy('sort_order')->orderBy('id')
                ->get()
                ->groupBy('status');
        } else {
            // Show all tasks — exclude tasks from completed/closed projects AND
            // from any project whose ancestor is completed/closed.
            $tasks = Task::where('user_id', $user->id)
                ->where(function ($query) use ($activeProjectIds) {
                    $query->whereIn('project_id', $activeProjectIds)
                        ->orWhereNull('project_id');
                })
                ->with(['project:id,name,slug', 'childrenRecursive'])
                ->orderBy('sort_order')->orderBy('id')
                ->get()
                ->groupBy('status');
        }

        $allTasks = collect($tasks)->flatten();
        $withoutVolume = (bool) request()->boolean('without_volume');
        if ($withoutVolume && $allTasks->isNotEmpty()) {
            $resolvedMap = \App\Services\Measure\ProjectMeasureResolver::forTasks($allTasks);
            $hasVolume = function ($t) use ($resolvedMap) {
                $kind = $resolvedMap[(int) $t->id]['kind'] ?? null;
                if ($kind === 'reading') {
                    return $t->planned_pages !== null;
                }

                return $t->volume !== null;
            };
            $tasks = collect($tasks)->map(fn ($group) => collect($group)->reject($hasVolume)->values())->all();
            $allTasks = collect($tasks)->flatten();
        }
        $taskRoots = $allTasks->filter(fn ($t) => $t->parent_id === null)->values();

        // Only show projects whose tasks are actually loaded (exclude completed & closed
        // projects and any descendant of a completed/closed project).
        // parent_id/type/sort_order are needed to render the Projects view as a
        // nested tree (parent project -> chapters -> lessons) instead of a flat list.
        $projects = $allProjects
            ->whereIn('id', $activeProjectIds)
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->values();

        // ── Project tree helpers for the nested Projects view ──
        $projectById = $projects->keyBy('id');
        $projectChildren = [];
        $projectRoots = [];
        foreach ($projects as $p) {
            if ($p->parent_id !== null && isset($projectById[$p->parent_id])) {
                $projectChildren[$p->parent_id][] = $p;
            } else {
                $projectRoots[] = $p;
            }
        }

        // Direct task counts per project (every row counts, subtasks included).
        $directTotal = [];
        $directDone = [];
        foreach ($allTasks as $t) {
            if ($t->project_id === null) {
                continue;
            }
            $pid = (int) $t->project_id;
            $directTotal[$pid] = ($directTotal[$pid] ?? 0) + 1;
            if ($t->status === 'completed') {
                $directDone[$pid] = ($directDone[$pid] ?? 0) + 1;
            }
        }

        // Aggregate (subtree) counts + descendant id map, post-order walk.
        $projectAggregates = [];
        $projectDescendants = [];
        $walk = function ($node) use (&$walk, &$projectChildren, &$directTotal, &$directDone, &$projectAggregates, &$projectDescendants) {
            $id = (int) $node->id;
            $total = $directTotal[$id] ?? 0;
            $done = $directDone[$id] ?? 0;
            $desc = [(string) $id];
            foreach ($projectChildren[$id] ?? [] as $child) {
                $sub = $walk($child);
                $total += $sub['total'];
                $done += $sub['done'];
                foreach ($projectDescendants[(int) $child->id] as $d) {
                    $desc[] = (string) $d;
                }
            }
            $desc = array_values(array_unique($desc));
            $projectAggregates[$id] = ['total' => $total, 'done' => $done, 'open' => $total - $done];
            $projectDescendants[$id] = $desc;

            return ['total' => $total, 'done' => $done];
        };
        foreach ($projectRoots as $root) {
            $walk($root);
        }
        // Orphaned cycles / unreachable nodes (defensive): treat as roots.
        foreach ($projects as $p) {
            if (! isset($projectAggregates[(int) $p->id])) {
                $walk($p);
                $projectRoots[] = $p;
            }
        }

        // Flattened hierarchical options for the project filter dropdown.
        $projectOptions = [];
        $flatten = function ($nodes, $depth = 0, $path = []) use (&$flatten, &$projectChildren, &$projectOptions) {
            foreach ($nodes as $node) {
                $id = (int) $node->id;
                $crumbs = array_merge($path, [$node->name]);
                $projectOptions[] = ['id' => $id, 'name' => $node->name, 'depth' => $depth, 'path' => implode(' / ', $crumbs)];
                $flatten($projectChildren[$id] ?? [], $depth + 1, $crumbs);
            }
        };
        $flatten($projectRoots);

        // K4: plan schedule chips (direct + bundle memberships), one batched round.
        $taskSchedules = \App\Services\Plan\TaskScheduleService::forTasks(
            $user, $allTasks->pluck('id')->map(fn ($v) => (int) $v)->all()
        );

        return compact('tasks', 'taskRoots', 'projects', 'project', 'projectRoots', 'projectChildren', 'projectAggregates', 'projectDescendants', 'projectOptions', 'withoutVolume', 'taskSchedules');
    }

    public function create()
    {
        $projects = Auth::user()->projects()->get();
        return view('tasks.create', compact('projects'));
    }

    public function store(Request $request, ?Project $project = null)
    {
        // Inline subtask forms post project_id "" when the parent has no
        // project — normalize to null so the `exists` rule doesn't 422.
        $rawProjectId = $request->input('project_id');
        if ($rawProjectId === 0 || $rawProjectId === '0' || $rawProjectId === '') {
            $request->merge(['project_id' => null]);
        }

        $data = $request->validate([
            'project_id' => ['nullable', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|date',
            'priority' => 'required|in:low,medium,high',
            'status' => 'nullable|in:to_do,in_progress,on_hold,in_review,completed',
            'estimated_hours' => 'nullable|numeric|min:0',
            'est_hours' => 'nullable|integer|min:0|max:999',
            'est_minutes' => 'nullable|integer|min:0|max:59',
            'parent_id' => 'nullable|integer|exists:tasks,id',
            'weight' => 'nullable|numeric|min:0|max:99',
            'planned_pages' => 'nullable|numeric|min:0|max:9999',
            'volume' => 'nullable|numeric|min:0|max:10000000',
            'auto_weight' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $this->resolveParent($request->input('parent_id'), $request->input('project_id'), Auth::id());

        $data = $this->normalizeVolume($data);

        $data['estimated_hours'] = Task::combineEstimate($data['est_hours'] ?? null, $data['est_minutes'] ?? null, $data['estimated_hours'] ?? null);
        unset($data['est_hours'], $data['est_minutes']);

        $data['user_id'] = Auth::id();
        $data['status'] = $data['status'] ?? 'to_do';

        $task = Task::create($data);
        $task->reopenCompletedAncestors();

        // S1′: a due_date at creation also plants the structured counterpart.
        if (! empty($data['due_date'])) {
            \App\Services\Plan\TaskSchedulingService::schedule(
                Auth::user(), $task->fresh(), $task->due_date, ['source' => 'tasks.store']
            );
            $task->refresh();
        }

        // Inline "add subtask" forms on the task show/edit pages pass
        // redirect_to=parent so the user stays on the parent task.
        if ($request->input('redirect_to') === 'parent' && ! empty($data['parent_id'])) {
            return redirect()->route('tasks.show', $data['parent_id'])->with('success', __('Subtask created successfully.'));
        }

        // Redirect based on context
        if ($project) {
            return redirect()->route('projects.tasks.index', $project)->with('success', __('Task created successfully.'));
        } else {
            return redirect()->route('tasks.index')->with('success', __('Task created successfully.'));
        }
    }

    /**
     * Lightning-fast inline task creation (project section quick-add):
     * title only, sensible defaults, returns rendered row + card HTML
     * so every view stays in sync without a reload.
     */
    public function quickStore(Request $request)
    {
        // The "No project" section posts project_id 0/"0" (data-ch-project="0" is
        // truthy in JS, so it survives the `|| null` fallback). Normalize every
        // "no project" marker to null before validation, otherwise the `exists`
        // rule rejects it with a 422.
        $rawProjectId = $request->input('project_id');
        if ($rawProjectId === 0 || $rawProjectId === '0' || $rawProjectId === '') {
            $request->merge(['project_id' => null]);
        }

        $data = $request->validate([
            'title' => 'required|string|max:255',
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'status' => 'nullable|in:to_do,in_progress,on_hold,in_review,completed',
        ]);

        $projectId = $data['project_id'] ?? null;

        $task = Task::create([
            'title' => $data['title'],
            'project_id' => $projectId,
            'user_id' => Auth::id(),
            'priority' => 'medium',
            'status' => $data['status'] ?? 'to_do',
            'weight' => 1,
            'auto_weight' => true,
        ]);
        $task->reopenCompletedAncestors();

        $task = Task::where('id', $task->id)->with(['user:id,name', 'project:id,name'])->withCount('children')->first();
        $rootId = 'p-'.($task->project_id ?? 'none');

        return response()->json([
            'ok' => true,
            'id' => $task->id,
            'status' => $task->status,
            'project_id' => $task->project_id,
            'rowHtml' => view('tasks._chapter-row', [
                'task' => $task, 'grouped' => collect(), 'depth' => 0, 'rootId' => $rootId,
            ])->render(),
            'cardHtml' => view('tasks._card', ['task' => $task])->render(),
            'listHtml' => view('tasks._list-row', ['task' => $task])->render(),
            'treeHtml' => view('tasks._tree-node', ['task' => $task, 'depth' => 0])->render(),
        ]);
    }

    public function show(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);
        $task->load(['user:id,name', 'project:id,name,slug', 'checklistItems', 'parent:id,title', 'childrenRecursive', 'timeEntries']);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'task' => [
                    'id' => $task->id,
                    'title' => $task->title,
                    'description' => $task->description,
                    'priority' => $task->priority,
                    'status' => $task->status,
                    'due_date' => $task->due_date ? $task->due_date->format('Y-m-d') : null,
                    'due_date_formatted' => $task->due_date ? $task->due_date->format('M d, Y') : null,
                    'estimated_hours' => $task->estimated_hours,
                    'est_hours' => floor($task->estimated_hours ?? 0),
                    'est_minutes' => round((($task->estimated_hours ?? 0) - floor($task->estimated_hours ?? 0)) * 60),
                    'project_id' => $task->project_id,
                    'project' => $task->project,
                    'parent_id' => $task->parent_id,
                    'parent' => $task->parent,
                    'checklist_items' => $task->checklistItems,
                    'children' => $task->childrenRecursive,
                    'created_at_human' => $task->created_at->diffForHumans(),
                    'show_url' => route('tasks.show', $task),
                    'edit_url' => route('tasks.edit', $task),
                    'update_url' => route('tasks.update', $task),
                    'destroy_url' => route('tasks.destroy', $task),
                ]
            ]);
        }

        $linkedNotes = \App\Models\Note::ofUser((int) Auth::id())
            ->linkedTo(\App\Models\Task::class, (int) $task->id)
            ->notArchived()
            ->with(['labels'])
            ->chronological('desc')
            ->limit(20)
            ->get();

        $noteLinks = \App\Models\NoteLink::where('linkable_type', \App\Models\Task::class)
            ->where('linkable_id', (int) $task->id)
            ->whereHas('note', fn ($q) => $q->where('user_id', Auth::id()))
            ->with(['note:id,title,updated_at'])
            ->get();

        $recentNotes = \App\Models\Note::ofUser((int) Auth::id())
            ->notArchived()
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get(['id', 'title']);

        $planStats = \App\Services\Study\TaskPlanStatsService::forTask(Auth::user(), $task);
        $studySpeed = \App\Services\Study\StudySpeedService::forTask(Auth::user(), $task, 'reading');

        // K4: plan schedules (direct + bundle memberships, subtree included).
        $scheduleIds = array_merge([$task->id], $task->children->pluck('id')->map(fn ($v) => (int) $v)->all());
        $schedules = \App\Services\Plan\TaskScheduleService::forTasks(Auth::user(), $scheduleIds);
        $taskSchedule = $schedules[$task->id] ?? ['schedules' => [], 'next' => null, 'count' => 0];

        return view('tasks.show', compact('task', 'linkedNotes', 'recentNotes', 'noteLinks', 'planStats', 'studySpeed', 'taskSchedule', 'schedules'));
    }

    public function edit(Request $request, Task $task)
    {
        $projects = Auth::user()->projects()->get();
        $exclude = array_merge([$task->id], $this->descendantIds($task));
        $parentOptions = Task::where('user_id', $task->user_id)
            ->when($task->project_id !== null,
                fn ($query) => $query->where('project_id', $task->project_id),
                fn ($query) => $query->whereNull('project_id'))
            ->whereNotIn('id', $exclude)
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'title', 'parent_id']);

        // Back target: explicit ?return_to= wins; otherwise the page we came
        // from (tasks index / project tasks / task show); never the edit page.
        $editUrl = route('tasks.edit', $task);
        $requested = $request->query('return_to', $request->query('back'));
        $previous = url()->previous();
        $candidate = $requested ?: ($previous !== $editUrl ? $previous : null);
        $backUrl = $this->safeBackUrl($candidate, route('tasks.show', $task), $request);
        if ($this->samePath($backUrl, $editUrl)) {
            $backUrl = route('tasks.show', $task);
        }

        return view('tasks.edit', compact('task', 'projects', 'parentOptions', 'backUrl'));
    }

    public function update(Request $request, Task $task)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|date',
            'priority' => 'required|in:low,medium,high',
            'status' => 'required|in:to_do,in_progress,on_hold,in_review,completed',
            'estimated_hours' => 'nullable|numeric|min:0',
            'est_hours' => 'nullable|integer|min:0|max:999',
            'est_minutes' => 'nullable|integer|min:0|max:59',
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'parent_id' => 'nullable|integer|exists:tasks,id',
            'weight' => 'nullable|numeric|min:0|max:99',
            'planned_pages' => 'nullable|numeric|min:0|max:9999',
            'volume' => 'nullable|numeric|min:0|max:10000000',
            'auto_weight' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $targetProjectId = array_key_exists('project_id', $data) ? $data['project_id'] : $task->project_id;
        $this->resolveParent($request->input('parent_id'), $targetProjectId, Auth::id(), $task->id);

        $data = $this->normalizeVolume($data, $targetProjectId);

        $data['estimated_hours'] = Task::combineEstimate($data['est_hours'] ?? null, $data['est_minutes'] ?? null, $data['estimated_hours'] ?? null);
        unset($data['est_hours'], $data['est_minutes']);
        $data['completed_at'] = ($data['status'] ?? null) === 'completed'
            ? ($task->completed_at ?? now())
            : null;

        if ($data['status'] === 'completed' && $task->hasIncompleteDescendants()) {
            abort(422, __('Complete all subtasks before completing this task.'));
        }

        $task->update($data);
        // S1′: due_date edits flow through the single scheduling point.
        if (array_key_exists('due_date', $data)) {
            if ($data['due_date']) {
                \App\Services\Plan\TaskSchedulingService::schedule(
                    Auth::user(), $task->fresh(), $data['due_date'], ['source' => 'tasks.update']
                );
                $task->refresh();
            } else {
                \App\Services\Plan\TaskSchedulingService::clear(Auth::user(), $task->fresh());
                $task->refresh();
            }
        }
        if ($task->wasChanged('parent_id')) {
            $task->reopenCompletedAncestors();
        }        if ($data['status'] !== 'completed') {
            $task->reopenCompletedAncestors();
        }

        app(LawEventService::class)->syncTaskTree($task);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'message' => __('Task updated successfully'),
                'task' => $task->fresh(['project:id,name,slug', 'checklistItems'])
            ]);
        }

        // Return to where the edit was opened from when a safe target was given.
        $backUrl = $this->safeBackUrl($request->input('return_to'), route('tasks.show', $task), $request);
        if ($this->samePath($backUrl, route('tasks.edit', $task))) {
            $backUrl = route('tasks.show', $task);
        }

        return redirect()->to($backUrl)->with('success', __('Task updated successfully.'));
    }

    public function destroy(Request $request, Task $task)
    {
        app(LawEventService::class)->removeTaskEvents($task);
        $task->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => __('Task deleted successfully.')]);
        }

        return redirect()->route('tasks.index')->with('success', __('Task deleted successfully.'));
    }

    public function reorder(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array',
            'items.*.id' => 'required|integer',
            'items.*.parent_id' => 'nullable|integer',
            'items.*.sort_order' => 'nullable|integer|min:0',
        ]);

        $tasks = Task::where('user_id', Auth::id())
            ->whereIn('id', collect($data['items'])->pluck('id')->all())
            ->get()->keyBy('id');

        foreach ($data['items'] as $item) {
            $task = $tasks->get($item['id']);
            if (! $task) {
                continue;
            }

            $parentId = $item['parent_id'] ?? null;
            if ($parentId) {
                try {
                    $this->resolveParent($parentId, $task->project_id, Auth::id(), $task->id);
                } catch (HttpException $e) {
                    continue;
                }
                $task->parent_id = $parentId;
            } else {
                $task->parent_id = null;
            }
            $task->sort_order = $item['sort_order'] ?? 0;
            $task->save();
            $task->reopenCompletedAncestors();
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Move a task to another project (chapter/lesson) and/or parent + position.
     * Used by drag & drop on the project Structure page.
     */
    public function move(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        $data = $request->validate([
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'parent_id' => 'nullable|integer|exists:tasks,id',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $targetProjectId = array_key_exists('project_id', $data) ? $data['project_id'] : $task->project_id;
        // Switching projects drops the old (cross-project) parent unless one is given.
        $parentId = array_key_exists('parent_id', $data)
            ? $data['parent_id']
            : ((int) $targetProjectId === (int) $task->project_id ? $task->parent_id : null);

        $this->resolveParent($parentId, $targetProjectId, Auth::id(), $task->id);

        $task->project_id = $targetProjectId;
        $task->parent_id = $parentId;
        $task->sort_order = array_key_exists('sort_order', $data) && $data['sort_order'] !== null
            ? $data['sort_order']
            : (int) Task::where('user_id', Auth::id())
                ->where('project_id', $targetProjectId)
                ->when($parentId, fn ($q) => $q->where('parent_id', $parentId), fn ($q) => $q->whereNull('parent_id'))
                ->where('id', '!=', $task->id)
                ->max('sort_order') + 1;
        $task->save();
        $task->reopenCompletedAncestors();
        app(LawEventService::class)->syncTaskTree($task);

        return response()->json(['ok' => true, 'task_id' => $task->id, 'project_id' => $task->project_id]);
    }

    /**
     * Map the generic "volume" input onto the right column:
     * reading-kind → planned_pages (S1 compat, volume kept null);
     * otherwise → volume. Explicit planned_pages always wins.
     */
    private function normalizeVolume(array $data, ?int $projectId = null): array
    {
        if (! array_key_exists('volume', $data)) {
            return $data;
        }
        $volume = $data['volume'];
        unset($data['volume']);
        if ($volume === null || $volume === '') {
            return $data;
        }
        $kind = null;
        try {
            if ($projectId !== null) {
                $p = \App\Models\Project::where('user_id', Auth::id())->find($projectId);
                $kind = $p ? \App\Services\Measure\ProjectMeasureResolver::forProject($p)['kind'] ?? null : null;
            }
        } catch (\Throwable $e) {
            $kind = null;
        }
        if ($kind === 'reading' && empty($data['planned_pages'])) {
            $data['planned_pages'] = $volume;
        } else {
            $data['volume'] = $volume;
        }

        return $data;
    }

    /**
     * Ensure the proposed parent belongs to the same project (or has none,
     * matching the child) + user and does not create a cycle.
     */
    private function resolveParent($parentId, ?int $projectId, int $userId, ?int $selfId = null): void
    {
        if (! $parentId) {
            return;
        }
        if ($selfId && (int) $parentId === (int) $selfId) {
            abort(422, 'A task cannot be its own parent.');
        }

        $parent = Task::where('id', $parentId)
            ->where('user_id', $userId)
            ->when($projectId !== null,
                fn ($query) => $query->where('project_id', $projectId),
                fn ($query) => $query->whereNull('project_id'))
            ->first();
        abort_if(! $parent, 422, 'Invalid parent task.');

        $current = $parent;
        $guard = 0;
        while ($current && $guard++ < 100) {
            if ($selfId && (int) $current->id === (int) $selfId) {
                abort(422, 'Cannot move a task under its own descendant.');
            }
            $current = $current->parent_id ? Task::find($current->parent_id) : null;
        }
    }

    private function descendantIds(Task $task): array
    {
        $ids = [];
        $stack = $task->children()->pluck('id')->all();
        $guard = 0;
        while (! empty($stack) && $guard++ < 1000) {
            $id = array_pop($stack);
            $ids[] = $id;
            foreach (Task::where('parent_id', $id)->pluck('id')->all() as $childId) {
                $stack[] = $childId;
            }
        }

        return $ids;
    }

    /**
     * Hosts a return URL may point to: the current request host (covers
     * custom local domains like task-manager.test when APP_URL is localhost)
     * plus the configured app host. Anything else is rejected.
     */
    private function trustedReturnHosts(Request $request): array
    {
        $hosts = [strtolower($request->getHost())];
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if (is_string($appHost) && $appHost !== '') {
            $hosts[] = strtolower($appHost);
        }

        return array_values(array_unique(array_filter($hosts)));
    }

    /**
     * Allow only same-origin return URLs (absolute with a trusted host, or
     * root-relative paths) — never open redirects.
     */
    private function safeBackUrl(?string $url, string $fallback, ?Request $request = null): string
    {
        if (is_string($url) && $url !== '') {
            $hosts = $request
                ? $this->trustedReturnHosts($request)
                : array_filter([strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))]);
            $parts = parse_url($url);
            if (isset($parts['host'])) {
                if (in_array(strtolower($parts['host']), $hosts, true)) {
                    return $url;
                }
            } elseif (isset($parts['path']) && str_starts_with($parts['path'], '/') && ! str_starts_with($parts['path'], '//')) {
                return $url;
            }
        }

        return $fallback;
    }

    /**
     * Compare two URLs by path only (ignores query string / host).
     */
    private function samePath(string $a, string $b): bool
    {
        $pa = parse_url($a, PHP_URL_PATH);
        $pb = parse_url($b, PHP_URL_PATH);

        return is_string($pa) && is_string($pb) && rtrim($pa, '/') === rtrim($pb, '/');
    }

    /**
     * Bulk status change for the current user's own tasks.
     */
    public function bulkUpdate(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'integer',
            'status' => 'required|in:to_do,in_progress,on_hold,in_review,completed',
        ]);

        $tasks = Task::where('user_id', Auth::id())
            ->whereIn('id', $data['ids'])
            ->get();

        if ($data['status'] === 'completed') {
            $completingIds = $tasks->modelKeys();
            foreach ($tasks as $task) {
                if ($task->hasIncompleteDescendants($completingIds)) {
                    abort(422, __('Complete all subtasks before completing this task.'));
                }
            }
        }

        foreach ($tasks as $task) {
            $task->status = $data['status'];
            $task->completed_at = $data['status'] === 'completed'
                ? ($task->completed_at ?? now())
                : null;
            $task->save();
            if ($data['status'] !== 'completed') {
                $task->reopenCompletedAncestors();
            }
            app(LawEventService::class)->syncTaskTree($task);
        }

        return response()->json(['ok' => true, 'updated' => $tasks->count()]);
    }

    /**
     * Bulk delete for the current user's own tasks.
     */
    public function bulkDestroy(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'integer',
        ]);

        $ids = Task::where('user_id', Auth::id())
            ->whereIn('id', $data['ids'])
            ->pluck('id')
            ->all();

        \App\Models\LawEvent::where('linkable_type', Task::class)
            ->whereIn('linkable_id', $ids)
            ->where('source', \App\Models\LawEvent::SOURCE_AUTO)
            ->delete();

        $count = Task::where('user_id', Auth::id())
            ->whereIn('id', $data['ids'])
            ->delete();

        return response()->json(['ok' => true, 'deleted' => $count]);
    }

    /**
     * Bulk set the TO_DO (due) date for the current user's own tasks.
     */
    public function bulkSetDueDate(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1|max:200',
            'ids.*' => 'integer',
            'due_date' => 'nullable|date',
        ]);

        $tasks = Task::where('user_id', Auth::id())
            ->whereIn('id', $data['ids'])
            ->get();

        $date = ! empty($data['due_date'])
            ? \Carbon\Carbon::parse($data['due_date'])->toDateString()
            : null;

        foreach ($tasks as $task) {
            if ($date === null) {
                \App\Services\Plan\TaskSchedulingService::clear(Auth::user(), $task);
            } else {
                \App\Services\Plan\TaskSchedulingService::schedule(
                    Auth::user(), $task, $date, ['source' => 'tasks.bulkSetDueDate']
                );
            }
            app(\App\Services\LawEventService::class)->syncTaskTree($task->fresh());
        }

        return response()->json(['ok' => true, 'updated' => $tasks->count()]);
    }

    public function updateStatus(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);
        $data = $request->validate(['status' => 'required|in:to_do,in_progress,on_hold,in_review,completed']);
        $status = $data['status'];
        $descendantIds = [];
        if ($status === 'completed' && $task->hasIncompleteDescendants()) {
            if ($request->boolean('complete_descendants')) {
                $descendantIds = $task->descendantTaskIds();
                if (! empty($descendantIds)) {
                    Task::where('user_id', $task->user_id)
                        ->whereIn('id', $descendantIds)
                        ->update(['status' => 'completed', 'completed_at' => now()]);
                }
            } else {
                return response()->json([
                    'ok' => false,
                    'code' => 'incomplete_descendants',
                    'message' => __('Complete all subtasks before completing this task.'),
                ], 422);
            }
        }
        $task->status = $status;
        $task->completed_at = $status === 'completed' ? ($task->completed_at ?? now()) : null;
        $task->save();
        if ($status !== 'completed') {
            $task->reopenCompletedAncestors();
        }

        app(LawEventService::class)->syncTaskTree($task);

        return response()->json(['ok' => true, 'message' => __('Task status updated successfully.'), 'completed_descendants' => $descendantIds]);
    }

    /**
     * Slot a task into today's plan from the Tasks page: sets the due date to
     * the selected day and the time-of-day period it belongs to.
     */
    public function addToDay(Request $request, Task $task)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        $periodKeys = array_keys(config('routines.periods', []));

        $data = $request->validate([
            'time_period' => 'nullable|in:'.implode(',', $periodKeys),
            'date' => 'nullable|date',
        ]);

        $date = ! empty($data['date'])
            ? Carbon::parse($data['date'])->startOfDay()
            : now()->startOfDay();

        $item = \App\Services\Plan\TaskSchedulingService::schedule(
            Auth::user(), $task, $date, ['period' => $data['time_period'] ?? null, 'source' => 'tasks.addToDay']
        );
        $task->refresh();

        $period = $data['time_period'] ?? null;

        $periodLabel = $period ? config("routines.periods.{$period}.label") : null;

        return response()->json([
            'ok' => true,
            'task_id' => $task->id,
            'due_date' => $task->due_date?->toDateString() ?? $item->date->toDateString(),
            'bundle' => (bool) $item->is_bundle,
            'item_id' => $item->id,
            'time_period' => $period,
            'period_label' => $period
                ? ($periodLabel ? __($periodLabel) : ucfirst($period))
                : __('Anytime'),
        ]);
    }

    /**
     * Attach an existing note to this task (works for subtasks too —
     * a subtask is just a task with a parent_id).
     */
    public function attachNote(Request $request, Task $task, \App\Services\Notes\NoteLinkService $links)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        $data = $request->validate(['note_id' => ['required', 'integer', 'min:1']]);

        $note = \App\Models\Note::ofUser(Auth::id())->whereKey($data['note_id'])->first();

        if (! $note) {
            return response()->json(['success' => false, 'message' => __('Note not found.')], 422);
        }

        $link = $links->attach($note, \App\Models\Task::class, (int) $task->id);

        if (! $link) {
            return response()->json(['success' => false, 'message' => __('Could not attach.')], 422);
        }

        return response()->json([
            'success' => true,
            'note' => ['id' => $note->id, 'title' => $note->title, 'url' => route('notes.show', $note)],
        ]);
    }

    public function detachNote(Task $task, \App\Models\NoteLink $link)
    {
        abort_if($task->user_id !== Auth::id(), 403);

        if ($link->linkable_type !== \App\Models\Task::class || (int) $link->linkable_id !== (int) $task->id) {
            return response()->json(['success' => false], 404);
        }

        $note = \App\Models\Note::ofUser(Auth::id())->whereKey($link->note_id)->first();

        if (! $note) {
            return response()->json(['success' => false], 404);
        }

        $link->delete();

        return response()->json(['success' => true]);
    }
}
