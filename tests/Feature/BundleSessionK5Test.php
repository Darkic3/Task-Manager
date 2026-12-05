<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Measure\ProjectRateStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BundleSessionK5Test extends TestCase
{
    use RefreshDatabase;

    private function bundleWith(User $user, array $tasks, string $date): PlanItem
    {
        $week = WeeklyPlan::weekStartFor($date)->toDateString();
        $res = $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $date,
            'members' => collect($tasks)->map(fn ($t) => ['task_id' => $t->id, 'planned_quantity' => 4, 'quantity_unit' => 'page'])->all(),
        ]);
        $res->assertCreated();

        return PlanItem::find($res->json('item.id'));
    }

    public function test_multi_entry_finish_keeps_invariants(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do']);
        $b = Task::create(['user_id' => $user->id, 'title' => 'B', 'status' => 'to_do']);
        $item = $this->bundleWith($user, [$a, $b], today()->toDateString());

        $e1 = TimeEntry::create(['user_id' => $user->id, 'plan_item_id' => $item->id, 'started_at' => now()->subMinutes(90), 'ended_at' => now()->subMinutes(60), 'duration_seconds' => 1800, 'status' => 'stopped', 'is_study' => true]);
        $e2 = TimeEntry::create(['user_id' => $user->id, 'plan_item_id' => $item->id, 'started_at' => now()->subMinutes(60), 'ended_at' => now(), 'duration_seconds' => 3600, 'status' => 'stopped', 'is_study' => true]);

        $r = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $a->id, 'state' => 'done'], ['task_id' => $b->id, 'state' => 'done']],
        ]);
        $r->assertOk();
        foreach ([$e1, $e2] as $e) {
            $sum = (int) \App\Models\TimeEntryTaskShare::where('time_entry_id', $e->id)->sum('seconds');
            $this->assertEquals((int) $e->duration_seconds, $sum);
            $pg = (float) \App\Models\TimeEntryTaskShare::where('time_entry_id', $e->id)->sum('pages');
            $this->assertEquals((float) $e->fresh()->pages_read, $pg);
        }
        $this->assertSame('completed', $a->fresh()->status);
    }

    public function test_mid_transaction_error_rolls_back(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        // Leaf at bundle time gains a child before finish: canonical completion
        // refuses mid-transaction, after shares were written.
        $leaf = Task::create(['user_id' => $user->id, 'title' => 'L', 'status' => 'to_do']);
        $item = $this->bundleWith($user, [$leaf], today()->toDateString());
        Task::create(['user_id' => $user->id, 'title' => 'C', 'status' => 'to_do', 'parent_id' => $leaf->id]);
        TimeEntry::create(['user_id' => $user->id, 'plan_item_id' => $item->id, 'started_at' => now()->subMinutes(30), 'ended_at' => now(), 'duration_seconds' => 1800, 'status' => 'stopped', 'is_study' => true]);

        $r = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $leaf->id, 'state' => 'done']],
        ]);
        $r->assertStatus(422);
        $this->assertNull($item->fresh()->session_closed_at);
        $this->assertSame(0, \App\Models\TimeEntryTaskShare::where('user_id', $user->id)->count());
        $this->assertNotEquals('completed', $leaf->fresh()->status);
    }

    public function test_refinish_blocked_after_remainder_used(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do']);
        $b = Task::create(['user_id' => $user->id, 'title' => 'B', 'status' => 'to_do']);
        $item = $this->bundleWith($user, [$a, $b], today()->toDateString());
        TimeEntry::create(['user_id' => $user->id, 'plan_item_id' => $item->id, 'started_at' => now()->subMinutes(30), 'ended_at' => now(), 'duration_seconds' => 1800, 'status' => 'stopped', 'is_study' => true]);

        $r1 = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $a->id, 'state' => 'done'], ['task_id' => $b->id, 'state' => 'skipped']],
            'remainder' => ['action' => 'tomorrow_same_zone'],
        ]);
        $r1->assertOk();
        $remId = $r1->json('remainder_item_id');
        $this->assertNotNull($remId);
        // Use the remainder (record time on it) → refinish must refuse.
        TimeEntry::create(['user_id' => $user->id, 'plan_item_id' => $remId, 'started_at' => now()->subMinutes(10), 'ended_at' => now(), 'duration_seconds' => 600, 'status' => 'stopped', 'is_study' => true]);
        $r2 = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $a->id, 'state' => 'done'], ['task_id' => $b->id, 'state' => 'partial', 'quantity' => 1]],
        ]);
        $r2->assertStatus(422);
    }

    public function test_deleted_member_and_prune(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do']);
        $b = Task::create(['user_id' => $user->id, 'title' => 'B', 'status' => 'to_do']);
        $item = $this->bundleWith($user, [$a, $b], today()->toDateString());
        $b->delete();
        $this->assertEquals(1, $item->members()->count());
        TimeEntry::create(['user_id' => $user->id, 'plan_item_id' => $item->id, 'started_at' => now()->subMinutes(20), 'ended_at' => now(), 'duration_seconds' => 1200, 'status' => 'stopped', 'is_study' => true]);
        $r = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $a->id, 'state' => 'done']],
        ]);
        $r->assertOk();

        // Empty bundle with no entries prunes itself on member delete.
        $solo = $this->bundleWith($user, [Task::create(['user_id' => $user->id, 'title' => 'S', 'status' => 'to_do'])], today()->toDateString());
        $soloTaskId = $solo->members()->first()->task_id;
        Task::find($soloTaskId)->delete();
        $this->assertNull(PlanItem::find($solo->id));
    }

    public function test_stop_returns_bundle_prompt_and_r4_sees_shares(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = Project::create(['user_id' => $user->id, 'name' => 'Book', 'measure_kind' => 'reading', 'rate_per_hour' => 10]);
        $a = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => 'A', 'status' => 'to_do', 'planned_pages' => 6]);
        $b = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => 'B', 'status' => 'to_do', 'planned_pages' => 6]);
        $item = $this->bundleWith($user, [$a, $b], today()->toDateString());

        // ▶ start on the bundle card creates a running entry.
        $started = $this->postJson(route('plans.items.timer', $item))->assertCreated();
        $entry = TimeEntry::find($started->json('active.id'));
        $this->assertNotNull($entry);
        $this->assertNull($entry->task_id);
        $this->assertTrue((bool) $entry->is_study);
        $entry->update(['created_at' => now()->subHour(), 'started_at' => now()->subHour()]);

        // Stop ⇒ bundle prompt (the finish sheet opens from it).
        $stopped = $this->postJson(route('time.stop', $entry), [], ['Accept' => 'application/json'])->assertOk();
        $this->assertTrue((bool) ($stopped->json('bundle_prompt.show') ?? false));
        $this->assertEquals($item->id, (int) $stopped->json('bundle_prompt.plan_item_id'));

        // Before finish the sample is empty (no direct rows, shares not written yet).
        $before = ProjectRateStatsService::sampleForTask($a->fresh());
        $this->assertNull($before);

        $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $a->id, 'state' => 'done'], ['task_id' => $b->id, 'state' => 'done']],
            'total_pages' => 12,
        ])->assertOk();

        $sample = ProjectRateStatsService::sampleForTask($a->fresh());
        $this->assertNotNull($sample);
        $this->assertEqualsWithDelta(1800, $sample['seconds'], 2);
        $this->assertEquals((int) $entry->fresh()->duration_seconds, (int) \App\Models\TimeEntryTaskShare::where('user_id', $user->id)->sum('seconds'));
    }
}
