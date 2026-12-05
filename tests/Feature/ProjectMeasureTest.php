<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Measure\ProjectMeasureResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProjectMeasureTest extends TestCase
{
    use RefreshDatabase;

    private function profile(array $over = []): array
    {
        return array_merge([
            'measure_kind' => 'reading',
            'rate_per_hour' => 10,
        ], $over);
    }

    public function test_resolver_inherits_from_parent(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id] + $this->profile(['measure_kind' => 'reading']));
        $child = Project::factory()->create(['user_id' => $user->id, 'parent_id' => $root->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $child->id]);

        $res = ProjectMeasureResolver::forTask($task);
        $this->assertNotNull($res);
        $this->assertSame($root->id, $res['project_id']);
        $this->assertSame('reading', $res['kind']);
        $this->assertSame($root->id, $res['source_project']);
    }

    public function test_resolver_chain_cut_by_middle_profile(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id] + $this->profile(['measure_kind' => 'reading']));
        $mid = Project::factory()->create(['user_id' => $user->id, 'parent_id' => $root->id] + $this->profile(['measure_kind' => 'practice', 'rate_per_hour' => 5]));
        $leaf = Project::factory()->create(['user_id' => $user->id, 'parent_id' => $mid->id]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $leaf->id]);

        $res = ProjectMeasureResolver::forTask($task);
        $this->assertSame($mid->id, $res['project_id']);
        $this->assertSame('practice', $res['kind']);
    }

    public function test_resolver_batch_uses_fixed_query_count(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id] + $this->profile());
        $tasks = collect();
        for ($i = 0; $i < 4; $i++) {
            $tasks->push(Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id]));
        }
        DB::enableQueryLog();
        $out = ProjectMeasureResolver::forTasks($tasks);
        $count4 = count(DB::getQueryLog());
        DB::flushQueryLog();

        ProjectMeasureResolver::forTasks($tasks->take(1));
        $count1 = count(DB::getQueryLog());

        $this->assertCount(4, $out);
        $this->assertLessThanOrEqual(3, $count4);
        $this->assertLessThanOrEqual(3, $count1);
        $this->assertSame($count1, $count4);
    }

    public function test_volume_or_null_reading_vs_other(): void
    {
        $user = User::factory()->create();
        $reading = Project::factory()->create(['user_id' => $user->id] + $this->profile(['measure_kind' => 'reading']));
        $practice = Project::factory()->create(['user_id' => $user->id] + $this->profile(['measure_kind' => 'practice']));

        $t1 = Task::factory()->create(['user_id' => $user->id, 'project_id' => $reading->id, 'planned_pages' => 40, 'volume' => null]);
        $this->assertSame(40.0, $t1->fresh()->volumeOrNull());

        $t2 = Task::factory()->create(['user_id' => $user->id, 'project_id' => $practice->id, 'planned_pages' => 40, 'volume' => 7.5]);
        $this->assertSame(7.5, $t2->fresh()->volumeOrNull());

        // Inverse: setVolume stores into the right column.
        $t1->fresh()->setVolume(55);
        $this->assertSame(55.0, (float) $t1->fresh()->planned_pages);
        $t2->fresh()->setVolume(3.25);
        $this->assertSame(3.25, (float) $t2->fresh()->volume);
    }

    public function test_project_validation_rejects_bad_kind_and_rate(): void
    {
        $user = User::factory()->create();
        $payload = ['name' => 'P', 'status' => 'in_progress', 'measure_kind' => 'bogus'];

        $this->actingAs($user)->post(route('projects.store'), $payload)
            ->assertSessionHasErrors('measure_kind');

        $this->actingAs($user)->post(route('projects.store'), [
            'name' => 'P', 'status' => 'in_progress', 'measure_kind' => 'reading', 'rate_per_hour' => -2,
        ])->assertSessionHasErrors('rate_per_hour');

        $this->actingAs($user)->post(route('projects.store'), [
            'name' => 'OK', 'status' => 'in_progress', 'measure_kind' => 'reading',
            'rate_per_hour' => 12,
        ])->assertRedirect();
        $this->assertDatabaseHas('projects', ['name' => 'OK', 'measure_kind' => 'reading']);
    }

    public function test_project_ownership_403(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $owner->id, 'name' => 'Mine']);

        $this->actingAs($other)->get(route('projects.show', $project))->assertForbidden();
        $this->actingAs($other)->get(route('projects.edit', $project))->assertForbidden();
        $this->actingAs($other)->put(route('projects.update', $project), [
            'name' => 'Hijack', 'status' => 'in_progress',
        ])->assertForbidden();
        $this->assertSame('Mine', $project->fresh()->name);
    }

    public function test_quality_bar_coverage_and_rate_warning(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id] + $this->profile(['measure_kind' => 'practice', 'rate_per_hour' => null]));
        Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'volume' => 5]);
        Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'volume' => 3]);
        Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'volume' => null]);
        Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id, 'volume' => null]);

        $html = $this->actingAs($user)->get(route('projects.show', $root))->assertOk()->getContent();
        $this->assertStringContainsString('2/4 (50%)', $html);
        $this->assertStringContainsString(__('Tasks without volume'), $html);
        $this->assertStringContainsString(__('Speed not defined'), $html);
        $this->assertStringContainsString('without_volume=1', $html);
    }
}
