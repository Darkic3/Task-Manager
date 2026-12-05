<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Plan\TaskScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaskScheduleK4Test extends TestCase
{
    use RefreshDatabase;

    public function test_service_single_bundle_parent_and_counts(): void
    {
        $user = User::factory()->create();
        $parent = Task::create(['user_id' => $user->id, 'title' => 'P', 'status' => 'to_do']);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do', 'parent_id' => $parent->id]);
        $b = Task::create(['user_id' => $user->id, 'title' => 'B', 'status' => 'to_do', 'parent_id' => $parent->id]);
        $date = today()->addDay()->toDateString();
        $week = WeeklyPlan::weekStartFor($date)->toDateString();
        $plan = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => $week], ['status' => 'draft']);
        $plan->items()->create(['user_id' => $user->id, 'task_id' => $a->id, 'date' => $date, 'decision_status' => 'pending', 'start_time' => '16:00', 'end_time' => '17:00']);

        $mk = $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $date,
            'members' => [['task_id' => $b->id, 'planned_quantity' => 5, 'quantity_unit' => 'page']],
        ]);
        $mk->assertCreated();

        DB::enableQueryLog();
        $map = TaskScheduleService::forTasks($user, [$parent->id, $a->id, $b->id]);
        $qc = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertEquals(1, $map[$a->id]['count']);
        $this->assertFalse($map[$a->id]['schedules'][0]['is_bundle']);
        $this->assertEquals('16:00', $map[$a->id]['schedules'][0]['start_time']);
        $this->assertEquals(1, $map[$b->id]['count']);
        $this->assertTrue($map[$b->id]['schedules'][0]['is_bundle']);
        // Parent aggregates descendants, grouped by item, no dup.
        $this->assertEquals(2, $map[$parent->id]['count']);
        $this->assertNotNull($map[$parent->id]['next']);
        $this->assertLessThanOrEqual(8, $qc);
    }

    public function test_show_and_index_render_and_ownership(): void
    {
        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        $t = Task::create(['user_id' => $u1->id, 'title' => 'Study this long title for rendering checks', 'status' => 'to_do']);
        $date = today()->addDay()->toDateString();
        $week = WeeklyPlan::weekStartFor($date)->toDateString();
        $plan = WeeklyPlan::firstOrCreate(['user_id' => $u1->id, 'week_start' => $week], ['status' => 'draft']);
        $plan->items()->create(['user_id' => $u1->id, 'task_id' => $t->id, 'date' => $date, 'decision_status' => 'pending', 'start_time' => '16:00']);

        $html = $this->actingAs($u1)->get(route('tasks.show', $t))->assertOk()->getContent();
        $this->assertStringContainsString('Scheduling', $html);
        $this->assertStringContainsString('Open in day plan', $html);
        $this->assertStringContainsString('16:00', $html);

        $idx = $this->actingAs($u1)->get(route('tasks.index'))->assertOk()->getContent();
        $this->assertStringContainsString('📅', $idx);

        // Other user's plan invisible.
        $map = TaskScheduleService::forTasks($u2, [$t->id]);
        $this->assertEquals(0, $map[$t->id]['count']);
    }
}
