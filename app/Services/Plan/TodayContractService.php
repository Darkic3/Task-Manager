<?php

namespace App\Services\Plan;

use App\Models\PlanItem;
use App\Models\User;
use Carbon\Carbon;

/**
 * Stable JSON contract of the Today board for the Vue rail island.
 *
 * Shapes every row to the client contract (key, kind, title, state, start,
 * end, zone_id, chips, actions, is_bundle, members, parent_task_id) and
 * ships the server-rendered HTML of the menus and forms, so the island
 * never re-implements a form. Single row / single zone reads power partial
 * refreshes after an action.
 */
class TodayContractService
{
    /**
     * Keys of the day/zone/row contract. Must match CONTRACT_KEYS in
     * public/assets/js/planner-today-vue.js (checked by TodayVueContractTest).
     */
    public const CONTRACT_KEYS = [
        'day' => ['date', 'zones', 'unzoned', 'routines', 'now_next', 'summary', 'counts', 'goal', 'decision_queue', 'periods', 'labels', 'html_parts', 'html'],
        'zone' => ['id', 'name', 'label', 'kind', 'start_time', 'end_time', 'has_clock', 'start_label', 'end_label', 'capacity_minutes', 'planned_minutes', 'actual_minutes', 'item_count', 'pct', 'done_pct', 'left_label', 'is_full', 'is_empty', 'count_label', 'cap_label', 'pct_label', 'overlap', 'gaps', 'rows', 'group_key', 'variant'],
        'row' => ['key', 'kind', 'title', 'subtitle', 'state', 'start', 'end', 'zone_id', 'group', 'chips', 'actions', 'is_bundle', 'members', 'parent_task_id', 'payload', 'meta', 'is_done', 'can_drag', 'open_href', 'html'],
    ];

    public function __construct(private readonly TodayBoardService $board) {}

    public function day(User $user, Carbon $day, bool $gaps = true): array
    {
        $payload = $this->board->forDay($user, $day, $gaps);

        return $this->contract($payload);
    }

    /** UI labels shared by every part of the board (no DB work). */
    public function labels(): array
    {
        return [
            'details' => __('Details'),
            'today_goal' => __('Today goal'),
            'open_tasks' => __('Open tasks'),
            'decisions' => __('Decisions'),
            'open_word' => __('open'),
            'goal_setup' => __('Set up your goal'),
            'day_progress' => __('Day progress'),
            'close' => __('Close'),
            'retry' => __('Retry'),
            'loading' => __('Loading…'),
            'unzoned' => __('No time slot'),
            'unzoned_hint' => __('Tasks without a time'),
            'routines' => __('Routines'),
            'routines_hint' => __('Repeating habits'),
            'free' => __('Free'),
            'log' => __('Log'),
            'log_work' => __('Log work'),
            'min' => __('min'),
            'pages' => __('pages'),
            'nothing_planned' => __('Nothing planned yet.'),
            'add' => __('Add'),
            'add_aria' => '+ '.__('Add'),
            'done' => __('Done'),
            'not_done' => __('Mark as not done'),
            'open' => __('Open'),
            'execution_box' => __('Execution box'),
            'topics' => __('topics'),
            'record_result' => __('Record result'),
            'edit_box' => __('Edit box topics'),
            'overlap' => __('Two timed activities overlap — consider moving one.'),
            'now' => __('Now'),
            'routine' => __('Routine'),
            'simple_view' => __('Simple view'),
        ];
    }

    /** Full day contract from a board payload (same data the HTML body uses).
     *  $htmlKeys limits which server-rendered html parts get rendered. */
    public function contract(array $payload, ?array $htmlKeys = null): array
    {
        $date = (string) $payload['date'];
        $zones = $payload['zones'] ?? [];
        $parents = $this->bundleParents($zones, $payload['unzoned'] ?? [], $payload['routines'] ?? []);
        $hm = fn ($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);

        $contractZones = [];
        foreach ($zones as $zone) {
            $contractZones[] = $this->zoneContract($zone, $zones, $date, $parents);
        }

        return [
            'date' => $date,
            'zones' => $contractZones,
            'unzoned' => array_map(fn ($r) => $this->rowContract($r, $zones, $date, $parents), $payload['unzoned'] ?? []),
            'routines' => array_map(fn ($r) => $this->rowContract($r, $zones, $date, $parents), $payload['routines'] ?? []),
            'now_next' => $payload['now_next'] ?? [],
            'summary' => $payload['summary'] ?? [],
            'counts' => $payload['counts'] ?? [],
            'goal' => $payload['goal'] ?? [],
            'decision_queue' => $payload['decision_queue'] ?? ['total' => 0],
            'periods' => $payload['periods'] ?? [],
            'labels' => $this->labels(),
            'html_parts' => $this->htmlParts($payload, $zones, $date, $hm, $htmlKeys),
        ];
    }

    /** Render only the requested server HTML parts (all by default). */
    private function htmlParts(array $payload, array $zones, string $date, callable $hm, ?array $htmlKeys): array
    {
        $make = [
            'nownext' => fn () => view('planner.today._nownext', ['nowNext' => $payload['now_next'] ?? [], 'date' => $date])->render(),
            'daypath' => fn () => view('planner.today._daypath', [
                'zones' => $zones,
                'summary' => $payload['summary'] ?? [],
                'counts' => $payload['counts'] ?? [],
                'date' => $date,
                'hm' => $hm,
            ])->render(),
            'legend' => fn () => view('planner.today._legend', ['zones' => $zones, 'unzoned' => $payload['unzoned'] ?? [], 'routines' => $payload['routines'] ?? [], 'date' => $date])->render(),
            'queue' => fn () => view('planner.today._queue', ['decisionQueue' => $payload['decision_queue'] ?? ['total' => 0], 'date' => $date])->render(),
            'goal' => fn () => view('planner.today._goal', ['goalData' => $payload['goal'] ?? []])->render(),
            'empty' => fn () => view('planner.today._empty', ['date' => $date])->render(),
        ];
        $out = [];
        foreach ($make as $key => $render) {
            if ($htmlKeys === null || in_array($key, $htmlKeys, true)) {
                $out[$key] = $render();
            }
        }

        return $out;
    }

    /** One row by key, with its zone summary (or its untimed group) for in-place replacement. */
    public function rowFor(User $user, Carbon $day, string $key): ?array
    {
        $payload = $this->board->forDay($user, $day, true);
        $zones = $payload['zones'] ?? [];
        $parents = $this->bundleParents($zones, $payload['unzoned'] ?? [], $payload['routines'] ?? []);
        $date = (string) $payload['date'];

        foreach ($zones as $zone) {
            foreach ($zone['rows'] ?? [] as $raw) {
                if ((string) $raw['key'] !== $key) {
                    continue;
                }

                return [
                    'row' => $this->rowContract($raw, $zones, $date, $parents),
                    'zone' => $this->zoneSummary($zone),
                    'group_key' => 'zone:'.($zone['id'] ?? ''),
                    'counts' => $payload['counts'] ?? [],
                    'summary' => $payload['summary'] ?? [],
                    'decision_queue' => $payload['decision_queue'] ?? ['total' => 0],
                    'now_next' => $payload['now_next'] ?? [],
                ];
            }
        }

        foreach (['unzoned', 'routines'] as $groupKey) {
            foreach ($payload[$groupKey] ?? [] as $raw) {
                if ((string) $raw['key'] !== $key) {
                    continue;
                }

                return [
                    'row' => $this->rowContract($raw, $zones, $date, $parents),
                    'zone' => null,
                    'group_key' => $groupKey,
                    'counts' => $payload['counts'] ?? [],
                    'summary' => $payload['summary'] ?? [],
                    'decision_queue' => $payload['decision_queue'] ?? ['total' => 0],
                    'now_next' => $payload['now_next'] ?? [],
                ];
            }
        }

        return null;
    }

    /** One whole zone (header counters + rows) for a partial refresh. */
    public function zoneFor(User $user, Carbon $day, int $zoneId): ?array
    {
        $payload = $this->board->forDay($user, $day, true);
        $zones = $payload['zones'] ?? [];
        $parents = $this->bundleParents($zones, $payload['unzoned'] ?? [], $payload['routines'] ?? []);
        $date = (string) $payload['date'];

        foreach ($zones as $zone) {
            if ((int) ($zone['id'] ?? 0) !== $zoneId) {
                continue;
            }

            return [
                'zone' => $this->zoneContract($zone, $zones, $date, $parents),
                'counts' => $payload['counts'] ?? [],
                'summary' => $payload['summary'] ?? [],
                'decision_queue' => $payload['decision_queue'] ?? ['total' => 0],
                'now_next' => $payload['now_next'] ?? [],
            ];
        }

        return null;
    }

    private function zoneContract(array $zone, array $allZones, string $date, array $parents): array
    {
        $rows = array_map(fn ($r) => $this->rowContract($r, $allZones, $date, $parents), $zone['rows'] ?? []);
        $summary = $this->zoneSummary($zone);
        $summary['rows'] = $rows;
        $summary['group_key'] = 'zone:'.($zone['id'] ?? '');
        $summary['variant'] = 'zone';

        return $summary;
    }

    private function zoneSummary(array $zone): array
    {
        $id = $zone['id'] ?? null;
        $count = (int) ($zone['item_count'] ?? count($zone['rows'] ?? []));
        $cap = (int) ($zone['capacity_minutes'] ?? 0);
        $planned = (int) ($zone['planned_minutes'] ?? 0);
        $actual = (int) ($zone['actual_minutes'] ?? 0);
        $hasClock = ! empty($zone['start_time']) && ! empty($zone['end_time']);
        $pct = ($hasClock && $cap > 0) ? min(100, (int) round($planned / $cap * 100)) : null;
        $donePct = ($hasClock && $cap > 0) ? min(100, (int) round($actual / $cap * 100)) : null;
        $left = ($hasClock && $cap > 0) ? max(0, $cap - $planned) : null;
        $hm = fn ($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);

        $clocked = collect($zone['rows'] ?? [])
            ->filter(fn ($row) => ! empty($row['start']) && ! empty($row['end']))->values();
        $overlap = false;
        for ($i = 0; $i < $clocked->count() && ! $overlap; $i++) {
            for ($j = $i + 1; $j < $clocked->count(); $j++) {
                if ($clocked[$i]['start'] < $clocked[$j]['end'] && $clocked[$j]['start'] < $clocked[$i]['end']) {
                    $overlap = true;
                    break;
                }
            }
        }

        return [
            'id' => $id,
            'name' => $zone['name'] ?? '',
            'label' => __($zone['name'] ?? ''),
            'kind' => $zone['kind'] ?? null,
            'start_time' => $zone['start_time'] ?? null,
            'end_time' => $zone['end_time'] ?? null,
            'has_clock' => $hasClock,
            'start_label' => $hasClock ? app_num($zone['start_time']) : null,
            'end_label' => $hasClock ? app_num($zone['end_time']) : null,
            'capacity_minutes' => $cap,
            'planned_minutes' => $planned,
            'actual_minutes' => $actual,
            'item_count' => $count,
            'pct' => $pct,
            'done_pct' => $donePct,
            'left_label' => $left !== null ? app_num($hm($left)).' '.__('Left') : null,
            'is_full' => $pct !== null && $pct >= 100,
            'is_empty' => $count === 0,
            'count_label' => app_num($count).' '.__('tasks'),
            'cap_label' => $pct !== null ? app_num($hm($planned)).'/'.app_num($hm($cap)) : null,
            'pct_label' => $pct !== null ? app_num($pct).'%' : null,
            'overlap' => $overlap,
            'gaps' => array_map(fn ($g) => [
                'start' => $g['start'],
                'end' => $g['end'],
                'minutes' => (int) ($g['minutes'] ?? 0),
                'start_label' => app_num($g['start']),
                'end_label' => app_num($g['end']),
                'minutes_label' => app_num((int) ($g['minutes'] ?? 0)).' '.__('min'),
            ], $zone['gaps'] ?? []),
        ];
    }

    private function rowContract(array $row, array $allZones, string $date, array $parents): array
    {
        $kind = $row['kind'] ?? 'plan';
        $state = $row['state'] ?? 'pending';
        $payload = $row['payload'] ?? [];
        $meta = $row['meta'] ?? [];
        $actions = array_values($row['actions'] ?? []);
        $taskId = $payload['task_id'] ?? null;
        $itemId = $payload['plan_item_id'] ?? null;

        $formId = fn (string $name) => 'plt-'.$name.'-'.preg_replace('/[^a-z0-9]+/i', '-', (string) $row['key']);

        $workoutHref = null;
        if ($kind === 'workout') {
            $sessionId = $payload['session_id'] ?? null;
            $workoutDayId = $payload['workout_day_id'] ?? null;
            $workoutHref = $sessionId
                ? route('workouts.sessions.show', $sessionId)
                : ($workoutDayId ? route('workouts.days.show', $workoutDayId) : null);
        }

        $members = [];
        if ($kind === 'bundle') {
            foreach (array_values($meta['members'] ?? []) as $member) {
                $member['done'] = ($member['status'] ?? '') === 'done';
                $member['update_url'] = ($itemId && ! empty($member['task_id']))
                    ? route('plans.bundles.members.update', ['item' => $itemId, 'task' => $member['task_id']])
                    : null;
                $members[] = $member;
            }
        }

        $parentTaskId = $parents[(int) $itemId] ?? ($payload['parent_task_id'] ?? ($meta['parent_task_id'] ?? null));
        if ($kind === 'bundle' && $parentTaskId) {
            $payload['parent_task_id'] = $parentTaskId;
        }

        $openHref = $kind === 'routine'
            ? '#plRoutinesBody'
            : ($taskId ? route('tasks.show', $taskId) : null);

        /* Full routine card (same partial as the routines box) so a routine
           row on the Today board has every capability of the routines box. */
        $routineCard = '';
        if ($kind === 'routine') {
            $routineModel = app(TodayRoutineStore::class)->get((int) ($payload['routine_id'] ?? 0));
            if ($routineModel) {
                $routineCard = view('planner._routine-row', [
                    'routine' => $routineModel,
                    'routineDate' => \Carbon\Carbon::parse($date),
                    'count' => true,
                ])->render();
            }
        }

        $shared = [
            'row' => $row,
            'kind' => $kind,
            'actions' => $row['actions'] ?? [],
            'payload' => $payload,
            'meta' => $meta,
            'zones' => $allZones,
            'date' => $date,
            'formId' => $formId,
            'workoutHref' => $workoutHref,
        ];

        return [
            'key' => (string) $row['key'],
            'kind' => $kind,
            'title' => (string) ($row['title'] ?? ''),
            'subtitle' => $row['subtitle'] ?? null,
            'state' => $state,
            'start' => $row['start'] ?? null,
            'end' => $row['end'] ?? null,
            'zone_id' => $row['zone_id'] ?? null,
            'group' => $row['group'] ?? null,
            'chips' => array_values($row['chips'] ?? []),
            'actions' => $actions,
            'is_bundle' => $kind === 'bundle',
            'members' => $members,
            'parent_task_id' => $parentTaskId,
            'payload' => $payload,
            'meta' => $meta,
            'is_done' => $state === 'completed',
            'can_drag' => in_array($kind, ['task', 'plan', 'bundle', 'workout', 'standalone'], true)
                && ($taskId || $itemId),
            'open_href' => $openHref,
            'html' => [
                'actions' => view('planner.today._actions', $shared)->render(),
                'daybar' => view('planner.today._daybar', $shared)->render(),
                'forms' => view('planner.today._forms', $shared)->render(),
                'routine' => $kind === 'routine' ? view('planner.today._routine-panel', $shared)->render() : '',
                'routine_card' => $routineCard,
            ],
        ];
    }

    /** parent_task_id of every bundle row on the day, in one query. */
    private function bundleParents(array $zones, array $unzoned, array $routines): array
    {
        $ids = [];
        foreach ([...$zones, ['rows' => $unzoned], ['rows' => $routines]] as $zone) {
            foreach ($zone['rows'] ?? [] as $row) {
                if (($row['kind'] ?? null) === 'bundle' && ! empty($row['payload']['plan_item_id'])) {
                    $ids[] = (int) $row['payload']['plan_item_id'];
                }
            }
        }
        if ($ids === []) {
            return [];
        }

        return PlanItem::whereIn('id', array_unique($ids))
            ->pluck('parent_task_id', 'id')
            ->map(fn ($v) => $v !== null ? (int) $v : null)
            ->all();
    }
}
