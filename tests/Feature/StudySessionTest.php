<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudySessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_study_session(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 12]);

        $response = $this->postJson(route('study-sessions.store'), [
            'task_id' => $task->id,
            'pages_read' => 4,
            'duration_minutes' => 20,
        ]);

        $response->assertCreated()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('time_entries', [
            'task_id' => $task->id, 'is_study' => true, 'pages_read' => 4,
            'duration_seconds' => 1200, 'status' => TimeEntry::STATUS_STOPPED,
        ]);
    }

    public function test_multiple_sessions_aggregate(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 12]);

        $this->postJson(route('study-sessions.store'), [
            'task_id' => $task->id, 'pages_read' => 4, 'duration_minutes' => 20,
        ])->assertCreated();
        $this->postJson(route('study-sessions.store'), [
            'task_id' => $task->id, 'pages_read' => 3, 'duration_minutes' => 18,
        ])->assertCreated();

        $this->assertEquals(7.0, $task->fresh()->actualStudyPages());
        $this->assertSame(2280, $task->fresh()->actualStudySeconds());
        $this->assertEquals(5.0, $task->fresh()->remainingStudyPages());
        $this->assertEquals(58.33, $task->fresh()->studyProgressPercent());
    }

    public function test_validation_and_authorization(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($user);

        $task = Task::factory()->create(['user_id' => $user->id]);
        $foreign = Task::factory()->create(['user_id' => $other->id]);

        $this->postJson(route('study-sessions.store'), ['task_id' => $task->id, 'pages_read' => -1])
            ->assertUnprocessable();
        $this->postJson(route('study-sessions.store'), ['task_id' => $task->id, 'duration_minutes' => -5])
            ->assertUnprocessable();
        $this->postJson(route('study-sessions.store'), ['task_id' => $foreign->id, 'pages_read' => 2])
            ->assertForbidden();
        $this->postJson(route('study-sessions.store'), ['task_id' => $task->id])
            ->assertUnprocessable(); // empty session rejected
    }

    public function test_parent_with_children_rejects_new_sessions(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $parent = Task::factory()->create(['user_id' => $user->id]);
        $child = Task::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id]);

        $this->postJson(route('study-sessions.store'), ['task_id' => $parent->id, 'pages_read' => 2])
            ->assertUnprocessable();

        $this->postJson(route('study-sessions.store'), ['task_id' => $child->id, 'pages_read' => 2, 'duration_minutes' => 10])
            ->assertCreated();
    }

    public function test_annotate_timer_entry_preserves_duration(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $task = Task::factory()->create(['user_id' => $user->id]);
        $entry = TimeEntry::create([
            'user_id' => $user->id, 'task_id' => $task->id,
            'status' => TimeEntry::STATUS_STOPPED,
            'started_at' => now()->subMinutes(30), 'ended_at' => now(),
            'duration_seconds' => 1800,
        ]);

        $this->patchJson(route('time.entries.study', $entry), ['pages_read' => 5, 'activity_type' => 'reading'])
            ->assertOk();

        $fresh = $entry->fresh();
        $this->assertSame(1800, (int) $fresh->duration_seconds); // never overwritten
        $this->assertTrue((bool) $fresh->is_study);
        $this->assertEquals(5, (float) $fresh->pages_read);
    }

    public function test_zero_page_session_counts_for_time_not_speed(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 10]);

        $this->postJson(route('study-sessions.store'), [
            'task_id' => $task->id, 'pages_read' => 0, 'duration_minutes' => 25,
            'activity_type' => 'review',
        ])->assertCreated();

        $this->assertEquals(0.0, $task->fresh()->actualStudyPages());
        $this->assertSame(1500, $task->fresh()->actualStudySeconds());
    }

    public function test_running_and_non_study_entries_excluded(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 10]);

        TimeEntry::create([
            'user_id' => $user->id, 'task_id' => $task->id,
            'status' => TimeEntry::STATUS_RUNNING, 'started_at' => now()->subMinutes(10),
            'is_study' => true, 'pages_read' => 99, 'duration_seconds' => 600,
        ]);
        TimeEntry::create([
            'user_id' => $user->id, 'task_id' => $task->id,
            'status' => TimeEntry::STATUS_STOPPED,
            'started_at' => now()->subHour(), 'ended_at' => now()->subMinutes(30),
            'duration_seconds' => 1800, 'is_study' => false, 'pages_read' => null,
        ]);

        $this->assertEquals(0.0, $task->fresh()->actualStudyPages());
        $this->assertSame(0, $task->fresh()->actualStudySeconds());
    }

    public function test_manual_and_timer_workflows_compatible(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 20]);

        // Manual entry via study endpoint.
        $this->postJson(route('study-sessions.store'), [
            'task_id' => $task->id, 'pages_read' => 5, 'duration_minutes' => 30,
        ])->assertCreated();

        // Timer entry stopped, then annotated with pages.
        $task3 = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 20]);
        $timer = TimeEntry::create([
            'user_id' => $user->id, 'task_id' => $task3->id,
            'status' => TimeEntry::STATUS_RUNNING, 'started_at' => now()->subMinutes(20),
        ]);
        $this->postJson(route('planner.tasks.complete-study', $task3), ['pages' => 6])->assertOk();
        // completeStudy completes the task; use a fresh timer task for annotate check.
        $task2 = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 20]);
        $timer2 = TimeEntry::create([
            'user_id' => $user->id, 'task_id' => $task2->id,
            'status' => TimeEntry::STATUS_STOPPED,
            'started_at' => now()->subMinutes(20), 'ended_at' => now(),
            'duration_seconds' => 1200,
        ]);
        $this->patchJson(route('time.entries.study', $timer2), ['pages_read' => 6])->assertOk();

        $this->assertEquals(5.0, $task->fresh()->actualStudyPages());
        $this->assertEquals(6.0, $task2->fresh()->actualStudyPages());
    }
}
