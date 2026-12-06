<?php

namespace Tests\Feature;

use App\Models\Goal;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoalDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function goal(User $user): Goal
    {
        return Goal::create([
            'user_id' => $user->id, 'title' => 'My goal',
            'target_date' => today()->addDays(40)->toDateString(),
            'start_date' => today()->subDays(20)->toDateString(),
            'baseline_daily_minutes' => 30, 'ideal_daily_minutes' => 120,
            'status' => 'active',
        ]);
    }

    public function test_dashboard_renders_all_sections(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        \App\Models\GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $ws->toDateString(),
            'levels' => ['minutes' => ['floor' => 100, 'target' => 200, 'stretch' => 300]]]);
        $task = Task::factory()->create(['user_id' => $user->id]);
        $at = $ws->copy()->addDays(1)->setTime(9, 0);
        TimeEntry::create(['user_id' => $user->id, 'task_id' => $task->id,
            'started_at' => $at, 'ended_at' => $at->copy()->addMinutes(40),
            'duration_seconds' => 2400, 'status' => 'stopped', 'is_study' => true, 'pages_read' => 8]);

        $html = $this->actingAs($user)->get(route('goals.index'))->assertOk()->getContent();
        $this->assertStringContainsString('My goal', $html);
        $this->assertStringContainsString('days to target', $html);
        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('Totals', $html);
        $this->assertStringContainsString('Supporting habits', $html);
        $this->assertStringContainsString('Last review', $html);
        $this->assertStringContainsString('data-goal-card', $html);
    }

    public function test_dashboard_without_goal_redirects_and_isolation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('goals.index'))->assertRedirect(route('goals.setup'));

        $owner = User::factory()->create();
        $this->goal($owner);
        // Other user still gets their own setup redirect, never owner's data.
        $this->actingAs($user)->get(route('goals.index'))->assertRedirect(route('goals.setup'));
    }

    public function test_today_widget_in_day_view(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        \App\Models\GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $ws->toDateString(),
            'levels' => ['minutes' => ['floor' => 100, 'target' => 200, 'stretch' => 300]]]);

        $html = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => today()->toDateString()]))->json('html');
        $this->assertStringContainsString('data-goal-today-widget', $html);
        $this->assertStringContainsString('today is enough', $html);
    }
}
