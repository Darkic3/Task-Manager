<?php

namespace Tests\Feature;

use App\Models\DayLog;
use App\Models\DayZone;
use App\Models\PlanItem;
use App\Models\Routine;
use App\Models\RoutineCompletion;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\WorkoutDay;
use App\Models\WorkoutPlan;
use App\Models\WorkoutSession;
use App\Services\DayTimelineService;
use App\Services\DayZoneService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DayTimelineTest extends TestCase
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

    private function svc(): DayTimelineService
    {
        return app(DayTimelineService::class);
    }

    private function seedZones(User $user): void
    {
        app(DayZoneService::class)->ensureDefaults($user);
    }

    private function rowByKey(array $day, string $key): ?array
    {
        $all = array_merge(...array_merge(array_map(fn ($z) => $z['rows'], $day['zones']), [$day['unzoned']]));
        foreach ($all as $row) {
            if ($row['key'] === $key) {
                return $row;
            }
        }

        return null;
    }

    private function allKeys(array $day): \Illuminate\Support\Collection
    {
        return collect(array_merge(...array_merge(array_map(fn ($z) => $z['rows'], $day['zones']), [$day['unzoned']])))->pluck('key');
    }

    // ── Ownership ──
    public function test_other_users_data_is_excluded(): void
    {
        $mine = $this->user();
        $other = $this->user();
        $this->seedZones($mine);
        $this->seedZones($other);
        $date = '2026-11-30';

        $plan = $this->plan($other, $date);
        $item = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $other->id, 'title' => 'Secret', 'date' => $date]);
        TimeEntry::create(['user_id' => $other->id, 'started_at' => "$date 09:00:00", 'ended_at' => "$date 10:00:00", 'duration_seconds' => 3600, 'status' => 'stopped']);

        $day = $this->svc()->day($mine, Carbon::parse($date));
        $keys = $this->allKeys($day);
        $this->assertFalse($keys->contains("plan:{$item->id}"));
        $this->assertSame(0, $day['summary']['planned_minutes'] + $day['summary']['unplanned_minutes']);
    }

    // ── Dedupe: linked entry/log counted once ──
    public function test_linked_actuals_are_not_double_counted(): void
    {
        $user = $this->user();
        $this->seedZones($user);
        $date = '2026-11-30';
        $plan = $this->plan($user, $date);
        $item = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'Study', 'date' => $date, 'expected_minutes' => 60]);

        $entry = TimeEntry::create(['user_id' => $user->id, 'plan_item_id' => $item->id, 'started_at' => "$date 09:00:00", 'ended_at' => "$date 10:00:00", 'duration_seconds' => 3600, 'status' => 'stopped', 'pages_read' => 5]);
        // Linked to BOTH the item and the entry: duration must come from the entry only.
        DayLog::create(['user_id' => $user->id, 'date' => $date, 'kind' => 'activity', 'title' => 'Study', 'duration_seconds' => 3600, 'plan_item_id' => $item->id, 'time_entry_id' => $entry->id, 'goal_class' => 'aligned']);
        DayLog::create(['user_id' => $user->id, 'date' => $date, 'kind' => 'activity', 'title' => 'Study notes', 'duration_seconds' => 1800, 'plan_item_id' => $item->id, 'goal_class' => 'neutral']);

        $day = $this->svc()->day($user, Carbon::parse($date));
        $row = $this->rowByKey($day, "plan:{$item->id}");
        $this->assertNotNull($row);
        // 60 (entry) + 30 (free log); the anchored log adds 0 minutes but keeps goal_class.
        $this->assertSame(90, $row['actual_minutes']);
        $this->assertSame(5.0, $row['pages']);
        $this->assertSame('aligned', $row['goal_class']);

        $keys = $this->allKeys($day);
        $this->assertFalse($keys->contains("te:{$entry->id}"));
        $this->assertSame(1, $keys->filter(fn ($k) => str_starts_with($k, 'plan:'))->count());
    }

    // ── Journal excluded ──
    public function test_journal_logs_are_excluded(): void
    {
        $user = $this->user();
        $this->seedZones($user);
        $date = '2026-11-30';
        DayLog::create(['user_id' => $user->id, 'date' => $date, 'kind' => 'journal', 'title' => 'Dear diary']);

        $day = $this->svc()->day($user, Carbon::parse($date));
        $keys = $this->allKeys($day);
        $this->assertCount(0, $keys);
        $this->assertSame(['aligned' => 0, 'neutral' => 0, 'leak' => 0, 'unclassified' => 0], $day['summary']['by_goal_class']);
    }

    // ── Workout merge + standalone ──
    public function test_workout_merges_into_block_or_stands_alone(): void
    {
        $user = $this->user();
        $this->seedZones($user);
        $date = '2026-11-30';
        $plan = $this->plan($user, $date);
        $wplan = WorkoutPlan::create(['user_id' => $user->id, 'title' => 'W', 'status' => 'active']);
        $day1 = WorkoutDay::create(['workout_plan_id' => $wplan->id, 'weekday' => 'sunday', 'title' => 'Legs', 'type' => 'training']);
        $item = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'workout_day_id' => $day1->id, 'title' => '', 'date' => $date]);
        $session = WorkoutSession::create(['user_id' => $user->id, 'workout_plan_id' => $wplan->id, 'workout_day_id' => $day1->id, 'workout_date' => $date, 'status' => 'completed', 'started_at' => "$date 07:00:00", 'ended_at' => "$date 08:00:00", 'duration_seconds' => 3600]);

        $otherDay = WorkoutDay::create(['workout_plan_id' => $wplan->id, 'weekday' => 'monday', 'title' => 'Push', 'type' => 'training']);
        $lone = WorkoutSession::create(['user_id' => $user->id, 'workout_plan_id' => $wplan->id, 'workout_day_id' => $otherDay->id, 'workout_date' => $date, 'status' => 'in_progress', 'started_at' => "$date 18:00:00", 'duration_seconds' => 600]);

        $day = $this->svc()->day($user, Carbon::parse($date));
        $merged = $this->rowByKey($day, "plan:{$item->id}");
        $this->assertNotNull($merged);
        $this->assertSame($session->id, $merged['ids']['session_id']);
        $this->assertSame('completed', $merged['state']);
        $this->assertSame(60, $merged['actual_minutes']);

        $standalone = $this->rowByKey($day, "ws:{$lone->id}");
        $this->assertNotNull($standalone);
        $this->assertSame('unplanned', $standalone['origin']);
        $this->assertSame('in_progress', $standalone['state']);
    }

    // ── Ghost ──
    public function test_ghost_when_actual_outside_slot(): void
    {
        $user = $this->user();
        $this->seedZones($user);
        $date = '2026-11-30';
        $plan = $this->plan($user, $date);
        $onTime = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'A', 'date' => $date, 'start_time' => '09:00', 'end_time' => '10:00']);
        TimeEntry::create(['user_id' => $user->id, 'plan_item_id' => $onTime->id, 'started_at' => "$date 09:10:00", 'ended_at' => "$date 09:40:00", 'duration_seconds' => 1800, 'status' => 'stopped']);
        $ghost = PlanItem::create(['weekly_plan_id' => $plan->id, 'user_id' => $user->id, 'title' => 'B', 'date' => $date, 'start_time' => '09:00', 'end_time' => '10:00']);
        TimeEntry::create(['user_id' => $user->id, 'plan_item_id' => $ghost->id, 'started_at' => "$date 14:00:00", 'ended_at' => "$date 14:30:00", 'duration_seconds' => 1800, 'status' => 'stopped']);

        $day = $this->svc()->day($user, Carbon::parse($date));
        $this->assertFalse($this->rowByKey($day, "plan:{$onTime->id}")['is_ghost']);
        $this->assertTrue($this->rowByKey($day, "plan:{$ghost->id}")['is_ghost']);
    }

    // ── Gaps: past / future / fixed / opt-out ──
    public function test_gaps_rules(): void
    {
        $user = $this->user();
        DayZone::create(['user_id' => $user->id, 'name' => 'Focus', 'kind' => 'focus', 'start_time' => '06:00', 'end_time' => '12:00', 'sort_order' => 0, 'is_active' => true]);
        DayZone::create(['user_id' => $user->id, 'name' => 'Fixed', 'kind' => 'fixed', 'start_time' => '12:00', 'end_time' => '13:00', 'sort_order' => 1, 'is_active' => true]);

        $past = '2020-01-04'; // a Saturday, safely in the past
        $day = $this->svc()->day($user, Carbon::parse($past));
        $focus = collect($day['zones'])->firstWhere(fn ($z) => $z['name'] === 'Focus');
        $fixed = collect($day['zones'])->firstWhere(fn ($z) => $z['name'] === 'Fixed');
        $this->assertSame([['start' => '06:00', 'end' => '12:00', 'minutes' => 360]], $focus['gaps']);
        $this->assertSame([], $fixed['gaps']);

        $future = today()->addDays(10)->toDateString();
        $fday = $this->svc()->day($user, Carbon::parse($future));
        foreach ($fday['zones'] as $z) {
            $this->assertSame([], $z['gaps']);
        }

        $noGaps = $this->svc()->day($user, Carbon::parse($past), ['gaps' => false]);
        foreach ($noGaps['zones'] as $z) {
            $this->assertSame([], $z['gaps']);
        }
    }

    // ── Unzoned row ──
    public function test_row_without_matching_zone_is_unzoned(): void
    {
        $user = $this->user();
        DayZone::create(['user_id' => $user->id, 'name' => 'Morning', 'kind' => 'focus', 'start_time' => '06:00', 'end_time' => '07:00', 'sort_order' => 0, 'is_active' => true]);
        $date = '2026-11-30';
        DayLog::create(['user_id' => $user->id, 'date' => $date, 'kind' => 'activity', 'title' => 'Late walk', 'start_time' => '23:00', 'end_time' => '23:30', 'duration_seconds' => 1800]);

        $day = $this->svc()->day($user, Carbon::parse($date));
        $this->assertCount(1, $day['unzoned']);
        $this->assertSame('dl', explode(':', $day['unzoned'][0]['key'])[0]);
    }

    // ── Routine timed rows ──
    public function test_timed_routines_appear_with_completion_state(): void
    {
        $user = $this->user();
        $this->seedZones($user);
        $date = '2026-11-30';
        $timed = Routine::create(['user_id' => $user->id, 'title' => 'Wake', 'frequency' => 'daily', 'start_time' => '06:30:00', 'end_time' => '07:00:00']);
        Routine::create(['user_id' => $user->id, 'title' => 'NoClock', 'frequency' => 'daily']);
        RoutineCompletion::create(['user_id' => $user->id, 'routine_id' => $timed->id, 'completed_date' => $date, 'completed_at' => "$date 06:35:00", 'status' => 'done']);

        $day = $this->svc()->day($user, Carbon::parse($date));
        $row = $this->rowByKey($day, "rt:{$timed->id}");
        $this->assertNotNull($row);
        $this->assertSame('completed', $row['state']);
        $this->assertSame('06:30', $row['start']);
        $keys = $this->allKeys($day);
        $this->assertFalse($keys->contains('rt:999999'));
    }

    // ── Week: flat query count ──
    public function test_week_uses_flat_query_count(): void
    {
        $user = $this->user();
        $this->seedZones($user);
        $weekStart = WeeklyPlan::weekStartFor('2026-11-30');

        DB::enableQueryLog();
        $this->svc()->week($user, $weekStart);
        $weekQueries = count(DB::getQueryLog());
        DB::flushQueryLog();

        // 7 × day() would be ~7× the same fetch round; week() must stay flat.
        $this->assertLessThanOrEqual(20, $weekQueries);
        $this->assertCount(7, $this->svc()->week($user, $weekStart)['days']);
        DB::disableQueryLog();
    }

    // ── Timezone near midnight ──
    public function test_entry_near_midnight_belongs_to_started_day(): void
    {
        $user = $this->user();
        $this->seedZones($user);
        $date = '2026-11-30';
        $next = '2026-12-01';
        $entry = TimeEntry::create(['user_id' => $user->id, 'started_at' => "$date 23:50:00", 'ended_at' => "$next 00:10:00", 'duration_seconds' => 1200, 'status' => 'stopped', 'description' => 'Late']);

        $day = $this->svc()->day($user, Carbon::parse($date));
        $this->assertNotNull($this->rowByKey($day, "te:{$entry->id}"));

        $nextDay = $this->svc()->day($user, Carbon::parse($next));
        $this->assertNull($this->rowByKey($nextDay, "te:{$entry->id}"));
    }
}
