<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudyProgressTest extends TestCase
{
    use RefreshDatabase;

    private function studyEntry(User $user, Task $task, float $pages, int $minutes, $at = null): TimeEntry
    {
        $end = $at ? Carbon::parse($at) : now();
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

    public function test_task_progress_58_33_example(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 12, 'status' => 'in_progress']);

        $this->studyEntry($user, $task, 4, 20);
        $this->studyEntry($user, $task, 3, 18);

        $task = $task->fresh();
        $this->assertEquals(7.0, $task->actualStudyPages());
        $this->assertSame(2280, $task->actualStudySeconds());
        $this->assertEquals(5.0, $task->remainingStudyPages());
        $this->assertEquals(58.33, $task->studyProgressPercent());
    }

    public function test_extra_pages_beyond_target_capped_but_preserved(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 10]);

        $this->studyEntry($user, $task, 14, 60);

        $this->assertEquals(14.0, $task->fresh()->actualStudyPages());
        $this->assertEquals(0.0, $task->fresh()->remainingStudyPages());
        $this->assertEquals(100.0, $task->fresh()->studyProgressPercent());
    }

    public function test_unknown_target_returns_null_progress(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => null]);

        $this->studyEntry($user, $task, 5, 30);

        $this->assertNull($task->fresh()->studyProgressPercent());
        $this->assertNull($task->fresh()->remainingStudyPages());
        $this->assertEquals(5.0, $task->fresh()->actualStudyPages());
    }

    public function test_parent_progress_without_double_counting(): void
    {
        $user = User::factory()->create();
        $parent = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => null]);
        $a = Task::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id, 'planned_pages' => 10]);
        $b = Task::factory()->create(['user_id' => $user->id, 'parent_id' => $parent->id, 'planned_pages' => 10]);

        $this->studyEntry($user, $a, 5, 30);
        $this->studyEntry($user, $b, 5, 30);

        $parent = $parent->fresh();
        $this->assertEquals(10.0, $parent->actualStudyPages());
        $this->assertEquals(20.0, $parent->subtreePlannedPages());
        $this->assertEquals(50.0, $parent->studyProgressPercent());
        // Legacy status-based progress unchanged (both children to_do → 0).
        $this->assertEquals(0.0, $parent->progressPercent());
    }

    public function test_multilevel_hierarchy_counts_exactly_once(): void
    {
        // Book → Chapter → Task → Subtask, sessions at every level incl. legacy parent-direct.
        $user = User::factory()->create();
        $book = Project::factory()->create(['user_id' => $user->id, 'name' => 'Book']);
        $chapter = Project::factory()->create(['user_id' => $user->id, 'parent_id' => $book->id, 'name' => 'Chapter']);

        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $chapter->id, 'planned_pages' => 20,
        ]);
        $sub1 = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $chapter->id,
            'parent_id' => $task->id, 'planned_pages' => 10,
        ]);
        $sub2 = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $chapter->id,
            'parent_id' => $task->id, 'planned_pages' => 10,
        ]);

        // Legacy: direct session on $task recorded BEFORE it had children.
        $this->studyEntry($user, $task, 4, 20);
        $this->studyEntry($user, $sub1, 5, 30);
        $this->studyEntry($user, $sub2, 3, 18);

        $task = $task->fresh();
        // All three rows counted exactly once each at task level.
        $this->assertEquals(12.0, $task->actualStudyPages());
        $this->assertSame(20 + 30 + 18, (int) floor($task->actualStudySeconds() / 60));
        $this->assertTrue($task->hasLegacyParentDirectSessions());

        // Chapter/project rollup via task ids: same 12 pages, not doubled.
        $taskIds = Task::where('user_id', $user->id)
            ->where('project_id', $chapter->id)->pluck('id')->all();
        $chapterPages = (float) TimeEntry::whereIn('task_id', $taskIds)
            ->where('status', TimeEntry::STATUS_STOPPED)->where('is_study', true)
            ->sum('pages_read');
        $this->assertEquals(12.0, round($chapterPages, 1));

        // Each leaf counted once at its own level too.
        $this->assertEquals(5.0, $sub1->fresh()->actualStudyPages());
        $this->assertEquals(3.0, $sub2->fresh()->actualStudyPages());
    }

    public function test_non_study_task_progress_unchanged(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'status' => 'in_progress', 'weight' => 5]);

        $this->assertEquals(50.0, $task->progressPercent());
        $this->assertEquals(5.0, $task->pages());
        $this->assertNull($task->fresh()->studyProgressPercent());
    }

    public function test_backward_compat_historical_rows_excluded(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create(['user_id' => $user->id, 'planned_pages' => 10, 'weight' => 7]);

        TimeEntry::create([
            'user_id' => $user->id, 'task_id' => $task->id,
            'status' => TimeEntry::STATUS_STOPPED,
            'started_at' => now()->subHour(), 'ended_at' => now()->subMinutes(30),
            'duration_seconds' => 1800, 'is_study' => false, 'pages_read' => null,
        ]);

        $this->assertEquals(0.0, $task->fresh()->actualStudyPages());
        $this->assertSame(0, $task->fresh()->actualStudySeconds());
        // Legacy weight semantics intact.
        $this->assertEquals(7.0, $task->fresh()->pages());
    }
}
