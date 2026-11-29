<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyExpectation;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeeklyPlanningFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function saturday(): string
    {
        return WeeklyPlan::weekStartFor(today())->toDateString();
    }

    private function makePlan(User $user, ?string $weekStart = null): WeeklyPlan
    {
        return WeeklyPlan::create([
            'user_id' => $user->id,
            'week_start' => $weekStart ?? $this->saturday(),
            'status' => WeeklyPlan::STATUS_DRAFT,
        ]);
    }

    private function makeItem(WeeklyPlan $plan, User $user, array $overrides = []): PlanItem
    {
        return PlanItem::create(array_merge([
            'weekly_plan_id' => $plan->id,
            'user_id' => $user->id,
            'title' => 'Study mathematics',
            'date' => $plan->week_start->toDateString(),
            'decision_status' => PlanItem::DECISION_PENDING,
        ], $overrides));
    }

    // ── WeeklyPlan ────────────────────────────────────────────────

    public function test_user_can_create_a_weekly_plan(): void
    {
        $user = User::factory()->create();

        $plan = $this->makePlan($user);

        $this->assertDatabaseHas('weekly_plans', [
            'id' => $plan->id,
            'user_id' => $user->id,
            'week_start' => $this->saturday(),
            'status' => 'draft',
        ]);
        $this->assertSame('draft', $plan->status);
    }

    public function test_user_cannot_create_two_plans_for_the_same_week(): void
    {
        $user = User::factory()->create();
        $this->makePlan($user);

        $this->expectException(QueryException::class);

        $this->makePlan($user);
    }

    public function test_different_users_can_create_plans_for_the_same_week(): void
    {
        $week = $this->saturday();
        $planA = $this->makePlan(User::factory()->create(), $week);
        $planB = $this->makePlan(User::factory()->create(), $week);

        $this->assertNotSame($planA->id, $planB->id);
        $this->assertSame(2, WeeklyPlan::where('week_start', $week)->count());
    }

    public function test_week_boundaries_follow_saturday_convention(): void
    {
        // 2026-11-29 is a Sunday: its Saturday-start week opens on 2026-11-28.
        $this->assertSame('2026-11-28', WeeklyPlan::weekStartFor('2026-11-29')->toDateString());
        // A Saturday maps to itself.
        $this->assertSame('2026-11-28', WeeklyPlan::weekStartFor('2026-11-28')->toDateString());
        // A Friday still belongs to the week that opened the previous Saturday.
        $this->assertSame('2026-11-28', WeeklyPlan::weekStartFor('2026-12-04')->toDateString());
    }

    public function test_week_end_and_contains_cover_saturday_to_friday(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user, '2026-11-28');

        $this->assertSame('2026-12-04', $plan->weekEnd()->toDateString());
        $this->assertTrue($plan->contains('2026-11-28'));
        $this->assertTrue($plan->contains('2026-12-04'));
        $this->assertFalse($plan->contains('2026-12-05'));
        $this->assertFalse($plan->contains('2026-11-27'));
    }

    // ── WeeklyExpectation ─────────────────────────────────────────

    public function test_plan_can_have_multiple_expectations(): void
    {
        $plan = $this->makePlan(User::factory()->create());

        WeeklyExpectation::create([
            'weekly_plan_id' => $plan->id, 'title' => 'Study',
            'metric_type' => 'duration', 'target_value' => 1260, 'unit' => 'minutes',
        ]);
        WeeklyExpectation::create([
            'weekly_plan_id' => $plan->id, 'title' => 'Workout',
            'metric_type' => 'frequency', 'target_value' => 4, 'unit' => 'sessions',
        ]);

        $this->assertCount(2, $plan->fresh()->expectations);
    }

    public function test_duration_and_quantity_expectations_coexist_independently(): void
    {
        $plan = $this->makePlan(User::factory()->create());

        $duration = WeeklyExpectation::create([
            'weekly_plan_id' => $plan->id, 'title' => 'Study',
            'metric_type' => 'duration', 'target_value' => 1260, 'unit' => 'minutes',
        ]);
        $quantity = WeeklyExpectation::create([
            'weekly_plan_id' => $plan->id, 'title' => 'Study',
            'metric_type' => 'quantity', 'target_value' => 150, 'unit' => 'pages',
        ]);

        $this->assertNotSame($duration->id, $quantity->id);
        $this->assertSame('1260.00', (string) $duration->fresh()->target_value);
        $this->assertSame('150.00', (string) $quantity->fresh()->target_value);
        $this->assertSame('minutes', $duration->fresh()->unit);
        $this->assertSame('pages', $quantity->fresh()->unit);
    }

    public function test_multiple_expectations_with_same_title_are_allowed(): void
    {
        $plan = $this->makePlan(User::factory()->create());

        WeeklyExpectation::create([
            'weekly_plan_id' => $plan->id, 'title' => 'Study',
            'metric_type' => 'duration', 'target_value' => 100, 'unit' => 'minutes',
        ]);
        WeeklyExpectation::create([
            'weekly_plan_id' => $plan->id, 'title' => 'Study',
            'metric_type' => 'duration', 'target_value' => 200, 'unit' => 'minutes',
        ]);

        $this->assertSame(2, $plan->fresh()->expectations()->where('title', 'Study')->count());
    }

    public function test_deleting_a_plan_removes_its_expectations(): void
    {
        $plan = $this->makePlan(User::factory()->create());
        WeeklyExpectation::create([
            'weekly_plan_id' => $plan->id, 'title' => 'Study',
            'metric_type' => 'duration', 'target_value' => 60, 'unit' => 'minutes',
        ]);

        $plan->delete();

        $this->assertSame(0, WeeklyExpectation::count());
    }

    // ── PlanItem ──────────────────────────────────────────────────

    public function test_item_can_reference_an_existing_task(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => null]);

        $item = $this->makeItem($plan, $user, ['task_id' => $task->id, 'title' => null]);

        $this->assertSame($task->id, $item->fresh()->task->id);
        $this->assertSame($plan->id, $item->plan->id);
    }

    public function test_standalone_item_can_be_created_without_a_task(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);

        $item = $this->makeItem($plan, $user, ['title' => 'Evening walk']);

        $this->assertNull($item->task_id);
        $this->assertSame('Evening walk', $item->title);
    }

    public function test_item_cannot_be_created_without_task_or_title(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);

        $this->expectException(\InvalidArgumentException::class);

        $this->makeItem($plan, $user, ['task_id' => null, 'title' => '   ']);
    }

    public function test_multiple_items_can_reference_the_same_task(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => null]);

        $this->makeItem($plan, $user, ['task_id' => $task->id, 'title' => null, 'date' => $plan->week_start->toDateString()]);
        $this->makeItem($plan, $user, [
            'task_id' => $task->id, 'title' => null,
            'date' => $plan->week_start->copy()->addDay()->toDateString(),
        ]);

        $this->assertSame(2, PlanItem::where('task_id', $task->id)->count());
    }

    public function test_creating_or_changing_item_does_not_modify_task_scheduling(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => null,
            'due_date' => '2026-12-10', 'time_period' => 'morning', 'due_time' => '08:00:00',
        ]);

        $item = $this->makeItem($plan, $user, [
            'task_id' => $task->id, 'title' => null,
            'date' => '2026-11-28', 'period' => 'evening',
        ]);
        $item->update(['date' => '2026-12-02', 'period' => 'night']);

        $task->refresh();
        $this->assertSame('2026-12-10', $task->due_date->toDateString());
        $this->assertSame('morning', $task->time_period);
        $this->assertSame('08:00:00', (string) $task->due_time);
    }

    public function test_pending_items_stay_pending_when_their_date_is_in_the_past(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);

        $item = $this->makeItem($plan, $user, ['date' => today()->subDays(10)->toDateString()]);

        $this->assertSame('pending', $item->fresh()->decision_status);
        $this->assertTrue($item->fresh()->isUnresolved());
    }

    public function test_unresolved_scope_returns_only_past_pending_items(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);

        $pastPending = $this->makeItem($plan, $user, ['title' => 'Past', 'date' => today()->subDays(3)->toDateString()]);
        $this->makeItem($plan, $user, ['title' => 'Future', 'date' => today()->addDays(3)->toDateString()]);
        $this->makeItem($plan, $user, [
            'title' => 'Carried', 'date' => today()->subDays(3)->toDateString(),
            'decision_status' => PlanItem::DECISION_CARRIED,
        ]);

        $found = PlanItem::forUser($user->id)->unresolved()->get();

        $this->assertCount(1, $found);
        $this->assertTrue($found->first()->is($pastPending));
    }

    public function test_deleting_item_does_not_delete_its_task(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => null]);
        $item = $this->makeItem($plan, $user, ['task_id' => $task->id, 'title' => null]);

        $item->delete();

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
        $this->assertSame(0, PlanItem::count());
    }

    public function test_deleting_plan_removes_items_but_keeps_tasks(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => null]);
        $item = $this->makeItem($plan, $user, ['task_id' => $task->id, 'title' => null]);
        PlanMove::create([
            'plan_item_id' => $item->id, 'from_date' => '2026-11-28',
            'to_date' => '2026-11-29', 'move_type' => 'move',
        ]);

        $plan->delete();

        $this->assertSame(0, PlanItem::count());
        $this->assertSame(0, PlanMove::count());
        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    }

    // ── PlanMove ──────────────────────────────────────────────────

    public function test_item_can_have_multiple_move_records(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);
        $item = $this->makeItem($plan, $user);

        PlanMove::create([
            'plan_item_id' => $item->id, 'from_date' => '2026-11-28', 'to_date' => '2026-11-29',
            'from_period' => 'morning', 'to_period' => 'evening', 'move_type' => 'move',
        ]);
        PlanMove::create([
            'plan_item_id' => $item->id, 'from_date' => '2026-11-29', 'to_date' => '2026-11-30',
            'from_period' => 'evening', 'to_period' => 'night', 'move_type' => 'carry',
            'reason' => 'Not finished',
        ]);

        $moves = $item->fresh()->moves;
        $this->assertCount(2, $moves);
        $this->assertSame('2026-11-28', $moves[0]->from_date->toDateString());
        $this->assertSame('night', $moves[1]->to_period);
        $this->assertSame('Not finished', $moves[1]->reason);
    }

    public function test_deleting_item_removes_its_move_history(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);
        $item = $this->makeItem($plan, $user);
        PlanMove::create(['plan_item_id' => $item->id, 'move_type' => 'cancel']);

        $item->delete();

        $this->assertSame(0, PlanMove::count());
    }

    // ── Ownership and isolation ───────────────────────────────────

    public function test_item_cannot_reference_another_users_task(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $plan = $this->makePlan($stranger);
        $task = Task::factory()->create(['user_id' => $owner->id, 'project_id' => null]);

        $this->expectException(\InvalidArgumentException::class);

        $this->makeItem($plan, $stranger, ['task_id' => $task->id, 'title' => null]);
    }

    public function test_users_cannot_retrieve_each_others_items(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $planA = $this->makePlan($userA);
        $this->makeItem($planA, $userA, ['title' => 'Private']);

        $this->assertSame(0, PlanItem::forUser($userB->id)->count());
        $this->assertSame(0, WeeklyPlan::where('user_id', $userB->id)->count());
    }

    public function test_task_completion_does_not_change_item_decision(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => null, 'status' => 'to_do']);
        $item = $this->makeItem($plan, $user, ['task_id' => $task->id, 'title' => null]);

        $task->update(['status' => 'completed', 'completed_at' => now()]);

        $this->assertSame('pending', $item->fresh()->decision_status);
    }

    public function test_plan_items_support_date_range_and_period_queries(): void
    {
        $user = User::factory()->create();
        $plan = $this->makePlan($user, '2026-11-28');

        $this->makeItem($plan, $user, ['title' => 'Sat', 'date' => '2026-11-28', 'period' => 'morning']);
        $this->makeItem($plan, $user, ['title' => 'Sun', 'date' => '2026-11-29', 'period' => 'evening']);

        $range = PlanItem::forUser($user->id)->forDateRange('2026-11-28', '2026-12-04')->get();
        $this->assertCount(2, $range);

        $morning = PlanItem::forUser($user->id)
            ->whereDate('date', '2026-11-28')
            ->where('period', 'morning')
            ->get();
        $this->assertCount(1, $morning);
        $this->assertSame('Sat', $morning->first()->title);
    }
}
