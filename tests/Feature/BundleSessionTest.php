<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BundleSessionTest extends TestCase
{
    use RefreshDatabase;

    private function bundle(User $user, array $tasks, string $date): PlanItem
    {
        $week = WeeklyPlan::weekStartFor($date)->toDateString();
        $res = $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $date,
            'members' => collect($tasks)->map(fn ($t) => ['task_id' => $t->id, 'planned_quantity' => 10, 'quantity_unit' => 'page'])->all(),
        ]);
        $res->assertCreated();

        return PlanItem::find($res->json('item.id'));
    }

    public function test_finish_all_done_with_timer_shares(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do']);
        $b = Task::create(['user_id' => $user->id, 'title' => 'B', 'status' => 'to_do']);
        $date = today()->toDateString();
        $item = $this->bundle($user, [$a, $b], $date);

        $this->postJson(route('plans.items.timer', $item))->assertCreated();
        $entry = TimeEntry::where('user_id', $user->id)->where('plan_item_id', $item->id)->latest('id')->first();
        $entry->update(['created_at' => now()->subMinutes(52), 'started_at' => now()->subMinutes(52)]);
        $this->postJson('/time/entries/'.$entry->id.'/stop', [])->assertOk();

        $key = 'k-1';
        $r = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [
                ['task_id' => $a->id, 'state' => 'done'],
                ['task_id' => $b->id, 'state' => 'done'],
            ],
            'idempotency_key' => $key,
        ]);
        $r->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('completed', $a->fresh()->status);
        $this->assertSame('completed', $b->fresh()->status);
        $shares = \App\Models\TimeEntryTaskShare::where('user_id', $user->id)->where('task_id', $a->id)->get();
        $this->assertTrue($shares->sum('seconds') > 0);
        $entrySecs = (int) $entry->fresh()->duration_seconds;
        $totalShared = (int) \App\Models\TimeEntryTaskShare::where('user_id', $user->id)->where('time_entry_id', $entry->id)->sum('seconds');
        $this->assertEquals($entrySecs, $totalShared);
        // Idempotent double-click.
        $r2 = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $a->id, 'state' => 'done'], ['task_id' => $b->id, 'state' => 'done']],
            'idempotency_key' => $key,
        ]);
        $r2->assertOk();
        $this->assertEquals(2, \App\Models\TimeEntryTaskShare::where('user_id', $user->id)->where('time_entry_id', $entry->id)->count());
    }

    public function test_finish_partial_and_remainder_tomorrow(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do', 'planned_pages' => 10]);
        $b = Task::create(['user_id' => $user->id, 'title' => 'B', 'status' => 'to_do', 'planned_pages' => 10]);
        $date = today()->toDateString();
        $item = $this->bundle($user, [$a, $b], $date);
        TimeEntry::create(['user_id' => $user->id, 'plan_item_id' => $item->id, 'started_at' => now()->subMinutes(30), 'ended_at' => now(), 'duration_seconds' => 1800, 'status' => 'stopped', 'is_study' => true]);

        $r = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [
                ['task_id' => $a->id, 'state' => 'done', 'quantity' => 10],
                ['task_id' => $b->id, 'state' => 'partial', 'quantity' => 4],
            ],
            'total_pages' => 14,
            'remainder' => ['action' => 'tomorrow_same_zone'],
        ]);
        $r->assertOk();
        $this->assertSame('completed', $a->fresh()->status);
        $this->assertNotEquals('completed', $b->fresh()->status);
        $this->assertNotNull($r->json('remainder_item_id'));
        $rem = PlanItem::find($r->json('remainder_item_id'));
        $this->assertEquals($item->id, $rem->continued_from_id);
        $this->assertTrue($rem->is_bundle);
    }

    public function test_finish_without_timer_manual_duration_and_later(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do']);
        $date = today()->toDateString();
        $item = $this->bundle($user, [$a], $date);

        $r = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $a->id, 'state' => 'skipped']],
            'duration_minutes' => 25,
            'remainder' => ['action' => 'later'],
        ]);
        // skipped-only is rejected
        $r->assertStatus(422);

        $r2 = $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $a->id, 'state' => 'partial', 'quantity' => 3]],
            'duration_minutes' => 25,
            'remainder' => ['action' => 'later'],
        ]);
        $r2->assertOk();
        $this->assertNull($r2->json('remainder_item_id'));
    }

    public function test_member_check_and_ownership(): void
    {
        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        $this->actingAs($u1);
        $a = Task::create(['user_id' => $u1->id, 'title' => 'A', 'status' => 'to_do']);
        $date = today()->toDateString();
        $item = $this->bundle($u1, [$a], $date);
        $this->patchJson(route('plans.bundles.members.update', [$item, $a->id]), ['status' => 'done'])->assertOk();

        $this->actingAs($u2);
        $this->patchJson(route('plans.bundles.members.update', [$item, $a->id]), ['status' => 'pending'])->assertStatus(403);
        $this->postJson(route('plans.bundles.finish', $item), ['members' => [['task_id' => $a->id, 'state' => 'done']]])->assertStatus(403);
    }

    public function test_show_returns_the_recorded_session_for_prefill(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do']);
        $date = today()->toDateString();
        $item = $this->bundle($user, [$a], $date);

        TimeEntry::create([
            'user_id' => $user->id, 'plan_item_id' => $item->id,
            'started_at' => now()->subMinutes(40), 'ended_at' => now(),
            'duration_seconds' => 2400, 'status' => 'stopped',
            'is_study' => true, 'pages_read' => 13, 'activity_type' => 'reading',
        ]);
        \App\Models\DayLog::create([
            'user_id' => $user->id, 'date' => $date, 'kind' => 'activity',
            'title' => 'Session', 'note' => 'my note', 'duration_seconds' => 2400,
            'amount' => 13, 'amount_unit' => 'page', 'plan_item_id' => $item->id,
            'logged_at' => '11:54',
        ]);
        $item->members()->update(['status' => 'done', 'done_quantity' => 3]);

        $res = $this->getJson(route('plans.bundles.show', $item))->assertOk();
        $res->assertJsonPath('session.duration_minutes', 40)
            ->assertJsonPath('session.pages', 13)
            ->assertJsonPath('session.note', 'my note')
            ->assertJsonPath('session.activity_type', 'reading');
        $this->assertEquals(3.0, (float) $res->json('members.0.done_quantity'));
    }
}
