<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGoalRoutineLinkRequest;
use App\Models\Goal;
use App\Models\GoalRoutineLink;
use Illuminate\Support\Facades\Auth;

class GoalRoutineLinkController extends Controller
{
    public function store(StoreGoalRoutineLinkRequest $request)
    {
        $user = Auth::user();
        $goal = Goal::forUser($user->id)->active()->first()
            ?? Goal::forUser($user->id)->latest('id')->first();
        abort_if(! $goal, 404);
        abort_if($goal->user_id !== $user->id, 403);

        $v = $request->validated();
        $direction = $v['direction'] ?? match ($v['role'] ?? null) {
            'avoid' => GoalRoutineLink::DIRECTION_AGAINST,
            'wake' => GoalRoutineLink::DIRECTION_WAKE,
            'sleep' => GoalRoutineLink::DIRECTION_SLEEP,
            default => GoalRoutineLink::DIRECTION_FOR,
        };
        $role = $v['role'] ?? (GoalRoutineLink::DIRECTION_ROLES[$direction] ?? 'build');

        $link = $goal->routineLinks()->updateOrCreate(
            ['routine_id' => $v['routine_id']],
            [
                'user_id' => $user->id,
                'role' => $role,
                'direction' => $direction,
                'target_note' => $v['target_note'] ?? null,
                'target_time' => $v['target_time'] ?? null,
                'target_value' => $v['target_value'] ?? null,
                'sort_order' => (int) ($goal->routineLinks()->max('sort_order') ?? -1) + 1,
            ]
        );

        return back()->with('success', __('Routine linked.'));
    }

    public function destroy(GoalRoutineLink $link)
    {
        abort_if($link->user_id !== Auth::id(), 403);
        abort_if($link->goal === null || $link->goal->user_id !== Auth::id(), 403);
        $link->delete();

        return back()->with('success', __('Link removed.'));
    }
}
