<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateGoalWeekTargetRequest;
use App\Models\Goal;
use App\Models\GoalWeekTarget;
use App\Models\WeeklyPlan;
use App\Services\Goals\GoalWeekCardService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class GoalWeekTargetController extends Controller
{
    /** JSON for the inline form: current levels + prev levels + prev actuals. */
    public function show(string $weekStart)
    {
        $user = Auth::user();
        $goal = Goal::forUser($user->id)->active()->first();
        abort_if(! $goal, 404);
        try {
            $week = WeeklyPlan::weekStartFor($weekStart);
        } catch (\Throwable $e) {
            abort(422, __('Invalid week.'));
        }

        $data = GoalWeekCardService::data($user, $week);

        return response()->json([
            'ok' => true,
            'week_start' => $data['week_start'],
            'levels' => $data['levels'],
            'prev_levels' => $data['prev_levels'],
            'prev_actual' => $data['prev_actual'],
        ]);
    }

    public function update(UpdateGoalWeekTargetRequest $request, string $weekStart)
    {
        $user = Auth::user();
        $goal = Goal::forUser($user->id)->active()->first();
        abort_if(! $goal, 404);
        abort_if($goal->user_id !== $user->id, 403);
        try {
            $week = WeeklyPlan::weekStartFor($weekStart);
        } catch (\Throwable $e) {
            abort(422, __('Invalid week.'));
        }

        $target = GoalWeekTarget::updateOrCreate(
            ['goal_id' => $goal->id, 'week_start' => $week->toDateString()],
            [
                'user_id' => $user->id,
                'levels' => $request->levels(),
                'note' => $request->input('note'),
                'origin' => 'manual',
            ]
        );
        GoalWeekCardService::forget($user, $goal, $week);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'week_start' => $target->week_start->toDateString(), 'levels' => $target->levels]);
        }

        return back()->with('success', __('Weekly levels saved.'));
    }

    /** Copy previous week's levels into this week (upsert). */
    public function copy(string $weekStart)
    {
        $user = Auth::user();
        $goal = Goal::forUser($user->id)->active()->first();
        abort_if(! $goal, 404);
        abort_if($goal->user_id !== $user->id, 403);
        try {
            $week = WeeklyPlan::weekStartFor($weekStart);
        } catch (\Throwable $e) {
            abort(422, __('Invalid week.'));
        }

        $prev = $week->copy()->subDays(7);
        $prevTarget = GoalWeekTarget::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereDate('week_start', $prev->toDateString())
            ->first(['levels']);

        $target = GoalWeekTarget::updateOrCreate(
            ['goal_id' => $goal->id, 'week_start' => $week->toDateString()],
            [
                'user_id' => $user->id,
                'levels' => $prevTarget?->levels ?? [],
                'origin' => 'manual',
            ]
        );
        GoalWeekCardService::forget($user, $goal, $week);

        if (request()->expectsJson()) {
            return response()->json(['ok' => true, 'week_start' => $target->week_start->toDateString(), 'levels' => $target->levels, 'copied' => $prevTarget !== null]);
        }

        return back()->with('success', $prevTarget ? __('Copied from last week.') : __('No previous levels; started empty.'));
    }
}
