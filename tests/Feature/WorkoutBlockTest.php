<?php

namespace Tests\Feature;

use App\Models\DayLog;
use App\Models\DayZone;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\WorkoutDay;
use App\Models\WorkoutExerciseLog;
use App\Models\WorkoutPlan;
use App\Models\WorkoutSession;
use App\Models\WorkoutSetLog;
use App\Services\DayTimelineService;
use App\Services\DayZoneService;
use App\Services\WorkoutBlockService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkoutBlockTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    private function todayWeekday(): string
    {
        return strtolower(today()->format('l'));
    }

    private function activePlan(User $user, array $over = []): WorkoutPlan
    {
        return WorkoutPlan::create(array_merge([
            'user_id' => $user->id, 'title' => 'Strength', 'status' => 'active',
            'default_start_time' => '06:00', 'default_end_time' => '07:00',
        ], $over));
    }

    private function day(WorkoutPlan $plan, string $weekday, string $title = 'Legs'): WorkoutDay
    {
        return WorkoutDay::create(['workout_plan_id' => $plan->id, 'weekday' => $weekday, 'title' => $title, 'type' => 'training']);
    }

    private function blocks(User $user, string $date): \Illuminate\Support\Collection
    {
        return PlanItem::forUser($user->id)->whereDate('date', $date)->whereNotNull('workout_day_id')->get();
    }

    private function blockRow(User $user, Carbon $day, int $blockId): ?array
    {
        $timeline = app(DayTimelineService::class)->day($user, $day);
        $all = array_merge(...array_merge(array_map(fn ($z) => $z['rows'], $timeline['zones']), [$timeline['unzoned']]));

        foreach ($all as $row) {
            if ($row['key'] === "plan:{$blockId}") {
                return $row;
            }
        }

        return null;
    }

    // ── Generation ──
    public function test_blocks_generated_for_today_with_snapshot_and_zone(): void
    {
        $user = $this->user();
        app(DayZoneService::class)->ensureDefaults($user);
        $plan = $this->activePlan($user);
        $this->day($plan, $this->todayWeekday());

        $created = app(WorkoutBlockService::class)->ensureBlocks($user, today(), today()->addDays(6));

        $this->assertSame(1, $created);
        $block = $this->blocks($user, today()->toDateString())->firstOrFail();
        $this->assertSame('Legs', $block->title);
        $this->assertSame('06:00', substr((string) $block->start_time, 0, 5));
        $this->assertSame('07:00', substr((string) $block->end_time, 0, 5));
        $this->assertSame(60, (int) $block->expected_minutes);
        $this->assertNotNull($block->day_zone_id);
        $this->assertSame('pending', $block->decision_status);
        // 06:00 lands in the morning band; the period mirrors it so the
        // week board groups the block in its time band from day one.
        $this->assertSame('morning', $block->period);
    }

    public function test_generation_is_idempotent_and_skips_past_and_draft(): void
    {
        $user = $this->user();
        $plan = $this->activePlan($user);
        $this->day($plan, $this->todayWeekday());
        $draft = $this->activePlan($user, ['title' => 'Draft', 'status' => 'draft']);
        $this->day($draft, $this->todayWeekday());

        $svc = app(WorkoutBlockService::class);
        $this->assertSame(1, $svc->ensureBlocks($user, today(), today()->addDays(6)));
        $this->assertSame(0, $svc->ensureBlocks($user, today(), today()->addDays(6)));
        $this->assertCount(1, $this->blocks($user, today()->toDateString()));

        // Past range generates nothing.
        $this->assertSame(0, $svc->ensureBlocks($user, today()->subDays(6), today()->subDay()));
        $this->assertSame(0, PlanItem::forUser($user->id)->whereDate('date', today()->subDay()->toDateString())->whereNotNull('workout_day_id')->count());
    }

    public function test_only_matching_weekday_generates(): void
    {
        $user = $this->user();
        $plan = $this->activePlan($user);
        $other = strtolower(today()->addDay()->format('l'));
        $other = $other === $this->todayWeekday() ? strtolower(today()->addDays(2)->format('l')) : $other;
        $this->day($plan, $other);

        $this->assertSame(0, app(WorkoutBlockService::class)->ensureBlocks($user, today(), today()));
        $this->assertCount(0, $this->blocks($user, today()->toDateString()));
    }

    public function test_day_view_triggers_generation(): void
    {
        $user = $this->user();
        $plan = $this->activePlan($user);
        $this->day($plan, $this->todayWeekday());

        // P4: block generation now triggers from the tlx fragment payload.
        $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => today()->toDateString()]))->assertOk();
        $this->assertCount(1, $this->blocks($user, today()->toDateString()));
    }

    public function test_legacy_title_only_shadow_is_healed_not_duplicated(): void
    {
        $user = $this->user();
        $plan = $this->activePlan($user);
        $day = $this->day($plan, $this->todayWeekday(), 'Shadow Legs');
        $week = WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );
        // Row created before the workout_day_id column existed.
        $legacy = PlanItem::create([
            'weekly_plan_id' => $week->id, 'user_id' => $user->id,
            'title' => 'Shadow Legs', 'date' => today()->toDateString(), 'sort_order' => 0,
        ]);
        $this->assertNull($legacy->fresh()->workout_day_id);

        $svc = app(WorkoutBlockService::class);
        $this->assertSame(0, $svc->ensureBlocks($user, today(), today()));
        $this->assertSame(0, $svc->ensureBlocks($user, today(), today()->addDays(6)));

        $all = PlanItem::forUser($user->id)->whereDate('date', today()->toDateString())->get();
        $this->assertCount(1, $all);
        $this->assertSame($day->id, $all->first()->workout_day_id);
        $this->assertSame($legacy->id, $all->first()->id);
    }

    public function test_backfill_assigns_clock_zone_to_zoneless_timed_rows(): void
    {
        $user = $this->user();
        app(DayZoneService::class)->ensureDefaults($user);
        $week = WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );
        $row = PlanItem::create([
            'weekly_plan_id' => $week->id, 'user_id' => $user->id,
            'title' => 'Evening lift', 'date' => today()->toDateString(),
            'start_time' => '16:00', 'end_time' => '18:00', 'sort_order' => 0,
        ]);

        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today());

        $row->refresh();
        $afternoon = DayZone::forUser($user->id)->where('legacy_period', 'afternoon')->firstOrFail();
        $this->assertSame($afternoon->id, $row->day_zone_id);
        $this->assertSame('afternoon', $row->period);
    }

    public function test_backfill_fills_period_for_zoned_but_ungrouped_rows(): void
    {
        $user = $this->user();
        app(DayZoneService::class)->ensureDefaults($user);
        $afternoon = DayZone::forUser($user->id)->where('legacy_period', 'afternoon')->firstOrFail();
        $week = WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );
        $row = PlanItem::create([
            'weekly_plan_id' => $week->id, 'user_id' => $user->id,
            'title' => 'Afternoon lift', 'date' => today()->toDateString(),
            'start_time' => '16:00', 'end_time' => '18:00',
            'day_zone_id' => $afternoon->id, 'period' => null, 'sort_order' => 0,
        ]);

        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today());

        $this->assertSame('afternoon', $row->fresh()->period);
        $this->assertSame($afternoon->id, $row->fresh()->day_zone_id);
    }

    public function test_manual_zone_survives_regeneration(): void
    {
        $user = $this->user();
        app(DayZoneService::class)->ensureDefaults($user);
        $plan = $this->activePlan($user);
        $this->day($plan, $this->todayWeekday());
        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today());
        $block = $this->blocks($user, today()->toDateString())->firstOrFail();
        $noon = DayZone::forUser($user->id)->where('legacy_period', 'noon')->firstOrFail();

        // User moves this week's workout to the noon band (per-day exception).
        $this->actingAs($user)->postJson(route('plans.items.move', $block), [
            'date' => today()->toDateString(),
            'to_zone_id' => $noon->id,
        ])->assertOk()->assertJsonPath('moved', true);

        // Regeneration must not revert the manual placement.
        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today()->addDays(6));
        $block->refresh();
        $this->assertSame($noon->id, $block->day_zone_id);
        $this->assertCount(1, $this->blocks($user, today()->toDateString()));
    }

    public function test_legacy_shadow_beside_real_block_is_deduped(): void
    {        $user = $this->user();
        $plan = $this->activePlan($user);
        $day = $this->day($plan, $this->todayWeekday(), 'Shadow Legs');
        $svc = app(WorkoutBlockService::class);
        $svc->ensureBlocks($user, today(), today());
        $real = $this->blocks($user, today()->toDateString())->firstOrFail();

        $week = WeeklyPlan::where('user_id', $user->id)
            ->whereDate('week_start', WeeklyPlan::weekStartFor(today())->toDateString())->firstOrFail();
        $shadow = PlanItem::create([
            'weekly_plan_id' => $week->id, 'user_id' => $user->id,
            'title' => 'Shadow Legs', 'date' => today()->toDateString(), 'sort_order' => 99,
        ]);
        $move = $shadow->moves()->create([
            'from_date' => today()->toDateString(), 'to_date' => today()->toDateString(),
            'move_type' => PlanMove::TYPE_MOVE,
        ]);

        $svc->ensureBlocks($user, today(), today());

        $all = PlanItem::forUser($user->id)->whereDate('date', today()->toDateString())->get();
        $this->assertCount(1, $all);
        $this->assertSame($real->id, $all->first()->id);
        $this->assertSame($real->id, $move->fresh()->plan_item_id);
    }

    // ── Delete → cancel, no regen ──
    public function test_deleting_block_cancels_instead_and_never_regenerates(): void
    {
        $user = $this->user();
        $plan = $this->activePlan($user);
        $this->day($plan, $this->todayWeekday());
        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today());
        $block = $this->blocks($user, today()->toDateString())->firstOrFail();

        $this->actingAs($user)->deleteJson(route('plans.items.destroy', $block))->assertOk()->assertJsonPath('cancelled', true);

        $this->assertSame('cancelled', $block->fresh()->decision_status);
        $this->assertTrue(PlanMove::where('plan_item_id', $block->id)->where('move_type', PlanMove::TYPE_CANCEL)->exists());

        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today()->addDays(6));
        $this->assertCount(1, $this->blocks($user, today()->toDateString()));
        $this->assertSame('cancelled', $block->fresh()->decision_status);
    }

    // ── Cleanup ──
    public function test_orphan_future_blocks_are_cleaned_only_without_actuals(): void
    {
        $user = $this->user();
        $plan = $this->activePlan($user);
        $day = $this->day($plan, strtolower(today()->addDay()->format('l')));
        $svc = app(WorkoutBlockService::class);
        $svc->ensureBlocks($user, today(), today()->addDays(6));
        $tomorrow = today()->addDay()->toDateString();
        $this->assertCount(1, $this->blocks($user, $tomorrow));

        // With a session recorded, deactivation must not delete the block.
        WorkoutSession::create(['user_id' => $user->id, 'workout_plan_id' => $plan->id, 'workout_day_id' => $day->id, 'workout_date' => $tomorrow, 'status' => 'completed', 'started_at' => "$tomorrow 06:05:00", 'ended_at' => "$tomorrow 07:00:00", 'duration_seconds' => 3300]);
        $plan->update(['status' => 'draft']);
        $svc->ensureBlocks($user, today(), today()->addDays(6));
        $this->assertCount(1, $this->blocks($user, $tomorrow));

        // Without any actuals the orphan is removed.
        WorkoutSession::query()->delete();
        $svc->ensureBlocks($user, today(), today()->addDays(6));
        $this->assertCount(0, $this->blocks($user, $tomorrow));
    }

    // ── Derived state ──
    public function test_block_state_derives_from_session(): void
    {
        $user = $this->user();
        $plan = $this->activePlan($user);
        $day = $this->day($plan, $this->todayWeekday());
        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today());
        $date = today()->toDateString();

        $session = WorkoutSession::create(['user_id' => $user->id, 'workout_plan_id' => $plan->id, 'workout_day_id' => $day->id, 'workout_date' => $date, 'status' => 'in_progress', 'started_at' => Carbon::now()->subHour()->toDateTimeString()]);
        $row = $this->blockRow($user, today(), $this->blocks($user, $date)->first()->id);
        $this->assertSame('in_progress', $row['state']);
        $this->assertSame($session->id, $row['ids']['session_id']);
        $this->assertGreaterThanOrEqual(59, $row['actual_minutes']);

        $session->update(['status' => 'completed', 'ended_at' => Carbon::now()->toDateTimeString(), 'duration_seconds' => 3600]);
        $row = $this->blockRow($user, today(), $this->blocks($user, $date)->first()->id);
        $this->assertSame('completed', $row['state']);
        $this->assertSame(60, $row['actual_minutes']);

        $session->update(['status' => 'skipped']);
        $row = $this->blockRow($user, today(), $this->blocks($user, $date)->first()->id);
        $this->assertSame('cancelled', $row['state']);
    }

    public function test_paused_time_is_excluded_from_actuals(): void
    {
        $user = $this->user();
        $plan = $this->activePlan($user);
        $day = $this->day($plan, $this->todayWeekday());
        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today());
        $date = today()->toDateString();
        WorkoutSession::create(['user_id' => $user->id, 'workout_plan_id' => $plan->id, 'workout_day_id' => $day->id, 'workout_date' => $date, 'status' => 'in_progress', 'started_at' => Carbon::now()->subHour()->toDateTimeString(), 'paused_seconds' => 600]);

        $row = $this->blockRow($user, today(), $this->blocks($user, $date)->first()->id);
        $this->assertSame(50, $row['actual_minutes']);
    }

    public function test_ghost_when_session_runs_outside_slot(): void
    {
        $user = $this->user();
        $plan = $this->activePlan($user);
        $day = $this->day($plan, $this->todayWeekday());
        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today());
        $date = today()->toDateString();
        WorkoutSession::create(['user_id' => $user->id, 'workout_plan_id' => $plan->id, 'workout_day_id' => $day->id, 'workout_date' => $date, 'status' => 'completed', 'started_at' => "$date 18:00:00", 'ended_at' => "$date 19:00:00", 'duration_seconds' => 3600]);

        $row = $this->blockRow($user, today(), $this->blocks($user, $date)->first()->id);
        $this->assertTrue($row['is_ghost']);
        $this->assertSame('18:00', $row['actual_start']);
        $this->assertSame('06:00', $row['start']);
    }

    public function test_set_summary_counts_exercises_and_sets(): void
    {
        $user = $this->user();
        $plan = $this->activePlan($user);
        $day = $this->day($plan, $this->todayWeekday());
        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today());
        $date = today()->toDateString();
        $session = WorkoutSession::create(['user_id' => $user->id, 'workout_plan_id' => $plan->id, 'workout_day_id' => $day->id, 'workout_date' => $date, 'status' => 'completed', 'started_at' => "$date 06:05:00", 'ended_at' => "$date 07:00:00", 'duration_seconds' => 3300]);
        $log = WorkoutExerciseLog::create(['workout_session_id' => $session->id, 'exercise_name' => 'Squat', 'completed' => true]);
        WorkoutSetLog::create(['workout_exercise_log_id' => $log->id, 'set_number' => 1]);
        WorkoutSetLog::create(['workout_exercise_log_id' => $log->id, 'set_number' => 2]);

        $row = $this->blockRow($user, today(), $this->blocks($user, $date)->first()->id);
        $this->assertSame(1, $row['workout']['exercises']);
        $this->assertSame(2, $row['workout']['sets']);
    }

    // ── Ownership ──
    public function test_stranger_cannot_delete_block(): void
    {
        $user = $this->user();
        $other = $this->user();
        $plan = $this->activePlan($user);
        $this->day($plan, $this->todayWeekday());
        app(WorkoutBlockService::class)->ensureBlocks($user, today(), today());
        $block = $this->blocks($user, today()->toDateString())->firstOrFail();

        $this->actingAs($other)->deleteJson(route('plans.items.destroy', $block))->assertForbidden();
        $this->assertSame('pending', $block->fresh()->decision_status);
    }

    // ── Weekday convention consistency ──
    public function test_weekday_conventions_match(): void
    {
        $this->assertSame(\Carbon\Carbon::SATURDAY, WeeklyPlan::WEEK_START_DAY);
        $this->assertSame('saturday', WorkoutPlan::WEEKDAYS[0]);
        $this->assertSame(strtolower(today()->format('l')), strtolower(Carbon::parse(today()->toDateString())->format('l')));
    }
}
