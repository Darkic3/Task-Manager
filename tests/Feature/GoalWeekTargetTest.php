<?php

namespace Tests\Feature;

use App\Models\Goal;
use App\Models\GoalWeekTarget;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoalWeekTargetTest extends TestCase
{
    use RefreshDatabase;

    private function goal(User $user): Goal
    {
        return Goal::create([
            'user_id' => $user->id, 'title' => 'My goal',
            'target_date' => today()->addMonths(3)->toDateString(),
            'start_date' => today()->subMonth()->toDateString(),
            'baseline_daily_minutes' => 30, 'ideal_daily_minutes' => 180,
            'status' => 'active',
        ]);
    }

    public function test_upsert_and_validation(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today())->toDateString();

        $payload = ['levels' => [
            'minutes' => ['floor' => 100, 'target' => 200, 'stretch' => 300],
            'pages' => ['floor' => 10, 'target' => 20, 'stretch' => 30],
        ], 'note' => 'hello'];
        $this->actingAs($user)->putJson(route('goals.weeks.update', $ws), $payload)->assertOk();
        $this->assertDatabaseHas('goal_week_targets', ['goal_id' => $goal->id, 'week_start' => $ws]);

        // Update same week (upsert, still one row).
        $payload['levels']['minutes']['target'] = 250;
        $this->actingAs($user)->putJson(route('goals.weeks.update', $ws), $payload)->assertOk();
        $this->assertSame(1, GoalWeekTarget::count());

        // Invalid: floor > target.
        $bad = ['levels' => ['minutes' => ['floor' => 300, 'target' => 100]]];
        $this->actingAs($user)->putJson(route('goals.weeks.update', $ws), $bad)->assertUnprocessable();

        // Invalid: target > stretch.
        $bad2 = ['levels' => ['blocks' => ['target' => 10, 'stretch' => 5]]];
        $this->actingAs($user)->putJson(route('goals.weeks.update', $ws), $bad2)->assertUnprocessable();
    }

    public function test_copy_previous_week(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        $prev = $ws->copy()->subDays(7);
        GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $prev->toDateString(), 'levels' => ['minutes' => ['floor' => 50, 'target' => 100, 'stretch' => 150]]]);

        $this->actingAs($user)->postJson(route('goals.weeks.copy', $ws->toDateString()))
            ->assertOk()->assertJsonPath('levels.minutes.floor', 50);
        $this->assertDatabaseHas('goal_week_targets', ['goal_id' => $goal->id, 'week_start' => $ws->toDateString()]);
    }

    public function test_copy_without_previous_starts_empty(): void
    {
        $user = User::factory()->create();
        $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today())->toDateString();
        $this->actingAs($user)->postJson(route('goals.weeks.copy', $ws))
            ->assertOk()->assertJsonPath('copied', false);
    }

    public function test_week_card_renders_partial_levels_neutrally(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $ws->toDateString(), 'levels' => ['minutes' => ['floor' => 100, 'target' => 200, 'stretch' => 300]]]);
        $t = Task::factory()->create(['user_id' => $user->id]);
        TimeEntry::create(['user_id' => $user->id, 'task_id' => $t->id, 'started_at' => $ws->copy()->addDays(1)->setTime(9, 0), 'ended_at' => $ws->copy()->addDays(1)->setTime(9, 30), 'duration_seconds' => 1800, 'status' => 'stopped', 'is_study' => true]);

        $html = $this->actingAs($user)->get(route('plans.week.index', ['weekStart' => $ws->toDateString()]))->assertOk()->getContent();
        $this->assertStringContainsString('data-goal-card', $html);
        $this->assertStringContainsString('data-goal-row="minutes"', $html);
        $this->assertStringNotContainsString('data-goal-row="pages"', $html);
        $this->assertStringNotContainsString('قرمز', $html);
        $this->assertStringNotContainsString('شکست', $html);
        $this->assertStringContainsString('to minimum', $html); // 30 < 100 → neutral

        $dayHtml = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => today()->toDateString()]))->json('html');
        $this->assertStringContainsString('data-goal-card', $dayHtml);
    }

    public function test_card_without_goal_links_setup(): void
    {
        $user = User::factory()->create();
        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('goals.setup'), $html);
    }

    public function test_ownership(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->goal($owner);
        $ws = WeeklyPlan::weekStartFor(today())->toDateString();
        // Other user has no active goal → 404 (no cross-user write possible).
        $this->actingAs($other)->putJson(route('goals.weeks.update', $ws), ['levels' => []])->assertNotFound();
        $this->actingAs($other)->postJson(route('goals.weeks.copy', $ws))->assertNotFound();
    }
}
