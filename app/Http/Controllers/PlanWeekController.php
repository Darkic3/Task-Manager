<?php

namespace App\Http\Controllers;

use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PlanWeekController extends Controller
{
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
        $weekEnd = $week->copy()->addDays(6);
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
                'groups' => $this->groupByPeriod($dayItems),
                'isToday' => $date->isSameDay(now()),
            ];
        }

        // Static planned totals (labelled planned, never actual).
        $plannedMinutes = (int) $items->sum('expected_minutes');

        return view('plans.week.index', [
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
            'periodMeta' => $this->periodMeta(),
            'periodOrder' => $this->periodOrder(),
        ]);
    }

    /**
     * Group a day's items by period; null-period items form the
     * "unassigned" group shown last.
     *
     * @return array<int, array{key: ?string, label: string, icon: string, color: string, items: \Illuminate\Support\Collection}>
     */
    private function groupByPeriod($dayItems): array
    {
        $meta = $this->periodMeta();
        $byPeriod = $dayItems->groupBy(fn ($item) => $item->period ?: '__none');
        $groups = [];

        foreach ($this->periodOrder() as $key) {
            if ($key === '__none' || ! $byPeriod->has($key)) {
                continue;
            }
            $groups[] = [
                'key' => $key,
                'label' => $meta[$key]['label'],
                'icon' => $meta[$key]['icon'],
                'color' => $meta[$key]['color'],
                'items' => $byPeriod->get($key)->values(),
            ];
        }

        if ($byPeriod->has('__none')) {
            $groups[] = [
                'key' => null,
                'label' => $meta['__none']['label'],
                'icon' => $meta['__none']['icon'],
                'color' => $meta['__none']['color'],
                'items' => $byPeriod->get('__none')->values(),
            ];
        }

        return $groups;
    }

    private function periodMeta(): array
    {
        $meta = collect(config('routines.periods', []))
            ->mapWithKeys(fn ($p, $k) => [$k => [
                'label' => __($p['label'] ?? $k),
                'icon' => $p['icon'] ?? 'bi-clock',
                'color' => $p['color'] ?? '#64748b',
            ]])->all();
        $meta['__none'] = ['label' => __('Anytime'), 'icon' => 'bi-inbox', 'color' => '#64748b'];

        return $meta;
    }

    private function periodOrder(): array
    {
        return array_values(array_merge(array_keys(config('routines.periods', [])), ['__none']));
    }
}
