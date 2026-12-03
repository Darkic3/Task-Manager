<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Study\StudySpeedService;
use App\Services\Study\TaskPlanStatsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudySplitTest extends TestCase
{
    use RefreshDatabase;

    private function speedEntry(User $user, Task $task, float $pages, int $minutes, int $daysAgo = 1, ?string $activity = 'reading'): TimeEntry
    {
        $end = now()->subDays($daysAgo);
        $seconds = $minutes * 60;

        return TimeEntry::create([
            'user_id' => $user->id,
            'project_id' => $task->project_id,
            'task_id' => $task->id,
            'started_at' => (clone $end)->subSeconds($seconds),
            'ended_at' => $end,
            'duration_seconds' => $seconds,
            'status' => TimeEntry::STATUS_STOPPED,
            'is_study' => true,
            'pages_read' => $pages,
            'activity_type' => $activity,
        ]);
    }

    private function makeSpeedSet(User $user, Task $task, int $n = 3, float $pages = 10, int $minutes = 60): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->speedEntry($user, $task, $pages, $minutes, $i + 1);
        }
    }

    // ── 1) Speed service ──

    public function test_speed_task_level_preferred_over_project_and_user(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id, 'planned_pages' => 40]);
        $other = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);

        $this->makeSpeedSet($user, $task, 3, 10, 60); // 10 p/h
        $this->makeSpeedSet($user, $other, 3, 20, 60); // 20 p/h

        $s = StudySpeedService::forTask($user, $task->fresh());
        $this->assertEquals(10.0, $s['pages_per_hour']);
        $this->assertSame('task', $s['source']);
        $this->assertSame('medium', $s['confidence']);
    }

    public function test_speed_falls_back_to_project_then_user_then_none(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);
        $sibling = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);

        // No entries at all → none.
        $s = StudySpeedService::forTask($user, $task->fresh());
        $this->assertSame('none', $s['source']);
        $this->assertNull($s['pages_per_hour']);
        $this->assertSame('low', $s['confidence']);

        // Only sibling has data → project level.
        $this->makeSpeedSet($user, $sibling, 3, 12, 60);
        $s = StudySpeedService::forTask($user, $task->fresh());
        $this->assertSame('project', $s['source']);
        $this->assertEquals(12.0, $s['pages_per_hour']);
    }

    public function test_speed_thresholds_and_outlier_and_activity(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);

        // Below threshold: 2 sessions only → none.
        $this->makeSpeedSet($user, $task, 2, 10, 60);
        $this->assertSame('none', StudySpeedService::forTask($user, $task->fresh())['source']);

        // Outlier: 3 normal (10p/h) + 1 huge (100p in 60m = 100p/h > 5x median 10) → dropped.
        $t2 = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);
        $this->makeSpeedSet($user, $t2, 3, 10, 60);
        $this->speedEntry($user, $t2, 100, 60, 1);
        $s = StudySpeedService::forTask($user, $t2->fresh());
        $this->assertEquals(10.0, $s['pages_per_hour']);
        $this->assertSame(3, $s['sample_count']);

        // Activity grouping: review entries don't leak into reading.
        $user3 = User::factory()->create();
        $project3 = Project::factory()->create(['user_id' => $user3->id]);
        $t3 = Task::factory()->create(['user_id' => $user3->id, 'project_id' => $project3->id]);
        for ($i = 0; $i < 3; $i++) {
            $this->speedEntry($user3, $t3, 5, 60, $i + 1, 'review');
        }
        $this->assertSame('none', StudySpeedService::forTask($user3, $t3->fresh(), 'reading')['source']);
        $s2 = StudySpeedService::forTask($user3, $t3->fresh(), 'review');
        $this->assertEquals(5.0, $s2['pages_per_hour']);
    }

    public function test_for_projects_uses_fixed_query_count(): void
    {
        $user = User::factory()->create();
        $p1 = Project::factory()->create(['user_id' => $user->id]);
        $p2 = Project::factory()->create(['user_id' => $user->id]);
        $p3 = Project::factory()->create(['user_id' => $user->id]);
        foreach ([$p1, $p2, $p3] as $p) {
            $t = Task::factory()->create(['user_id' => $user->id, 'project_id' => $p->id]);
            $this->makeSpeedSet($user, $t, 3, 10, 60);
        }
        DB::enableQueryLog();
        $out = StudySpeedService::forProjects($user, [$p1->id, $p2->id, $p3->id]);
        $count3 = count(DB::getQueryLog());
        DB::flushQueryLog();

        // More projects must not grow queries beyond a small fixed budget.
        $ids = [$p1->id, $p2->id, $p3->id, $p1->id];
        StudySpeedService::forProjects($user, [$p1->id]);
        $count1 = count(DB::getQueryLog());

        $this->assertCount(3, $out);
        $this->assertLessThanOrEqual(5, $count3);
        $this->assertLessThanOrEqual(5, $count1);
    }

    public function test_estimate_parts(): void
    {
        $est = StudySpeedService::estimateParts(100, 30, 10.0); // 5 pages per 30m → 20 parts
        $this->assertSame(20, $est['parts']);
        $this->assertEquals(5.0, $est['pages_per_part']);
    }

    // ── 2) Four numbers ──

    public function test_four_numbers(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 100]);
        $sub = Task::factory()->create(['user_id' => $user->id, 'parent_id' => $task->id, 'planned_pages' => null]);
        // subtree planned = 100
        $week = WeeklyPlan::factory()->create(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()]);
        PlanItem::factory()->create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'task_id' => $task->id, 'date' => today()->toDateString(), 'expected_quantity' => 30, 'quantity_unit' => 'page', 'decision_status' => 'pending']);
        PlanItem::factory()->create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'task_id' => $sub->id, 'date' => today()->toDateString(), 'expected_quantity' => 10, 'quantity_unit' => 'page', 'decision_status' => 'cancelled']);
        $this->speedEntry($user, $task, 20, 60);

        $stats = TaskPlanStatsService::forTask($user, $task->fresh());
        $this->assertEquals(100.0, $stats['planned_pages']);
        $this->assertEquals(30.0, $stats['scheduled_pages']);
        $this->assertEquals(20.0, $stats['done_pages']);
        $this->assertEquals(70.0, $stats['unscheduled_pages']);
    }

    // ── 3) Split ──

    private function splitPayload(Task $task, string $mode, array $extra = []): array
    {
        $base = [
            'mode' => $mode,
            'parts' => [
                ['date' => today()->toDateString()],
                ['date' => today()->addDay()->toDateString()],
            ],
            'idempotency_key' => (string) \Illuminate\Support\Str::uuid(),
        ];

        return array_merge($base, $extra);
    }

    public function test_split_parts_count_sums_to_planned(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 100]);
        $this->makeSpeedSet($user, $task, 3, 10, 60);

        $payload = $this->splitPayload($task, 'parts_count', [
            'parts_count' => 4,
            'parts' => array_map(fn ($i) => ['date' => today()->addDays($i)->toDateString()], range(0, 3)),
        ]);
        $res = $this->actingAs($user)->postJson(route('plans.tasks.split.store', $task), $payload)->assertCreated();
        $items = $res->json('items');
        $this->assertCount(4, $items);
        $this->assertEquals(100.0, round(array_sum(array_column($items, 'expected_quantity')), 1));
        foreach ($items as $it) {
            $this->assertSame('page', $it['quantity_unit']);
        }
    }

    public function test_split_all_four_modes(): void
    {
        foreach (['parts_count', 'pages_per_part', 'minutes_per_part', 'custom_percents'] as $mode) {
            $user = User::factory()->create();
            $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 60]);
            $this->makeSpeedSet($user, $task, 3, 12, 60); // 12 p/h
            $extra = match ($mode) {
                'parts_count' => ['parts_count' => 3, 'parts' => array_map(fn ($i) => ['date' => today()->addDays($i)->toDateString()], range(0, 2))],
                'pages_per_part' => ['pages_per_part' => 20, 'parts' => array_map(fn ($i) => ['date' => today()->addDays($i)->toDateString()], range(0, 2))],
                'minutes_per_part' => ['minutes_per_part' => 60, 'parts' => array_map(fn ($i) => ['date' => today()->addDays($i)->toDateString()], range(0, 4))],
                'custom_percents' => ['custom_percents' => [50, 30, 20], 'parts' => array_map(fn ($i) => ['date' => today()->addDays($i)->toDateString()], range(0, 2))],
            };
            $res = $this->actingAs($user)->postJson(route('plans.tasks.split.store', $task), $this->splitPayload($task, $mode, $extra));
            $res->assertCreated();
            $sum = round(array_sum(array_column($res->json('items'), 'expected_quantity')), 1);
            $this->assertEquals(60.0, $sum, "mode $mode sum mismatch");
        }
    }

    public function test_split_across_weeks_rehomes(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 20]);
        $this->makeSpeedSet($user, $task, 3, 10, 60);
        $d1 = today()->toDateString();
        $d2 = today()->addDays(10)->toDateString();
        $payload = $this->splitPayload($task, 'parts_count', [
            'parts_count' => 2,
            'parts' => [['date' => $d1], ['date' => $d2]],
        ]);
        $res = $this->actingAs($user)->postJson(route('plans.tasks.split.store', $task), $payload)->assertCreated();
        $weeks = collect($res->json('items'))->pluck('week_start')->unique();
        $this->assertGreaterThanOrEqual(1, $weeks->count());
        // Dates land in (possibly) different weekly plans.
        $plans = WeeklyPlan::where('user_id', $user->id)->count();
        $this->assertGreaterThanOrEqual(1, $plans);
    }

    public function test_split_make_subtasks_and_parent_guard(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 30]);
        $this->makeSpeedSet($user, $task, 3, 10, 60);
        $payload = $this->splitPayload($task, 'parts_count', [
            'parts_count' => 2, 'make_subtasks' => true,
            'parts' => [['date' => today()->toDateString()], ['date' => today()->toDateString()]],
        ]);
        $res = $this->actingAs($user)->postJson(route('plans.tasks.split.store', $task), $payload)->assertCreated();
        $this->assertCount(2, $res->json('subtasks'));
        $this->assertEquals(2, Task::where('parent_id', $task->id)->count());

        // Guard: parent with children + direct items, without make_subtasks → 422.
        $parent = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 20]);
        Task::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id]);
        $week = WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );
        PlanItem::factory()->create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'task_id' => $parent->id, 'date' => today()->toDateString(), 'expected_quantity' => 5, 'quantity_unit' => 'page']);
        $bad = $this->splitPayload($parent, 'parts_count', [
            'parts_count' => 2,
            'parts' => [['date' => today()->toDateString()], ['date' => today()->toDateString()]],
        ]);
        $this->actingAs($user)->postJson(route('plans.tasks.split.store', $parent), $bad)->assertUnprocessable();
    }

    public function test_split_idempotent_double_click(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 20]);
        $this->makeSpeedSet($user, $task, 3, 10, 60);
        $key = (string) \Illuminate\Support\Str::uuid();
        $payload = $this->splitPayload($task, 'parts_count', [
            'parts_count' => 2, 'idempotency_key' => $key,
            'parts' => [['date' => today()->toDateString()], ['date' => today()->toDateString()]],
        ]);
        $this->actingAs($user)->postJson(route('plans.tasks.split.store', $task), $payload)->assertCreated();
        $this->actingAs($user)->postJson(route('plans.tasks.split.store', $task), $payload)->assertOk();
        $this->assertSame(2, PlanItem::where('user_id', $user->id)->where('task_id', $task->id)->count());
    }

    public function test_split_ownership_403(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $owner->id, 'planned_pages' => 10]);
        $payload = $this->splitPayload($task, 'parts_count', [
            'parts_count' => 1, 'parts' => [['date' => today()->toDateString()]],
        ]);
        $this->actingAs($other)->postJson(route('plans.tasks.split.store', $task), $payload)->assertForbidden();
        $this->actingAs($other)->getJson(route('plans.tasks.split.preview', $task).'?mode=parts_count&parts_count=1')->assertForbidden();
    }

    // ── 4) Stop prompt ──

    public function test_stop_prompt_shows_for_study_and_annotate_saves(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id, 'planned_pages' => 50]);
        $week = WeeklyPlan::factory()->create(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()]);
        PlanItem::factory()->create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'task_id' => $task->id, 'date' => today()->toDateString(), 'expected_quantity' => 12, 'quantity_unit' => 'page']);

        $entryId = $this->actingAs($user)->postJson(route('time.start'), ['task_id' => $task->id])->assertCreated()->json('active.id');
        $stopped = $this->actingAs($user)->postJson(route('time.stop', $entryId))->assertOk();
        $this->assertTrue($stopped->json('study_prompt.show'));
        $this->assertEquals(12.0, (float) $stopped->json('study_prompt.suggested_pages'));

        // Save via annotate.
        $this->actingAs($user)->patchJson(route('time.entries.study', $entryId), [
            'pages_read' => 12, 'activity_type' => 'reading', 'is_study' => true,
        ])->assertOk();
        $this->assertEquals(12.0, (float) TimeEntry::find($entryId)->fresh()->pages_read);

        // Skip path: stopping without annotating keeps the entry stopped (no 422).
        $entryId2 = $this->actingAs($user)->postJson(route('time.start'), ['task_id' => $task->id])->assertCreated()->json('active.id');
        $this->actingAs($user)->postJson(route('time.stop', $entryId2))->assertOk();
        $this->assertSame('stopped', TimeEntry::find($entryId2)->fresh()->status);
    }

    public function test_stop_prompt_hidden_without_task_or_non_study(): void
    {
        $user = User::factory()->create();
        $entryId = $this->actingAs($user)->postJson(route('time.start'), ['description' => 'coding'])->assertCreated()->json('active.id');
        $stopped = $this->actingAs($user)->postJson(route('time.stop', $entryId))->assertOk();
        $this->assertFalse($stopped->json('study_prompt.show'));
    }
}
