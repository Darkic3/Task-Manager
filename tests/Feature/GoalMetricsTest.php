<?php

namespace Tests\Feature;

use App\Models\Goal;
use App\Models\GoalWeekTarget;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Goals\GoalMetricsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GoalMetricsTest extends TestCase
{
    use RefreshDatabase;

    private function goal(User $user, ?Project $project = null): Goal
    {
        return Goal::create([
            'user_id' => $user->id,
            'title' => 'My goal',
            'target_date' => today()->addMonths(3)->toDateString(),
            'start_date' => today()->subMonth()->toDateString(),
            'project_id' => $project?->id,
            'baseline_daily_minutes' => 30,
            'ideal_daily_minutes' => 180,
            'block_min_minutes' => 25,
            'active_day_min_minutes' => 20,
            'status' => 'active',
        ]);
    }

    private function entry(User $user, ?Task $task, int $minutes, $start, array $over = []): TimeEntry
    {
        $s = $start instanceof Carbon ? $start->copy() : Carbon::parse($start);
        $sec = $minutes * 60;

        return TimeEntry::create(array_merge([
            'user_id' => $user->id,
            'project_id' => $task?->project_id,
            'task_id' => $task?->id,
            'started_at' => $s,
            'ended_at' => $s->copy()->addSeconds($sec),
            'duration_seconds' => $sec,
            'status' => TimeEntry::STATUS_STOPPED,
            'is_study' => true,
            'pages_read' => null,
        ], $over));
    }

    public function test_study_record_minutes_blocks_pages_and_subtree(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id]);
        $sub = Project::factory()->create(['user_id' => $user->id, 'parent_id' => $root->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $sub->id]);
        $goal = $this->goal($user, $root);

        $ws = WeeklyPlan::weekStartFor(today());
        // 30m block + pages; 10m non-block.
        $this->entry($user, $task, 30, $ws->copy()->addDays(1)->setTime(10, 0), ['pages_read' => 5]);
        $this->entry($user, $task, 10, $ws->copy()->addDays(1)->setTime(12, 0), ['pages_read' => 2]);
        // Non-study entry inside subtree still counts (PlanExecution actual_minutes have is_study=false).
        $this->entry($user, $task, 30, $ws->copy()->addDays(2)->setTime(10, 0), ['is_study' => false, 'pages_read' => 3]);
        // Unrelated user/project entry must not leak (other task outside subtree, non-study).
        $otherTask = Task::factory()->create(['user_id' => $user->id]);
        $this->entry($user, $otherTask, 60, $ws->copy()->addDays(1)->setTime(10, 0), ['is_study' => false]);

        $w = GoalMetricsService::week($user, $goal, $ws);
        $this->assertSame(30 + 10 + 30, $w['minutes']);
        $this->assertSame(2, $w['blocks']); // two 30m sessions
        $this->assertEquals(5 + 2 + 3, $w['pages']);
    }

    public function test_plan_execution_rows_are_not_is_study_but_covered_by_subtree(): void
    {
        // Simulates PlanExecutionController::update actual_minutes row.
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id]);
        $goal = $this->goal($user, $root);
        $ws = WeeklyPlan::weekStartFor(today());

        $week = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => $ws->toDateString()], ['status' => 'draft']);
        $item = PlanItem::create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'task_id' => $task->id, 'date' => $ws->copy()->addDays(1)->toDateString()]);
        // Exactly like PlanExecutionController: no is_study key.
        $e = $item->timeEntries()->create([
            'user_id' => $user->id, 'project_id' => $task->project_id, 'task_id' => $task->id,
            'started_at' => $ws->copy()->addDays(1)->setTime(9, 0),
            'ended_at' => $ws->copy()->addDays(1)->setTime(9, 30),
            'duration_seconds' => 1800, 'status' => TimeEntry::STATUS_STOPPED,
        ]);
        $this->assertFalse((bool) $e->fresh()->is_study);

        $w = GoalMetricsService::week($user, $goal, $ws);
        $this->assertSame(30, $w['minutes']);
    }

    public function test_tasks_leaf_parent_and_active_days(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id]);
        $goal = $this->goal($user, $root);
        $ws = WeeklyPlan::weekStartFor(today());

        $parent = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'status' => 'completed', 'completed_at' => $ws->copy()->addDays(1)->setTime(10, 0)]);
        Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'parent_id' => $parent->id, 'status' => 'completed', 'completed_at' => $ws->copy()->addDays(1)->setTime(11, 0)]);
        // Old-style: no completed_at, fallback updated_at.
        $leaf = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'status' => 'completed']);
        $leaf->completed_at = null;
        $leaf->updated_at = $ws->copy()->addDays(2)->setTime(10, 0);
        $leaf->save();

        $t1 = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id]);
        $this->entry($user, $t1, 20, $ws->copy()->addDays(1)->setTime(9, 0)); // active (>=20)
        $this->entry($user, $t1, 5, $ws->copy()->addDays(2)->setTime(9, 0));  // not active

        $w = GoalMetricsService::week($user, $goal, $ws);
        $this->assertSame(2, $w['tasks_done_leaf']);
        $this->assertSame(1, $w['tasks_done_parent']);
        $this->assertSame(1, $w['active_days']);
    }

    public function test_timezone_near_midnight(): void
    {
        config(['app.timezone' => 'Asia/Tehran']);
        $user = User::factory()->create();
        $goal = $this->goal($user);
        // 2026-11-28 21:00 UTC = 2026-11-29 00:30 Tehran.
        $this->entry($user, null, 30, Carbon::parse('2026-11-28 21:00:00', 'UTC'));
        $w = GoalMetricsService::week($user, $goal, WeeklyPlan::weekStartFor(Carbon::parse('2026-11-29')));
        $row = collect($w['daily'])->firstWhere('date', '2026-11-29');
        $this->assertNotNull($row);
        $this->assertSame(30, $row['minutes']);
        config(['app.timezone' => 'UTC']);
    }

    public function test_moving_avg_across_week_boundary(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        // 70m on the day before week start (Friday of previous week).
        $t = Task::factory()->create(['user_id' => $user->id]);
        $this->entry($user, $t, 70, $ws->copy()->subDay()->setTime(10, 0));

        $w = GoalMetricsService::week($user, $goal, $ws);
        $first = $w['moving_avg_7d'][0];
        $this->assertEquals(10.0, $first['avg_minutes_7d']); // 70/7
    }

    public function test_by_activity_zone_moves_and_last_study(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        $t = Task::factory()->create(['user_id' => $user->id]);
        $this->entry($user, $t, 20, $ws->copy()->addDays(1)->setTime(9, 0), ['activity_type' => 'reading']);
        $this->entry($user, $t, 10, $ws->copy()->addDays(1)->setTime(11, 0), ['activity_type' => 'review']);

        $week = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => $ws->toDateString()], ['status' => 'draft']);
        $item = PlanItem::create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'task_id' => $t->id, 'date' => $ws->copy()->addDays(2)->toDateString(), 'day_zone_id' => null]);
        $item->moves()->create(['from_date' => $item->date, 'to_date' => $item->date, 'move_type' => 'carry', 'reason' => 'carry']);
        $item->moves()->create(['from_date' => $item->date, 'to_date' => $item->date, 'move_type' => 'move', 'reason' => 'pull_forward']);

        $w = GoalMetricsService::week($user, $goal, $ws);
        $this->assertSame(20, $w['by_activity_type']['reading']);
        $this->assertSame(10, $w['by_activity_type']['review']);
        $this->assertSame(1, $w['carried_count']);
        $this->assertSame(1, $w['pull_forward_count']);
        $this->assertNotNull($w['last_study_at']);
    }

    public function test_fixed_query_count(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        $t = Task::factory()->create(['user_id' => $user->id]);
        $this->entry($user, $t, 10, $ws->copy()->addDays(1)->setTime(9, 0));
        DB::enableQueryLog();
        GoalMetricsService::week($user, $goal, $ws);
        $a = count(DB::getQueryLog());
        DB::flushQueryLog();
        for ($i = 0; $i < 10; $i++) {
            $this->entry($user, $t, 10, $ws->copy()->addDays(2)->setTime(9, $i % 60));
        }
        DB::flushQueryLog();
        GoalMetricsService::week($user, $goal, $ws);
        $b = count(DB::getQueryLog());
        $this->assertSame($a, $b);
        $this->assertLessThanOrEqual(10, $b);
    }

    public function test_ownership_isolation(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $goal = $this->goal($a);
        $t = Task::factory()->create(['user_id' => $b->id]);
        $ws = WeeklyPlan::weekStartFor(today());
        $this->entry($b, $t, 60, $ws->copy()->addDays(1)->setTime(9, 0));
        $w = GoalMetricsService::week($a, $goal, $ws);
        $this->assertSame(0, $w['minutes']);
    }

    public function test_level_status_and_today_share(): void
    {
        $this->assertSame('below_floor', GoalMetricsService::levelStatus(50, ['floor' => 100, 'target' => 200, 'stretch' => 300])['status']);
        $this->assertSame('floor', GoalMetricsService::levelStatus(100, ['floor' => 100, 'target' => 200, 'stretch' => 300])['status']);
        $this->assertSame('target', GoalMetricsService::levelStatus(250, ['floor' => 100, 'target' => 200, 'stretch' => 300])['status']);
        $s = GoalMetricsService::levelStatus(300, ['floor' => 100, 'target' => 200, 'stretch' => 300]);
        $this->assertSame('stretch', $s['status']);
        $this->assertNull($s['next']);

        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $ws->toDateString(), 'levels' => ['minutes' => ['floor' => 100, 'target' => null, 'stretch' => null]]]);
        $t = Task::factory()->create(['user_id' => $user->id]);
        $date = $ws->copy()->addDays(1); // Sunday
        $this->entry($user, $t, 30, $date->copy()->setTime(9, 0));

        $today = GoalMetricsService::today($user, $goal, $date);
        $this->assertSame(30, $today['minutes']);
        // remaining = 100-30=70, remaining days Sun..Fri = 6 → ceil = 12.
        $this->assertSame(6, $today['share']['minutes']['floor']['remaining_days']);
        $this->assertSame(12, $today['share']['minutes']['floor']['share_today']);
        $this->assertNull($today['share']['minutes']['target']);
    }
}
