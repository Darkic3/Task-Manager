<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlannerWeekMonthP4Test extends TestCase
{
    use RefreshDatabase;

    private function task(User $user, array $attrs = []): Task
    {
        $project = \App\Models\Project::factory()->create(['user_id' => $user->id]);

        return Task::factory()->create(array_merge([
            'user_id' => $user->id, 'project_id' => $project->id,
            'status' => 'to_do', 'due_date' => today()->toDateString(),
        ], $attrs));
    }

    public function test_day_page_redirects_into_planner(): void
    {
        $user = User::factory()->create();
        $day = today()->toDateString();

        $this->get(route('plans.day.index'))->assertRedirect(route('login'));
        $this->actingAs($user)->get(route('plans.day.index'))
            ->assertRedirect(route('planner.index', ['view' => 'day', 'date' => $day]));
        $this->actingAs($user)->get(route('plans.day.index', ['date' => '2020-01-04']))
            ->assertRedirect(route('planner.index', ['view' => 'day', 'date' => '2020-01-04']));
        $this->actingAs($user)->get(route('plans.day.index', ['legacy' => 1]))
            ->assertRedirect(route('planner.index', ['view' => 'day', 'date' => $day]));
        $this->actingAs($user)->get(route('plans.day.index', ['date' => 'junk']))
            ->assertRedirect(route('planner.index', ['view' => 'day', 'date' => today()->toDateString()]));
    }

    public function test_week_day_shows_plan_chips_without_duplicates(): void
    {
        $user = User::factory()->create();
        $day = today()->toDateString();
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        $plan = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => $week], ['status' => 'draft']);

        // Standalone allocation with a clock → chip.
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Solo study',
            'date' => $day, 'start_time' => '09:00', 'end_time' => '10:00', 'decision_status' => PlanItem::DECISION_PENDING, 'sort_order' => 0]);
        // Task-linked allocation for an open task due today → task card only, no chip.
        $task = $this->task($user, ['title' => 'Linked task']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();

        $weekPage = $this->actingAs($user)->get(route('planner.index', ['view' => 'week']))->assertOk();
        $html = $weekPage->getContent();
        $this->assertStringContainsString('Solo study', $html);
        $this->assertStringContainsString('09:00', $html);
        $this->assertStringContainsString('data-day-plans', $html);
        $this->assertStringContainsString('view=day&amp;date=' . $day, $html);
        // Task card renders the title twice (visible + title attr); the chip
        // row must not repeat it (dedupe by task_id) — assert on view data.
        $this->assertSame(2, substr_count($html, 'Linked task'));
        $col = collect($weekPage->viewData('days'))->firstWhere(fn ($d) => $d['date']->toDateString() === $day);
        $this->assertNotNull($col);
        $titles = array_column($col['planChips'], 'title');
        $this->assertContains('Solo study', $titles);
        $this->assertNotContains('Linked task', $titles);
        // Arrange-week link points at the weekly board.
        $this->assertStringContainsString(route('plans.week.index', ['weekStart' => WeeklyPlan::weekStartFor(today())->toDateString()]), $html);
    }

    public function test_month_counters_include_plan_items(): void
    {
        $user = User::factory()->create();
        $day = today()->toDateString();
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        $plan = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => $week], ['status' => 'draft']);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Solo month',
            'date' => $day, 'decision_status' => PlanItem::DECISION_PENDING, 'sort_order' => 0]);

        $month = $this->actingAs($user)->get(route('planner.index', ['view' => 'month']))->assertOk();
        $stats = $month->viewData('monthStats');
        $this->assertGreaterThanOrEqual(1, $stats['tasksOpen']);
        $html = $month->getContent();
        $this->assertStringContainsString('Solo month', $html);
    }

    public function test_old_day_links_point_to_planner(): void
    {
        $user = User::factory()->create();

        $week = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('planner.index', ['view' => 'day']), $week);
        // G1: the shared add sheet's log form posts to plans.day.daylog, whose
        // URL shares the /plans/day prefix — assert on the dated day page URL.
        $this->assertStringNotContainsString(route('plans.day.index', ['date' => today()->toDateString()]), $week);

        $needs = $this->actingAs($user)->get(route('plans.needs.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('planner.index', ['view' => 'day']), $needs);
    }
}
