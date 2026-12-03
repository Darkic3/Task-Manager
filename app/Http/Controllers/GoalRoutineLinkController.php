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

        $link = $goal->routineLinks()->updateOrCreate(
            ['routine_id' => $request->validated()['routine_id']],
            [
                'user_id' => $user->id,
                'role' => $request->validated()['role'],
                'target_note' => $request->validated()['target_note'] ?? null,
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
