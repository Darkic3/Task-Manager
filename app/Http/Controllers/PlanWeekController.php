<?php

namespace App\Http\Controllers;

use App\Models\DayZone;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PlanWeekController extends Controller
{
    use Concerns\GroupsPlanItems;
    public function index(Request $request, ?string $weekStart = null)
    {
        $user = Auth::user();

        try {
            $week = $weekStart === null
                ? WeeklyPlan::weekStartFor(today())
                : WeeklyPlan::weekStartFor($weekStart);
        } catch (\Throwable $e) {
            return redirect()->route('plans.week.index');
        }

        // Workout blocks for today..weekEnd (past days are skipped inside).
        // Runs before the loads so fresh blocks are already included.
        $weekEnd = $week->copy()->addDays(6);
        app(\App\Services\WorkoutBlockService::class)->ensureBlocks($user, $week, $weekEnd);

        $plan = WeeklyPlan::where('user_id', $user->id)
            ->whereDate('week_start', $week->toDateString())
            ->with([
                'expectations',
                'items' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'items.task' => fn ($q) => $q->select('id', 'user_id', 'project_id', 'title', 'status', 'priority', 'due_date'),
                'items.task.project' => fn ($q) => $q->select('id', 'name'),
            ])
            ->first();

        $items = $plan ? $plan->items : collect();
        $currentWeek = WeeklyPlan::weekStartFor(today());

        // Seven day columns (Saturday → Friday).
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $date = $week->copy()->addDays($i);
            $dayItems = $items->filter(
                fn ($item) => $item->date && $item->date->toDateString() === $date->toDateString()
            )->values();
            $days[] = [
                'date' => $date,
                'items' => $dayItems,
                'groups' => $this->groupItemsByPeriod($dayItems),
                'isToday' => $date->isSameDay(now()),
            ];
        }

        // Static planned totals (labelled planned, never actual).
        $plannedMinutes = (int) $items->sum('expected_minutes');
        // User-wide unresolved count: allocations from older weeks stay
        // visible here until the user decides, independently of this board.
        $pendingPastCount = \App\Models\PlanItem::forUser($user->id)->unresolved()->count();

        $shared = [
            'week' => $week,
            'weekEnd' => $weekEnd,
            'weekLabel' => app()->getLocale() === 'fa'
                ? app_human_date($week).' تا '.app_human_date($weekEnd)
                : $week->format('D, M j').' – '.$weekEnd->format('D, M j, Y'),
            'prevWeek' => $week->copy()->subDays(7),
            'nextWeek' => $week->copy()->addDays(7),
            'isCurrentWeek' => $week->isSameDay($currentWeek),
            'plan' => $plan,
            'days' => $days,
            'expectations' => $plan ? $plan->expectations : collect(),
            'plannedMinutes' => $plannedMinutes,
            'pendingPastCount' => $pendingPastCount,
            'periodMeta' => $this->planPeriodMeta(),
            'periodOrder' => $this->planPeriodOrder(),
        ];

        // A6 grid: one week() fetch + the zone template (both fixed count).
        $shared['timelineWeek'] = app(\App\Services\DayTimelineService::class)->week($user, $week);
        $shared['zoneTemplate'] = DayZone::forUser($user->id)
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'name', 'kind', 'color', 'icon', 'start_time', 'end_time', 'capacity_minutes', 'legacy_period']);

        return view('plans.week.timeline', $shared);
    }
}
