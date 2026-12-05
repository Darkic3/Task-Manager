<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectRateStat;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\Goals\GoalCache;
use App\Services\Measure\ProjectRateStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectRateStatsTest extends TestCase
{
    use RefreshDatabase;

    private function entry(User $user, Task $task, float $pages, int $seconds): TimeEntry
    {
        return TimeEntry::create([
            'user_id' => $user->id,
            'project_id' => $task->project_id,
            'task_id' => $task->id,
            'started_at' => now()->subHours(3),
            'ended_at' => now()->subHours(3)->addSeconds($seconds),
            'duration_seconds' => $seconds,
            'status' => TimeEntry::STATUS_STOPPED,
            'is_study' => true,
            'pages_read' => $pages,
        ]);
    }

    /** Practice sample: volume units + one stopped entry, then complete. */
    private function completePractice(User $user, Project $project, float $volume, int $seconds = 3600): Task
    {
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id, 'volume' => $volume, 'status' => 'to_do',
        ]);
        $this->entry($user, $task, $volume, $seconds);
        $task->update(['status' => 'completed']);

        return $task->fresh();
    }

    public function test_incremental_matches_recompute(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice']);
        for ($i = 0; $i < 3; $i++) {
            $this->completePractice($user, $project, 10);
        }

        $inc = ProjectRateStat::where('project_id', $project->id)->firstOrFail();
        $this->assertSame(3, (int) $inc->sample_count);
        $this->assertEquals(30.0, (float) $inc->units_sum);
        $this->assertSame(10800, (int) $inc->seconds_sum);

        $inc->delete();
        $re = ProjectRateStatsService::recompute($project->fresh());
        $this->assertSame(3, (int) $re->sample_count);
        $this->assertEquals(30.0, (float) $re->units_sum);
        $this->assertSame(10800, (int) $re->seconds_sum);
        $this->assertFalse((bool) $re->is_stale);
    }

    public function test_threshold_five_samples(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice']);
        for ($i = 0; $i < 4; $i++) {
            $this->completePractice($user, $project, 10);
        }

        $html = $this->actingAs($user)->get(route('projects.show', $project))->assertOk()->getContent();
        $this->assertStringContainsString('1 more tasks to suggestion', $html);
        $this->assertStringNotContainsString('Apply as project speed', $html);

        $this->completePractice($user, $project, 10);
        $html2 = $this->actingAs($user)->get(route('projects.show', $project))->assertOk()->getContent();
        $this->assertStringContainsString('Apply as project speed', $html2);
        $this->assertStringContainsString('based on 5 tasks', $html2);
    }

    public function test_fifteen_percent_threshold(): void
    {
        $user = User::factory()->create();
        // Suggested rate will be exactly 10/hour.
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice', 'rate_per_hour' => 20]);
        for ($i = 0; $i < 5; $i++) {
            $this->completePractice($user, $project, 10);
        }

        // 100% off → suggestion shown.
        $html = $this->actingAs($user)->get(route('projects.show', $project))->assertOk()->getContent();
        $this->assertStringContainsString('Apply as project speed', $html);

        // Within 15% → up to date, no apply button.
        $project->update(['rate_per_hour' => 10]);
        $html2 = $this->actingAs($user)->get(route('projects.show', $project))->assertOk()->getContent();
        $this->assertStringNotContainsString('Apply as project speed', $html2);
        $this->assertStringContainsString('up to date', $html2);
    }

    public function test_outlier_dropped_on_recompute(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice']);
        for ($i = 0; $i < 5; $i++) {
            $this->completePractice($user, $project, 10, 3600); // 10/h
        }
        $this->completePractice($user, $project, 100, 3600); // 100/h > 5×median → outlier

        $re = ProjectRateStatsService::recompute($project->fresh());
        $this->assertSame(5, (int) $re->sample_count);
        $this->assertEquals(50.0, (float) $re->units_sum);
    }

    public function test_stale_after_edit_and_reopen(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice']);
        $task = $this->completePractice($user, $project, 10);
        $this->assertFalse((bool) ProjectRateStat::where('project_id', $project->id)->first()->is_stale);

        // Editing the entry after completion marks stale.
        $entry = TimeEntry::where('task_id', $task->id)->firstOrFail();
        $entry->update(['pages_read' => 12]);
        $this->assertTrue((bool) ProjectRateStat::where('project_id', $project->id)->first()->is_stale);

        // Lazy recompute on profile open clears it.
        ProjectRateStatsService::recompute($project->fresh());
        $this->assertFalse((bool) ProjectRateStat::where('project_id', $project->id)->first()->is_stale);

        // Reopening the task marks stale again.
        $task->update(['status' => 'in_progress']);
        $this->assertTrue((bool) ProjectRateStat::where('project_id', $project->id)->first()->is_stale);
    }

    public function test_profile_page_query_count_stable(): void
    {
        $user = User::factory()->create();
        $small = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice']);
        for ($i = 0; $i < 3; $i++) {
            $this->completePractice($user, $small, 10);
        }
        $big = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice']);
        for ($i = 0; $i < 8; $i++) {
            $this->completePractice($user, $big, 10);
        }

        DB::enableQueryLog();
        $this->actingAs($user)->get(route('projects.show', $small))->assertOk();
        $countSmall = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->actingAs($user)->get(route('projects.show', $big))->assertOk();
        $countBig = count(DB::getQueryLog());

        $this->assertLessThanOrEqual(3, abs($countBig - $countSmall));
    }

    public function test_apply_and_dismiss(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice']);
        for ($i = 0; $i < 5; $i++) {
            $this->completePractice($user, $project, 10, 3600); // suggested 10/h
        }

        $before = GoalCache::version($user->id);
        $this->actingAs($user)->post(route('projects.rate.apply', $project))->assertRedirect();
        $project->refresh();
        $this->assertEquals(10.0, (float) $project->rate_per_hour);
        $this->assertSame('suggestion', $project->rate_source);
        $this->assertNotNull($project->rate_updated_at);
        $this->assertSame($before + 1, GoalCache::version($user->id));
        $this->assertSame(5, (int) ProjectRateStat::where('project_id', $project->id)->first()->last_suggested_count);

        // Cool-down: no suggestion until +5 more samples.
        $html = $this->actingAs($user)->get(route('projects.show', $project))->assertOk()->getContent();
        $this->assertStringNotContainsString('Apply as project speed', $html);

        // Dismiss path on a fresh project.
        $user2 = User::factory()->create();
        $p2 = Project::factory()->create(['user_id' => $user2->id, 'measure_kind' => 'practice']);
        for ($i = 0; $i < 5; $i++) {
            $this->completePractice($user2, $p2, 10, 3600);
        }
        $this->actingAs($user2)->post(route('projects.rate.dismiss', $p2))->assertRedirect();
        $this->assertSame(5, (int) ProjectRateStat::where('project_id', $p2->id)->first()->last_suggested_count);
        $html2 = $this->actingAs($user2)->get(route('projects.show', $p2))->assertOk()->getContent();
        $this->assertStringNotContainsString('Apply as project speed', $html2);
    }

    public function test_rate_ownership_403(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $owner->id, 'measure_kind' => 'practice']);

        $this->actingAs($other)->post(route('projects.rate.apply', $project))->assertForbidden();
        $this->actingAs($other)->post(route('projects.rate.dismiss', $project))->assertForbidden();
    }

    public function test_artisan_command_recomputes_stale(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'measure_kind' => 'practice']);
        $this->completePractice($user, $project, 10);
        ProjectRateStat::where('project_id', $project->id)->update(['is_stale' => true]);

        $this->artisan('measures:recompute-rates')->assertSuccessful();
        $this->assertFalse((bool) ProjectRateStat::where('project_id', $project->id)->first()->is_stale);
    }
}
