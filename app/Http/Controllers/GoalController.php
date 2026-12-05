<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGoalRequest;
use App\Http\Requests\UpdateGoalRequest;
use App\Models\Goal;
use App\Models\Project;
use App\Services\GoalService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GoalController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $goal = Goal::forUser($user->id)->active()->first()
            ?? Goal::forUser($user->id)->latest('id')->first();
        if (! $goal) {
            return redirect()->route('goals.setup');
        }

        $data = \Illuminate\Support\Facades\Cache::remember(
            'goals:dashboard:'.\App\Services\Goals\GoalCache::version($user->id).":{$user->id}:{$goal->id}",
            60,
            fn () => $this->dashboardData($user, $goal)
        );

        return view('goals.index', $data);
    }

    /** Dashboard payload (cached 60s; chart window capped at last 26 weeks). */
    private function dashboardData($user, Goal $goal): array
    {
        $today = today()->startOfDay();
        $daysToTarget = $goal->target_date
            ? max(0, (int) $today->diffInDays($goal->target_date->copy()->startOfDay(), false))
            : null;

        $start = $goal->start_date ? $goal->start_date->copy()->startOfDay() : $today->copy();
        $rampEnd = $goal->ramp_end_date
            ? $goal->ramp_end_date->copy()->startOfDay()
            : ($goal->target_date ? $goal->target_date->copy()->subDays(21)->startOfDay() : $today->copy());
        $rampPct = 0;
        if ($rampEnd->gt($start)) {
            $rampPct = (int) round(max(0, min(1, $start->diffInDays(min($today, $rampEnd)) / max(1, $start->diffInDays($rampEnd)))) * 100);
        } elseif ($today->gte($rampEnd)) {
            $rampPct = 100;
        }

        $endWeek = \App\Models\WeeklyPlan::weekStartFor($today);
        $firstWeek = \App\Models\WeeklyPlan::weekStartFor($start);
        $minWeek = $endWeek->copy()->subDays(7 * 25);
        if ($firstWeek->lt($minWeek)) {
            $firstWeek = $minWeek;
        }

        $range = \App\Services\Goals\GoalMetricsService::range($user, $goal, $firstWeek, $endWeek->copy()->addDays(6));
        $targets = \App\Models\GoalWeekTarget::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereBetween('week_start', [$firstWeek->toDateString(), $endWeek->toDateString()])
            ->pluck('levels', 'week_start')
            ->mapWithKeys(fn ($lv, $k) => [\Carbon\Carbon::parse($k)->toDateString() => $lv])
            ->all();

        // Per-week series from the range daily buckets.
        $weeks = [];
        $cursor = $firstWeek->copy();
        while ($cursor->lte($endWeek)) {
            $weeks[] = $cursor->toDateString();
            $cursor->addDays(7);
        }
        $byWeek = [];
        foreach ($range['daily'] ?? [] as $d) {
            $wk = \App\Models\WeeklyPlan::weekStartFor($d['date'])->toDateString();
            $byWeek[$wk]['minutes'] = ($byWeek[$wk]['minutes'] ?? 0) + (int) ($d['minutes'] ?? 0);
        }
        $chart = [];
        $weeksHitFloor = 0;
        foreach ($weeks as $wk) {
            $mins = (int) ($byWeek[$wk]['minutes'] ?? 0);
            $ideal = \App\Services\Goals\RampService::idealWeekly($goal, \Carbon\Carbon::parse($wk));
            $lv = $targets[$wk] ?? [];
            $floor = isset($lv['minutes']['floor']) ? (float) $lv['minutes']['floor'] : null;
            if ($floor !== null && $mins >= $floor) {
                $weeksHitFloor++;
            }
            $chart[] = [
                'week' => $wk,
                'actual_daily' => round($mins / 7, 1),
                'ideal_daily' => round($ideal / 7, 1),
                'target_daily' => isset($lv['minutes']['target']) && $lv['minutes']['target'] !== null
                    ? round(((float) $lv['minutes']['target']) / 7, 1) : null,
                'floor' => $floor,
            ];
        }

        return [
            'goal' => $goal,
            'daysToTarget' => $daysToTarget,
            'rampPct' => $rampPct,
            'rampEnd' => $rampEnd,
            'overall' => \App\Services\Goals\GoalOverallService::data($user, $goal),
            'planned' => \App\Services\Goals\GoalPlanMetricsService::week($user, $goal, $today),
            'idealToday' => \App\Services\Goals\RampService::idealDailyMinutesOn($goal, $today),
            'chart' => $chart,
            'totals' => [
                'minutes' => $range['minutes'] ?? 0,
                'hours' => round((($range['minutes'] ?? 0) / 60), 1),
                'pages' => $range['pages'] ?? 0,
                'blocks' => $range['blocks'] ?? 0,
                'tasks' => (($range['tasks_done_leaf'] ?? 0) + ($range['tasks_done_parent'] ?? 0)),
                'weeks_hit_floor' => $weeksHitFloor,
                'weeks_total' => count($weeks),
            ],
            'weekCard' => \App\Services\Goals\GoalWeekCardService::data($user, $today),
            'todayData' => \App\Services\Goals\GoalMetricsService::today($user, $goal, $today),
            'habits' => $this->habitsData($goal),
            'lastReview' => \App\Models\GoalReview::where('user_id', $user->id)
                ->where('goal_id', $goal->id)->orderByDesc('week_start')->first(),
            'weekStart' => $endWeek,
        ];
    }

    public function setup()
    {
        $user = Auth::user();
        $goal = Goal::forUser($user->id)->active()->first();
        // Setup is for a fresh goal; if one is active, steer to edit.
        if ($goal) {
            return redirect()->route('goals.edit');
        }
        $projects = Project::where('user_id', $user->id)->whereNull('parent_id')
            ->orderBy('sort_order')->orderBy('id')->get(['id', 'name']);
        $routines = \App\Models\Routine::where('user_id', $user->id)
            ->orderBy('title')->get(['id', 'title', 'tracking_mode', 'value_kind', 'value_unit', 'behavior_type']);

        return view('goals.form', ['goal' => null, 'projects' => $projects, 'routines' => $routines, 'mode' => 'setup']);
    }

    public function store(StoreGoalRequest $request)
    {
        $data = $request->validated();
        $archiveOthers = (bool) ($data['archive_others'] ?? false);
        unset($data['archive_others']);

        $goal = GoalService::create(Auth::user(), $data, $archiveOthers);

        return redirect()->route('goals.edit')->with('success', __('Goal created.'));
    }

    public function edit()
    {
        $goal = Goal::forUser(Auth::id())->active()->first()
            ?? Goal::forUser(Auth::id())->latest('id')->first();
        abort_if(! $goal, 404);
        abort_if($goal->user_id !== Auth::id(), 403);

        $projects = Project::where('user_id', Auth::id())->whereNull('parent_id')
            ->orderBy('sort_order')->orderBy('id')->get(['id', 'name']);

        // B5: supporting habits (read-only stats, links CRUD in form below).
        $goal->loadMissing('projectLinks');
        $habits = $this->habitsData($goal);
        $routines = \App\Models\Routine::withTrashed()->where('user_id', Auth::id())
            ->orderBy('title')->get(['id', 'title', 'tracking_mode', 'value_kind', 'value_unit', 'behavior_type', 'deleted_at']);

        $linkMap = [];
        foreach ($habits['links'] as $l) {
            $linkMap[(int) $l->routine_id] = $l;
        }

        return view('goals.form', [
            'goal' => $goal, 'projects' => $projects, 'mode' => 'edit',
            'routineLinks' => $habits['links'], 'routineStats' => $habits['stats'], 'routines' => $routines,
            'selectedProjectIds' => $goal->allProjectIds(),
            'selectedRoutineIds' => $habits['links']->map(fn ($l) => (int) $l->routine_id)->all(),
            'linkMap' => $linkMap,
        ]);
    }

    /** Supporting-habit links + read-only stats for a goal. */
    private function habitsData(Goal $goal): array
    {
        $links = $goal->routineLinks()->with(['routine' => fn ($q) => $q->withTrashed()])->get();
        $week = \App\Models\WeeklyPlan::weekStartFor(today());
        $prev = $week->copy()->subDays(7);
        $routineStats = [];
        foreach ($links as $link) {
            $r = $link->routine;
            if (! $r) {
                continue;
            }
            $stat = [
                'adherence7' => $r->adherence(7)['rate'] ?? 0,
                'adherence30' => $r->adherence(30)['rate'] ?? 0,
                'streak' => $r->streakStats()['current'] ?? 0,
                'avg_this' => null, 'avg_prev' => null, 'trashed' => (bool) $r->trashed(),
            ];
            if ($r->isTimeValue()) {
                $stat['avg_this'] = $this->avgTimeValue($r, $week, $week->copy()->addDays(6));
                $stat['avg_prev'] = $this->avgTimeValue($r, $prev, $prev->copy()->addDays(6));
            }
            $routineStats[$link->id] = $stat;
        }

        return ['links' => $links, 'stats' => $routineStats];
    }

    /** Average clock value (minutes from midnight) for time-kind routines. */
    private function avgTimeValue(\App\Models\Routine $routine, Carbon $from, Carbon $to): ?float
    {
        $avg = \App\Models\RoutineLog::where('routine_id', $routine->id)
            ->where('user_id', $routine->user_id)
            ->whereNull('checklist_item_id')
            ->whereBetween('completed_date', [$from->toDateString(), $to->toDateString()])
            ->avg('value');

        return $avg !== null ? round((float) $avg, 1) : null;
    }

    public function update(UpdateGoalRequest $request)
    {
        $goal = Goal::forUser(Auth::id())->active()->first()
            ?? Goal::forUser(Auth::id())->latest('id')->first();
        abort_if(! $goal, 404);
        abort_if($goal->user_id !== Auth::id(), 403);

        $data = $request->validated();
        $projectIds = $data['project_ids'] ?? null;
        $routineIds = $data['routine_ids'] ?? null;
        $routineLinks = $data['routine_links'] ?? null;
        unset($data['project_ids'], $data['routine_ids'], $data['routine_links']);
        if (($data['kind'] ?? $goal->kind) === Goal::KIND_HABIT && empty($data['target_date'])) {
            $data['target_date'] = null;
            $data['ramp_end_date'] = $data['ramp_end_date'] ?? null;
        }
        if (is_array($projectIds) && $projectIds !== []) {
            $projectIds = array_values(array_unique(array_map('intval', $projectIds)));
            $data['project_id'] = $projectIds[0];
        }

        $goal->update($data);

        if (is_array($projectIds)) {
            \App\Services\GoalService::syncProjects($goal->fresh(), $projectIds);
        }
        if (is_array($routineLinks)) {
            \App\Services\GoalService::syncRoutineLinks($goal->fresh(), $routineLinks);
        } elseif (is_array($routineIds)) {
            \App\Services\GoalService::syncRoutines($goal->fresh(), $routineIds);
        }

        return redirect()->route('goals.edit')->with('success', __('Goal updated.'));
    }

    public function archive(Request $request)
    {
        $goal = Goal::forUser(Auth::id())->active()->first();
        abort_if(! $goal, 404);
        abort_if($goal->user_id !== Auth::id(), 403);

        $goal->update(['status' => Goal::STATUS_ARCHIVED]);

        return redirect()->route('goals.setup')->with('success', __('Goal archived.'));
    }
}
