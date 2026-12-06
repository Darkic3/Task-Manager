<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GroupsPlanItems;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanDayController extends Controller
{
    use GroupsPlanItems;

    /**
     * Daily execution page for one date (today by default).
     * A3 renders the DayTimelineService timeline; ?legacy=1 keeps the
     * pre-A3 board until A6. All legacy view data is still passed so
     * existing consumers/tests keep working.
     */
    public function day(Request $request, ?string $date = null)
    {
        $user = Auth::user();

        // Users without any zone get the five default bands (idempotent):
        // workout blocks and the timeline need a band to land in.
        app(\App\Services\DayZoneService::class)->ensureDefaults($user);

        try {
            $day = $date === null ? today()->startOfDay() : Carbon::parse($date)->startOfDay();
        } catch (\Throwable $e) {
            return redirect()->route('plans.day.index');
        }

        if ($request->boolean('legacy', false)) {
            return $this->legacyDay($user, $day);
        }

        app(\App\Services\WorkoutBlockService::class)->ensureBlocks($user, $day, $day);

        $timeline = app(\App\Services\DayTimelineService::class)->day($user, $day, [
            'gaps' => $request->boolean('gaps', true),
        ]);

        // Enrich timeline plan rows with study part labels (no extra
        // per-row queries: one batched stats call for the day's tasks).
        $tlTaskIds = collect($timeline['zones'] ?? [])->flatMap(fn ($z) => $z['rows'] ?? [])
            ->merge($timeline['unzoned'] ?? [])
            ->pluck('ids.task_id')->filter()->unique()->map(fn ($v) => (int) $v)->values()->all();
        $tlStats = $tlTaskIds !== [] ? \App\Services\Study\TaskPlanStatsService::forTasks($user, $tlTaskIds) : [];
        $partByItem = [];
        foreach ($tlStats as $tid => $st) {
            foreach ($st['parts'] ?? [] as $pt) {
                $partByItem[$pt['plan_item_id']] = $pt;
            }
        }
        $enrich = function ($rows) use ($partByItem) {
            foreach ($rows as &$r) {
                if (($r['source'] ?? null) === 'plan' && isset($r['plan_item_id']) && isset($partByItem[$r['plan_item_id']])) {
                    $r['study_part'] = $partByItem[$r['plan_item_id']];
                }
            }
            unset($r);

            return $rows;
        };
        foreach (($timeline['zones'] ?? []) as $zi => $z) {
            $timeline['zones'][$zi]['rows'] = $enrich($z['rows'] ?? []);
        }
        $timeline['unzoned'] = $enrich($timeline['unzoned'] ?? []);

        // Pending allocations of the next 3 days for the pull-forward drawer.
        // Workouts are excluded: tomorrow's training can never be done today.
        $upcoming = PlanItem::forUser($user->id)->pending()
            ->whereNull('workout_day_id')
            ->whereDate('date', '>', $day->toDateString())
            ->whereDate('date', '<=', $day->copy()->addDays(3)->toDateString())
            ->with(['task:id,title'])
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->limit(30)
            ->get();

        return view('plans.day.timeline', array_merge($this->dayData($user, $day), [
            'timeline' => $timeline,
            'gapsOn' => $request->boolean('gaps', true),
            'upcoming' => $upcoming,
        ]));
    }

    /**
     * Pre-A3 board (period groups). Kept for ?legacy=1 until A6.
     */
    private function legacyDay($user, Carbon $day)
    {
        return view('plans.day.index', $this->dayData($user, $day));
    }

    /**
     * Rest state for the viewed date (B7.4): gentle indicator + one-tap
     * toggle target. Null when no active goal.
     *
     * @return array{is_rest:bool, date:string, week_start:string}|null
     */
    private function goalRestFor($user, $goal, Carbon $day): ?array
    {
        if (! $goal) {
            return null;
        }
        $week = WeeklyPlan::weekStartFor($day);
        $target = \App\Models\GoalWeekTarget::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereDate('week_start', $week->toDateString())
            ->first(['rest_dates']);
        $dates = array_map(fn ($d) => substr((string) $d, 0, 10), (array) ($target?->rest_dates ?? []));
        $restWeekdays = array_map('intval', (array) ($goal->rest_weekdays ?? []));
        $key = $day->toDateString();
        $isRest = in_array($key, $dates, true)
            || in_array(($day->dayOfWeek + 1) % 7, $restWeekdays, true);

        return ['is_rest' => $isRest, 'date' => $key, 'week_start' => $week->toDateString()];
    }
    /**
     * Shared day payload: plan + items + groups + counters.
     * View-data keys are frozen (WeeklyExecutionTest asserts them).
     */
    private function dayData($user, Carbon $day): array
    {
        $plan = WeeklyPlan::where('user_id', $user->id)
            ->whereDate('week_start', WeeklyPlan::weekStartFor($day)->toDateString())
            ->first();

        $items = $plan
            ? PlanItem::forUser($user->id)
                ->where('weekly_plan_id', $plan->id)
                ->whereDate('date', $day->toDateString())
                ->with([
                    'task' => fn ($q) => $q->select('id', 'user_id', 'project_id', 'title', 'status', 'priority', 'due_date', 'completed_at'),
                    'task.project' => fn ($q) => $q->select('id', 'name'),
                    'timeEntries' => fn ($q) => $q->orderBy('started_at'),
                    'dayLogs' => fn ($q) => $q->orderBy('id'),
                    'moves' => fn ($q) => $q->orderByDesc('id')->limit(1),
                    'members.task' => fn ($q) => $q->select('id', 'title', 'project_id', 'status'),
                    'members.task.project' => fn ($q) => $q->select('id', 'name'),
                ])
                ->orderBy('sort_order')->orderBy('id')
                ->get()
            : collect();

        // User-wide unresolved count: banner must not miss allocations
        // whose week differs from the viewed day's plan. Workouts never
        // count here, performed or not.
        $pendingPastCount = $plan
            ? PlanItem::forUser($user->id)->unresolved()->withoutWorkouts(app(\App\Services\WorkoutBlockService::class)->activeDayTitles($user))->count()
            : 0;

        // Actuals already recorded against this day's allocations.
        $actualSeconds = (int) $items->flatMap->timeEntries
            ->where('status', \App\Models\TimeEntry::STATUS_STOPPED)
            ->sum('duration_seconds');
        $actualQuantity = (float) $items->flatMap->dayLogs->sum('amount');

        $taskIds = $items->whereNotNull('task_id')->pluck('task_id')->unique()->map(fn ($v) => (int) $v)->values()->all();
        $planStats = $taskIds !== []
            ? \App\Services\Study\TaskPlanStatsService::forTasks($user, $taskIds)
            : [];

        // K2: open bundles with stopped-but-unshared entries (one query, no N+1).
        $unrecordedBundles = [];
        $bundleIds = $items->where('is_bundle', true)->filter(fn ($i) => $i->session_closed_at === null)->pluck('id')->values()->all();
        if ($bundleIds !== []) {
            $sharedIds = \App\Models\TimeEntryTaskShare::where('user_id', $user->id)
                ->whereIn('time_entry_id', \App\Models\TimeEntry::where('user_id', $user->id)->whereIn('plan_item_id', $bundleIds)->pluck('id'))
                ->pluck('time_entry_id')->unique()->flip();
            $stopped = \App\Models\TimeEntry::where('user_id', $user->id)
                ->whereIn('plan_item_id', $bundleIds)->where('status', \App\Models\TimeEntry::STATUS_STOPPED)
                ->get(['id', 'plan_item_id'])->groupBy('plan_item_id');
            foreach ($stopped as $pid => $rows) {
                foreach ($rows as $r) {
                    if (! isset($sharedIds[$r->id])) {
                        $unrecordedBundles[(int) $pid] = true;
                        break;
                    }
                }
            }
        }

        // B3: compact goal summary (cached 60s, week of the viewed day).
        $goalCard = \App\Services\Goals\GoalWeekCardService::data($user, $day);

        // B7.3/B7.4: day-targets + project options + rest state for the VIEWED day.
        $activeGoal = \App\Models\Goal::forUser($user->id)->active()->first();
        $dayKey = $day->toDateString();
        $goalDayTargets = $activeGoal
            ? \App\Models\GoalDayTarget::where('user_id', $user->id)->where('goal_id', $activeGoal->id)
                ->whereDate('date', $dayKey)->with('project:id,name')->get()
            : collect();
        if ($activeGoal) {
            // The widget follows the viewed day, not the real today.
            $goalCard['today'] = \App\Services\Goals\GoalMetricsService::today($user, $activeGoal, $day);
        }
        $goalDayProjects = ($activeGoal && $activeGoal->project_id !== null)
            ? \App\Models\Project::where('user_id', $user->id)->where('parent_id', $activeGoal->project_id)
                ->orderBy('sort_order')->orderBy('id')->pluck('name', 'id')
            : collect();
        $goalRest = $this->goalRestFor($user, $activeGoal, $day);

        return [
            'day' => $day,
            'dayLabel' => app()->getLocale() === 'fa'
                ? app_human_date($day)
                : $day->format('l, F j, Y'),
            'isToday' => $day->isSameDay(now()),
            'isPast' => $day->lt(today()->startOfDay()),
            'prevDay' => $day->copy()->subDay(),
            'nextDay' => $day->copy()->addDay(),
            'plan' => $plan,
            'weekStart' => WeeklyPlan::weekStartFor($day),
            'items' => $items,
            'groups' => $this->groupItemsByPeriod($items),
            'pendingPastCount' => $pendingPastCount,
            'actualSeconds' => $actualSeconds,
            'actualQuantity' => $actualQuantity,
            'planStats' => $planStats,
            'unrecordedBundles' => $unrecordedBundles,
            'goalCard' => $goalCard,
            'goalShares' => $activeGoal
                ? \App\Services\Goals\GoalShareService::forWeek($user, $activeGoal, $day)
                : null,
            'goalDayTargets' => $goalDayTargets,
            'goalDayProjects' => $goalDayProjects,
            'goalRest' => $goalRest,
            'periodMeta' => $this->planPeriodMeta(),
            'periodOrder' => $this->planPeriodOrder(),
        ];
    }

    /**
     * P3: timeline payload shared by fragment() and nownext() (one fetch round).
     */
    private function timelinePayload($user, Carbon $day, bool $gaps): array
    {
        app(\App\Services\DayZoneService::class)->ensureDefaults($user);
        app(\App\Services\WorkoutBlockService::class)->ensureBlocks($user, $day, $day);

        $timeline = app(\App\Services\DayTimelineService::class)->day($user, $day, ['gaps' => $gaps]);

        $tlTaskIds = collect($timeline['zones'] ?? [])->flatMap(fn ($z) => $z['rows'] ?? [])
            ->merge($timeline['unzoned'] ?? [])
            ->pluck('ids.task_id')->filter()->unique()->map(fn ($v) => (int) $v)->values()->all();
        $tlStats = $tlTaskIds !== [] ? \App\Services\Study\TaskPlanStatsService::forTasks($user, $tlTaskIds) : [];
        $partByItem = [];
        foreach ($tlStats as $tid => $st) {
            foreach ($st['parts'] ?? [] as $pt) {
                $partByItem[$pt['plan_item_id']] = $pt;
            }
        }
        $enrich = function ($rows) use ($partByItem) {
            foreach ($rows as &$r) {
                if (($r['source'] ?? null) === 'plan' && isset($r['plan_item_id']) && isset($partByItem[$r['plan_item_id']])) {
                    $r['study_part'] = $partByItem[$r['plan_item_id']];
                }
            }
            unset($r);

            return $rows;
        };
        foreach (($timeline['zones'] ?? []) as $zi => $z) {
            $timeline['zones'][$zi]['rows'] = $enrich($z['rows'] ?? []);
        }
        $timeline['unzoned'] = $enrich($timeline['unzoned'] ?? []);

        return $timeline;
    }

    /**
     * P3: close-day panel data (unfinished, gaps, sleep, reflection, summary, tomorrow).
     */
    private function closePayload($user, Carbon $day, array $timeline): array
    {
        $dateKey = $day->toDateString();

        $unfinished = PlanItem::forUser($user->id)
            ->whereDate('date', $dateKey)
            ->where('decision_status', PlanItem::DECISION_PENDING)
            ->with(['task:id,title', 'workoutDay:id,title'])
            ->orderBy('sort_order')->orderBy('id')
            ->get();
        $zoneNames = \App\Models\DayZone::where('user_id', $user->id)
            ->whereIn('id', $unfinished->pluck('day_zone_id')->filter()->unique()->values()->all())
            ->pluck('name', 'id');
        $unfinished = $unfinished->map(fn ($i) => [
                'id' => (int) $i->id,
                'title' => $i->task?->title ?? $i->title ?? ('#'.$i->id),
                'kind' => $i->workout_day_id !== null ? 'workout' : ((bool) ($i->is_bundle ?? false) ? 'bundle' : 'task'),
                'period' => $i->period,
                'zone_id' => $i->day_zone_id,
                'zone' => $i->day_zone_id ? ($zoneNames[$i->day_zone_id] ?? null) : null,
                'start' => $i->start_time ? substr((string) $i->start_time, 0, 5) : null,
                'end' => $i->end_time ? substr((string) $i->end_time, 0, 5) : null,
            ])->values()->all();

        $gaps = [];
        foreach (($timeline['zones'] ?? []) as $z) {
            foreach (($z['gaps'] ?? []) as $g) {
                if (count($gaps) >= 5) {
                    break 2;
                }
                $gaps[] = ['start' => $g['start'], 'end' => $g['end'], 'minutes' => (int) $g['minutes']];
            }
        }

        $sleep = null;
        $activeGoal = \App\Models\Goal::forUser($user->id)->active()->first(['id']);
        if ($activeGoal) {
            $link = \App\Models\GoalRoutineLink::where('user_id', $user->id)
                ->where('goal_id', $activeGoal->id)
                ->where('direction', \App\Models\GoalRoutineLink::DIRECTION_SLEEP)
                ->first();
            if ($link) {
                $routine = \App\Models\Routine::where('id', $link->routine_id)->where('user_id', $user->id)->first();
                if ($routine && $routine->isTimeValue()) {
                    $logged = \App\Models\RoutineLog::where('user_id', $user->id)
                        ->where('routine_id', $routine->id)->where('occurred_date', $dateKey)
                        ->latest('id')->first();
                    $sleep = [
                        'routine_id' => (int) $routine->id,
                        'title' => $routine->title,
                        'value' => $logged ? (int) $logged->value : null,
                        'target_time' => $link->target_time,
                    ];
                }
            }
        }

        $reflection = \App\Models\DayLog::where('user_id', $user->id)
            ->where('date', $dateKey)->where('kind', \App\Models\DayLog::KIND_JOURNAL)
            ->where('title', 'بازتاب روز')->latest('id')->first(['id', 'note']);

        $s = $timeline['summary'] ?? [];
        $tomorrow = $day->copy()->addDay();
        $tomItems = PlanItem::forUser($user->id)
            ->whereDate('date', $tomorrow->toDateString())
            ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])
            ->with(['task:id,title'])
            ->orderBy('sort_order')->orderBy('id')
            ->limit(4)
            ->get();

        return [
            'unfinished' => $unfinished,
            'gaps' => $gaps,
            'sleep' => $sleep,
            'zones' => collect($timeline['zones'] ?? [])->map(fn ($z) => [
                'id' => $z['zone']['id'] ?? null, 'name' => $z['zone']['name'] ?? null,
            ])->filter(fn ($z) => $z['id'] !== null)->values()->all(),
            'reflection' => $reflection ? ['id' => (int) $reflection->id, 'note' => $reflection->note] : null,
            'summary' => [
                'planned' => (int) ($s['planned_minutes'] ?? 0),
                'done' => (int) ($s['done_minutes'] ?? 0),
                'unplanned' => (int) ($s['unplanned_minutes'] ?? 0),
            ],
            'tomorrow' => [
                'date' => $tomorrow->toDateString(),
                'total' => PlanItem::forUser($user->id)->whereDate('date', $tomorrow->toDateString())
                    ->whereNotIn('decision_status', [PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG])->count(),
                'first' => $tomItems->take(3)->map(fn ($i) => $i->task?->title ?? $i->title ?? ('#'.$i->id))->values()->all(),
            ],
        ];
    }

    /**
     * P3: light now/next refresh (partial html only, no layout).
     * GET /plans/day/{date}/nownext → {ok, date, html}
     */
    public function nownext(Request $request, string $date)
    {
        $user = Auth::user();
        try {
            $day = Carbon::parse($date)->startOfDay();
        } catch (\Throwable $e) {
            abort(404);
        }

        $timeline = $this->timelinePayload($user, $day, $request->boolean('gaps', true));
        $nowNext = \App\Services\Plan\NowNextService::forDay($user, $day, $timeline);
        $html = view('plans.day._nownext', ['nowNext' => $nowNext, 'day' => $day])->render();

        return response()->json(['ok' => true, 'date' => $day->toDateString(), 'html' => $html])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * P3: close the day in one batch transaction (no locks, only records).
     * POST /plans/day/{date}/close → {ok, applied}
     * items[]: {id, action: tomorrow|today_zone|backlog|cancel, zone_id?}
     */
    public function close(Request $request, string $date)
    {
        $user = Auth::user();
        try {
            $day = Carbon::parse($date)->startOfDay();
        } catch (\Throwable $e) {
            abort(404);
        }
        $dateKey = $day->toDateString();

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['required', 'integer'],
            'items.*.action' => ['required', \Illuminate\Validation\Rule::in(['tomorrow', 'today_zone', 'backlog', 'cancel'])],
            'items.*.zone_id' => ['nullable', 'integer'],
        ]);

        $ids = collect($data['items'])->pluck('id')->unique()->values()->all();
        $items = PlanItem::forUser($user->id)->whereIn('id', $ids)
            ->with('plan:id,user_id,week_start')
            ->get()->keyBy('id');
        abort_if($items->count() !== count($ids), 403);
        foreach ($items as $item) {
            abort_if($item->plan === null || (int) $item->plan->user_id !== (int) $user->id, 403);
            abort_if($item->date->toDateString() !== $dateKey, 422, __('Only items of this day can be closed.'));
        }
        $byId = collect($data['items'])->keyBy('id');

        $applied = 0;
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $items, $byId, $day, &$applied) {
            foreach ($items as $item) {
                // Idempotent re-send: already decided items are skipped.
                if (! $item->isPending()) {
                    continue;
                }
                $action = $byId[$item->id]['action'];
                $zoneId = $byId[$item->id]['zone_id'] ?? null;
                if ($action === 'tomorrow') {
                    abort_if($item->workout_day_id !== null, 422, __('Workout blocks cannot be carried.'));
                    $this->closeCarry($item, $day->copy()->addDay()->toDateString());
                } elseif ($action === 'today_zone') {
                    abort_if($zoneId === null, 422, __('A zone is required.'));
                    $zone = \App\Models\DayZone::where('id', $zoneId)->where('user_id', $user->id)->first();
                    abort_if(! $zone, 422, __('Invalid day zone.'));
                    $this->closeRehome($item, $item->date->toDateString(), \App\Models\PlanMove::TYPE_MOVE, [
                        'period' => $zone->legacy_period, 'day_zone_id' => $zone->id,
                    ]);
                } elseif ($action === 'backlog') {
                    $item->moves()->create([
                        'from_date' => $item->date->toDateString(), 'to_date' => $item->date->toDateString(),
                        'from_period' => $item->period, 'to_period' => $item->period,
                        'move_type' => \App\Models\PlanMove::TYPE_BACKLOG, 'reason' => 'day_close',
                    ]);
                    $item->update(['decision_status' => \App\Models\PlanItem::DECISION_BACKLOG]);
                } else {
                    $item->moves()->create([
                        'from_date' => $item->date->toDateString(), 'to_date' => $item->date->toDateString(),
                        'from_period' => $item->period, 'to_period' => $item->period,
                        'move_type' => \App\Models\PlanMove::TYPE_CANCEL, 'reason' => 'day_close',
                    ]);
                    $item->update(['decision_status' => \App\Models\PlanItem::DECISION_CANCELLED]);
                }
                if ($item->task_id) {
                    $task = \App\Models\Task::where('id', $item->task_id)->where('user_id', $user->id)->first();
                    if ($task) {
                        \App\Services\Plan\TaskSchedulingService::syncDueDateFromItems($user, $task);
                    }
                }
                $applied++;
            }
        });

        return response()->json(['ok' => true, 'applied' => $applied]);
    }

    /**
     * P3: carry one item to another date inside the close batch (bundles
     * included, workouts excluded by the caller).
     */
    private function closeCarry(PlanItem $item, string $date): void
    {
        $this->closeRehome($item, $date, \App\Models\PlanMove::TYPE_CARRY);
        $item->update(['decision_status' => PlanItem::DECISION_CARRIED]);
        \App\Services\Plan\TaskSchedulingService::syncTaskFromItem($item->fresh());
    }

    /**
     * P3: minimal rehome for the close batch (same-week or cross-week plan,
     * history row with reason day_close, clock preserved).
     */
    private function closeRehome(PlanItem $item, string $date, string $moveType, array $extra = []): void
    {
        $targetPlanId = $item->weekly_plan_id;
        $targetWeek = WeeklyPlan::weekStartFor($date)->toDateString();
        if ($targetWeek !== $item->plan->week_start->toDateString()) {
            $targetPlanId = WeeklyPlan::firstOrCreate(
                ['user_id' => $item->user_id, 'week_start' => $targetWeek],
                ['status' => WeeklyPlan::STATUS_DRAFT]
            )->id;
        }

        $item->moves()->create([
            'from_date' => $item->date->toDateString(),
            'to_date' => $date,
            'from_period' => $item->period,
            'to_period' => $extra['period'] ?? $item->period,
            'from_zone_id' => $item->day_zone_id,
            'to_zone_id' => $extra['day_zone_id'] ?? $item->day_zone_id,
            'move_type' => $moveType,
            'reason' => 'day_close',
        ]);

        $query = PlanItem::where('weekly_plan_id', $targetPlanId)->whereDate('date', $date);
        if (array_key_exists('period', $extra) ? $extra['period'] === null : $item->period === null) {
            $query->whereNull('period');
        } else {
            $query->where('period', $extra['period'] ?? $item->period);
        }

        $item->update(array_merge([
            'weekly_plan_id' => $targetPlanId,
            'date' => $date,
            'sort_order' => (int) ($query->max('sort_order') ?? -1) + 1,
        ], $extra));
    }

    /**
     * P1: scoped fragment for the planner "Today plan" block.
     * Same dayData + timeline as day(), partial HTML only (no layout).
     * GET /plans/day/{date}/fragment?gaps=0|1 → {ok, date, html}
     */
    public function fragment(Request $request, string $date)
    {
        $user = Auth::user();

        try {
            $day = Carbon::parse($date)->startOfDay();
        } catch (\Throwable $e) {
            abort(404);
        }

        app(\App\Services\DayZoneService::class)->ensureDefaults($user);
        app(\App\Services\WorkoutBlockService::class)->ensureBlocks($user, $day, $day);

        $gaps = $request->boolean('gaps', true);
        $timeline = $this->timelinePayload($user, $day, $gaps);

        $hm = fn ($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);
        $html = view('plans.day._fragment', array_merge($this->dayData($user, $day), [
            'timeline' => $timeline,
            'gapsOn' => $gaps,
            'hm' => $hm,
            'nowNext' => \App\Services\Plan\NowNextService::forDay($user, $day, $timeline),
            'closeData' => $this->closePayload($user, $day, $timeline),
        ]))->render();

        return response()->json(['ok' => true, 'date' => $day->toDateString(), 'html' => $html])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Persistent Needs Attention queue: pending items whose date is in the
     * past. Never auto-moved, never auto-deleted — the user decides.
     * Workout blocks never appear here, performed or not.
     */
    public function needsAttention()
    {
        $user = Auth::user();
        $workoutTitles = app(\App\Services\WorkoutBlockService::class)->activeDayTitles($user);

        $items = PlanItem::forUser($user->id)
            ->unresolved()
            ->withoutWorkouts($workoutTitles)
            ->with([
                'plan:id,user_id,week_start',
                'task' => fn ($q) => $q->select('id', 'user_id', 'project_id', 'title', 'status', 'due_date', 'completed_at'),
                'task.project' => fn ($q) => $q->select('id', 'name'),
                'timeEntries' => fn ($q) => $q->orderBy('started_at'),
                'dayLogs' => fn ($q) => $q->orderBy('id'),
            ])
            ->orderBy('date')->orderBy('sort_order')->orderBy('id')
            ->get();

        return view('plans.needs.index', [
            'items' => $items,
            'today' => today()->startOfDay(),
        ]);
    }

    /**
     * Mark an unresolved allocation as "kept in backlog".
     * The item is preserved; a history record keeps the decision trace.
     */
    public function backlog(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        abort_unless($item->isPending(), 422, __('Only pending items can be decided.'));
        $data = $request->validate(['reason' => 'nullable|string|max:2000']);

        DB::transaction(function () use ($item, $data) {
            $item->moves()->create([
                'from_date' => $item->date->toDateString(),
                'to_date' => $item->date->toDateString(),
                'from_period' => $item->period,
                'to_period' => $item->period,
                'move_type' => PlanMove::TYPE_BACKLOG,
                'reason' => $data['reason'] ?? null,
            ]);
            $item->update(['decision_status' => PlanItem::DECISION_BACKLOG]);
        });
        // S1′: remaining active items re-derive the task's day (untouched if none).

        if ($item->task_id) {
            $task = \App\Models\Task::where('id', $item->task_id)->where('user_id', Auth::id())->first();
            if ($task) {
                \App\Services\Plan\TaskSchedulingService::syncDueDateFromItems(Auth::user(), $task);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', __('Moved to backlog.'));
    }

    /**
     * Cancel an unresolved allocation. History is preserved, nothing is deleted.
     */
    public function cancel(Request $request, PlanItem $item)
    {
        $this->authorizeItem($item);
        abort_unless($item->isPending(), 422, __('Only pending items can be decided.'));
        $data = $request->validate(['reason' => 'nullable|string|max:2000']);

        DB::transaction(function () use ($item, $data) {
            $item->moves()->create([
                'from_date' => $item->date->toDateString(),
                'to_date' => $item->date->toDateString(),
                'from_period' => $item->period,
                'to_period' => $item->period,
                'move_type' => PlanMove::TYPE_CANCEL,
                'reason' => $data['reason'] ?? null,
            ]);
            $item->update(['decision_status' => PlanItem::DECISION_CANCELLED]);
        });
        // S1′: remaining active items re-derive the task's day (untouched if none).

        if ($item->task_id) {
            $task = \App\Models\Task::where('id', $item->task_id)->where('user_id', Auth::id())->first();
            if ($task) {
                \App\Services\Plan\TaskSchedulingService::syncDueDateFromItems(Auth::user(), $task);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', __('Allocation cancelled.'));
    }

    private function authorizeItem(PlanItem $item): void
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if($item->plan === null || $item->plan->user_id !== Auth::id(), 403);
    }
}
