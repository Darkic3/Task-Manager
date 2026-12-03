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

    public function test_workout_lives_in_its_group_with_done_state(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $plan = $this->seedWeek($user, $date, 1);
        $wplan = \App\Models\WorkoutPlan::create(['user_id' => $user->id, 'title' => 'W', 'status' => 'active']);
        $wday = \App\Models\WorkoutDay::create(['workout_plan_id' => $wplan->id, 'weekday' => strtolower(today()->format('l')), 'title' => 'Legs', 'type' => 'training']);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Legs', 'workout_day_id' => $wday->id, 'date' => $date, 'period' => 'morning', 'start_time' => '06:00', 'end_time' => '07:00']);
        \App\Models\WorkoutSession::create(['user_id' => $user->id, 'workout_plan_id' => $wplan->id, 'workout_day_id' => $wday->id, 'workout_date' => $date, 'status' => 'completed', 'started_at' => "$date 06:05:00", 'ended_at' => "$date 07:00:00", 'duration_seconds' => 3300]);

        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('pl-wstrip', $html);
        $this->assertSame(1, substr_count($html, '>Legs<'), 'workout must appear exactly once (in its group)');
        // ...showing the session-derived done state in place.
        $this->assertStringContainsString('is-done', $html);
        // Morning group header comes before the Legs card, Evening after it.
        $dayPos = strpos($html, 'data-day="' . $date . '"');
        $this->assertNotFalse($dayPos);
        $nextDay = strpos($html, 'data-day="', $dayPos + 10);
        $chunk = substr($html, $dayPos, ($nextDay ?: strlen($html)) - $dayPos);
        $this->assertGreaterThan(strpos($chunk, 'Morning'), strpos($chunk, 'Legs'));
        $this->assertLessThan(strpos($chunk, 'Evening'), strpos($chunk, 'Legs'));
    }

    public function test_single_night_item_does_not_move_its_group(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $plan = $this->seedWeek($user, $date, 0);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Night owl', 'date' => $date, 'period' => 'night']);

        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();

        // Scope to the item's own day column, then assert fixed config order.
        $dayPos = strpos($html, 'data-day="' . $date . '"');
        $this->assertNotFalse($dayPos);
        $nextDay = strpos($html, 'data-day="', $dayPos + 10);
        $chunk = substr($html, $dayPos, ($nextDay ?: strlen($html)) - $dayPos);
        $last = -1;
        foreach (['Morning', 'Noon', 'Afternoon', 'Evening', 'Night', 'Anytime'] as $label) {
            $p = strpos($chunk, $label);
            $this->assertNotFalse($p, "group label $label missing");
            $this->assertGreaterThan($last, $p, "group $label out of fixed order");
            $last = $p;
        }
        $nightLabel = strpos($chunk, 'Night');
        $owl = strpos($chunk, 'Night owl');
        $eveningLabel = strpos($chunk, 'Evening');
        $this->assertGreaterThan($nightLabel, $owl);
        $this->assertGreaterThan($eveningLabel, $owl);
    }

    public function test_timed_cards_show_clock_and_sort_by_time(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $plan = $this->seedWeek($user, $date, 0);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Late workout', 'date' => $date, 'start_time' => '18:00', 'end_time' => '19:00']);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Early run', 'date' => $date, 'start_time' => '06:30', 'end_time' => '07:00']);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'No time note', 'date' => $date]);

        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();

        // Clock times are visible on the cards …
        $this->assertStringContainsString('18:00', $html);
        $this->assertStringContainsString('06:30', $html);
        // … and timed cards order before the untimed one in the same group.
        $this->assertLessThan(strpos($html, 'Late workout'), strpos($html, 'Early run'));
        $this->assertLessThan(strpos($html, 'No time note'), strpos($html, 'Late workout'));
    }

    public function test_board_has_responsive_day_navigation(): void
    {
        $user = $this->user();
        $this->seedWeek($user, today()->toDateString());

        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();

        $this->assertStringContainsString('pw-jump', $html);
        // All seven day columns are anchor targets from the jump nav.
        $this->assertSame(7, substr_count($html, 'id="pw-day-'));
        $this->assertSame(7, substr_count($html, '<a href="#pw-day-'));
        // Week strip cards carry a load badge each; today is highlighted.
        $this->assertSame(7, substr_count($html, '<span class="pw-jump-n"'));
        $this->assertStringContainsString('aria-current="date"', $html);
        // Today loads pre-selected in the week strip.
        $this->assertStringContainsString('is-today is-active', $html);
    }

    public function test_move_and_quick_add_still_work(): void
    {        $user = $this->user();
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
