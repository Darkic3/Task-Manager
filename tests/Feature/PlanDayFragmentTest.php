<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\WorkoutDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanDayFragmentTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    public function test_fragment_renders_summary_goal_zones_and_modals(): void
    {
        $user = $this->user();
        $day = today()->toDateString();
        $task = Task::factory()->create(['user_id' => $user->id, 'due_date' => $day]);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();

        $res = $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => $day]));
        $res->assertOk()->assertJson(['ok' => true, 'date' => $day]);
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $html = (string) $res->json('html');
        $this->assertStringContainsString('id="tlxRoot"', $html);
        $this->assertStringContainsString('class="tlx"', $html);
        $this->assertStringContainsString('id="tlxSummary"', $html);
        $this->assertStringContainsString('id="tlxGoal"', $html);
        $this->assertStringContainsString('id="tlxZones"', $html);
        $this->assertStringContainsString('bundleFinishBackdrop', $html);
        $this->assertStringContainsString('bundlePickerBackdrop', $html);
    }

    public function test_fragment_rejects_guest_and_bad_date(): void
    {
        $this->getJson(route('plans.day.fragment', ['date' => today()->toDateString()]))->assertUnauthorized();
        $user = $this->user();
        $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => 'not-a-date']))->assertNotFound();
    }

    public function test_fragment_gaps_flag_and_other_days(): void
    {
        $user = $this->user();
        $day = today()->toDateString();
        $other = today()->addDays(2)->toDateString();
        $r1 = $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => $day, 'gaps' => 0]));
        $r1->assertOk();
        $r2 = $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => $other]));
        $r2->assertOk()->assertJson(['ok' => true, 'date' => $other]);
    }

    public function test_planner_hosts_tlx_only_on_day_view(): void
    {
        $user = $this->user();
        $day = $this->actingAs($user)->get(route('planner.index', ['view' => 'day']))->assertOk()->getContent();
        $this->assertStringContainsString('id="tlxHost"', $day);
        $this->assertStringContainsString('plans/day/'.today()->toDateString().'/fragment', $day);
        $week = $this->actingAs($user)->get(route('planner.index', ['view' => 'week']))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="tlxHost"', $week);
        $month = $this->actingAs($user)->get(route('planner.index', ['view' => 'month']))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="tlxHost"', $month);
    }

    public function test_fragment_survives_sleep_linked_time_routine(): void
    {
        $user = $this->user();
        $day = today()->toDateString();
        $goal = \App\Models\Goal::create([
            'user_id' => $user->id,
            'title' => 'Sleep goal',
            'kind' => 'general',
            'target_date' => today()->addMonth()->toDateString(),
            'start_date' => $day,
            'baseline_daily_minutes' => 0,
            'ideal_daily_minutes' => 60,
            'ramp_curve' => 'linear',
            'status' => 'active',
        ]);
        $routine = \App\Models\Routine::factory()->create([
            'user_id' => $user->id,
            'tracking_mode' => 'value',
            'value_kind' => 'time',
        ]);
        \App\Models\GoalRoutineLink::create([
            'user_id' => $user->id,
            'goal_id' => $goal->id,
            'routine_id' => $routine->id,
            'direction' => \App\Models\GoalRoutineLink::DIRECTION_SLEEP,
        ]);

        $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => $day]))
            ->assertOk()
            ->assertJson(['ok' => true, 'date' => $day]);
    }

    public function test_fragment_contains_bundle_and_workout_cards(): void
    {
        $user = $this->user();
        $day = today()->toDateString();
        $a = Task::factory()->create(['user_id' => $user->id, 'due_date' => null]);
        $b = Task::factory()->create(['user_id' => $user->id, 'due_date' => null]);
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        $bundle = $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $day,
            'members' => [
                ['task_id' => $a->id, 'planned_quantity' => 5, 'quantity_unit' => 'page'],
                ['task_id' => $b->id, 'planned_quantity' => 5, 'quantity_unit' => 'page'],
            ],
        ])->assertCreated()->json('item.id');
        $wd = \App\Models\WorkoutDay::create(['workout_plan_id' => \App\Models\WorkoutPlan::create(['user_id' => $user->id, 'title' => 'P', 'status' => 'active'])->id, 'weekday' => strtolower(today()->format('l')), 'title' => 'Legs', 'type' => 'training']);
        PlanItem::create([
            'user_id' => $user->id,
            'weekly_plan_id' => WeeklyPlan::where('user_id', $user->id)->first()->id,
            'workout_day_id' => $wd->id, 'date' => $day, 'title' => 'Legs',
            'decision_status' => PlanItem::DECISION_PENDING, 'sort_order' => 0,
        ]);

        $html = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => $day]))->json('html');
        $this->assertStringContainsString((string) $bundle, $html);
        $this->assertStringContainsString('Legs', $html);
        $this->assertStringContainsString('tlx-zone-', $html);
    }

    public function test_timer_stop_bundle_returns_prompt_and_sheet_endpoint(): void
    {
        $user = $this->user();
        $day = today()->toDateString();
        $a = Task::factory()->create(['user_id' => $user->id]);
        $b = Task::factory()->create(['user_id' => $user->id]);
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        $itemId = $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $day,
            'members' => [
                ['task_id' => $a->id], ['task_id' => $b->id],
            ],
        ])->assertCreated()->json('item.id');
        $entry = TimeEntry::create([
            'user_id' => $user->id, 'plan_item_id' => $itemId,
            'started_at' => now()->subMinutes(30), 'ended_at' => now(), 'duration_seconds' => 1800,
            'status' => TimeEntry::STATUS_RUNNING,
        ]);

        $stop = $this->actingAs($user)->postJson(route('time.stop', $entry))->assertOk()->json();
        $this->assertTrue((bool) ($stop['bundle_prompt']['show'] ?? false));
        $this->assertSame($itemId, (int) $stop['bundle_prompt']['plan_item_id']);

        $sheet = $this->actingAs($user)->getJson(route('plans.bundles.finish-sheet', $itemId))->assertOk()->json();
        $this->assertTrue((bool) ($sheet['ok'] ?? false));
        $this->assertStringContainsString('bundleFinishBackdrop', (string) $sheet['html']);

        $other = User::factory()->create();
        $this->actingAs($other)->getJson(route('plans.bundles.finish-sheet', $itemId))->assertForbidden();
    }
}
