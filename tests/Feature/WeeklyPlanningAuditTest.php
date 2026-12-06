<?php

namespace Tests\Feature;

use App\Models\DayLog;
use App\Models\PlanItem;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Targeted coverage for the Phase 2–4 audit: timer lifecycle with a linked
 * plan item, future-date actual guard, user-wide unresolved counters,
 * all four metric types, DayLog unit passthrough and decision idempotency.
 */
class WeeklyPlanningAuditTest extends TestCase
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

    public function test_timer_pause_resume_stop_preserves_plan_link_and_excludes_pause(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Deep work', 'date' => today()->toDateString(),
        ]);

        $started = $this->actingAs($user)
            ->postJson(route('plans.items.timer', $item))
            ->assertCreated();
        $entry = TimeEntry::findOrFail($started->json('active.id'));
        $this->assertSame($item->id, $entry->plan_item_id);

        // Simulate 10 minutes of work with 5 paused minutes in the middle.
        $entry->update(['started_at' => now()->subMinutes(10)]);
        $this->actingAs($user)->postJson(route('time.pause', $entry->id))->assertOk();
        $entry->refresh();
        $entry->update(['last_pause_at' => now()->subMinutes(5)]);
        $this->actingAs($user)->postJson(route('time.resume', $entry->id))->assertOk();
        $entry->refresh();
        $this->assertEqualsWithDelta(300, (int) $entry->paused_seconds, 5);

        $this->actingAs($user)->postJson(route('time.stop', $entry->id))->assertOk();
        $entry->refresh();

        $this->assertSame(TimeEntry::STATUS_STOPPED, $entry->status);
        $this->assertSame($item->id, $entry->plan_item_id);
        // ~600s elapsed minus ~300s paused.
        $this->assertEqualsWithDelta(300, (int) $entry->duration_seconds, 10);
    }

    public function test_actuals_rejected_for_future_dates_but_status_change_allowed(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Ahead', 'date' => today()->addDays(3)->toDateString(),
        ]);

        $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'actual_minutes' => 30,
        ])->assertStatus(422);
        $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'actual_quantity' => 5,
        ])->assertStatus(422);

        // Status-only changes on future items stay allowed.
        $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'execution_status' => 'in_progress',
        ])->assertOk();

        $this->assertSame(0, TimeEntry::count());
        $this->assertSame(0, DayLog::count());
    }

    public function test_unresolved_counters_cover_older_weeks(): void
    {
        $user = User::factory()->create();
        $current = $this->planFor($user);
        $oldWeek = WeeklyPlan::weekStartFor(today())->subDays(7)->toDateString();
        $oldPlan = $this->planFor($user, $oldWeek);

        PlanItem::create([
            'weekly_plan_id' => $oldPlan->id, 'user_id' => $user->id,
            'title' => 'Old debt', 'date' => WeeklyPlan::weekStartFor(today())->subDays(9)->toDateString(),
        ]);
        PlanItem::create([
            'weekly_plan_id' => $current->id, 'user_id' => $user->id,
            'title' => 'Today work', 'date' => today()->toDateString(),
        ]);

        $board = $this->actingAs($user)->get(route('plans.week.index'));
        $board->assertOk();
        $this->assertSame(1, $board->viewData('pendingPastCount'));

        $pastDay = WeeklyPlan::weekStartFor(today())->subDays(1)->toDateString();
        // P4: the standalone day page redirects into the planner.
        $day = $this->actingAs($user)->get(route('plans.day.index', ['date' => $pastDay]));
        $day->assertRedirect(route('planner.index', ['view' => 'day', 'date' => $pastDay]));
    }

    public function test_frequency_and_completion_expectations_are_supported(): void
    {
        $user = User::factory()->create();
        $week = $this->week();

        foreach ([
            ['metric_type' => 'frequency', 'target_value' => 4, 'unit' => 'sessions'],
            ['metric_type' => 'completion', 'target_value' => 10, 'unit' => 'items'],
        ] as $row) {
            $this->actingAs($user)->post(route('plans.expectations.store'), array_merge([
                'week_start' => $week, 'title' => 'Workout',
            ], $row))->assertRedirect();
        }

        $this->assertSame(
            ['completion', 'frequency'],
            \App\Models\WeeklyExpectation::orderBy('metric_type')->pluck('metric_type')->all()
        );
    }

    public function test_execution_daylog_keeps_free_text_unit(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Read', 'date' => today()->toDateString(),
            'quantity_unit' => 'pages',
        ]);

        $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'actual_quantity' => 12,
        ])->assertOk();

        // Unit passes through verbatim from the allocation (display-only field).
        $this->assertSame('pages', DayLog::firstOrFail()->amount_unit);
    }

    public function test_decided_items_reject_repeat_decisions(): void
    {
        $user = User::factory()->create();
        $plan = $this->planFor($user);
        $item = PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
            'title' => 'Old', 'date' => today()->subDays(2)->toDateString(),
        ]);

        $this->actingAs($user)->postJson(route('plans.needs.backlog', $item))->assertOk();
        $this->actingAs($user)->postJson(route('plans.needs.backlog', $item))->assertStatus(422);
        $this->actingAs($user)->postJson(route('plans.needs.cancel', $item))->assertStatus(422);

        $this->assertSame(1, \App\Models\PlanMove::where('plan_item_id', $item->id)->count());
    }
}
