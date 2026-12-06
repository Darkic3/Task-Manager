<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyExpectation;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeeklyPlanningTest extends TestCase
{
    use RefreshDatabase;

    private function week(): string
    {
        return WeeklyPlan::weekStartFor(today())->toDateString();
    }

    private function planFor(User $user, ?string $week = null): WeeklyPlan
    {
        return WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => $week ?? $this->week()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );
    }

    private function taskPayload(array $overrides = []): array
    {
        return array_merge([
            'week_start' => $this->week(),
            'task_id' => null,
            'title' => null,
            'date' => $this->week(),
            'period' => 'morning',
            'expected_minutes' => 90,
            'expected_quantity' => 20,
            'quantity_unit' => 'pages',
        ], $overrides);
    }

    private function guest(): void
    {
        $this->get(route('plans.week.index'))->assertRedirect(route('login'));
    }

    // ── Weekly board ──────────────────────────────────────────────

    public function test_guest_cannot_open_the_board(): void
    {
        $this->guest();
    }

    public function test_board_loads_with_seven_days_and_correct_grouping(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);

        PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Saturday work', 'date' => $this->week(), 'period' => 'morning',
        ]);
        PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Sunday rest', 'date' => WeeklyPlan::weekStartFor(today())->addDays(1)->toDateString(), 'period' => null,
        ]);

        $response = $this->actingAs($user)->get(route('plans.week.index'));

        $response->assertOk();
        $days = $response->viewData('days');
        $this->assertCount(7, $days);
        // Saturday → Friday order.
        $this->assertSame('Saturday', $days[0]['date']->format('l'));
        $this->assertSame('Friday', $days[6]['date']->format('l'));
        $this->assertSame('Saturday work', $days[0]['items']->first()->title);
        $this->assertSame('Sunday rest', $days[1]['items']->first()->title);
        $this->assertCount(1, $days[0]['groups']);
        $this->assertSame('morning', $days[0]['groups'][0]['key']);
        $this->assertNull($days[1]['groups'][0]['key']); // unassigned group
    }

    public function test_board_week_navigation_and_invalid_week(): void
    {
        $user = User::factory()->create();
        $week = WeeklyPlan::weekStartFor(today());

        $this->actingAs($user)
            ->get(route('plans.week.index', ['weekStart' => $week->copy()->subDays(7)->toDateString()]))
            ->assertOk();
        $this->actingAs($user)
            ->get(route('plans.week.index', ['weekStart' => $week->copy()->addDays(7)->toDateString()]))
            ->assertOk();
        $this->actingAs($user)
            ->get(route('plans.week.index', ['weekStart' => 'garbage']))
            ->assertRedirect(route('plans.week.index'));
    }

    public function test_board_shows_expectations_and_planned_minutes(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $plan->expectations()->create([
            'title' => 'Study', 'metric_type' => 'duration', 'target_value' => 1260, 'unit' => 'minutes',
        ]);
        PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Read', 'date' => $this->week(), 'expected_minutes' => 90,
        ]);

        $response = $this->actingAs($user)->get(route('plans.week.index'));

        $response->assertOk();
        $this->assertCount(1, $response->viewData('expectations'));
        $this->assertSame(90, $response->viewData('plannedMinutes'));
    }

    // ── Creation ──────────────────────────────────────────────────

    public function test_existing_task_can_be_allocated(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => null,
            'due_date' => '2026-12-10', 'time_period' => 'morning', 'due_time' => '08:00:00',
        ]);

        $response = $this->actingAs($user)->postJson(
            route('plans.items.store'),
            $this->taskPayload(['task_id' => $task->id])
        );

        $response->assertCreated()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('plan_items', ['task_id' => $task->id]);
        // S1′: the allocation mirrors onto the task's execution day.
        $task->refresh();
        $this->assertSame($this->week(), $task->due_date->toDateString());
        $this->assertSame('morning', $task->time_period);
        // No clock on the item → the exact time is left alone.
        $this->assertSame('08:00:00', (string) $task->due_time);
    }

    public function test_standalone_activity_can_be_created_without_a_task(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(
            route('plans.items.store'),
            $this->taskPayload(['title' => 'Read English article', 'period' => null])
        );

        $response->assertCreated()->assertJsonPath('ok', true);
        $this->assertSame(0, Task::count());
        $this->assertDatabaseHas('plan_items', ['title' => 'Read English article']);
    }

    public function test_item_requires_task_or_title_and_validates_bounds(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('plans.items.store'), $this->taskPayload(['title' => null]))
            ->assertStatus(422);
        $this->actingAs($user)
            ->postJson(route('plans.items.store'), $this->taskPayload(['period' => 'midnight']))
            ->assertStatus(422);
        $this->actingAs($user)
            ->postJson(route('plans.items.store'), $this->taskPayload(['expected_minutes' => 0]))
            ->assertStatus(422);
        // Date outside the plan week is rejected.
        $this->actingAs($user)
            ->postJson(route('plans.items.store'), $this->taskPayload([
                'title' => 'Far', 'date' => WeeklyPlan::weekStartFor(today())->addDays(20)->toDateString(),
            ]))
            ->assertStatus(422);

        $this->assertSame(0, PlanItem::count());
    }

    public function test_same_task_can_be_allocated_multiple_times(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => null]);

        $this->actingAs($user)->postJson(route('plans.items.store'), $this->taskPayload(['task_id' => $task->id]));
        $this->actingAs($user)->postJson(route('plans.items.store'), $this->taskPayload([
            'task_id' => $task->id,
            'date' => WeeklyPlan::weekStartFor(today())->addDays(2)->toDateString(),
            'period' => 'evening',
        ]));

        $this->assertSame(2, PlanItem::where('task_id', $task->id)->count());
    }

    public function test_task_search_returns_only_owned_open_tasks(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $mine = Task::factory()->create(['user_id' => $user->id, 'project_id' => null, 'title' => 'Algebra review']);
        Task::factory()->create(['user_id' => $other->id, 'project_id' => null, 'title' => 'Algebra review']);
        Task::factory()->create(['user_id' => $user->id, 'project_id' => null, 'title' => 'Done thing', 'status' => 'completed']);

        $response = $this->actingAs($user)->getJson(route('plans.tasks.search', ['q' => 'Algebra']));

        $response->assertOk();
        $tasks = $response->json('tasks');
        $this->assertCount(1, $tasks);
        $this->assertSame($mine->id, $tasks[0]['id']);
    }

    // ── Movement ──────────────────────────────────────────────────

    public function test_item_can_move_date_and_period_with_history(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Move me', 'date' => $this->week(), 'period' => 'morning',
        ]);
        $target = WeeklyPlan::weekStartFor(today())->addDays(2)->toDateString();

        $response = $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $target, 'period' => 'evening', 'reason' => 'Busy morning',
        ]);

        $response->assertOk()->assertJsonPath('moved', true);
        $item->refresh();
        $this->assertSame($target, $item->date->toDateString());
        $this->assertSame('evening', $item->period);
        $move = PlanMove::where('plan_item_id', $item->id)->first();
        $this->assertNotNull($move);
        $this->assertSame($this->week(), $move->from_date->toDateString());
        $this->assertSame($target, $move->to_date->toDateString());
        $this->assertSame('morning', $move->from_period);
        $this->assertSame('evening', $move->to_period);
        $this->assertSame('move', $move->move_type);
        $this->assertSame('Busy morning', $move->reason);
    }

    public function test_noop_move_creates_no_history(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Stay', 'date' => $this->week(), 'period' => 'morning',
        ]);

        $response = $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $this->week(), 'period' => 'morning',
        ]);

        $response->assertOk()->assertJsonPath('moved', false);
        $this->assertSame(0, PlanMove::count());
    }

    public function test_cross_week_move_rehomes_item_with_history(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Travel', 'date' => $this->week(), 'period' => null,
        ]);
        $nextWeekDate = WeeklyPlan::weekStartFor(today())->addDays(8)->toDateString();
        $nextWeekStart = WeeklyPlan::weekStartFor($nextWeekDate)->toDateString();

        $response = $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $nextWeekDate, 'move_type' => 'carry',
        ]);

        $response->assertOk()->assertJsonPath('cross_week', true);
        $item->refresh();
        $this->assertSame($nextWeekStart, $item->plan->week_start->toDateString());
        $this->assertSame($user->id, $item->plan->user_id);
        $this->assertSame($nextWeekDate, $item->date->toDateString());
        $this->assertSame(1, PlanMove::where('plan_item_id', $item->id)->count());
        $this->assertSame(1, PlanItem::count()); // no duplication
    }

    public function test_multiple_moves_preserve_full_history(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Chain', 'date' => $this->week(), 'period' => 'morning',
        ]);
        $base = WeeklyPlan::weekStartFor(today());

        $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $base->copy()->addDays(1)->toDateString(), 'period' => 'evening',
        ]);
        $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $base->copy()->addDays(3)->toDateString(), 'period' => null,
        ]);

        $moves = PlanMove::where('plan_item_id', $item->id)->orderBy('id')->get();
        $this->assertCount(2, $moves);
        $this->assertSame($base->copy()->addDays(1)->toDateString(), $moves[1]->from_date->toDateString());
        $this->assertSame($base->copy()->addDays(3)->toDateString(), $moves[1]->to_date->toDateString());

        $history = $this->actingAs($user)->getJson(route('plans.items.history', $item));
        $history->assertOk();
        $this->assertCount(2, $history->json('moves'));
    }

    // ── Reordering ────────────────────────────────────────────────

    public function test_items_can_be_reordered_without_task_changes_or_history(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => null,
            'due_date' => '2026-12-10', 'time_period' => 'noon', 'due_time' => '12:00:00',
        ]);
        $a = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'task_id' => $task->id,
            'date' => $this->week(), 'period' => 'morning', 'sort_order' => 0,
        ]);
        $b = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'B',
            'date' => $this->week(), 'period' => 'morning', 'sort_order' => 1,
        ]);

        $response = $this->actingAs($user)->postJson(route('plans.items.reorder'), [
            'items' => [
                ['id' => $b->id, 'sort_order' => 0],
                ['id' => $a->id, 'sort_order' => 1],
            ],
        ]);

        $response->assertOk()->assertJsonPath('updated', 2);
        $this->assertSame(0, $b->fresh()->sort_order);
        $this->assertSame(1, $a->fresh()->sort_order);
        $this->assertSame(0, PlanMove::count());
        $task->refresh();
        $this->assertSame('2026-12-10', $task->due_date->toDateString());
    }

    public function test_reorder_across_groups_is_rejected(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $a = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'A',
            'date' => $this->week(), 'period' => 'morning',
        ]);
        $b = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'B',
            'date' => WeeklyPlan::weekStartFor(today())->addDays(1)->toDateString(), 'period' => 'morning',
        ]);

        $this->actingAs($user)->postJson(route('plans.items.reorder'), [
            'items' => [
                ['id' => $a->id, 'sort_order' => 0],
                ['id' => $b->id, 'sort_order' => 1],
            ],
        ])->assertStatus(422);
    }

    // ── Edit / delete ─────────────────────────────────────────────

    public function test_modal_edit_preserves_times_zone_and_workout_link(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $zone = \App\Models\DayZone::create(['user_id' => $user->id, 'name' => 'Morning', 'kind' => 'focus', 'start_time' => '06:00', 'end_time' => '12:00', 'legacy_period' => 'morning', 'sort_order' => 0, 'is_active' => true]);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Old', 'date' => $this->week(), 'period' => 'morning',
            'start_time' => '08:00', 'end_time' => '09:00', 'day_zone_id' => $zone->id,
        ]);

        // Week modal sends no clock/zone keys: they must survive the save.
        $this->actingAs($user)->putJson(route('plans.items.update', $item), [
            'title' => 'New', 'date' => $this->week(), 'period' => 'morning',
        ])->assertOk();

        $item->refresh();
        $this->assertSame('08:00', substr((string) $item->start_time, 0, 5));
        $this->assertSame('09:00', substr((string) $item->end_time, 0, 5));
        $this->assertSame($zone->id, $item->day_zone_id);
    }

    public function test_edit_updates_fields_and_moves_with_history_when_date_changes(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Old', 'date' => $this->week(), 'period' => 'morning',
            'expected_minutes' => 30,
        ]);
        $target = WeeklyPlan::weekStartFor(today())->addDays(4)->toDateString();

        $response = $this->actingAs($user)->putJson(route('plans.items.update', $item), [
            'title' => 'New', 'date' => $target, 'period' => 'evening',
            'expected_minutes' => 60, 'expected_quantity' => 10, 'quantity_unit' => 'pages',
        ]);

        $response->assertOk()->assertJsonPath('moved', true);
        $item->refresh();
        $this->assertSame('New', $item->title);
        $this->assertSame(60, $item->expected_minutes);
        $this->assertSame($target, $item->date->toDateString());
        $this->assertSame(1, PlanMove::where('plan_item_id', $item->id)->count());
    }

    public function test_deleting_item_keeps_task_and_leaves_no_orphans(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => null]);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'task_id' => $task->id,
            'date' => $this->week(),
        ]);
        PlanMove::create(['plan_item_id' => $item->id, 'move_type' => 'move']);

        $this->actingAs($user)->deleteJson(route('plans.items.destroy', $item))->assertOk();

        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
        $this->assertSame(0, PlanItem::count());
        $this->assertSame(0, PlanMove::count());
    }

    // ── Isolation ─────────────────────────────────────────────────

    public function test_another_users_task_cannot_be_allocated(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $owner->id, 'project_id' => null]);

        $this->actingAs($stranger)
            ->postJson(route('plans.items.store'), $this->taskPayload(['task_id' => $task->id]))
            ->assertStatus(422);

        $this->assertSame(0, PlanItem::count());
    }

    public function test_another_users_item_cannot_be_touched(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $plan = $this->planFor($owner);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $owner->id,
            'title' => 'Private', 'date' => $this->week(),
        ]);

        $this->actingAs($stranger)
            ->putJson(route('plans.items.update', $item), ['title' => 'Hijacked', 'date' => $this->week()])
            ->assertForbidden();
        $this->actingAs($stranger)
            ->postJson(route('plans.items.move', $item), ['date' => $this->week()])
            ->assertForbidden();
        $this->actingAs($stranger)
            ->deleteJson(route('plans.items.destroy', $item))
            ->assertForbidden();

        $this->assertSame('Private', $item->fresh()->title);
    }

    // ── Critical regression: task fields never change ─────────────

    public function test_plan_operations_mirror_task_scheduling_fields(): void
    {
        // S1′: plans writes mirror onto the task's execution day.
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => null,
            'due_date' => '2026-12-10', 'time_period' => 'morning', 'due_time' => '08:00:00',
        ]);

        // Create → task keeps the item's day/period.
        $created = $this->actingAs($user)->postJson(
            route('plans.items.store'), $this->taskPayload(['task_id' => $task->id])
        )->assertCreated();
        $item = PlanItem::find($created->json('item.id'));

        $task->refresh();
        $this->assertSame($item->date->toDateString(), $task->due_date->toDateString());

        // Move → due_date/period follow the item.
        $movedDate = WeeklyPlan::weekStartFor(today())->addDays(5)->toDateString();
        $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $movedDate, 'period' => 'night',
        ])->assertOk();

        $task->refresh();
        $this->assertSame($movedDate, $task->due_date->toDateString());
        $this->assertSame('night', $task->time_period);

        // Reorder (no scheduling fields) → untouched day, no spurious item.
        $countBefore = PlanItem::forUser($user->id)->where('task_id', $task->id)->count();
        $this->actingAs($user)->postJson(route('plans.items.reorder'), [
            'items' => [['id' => $item->id, 'sort_order' => 0]],
        ])->assertOk();
        $this->assertSame($countBefore, PlanItem::forUser($user->id)->where('task_id', $task->id)->count());

        // Update on the same day → still the same execution day.
        $this->actingAs($user)->putJson(route('plans.items.update', $item), [
            'task_id' => $task->id, 'title' => null, 'date' => $item->fresh()->date->toDateString(),
            'expected_minutes' => 120,
        ])->assertOk();
        $this->assertSame($movedDate, $task->fresh()->due_date->toDateString());

        // Delete orphan check stays: the task itself survives.
        $this->actingAs($user)->deleteJson(route('plans.items.destroy', $item))->assertOk();
        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
    }
}
