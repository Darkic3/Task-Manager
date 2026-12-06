<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlannerTlxDedupeTest extends TestCase
{
    use RefreshDatabase;

    private function task(User $user, array $attrs = []): Task
    {
        $project = \App\Models\Project::factory()->create(['user_id' => $user->id]);

        return Task::factory()->create(array_merge([
            'user_id' => $user->id, 'project_id' => $project->id, 'status' => 'to_do', 'due_date' => today()->toDateString(),
        ], $attrs));
    }

    public function test_scheduled_task_leaves_grid_and_lives_in_fragment(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['title' => 'Scheduled Alpha']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();
        $free = $this->task($user, ['title' => 'Free Beta']);

        $html = $this->actingAs($user)->get(route('planner.index', ['view' => 'day']))->assertOk()->getContent();
        $this->assertStringContainsString('id="tlxHost"', $html);
        $this->assertStringContainsString('Free Beta', $html);
        $this->assertStringNotContainsString('Scheduled Alpha', $html);
        $this->assertStringContainsString('tlxScheduledNote', $html);

        $frag = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => today()->toDateString()]))->json('html');
        $this->assertStringContainsString('Scheduled Alpha', $frag);
    }

    public function test_legacy_grid_brings_scheduled_tasks_back(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['title' => 'Scheduled Alpha']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();

        $html = $this->actingAs($user)->get(route('planner.index', ['view' => 'day', 'legacy_grid' => 1]))->assertOk()->getContent();
        $this->assertStringContainsString('Scheduled Alpha', $html);
        $this->assertStringNotContainsString('tlxScheduledNote', $html);
    }

    public function test_day_counts_have_no_double_and_match_grids(): void
    {
        $user = User::factory()->create();
        $a = $this->task($user, ['title' => 'A']);
        $b = $this->task($user, ['title' => 'B']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $a), [])->assertOk();

        $c = $this->actingAs($user)->getJson(route('planner.day-counts', ['date' => today()->toDateString()]))->assertOk()->json();
        $this->assertSame(1, (int) $c['pending']);
        $this->assertSame(1, (int) $c['scheduled']);
        $this->assertSame(0, (int) $c['done']);

        $html = $this->actingAs($user)->get(route('planner.index', ['view' => 'day']))->assertOk()->getContent();
        $this->assertStringContainsString('id="plPendingCount">1<', $html);

        // Completing the scheduled task via the existing planner toggle flips Task.status.
        $this->actingAs($user)->postJson(route('planner.tasks.toggle', $a))->assertOk();
        $this->assertSame('completed', $a->fresh()->status);

        $c2 = $this->actingAs($user)->getJson(route('planner.day-counts', ['date' => today()->toDateString()]))->assertOk()->json();
        $this->assertSame(1, (int) $c2['pending']); // only B stays unscheduled-open
        $this->assertSame(1, (int) $c2['scheduled']); // A now scheduled-done
        $this->assertSame(0, (int) $c2['done']); // done grid also excludes scheduled
    }

    public function test_overdue_has_single_card_per_task(): void
    {
        $user = User::factory()->create();
        $t = $this->task($user, ['title' => 'Late One', 'due_date' => today()->subDays(2)->toDateString()]);
        // Past unresolved item for the same task (union must not duplicate).
        $week = WeeklyPlan::weekStartFor(today()->subDays(2))->toDateString();
        $plan = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => $week], ['status' => 'draft']);
        PlanItem::create(['user_id' => $user->id, 'weekly_plan_id' => $plan->id, 'task_id' => $t->id, 'date' => today()->subDays(2)->toDateString(), 'decision_status' => PlanItem::DECISION_PENDING, 'sort_order' => 0]);

        $html = $this->actingAs($user)->get(route('planner.index', ['view' => 'day']))->assertOk();
        $html = $html->getContent();
        $overRows = preg_match_all('/data-task-item[^>]*data-id="'.$t->id.'"/', $html, $m);
        $this->assertSame(1, $overRows);
        $pendBody = (string) strstr((string) strstr($html, 'id="plPendingBody"'), 'id="plEmptyTpl"', true);
        $this->assertSame(0, substr_count($pendBody, 'data-task-item'));

        $c = $this->actingAs($user)->getJson(route('planner.day-counts', ['date' => today()->toDateString()]))->assertOk()->json();
        $this->assertSame(1, (int) $c['overdue']);
    }

    public function test_workout_card_collapses_when_block_exists(): void
    {
        $user = User::factory()->create();
        $plan = \App\Models\WorkoutPlan::create(['user_id' => $user->id, 'title' => 'P', 'status' => 'active']);
        $wd = \App\Models\WorkoutDay::create(['workout_plan_id' => $plan->id, 'weekday' => strtolower(today()->format('l')), 'title' => 'Legs', 'type' => 'training']);
        $this->actingAs($user)->get(route('planner.index', ['view' => 'day']))->assertOk();
        // No block yet → full card path (no assertion on card without exercises is brittle); now create the block.
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        $wplan = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => $week], ['status' => 'draft']);
        PlanItem::create(['user_id' => $user->id, 'weekly_plan_id' => $wplan->id, 'workout_day_id' => $wd->id, 'date' => today()->toDateString(), 'title' => 'Legs', 'decision_status' => PlanItem::DECISION_PENDING, 'sort_order' => 0]);

        $html = $this->actingAs($user)->get(route('planner.index', ['view' => 'day']))->assertOk()->getContent();
        $this->assertStringContainsString('id="plWorkoutCollapsed"', $html);
    }

    public function test_day_counts_requires_auth_and_is_user_scoped(): void
    {
        $this->getJson(route('planner.day-counts'))->assertUnauthorized();
        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        $this->task($u1, ['title' => 'U1 task']);
        $c = $this->actingAs($u2)->getJson(route('planner.day-counts', ['date' => today()->toDateString()]))->assertOk()->json();
        $this->assertSame(0, (int) $c['pending']);
    }
}
