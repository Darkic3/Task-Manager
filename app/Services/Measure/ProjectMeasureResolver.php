<?php

namespace App\Services\Measure;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Collection;

/**
 * Resolves the effective measure profile for a project/task by walking
 * up the project tree to the nearest ancestor (self first) that defines
 * a measure_kind. Single-query batch variant for task lists (no N+1).
 */
final class ProjectMeasureResolver
{
    /** Columns needed for resolution (kept tight for the batch query). */
    private const COLS = [
        'id', 'user_id', 'parent_id', 'measure_kind', 'measure_unit_label',
        'rate_per_hour', 'minutes_per_unit', 'rate_source',
    ];

    /**
     * @return array{project_id:int,kind:string,unit_label:string,rate_per_hour:?float,minutes_per_unit:?float,source_project:int}|null
     */
    public static function forProject(Project $project): ?array
    {
        $current = $project;
        $guard = 0;
        while ($current && $guard++ < 100) {
            $kind = $current->measure_kind ?? null;
            if (is_string($kind) && $kind !== '' && array_key_exists($kind, (array) config('measures.kinds', []))) {
                return self::profile($current);
            }
            if ($current->parent_id === null) {
                return null;
            }
            // Prefer the loaded relation (batch path); fall back to one scoped query.
            if ($current->relationLoaded('parent') && $current->parent) {
                $current = $current->parent;
            } else {
                $current = Project::where('user_id', $current->user_id)->find($current->parent_id, self::COLS);
            }
        }

        return null;
    }

    /**
     * @return array{project_id:int,kind:string,unit_label:string,rate_per_hour:?float,minutes_per_unit:?float,source_project:int}|null
     */
    public static function forTask(Task $task): ?array
    {
        $pid = $task->project_id;
        if ($pid === null) {
            return null;
        }
        if ($task->relationLoaded('project') && $task->project) {
            return self::forProject($task->project);
        }
        $project = Project::where('user_id', $task->user_id)->find($pid, self::COLS);

        return $project ? self::forProject($project) : null;
    }

    /**
     * Batch resolution with exactly ONE project query (no N+1).
     * The whole user project tree is read once; chains are walked in memory.
     *
     * @param  Collection<int, Task>  $tasks
     * @return array<int, array{project_id:int,kind:string,unit_label:string,rate_per_hour:?float,minutes_per_unit:?float,source_project:int}|null> keyed by task id
     */
    public static function forTasks(Collection $tasks): array
    {
        $out = [];
        $tasks = $tasks->values();
        if ($tasks->isEmpty()) {
            return $out;
        }
        $userId = (int) ($tasks->first()->user_id ?? 0);

        /** @var array<int, array{parent:?int,row:object}> $byId */
        $byId = [];
        foreach (Project::where('user_id', $userId)->get(self::COLS) as $row) {
            $byId[(int) $row->id] = [
                'parent' => $row->parent_id !== null ? (int) $row->parent_id : null,
                'row' => $row,
            ];
        }

        $kinds = (array) config('measures.kinds', []);
        foreach ($tasks as $task) {
            $pid = $task->project_id !== null ? (int) $task->project_id : null;
            $resolved = null;
            $guard = 0;
            while ($pid !== null && isset($byId[$pid]) && $guard++ < 100) {
                $row = $byId[$pid]['row'];
                $kind = $row->measure_kind ?? null;
                if (is_string($kind) && $kind !== '' && array_key_exists($kind, $kinds)) {
                    $resolved = [
                        'project_id' => (int) $row->id,
                        'kind' => $kind,
                        'unit_label' => self::unitLabel($row, $kind),
                        'rate_per_hour' => $row->rate_per_hour !== null ? (float) $row->rate_per_hour : null,
                        'minutes_per_unit' => $row->minutes_per_unit !== null ? (float) $row->minutes_per_unit : null,
                        'source_project' => (int) $row->id,
                    ];
                    break;
                }
                $pid = $byId[$pid]['parent'];
            }
            $out[(int) $task->id] = $resolved;
        }

        return $out;
    }

    /** @return array{project_id:int,kind:string,unit_label:string,rate_per_hour:?float,minutes_per_unit:?float,source_project:int} */
    private static function profile(Project $project): array
    {
        $kind = (string) $project->measure_kind;

        return [
            'project_id' => (int) $project->id,
            'kind' => $kind,
            'unit_label' => self::unitLabel($project, $kind),
            'rate_per_hour' => $project->rate_per_hour !== null ? (float) $project->rate_per_hour : null,
            'minutes_per_unit' => $project->minutes_per_unit !== null ? (float) $project->minutes_per_unit : null,
            'source_project' => (int) $project->id,
        ];
    }

    private static function unitLabel(object $row, string $kind): string
    {
        $override = is_string($row->measure_unit_label ?? null) && trim((string) ($row->measure_unit_label ?? '')) !== ''
            ? trim((string) $row->measure_unit_label)
            : null;
        if ($override) {
            return $override;
        }

        return (string) (config("measures.kinds.{$kind}.unit_label_fa") ?? $kind);
    }
}
