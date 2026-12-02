<?php

namespace Tests\Feature;

use App\Models\DayZone;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DayItemMoveTest extends TestCase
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

    private function zones(User $user): array
    {
        $morning = DayZone::create(['user_id' => $user->id, 'name' => 'Morning', 'kind' => 'focus', 'start_time' => '06:00', 'end_time' => '12:00', 'legacy_period' => 'morning', 'sort_order' => 0, 'is_active' => true]);
        $evening = DayZone::create(['user_id' => $user->id, 'name' => 'Evening', 'kind' => 'focus', 'start_time' => '18:00', 'end_time' => '21:00', 'legacy_period' => 'evening', 'sort_order' => 1, 'is_active' => true]);

        return [$morning, $evening];
    }

    private function item(User $user, WeeklyPlan $plan, array $over = []): PlanItem
    {
        return PlanItem::create(array_merge([
            'weekly_plan_id' => $plan->id,
            'user_id' => $user->id,
            'title' => 'Move me',
            'date' => $plan->week_start->toDateString(),
        ], $over));
    }

    // ── Move with zone + time ──
    public function test_move_to_zone_sets_times_history(): void
    {
        $user = $this->user();
        [$morning] = $this->zones($user);
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        $item = $this->item($user, $plan, ['date' => $date]);

        $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $date,
            'to_zone_id' => $morning->id,
            'to_start_time' => '08:00',
            'to_end_time' => '09:00',
        ])->assertOk()->assertJsonPath('moved', true);

        $item->refresh();
        $this->assertSame($morning->id, $item->day_zone_id);
        $this->assertSame('08:00', substr((string) $item->start_time, 0, 5));
        $this->assertSame('morning', $item->period);

        $move = PlanMove::where('plan_item_id', $item->id)->firstOrFail();
        $this->assertSame('08:00', substr((string) $move->to_time, 0, 5));
        $this->assertSame($morning->id, (int) $move->to_zone_id);
        $this->assertNull($move->from_zone_id);

        $history = $this->actingAs($user)->getJson(route('plans.items.history', $item))->assertOk()->json();
        $this->assertSame('08:00', $history['moves'][0]['to_time']);
        $this->assertSame('Morning', $history['moves'][0]['to_zone']['name']);
    }

    public function test_noop_move_with_same_zone_and_times_writes_no_history(): void
    {
        $user = $this->user();
        [$morning] = $this->zones($user);
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        $item = $this->item($user, $plan, ['date' => $date, 'day_zone_id' => $morning->id, 'period' => 'morning', 'start_time' => '08:00', 'end_time' => '09:00']);

        $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $date,
            'to_zone_id' => $morning->id,
            'to_start_time' => '08:00',
            'to_end_time' => '09:00',
        ])->assertOk()->assertJsonPath('moved', false);

        $this->assertSame(0, PlanMove::where('plan_item_id', $item->id)->count());
    }

    public function test_entering_new_zone_autofits_times_preserving_duration(): void
    {
        $user = $this->user();
        [$morning, $evening] = $this->zones($user);
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        $item = $this->item($user, $plan, ['date' => $date, 'day_zone_id' => $morning->id, 'period' => 'morning', 'start_time' => '06:30', 'end_time' => '07:00']);

        $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $date,
            'to_zone_id' => $evening->id,
        ])->assertOk()->assertJsonPath('moved', true);

        $item->refresh();
        $this->assertSame('18:00', substr((string) $item->start_time, 0, 5));
        $this->assertSame('18:30', substr((string) $item->end_time, 0, 5));
        $this->assertSame($evening->id, $item->day_zone_id);
        $this->assertSame('evening', $item->period);
    }

    public function test_entering_new_zone_clears_only_unfittable_duration(): void
    {
        $user = $this->user();
        [$morning, $evening] = $this->zones($user);
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        // 4h duration cannot fit the 3h evening band → clock cleared for manual set.
        $item = $this->item($user, $plan, ['date' => $date, 'day_zone_id' => $morning->id, 'period' => 'morning', 'start_time' => '06:00', 'end_time' => '10:00']);

        $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $date,
            'to_zone_id' => $evening->id,
        ])->assertOk()->assertJsonPath('moved', true);

        $item->refresh();
        $this->assertNull($item->start_time);
        $this->assertNull($item->end_time);
        $this->assertSame($evening->id, $item->day_zone_id);
    }

    public function test_week_board_period_drop_mirrors_matching_zone(): void
    {
        $user = $this->user();
        [$morning, $evening] = $this->zones($user);
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        $item = $this->item($user, $plan, ['date' => $date, 'day_zone_id' => $morning->id, 'period' => 'morning', 'start_time' => '06:30', 'end_time' => '07:00']);

        // Week drops carry only a period (no to_zone_id).
        $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $date,
            'period' => 'evening',
        ])->assertOk()->assertJsonPath('moved', true);

        $item->refresh();
        $this->assertSame($evening->id, $item->day_zone_id);
        $this->assertSame('evening', $item->period);
        $this->assertSame('18:00', substr((string) $item->start_time, 0, 5));
        $this->assertSame('18:30', substr((string) $item->end_time, 0, 5));
    }

    public function test_end_derived_from_expected_minutes_and_midnight_rejected(): void
    {
        $user = $this->user();
        $this->zones($user);
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        $item = $this->item($user, $plan, ['date' => $date, 'expected_minutes' => 90]);

        $this->actingAs($user)->postJson(route('plans.items.move', $item), [
            'date' => $date,
            'to_start_time' => '09:00',
        ])->assertOk()->assertJsonPath('moved', true);
        $this->assertSame('10:30', substr((string) $item->fresh()->end_time, 0, 5));

        $late = $this->item($user, $plan, ['date' => $date, 'expected_minutes' => 60]);
        $this->actingAs($user)->postJson(route('plans.items.move', $late), [
            'date' => $date,
            'to_start_time' => '23:30',
        ])->assertStatus(422);
    }

    public function test_move_validates_zone_and_times(): void
    {
        $user = $this->user();
        $other = $this->user();
        $foreign = DayZone::create(['user_id' => $other->id, 'name' => 'F', 'kind' => 'focus', 'start_time' => '08:00', 'end_time' => '09:00', 'sort_order' => 0, 'is_active' => true]);
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        $item = $this->item($user, $plan, ['date' => $date]);

        $this->actingAs($user)->postJson(route('plans.items.move', $item), ['date' => $date, 'to_zone_id' => $foreign->id])->assertStatus(422);
        $this->actingAs($user)->postJson(route('plans.items.move', $item), ['date' => $date, 'to_start_time' => '10:00', 'to_end_time' => '09:00'])->assertStatus(422);
        $this->actingAs($other)->postJson(route('plans.items.move', $item), ['date' => $date])->assertForbidden();
    }

    public function test_cross_week_move_rehomes_plan(): void
    {
        $user = $this->user();
        $this->zones($user);
        $saturday = WeeklyPlan::weekStartFor(today())->toDateString();
        $nextSaturday = WeeklyPlan::weekStartFor(today()->addDays(7))->toDateString();
        $plan = $this->plan($user, $saturday);
        $item = $this->item($user, $plan, ['date' => $saturday]);

        $this->actingAs($user)->postJson(route('plans.items.move', $item), ['date' => $nextSaturday])
            ->assertOk()->assertJsonPath('moved', true)->assertJsonPath('cross_week', true);

        $this->assertSame($nextSaturday, $item->fresh()->date->toDateString());
        $this->assertSame($nextSaturday, $item->fresh()->plan->week_start->toDateString());
    }

    // ── Reorder within a zone ──
    public function test_reorder_within_zone_allows_mixed_periods(): void
    {
        $user = $this->user();
        [$morning] = $this->zones($user);
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        $a = $this->item($user, $plan, ['date' => $date, 'day_zone_id' => $morning->id, 'period' => 'morning']);
        $b = $this->item($user, $plan, ['date' => $date, 'day_zone_id' => $morning->id, 'period' => 'noon']);

        $this->actingAs($user)->postJson(route('plans.items.reorder'), ['items' => [
            ['id' => $b->id, 'sort_order' => 0],
            ['id' => $a->id, 'sort_order' => 1],
        ]])->assertOk()->assertJsonPath('updated', 2);

        $this->assertSame(0, PlanMove::count());
    }

    public function test_reorder_across_dates_rejected(): void
    {
        $user = $this->user();
        $date = today()->toDateString();
        $plan = $this->plan($user, $date);
        $a = $this->item($user, $plan, ['date' => $date]);
        $b = $this->item($user, $plan, ['date' => WeeklyPlan::weekStartFor(today())->addDays(1)->toDateString()]);

        $this->actingAs($user)->postJson(route('plans.items.reorder'), ['items' => [
            ['id' => $a->id, 'sort_order' => 0],
            ['id' => $b->id, 'sort_order' => 1],
        ]])->assertStatus(422);
    }

    // ── Pull-forward ──
    public function test_pull_forward_brings_future_item_to_today(): void
    {
        $user = $this->user();
        [$morning] = $this->zones($user);
        $tomorrow = today()->addDay()->toDateString();
        $plan = $this->plan($user, $tomorrow);
        $item = $this->item($user, $plan, ['date' => $tomorrow]);

        $this->actingAs($user)->postJson(route('plans.items.pull-forward', $item), ['to_zone_id' => $morning->id])
            ->assertOk()->assertJsonPath('date', today()->toDateString());

        $item->refresh();
        $this->assertSame(today()->toDateString(), $item->date->toDateString());
        $this->assertSame($morning->id, $item->day_zone_id);
        $this->assertSame('pending', $item->decision_status);
        $move = PlanMove::where('plan_item_id', $item->id)->firstOrFail();
        $this->assertSame('pull_forward', $move->reason);
        $this->assertSame(PlanMove::TYPE_MOVE, $move->move_type);
    }

    public function test_pull_forward_rejects_today_and_decided(): void
    {
        $user = $this->user();
        $plan = $this->plan($user, today()->toDateString());
        $todayItem = $this->item($user, $plan, ['date' => today()->toDateString()]);
        $decided = $this->item($user, $plan, ['date' => today()->addDay()->toDateString(), 'decision_status' => 'backlog']);

        $this->actingAs($user)->postJson(route('plans.items.pull-forward', $todayItem))->assertStatus(422);
        $this->actingAs($user)->postJson(route('plans.items.pull-forward', $decided))->assertStatus(422);
    }

    // ── Carry ──
    public function test_carry_moves_to_tomorrow_with_history(): void
    {
        $user = $this->user();
        $plan = $this->plan($user, today()->toDateString());
        $item = $this->item($user, $plan, ['date' => today()->toDateString()]);

        $this->actingAs($user)->postJson(route('plans.items.carry', $item))
            ->assertOk()->assertJsonPath('date', today()->addDay()->toDateString());

        $item->refresh();
        $this->assertSame('carried', $item->decision_status);
        $move = PlanMove::where('plan_item_id', $item->id)->firstOrFail();
        $this->assertSame(PlanMove::TYPE_CARRY, $move->move_type);
        $this->assertSame('carry', $move->reason);
    }

    public function test_carry_rejects_decided_and_foreign(): void
    {
        $user = $this->user();
        $other = $this->user();
        $plan = $this->plan($user, today()->toDateString());
        $decided = $this->item($user, $plan, ['date' => today()->toDateString(), 'decision_status' => 'backlog']);
        $mine = $this->item($user, $plan, ['date' => today()->toDateString()]);

        $this->actingAs($user)->postJson(route('plans.items.carry', $decided))->assertStatus(422);
        $this->actingAs($other)->postJson(route('plans.items.carry', $mine))->assertForbidden();
    }
}
