<?php

namespace Tests\Feature;

use App\Models\DayLog;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\DayZoneService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DayTimelineViewTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    private function plan(User $user, string $date): WeeklyPlan
    {
        return WeeklyPlan::create([
            'user_id' => $user->id,
            'week_start' => WeeklyPlan::weekStartFor($date)->toDateString(),
            'status' => WeeklyPlan::STATUS_DRAFT,
        ]);
    }

    // ── Render (P4: the standalone day page redirects; rows render in the fragment) ──
    public function test_day_renders_zones_cards_and_summary(): void
    {
        $user = $this->user();
        app(DayZoneService::class)->ensureDefaults($user);
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Study math', 'date' => $date, 'start_time' => '09:00', 'end_time' => '10:00', 'expected_minutes' => 60]);

        $this->actingAs($user)->get(route('plans.day.index'))->assertRedirect(route('planner.index', ['view' => 'day', 'date' => $date]));

        $html = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => $date]))->json('html');
        $this->assertStringContainsString('Study math', $html);
        $this->assertStringContainsString('1:00', $html); // planned H:MM
    }

    public function test_day_without_zones_still_renders_defaults(): void
    {
        $user = $this->user();

        $html = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => today()->toDateString()]))->json('html');

        $this->assertStringContainsString('tlxZones', $html);
    }

    public function test_legacy_view_redirects_to_planner(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Legacy row', 'date' => $date, 'period' => 'morning']);

        $this->actingAs($user)->get(route('plans.day.index', ['legacy' => 1]))
            ->assertRedirect(route('planner.index', ['view' => 'day', 'date' => $date]));

        $html = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => $date]))->json('html');
        $this->assertStringContainsString('Legacy row', $html);
    }

    public function test_gaps_param_controls_service(): void
    {
        $user = $this->user();
        app(DayZoneService::class)->ensureDefaults($user);
        $date = '2020-01-04';
        $plan = $this->plan($user, $date);
        PlanItem::create([
            'weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Morning focus',
            'date' => $date, 'start_time' => '10:00', 'end_time' => '11:00', 'expected_minutes' => 60,
        ]);

        // Gaps render by default (past date → clocked item leaves open gaps).
        $html = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => $date]))->json('html');
        $this->assertStringContainsString('data-toggle-form="gap-', $html);

        $html = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => $date, 'gaps' => 0]))->json('html');
        $this->assertStringNotContainsString('data-toggle-form="gap-', $html);
    }

    // ── Single-item cancel endpoint ──
    public function test_cancel_item_marks_cancelled_with_history(): void
    {
        $user = $this->user();
        $plan = $this->plan($user, today()->toDateString());
        $item = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Skip me', 'date' => today()->toDateString()]);

        $this->actingAs($user)->postJson(route('plans.items.cancel', $item), ['reason' => 'changed mind'])
            ->assertOk()->assertJsonPath('ok', true);

        $this->assertSame('cancelled', $item->fresh()->decision_status);
        $this->assertDatabaseHas('plan_moves', [
            'plan_item_id' => $item->id,
            'move_type' => PlanMove::TYPE_CANCEL,
            'reason' => 'changed mind',
        ]);
    }

    public function test_cancel_item_rejects_decided_and_foreign(): void
    {
        $user = $this->user();
        $other = $this->user();
        $plan = $this->plan($user, today()->toDateString());
        $decided = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'X', 'date' => today()->toDateString(), 'decision_status' => 'backlog']);
        $mine = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Y', 'date' => today()->toDateString()]);

        $this->actingAs($user)->postJson(route('plans.items.cancel', $decided))->assertStatus(422);
        $this->actingAs($other)->postJson(route('plans.items.cancel', $mine))->assertForbidden();
    }

    public function test_replacement_log_links_to_cancelled_item(): void
    {
        $user = $this->user();
        $plan = $this->plan($user, today()->toDateString());
        $item = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Skipped', 'date' => today()->toDateString()]);
        $this->actingAs($user)->postJson(route('plans.items.cancel', $item))->assertOk();

        $this->actingAs($user)->postJson(route('day-logs.store'), [
            'date' => today()->toDateString(),
            'kind' => 'activity',
            'title' => 'Replacement work',
            'start_time' => '09:00',
            'end_time' => '09:30',
            'plan_item_id' => $item->id,
        ])->assertCreated();

        $this->assertDatabaseHas('day_logs', ['user_id' => $user->id, 'plan_item_id' => $item->id, 'title' => 'Replacement work']);
    }

    // ── Goal-class endpoint ──
    public function test_goal_class_update_and_clear(): void
    {
        $user = $this->user();
        $log = DayLog::create(['user_id' => $user->id, 'date' => today()->toDateString(), 'kind' => 'activity', 'title' => 'Read']);

        $this->actingAs($user)->patchJson(route('plans.daylogs.goal-class', $log), ['goal_class' => 'leak'])
            ->assertOk()->assertJsonPath('goal_class', 'leak');
        $this->assertSame('leak', $log->fresh()->goal_class);

        $this->actingAs($user)->patchJson(route('plans.daylogs.goal-class', $log), ['goal_class' => null])->assertOk();
        $this->assertNull($log->fresh()->goal_class);

        $this->actingAs($user)->patchJson(route('plans.daylogs.goal-class', $log), ['goal_class' => 'bogus'])->assertStatus(422);
    }

    public function test_goal_class_rejects_foreign_and_journal(): void
    {
        $user = $this->user();
        $other = $this->user();
        $log = DayLog::create(['user_id' => $user->id, 'date' => today()->toDateString(), 'kind' => 'activity', 'title' => 'Read']);
        $journal = DayLog::create(['user_id' => $user->id, 'date' => today()->toDateString(), 'kind' => 'journal', 'title' => 'Dear']);

        $this->actingAs($other)->patchJson(route('plans.daylogs.goal-class', $log), ['goal_class' => 'aligned'])->assertForbidden();
        $this->actingAs($user)->patchJson(route('plans.daylogs.goal-class', $journal), ['goal_class' => 'aligned'])->assertStatus(422);
    }
}
