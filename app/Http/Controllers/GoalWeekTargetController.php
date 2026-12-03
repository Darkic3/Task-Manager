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

    /** Rule-based suggestion for the displayed week (read-only, never saved). */
    public function suggest(string $weekStart)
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

        return response()->json([
            'ok' => true,
            'week_start' => $week->toDateString(),
            'current_levels' => GoalWeekTarget::where('user_id', $user->id)
                ->where('goal_id', $goal->id)
                ->whereDate('week_start', $week->toDateString())
                ->first(['levels'])?->levels ?? [],
            'suggestion' => \App\Services\Goals\RampService::suggest($user, $goal, $week),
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
                'origin' => self::resolveOrigin($request),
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

    /**
     * Origin for the saved levels: suggestion (applied untouched) or
     * edited_suggestion (touched after applying). Defaults to manual.
     */
    private static function resolveOrigin(UpdateGoalWeekTargetRequest $request): string
    {
        $asked = $request->input('origin', 'manual');
        if (! in_array($asked, ['suggestion', 'edited_suggestion'], true)) {
            return 'manual';
        }
        $snap = $request->input('suggested_levels');
        if (is_array($snap) && $snap !== []) {
            $norm = function ($lv) {
                if (! is_array($lv)) {
                    return null;
                }
                $n = fn ($v) => $v === null || $v === '' ? null : (is_numeric($v) ? (float) $v : null);
                $r = ['floor' => $n($lv['floor'] ?? null), 'target' => $n($lv['target'] ?? null), 'stretch' => $n($lv['stretch'] ?? null)];

                return ($r['floor'] === null && $r['target'] === null && $r['stretch'] === null) ? null : $r;
            };
            $same = true;
            foreach (['minutes', 'blocks', 'pages', 'tasks'] as $m) {
                $a = $norm($request->input("levels.{$m}"));
                $b = $norm($snap[$m] ?? null);
                if (json_encode($a) !== json_encode($b)) {
                    $same = false;
                    break;
                }
            }
            if ($asked === 'suggestion' && ! $same) {
                return 'edited_suggestion';
            }
            if ($asked === 'edited_suggestion' && $same) {
                return 'suggestion';
            }
        }

        return $asked;
    }
}
