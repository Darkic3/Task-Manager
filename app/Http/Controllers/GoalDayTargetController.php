<?php

namespace App\Http\Controllers;

use App\Models\Goal;
use App\Models\GoalDayTarget;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class GoalDayTargetController extends Controller
{
    /**
     * Upsert today's goal (B7.3). project_id null = whole goal.
     * Uniqueness of (goal_id, date, NULL project_id) is enforced here:
     * at most one null-project row per goal+date (update or create).
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        $goal = Goal::forUser($user->id)->active()->first();
        abort_if(! $goal, 404);
        abort_if($goal->user_id !== $user->id, 403);

        $data = $request->validate([
            'date' => 'required|date',
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $user->id)],
            'minutes' => 'nullable|integer|min:1|max:1440',
            'blocks' => 'nullable|integer|min:1|max:100',
            'pages' => 'nullable|numeric|min:0.5|max:9999',
            'note' => 'nullable|string|max:255',
        ]);

        if (! empty($data['project_id']) && $goal->project_id !== null) {
            $allowed = array_merge([(int) $goal->project_id], $this->descendantsOf($user->id, (int) $goal->project_id));
            abort_unless(in_array((int) $data['project_id'], $allowed, true), 422, __('Invalid project.'));
        }

        $date = Carbon::parse($data['date'])->toDateString();
        $attrs = ['user_id' => $user->id, 'goal_id' => $goal->id, 'date' => $date, 'project_id' => $data['project_id'] ?? null];

        $values = array_filter([
            'minutes' => $data['minutes'] ?? null,
            'blocks' => $data['blocks'] ?? null,
            'pages' => isset($data['pages']) ? round((float) $data['pages'], 1) : null,
            'note' => $data['note'] ?? null,
        ], fn ($v) => $v !== null);

        if ($values === []) {
            // Empty form clears the target.
            GoalDayTarget::where($attrs)->delete();
            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'cleared' => true]);
            }

            return back()->with('success', $date === today()->toDateString()
                ? __('Today goal cleared.')
                : __('Day target cleared for :date.', ['date' => app_date($date)]));
        }

        // updateOrCreate with null project_id generates `where null`
        // correctly, so the null-project row stays unique per goal+date.
        $row = GoalDayTarget::updateOrCreate($attrs, $values);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'id' => $row->id, 'target' => $row->fresh()]);
        }

        return back()->with('success', $date === today()->toDateString()
            ? __('Today goal saved.')
            : __('Day target saved for :date.', ['date' => app_date($date)]));
    }

    /** @return array<int> */
    private function descendantsOf(int $userId, int $root): array
    {
        $childrenOf = [];
        foreach (\App\Models\Project::where('user_id', $userId)->get(['id', 'parent_id']) as $p) {
            if ($p->parent_id !== null) {
                $childrenOf[(int) $p->parent_id][] = (int) $p->id;
            }
        }
        $ids = [];
        $stack = [$root];
        $guard = 0;
        while ($stack !== [] && $guard++ < 1000) {
            $cur = array_pop($stack);
            foreach ($childrenOf[$cur] ?? [] as $ch) {
                if (! in_array($ch, $ids, true)) {
                    $ids[] = $ch;
                    $stack[] = $ch;
                }
            }
        }

        return $ids;
    }
}
