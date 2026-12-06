<?php

namespace Tests\Feature;

use App\Models\DayLog;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeeklyExecutionTest extends TestCase
{
    use RefreshDatabase;

    private function week(): string
    {
        return WeeklyPlan::weekStartFor(today())->toDateString();
    }

    private function planFor(User $user): WeeklyPlan
    {
        return WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => $this->week()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );
    }

    private function item(User $user, WeeklyPlan $plan, array $overrides = []): PlanItem
    {
        return PlanItem::create(array_merge([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Study math', 'date' => $this->week(),
        ], $overrides));
    }

    // ── Daily execution page ──────────────────────────────────────

    public function test_guest_cannot_open_execution_pages(): void
    {
        $this->get(route('plans.day.index'))->assertRedirect(route('login'));
        $this->get(route('plans.needs.index'))->assertRedirect(route('login'));
    }

    public function test_today_opens_by_default_with_grouped_items(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $this->item($user, $plan, ['date' => today()->toDateString(), 'period' => 'morning']);
        $this->item($user, $plan, ['title' => 'Loose', 'date' => today()->toDateString(), 'period' => null]);

        // P4: the standalone day page redirects into the planner; the same
        // rows now render inside the tlx fragment.
        $response = $this->actingAs($user)->get(route('plans.day.index'));
        $response->assertRedirect(route('planner.index', ['view' => 'day', 'date' => today()->toDateString()]));

        $frag = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => today()->toDateString()]))->json('html');
        $this->assertStringContainsString('Study math', $frag);
        $this->assertStringContainsString('Loose', $frag);
    }

    public function test_selected_date_navigation_and_invalid_date(): void
    {
        $user = User::factory()->create();
        $yesterday = today()->subDay()->toDateString();

        $response = $this->actingAs($user)->get(route('plans.day.index', ['date' => $yesterday]));
        $response->assertRedirect(route('planner.index', ['view' => 'day', 'date' => $yesterday]));

        $this->actingAs($user)->get(route('plans.day.index', ['date' => 'junk']))
            ->assertRedirect(route('planner.index', ['view' => 'day', 'date' => today()->toDateString()]));
    }

    // ── Task-linked execution ─────────────────────────────────────

    public function test_task_status_is_displayed_without_touching_decision(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => null,
            'status' => 'completed', 'completed_at' => now(),
        ]);
        $item = $this->item($user, $plan, ['task_id' => $task->id, 'title' => null, 'date' => today()->toDateString()]);

        // P4: rendering moved to the tlx fragment; task truth still derives per row.
        $frag = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => today()->toDateString()]))->json('html');
        $this->assertStringContainsString($task->title, $frag);
        $this->assertSame('completed', $item->fresh()->executionState()['key']);

        // Completing the task never changes decision_status or schedules.
        $this->assertSame('pending', $item->fresh()->decision_status);
    }

    public function test_multiple_allocations_of_one_task_do_not_fabricate_history(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => null, 'status' => 'to_do']);
        $a = $this->item($user, $plan, ['task_id' => $task->id, 'title' => null, 'date' => $this->week()]);
        $b = $this->item($user, $plan, [
            'task_id' => $task->id, 'title' => null,
            'date' => WeeklyPlan::weekStartFor(today())->addDays(1)->toDateString(),
        ]);

        $task->update(['status' => 'completed', 'completed_at' => now()]);

        // Both rows derive the same task truth; no per-allocation fabrication.
        $this->assertSame('completed', $a->fresh()->executionState()['key']);
        $this->assertSame('completed', $b->fresh()->executionState()['key']);
        $this->assertSame('pending', $a->fresh()->decision_status);
        $this->assertSame('pending', $b->fresh()->decision_status);
        $this->assertSame(0, PlanMove::count());
    }

    // ── Standalone execution ──────────────────────────────────────

    public function test_standalone_item_execution_state_stays_separate_from_decision(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = $this->item($user, $plan, ['date' => today()->toDateString()]);

        $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'execution_status' => 'partial',
        ])->assertOk()->assertJsonPath('execution.key', 'partial');

        $item->refresh();
        $this->assertSame('partial', $item->execution_status);
        $this->assertSame('pending', $item->decision_status);
        $this->assertSame(0, Task::count()); // no task created behind the scenes
    }

    public function test_actual_minutes_and_quantity_create_linked_records(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = $this->item($user, $plan, [
            'date' => today()->toDateString(), 'expected_minutes' => 90,
            'expected_quantity' => 20, 'quantity_unit' => 'pages',
        ]);

        $response = $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'execution_status' => 'completed',
            'actual_minutes' => 45,
            'actual_quantity' => 12,
            'quantity_unit' => 'pages',
            'note' => 'Focused session',
        ]);

        $response->assertOk();
        $this->assertSame(2700, $response->json('actual_seconds'));
        $this->assertEquals(12.0, $response->json('actual_quantity'));

        $entry = TimeEntry::where('plan_item_id', $item->id)->firstOrFail();
        $this->assertSame(TimeEntry::STATUS_STOPPED, $entry->status);
        $this->assertSame(2700, (int) $entry->duration_seconds);

        $log = DayLog::where('plan_item_id', $item->id)->firstOrFail();
        $this->assertEquals(12.0, (float) $log->amount);
        $this->assertSame('pages', $log->amount_unit);
        $this->assertSame('Focused session', $log->note);
    }

    // ── Timer integration ─────────────────────────────────────────

    public function test_timer_starts_linked_to_item_and_uses_existing_mechanism(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => null]);
        $item = $this->item($user, $plan, ['task_id' => $task->id, 'title' => null, 'date' => today()->toDateString()]);

        $response = $this->actingAs($user)->postJson(route('plans.items.timer', $item));

        $response->assertCreated()->assertJsonPath('ok', true);
        $entry = TimeEntry::findOrFail($response->json('active.id'));
        $this->assertSame(TimeEntry::STATUS_RUNNING, $entry->status);
        $this->assertSame($item->id, $entry->plan_item_id);
        $this->assertSame($task->id, $entry->task_id);
    }

    public function test_timer_still_works_without_a_plan_and_is_single(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = $this->item($user, $plan, ['date' => today()->toDateString()]);

        $this->actingAs($user)->postJson(route('plans.items.timer', $item))->assertCreated();

        // A plain entry without a plan still works (existing flow intact).
        $this->actingAs($user)->postJson(route('time.start'), ['description' => 'Ad-hoc'])
            ->assertCreated();

        $this->assertSame(1, TimeEntry::where('user_id', $user->id)
            ->whereIn('status', [TimeEntry::STATUS_RUNNING, TimeEntry::STATUS_PAUSED])->count());
    }

    // ── Off-plan records ──────────────────────────────────────────

    public function test_off_plan_time_and_daylog_do_not_touch_the_plan(): void
    {
        $user = User::factory()->create();
        $this->planFor($user);

        $start = now()->subMinutes(30);
        $this->actingAs($user)->postJson(route('plans.day.time'), [
            'description' => 'Extra study',
            'started_at' => $start->toDateTimeString(),
            'ended_at' => now()->toDateTimeString(),
        ])->assertCreated();

        $this->actingAs($user)->postJson(route('plans.day.daylog'), [
            'title' => 'Chapter 4', 'amount' => 20, 'amount_unit' => 'page',
        ])->assertCreated();

        $this->assertSame(1, TimeEntry::whereNull('plan_item_id')->count());
        $this->assertSame(1, DayLog::whereNull('plan_item_id')->count());
        $this->assertSame(0, PlanItem::count());
    }

    // ── Needs Attention ───────────────────────────────────────────

    public function test_needs_attention_lists_only_past_pending(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $old = $this->item($user, $plan, ['title' => 'Old', 'date' => today()->subDays(3)->toDateString()]);
        $this->item($user, $plan, ['title' => 'Today', 'date' => today()->toDateString()]);
        $this->item($user, $plan, [
            'title' => 'Future', 'date' => today()->addDays(2)->toDateString(),
        ]);
        $carried = $this->item($user, $plan, [
            'title' => 'Carried', 'date' => today()->subDays(2)->toDateString(),
            'decision_status' => PlanItem::DECISION_CARRIED,
        ]);

        $response = $this->actingAs($user)->get(route('plans.needs.index'));

        $response->assertOk();
        $items = $response->viewData('items');
        $this->assertCount(1, $items);
        $this->assertTrue($items->first()->is($old));
        $this->assertFalse($items->contains($carried));
    }

    public function test_unresolved_item_survives_many_days(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = $this->item($user, $plan, ['date' => today()->subDays(30)->toDateString()]);

        $this->assertTrue($item->fresh()->isUnresolved());
        $this->assertSame(1, PlanItem::forUser($user->id)->unresolved()->count());
    }

    // ── Decisions ─────────────────────────────────────────────────

    public function test_backlog_and_cancel_decisions_preserve_everything(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => null]);
        $a = $this->item($user, $plan, [
            'task_id' => $task->id, 'title' => null, 'date' => today()->subDays(2)->toDateString(),
        ]);
        $b = $this->item($user, $plan, ['date' => today()->subDays(2)->toDateString()]);

        $this->actingAs($user)->postJson(route('plans.needs.backlog', $a), ['reason' => 'Later'])
            ->assertOk();
        $this->actingAs($user)->postJson(route('plans.needs.cancel', $b))
            ->assertOk();

        $this->assertSame(PlanItem::DECISION_BACKLOG, $a->fresh()->decision_status);
        $this->assertSame(PlanItem::DECISION_CANCELLED, $b->fresh()->decision_status);
        $this->assertSame('backlog', PlanMove::where('plan_item_id', $a->id)->first()->move_type);
        $this->assertSame('cancel', PlanMove::where('plan_item_id', $b->id)->first()->move_type);
        // Nothing deleted; task untouched.
        $this->assertSame(2, PlanItem::count());
        $this->assertDatabaseHas('tasks', ['id' => $task->id]);
        $this->assertSame(0, PlanItem::forUser($user->id)->unresolved()->count());
    }

    public function test_reschedule_from_needs_attention_uses_existing_move(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = $this->item($user, $plan, ['date' => today()->subDays(2)->toDateString(), 'period' => 'morning']);
        $target = today()->addDays(1)->toDateString();

        $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $target, 'period' => 'evening', 'move_type' => 'carry', 'reason' => 'Catch up',
        ])->assertOk();

        $item->refresh();
        $this->assertSame($target, $item->date->toDateString());
        $this->assertSame('carry', PlanMove::where('plan_item_id', $item->id)->first()->move_type);
        $this->assertSame('pending', $item->decision_status);
    }

    public function test_leaving_pending_changes_nothing(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = $this->item($user, $plan, ['date' => today()->subDays(2)->toDateString()]);

        $dateBefore = $item->date->toDateString();

        $this->assertSame('pending', $item->fresh()->decision_status);
        $this->assertSame($dateBefore, $item->fresh()->date->toDateString());
        $this->assertSame(0, PlanMove::count());
    }

    // ── Authorization ─────────────────────────────────────────────

    public function test_foreign_plan_item_is_unreachable_for_execution_and_decisions(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $plan = $this->planFor($owner);
        $item = $this->item($owner, $plan, ['date' => today()->toDateString()]);

        $this->actingAs($stranger)
            ->postJson(route('plans.items.execution', $item), ['execution_status' => 'completed'])
            ->assertForbidden();
        $this->actingAs($stranger)
            ->postJson(route('plans.items.timer', $item))
            ->assertForbidden();
        $this->actingAs($stranger)
            ->postJson(route('plans.needs.backlog', $item))
            ->assertForbidden();
        $this->actingAs($stranger)
            ->postJson(route('plans.needs.cancel', $item))
            ->assertForbidden();
    }

    public function test_stranger_task_and_plan_cannot_be_linked(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $foreignTask = Task::factory()->create(['user_id' => $owner->id, 'project_id' => null]);
        $foreignPlan = $this->planFor($owner);
        $foreignItem = $this->item($owner, $foreignPlan, ['date' => today()->toDateString()]);

        // Timer on another user's item is rejected.
        $this->actingAs($stranger)
            ->postJson(route('plans.items.timer', $foreignItem))
            ->assertForbidden();

        // Manual time with another user's task is rejected.
        $this->actingAs($stranger)->postJson(route('plans.day.time'), [
            'task_id' => $foreignTask->id,
            'started_at' => now()->subMinutes(10)->toDateTimeString(),
            'ended_at' => now()->toDateTimeString(),
        ])->assertStatus(422);
    }

    // ── Regression: task fields never change ──────────────────────

    public function test_execution_never_touches_task_scheduling(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => null,
            'due_date' => '2026-12-10', 'time_period' => 'morning', 'due_time' => '08:00:00',
        ]);
        $item = $this->item($user, $plan, ['task_id' => $task->id, 'title' => null, 'date' => today()->toDateString()]);

        $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'actual_minutes' => 30, 'actual_quantity' => 5,
        ])->assertOk();
        $this->actingAs($user)->postJson(route('plans.items.timer', $item))->assertCreated();

        $task->refresh();
        $this->assertSame('2026-12-10', $task->due_date->toDateString());
        $this->assertSame('morning', $task->time_period);
        $this->assertSame('08:00:00', (string) $task->due_time);
    }
}
