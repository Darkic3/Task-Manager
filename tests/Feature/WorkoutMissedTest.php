<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\WorkoutDay;
use App\Models\WorkoutPlan;
use App\Models\WorkoutSession;
use App\Services\WorkoutBlockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkoutMissedTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    private function pastBlock(User $user, string $date, array $over = []): PlanItem
    {
        $plan = WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor($date)->toDateString()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );
        $wplan = WorkoutPlan::create(['user_id' => $user->id, 'title' => 'W', 'status' => 'active']);
        $day = WorkoutDay::create(['workout_plan_id' => $wplan->id, 'weekday' => strtolower(\Carbon\Carbon::parse($date)->format('l')), 'title' => 'Legs', 'type' => 'training']);

        return PlanItem::create(array_merge([
            'weekly_plan_id' => $plan->id,
            'user_id' => $user->id,
            'title' => 'Legs',
            'workout_day_id' => $day->id,
            'date' => $date,
            'decision_status' => PlanItem::DECISION_PENDING,
        ], $over));
    }

    public function test_past_block_without_session_is_marked_missed(): void
    {
        $user = $this->user();
        $yesterday = today()->subDay()->toDateString();
        $block = $this->pastBlock($user, $yesterday);

        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today()->addDays(6));

        $this->assertSame('cancelled', $block->fresh()->decision_status);
        $move = PlanMove::where('plan_item_id', $block->id)->firstOrFail();
        $this->assertSame(PlanMove::TYPE_CANCEL, $move->move_type);
        $this->assertSame('auto_missed', $move->reason);
    }

    public function test_past_block_with_session_is_left_alone(): void
    {
        $user = $this->user();
        $yesterday = today()->subDay()->toDateString();
        $block = $this->pastBlock($user, $yesterday);
        WorkoutSession::create([
            'user_id' => $user->id,
            'workout_plan_id' => $block->workoutDay->workout_plan_id,
            'workout_day_id' => $block->workout_day_id,
            'workout_date' => $yesterday,
            'status' => 'completed',
            'started_at' => "$yesterday 06:05:00",
            'ended_at' => "$yesterday 07:00:00",
            'duration_seconds' => 3300,
        ]);

        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today()->addDays(6));

        $this->assertSame('pending', $block->fresh()->decision_status);
        $this->assertSame(0, PlanMove::where('plan_item_id', $block->id)->count());
    }

    public function test_workout_blocks_never_appear_in_needs_attention(): void
    {
        $user = $this->user();
        $yesterday = today()->subDay()->toDateString();
        $plan = WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor($yesterday)->toDateString()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Plain overdue', 'date' => $yesterday]);

        // Performed workout: block stays pending as history (session exists).
        $block = $this->pastBlock($user, $yesterday);
        WorkoutSession::create([
            'user_id' => $user->id,
            'workout_plan_id' => $block->workoutDay->workout_plan_id,
            'workout_day_id' => $block->workout_day_id,
            'workout_date' => $yesterday,
            'status' => 'completed',
            'started_at' => "$yesterday 06:05:00",
            'ended_at' => "$yesterday 07:00:00",
            'duration_seconds' => 3300,
        ]);
        // Legacy title-only shadow of the same workout.
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Legs', 'date' => $yesterday]);

        $html = $this->actingAs($user)->get(route('plans.needs.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Plain overdue', $html);
        $this->assertStringNotContainsString('Legs', $html);

        // The day banner count ignores workouts too: once the plain item is
        // decided, only workout history remains and no banner shows.
        PlanItem::where('user_id', $user->id)->where('title', 'Plain overdue')->update(['decision_status' => PlanItem::DECISION_BACKLOG]);
        $dayHtml = $this->actingAs($user)->get(route('plans.day.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('still need a decision', $dayHtml);
    }

    public function test_missed_blocks_leave_needs_attention(): void
    {        $user = $this->user();
        $yesterday = today()->subDay()->toDateString();
        $this->pastBlock($user, $yesterday);

        $html = $this->actingAs($user)->get(route('plans.day.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('still need a decision', $html);
        $this->actingAs($user)->get(route('plans.needs.index'))->assertOk();
    }

    public function test_upcoming_drawer_skips_workouts(): void
    {
        $user = $this->user();
        $tomorrow = today()->addDay()->toDateString();
        $plan = WeeklyPlan::create(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor($tomorrow)->toDateString(), 'status' => WeeklyPlan::STATUS_DRAFT]);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Plain tomorrow', 'date' => $tomorrow]);
        $wplan = WorkoutPlan::create(['user_id' => $user->id, 'title' => 'W', 'status' => 'active']);
        $wday = WorkoutDay::create(['workout_plan_id' => $wplan->id, 'weekday' => strtolower(\Carbon\Carbon::parse($tomorrow)->format('l')), 'title' => 'WLegs', 'type' => 'training']);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'WLegs', 'workout_day_id' => $wday->id, 'date' => $tomorrow]);

        $html = $this->actingAs($user)->get(route('plans.day.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Plain tomorrow', $html);
        $this->assertStringNotContainsString('WLegs', $html);
    }

    public function test_carry_and_pull_forward_reject_workouts(): void
    {
        $user = $this->user();
        $tomorrow = today()->addDay()->toDateString();
        $plan = WeeklyPlan::create(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor($tomorrow)->toDateString(), 'status' => WeeklyPlan::STATUS_DRAFT]);
        $wplan = WorkoutPlan::create(['user_id' => $user->id, 'title' => 'W', 'status' => 'active']);
        $wday = WorkoutDay::create(['workout_plan_id' => $wplan->id, 'weekday' => strtolower(\Carbon\Carbon::parse($tomorrow)->format('l')), 'title' => 'WLegs', 'type' => 'training']);
        $item = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'WLegs', 'workout_day_id' => $wday->id, 'date' => $tomorrow]);

        $this->actingAs($user)->postJson(route('plans.items.carry', $item))->assertStatus(422);
        $this->actingAs($user)->postJson(route('plans.items.pull-forward', $item))->assertStatus(422);
        $this->assertSame('pending', $item->fresh()->decision_status);
        $this->assertSame($tomorrow, $item->fresh()->date->toDateString());
    }
}
