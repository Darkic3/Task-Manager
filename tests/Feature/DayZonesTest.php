<?php

namespace Tests\Feature;

use App\Models\DayLog;
use App\Models\DayZone;
use App\Models\DayZoneOverride;
use App\Models\PlanItem;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\WorkoutDay;
use App\Models\WorkoutPlan;
use App\Services\DayZoneService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DayZonesTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    private function zone(User $user, array $over = []): DayZone
    {
        return DayZone::create(array_merge([
            'user_id' => $user->id,
            'name' => 'Morning focus',
            'kind' => DayZone::KIND_FOCUS,
            'start_time' => '06:00',
            'end_time' => '12:00',
            'weekdays' => null,
            'sort_order' => 0,
            'is_active' => true,
        ], $over));
    }

    // ── Ownership: 403 for another user ──
    public function test_other_user_cannot_touch_zones(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $zone = $this->zone($owner);

        $this->actingAs($other)->put(route('plans.zones.update', $zone), ['name' => 'Hack'])->assertForbidden();
        $this->actingAs($other)->delete(route('plans.zones.destroy', $zone))->assertForbidden();
        $this->actingAs($other)->post(route('plans.zones.override.store', $zone), ['date' => today()->toDateString()])->assertForbidden();
    }

    public function test_zones_page_seeds_defaults_for_first_visit(): void
    {
        $user = $this->user();
        $this->assertSame(0, DayZone::forUser($user->id)->count());

        $html = $this->actingAs($user)->get(route('plans.zones.index'))->assertOk()->getContent();

        $this->assertSame(5, DayZone::forUser($user->id)->count());
        $this->assertStringContainsString('15:00', $html);

        // Second visit never duplicates.
        $this->actingAs($user)->get(route('plans.zones.index'))->assertOk();
        $this->assertSame(5, DayZone::forUser($user->id)->count());
    }

    // ── ensureDefaults idempotent + maps config periods ──
    public function test_ensure_defaults_is_idempotent(): void
    {
        $user = $this->user();
        $svc = app(DayZoneService::class);

        $first = $svc->ensureDefaults($user);
        $this->assertSame(count(config('routines.periods', [])), $first->count());
        $this->assertSame(['06:00', '12:00', '15:00', '18:00', '21:00'], $first->pluck('start_time')->map(fn ($t) => substr((string) $t, 0, 5))->all());
        $this->assertEqualsCanonicalizing(array_keys(config('routines.periods', [])), $first->pluck('legacy_period')->all());

        $second = $svc->ensureDefaults($user);
        $this->assertSame($first->count(), $second->count());
        $this->assertSame($first->pluck('id')->all(), $second->pluck('id')->all());
    }

    // ── resolveForDate: weekdays + override ──
    public function test_resolve_for_date_respects_weekdays_and_override(): void
    {
        $user = $this->user();
        // Saturday-only zone (0=Saturday) + everyday zone.
        $sat = $this->zone($user, ['name' => 'Sat', 'weekdays' => [0], 'start_time' => '08:00', 'end_time' => '10:00']);
        $all = $this->zone($user, ['name' => 'All', 'start_time' => '10:00', 'end_time' => '11:00', 'sort_order' => 1]);

        $svc = app(DayZoneService::class);
        $saturday = WeeklyPlan::weekStartFor(today()); // Saturday
        $sunday = $saturday->copy()->addDay();

        $satNames = collect($svc->resolveForDate($user, $saturday))->map(fn ($r) => $r['zone']->name);
        $this->assertTrue($satNames->contains('Sat') && $satNames->contains('All'));

        $sunNames = collect($svc->resolveForDate($user, $sunday))->map(fn ($r) => $r['zone']->name);
        $this->assertFalse($sunNames->contains('Sat'));
        $this->assertTrue($sunNames->contains('All'));

        // Override renames + hides.
        DayZoneOverride::create(['user_id' => $user->id, 'day_zone_id' => $all->id, 'date' => $sunday->toDateString(), 'name' => 'Renamed', 'start_time' => '09:00', 'end_time' => '09:30']);
        $rows = $svc->resolveForDate($user, $sunday);
        $row = collect($rows)->firstWhere(fn ($r) => $r['zone']->id === $all->id);
        $this->assertSame('Renamed', $row['name']);
        $this->assertSame('09:00', $row['start_time']);

        DayZoneOverride::where('day_zone_id', $all->id)->update(['is_hidden' => true]);
        $hidden = collect($svc->resolveForDate($user, $sunday))->map(fn ($r) => $r['zone']->id);
        $this->assertFalse($hidden->contains($all->id));
        $this->assertTrue($hidden->contains($sat->id) === false); // Sat not applicable Sunday anyway
    }

    // ── zoneFor: four priorities ──
    public function test_zone_for_priority_order(): void
    {
        $user = $this->user();
        $svc = app(DayZoneService::class);
        $zones = $svc->ensureDefaults($user); // morning 06-12 (legacy morning), noon 12-15 ...
        $resolved = $svc->resolveForDate($user, Carbon::parse('2026-11-30')); // a Sunday; all everyday

        $byLegacy = [];
        foreach ($resolved as $r) {
            $byLegacy[$r['zone']->legacy_period] = $r['zone'];
        }

        $plan = WeeklyPlan::create(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor('2026-11-30')->toDateString(), 'status' => 'draft']);

        // 1) clock match wins even when day_zone_id points elsewhere.
        $item = new PlanItem(['user_id' => $user->id, 'title' => 'x', 'date' => '2026-11-30', 'period' => 'night', 'day_zone_id' => $byLegacy['night']->id, 'start_time' => '06:30']);
        $this->assertSame($byLegacy['morning']->id, $svc->zoneFor($item, $resolved)->id);

        // 2) explicit zone id when no clock.
        $item2 = new PlanItem(['user_id' => $user->id, 'title' => 'x', 'date' => '2026-11-30', 'day_zone_id' => $byLegacy['evening']->id]);
        $this->assertSame($byLegacy['evening']->id, $svc->zoneFor($item2, $resolved)->id);

        // 3) legacy period fallback.
        $item3 = new PlanItem(['user_id' => $user->id, 'title' => 'x', 'date' => '2026-11-30', 'period' => 'noon']);
        $this->assertSame($byLegacy['noon']->id, $svc->zoneFor($item3, $resolved)->id);

        // 4) null when nothing matches.
        $item4 = new PlanItem(['user_id' => $user->id, 'title' => 'x', 'date' => '2026-11-30']);
        $this->assertNull($svc->zoneFor($item4, $resolved));
        $this->assertNull($svc->zoneFor($item4, []));
    }

    // ── PlanItem guard: workout_day path + ownership ──
    public function test_plan_item_guard_accepts_workout_day_and_rejects_foreign(): void
    {
        $user = $this->user();
        $other = $this->user();
        $plan = WeeklyPlan::create(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString(), 'status' => 'draft']);
        $wplan = WorkoutPlan::create(['user_id' => $user->id, 'title' => 'W', 'status' => 'draft']);
        $day = WorkoutDay::create(['workout_plan_id' => $wplan->id, 'weekday' => 'saturday', 'title' => 'Legs', 'type' => 'training']);
        $foreignPlan = WorkoutPlan::create(['user_id' => $other->id, 'title' => 'F', 'status' => 'draft']);
        $foreignDay = WorkoutDay::create(['workout_plan_id' => $foreignPlan->id, 'weekday' => 'saturday', 'title' => 'X', 'type' => 'training']);

        // Workout-only item (no task/title) is accepted.
        $item = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'workout_day_id' => $day->id, 'date' => today()->toDateString()]);
        $this->assertDatabaseHas('plan_items', ['id' => $item->id, 'workout_day_id' => $day->id]);

        // Empty item still rejected.
        $this->expectException(\InvalidArgumentException::class);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'date' => today()->toDateString()]);
    }

    public function test_plan_item_rejects_foreign_workout_day(): void
    {
        $user = $this->user();
        $other = $this->user();
        $plan = WeeklyPlan::create(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString(), 'status' => 'draft']);
        $foreignPlan = WorkoutPlan::create(['user_id' => $other->id, 'title' => 'F', 'status' => 'draft']);
        $foreignDay = WorkoutDay::create(['workout_plan_id' => $foreignPlan->id, 'weekday' => 'saturday', 'title' => 'X', 'type' => 'training']);

        $this->expectException(\InvalidArgumentException::class);
        PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'workout_day_id' => $foreignDay->id, 'date' => today()->toDateString()]);
    }

    // ── goal_class validation ──
    public function test_day_log_goal_class_validation(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson(route('plans.day.daylog'), ['title' => 'Read', 'goal_class' => 'aligned'])
            ->assertCreated();
        $this->assertDatabaseHas('day_logs', ['user_id' => $user->id, 'goal_class' => 'aligned']);

        $this->actingAs($user)->postJson(route('plans.day.daylog'), ['title' => 'Read', 'goal_class' => 'bogus'])
            ->assertStatus(422);
    }

    // ── Legacy period behavior unchanged ──
    public function test_plan_item_period_still_works(): void
    {
        $user = $this->user();
        $plan = WeeklyPlan::create(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString(), 'status' => 'draft']);

        $this->actingAs($user)->postJson(route('plans.items.store'), [
            'week_start' => $plan->week_start->toDateString(),
            'title' => 'Legacy row',
            'date' => $plan->week_start->toDateString(),
            'period' => 'morning',
        ])->assertCreated();

        $this->assertDatabaseHas('plan_items', ['user_id' => $user->id, 'period' => 'morning', 'start_time' => null]);
    }

    public function test_zone_end_must_be_after_start(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post(route('plans.zones.store'), [
            'name' => 'Bad', 'kind' => 'focus', 'start_time' => '12:00', 'end_time' => '12:00',
        ])->assertSessionHasErrors('end_time');
    }
}
