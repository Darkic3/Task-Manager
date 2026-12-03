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
        $goal = Goal::forUser(Auth::id())->active()->first();
        if (! $goal) {
            $any = Goal::forUser(Auth::id())->latest('id')->first();
            if (! $any) {
                return redirect()->route('goals.setup');
            }
            // Has goals but none active → edit the latest (archived/completed view).
            return redirect()->route('goals.edit');
        }

        return redirect()->route('goals.edit');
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

        return view('goals.form', ['goal' => null, 'projects' => $projects, 'mode' => 'setup']);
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
        $routines = \App\Models\Routine::where('user_id', Auth::id())
            ->orderBy('title')->get(['id', 'title', 'tracking_mode', 'value_kind']);

        return view('goals.form', [
            'goal' => $goal, 'projects' => $projects, 'mode' => 'edit',
            'routineLinks' => $links, 'routineStats' => $routineStats, 'routines' => $routines,
        ]);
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

        $goal->update($request->validated());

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
