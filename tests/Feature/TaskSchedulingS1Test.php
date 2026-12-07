<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Plan\TaskSchedulingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskSchedulingS1Test extends TestCase
{
    use RefreshDatabase;

    private function task(User $user, array $attrs = []): Task
    {
        $project = Project::factory()->create(['user_id' => $user->id]);

        return Task::factory()->create(array_merge([
            'user_id' => $user->id,
            'project_id' => $project->id,
        ], $attrs));
    }

    public function test_add_to_day_writes_both_sides(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['due_date' => now()->addDays(3)->toDateString()]);

        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [
            'time_period' => 'morning',
        ])->assertOk()->assertJsonPath('ok', true);

        $task->refresh();
        $this->assertSame(now()->toDateString(), $task->due_date->toDateString());
        $item = PlanItem::forUser($user->id)->where('task_id', $task->id)->first();
        $this->assertNotNull($item);
        $this->assertSame(now()->toDateString(), $item->date->toDateString());
        $this->assertSame('morning', $item->period);
    }

    public function test_schedule_upsert_does_not_duplicate(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user);

        $this->actingAs($user)->postJson(route('planner.tasks.schedule', $task), [
            'due_date' => today()->toDateString(), 'time_period' => 'evening', 'view' => 'day',
        ])->assertOk();
        $this->actingAs($user)->postJson(route('planner.tasks.schedule', $task), [
            'due_date' => today()->toDateString(), 'time_period' => 'evening', 'view' => 'day',
        ])->assertOk();

        $this->assertSame(1, PlanItem::forUser($user->id)->where('task_id', $task->id)->count());
    }

    public function test_postpone_moves_task_and_writes_plan_move(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['due_date' => now()->subDay()->toDateString()]);

        $this->actingAs($user)->postJson(route('planner.tasks.postpone', $task), ['action' => 'tomorrow'])
            ->assertOk()->assertJsonPath('ok', true);

        $task->refresh();
        $this->assertSame(today()->addDay()->toDateString(), $task->due_date->toDateString());
        $item = PlanItem::forUser($user->id)->where('task_id', $task->id)->first();
        $this->assertNotNull($item);
        $this->assertSame(today()->addDay()->toDateString(), $item->date->toDateString());
        $this->assertTrue($item->moves()->where('move_type', 'move')->exists());
    }

    public function test_clear_nulls_due_date_without_touching_items(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['due_date' => now()->toDateString()]);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();

        $this->actingAs($user)->postJson(route('planner.tasks.postpone', $task), ['action' => 'clear'])->assertOk();

        $task->refresh();
        $this->assertNull($task->due_date);
        $this->assertSame(1, PlanItem::forUser($user->id)->where('task_id', $task->id)->count());
    }

    public function test_cancel_last_item_leaves_due_date_untouched(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), ['time_period' => 'morning'])->assertOk();
        $item = PlanItem::forUser($user->id)->where('task_id', $task->id)->first();
        $due = $task->fresh()->due_date->toDateString();

        $this->actingAs($user)->postJson(route('plans.items.cancel', $item), [])->assertOk();

        $this->assertSame($due, $task->fresh()->due_date->toDateString());
        $this->assertSame(PlanItem::DECISION_CANCELLED, $item->fresh()->decision_status);
    }

    public function test_plans_store_move_carry_pull_sync_task_day(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user);
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        $date = today()->toDateString();

        $created = $this->actingAs($user)->postJson(route('plans.items.store'), [
            'week_start' => $week, 'date' => $date, 'task_id' => $task->id,
        ])->assertCreated();
        $item = PlanItem::find($created->json('item.id'));
        $this->assertSame($date, $task->fresh()->due_date->toDateString());

        $tomorrow = today()->addDay()->toDateString();
        $this->actingAs($user)->postJson(route('plans.items.move', $item), ['date' => $tomorrow])->assertOk();
        $this->assertSame($tomorrow, $task->fresh()->due_date->toDateString());

        $this->actingAs($user)->postJson(route('plans.items.carry', $item), [])->assertOk();
        $this->assertSame(today()->addDays(2)->toDateString(), $task->fresh()->due_date->toDateString());

        $future = $this->actingAs($user)->postJson(route('plans.items.store'), [
            'week_start' => WeeklyPlan::weekStartFor(today()->addDays(4))->toDateString(),
            'date' => today()->addDays(4)->toDateString(), 'task_id' => $task->id,
        ])->assertCreated();
        $futureItem = PlanItem::find($future->json('item.id'));
        $this->actingAs($user)->postJson(route('plans.items.pull-forward', $futureItem), [])->assertOk();
        $this->assertSame(today()->toDateString(), $task->fresh()->due_date->toDateString());
    }

    public function test_union_read_has_no_duplicates_day_week_month(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['due_date' => now()->toDateString(), 'time_period' => 'morning', 'status' => 'to_do']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), ['time_period' => 'morning'])->assertOk();

        $lonely = $this->task($user, ['due_date' => null, 'status' => 'to_do']);

        // The server keeps the legacy grid; the client dedupes scheduled
        // tasks only after the fragment loads (P2 client-side rule).
        $day = $this->actingAs($user)->get(route('planner.index', ['view' => 'day']))->assertOk();
        $this->assertSame(1, $day->viewData('pending')->where('id', $task->id)->count());
        $this->assertSame(0, $day->viewData('pending')->where('id', $lonely->id)->count());
        $legacy = $this->actingAs($user)->get(route('planner.index', ['view' => 'day', 'legacy_grid' => 1]))->assertOk();
        $this->assertSame(1, $legacy->viewData('pending')->where('id', $task->id)->count());

        $week = $this->actingAs($user)->get(route('planner.index', ['view' => 'week']))->assertOk();
        $flat = collect($week->viewData('days'))->flatMap(fn ($d) => $d['tasks'])->pluck('id');
        $this->assertSame(1, $flat->filter(fn ($id) => $id === $task->id)->count());

        $month = $this->actingAs($user)->get(route('planner.index', ['view' => 'month']))->assertOk();
        $this->assertGreaterThanOrEqual(1, $month->viewData('monthStats')['tasksOpen']);
    }

    public function test_item_only_task_without_due_date_appears_in_day(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['due_date' => null, 'status' => 'to_do']);
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        $this->actingAs($user)->postJson(route('plans.items.store'), [
            'week_start' => $week, 'date' => today()->toDateString(), 'task_id' => $task->id,
        ])->assertCreated();

        // Plans store derives the execution day onto the task.
        $this->assertSame(today()->toDateString(), $task->fresh()->due_date->toDateString());
        // It lives in the Today-plan block, but the server still renders the
        // legacy grid until the fragment successfully hides the duplicate.
        $day = $this->actingAs($user)->get(route('planner.index', ['view' => 'day']))->assertOk();
        $this->assertSame(1, $day->viewData('pending')->where('id', $task->id)->count());
        $legacy = $this->actingAs($user)->get(route('planner.index', ['view' => 'day', 'legacy_grid' => 1]))->assertOk();
        $this->assertSame(1, $legacy->viewData('pending')->where('id', $task->id)->count());
    }

    public function test_bundle_store_does_not_change_task_due_date(): void
    {
        $user = User::factory()->create();
        $a = $this->task($user, ['due_date' => null]);
        $b = $this->task($user, ['due_date' => null]);
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        $future = today()->addDays(3)->toDateString();

        $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $future,
            'members' => [
                ['task_id' => $a->id, 'planned_quantity' => 5, 'quantity_unit' => 'page'],
                ['task_id' => $b->id, 'planned_quantity' => 5, 'quantity_unit' => 'page'],
            ],
        ])->assertCreated();

        $this->assertNull($a->fresh()->due_date);
        $this->assertNull($b->fresh()->due_date);
    }

    public function test_ownership_is_enforced(): void
    {
        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        $task = $this->task($u1);

        $this->actingAs($u2)->postJson(route('tasks.add-to-day', $task), [])->assertForbidden();
        $this->actingAs($u2)->postJson(route('planner.tasks.schedule', $task), [
            'due_date' => today()->toDateString(),
        ])->assertForbidden();
        $this->assertNull(PlanItem::forUser($u2->id)->where('task_id', $task->id)->first());
    }

    public function test_sync_command_is_idempotent(): void
    {
        $user = User::factory()->create();
        $this->task($user, ['due_date' => today()->toDateString()]);
        $this->task($user, ['due_date' => today()->addDays(2)->toDateString()]);

        $this->artisan('tasks:sync-schedule', ['--user' => $user->id, '--dry-run' => true])
            ->expectsOutputToContain('would be created')
            ->assertOk();
        $this->assertSame(0, PlanItem::forUser($user->id)->count());

        $this->artisan('tasks:sync-schedule', ['--user' => $user->id])->assertOk();
        $this->assertSame(2, PlanItem::forUser($user->id)->count());

        $this->artisan('tasks:sync-schedule', ['--user' => $user->id])
            ->expectsOutputToContain('already coherent')
            ->assertOk();
        $this->assertSame(2, PlanItem::forUser($user->id)->count());
    }

    public function test_parent_task_adds_as_bundle_instead_of_422(): void
    {
        // G1 behavior change (previously asserted HTTP 422): a parent now
        // schedules as one bundle of its open leaves; due_date untouched.
        $user = User::factory()->create();
        $parent = $this->task($user);
        $childA = $this->task($user, ['parent_id' => $parent->id]);
        $childB = $this->task($user, ['parent_id' => $parent->id]);

        $this->actingAs($user)->postJson(route('tasks.add-to-day', $parent), [])
            ->assertOk()
            ->assertJsonPath('bundle', true);

        $parent->refresh();
        $this->assertNull($parent->due_date);
        $this->assertSame(0, PlanItem::forUser($user->id)->where('task_id', $parent->id)->count());

        $bundle = PlanItem::forUser($user->id)->where('is_bundle', true)->first();
        $this->assertNotNull($bundle);
        $this->assertEqualsCanonicalizing(
            [$childA->id, $childB->id],
            $bundle->members()->pluck('task_id')->all()
        );
    }

    public function test_fail_with_reschedule_writes_item_and_move(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['due_date' => today()->toDateString(), 'status' => 'to_do']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();
        $target = today()->addDays(3)->toDateString();

        $this->actingAs($user)->postJson(route('planner.tasks.fail', $task), [
            'note' => 'Out of time', 'reschedule_date' => $target,
        ])->assertOk()->assertJson(['ok' => true, 'rescheduled' => true, 'failed' => true]);

        $task->refresh();
        $this->assertNotNull($task->failed_at);
        $this->assertSame($target, $task->due_date->toDateString());
        $item = PlanItem::forUser($user->id)->where('task_id', $task->id)->whereDate('date', $target)->first();
        $this->assertNotNull($item);
        $this->assertSame($target, $item->date->toDateString());
        $this->assertTrue($item->moves()->where('move_type', 'move')->exists());
    }

    public function test_reorder_period_mirrors_active_item(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['due_date' => today()->toDateString(), 'time_period' => 'morning', 'status' => 'to_do']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), ['time_period' => 'morning'])->assertOk();

        $this->actingAs($user)->postJson(route('planner.tasks.reorder'), [
            'items' => [['id' => $task->id, 'sort_order' => 0, 'time_period' => 'evening']],
        ])->assertOk()->assertJson(['ok' => true, 'updated' => 1]);

        $this->assertSame('evening', $task->fresh()->time_period);
        $item = PlanItem::forUser($user->id)->where('task_id', $task->id)->first();
        $this->assertSame('evening', $item->fresh()->period);
    }
}
