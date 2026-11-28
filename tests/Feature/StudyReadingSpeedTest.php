<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Reports\StudyReadingSpeedService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudyReadingSpeedTest extends TestCase
{
    use RefreshDatabase;

    private function entry(User $user, Task $task, ?float $pages, int $minutes, int $daysAgo = 0): TimeEntry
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
        ]);
    }

    public function test_median_speed_example(): void
    {
        // 30 pages in 2 hours → 15 p/h.
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);

        $this->entry($user, $task, 15, 60);
        $this->entry($user, $task, 15, 60);

        $speed = StudyReadingSpeedService::forProject($project);

        $this->assertTrue($speed['reliable']);
        $this->assertEquals(15.0, $speed['pages_per_hour']);
        $this->assertSame(2, $speed['sessions_used']);
        $this->assertEquals(30.0, $speed['total_pages']);
        $this->assertSame(120, $speed['total_minutes']);
    }

    public function test_median_robust_to_outlier(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);

        // Rates: 10, 12, 14, 100 (outlier) → median 13.
        $this->entry($user, $task, 10, 60);
        $this->entry($user, $task, 12, 60);
        $this->entry($user, $task, 14, 60);
        $this->entry($user, $task, 100, 60);

        $speed = StudyReadingSpeedService::forProject($project);

        $this->assertTrue($speed['reliable']);
        $this->assertEquals(13.0, $speed['pages_per_hour']);
    }

    public function test_insufficient_data_returns_unreliable(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);

        $this->entry($user, $task, 5, 10);

        $speed = StudyReadingSpeedService::forProject($project);

        $this->assertFalse($speed['reliable']);
        $this->assertNull($speed['pages_per_hour']);
        $this->assertSame('insufficient_data', $speed['reason']);
    }

    public function test_zero_page_sessions_count_for_time_not_speed(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);

        $this->entry($user, $task, 12, 60);
        $this->entry($user, $task, 12, 60);
        $this->entry($user, $task, 0, 60, 1); // review session

        $speed = StudyReadingSpeedService::forProject($project);

        $this->assertTrue($speed['reliable']);
        $this->assertSame(2, $speed['sessions_used']); // zero-page excluded from samples
        $this->assertSame(3, $speed['total_sessions']);
        $this->assertSame(180, $speed['total_minutes']); // but included in duration
    }

    public function test_excludes_unrelated_and_active_entries(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id]);

        $this->entry($user, $task, 12, 60);
        $this->entry($user, $task, 12, 60);

        // Non-study entry with same duration must not affect speed.
        TimeEntry::create([
            'user_id' => $user->id, 'task_id' => $task->id,
            'status' => TimeEntry::STATUS_STOPPED,
            'started_at' => now()->subHours(3), 'ended_at' => now()->subHours(2),
            'duration_seconds' => 3600, 'is_study' => false, 'pages_read' => 100,
        ]);
        // Running study entry must not count.
        TimeEntry::create([
            'user_id' => $user->id, 'task_id' => $task->id,
            'status' => TimeEntry::STATUS_RUNNING, 'started_at' => now()->subMinutes(10),
            'is_study' => true, 'pages_read' => 50,
        ]);

        $speed = StudyReadingSpeedService::forProject($project);

        $this->assertEquals(12.0, $speed['pages_per_hour']);
        $this->assertSame(2, $speed['sessions_used']);
    }
}
