<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Plan\BundleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * V0: a study box stands for a section. Finishing every topic closes the
 * parent by the canonical path; a partial session keeps it open and carries
 * the same parent into the remainder box.
 */
class BundleParentCompletionTest extends TestCase
{
    use RefreshDatabase;

    private function parentWithChildren(User $user, int $count, ?Project $project = null): array
    {
        $parent = Task::create([
            'user_id' => $user->id, 'title' => 'Section 6-1', 'status' => 'to_do',
            'project_id' => $project?->id,
        ]);
        $kids = [];
        for ($i = 1; $i <= $count; $i++) {
            $kids[] = Task::create([
                'user_id' => $user->id, 'title' => "Topic {$i}", 'status' => 'to_do',
                'parent_id' => $parent->id, 'project_id' => $project?->id,
            ]);
        }

        return [$parent, $kids];
    }

    private function box(User $user, array $tasks, ?string $date = null): PlanItem
    {
        $date = $date ?: today()->toDateString();
        $res = $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => WeeklyPlan::weekStartFor($date)->toDateString(),
            'date' => $date,
            'members' => collect($tasks)->map(fn ($t) => ['task_id' => $t->id, 'planned_quantity' => 10, 'quantity_unit' => 'page'])->all(),
        ]);
        $res->assertCreated();

        return PlanItem::findOrFail($res->json('item.id'));
    }

    private function recordTime(PlanItem $item, int $minutes = 30): void
    {
        TimeEntry::create([
            'user_id' => $item->user_id, 'plan_item_id' => $item->id,
            'started_at' => now()->subMinutes($minutes), 'ended_at' => now(),
            'duration_seconds' => $minutes * 60, 'status' => 'stopped', 'is_study' => true,
        ]);
    }

    public function test_finish_all_topics_done_completes_the_parent_and_its_ready_ancestor(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $root = Task::create(['user_id' => $user->id, 'title' => 'Chapter', 'status' => 'to_do', 'project_id' => $project->id]);
        $parent = Task::create(['user_id' => $user->id, 'title' => 'Section', 'status' => 'to_do', 'parent_id' => $root->id, 'project_id' => $project->id]);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do', 'parent_id' => $parent->id, 'project_id' => $project->id]);
        $b = Task::create(['user_id' => $user->id, 'title' => 'B', 'status' => 'to_do', 'parent_id' => $parent->id, 'project_id' => $project->id]);

        $item = $this->box($user, [$a, $b]);
        $this->assertSame($parent->id, (int) $item->parent_task_id);
        $this->recordTime($item);

        $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [
                ['task_id' => $a->id, 'state' => 'done', 'quantity' => 10],
                ['task_id' => $b->id, 'state' => 'done', 'quantity' => 10],
            ],
        ])->assertOk();

        $this->assertSame('completed', $a->fresh()->status);
        $this->assertSame('completed', $b->fresh()->status);
        $this->assertSame('completed', $parent->fresh()->status);
        $this->assertSame('completed', $root->fresh()->status, 'A ready grandparent closes too.');
    }

    public function test_finish_partial_keeps_parent_open_and_remainder_keeps_parent(): void
    {
        $user = User::factory()->create();
        [$parent, $kids] = $this->parentWithChildren($user, 2);
        $item = $this->box($user, $kids);
        $this->recordTime($item);

        $r = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [
                ['task_id' => $kids[0]->id, 'state' => 'done', 'quantity' => 10],
                ['task_id' => $kids[1]->id, 'state' => 'partial', 'quantity' => 4],
            ],
            'total_pages' => 14,
            'remainder' => ['action' => 'tomorrow_same_zone'],
        ])->assertOk();

        $this->assertSame('to_do', $parent->fresh()->status, 'An open child keeps the parent pending.');
        $rem = PlanItem::findOrFail($r->json('remainder_item_id'));
        $this->assertSame($parent->id, (int) $rem->parent_task_id);
        $this->assertStringStartsWith('ادامه: '.$parent->title, (string) $rem->title);

        // Second session finishes the rest: the parent closes by the same rule.
        $this->recordTime($rem, 20);
        $this->postJson(route('plans.bundles.finish', $rem), [
            'members' => [['task_id' => $kids[1]->id, 'state' => 'done', 'quantity' => 6]],
            'total_pages' => 6,
        ])->assertOk();

        $this->assertSame('completed', $parent->fresh()->status);
    }

    public function test_a_single_topic_box_does_not_close_a_parent_with_open_siblings(): void
    {
        $user = User::factory()->create();
        [$parent, $kids] = $this->parentWithChildren($user, 2);
        $item = $this->box($user, [$kids[0]]);
        $this->recordTime($item);

        $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $kids[0]->id, 'state' => 'done', 'quantity' => 10]],
        ])->assertOk();

        $this->assertSame('completed', $kids[0]->fresh()->status);
        $this->assertSame('to_do', $parent->fresh()->status);
    }

    public function test_selecting_a_parent_with_thirteen_children_makes_one_box_named_after_it(): void
    {
        $user = User::factory()->create();
        [$parent, $kids] = $this->parentWithChildren($user, 13);
        $date = today()->toDateString();

        $res = $this->actingAs($user)->postJson(route('plans.add'), [
            'task_ids' => [$parent->id],
            'date' => $date,
        ]);
        $res->assertCreated();

        $box = PlanItem::where('user_id', $user->id)->where('is_bundle', true)->firstOrFail();
        $this->assertSame($parent->id, (int) $box->parent_task_id);
        $this->assertSame($parent->title, $box->title, 'The title carries no topic count.');
        $this->assertSame(13, $box->members()->count());
        $this->assertNotContains($parent->id, $box->members()->pluck('task_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_default_title_uses_the_shared_parent_or_project_without_a_count(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id, 'name' => 'Physics']);
        [$parent, $kids] = $this->parentWithChildren($user, 3, $project);

        $this->assertSame($parent->title, BundleService::defaultTitle(collect($kids)));
        $this->assertSame($parent->title, BundleService::defaultTitle(collect($kids), $parent->id));

        $solo = Task::create(['user_id' => $user->id, 'title' => 'Unattached', 'status' => 'to_do', 'project_id' => $project->id]);
        $this->assertSame('Physics', BundleService::defaultTitle(collect([$solo])));
    }

    public function test_fix_bundle_parents_command_is_idempotent_and_completes_closed_parents(): void
    {
        $user = User::factory()->create();
        [$parent, $kids] = $this->parentWithChildren($user, 2);
        $kids[0]->forceFill(['status' => 'completed'])->save();
        $kids[1]->forceFill(['status' => 'completed'])->save();

        $plan = WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()],
            ['status' => 'draft']
        );
        $old = $plan->items()->create([
            'user_id' => $user->id,
            'title' => $parent->title.' (2 '.__('topics').')',
            'date' => today()->toDateString(),
            'is_bundle' => true,
            'session_closed_at' => now(),
        ]);
        foreach ($kids as $i => $kid) {
            $old->members()->create(['user_id' => $user->id, 'task_id' => $kid->id, 'status' => 'done', 'sort_order' => $i]);
        }

        $this->artisan('plans:fix-bundle-parents', ['--dry-run' => true])->assertSuccessful();
        $this->assertNull($old->fresh()->parent_task_id, 'Dry run changes nothing.');
        $this->assertSame('to_do', $parent->fresh()->status);

        $this->artisan('plans:fix-bundle-parents')->assertSuccessful();
        $old->refresh();
        $this->assertSame($parent->id, (int) $old->parent_task_id);
        $this->assertSame($parent->title, $old->title);
        $this->assertSame('completed', $parent->fresh()->status);

        $this->artisan('plans:fix-bundle-parents')->expectsOutputToContain('set 0 parents')
            ->assertSuccessful();
    }

    public function test_title_rename_needs_the_owner(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        [, $kids] = $this->parentWithChildren($owner, 2);
        $item = $this->box($owner, $kids);

        $this->actingAs($other)
            ->patchJson(route('plans.bundles.title', $item), ['title' => 'Hijack'])
            ->assertStatus(403);

        $this->actingAs($owner)
            ->patchJson(route('plans.bundles.title', $item), ['title' => 'My own name'])
            ->assertOk()
            ->assertJsonPath('title', 'My own name');
        $this->assertSame('My own name', $item->fresh()->title);
    }
}
