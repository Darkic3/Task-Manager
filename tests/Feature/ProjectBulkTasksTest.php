<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProjectBulkTasksTest extends TestCase
{
    use RefreshDatabase;

    private function project(User $user, array $over = []): Project
    {
        return Project::factory()->create(array_merge([
            'user_id' => $user->id,
            'measure_kind' => 'practice',
            'rate_per_hour' => 5,
        ], $over));
    }

    public function test_preview_parses_three_level_indentation(): void
    {
        $user = User::factory()->create();
        $project = $this->project($user);
        $content = implode("\n", [
            'Chapter 1 | 20',
            '  Lesson 1.1 | 8 | 30',
            '    Point A | 3',
            '- Lesson 1.2 | 12',
            'Chapter 2',
        ]);

        $res = $this->actingAs($user)->postJson(route('projects.bulk-tasks.preview', $project), ['content' => $content])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('errors', []);

        $body = $res->json();
        $this->assertSame(5, $body['total']);
        $this->assertEquals(43.0, $body['total_volume']);
        $this->assertSame(1, $body['without_volume']); // Chapter 2
        $this->assertCount(2, $body['nodes']); // two roots
        $ch1 = $body['nodes'][0];
        $this->assertSame('Chapter 1', $ch1['title']);
        $this->assertCount(2, $ch1['children']); // Lesson 1.1 + dash Lesson 1.2
        $this->assertCount(1, $ch1['children'][0]['children']); // Point A
        $this->assertSame('Point A', $ch1['children'][0]['children'][0]['title']);
    }

    public function test_preview_format_errors_carry_line_numbers(): void
    {
        $user = User::factory()->create();
        $project = $this->project($user);
        $content = implode("\n", [
            'Good | 5',
            'Bad volume | abc',
            '| 5',
            'Too | many | columns | here',
        ]);

        $body = $this->actingAs($user)->postJson(route('projects.bulk-tasks.preview', $project), ['content' => $content])
            ->assertOk()->json();
        $lines = array_column($body['errors'], 'line');
        $this->assertContains(2, $lines);
        $this->assertContains(3, $lines);
        $this->assertContains(4, $lines);
    }

    public function test_cap_300_lines(): void
    {
        $user = User::factory()->create();
        $project = $this->project($user);
        $content = implode("\n", array_map(fn ($i) => "Task $i | 1", range(1, 301)));

        $preview = $this->actingAs($user)->postJson(route('projects.bulk-tasks.preview', $project), ['content' => $content])
            ->assertOk()->json();
        $this->assertSame('cap', $preview['errors'][0]['code'] ?? null);

        $this->actingAs($user)->postJson(route('projects.bulk-tasks.store', $project), ['content' => $content])
            ->assertStatus(422);
        $this->assertSame(0, Task::where('user_id', $user->id)->count());
    }

    public function test_store_transaction_creates_nothing_on_error(): void
    {
        $user = User::factory()->create();
        $project = $this->project($user);

        $this->actingAs($user)->postJson(route('projects.bulk-tasks.store', $project), [
            'content' => "Good | 5\nBad | abc",
        ])->assertStatus(422);
        $this->assertSame(0, Task::where('user_id', $user->id)->count());
    }

    public function test_store_volume_reading_vs_other(): void
    {
        $user = User::factory()->create();
        $reading = $this->project($user, ['measure_kind' => 'reading', 'rate_per_hour' => 10]);
        $practice = $this->project($user, ['measure_kind' => 'practice']);

        $this->actingAs($user)->postJson(route('projects.bulk-tasks.store', $reading), [
            'content' => 'R1 | 40',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();
        $t = Task::where('project_id', $reading->id)->firstOrFail();
        $this->assertSame(40.0, (float) $t->planned_pages);
        $this->assertNull($t->volume);

        $this->actingAs($user)->postJson(route('projects.bulk-tasks.store', $practice), [
            'content' => 'P1 | 7.5',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();
        $p = Task::where('project_id', $practice->id)->firstOrFail();
        $this->assertSame(7.5, (float) $p->volume);
    }

    public function test_parent_links_and_sort_order(): void
    {
        $user = User::factory()->create();
        $project = $this->project($user);

        $this->actingAs($user)->postJson(route('projects.bulk-tasks.store', $project), [
            'content' => "Root | 10\n  Child | 4",
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();

        $root = Task::where('project_id', $project->id)->whereNull('parent_id')->firstOrFail();
        $child = Task::where('project_id', $project->id)->whereNotNull('parent_id')->firstOrFail();
        $this->assertSame($root->id, (int) $child->parent_id);
        $this->assertSame($user->id, (int) $child->user_id);
        $this->assertSame(0, (int) $root->sort_order);
    }

    public function test_ownership_403(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $project = $this->project($owner);

        $this->actingAs($other)->get(route('projects.bulk-tasks.create', $project))->assertForbidden();
        $this->actingAs($other)->postJson(route('projects.bulk-tasks.preview', $project), ['content' => 'A | 1'])->assertForbidden();
        $this->actingAs($other)->postJson(route('projects.bulk-tasks.store', $project), ['content' => 'A | 1'])->assertForbidden();
        $this->assertSame(0, Task::count());
    }

    public function test_double_click_same_key_creates_once(): void
    {
        $user = User::factory()->create();
        $project = $this->project($user);
        $key = (string) Str::uuid();
        $payload = ['content' => "A | 2\nB | 3", 'idempotency_key' => $key];

        $this->actingAs($user)->postJson(route('projects.bulk-tasks.store', $project), $payload)->assertCreated();
        $this->actingAs($user)->postJson(route('projects.bulk-tasks.store', $project), $payload)->assertOk();
        $this->assertSame(2, Task::where('user_id', $user->id)->count());
    }
}
