<?php

namespace Tests\Feature;

use App\Models\Goal;
use App\Models\GoalWeekTarget;
use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Goals\GoalOverallService;
use App\Services\Goals\GoalPlanMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GoalPlannedTest extends TestCase
{
    use RefreshDatabase;

    private function goal(User $user, Project $project, array $over = []): Goal
    {
        return Goal::create(array_merge([
            'user_id' => $user->id, 'title' => 'Goal',
            'target_date' => today()->addMonths(3)->toDateString(),
            'start_date' => today()->subMonth()->toDateString(),
            'baseline_daily_minutes' => 30, 'ideal_daily_minutes' => 180,
            'status' => 'active', 'project_id' => $project->id,
        ], $over));
    }

    private function plan(User $user, $week): WeeklyPlan
    {
        return WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor($week)->toDateString()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );
    }

    public function test_planned_metrics_per_type_and_by_project(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice', 'rate_per_hour' => 5]);
        $ch = Project::factory()->create(['user_id' => $user->id, 'parent_id' => $root->id]);
        $goal = $this->goal($user, $root);
        $ws = WeeklyPlan::weekStartFor(today());
        $plan = $this->plan($user, $ws);

        $t1 = Task::factory()->create(['user_id' => $user->id, 'project_id' => $ch->id]);
        $t2 = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id]);
        PlanItem::factory()->create(['user_id' => $user->id, 'weekly_plan_id' => $plan->id,
            'task_id' => $t1->id, 'date' => $ws->copy()->addDays(1)->toDateString(),
            'expected_minutes' => 60, 'expected_quantity' => 10, 'quantity_unit' => 'page']);
        PlanItem::factory()->create(['user_id' => $user->id, 'weekly_plan_id' => $plan->id,
            'task_id' => $t1->id, 'date' => $ws->copy()->addDays(2)->toDateString(),
            'expected_minutes' => 30, 'expected_quantity' => null, 'quantity_unit' => null]);
        // Outside subtree → ignored.
        $other = Task::factory()->create(['user_id' => $user->id]);
        PlanItem::factory()->create(['user_id' => $user->id, 'weekly_plan_id' => $plan->id,
            'task_id' => $other->id, 'date' => $ws->copy()->addDays(1)->toDateString(), 'expected_minutes' => 999]);

        $p = GoalPlanMetricsService::week($user, $goal, $ws);
        $this->assertSame(90, $p['planned_minutes']);
        $this->assertSame(2, $p['planned_blocks']); // 60, 30 ≥ default block_min 25
        $this->assertEquals(10.0, $p['planned_pages']);
        $this->assertSame(1, $p['planned_tasks']);
        $this->assertSame(2, $p['planned_active_days']);
        $this->assertCount(1, $p['by_project']); // grouped under first-level child
        $this->assertSame($ch->id, $p['by_project'][0]['project_id']);
        $this->assertSame(90, $p['by_project'][0]['minutes']);
    }

    public function test_cancelled_and_backlog_excluded(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id]);
        $goal = $this->goal($user, $root);
        $ws = WeeklyPlan::weekStartFor(today());
        $plan = $this->plan($user, $ws);
        $t = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id]);
        foreach ([PlanItem::DECISION_CANCELLED, PlanItem::DECISION_BACKLOG, PlanItem::DECISION_PENDING] as $i => $st) {
            PlanItem::factory()->create(['user_id' => $user->id, 'weekly_plan_id' => $plan->id,
                'task_id' => $t->id, 'date' => $ws->copy()->addDays($i)->toDateString(),
                'expected_minutes' => 60, 'decision_status' => $st]);
        }
        $p = GoalPlanMetricsService::week($user, $goal, $ws);
        $this->assertSame(60, $p['planned_minutes']);
        $this->assertSame(1, $p['planned_tasks']);
    }

    public function test_volume_only_project_level_and_active_days_global(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id]);
        $goal = $this->goal($user, $root);
        $ws = WeeklyPlan::weekStartFor(today())->toDateString();

        // Global volume rejected, active_days accepted.
        $this->actingAs($user)->putJson(route('goals.weeks.update', $ws), [
            'levels' => ['volume' => ['floor' => 1]],
        ])->assertStatus(422);
        $this->actingAs($user)->putJson(route('goals.weeks.update', $ws), [
            'levels' => ['active_days' => ['floor' => 3, 'target' => 5, 'stretch' => 6]],
        ])->assertOk();
        $this->assertDatabaseHas('goal_week_targets', ['goal_id' => $goal->id]);

        // Project-level volume accepted.
        $this->actingAs($user)->putJson(route('goals.weeks.update', $ws), [
            'levels' => [],
            'project_levels' => [$root->id => ['volume' => ['floor' => 10, 'target' => 20, 'stretch' => 30]]],
        ])->assertOk();
    }

    public function test_overall_and_coverage_skip_volumeless(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice', 'rate_per_hour' => 5]);
        $goal = $this->goal($user, $root);
        // 120 min weight, completed.
        $done = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'volume' => 10, 'status' => 'completed']);
        // 240 min weight, open.
        Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'volume' => 20, 'status' => 'to_do']);
        // No volume → excluded from both sums.
        Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'volume' => null, 'status' => 'to_do']);

        $o = GoalOverallService::data($user, $goal);
        $this->assertEquals(360.0, $o['total_weight']);
        $this->assertEquals(120.0, $o['done_weight']);
        $this->assertEqualsWithDelta(33.3, $o['overall_pct'], 0.1);
        $this->assertEqualsWithDelta(66.7, $o['coverage_pct'], 0.1);
        $this->assertSame(3, $o['task_count']);
        $this->assertSame(2, $o['weightable_count']);
        $this->assertArrayNotHasKey($done->id + 999, $o['weights']);
    }

    public function test_split_parts_count_proportionally(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'reading', 'rate_per_hour' => 10]);
        $goal = $this->goal($user, $root);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id,
            'planned_pages' => 100, 'status' => 'completed']);
        TimeEntry::create(['user_id' => $user->id, 'task_id' => $task->id,
            'started_at' => now()->subHour(), 'ended_at' => now(),
            'duration_seconds' => 3600, 'status' => TimeEntry::STATUS_STOPPED,
            'is_study' => true, 'pages_read' => 30]);

        $o = GoalOverallService::data($user, $goal);
        // Weight 600 min; done fraction 0.3 → 180.
        $this->assertEquals(600.0, $o['total_weight']);
        $this->assertEquals(180.0, $o['done_weight']);
        $this->assertEquals(30.0, $o['overall_pct']);
    }

    public function test_chips_on_week_board_and_bold_when_done(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice', 'rate_per_hour' => 5]);
        $goal = $this->goal($user, $root);
        $ws = WeeklyPlan::weekStartFor(today());
        GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $ws->toDateString(),
            'levels' => ['minutes' => ['floor' => 100, 'target' => 200, 'stretch' => 300]]]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'volume' => 10, 'status' => 'completed']);

        $html = $this->actingAs($user)->postJson(route('plans.items.store'), [
            'week_start' => $ws->toDateString(), 'task_id' => $task->id,
            'date' => $ws->copy()->addDays(1)->toDateString(), 'expected_minutes' => 20,
        ])->assertCreated()->json('html');
        $this->assertStringContainsString('از هدف هفته', $html);
        $this->assertStringContainsString('از کل هدف', $html);
        $this->assertStringContainsString('font-weight:800', $html); // completed → bold

        $board = $this->actingAs($user)->get(route('plans.week.index', ['weekStart' => $ws->toDateString()]))->assertOk()->getContent();
        $this->assertStringContainsString('از هدف هفته', $board);
        $this->assertStringContainsString('Day details', $board);
        $this->assertStringContainsString('data-goal-neutral', $board);
        $this->assertStringContainsString('Overall goal progress', $board);
    }

    public function test_card_endpoint_and_ownership(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $owner->id]);
        $goal = $this->goal($owner, $root);
        $ws = WeeklyPlan::weekStartFor(today())->toDateString();

        $res = $this->actingAs($owner)->getJson(route('goals.weeks.card', $ws))->assertOk()->json();
        $this->assertTrue($res['ok']);
        $this->assertStringContainsString('Goal', $res['html']);

        // Other user's goal id → 403.
        $this->actingAs($other)->getJson(route('goals.weeks.card', $ws) . '?goal=' . $goal->id)->assertForbidden();
        // Other user without a goal → 404.
        $this->actingAs($other)->getJson(route('goals.weeks.card', $ws))->assertNotFound();
    }

    public function test_planned_query_count_fixed(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id]);
        $goal = $this->goal($user, $root);
        $ws = WeeklyPlan::weekStartFor(today());
        $plan = $this->plan($user, $ws);
        $mk = function (int $n) use ($user, $plan, $root, $ws) {
            for ($i = 0; $i < $n; $i++) {
                $t = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id]);
                PlanItem::factory()->create(['user_id' => $user->id, 'weekly_plan_id' => $plan->id,
                    'task_id' => $t->id, 'date' => $ws->copy()->addDays($i % 7)->toDateString(), 'expected_minutes' => 30]);
            }
        };
        $mk(2);
        DB::enableQueryLog();
        \App\Services\Goals\GoalPlanMetricsService::week($user, $goal, $ws);
        $a = count(DB::getQueryLog());
        DB::flushQueryLog();
        $mk(6);
        DB::flushQueryLog();
        \App\Services\Goals\GoalPlanMetricsService::week($user, $goal, $ws);
        $b = count(DB::getQueryLog());
        $this->assertSame($a, $b);
        $this->assertLessThanOrEqual(8, $b);
    }
}
