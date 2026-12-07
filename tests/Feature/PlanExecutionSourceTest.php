<?php

namespace Tests\Feature;

use App\Models\Goal;
use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Goals\GoalMetricsService;
use App\Services\Measure\ProjectRateStatsService;
use App\Services\Plan\AddToPlanService;
use App\Services\Plan\TaskSchedulingService;
use App\Services\Study\StudySampleSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanExecutionSourceTest extends TestCase
{
    use RefreshDatabase;

    private function task(User $user, array $attrs = []): Task
    {
        return Task::factory()->create(array_merge([
            'user_id' => $user->id,
            'project_id' => Project::factory()->create(['user_id' => $user->id])->id,
            'status' => 'to_do',
        ], $attrs));
    }

    private function goalFor(User $user, Project $project): Goal
    {
        return Goal::create([
            'user_id' => $user->id,
            'title' => 'Study goal',
            'target_date' => today()->addMonths(3)->toDateString(),
            'start_date' => today()->subMonth()->toDateString(),
            'project_id' => $project->id,
            'baseline_daily_minutes' => 30,
            'ideal_daily_minutes' => 180,
            'block_min_minutes' => 25,
            'active_day_min_minutes' => 20,
            'status' => 'active',
        ]);
    }

    private function scheduledItem(User $user, Task $task, array $opts = []): PlanItem
    {
        return TaskSchedulingService::schedule($user, $task, today()->toDateString(), array_merge([
            'minutes' => 45,
            'quantity' => 10,
            'quantityUnit' => 'page',
            'source' => 'test',
        ], $opts));
    }

    public function test_check_without_timer_creates_assumed_with_planned_duration_and_pages(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $this->goalFor($user, $project);
        $task = $this->task($user, ['project_id' => $project->id]);
        $item = $this->scheduledItem($user, $task);

        $res = $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'execution_status' => 'completed',
        ])->assertOk();

        $this->assertSame(TimeEntry::SOURCE_ASSUMED, $res->json('entry.source'));
        $this->assertSame(45, $res->json('entry.duration_minutes'));
        $this->assertEquals(10.0, (float) $res->json('entry.pages'));
        $this->assertStringContainsString('45', (string) $res->json('entry.summary'));

        $entry = TimeEntry::where('plan_item_id', $item->id)->first();
        $this->assertNotNull($entry);
        $this->assertSame(TimeEntry::SOURCE_ASSUMED, $entry->source);
        $this->assertSame(45 * 60, (int) $entry->duration_seconds);
        $this->assertTrue((bool) $entry->is_study);
    }

    public function test_check_with_running_timer_uses_timer_duration(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user);
        $item = $this->scheduledItem($user, $task);

        $timer = TimeEntry::create([
            'user_id' => $user->id,
            'project_id' => $task->project_id,
            'task_id' => $task->id,
            'plan_item_id' => $item->id,
            'status' => TimeEntry::STATUS_RUNNING,
            'started_at' => now()->subMinutes(30),
        ]);

        $res = $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'execution_status' => 'completed',
        ])->assertOk();

        $this->assertSame(TimeEntry::SOURCE_TIMER, $res->json('entry.source'));
        $this->assertSame($timer->id, $res->json('entry.id'));
        $this->assertGreaterThanOrEqual(29, $res->json('entry.duration_minutes'));
        $this->assertSame(1, TimeEntry::where('plan_item_id', $item->id)->count());
        $timer->refresh();
        $this->assertSame(TimeEntry::STATUS_STOPPED, $timer->status);
        $this->assertSame(TimeEntry::SOURCE_TIMER, $timer->source);
    }

    public function test_editing_the_record_marks_it_manual(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user);
        $item = $this->scheduledItem($user, $task);

        $done = $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'execution_status' => 'completed',
        ])->assertOk();
        $entryId = $done->json('entry.id');

        $editRes = $this->actingAs($user)->patchJson(route('time.entries.duration', $entryId), [
            'minutes' => 20,
            'quantity' => 5,
        ])->assertOk()
            ->assertJsonPath('entry.source', TimeEntry::SOURCE_MANUAL)
            ->assertJsonPath('entry.duration_minutes', 20);
        $this->assertEquals(5.0, (float) $editRes->json('entry.pages'));

        $entry = TimeEntry::find($entryId);
        $this->assertSame(1200, (int) $entry->duration_seconds);
        $this->assertSame(TimeEntry::SOURCE_MANUAL, $entry->source);
    }

    public function test_double_check_does_not_create_a_second_record(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user);
        $item = $this->scheduledItem($user, $task);

        $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'execution_status' => 'completed',
        ])->assertOk();
        $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'execution_status' => 'completed',
        ])->assertOk();

        $this->assertSame(1, TimeEntry::where('plan_item_id', $item->id)->count());
    }

    public function test_check_without_any_estimate_creates_no_record(): void
    {
        $user = User::factory()->create();
        $plan = WeeklyPlan::factory()->create([
            'user_id' => $user->id,
            'week_start' => WeeklyPlan::weekStartFor(today())->toDateString(),
        ]);
        $item = PlanItem::create([
            'user_id' => $user->id,
            'weekly_plan_id' => $plan->id,
            'title' => 'Ad-hoc activity',
            'date' => today()->toDateString(),
            'decision_status' => PlanItem::DECISION_PENDING,
            'expected_minutes' => null,
        ]);

        $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'execution_status' => 'completed',
        ])->assertOk()->assertJsonPath('entry', null);

        $this->assertSame(0, TimeEntry::where('plan_item_id', $item->id)->count());
        $this->assertSame(PlanItem::EXEC_COMPLETED, $item->fresh()->execution_status);
    }

    public function test_assumed_excluded_from_speed_but_counted_in_goal(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $goal = $this->goalFor($user, $project);
        $task = $this->task($user, ['project_id' => $project->id, 'planned_pages' => 10, 'volume' => 10]);
        $item = $this->scheduledItem($user, $task);

        $this->actingAs($user)->postJson(route('plans.items.execution', $item), [
            'execution_status' => 'completed',
        ])->assertOk();

        // Speed samples: assumed records never count.
        $this->assertTrue(StudySampleSource::forTasks($user, [$task->id])->isEmpty());
        $task->update(['status' => 'completed', 'completed_at' => now()]);
        $this->assertNull(ProjectRateStatsService::sampleForTask($task->fresh()));

        // Goal minutes/blocks/pages: assumed records do count.
        $today = GoalMetricsService::today($user, $goal, today());
        $this->assertGreaterThanOrEqual(45, $today['minutes']);
        $this->assertGreaterThanOrEqual(1, $today['blocks']);
        $this->assertGreaterThanOrEqual(10.0, (float) $today['pages']);

        // A real timer record afterwards becomes a valid speed sample.
        TimeEntry::create([
            'user_id' => $user->id,
            'project_id' => $project->id,
            'task_id' => $task->id,
            'started_at' => now()->subMinutes(30),
            'ended_at' => now(),
            'duration_seconds' => 1800,
            'status' => TimeEntry::STATUS_STOPPED,
            'source' => TimeEntry::SOURCE_TIMER,
            'is_study' => true,
            'pages_read' => 10,
        ]);
        $this->assertNotNull(ProjectRateStatsService::sampleForTask($task->fresh()));
    }

    public function test_bundle_finish_without_timer_uses_planned_duration_as_assumed(): void
    {
        $user = User::factory()->create();
        $parent = $this->task($user);
        $kidA = $this->task($user, ['parent_id' => $parent->id, 'estimated_hours' => 0.5]);
        $kidB = $this->task($user, ['parent_id' => $parent->id, 'estimated_hours' => 0.5]);

        $items = AddToPlanService::add($user, [$parent->id], today()->toDateString());
        $bundle = $items[0];
        $this->assertTrue((bool) $bundle->is_bundle);

        $res = $this->actingAs($user)->postJson(route('plans.bundles.finish', $bundle), [
            'members' => [
                ['task_id' => $kidA->id, 'state' => 'done', 'quantity' => 5],
                ['task_id' => $kidB->id, 'state' => 'done', 'quantity' => 3],
            ],
            'total_pages' => 8,
            'duration_minutes' => null,
            'activity_type' => 'reading',
            'remainder' => ['action' => 'later'],
        ])->assertOk();

        $this->assertSame(TimeEntry::SOURCE_ASSUMED, $res->json('entry.source'));
        $this->assertSame(60, $res->json('entry.duration_minutes'));

        $entry = TimeEntry::where('plan_item_id', $bundle->id)->first();
        $this->assertNotNull($entry);
        $this->assertSame(3600, (int) $entry->duration_seconds);
        $this->assertSame(TimeEntry::SOURCE_ASSUMED, $entry->source);
    }

    public function test_grid_tick_with_plan_item_records_assumed(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user);
        $item = $this->scheduledItem($user, $task);

        $res = $this->actingAs($user)->postJson(route('planner.tasks.toggle', $task))->assertOk();
        $this->assertSame(TimeEntry::SOURCE_ASSUMED, $res->json('entry.source'));

        $entry = TimeEntry::where('plan_item_id', $item->id)->first();
        $this->assertNotNull($entry);
        $this->assertSame(45 * 60, (int) $entry->duration_seconds);
    }
}
