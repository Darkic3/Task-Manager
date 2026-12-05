<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateGoalWeekTargetRequest;
use App\Models\Goal;
use App\Models\GoalWeekTarget;
use App\Models\WeeklyPlan;
use App\Services\Goals\GoalWeekCardService;
use Carbon\Carbon;
use Illuminate\Http\Request;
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

    /**
     * Fresh card HTML for the week (R5.2): the planner modal calls this
     * after saving so the bars refresh without a full reload.
     * Optional ?goal= pins a specific own goal (403 on foreign goals).
     */
    public function card(Request $request, string $weekStart)
    {
        $user = Auth::user();
        if ($request->filled('goal')) {
            $goal = Goal::where('id', (int) $request->input('goal'))->firstOrFail();
            abort_if((int) $goal->user_id !== (int) $user->id, 403);
        } else {
            $goal = Goal::forUser($user->id)->active()->first();
        }
        abort_if(! $goal, 404);
        abort_if((int) $goal->user_id !== (int) $user->id, 403);
        try {
            $week = WeeklyPlan::weekStartFor($weekStart);
        } catch (\Throwable $e) {
            abort(422, __('Invalid week.'));
        }

        $data = GoalWeekCardService::data($user, $week);

        return response()->json([
            'ok' => true,
            'week_start' => $data['week_start'],
            'html' => view('plans._goal_card', ['goalCard' => $data])->render(),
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

        $levels = $request->levels();
        if ($request->input('input_mode') === 'daily') {
            // B7.1: daily averages → weekly totals (× study days of this week).
            // active_days is already a week-scale count: keep as-is (cap 7).
            $days = self::studyDays($user, $goal, $week);
            foreach ($levels as $m => $row) {
                foreach (['floor', 'target', 'stretch'] as $k) {
                    if ($row[$k] === null) {
                        continue;
                    }
                    if ($m === 'active_days') {
                        $levels[$m][$k] = min(7, max(0, (int) round($row[$k])));
                        continue;
                    }
                    $levels[$m][$k] = $m === 'pages' || $m === 'volume'
                        ? round($row[$k] * $days, 1)
                        : (int) round($row[$k] * $days);
                }
            }
        }

        $target = GoalWeekTarget::updateOrCreate(
            ['goal_id' => $goal->id, 'week_start' => $week->toDateString()],
            [
                'user_id' => $user->id,
                'levels' => $levels,
                'note' => $request->input('note'),
                'origin' => self::resolveOrigin($request),
            ]
        );

        // B7.2: per-project levels (only inside the goal subtree).
        $allowed = $goal->project_id !== null
            ? array_merge([$goal->project_id], self::descendantsOf($user->id, (int) $goal->project_id))
            : [];
        foreach ($request->projectLevels() as $pid => $metrics) {
            if ($goal->project_id === null || ! in_array($pid, $allowed, true)) {
                abort(422, __('Invalid project.'));
            }
            if ($metrics === []) {
                \App\Models\GoalWeekProjectTarget::where('user_id', $user->id)
                    ->where('goal_id', $goal->id)
                    ->whereDate('week_start', $week->toDateString())
                    ->where('project_id', $pid)->delete();
                continue;
            }
            if ($request->input('input_mode') === 'daily') {
                $days = self::studyDays($user, $goal, $week);
                foreach ($metrics as $m => $row) {
                    foreach (['floor', 'target', 'stretch'] as $k) {
                        if ($row[$k] === null) {
                            continue;
                        }
                        if ($m === 'active_days') {
                            $metrics[$m][$k] = min(7, max(0, (int) round($row[$k])));
                            continue;
                        }
                        $metrics[$m][$k] = $m === 'pages' || $m === 'volume'
                            ? round($row[$k] * $days, 1)
                            : (int) round($row[$k] * $days);
                    }
                }
            }
            \App\Models\GoalWeekProjectTarget::updateOrCreate(
                ['goal_id' => $goal->id, 'week_start' => $week->toDateString(), 'project_id' => $pid],
                ['user_id' => $user->id, 'levels' => $metrics]
            );
        }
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
     * One-tap rest-day toggle for a date (B7.4). Stored in the week's
     * rest_dates; creates the week target row if missing (levels stay empty).
     */
    public function toggleRest(Request $request, string $weekStart)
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
        $data = $request->validate(['date' => 'required|date']);
        $date = Carbon::parse($data['date'])->toDateString();
        abort_unless($date >= $week->toDateString() && $date <= $week->copy()->addDays(6)->toDateString(), 422, __('Date is outside this week.'));

        $target = GoalWeekTarget::firstOrCreate(
            ['goal_id' => $goal->id, 'week_start' => $week->toDateString()],
            ['user_id' => $user->id, 'levels' => [], 'origin' => 'manual']
        );
        $dates = array_values(array_filter(array_map(fn ($d) => substr((string) $d, 0, 10), (array) ($target->rest_dates ?? []))));
        if (in_array($date, $dates, true)) {
            $dates = array_values(array_diff($dates, [$date]));
            $rest = false;
        } else {
            $dates[] = $date;
            sort($dates);
            $rest = true;
        }
        $target->update(['rest_dates' => $dates]);
        GoalWeekCardService::forget($user, $goal, $week);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'date' => $date, 'is_rest' => $rest, 'rest_dates' => $dates]);
        }

        return back()->with('success', $rest ? __('Rest day set.') : __('Rest day cleared.'));
    }

    /** Study days of a week: 7 minus rest weekdays and rest_dates. */
    public static function studyDays($user, Goal $goal, Carbon $week): int
    {
        $rest = array_map('intval', (array) ($goal->rest_weekdays ?? []));
        $dates = GoalWeekTarget::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereDate('week_start', $week->toDateString())
            ->first(['rest_dates'])?->rest_dates ?? [];
        $dates = array_flip(array_map(fn ($d) => substr((string) $d, 0, 10), (array) $dates));
        $count = 0;
        for ($i = 0; $i < 7; $i++) {
            $d = $week->copy()->addDays($i);
            if (! isset($dates[$d->toDateString()]) && ! in_array(($d->dayOfWeek + 1) % 7, $rest, true)) {
                $count++;
            }
        }

        return max(1, $count);
    }

    /** @return array<int> */
    private static function descendantsOf(int $userId, int $root): array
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
            foreach (['minutes', 'blocks', 'pages', 'tasks', 'active_days', 'volume'] as $m) {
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

