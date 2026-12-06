<?php

namespace Tests\Feature;

use App\Models\DayLog;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CloseDayTest extends TestCase
{
    use RefreshDatabase;

    private function task(User $user, array $attrs = []): Task
    {
        $project = \App\Models\Project::factory()->create(['user_id' => $user->id]);

        return Task::factory()->create(array_merge([
            'user_id' => $user->id, 'project_id' => $project->id,
            'status' => 'to_do', 'due_date' => today()->toDateString(),
        ], $attrs));
    }

    private function bundle(User $user, string $date): int
    {
        $a = $this->task($user, ['due_date' => null]);
        $b = $this->task($user, ['due_date' => null]);
        $week = WeeklyPlan::weekStartFor($date)->toDateString();

        return (int) $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $date,
            'members' => [['task_id' => $a->id], ['task_id' => $b->id]],
        ])->assertCreated()->json('item.id');
    }

    public function test_close_tomorrow_carries_task_and_bundle_with_day_close_moves(): void
    {
        $user = User::factory()->create();
        $day = today()->toDateString();
        $tomorrow = today()->addDay()->toDateString();
        $task = $this->task($user, ['title' => 'Carry me']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();
        $bundleId = $this->bundle($user, $day);

        $item = PlanItem::forUser($user->id)->where('task_id', $task->id)->firstOrFail();
        $res = $this->actingAs($user)->postJson(route('plans.day.close', ['date' => $day]), [
            'items' => [
                ['id' => $item->id, 'action' => 'tomorrow'],
                ['id' => $bundleId, 'action' => 'tomorrow'],
            ],
        ])->assertOk()->assertJson(['ok' => true, 'applied' => 2]);

        $this->assertSame(PlanItem::DECISION_CARRIED, $item->fresh()->decision_status);
        $this->assertSame($tomorrow, $task->fresh()->due_date->toDateString());
        $this->assertTrue(PlanMove::where('reason', 'day_close')->where('move_type', PlanMove::TYPE_CARRY)->exists());
        $this->assertSame($tomorrow, PlanItem::find($bundleId)->fresh()->date->toDateString());
    }

    public function test_close_backlog_cancel_and_zone_move(): void
    {
        $user = User::factory()->create();
        $day = today()->toDateString();
        $t1 = $this->task($user);
        $t2 = $this->task($user);
        $t3 = $this->task($user);
        foreach ([$t1, $t2, $t3] as $t) {
            $this->actingAs($user)->postJson(route('tasks.add-to-day', $t), [])->assertOk();
        }
        $i1 = PlanItem::forUser($user->id)->where('task_id', $t1->id)->firstOrFail();
        $i2 = PlanItem::forUser($user->id)->where('task_id', $t2->id)->firstOrFail();
        $i3 = PlanItem::forUser($user->id)->where('task_id', $t3->id)->firstOrFail();
        app(\App\Services\DayZoneService::class)->ensureDefaults($user);
        $zone = \App\Models\DayZone::where('user_id', $user->id)->firstOrFail();

        $this->actingAs($user)->postJson(route('plans.day.close', ['date' => $day]), [
            'items' => [
                ['id' => $i1->id, 'action' => 'backlog'],
                ['id' => $i2->id, 'action' => 'cancel'],
                ['id' => $i3->id, 'action' => 'today_zone', 'zone_id' => $zone->id],
            ],
        ])->assertOk()->assertJson(['ok' => true, 'applied' => 3]);

        $this->assertSame(PlanItem::DECISION_BACKLOG, $i1->fresh()->decision_status);
        $this->assertSame(PlanItem::DECISION_CANCELLED, $i2->fresh()->decision_status);
        $this->assertSame(PlanItem::DECISION_PENDING, $i3->fresh()->decision_status);
        $this->assertSame((int) $zone->id, (int) $i3->fresh()->day_zone_id);
        $this->assertTrue(PlanMove::where('reason', 'day_close')->exists());
    }

    public function test_close_rejects_workout_carry_and_is_idempotent(): void
    {
        $user = User::factory()->create();
        $day = today()->toDateString();
        $task = $this->task($user);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();
        $item = PlanItem::forUser($user->id)->where('task_id', $task->id)->firstOrFail();

        $plan = \App\Models\WorkoutPlan::create(['user_id' => $user->id, 'title' => 'P', 'status' => 'active']);
        $wd = \App\Models\WorkoutDay::create(['workout_plan_id' => $plan->id, 'weekday' => strtolower(today()->format('l')), 'title' => 'Legs', 'type' => 'training']);
        $week = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()], ['status' => 'draft']);
        $witem = PlanItem::create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'workout_day_id' => $wd->id, 'date' => $day, 'title' => 'Legs', 'decision_status' => PlanItem::DECISION_PENDING, 'sort_order' => 99]);

        $this->actingAs($user)->postJson(route('plans.day.close', ['date' => $day]), [
            'items' => [['id' => $witem->id, 'action' => 'tomorrow']],
        ])->assertStatus(422);

        $payload = ['items' => [['id' => $item->id, 'action' => 'backlog']]];
        $this->actingAs($user)->postJson(route('plans.day.close', ['date' => $day]), $payload)->assertOk()->assertJson(['applied' => 1]);
        // Same request again: already decided → skipped, still ok.
        $this->actingAs($user)->postJson(route('plans.day.close', ['date' => $day]), $payload)->assertOk()->assertJson(['applied' => 0]);
    }

    public function test_close_is_ownership_and_date_scoped(): void
    {
        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        $task = $this->task($u1);
        $this->actingAs($u1)->postJson(route('tasks.add-to-day', $task), [])->assertOk();
        $item = PlanItem::forUser($u1->id)->where('task_id', $task->id)->firstOrFail();

        $this->actingAs($u2)->postJson(route('plans.day.close', ['date' => today()->toDateString()]), [
            'items' => [['id' => $item->id, 'action' => 'cancel']],
        ])->assertForbidden();

        $this->actingAs($u1)->postJson(route('plans.day.close', ['date' => today()->addDay()->toDateString()]), [
            'items' => [['id' => $item->id, 'action' => 'cancel']],
        ])->assertStatus(422);
    }

    public function test_gap_log_and_reflection_roundtrip_without_duplicates(): void
    {
        $user = User::factory()->create();
        $day = today()->toDateString();

        $this->actingAs($user)->postJson(route('plans.day.daylog'), [
            'date' => $day, 'title' => 'Walk', 'start_time' => '10:00', 'end_time' => '10:20',
        ])->assertStatus(201);
        $this->assertTrue(DayLog::where('user_id', $user->id)->where('title', 'Walk')->exists());

        $this->actingAs($user)->postJson(route('day-logs.store'), [
            'date' => $day, 'kind' => 'journal', 'title' => 'بازتاب روز', 'note' => 'Good day',
        ])->assertCreated();
        $first = DayLog::where('user_id', $user->id)->where('title', 'بازتاب روز')->firstOrFail();
        $this->actingAs($user)->patchJson(route('day-logs.update', $first), ['note' => 'Better day'])->assertOk();
        $this->assertSame(1, DayLog::where('user_id', $user->id)->where('title', 'بازتاب روز')->count());
        $this->assertSame('Better day', $first->fresh()->note);
    }

    public function test_fragment_contains_nownext_and_close_panel(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['title' => 'Panel check']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();

        $html = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => today()->toDateString()]))->json('html');
        $this->assertStringContainsString('id="tlxNowNext"', $html);
        $this->assertStringContainsString('id="tlxCloseDayBtn"', $html);
        $this->assertStringContainsString('id="tlxClosePanel"', $html);
        $this->assertStringContainsString('id="tlxCloseSave"', $html);
    }
}
