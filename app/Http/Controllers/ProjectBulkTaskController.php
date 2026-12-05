<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkTasksRequest;
use App\Models\Project;
use App\Models\Task;
use App\Services\Measure\BulkTaskParser;
use App\Services\Measure\ProjectMeasureResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ProjectBulkTaskController extends Controller
{
    public function create(Project $project)
    {
        abort_if($project->user_id !== auth()->id(), 403);
        $profile = ProjectMeasureResolver::forProject($project);
        $kinds = config('measures.kinds', []);

        return view('projects.bulk-tasks', compact('project', 'profile', 'kinds'));
    }

    /** JSON preview: parsed tree + volumes + errors (no writes). */
    public function preview(BulkTasksRequest $request, Project $project)
    {
        $parsed = BulkTaskParser::parse((string) $request->input('content'));
        $profile = ProjectMeasureResolver::forProject($project);
        $rateWarning = $profile === null
            || (in_array($profile['kind'], ['reading', 'practice', 'items'], true)
                && ($profile['rate_per_hour'] ?? null) === null);

        return response()->json([
            'ok' => true,
            'nodes' => $parsed['nodes'],
            'errors' => $parsed['errors'],
            'total' => $parsed['total'],
            'total_volume' => $parsed['total_volume'],
            'without_volume' => $parsed['without_volume'],
            'rate_warning' => $rateWarning,
            'profile' => $profile,
            'unit_label' => $profile['unit_label'] ?? null,
        ]);
    }

    public function store(BulkTasksRequest $request, Project $project)
    {
        $parsed = BulkTaskParser::parse((string) $request->input('content'));
        if ($parsed['errors'] !== []) {
            return response()->json(['ok' => false, 'errors' => $parsed['errors']], 422);
        }
        if ($parsed['total'] === 0) {
            return response()->json(['ok' => false, 'message' => __('Nothing to create.')], 422);
        }

        // Double-submit guard (same pattern as the split flow).
        $key = $request->input('idempotency_key');
        $cacheKey = $key ? 'bulktasks:'.$project->user_id.':'.$project->id.':'.$key : null;
        if ($cacheKey && Cache::has($cacheKey)) {
            return response()->json(Cache::get($cacheKey), 200);
        }

        $userId = (int) $project->user_id;
        $result = DB::transaction(function () use ($userId, $project, $parsed) {
            // New roots append after existing ones (sibling order preserved).
            $base = (int) (Task::where('user_id', $userId)
                ->where('project_id', $project->id)
                ->whereNull('parent_id')
                ->max('sort_order') ?? -1);
            $counters = [];
            $created = [];
            $make = function (array $nodes, ?int $parentId) use (&$make, &$counters, &$created, &$base, $userId, $project) {
                foreach ($nodes as $node) {
                    $sibKey = $parentId === null ? 'root' : 'p_'.$parentId;
                    $counters[$sibKey] = ($counters[$sibKey] ?? ($parentId === null ? $base : -1)) + 1;
                    $task = Task::create([
                        'user_id' => $userId,
                        'project_id' => $project->id,
                        'parent_id' => $parentId,
                        'title' => $node['title'],
                        'priority' => 'medium',
                        'status' => 'to_do',
                        'sort_order' => $counters[$sibKey],
                        'estimated_hours' => $node['minutes'] !== null ? round($node['minutes'] / 60, 2) : null,
                    ]);
                    if ($node['volume'] !== null) {
                        // reading → planned_pages, otherwise volume (S1-compatible).
                        $task->setVolume((float) $node['volume']);
                    }
                    $created[] = ['id' => $task->id, 'title' => $task->title, 'parent_id' => $task->parent_id];
                    if ($node['children'] !== []) {
                        $make($node['children'], (int) $task->id);
                    }
                }
            };
            $make($parsed['nodes'], null);

            return $created;
        });

        $payload = [
            'ok' => true,
            'created' => $result,
            'total' => $parsed['total'],
            'total_volume' => $parsed['total_volume'],
        ];
        if ($cacheKey) {
            Cache::put($cacheKey, $payload, now()->addMinutes(10));
        }

        return response()->json($payload, 201);
    }
}
