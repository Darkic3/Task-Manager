<?php

namespace Tests\Feature;

use App\Models\Goal;
use App\Models\GoalWeekTarget;
use App\Models\PlanItem;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Goals\RampService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoalRampTest extends TestCase
{
    use RefreshDatabase;

    private function goal(User $user, array $over = []): Goal
    {
        return Goal::create(array_merge([
            'user_id' => $user->id, 'title' => 'My goal',
            'target_date' => today()->addMonths(6)->toDateString(),
            'start_date' => today()->subMonths(2)->toDateString(),
            'ramp_end_date' => today()->addMonths(2)->toDateString(),
            'baseline_daily_minutes' => 30, 'ideal_daily_minutes' => 120,
            'ramp_curve' => 'linear', 'status' => 'active',
        ], $over));
    }

    private function entry(User $user, int $minutes, Carbon $at, ?Task $task = null): TimeEntry
    {
        return TimeEntry::create([
            'user_id' => $user->id, 'task_id' => $task?->id, 'project_id' => $task?->project_id,
            'started_at' => $at, 'ended_at' => $at->copy()->addMinutes($minutes),
            'duration_seconds' => $minutes * 60, 'status' => 'stopped',
            'is_study' => true,
        ]);
    }

    public function test_curves_and_bounds(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user, [
            'start_date' => '2026-01-01', 'ramp_end_date' => '2026-01-11',
            'baseline_daily_minutes' => 20, 'ideal_daily_minutes' => 120,
        ]);
        // Before start → baseline; after end → ideal.
        $this->assertSame(20.0, RampService::idealDailyMinutesOn($goal, Carbon::parse('2025-12-31')));
        $this->assertSame(120.0, RampService::idealDailyMinutesOn($goal, Carbon::parse('2026-02-01')));
        // Mid (t=0.5): linear 70, ease_in 45, ease_out 95.
        $this->assertSame(70.0, RampService::idealDailyMinutesOn($goal, Carbon::parse('2026-01-06')));
        $goal->ramp_curve = 'ease_in';
        $this->assertSame(45.0, RampService::idealDailyMinutesOn($goal, Carbon::parse('2026-01-06')));
        $goal->ramp_curve = 'ease_out';
        $this->assertSame(95.0, RampService::idealDailyMinutesOn($goal, Carbon::parse('2026-01-06')));

        $w = RampService::idealWeekly($goal, WeeklyPlan::weekStartFor('2026-01-03'));
        $this->assertGreaterThan(0, $w);
    }

    /** Rule 1: reached target + 5 active days → grow with min-increase + caps. */
    public function test_rule_growth_with_caps(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user, ['baseline_daily_minutes' => 10, 'ideal_daily_minutes' => 600]);
        $next = WeeklyPlan::weekStartFor(today()->addWeek());
        $prev = $next->copy()->subDays(7);
        GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $prev->toDateString(),
            'levels' => ['minutes' => ['floor' => 70, 'target' => 100, 'stretch' => 120]]]);
        $task = Task::factory()->create(['user_id' => $user->id]);
        for ($i = 0; $i < 5; $i++) {
            $this->entry($user, 30, $prev->copy()->addDays($i)->setTime(9, 0), $task);
        }
        // A=150 >= T=100, 5 active days → base=150, grown=165, minInc=150+70=220,
        // capped by growth_max_pct 20% → 180 (cap wins over min-increase; documented).
        $s = RampService::suggest($user, $goal, $next);
        $this->assertSame(180, $s['levels']['minutes']['target']);
        $this->assertSame(126, $s['levels']['minutes']['floor']); // 180*0.7
        $this->assertSame(216, $s['levels']['minutes']['stretch']); // 180*1.2
        $this->assertSame('growth', $s['reasons'][0]['code']);
        $this->assertSame(150, $s['baseline_week']['minutes']);
    }

    public function test_rule_hold_and_lighten(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $next = WeeklyPlan::weekStartFor(today()->addWeek());
        $prev = $next->copy()->subDays(7);
        GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $prev->toDateString(),
            'levels' => ['minutes' => ['floor' => 140, 'target' => 200, 'stretch' => 240]]]);
        $task = Task::factory()->create(['user_id' => $user->id]);
        // A=140 = 0.7*T → hold at T.
        $this->entry($user, 140, $prev->copy()->addDays(1)->setTime(9, 0), $task);
        $s = RampService::suggest($user, $goal, $next);
        $this->assertSame(200, $s['levels']['minutes']['target']);
        $this->assertSame('hold', $s['reasons'][0]['code']);

        // Lighten: A well below 0.6*T.
        $user2 = User::factory()->create();
        $goal2 = $this->goal($user2);
        GoalWeekTarget::create(['user_id' => $user2->id, 'goal_id' => $goal2->id, 'week_start' => $prev->toDateString(),
            'levels' => ['minutes' => ['floor' => 140, 'target' => 200, 'stretch' => 240]]]);
        $t2 = Task::factory()->create(['user_id' => $user2->id]);
        $this->entry($user2, 30, $prev->copy()->addDays(1)->setTime(9, 0), $t2);
        $s2 = RampService::suggest($user2, $goal2, $next);
        // baseline weekly = 30*7=210 vs 200*0.9=180 → 210.
        $this->assertSame(210, $s2['levels']['minutes']['target']);
        $this->assertSame('lighten', $s2['reasons'][0]['code']);
        $this->assertStringNotContainsString('شکست', $s2['reasons'][0]['text_fa']);
    }

    public function test_empty_data_falls_back_to_ideal(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $next = WeeklyPlan::weekStartFor(today()->addWeek());
        $s = RampService::suggest($user, $goal, $next);
        $this->assertSame('base_ideal', $s['reasons'][0]['code']);
        $this->assertSame((int) round(RampService::idealWeekly($goal, $next)), $s['levels']['minutes']['target']);
    }

    public function test_side_rules_carried_pullforward_trend(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $next = WeeklyPlan::weekStartFor(today()->addWeek());
        $prev = $next->copy()->subDays(7);
        GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $prev->toDateString(),
            'levels' => ['minutes' => ['floor' => 70, 'target' => 100, 'stretch' => 120]]]);

        // Carried item ×3.
        $week = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => $prev->toDateString()], ['status' => 'draft']);
        $t = Task::factory()->create(['user_id' => $user->id, 'title' => 'Heavy chapter']);
        $item = PlanItem::create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'task_id' => $t->id, 'date' => $prev->copy()->addDays(1)->toDateString(), 'title' => null]);
        for ($i = 0; $i < 3; $i++) {
            $item->moves()->create(['from_date' => $item->date, 'to_date' => $item->date, 'move_type' => 'carry', 'reason' => 'carry']);
        }
        // Pull-forward ×2.
        $item2 = PlanItem::create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'task_id' => $t->id, 'date' => $prev->copy()->addDays(2)->toDateString()]);
        for ($i = 0; $i < 2; $i++) {
            $item2->moves()->create(['from_date' => $item2->date, 'to_date' => $item2->date, 'move_type' => 'move', 'reason' => 'pull_forward']);
        }
        // Trend up: pre-week 70m + 60m×5 in week.
        $this->entry($user, 70, $prev->copy()->subDay()->setTime(10, 0), $t);
        for ($i = 0; $i < 5; $i++) {
            $this->entry($user, 60, $prev->copy()->addDays($i)->setTime(9, 0), $t);
        }

        $s = RampService::suggest($user, $goal, $next);
        $codes = array_column($s['reasons'], 'code');
        $this->assertContains('carried_items', $codes);
        $this->assertContains('pull_forward', $codes);
        $this->assertContains('trend_up', $codes);
        $carried = collect($s['reasons'])->firstWhere('code', 'carried_items');
        $this->assertContains('Heavy chapter', $carried['params']['titles']);
    }

    public function test_ownership_and_readonly(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->goal($owner);
        $ws = WeeklyPlan::weekStartFor(today()->addWeek())->toDateString();
        $this->actingAs($other)->getJson(route('goals.weeks.suggest', $ws))->assertNotFound();

        $before = GoalWeekTarget::count();
        RampService::suggest($owner, Goal::forUser($owner->id)->active()->first(), WeeklyPlan::weekStartFor($ws));
        $this->assertSame($before, GoalWeekTarget::count());
    }
}
