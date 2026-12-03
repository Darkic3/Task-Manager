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

        return view('goals.form', ['goal' => $goal, 'projects' => $projects, 'mode' => 'edit']);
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
