<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\PlanItemTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanBundleTest extends TestCase
{
    use RefreshDatabase;

    private function weekDate(User $user): string
    {
        $week = WeeklyPlan::weekStartFor(today())->toDateString();

        return today()->toDateString();
    }

    public function test_expand_parent_to_leaves_and_cap(): void
    {
        $user = User::factory()->create();
        $parent = Task::create(['user_id' => $user->id, 'title' => 'P', 'status' => 'to_do']);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do', 'parent_id' => $parent->id]);
        $b = Task::create(['user_id' => $user->id, 'title' => 'B', 'status' => 'completed', 'parent_id' => $parent->id]);
        $c = Task::create(['user_id' => $user->id, 'title' => 'C', 'status' => 'to_do', 'parent_id' => $parent->id]);

        $exp = \App\Services\Plan\BundleService::expandSelection($user, [$parent->id]);
        $this->assertEqualsCanonicalizing([$a->id, $c->id], $exp['member_ids']);
        $this->assertContains($b->id, $exp['already_done']);
    }

    public function test_preview_fixed_queries_and_create_transactional(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $t1 = Task::create(['user_id' => $user->id, 'title' => 'T1', 'status' => 'to_do', 'planned_pages' => 10]);
        $t2 = Task::create(['user_id' => $user->id, 'title' => 'T2', 'status' => 'to_do', 'planned_pages' => 20]);
        $date = $this->weekDate($user);
        $week = WeeklyPlan::weekStartFor($date)->toDateString();

        \DB::enableQueryLog();
        $r1 = $this->postJson(route('plans.bundles.preview'), ['task_ids' => [$t1->id, $t2->id]]);
        $c1 = count(\DB::getQueryLog());
        \DB::flushQueryLog();
        $r2 = $this->postJson(route('plans.bundles.preview'), ['task_ids' => [$t1->id]]);
        $c2 = count(\DB::getQueryLog());
        \DB::disableQueryLog();
        $r1->assertOk()->assertJsonPath('ok', true);
        $r2->assertOk()->assertJsonPath('ok', true);
        $this->assertLessThan(25, $c1);
        $this->assertLessThan(25, $c2);

        $store = $this->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $date,
            'members' => [
                ['task_id' => $t1->id, 'planned_quantity' => 10, 'quantity_unit' => 'page', 'planned_minutes' => 30],
                ['task_id' => $t2->id, 'planned_quantity' => 20, 'quantity_unit' => 'page', 'planned_minutes' => 60],
            ],
        ]);
        $store->assertCreated()->assertJsonPath('ok', true);
        $item = PlanItem::where('user_id', $user->id)->where('is_bundle', true)->first();
        $this->assertNotNull($item);
        $this->assertEquals(2, $item->members()->count());
        $this->assertEquals(90, (int) $item->expected_minutes);
        $this->assertEquals(30.0, (float) $item->expected_quantity);

        // Mixed units => expected_quantity null
        $t3 = Task::create(['user_id' => $user->id, 'title' => 'T3', 'status' => 'to_do']);
        $store2 = $this->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $date, 'title' => 'Mix',
            'members' => [
                ['task_id' => $t1->id, 'planned_quantity' => 5, 'quantity_unit' => 'page'],
                ['task_id' => $t3->id, 'planned_quantity' => 3, 'quantity_unit' => 'door'],
            ],
        ]);
        $store2->assertCreated();
        $mix = PlanItem::find($store2->json('item.id'));
        $this->assertNull($mix->expected_quantity);
    }

    public function test_guards_ownership_and_closed_session(): void
    {
        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        $this->actingAs($u1);
        $t = Task::create(['user_id' => $u2->id, 'title' => 'X', 'status' => 'to_do']);
        $date = today()->toDateString();
        $week = WeeklyPlan::weekStartFor($date)->toDateString();
        $this->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $date,
            'members' => [['task_id' => $t->id]],
        ])->assertStatus(422);

        $own = Task::create(['user_id' => $u1->id, 'title' => 'O', 'status' => 'to_do']);
        $ok = $this->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $date,
            'members' => [['task_id' => $own->id]],
        ])->assertCreated();
        $id = $ok->json('item.id');
        PlanItem::find($id)->update(['session_closed_at' => now()]);
        $this->putJson(route('plans.bundles.update', $id), [
            'date' => $date, 'members' => [['task_id' => $own->id]],
        ])->assertStatus(422);
    }

    public function test_execution_states_and_minutes_split(): void
    {
        $user = User::factory()->create();
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do']);
        $b = Task::create(['user_id' => $user->id, 'title' => 'B', 'status' => 'to_do']);
        $plan = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()], ['status' => 'draft']);
        $item = $plan->items()->create(['user_id' => $user->id, 'title' => 'Bnd', 'date' => today()->toDateString(), 'is_bundle' => true, 'decision_status' => 'pending']);
        $item->members()->create(['user_id' => $user->id, 'task_id' => $a->id, 'status' => 'pending', 'sort_order' => 0]);
        $item->members()->create(['user_id' => $user->id, 'task_id' => $b->id, 'status' => 'pending', 'sort_order' => 1]);
        $item->load('members');
        $this->assertSame('not_started', $item->executionState()['key']);
        $item->members()->where('task_id', $a->id)->update(['status' => 'done']);
        $item->load('members');
        $this->assertSame('partial', $item->executionState()['key']);
        $item->members()->update(['status' => 'done']);
        $item->load('members');
        $this->assertSame('completed', $item->executionState()['key']);

        $rows = \App\Services\Plan\BundleService::distributeMinutes([
            ['task_id' => $a->id, 'planned_quantity' => 3],
            ['task_id' => $b->id, 'planned_quantity' => 1],
        ], 40);
        $this->assertSame(40, array_sum(array_column($rows, 'planned_minutes')));
    }
}
