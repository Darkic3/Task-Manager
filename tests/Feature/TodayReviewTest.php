<?php

namespace Tests\Feature;

use App\Models\DayLog;
use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Routine;
use App\Models\RoutineCompletion;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TodayReviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    private function planItem(User $user, array $overrides = []): PlanItem
    {
        $week = WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );

        return PlanItem::create(array_merge([
            'user_id' => $user->id,
            'weekly_plan_id' => $week->id,
            'title' => 'Deep work',
            'date' => today()->toDateString(),
            'decision_status' => PlanItem::DECISION_PENDING,
            'sort_order' => 0,
        ], $overrides));
    }

    public function test_review_endpoint_renders_the_decision_form(): void
    {
        $user = $this->user();
        $project = Project::factory()->create(['user_id' => $user->id]);
        Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id, 'due_date' => today()->toDateString(),
        ]);

        $res = $this->actingAs($user)->getJson(route('planner.today.review', ['date' => today()->toDateString()]));

        $res->assertOk()->assertJson(['ok' => true, 'date' => today()->toDateString()]);
        $html = (string) $res->json('html');
        $this->assertStringContainsString('data-plt-review-form', $html);
        $this->assertStringContainsString('data-review-row', $html);
    }

    public function test_review_endpoint_handles_a_queue_of_past_items(): void
    {
        $user = $this->user();
        $project = Project::factory()->create(['user_id' => $user->id]);
        Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id, 'due_date' => today()->subDay()->toDateString(),
        ]);
        $this->planItem($user, ['date' => today()->subDay()->toDateString()]);

        $res = $this->actingAs($user)->getJson(route('planner.today.review', ['date' => today()->toDateString()]));

        $res->assertOk();
        $html = (string) $res->json('html');
        $this->assertStringContainsString('data-review-row', $html);
        /* The past plan item and the overdue task both reach the queue. */
        $this->assertStringContainsString('Deep work', $html);
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'data-review-row'));
    }

    public function test_completed_past_items_never_reach_the_review_queue(): void
    {
        $user = $this->user();
        $yesterday = today()->subDay()->toDateString();
        $this->planItem($user, ['title' => 'Already done item', 'date' => $yesterday, 'execution_status' => PlanItem::EXEC_COMPLETED]);
        $doneTask = Task::factory()->create([
            'user_id' => $user->id, 'title' => 'Finished task', 'status' => 'completed', 'due_date' => $yesterday, 'project_id' => null,
        ]);
        $this->planItem($user, ['title' => 'Linked done item', 'date' => $yesterday, 'task_id' => $doneTask->id]);
        $this->planItem($user, ['title' => 'Still partial', 'date' => $yesterday, 'execution_status' => PlanItem::EXEC_PARTIAL]);
        $this->planItem($user, ['title' => 'Done today item', 'date' => today()->toDateString(), 'execution_status' => PlanItem::EXEC_COMPLETED]);
        Task::factory()->create([
            'user_id' => $user->id, 'title' => 'Open task', 'status' => 'to_do', 'due_date' => $yesterday, 'project_id' => null,
        ]);

        $html = (string) $this->actingAs($user)
            ->getJson(route('planner.today.review', ['date' => today()->toDateString()]))
            ->assertOk()->json('html');

        $this->assertStringNotContainsString('Already done item', $html);
        $this->assertStringNotContainsString('Linked done item', $html);
        $this->assertStringNotContainsString('Finished task', $html);
        $this->assertStringNotContainsString('Done today item', $html);
        $this->assertStringContainsString('Still partial', $html);
        $this->assertStringContainsString('Open task', $html);

        $queue = $this->actingAs($user)
            ->getJson(route('planner.today.fragment', ['date' => today()->toDateString()]))
            ->assertOk()->json('decision_queue');
        $this->assertSame(1, (int) $queue['unresolved_items']);
        $this->assertSame(1, (int) $queue['overdue_tasks']);
        $this->assertSame(2, (int) $queue['total']);
    }

    public function test_task_reschedule_is_applied_and_idempotent(): void
    {
        $user = $this->user();
        $task = Task::factory()->create(['user_id' => $user->id, 'due_date' => today()->toDateString()]);

        $this->actingAs($user)->postJson(route('planner.today.review.apply'), [
            'date' => today()->toDateString(),
            'items' => [['kind' => 'task', 'id' => $task->id, 'action' => 'tomorrow']],
        ])->assertOk()->assertJson(['ok' => true, 'applied' => 1, 'skipped' => 0]);

        $this->assertSame(today()->addDay()->toDateString(), $task->fresh()->due_date->toDateString());

        $this->actingAs($user)->postJson(route('planner.today.review.apply'), [
            'date' => today()->toDateString(),
            'items' => [['kind' => 'task', 'id' => $task->id, 'action' => 'tomorrow']],
        ])->assertOk()->assertJson(['applied' => 0, 'skipped' => 1]);

        $this->assertSame(today()->addDay()->toDateString(), $task->fresh()->due_date->toDateString());
    }

    public function test_plan_backlog_is_applied_and_idempotent(): void
    {
        $user = $this->user();
        $item = $this->planItem($user);

        $this->actingAs($user)->postJson(route('planner.today.review.apply'), [
            'date' => today()->toDateString(),
            'items' => [['kind' => 'plan', 'id' => $item->id, 'action' => 'backlog']],
        ])->assertOk()->assertJson(['applied' => 1]);

        $this->assertSame(PlanItem::DECISION_BACKLOG, $item->fresh()->decision_status);

        $this->actingAs($user)->postJson(route('planner.today.review.apply'), [
            'date' => today()->toDateString(),
            'items' => [['kind' => 'plan', 'id' => $item->id, 'action' => 'backlog']],
        ])->assertOk()->assertJson(['applied' => 0, 'skipped' => 1]);
    }

    public function test_routine_skip_is_recorded_once(): void
    {
        $user = $this->user();
        $routine = Routine::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->postJson(route('planner.today.review.apply'), [
            'date' => today()->toDateString(),
            'items' => [['kind' => 'routine', 'id' => $routine->id, 'action' => 'skip']],
        ])->assertOk()->assertJson(['applied' => 1]);

        $this->assertSame(1, RoutineCompletion::where('routine_id', $routine->id)
            ->where('status', RoutineCompletion::STATUS_SKIPPED)->count());

        $this->actingAs($user)->postJson(route('planner.today.review.apply'), [
            'date' => today()->toDateString(),
            'items' => [['kind' => 'routine', 'id' => $routine->id, 'action' => 'skip']],
        ])->assertOk()->assertJson(['applied' => 0, 'skipped' => 1]);

        $this->assertSame(1, RoutineCompletion::where('routine_id', $routine->id)
            ->where('status', RoutineCompletion::STATUS_SKIPPED)->count());
    }

    public function test_reflection_is_saved_from_the_review(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson(route('planner.today.review.apply'), [
            'date' => today()->toDateString(),
            'items' => [],
            'reflection' => 'A calm day.',
        ])->assertOk();

        $this->assertDatabaseHas('day_logs', [
            'user_id' => $user->id,
            'kind' => DayLog::KIND_JOURNAL,
            'note' => 'A calm day.',
        ]);
    }

    public function test_task_dismiss_marks_failed_and_clears_the_day(): void
    {
        $user = $this->user();
        $task = Task::factory()->create(['user_id' => $user->id, 'due_date' => today()->toDateString()]);

        $this->actingAs($user)->postJson(route('planner.today.review.apply'), [
            'date' => today()->toDateString(),
            'items' => [['kind' => 'task', 'id' => $task->id, 'action' => 'cancel']],
        ])->assertOk()->assertJson(['applied' => 1]);

        $task->refresh();
        $this->assertNotNull($task->failed_at);
        $this->assertNull($task->due_date);
    }

    public function test_decision_queue_strip_appears_for_overdue_work(): void
    {
        $user = $this->user();
        $project = Project::factory()->create(['user_id' => $user->id]);
        Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id, 'due_date' => today()->subDay(),
        ]);

        $html = (string) $this->actingAs($user)
            ->getJson(route('planner.today.fragment', ['date' => today()->toDateString()]))
            ->assertOk()->json('html');

        $this->assertStringContainsString('pl-today-queue', $html);
        $this->assertStringContainsString('data-plt-open-review', $html);
    }

    public function test_review_rejects_a_foreign_item(): void
    {
        $user = $this->user();
        $other = User::factory()->create();
        $foreign = Task::factory()->create(['user_id' => $other->id]);

        $this->actingAs($user)->postJson(route('planner.today.review.apply'), [
            'date' => today()->toDateString(),
            'items' => [['kind' => 'task', 'id' => $foreign->id, 'action' => 'tomorrow']],
        ])->assertForbidden();
    }
}
