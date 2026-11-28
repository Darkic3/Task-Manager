<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Reports\ReportRange;
use App\Services\Reports\StudyReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudyReportSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_totals_reported_alongside_legacy(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id,
            'status' => 'completed', 'completed_at' => now(), 'weight' => 10,
            'planned_pages' => 10,
        ]);
        TimeEntry::create([
            'user_id' => $user->id, 'project_id' => $project->id, 'task_id' => $task->id,
            'status' => TimeEntry::STATUS_STOPPED,
            'started_at' => now()->subHour(), 'ended_at' => now()->subMinutes(30),
            'duration_seconds' => 1800, 'is_study' => true, 'pages_read' => 7,
        ]);

        $range = ReportRange::fromRequest('week', null, null);
        $study = StudyReportService::summarize($user->id, $range->from, $range->to);

        // Legacy weight-based keys unchanged.
        $this->assertEquals(10.0, $study['pages_completed']);
        $this->assertSame(1800, $study['minutes_total']);
        // New session keys.
        $this->assertEquals(7.0, $study['session_pages_completed']);
        $this->assertSame(1800, $study['session_minutes_total']);
        $row = collect($study['rows'])->firstWhere('project_id', $project->id);
        $this->assertEquals(7.0, $row['session_pages_in_range']);
        $this->assertSame(1800, $row['session_minutes_in_range']);
    }

    public function test_outcome_reattribution_moves_session_totals(): void
    {
        $user = User::factory()->create();
        $a = Project::factory()->create(['user_id' => $user->id, 'name' => 'A']);
        $b = Project::factory()->create(['user_id' => $user->id, 'name' => 'B']);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $a->id]);
        $entry = TimeEntry::create([
            'user_id' => $user->id, 'project_id' => $a->id, 'task_id' => $task->id,
            'status' => TimeEntry::STATUS_STOPPED,
            'started_at' => now()->subHour(), 'ended_at' => now()->subMinutes(30),
            'duration_seconds' => 1800, 'is_study' => true, 'pages_read' => 6,
        ]);

        $range = ReportRange::fromRequest('week', null, null);
        $before = StudyReportService::summarize($user->id, $range->from, $range->to);
        $rowA = collect($before['rows'])->firstWhere('project_id', $a->id);
        $this->assertEquals(6.0, $rowA['session_pages_in_range']);

        // Simulate TimeEntryOutcomeService re-target: move entry to project B.
        $entry->update(['project_id' => $b->id, 'task_id' => null]);

        $after = StudyReportService::summarize($user->id, $range->from, $range->to);
        $rowA2 = collect($after['rows'])->firstWhere('project_id', $a->id);
        $rowB = collect($after['rows'])->firstWhere('project_id', $b->id);
        $this->assertEquals(0.0, (float) ($rowA2['session_pages_in_range'] ?? 0.0));
        $this->assertEquals(6.0, $rowB['session_pages_in_range']);
    }

    public function test_complete_study_duration_conflict_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'status' => 'in_progress']);
        $entry = TimeEntry::create([
            'user_id' => $user->id, 'task_id' => $task->id,
            'status' => TimeEntry::STATUS_RUNNING, 'started_at' => now()->subMinutes(25),
        ]);

        // Timer will record ~25min; supplying 5min conflicts → 422, timer data kept.
        $this->postJson(route('planner.tasks.complete-study', $task), [
            'pages' => 5, 'duration_minutes' => 5,
        ])->assertUnprocessable();

        $fresh = $entry->fresh();
        $this->assertSame(TimeEntry::STATUS_STOPPED, $fresh->status);
        $this->assertGreaterThan(1000, (int) $fresh->duration_seconds);
    }

    public function test_complete_study_without_timer_creates_new_entry(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $task = Task::factory()->create(['user_id' => $user->id, 'status' => 'to_do', 'planned_pages' => 8]);

        $response = $this->postJson(route('planner.tasks.complete-study', $task), [
            'pages' => 5, 'duration_minutes' => 20,
        ])->assertOk();

        $this->assertDatabaseHas('time_entries', [
            'task_id' => $task->id, 'is_study' => true,
            'pages_read' => 5, 'duration_seconds' => 1200,
        ]);
        // Weight untouched.
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'weight' => $task->weight]);
        $this->assertNotNull($response->json('study_entry_id'));
    }
}
