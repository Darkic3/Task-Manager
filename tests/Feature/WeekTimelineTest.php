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
        app(DayZoneService::class)->ensureDefaults($user);
        $plan = WeeklyPlan::create(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor($date)->toDateString(), 'status' => WeeklyPlan::STATUS_DRAFT]);
        $zones = DayZone::forUser($user->id)->orderBy('sort_order')->get();
        for ($i = 0; $i < $count; $i++) {
            PlanItem::create([
                'weekly_plan_id' => $plan->id, 'user_id' => $user->id,
                'title' => "Task $i", 'date' => $date,
                'day_zone_id' => $zones[$i % $zones->count()]->id,
                'expected_minutes' => 30,
            ]);
        }

        return $plan;
    }

    public function test_week_renders_zone_grid_and_summary(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $this->seedWeek($user, $date);

        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Weekly Planning', $html);
        $this->assertStringContainsString('Task 0', $html);
        $this->assertStringContainsString('1:00', $html); // 2×30min planned
        $this->assertStringContainsString('Weekly Expectations', $html);
        $this->assertStringContainsString('Manage expectations', $html);
    }

    public function test_hidden_zone_cell_is_dimmed_and_locked(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $this->seedWeek($user, $date);
        // Saturday-only zone: hidden on every other weekday.
        $sat = DayZone::create(['user_id' => $user->id, 'name' => 'Sat only', 'kind' => 'focus', 'start_time' => '08:00', 'end_time' => '09:00', 'weekdays' => [0], 'sort_order' => 99, 'is_active' => true]);

        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Sat only', $html);
        $this->assertStringContainsString('data-cell-locked', $html);
    }

    public function test_move_and_quick_add_through_week_cells(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $plan = $this->seedWeek($user, $date, 1);
        $item = PlanItem::forUser($user->id)->firstOrFail();
        $zones = DayZone::forUser($user->id)->orderBy('sort_order')->get();
        $other = $zones[1];

        $target = WeeklyPlan::weekStartFor(today())->addDays(1)->toDateString();
        $this->actingAs($user)->postJson(route('plans.items.move', $item), ['date' => $target, 'to_zone_id' => $other->id])
            ->assertOk()->assertJsonPath('moved', true);

        $html = $this->actingAs($user)->get(route('plans.week.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Task 0', $html);

        $this->actingAs($user)->postJson(route('plans.items.store'), [
            'week_start' => WeeklyPlan::weekStartFor($date)->toDateString(),
            'title' => 'Cell quick add',
            'date' => $date,
            'day_zone_id' => $zones[0]->id,
        ])->assertCreated();
        $this->assertDatabaseHas('plan_items', ['user_id' => $user->id, 'title' => 'Cell quick add', 'day_zone_id' => $zones[0]->id]);
    }

    public function test_only_own_data_shown(): void
    {
        $mine = $this->user();
        $other = $this->user();
        $this->seedWeek($mine, today()->toDateString());
        $this->seedWeek($other, today()->toDateString());
        DayZone::create(['user_id' => $other->id, 'name' => 'StrangerZone42', 'kind' => 'focus', 'start_time' => '08:00', 'end_time' => '09:00', 'sort_order' => 0, 'is_active' => true]);

        $html = $this->actingAs($mine)->get(route('plans.week.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Task 0', $html);
        $this->assertStringNotContainsString('StrangerZone42', $html);
    }

    public function test_query_count_is_flat_regardless_of_item_volume(): void
    {
        $user = $this->user();
        app(DayZoneService::class)->ensureDefaults($user);
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        // Same plan in both runs: only the item volume differs.
        $plan = WeeklyPlan::create(['user_id' => $user->id, 'week_start' => $week, 'status' => WeeklyPlan::STATUS_DRAFT]);
        $zone = DayZone::forUser($user->id)->first();

        $get = fn () => $this->actingAs($user)->get(route('plans.week.index'))->assertOk();

        // One item present in both runs: compares 1 vs 29 items, so the only
        // variable is volume (Laravel skips eager loads on empty sets,
        // which would otherwise pollute the comparison).
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Seed', 'date' => WeeklyPlan::weekStartFor(today())->toDateString(), 'day_zone_id' => $zone->id]);

        DB::enableQueryLog();
        $get();
        $emptyQueries = count(DB::getQueryLog());
        DB::flushQueryLog();

        for ($d = 0; $d < 7; $d++) {
            $date = WeeklyPlan::weekStartFor(today())->addDays($d)->toDateString();
            for ($i = 0; $i < 4; $i++) {
                PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => "Bulk $d-$i", 'date' => $date, 'day_zone_id' => $zone->id, 'expected_minutes' => 15]);
            }
        }
        DB::flushQueryLog();

        $get();
        $fullQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($emptyQueries, $fullQueries);
        $this->assertLessThanOrEqual(60, $fullQueries);
    }
}
