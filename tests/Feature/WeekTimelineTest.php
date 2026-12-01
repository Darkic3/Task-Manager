<?php

namespace Tests\Feature;

use App\Models\DayZone;
use App\Models\PlanItem;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\DayZoneService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WeekTimelineTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    private function seedWeek(User $user, string $date, int $count = 2): WeeklyPlan
    {
        $plan = WeeklyPlan::create(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor($date)->toDateString(), 'status' => WeeklyPlan::STATUS_DRAFT]);
        for ($i = 0; $i < $count; $i++) {
            PlanItem::create([
                'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
                'title' => "Task $i", 'date' => $date, 'period' => $i === 0 ? 'morning' : null,
                'expected_minutes' => 30,
            ]);
        }

        return $plan;
    }

    public function test_week_renders_classic_board_and_summary(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $this->seedWeek($user, $date);

        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Weekly Planning', $html);
        $this->assertStringContainsString('pw-board', $html);
        $this->assertStringContainsString('Task 0', $html);
        $this->assertStringContainsString('60 min planned', $html); // 2×30min expected
        $this->assertStringContainsString('Weekly Expectations', $html);
        $this->assertStringContainsString('Manage expectations', $html);
    }

    public function test_workout_has_its_own_day_block(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $plan = $this->seedWeek($user, $date, 1);
        $wplan = \App\Models\WorkoutPlan::create(['user_id' => $user->id, 'title' => 'W', 'status' => 'active']);
        $day = \App\Models\WorkoutDay::create(['workout_plan_id' => $wplan->id, 'weekday' => strtolower(today()->format('l')), 'title' => 'Legs', 'type' => 'training']);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Legs', 'workout_day_id' => $day->id, 'date' => $date, 'start_time' => '06:00', 'end_time' => '07:00']);

        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();

        $this->assertStringContainsString('pw-workout', $html);
        $this->assertStringContainsString('Legs', $html);
        $this->assertStringContainsString(route('workouts.days.show', $day), $html);
        // The allocation row itself stays in the board too.
        $this->assertStringContainsString('Task 0', $html);
    }

    public function test_move_and_quick_add_still_work(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $plan = $this->seedWeek($user, $date, 1);
        $item = PlanItem::forUser($user->id)->firstOrFail();

        $target = WeeklyPlan::weekStartFor(today())->addDays(1)->toDateString();
        $this->actingAs($user)->postJson(route('plans.items.move', $item), ['date' => $target, 'period' => 'morning'])
            ->assertOk()->assertJsonPath('moved', true);

        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Task 0', $html);

        $this->actingAs($user)->postJson(route('plans.items.store'), [
            'week_start' => WeeklyPlan::weekStartFor($date)->toDateString(),
            'title' => 'Board quick add',
            'date' => $date,
        ])->assertCreated();
        $this->assertDatabaseHas('plan_items', ['user_id' => $user->id, 'title' => 'Board quick add']);
    }

    public function test_only_own_data_shown(): void
    {
        $mine = $this->user();
        $other = $this->user();
        $this->seedWeek($mine, today()->toDateString());
        $plan = WeeklyPlan::create(['user_id' => $other->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString(), 'status' => WeeklyPlan::STATUS_DRAFT]);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $other->id, 'title' => 'Stranger task 99', 'date' => today()->toDateString()]);

        $html = $this->actingAs($mine)->get(route('plans.week.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Task 0', $html);
        $this->assertStringNotContainsString('Stranger task 99', $html);
    }

    public function test_query_count_is_flat_regardless_of_item_volume(): void
    {
        $user = $this->user();
        app(DayZoneService::class)->ensureDefaults($user);
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        $plan = WeeklyPlan::create(['user_id' => $user->id, 'week_start' => $week, 'status' => WeeklyPlan::STATUS_DRAFT]);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Seed', 'date' => $week]);

        $get = fn () => $this->actingAs($user)->get(route('plans.week.index'))->assertOk();

        DB::enableQueryLog();
        $get();
        $emptyQueries = count(DB::getQueryLog());
        DB::flushQueryLog();

        for ($d = 0; $d < 7; $d++) {
            $date = WeeklyPlan::weekStartFor(today())->addDays($d)->toDateString();
            for ($i = 0; $i < 4; $i++) {
                PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => "Bulk $d-$i", 'date' => $date]);
            }
        }
        DB::flushQueryLog();

        $get();
        $fullQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($emptyQueries, $fullQueries);
        $this->assertLessThanOrEqual(80, $fullQueries);
    }
}
