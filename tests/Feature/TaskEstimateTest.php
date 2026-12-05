<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Measure\TaskEstimator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaskEstimateTest extends TestCase
{
    use RefreshDatabase;

    private function speedSet(User $user, Task $task, int $n = 3, float $pages = 10, int $minutes = 60): void
    {
        for ($i = 0; $i < $n; $i++) {
            $end = now()->subDays($i + 1);
            TimeEntry::create([
                'user_id' => $user->id,
                'project_id' => $task->project_id,
                'task_id' => $task->id,
                'started_at' => (clone $end)->subMinutes($minutes),
                'ended_at' => $end,
                'duration_seconds' => $minutes * 60,
                'status' => TimeEntry::STATUS_STOPPED,
                'is_study' => true,
                'pages_read' => $pages,
            ]);
        }
    }

    public function test_manual_rate_branch(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice', 'rate_per_hour' => 5]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id, 'volume' => 10]);

        $est = TaskEstimator::estimate($user, $task->fresh());
        $this->assertSame(120, $est['minutes']); // 10 ÷ 5 × 60
        $this->assertSame('measure', $est['source']);
        $this->assertFalse($est['needs_input']);
        $this->assertStringContainsString('10', $est['reason']);
    }

    public function test_checkoff_and_duration_branches(): void
    {
        $user = User::factory()->create();
        $check = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'checkoff', 'minutes_per_unit' => 15]);
        $t1 = Task::factory()->create(['user_id' => $user->id, 'project_id' => $check->id, 'volume' => 2]);
        $this->assertSame(30, TaskEstimator::estimate($user, $t1->fresh())['minutes']);

        $dur = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'duration']);
        $t2 = Task::factory()->create(['user_id' => $user->id, 'project_id' => $dur->id, 'volume' => 45]);
        $this->assertSame(45, TaskEstimator::estimate($user, $t2->fresh())['minutes']);
    }

    public function test_history_branch(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice']); // no rate
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id, 'volume' => 20]);
        $this->speedSet($user, $task); // 10 pages/hour, medium confidence

        $est = TaskEstimator::estimate($user, $task->fresh());
        $this->assertSame('history', $est['source']);
        $this->assertSame(120, $est['minutes']);
        $this->assertFalse($est['needs_input']);
    }

    public function test_estimated_hours_branch_and_needs_input(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'estimated_hours' => 1.5]);
        $est = TaskEstimator::estimate($user, $task->fresh());
        $this->assertSame('task', $est['source']);
        $this->assertSame(90, $est['minutes']);

        $bare = Task::factory()->create(['user_id' => $user->id]);
        $need = TaskEstimator::estimate($user, $bare->fresh());
        $this->assertTrue($need['needs_input']);
        $this->assertNull($need['minutes']);
        $this->assertNull($need['source']);
    }

    public function test_quantity_override_for_split_parts(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice', 'rate_per_hour' => 5]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id, 'volume' => 100]);

        $body = $this->actingAs($user)
            ->getJson(route('plans.tasks.estimate', $task) . '?quantity=30')
            ->assertOk()->json();
        $this->assertSame(360, $body['minutes']); // 30 ÷ 5 × 60
        $this->assertEquals(30.0, $body['quantity']);
        $this->assertFalse($body['needs_input']);
    }

    public function test_endpoint_ownership_403(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($other)->getJson(route('plans.tasks.estimate', $task))->assertForbidden();
        $this->actingAs($other)->postJson(route('plans.tasks.estimate.save', $task), ['volume' => 5])
            ->assertForbidden();
    }

    public function test_save_from_swal_persists_and_suggests_rate(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice']); // no rate
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);

        $body = $this->actingAs($user)->postJson(route('plans.tasks.estimate.save', $task), [
            'volume' => 10, 'minutes' => 60, 'save_on_task' => true,
        ])->assertOk()->json();

        $this->assertSame(10.0, (float) $task->fresh()->volume);
        $this->assertEquals(1.0, (float) $task->fresh()->estimated_hours); // combineEstimate: 60 min → 1.0h
        $this->assertEquals(10.0, $body['suggested_rate']);

        // Empty payload → nothing to save.
        $this->actingAs($user)->postJson(route('plans.tasks.estimate.save', $task), [])
            ->assertStatus(422);

        // Explicit confirm applies the rate on the project.
        $apply = $this->actingAs($user)->postJson(route('plans.tasks.estimate.save', $task), [
            'volume' => 10, 'minutes' => 60, 'save_on_task' => false, 'apply_rate' => true,
        ])->assertOk()->json();
        $this->assertEquals(10.0, $apply['applied_rate']);
        $this->assertEquals(10.0, (float) $project->fresh()->rate_per_hour);
        $this->assertSame('manual', $project->fresh()->rate_source);
    }
}
