<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWeeklyExpectationRequest;
use App\Models\WeeklyExpectation;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PlanExpectationController extends Controller
{
    /**
     * Metric metadata for form hints and unit suggestions.
     * No conversion is ever applied: the stored unit is shown verbatim.
     *
     * @return array<string, array{hint: string, units: string[]}>
     */
    public static function metricMeta(): array
    {
        return [
            'duration' => [
                'hint' => __('Target in minutes or hours (stored as entered, no conversion).'),
                'units' => [__('minutes'), __('hours')],
            ],
            'quantity' => [
                'hint' => __('Target in pages, tests, chapters, verses, …'),
                'units' => [__('pages'), __('tests'), __('chapters'), __('verses'), __('count')],
            ],
            'frequency' => [
                'hint' => __('Target in sessions or occurrences per week.'),
                'units' => [__('sessions'), __('times')],
            ],
            'completion' => [
                'hint' => __('Target in completed items.'),
                'units' => [__('items')],
            ],
        ];
    }

    public function index(Request $request, ?string $weekStart = null)
    {
        $user = Auth::user();

        try {
            $week = $weekStart === null
                ? WeeklyPlan::weekStartFor(today())
                : WeeklyPlan::weekStartFor($weekStart);
        } catch (\Throwable $e) {
            return redirect()->route('plans.expectations.index');
        }

        $plan = WeeklyPlan::where('user_id', $user->id)
            ->whereDate('week_start', $week->toDateString())
            ->with('expectations')
            ->first();

        $currentWeek = WeeklyPlan::weekStartFor(today());

        // Edit target is scoped to the visible plan; unknown ids are ignored.
        $editing = null;
        if ($plan && $request->filled('edit')) {
            $editing = $plan->expectations->firstWhere('id', (int) $request->input('edit'));
        }

        return view('plans.expectations.index', [
            'week' => $week,
            'weekEnd' => $week->copy()->addDays(6),
            'weekLabel' => app()->getLocale() === 'fa'
                ? app_human_date($week).' تا '.app_human_date($week->copy()->addDays(6))
                : $week->format('D, M j').' – '.$week->copy()->addDays(6)->format('D, M j, Y'),
            'prevWeek' => $week->copy()->subDays(7),
            'nextWeek' => $week->copy()->addDays(7),
            'isCurrentWeek' => $week->isSameDay($currentWeek),
            'plan' => $plan,
            'expectations' => $plan ? $plan->expectations : collect(),
            'editing' => $editing,
            'metricMeta' => self::metricMeta(),
        ]);
    }

    /**
     * Create the weekly plan for the given week (idempotent: reuses the
     * existing plan instead of duplicating it).
     */
    public function storeWeek(Request $request)
    {
        $data = $request->validate(['week_start' => 'required|date']);

        $plan = WeeklyPlan::firstOrCreate(
            [
                'user_id' => Auth::id(),
                'week_start' => WeeklyPlan::weekStartFor($data['week_start'])->toDateString(),
            ],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );

        return redirect()
            ->route('plans.expectations.index', ['weekStart' => $plan->week_start->toDateString()])
            ->with('success', __('Weekly plan ready.'));
    }

    public function store(StoreWeeklyExpectationRequest $request)
    {
        // Expectation fields are already validated by the form request;
        // only the week selector needs validating here.
        $data = array_merge(
            $request->validated(),
            $request->validate(['week_start' => 'required|date'])
        );

        $plan = WeeklyPlan::firstOrCreate(
            [
                'user_id' => Auth::id(),
                'week_start' => WeeklyPlan::weekStartFor($data['week_start'])->toDateString(),
            ],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );

        $plan->expectations()->create([
            'title' => trim($data['title']),
            'category' => isset($data['category']) ? trim($data['category']) ?: null : null,
            'metric_type' => $data['metric_type'],
            'target_value' => $data['target_value'],
            'unit' => isset($data['unit']) ? trim($data['unit']) ?: null : null,
            'sort_order' => $data['sort_order'] ?? $this->nextSortOrder($plan),
        ]);

        return redirect()
            ->route('plans.expectations.index', ['weekStart' => $plan->week_start->toDateString()])
            ->with('success', __('Expectation added.'));
    }

    public function update(StoreWeeklyExpectationRequest $request, WeeklyExpectation $expectation)
    {
        $this->authorizeExpectation($expectation);
        $data = $request->validated();

        $expectation->update([
            'title' => trim($data['title']),
            'category' => isset($data['category']) ? trim($data['category']) ?: null : null,
            'metric_type' => $data['metric_type'],
            'target_value' => $data['target_value'],
            'unit' => isset($data['unit']) ? trim($data['unit']) ?: null : null,
            'sort_order' => $data['sort_order'] ?? $expectation->sort_order,
        ]);

        $week = $expectation->plan->week_start->toDateString();

        return redirect()
            ->route('plans.expectations.index', ['weekStart' => $week])
            ->with('success', __('Expectation updated.'));
    }

    public function destroy(WeeklyExpectation $expectation)
    {
        $this->authorizeExpectation($expectation);
        $week = $expectation->plan->week_start->toDateString();
        $expectation->delete();

        return redirect()
            ->route('plans.expectations.index', ['weekStart' => $week])
            ->with('success', __('Expectation deleted.'));
    }

    private function authorizeExpectation(WeeklyExpectation $expectation): void
    {
        abort_if($expectation->plan === null || $expectation->plan->user_id !== Auth::id(), 403);
    }

    private function nextSortOrder(WeeklyPlan $plan): int
    {
        return (int) ($plan->expectations()->max('sort_order') ?? -1) + 1;
    }
}
