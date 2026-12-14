<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Today box editor: add/remove topics of an open bundle, keeping one project
 * (and one section) per box, without leaving a duplicate single row behind.
 */
class BundleBoxMembersTest extends TestCase
{
    use RefreshDatabase;

    private function bundle(User $user, array $tasks, string $date): PlanItem
    {
        $res = $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => WeeklyPlan::weekStartFor($date)->toDateString(),
            'date' => $date,
            'members' => collect($tasks)->map(fn ($t) => ['task_id' => $t->id])->all(),
        ]);
        $res->assertCreated();

        return PlanItem::find($res->json('item.id'));
    }

    public function test_topics_can_be_added_and_removed_within_one_section(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = Project::create(['user_id' => $user->id, 'name' => 'Habits']);
        $parent = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => '7-1', 'status' => 'to_do']);
        $a = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'parent_id' => $parent->id, 'title' => 'A', 'status' => 'to_do']);
        $b = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'parent_id' => $parent->id, 'title' => 'B', 'status' => 'to_do']);
        $c = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'parent_id' => $parent->id, 'title' => 'C', 'status' => 'to_do']);

        $date = today()->toDateString();
        $item = $this->bundle($user, [$a, $b], $date);

        $this->postJson(route('plans.bundles.members.sync', $item), [
            'task_ids' => [$a->id, $c->id],
        ])->assertOk()->assertJsonPath('ok', true);

        $ids = $item->members()->pluck('task_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $this->assertSame([$a->id, $c->id], $ids);
        $this->assertSame(2, $item->members()->count());
    }

    public function test_a_topic_from_another_project_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $p1 = Project::create(['user_id' => $user->id, 'name' => 'One']);
        $p2 = Project::create(['user_id' => $user->id, 'name' => 'Two']);
        $a = Task::create(['user_id' => $user->id, 'project_id' => $p1->id, 'title' => 'A', 'status' => 'to_do']);
        $b = Task::create(['user_id' => $user->id, 'project_id' => $p1->id, 'title' => 'B', 'status' => 'to_do']);
        $other = Task::create(['user_id' => $user->id, 'project_id' => $p2->id, 'title' => 'Other', 'status' => 'to_do']);

        $item = $this->bundle($user, [$a, $b], today()->toDateString());

        $this->postJson(route('plans.bundles.members.sync', $item), [
            'task_ids' => [$a->id, $other->id],
        ])->assertStatus(422);
    }

    public function test_single_row_of_an_added_topic_is_folded_into_the_box(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = Project::create(['user_id' => $user->id, 'name' => 'Habits']);
        $a = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => 'A', 'status' => 'to_do']);
        $b = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => 'B', 'status' => 'to_do']);
        $c = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => 'C', 'status' => 'to_do']);

        $date = today()->toDateString();
        $item = $this->bundle($user, [$a, $b], $date);
        $this->actingAs($user)->postJson(route('plans.add'), [
            'task_ids' => [$c->id],
            'date' => $date,
            'mode' => 'single',
        ])->assertCreated();
        $this->assertSame(1, PlanItem::whereDate('date', $date)->where('task_id', $c->id)->count());

        $this->postJson(route('plans.bundles.members.sync', $item), [
            'task_ids' => [$a->id, $b->id, $c->id],
        ])->assertOk();

        // The single row is gone; the topic now lives inside the box only.
        $this->assertSame(0, PlanItem::whereDate('date', $date)->where('task_id', $c->id)->count());
        $this->assertSame(1, $item->members()->where('task_id', $c->id)->count());
    }

    public function test_candidates_list_only_topics_of_the_same_section(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = Project::create(['user_id' => $user->id, 'name' => 'Habits']);
        $parent = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => '7-1', 'status' => 'to_do']);
        $otherParent = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => '7-2', 'status' => 'to_do']);
        $a = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'parent_id' => $parent->id, 'title' => 'A', 'status' => 'to_do']);
        $b = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'parent_id' => $parent->id, 'title' => 'B', 'status' => 'to_do']);
        $c = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'parent_id' => $parent->id, 'title' => 'C', 'status' => 'to_do']);
        $d = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'parent_id' => $otherParent->id, 'title' => 'D', 'status' => 'to_do']);

        $item = $this->bundle($user, [$a, $b], today()->toDateString());

        $res = $this->getJson(route('plans.bundles.candidates', $item))->assertOk()->json('candidates');
        $ids = collect($res)->pluck('id')->all();
        $this->assertContains($c->id, $ids);
        $this->assertNotContains($d->id, $ids);
        $this->assertNotContains($a->id, $ids);
    }

    /**
     * A due task that already sits inside a box must not get a second row.
     */
    public function test_box_topics_with_a_due_date_show_once_on_the_board(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = Project::create(['user_id' => $user->id, 'name' => 'Habits']);
        $date = today()->toDateString();
        $a = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => 'Topic A', 'status' => 'to_do', 'due_date' => $date]);
        $b = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => 'Topic B', 'status' => 'to_do', 'due_date' => $date]);

        $this->bundle($user, [$a, $b], $date);

        $board = app(\App\Services\Plan\TodayBoardService::class)->forDay($user, today(), false);
        $rows = collect($board['zones'])->flatMap(fn ($z) => $z['rows'])
            ->merge($board['unzoned'])
            ->merge($board['routines'])
            ->values();

        $tasksOfA = $rows->filter(fn ($r) => (int) ($r['payload']['task_id'] ?? 0) === $a->id);
        $tasksOfB = $rows->filter(fn ($r) => (int) ($r['payload']['task_id'] ?? 0) === $b->id);
        $this->assertCount(0, $tasksOfA, 'the topic of a box must not get its own row');
        $this->assertCount(0, $tasksOfB, 'the topic of a box must not get its own row');

        $boxes = $rows->where('kind', 'bundle');
        $this->assertCount(1, $boxes);
        $this->assertCount(2, $boxes->first()['meta']['members']);
    }
}
