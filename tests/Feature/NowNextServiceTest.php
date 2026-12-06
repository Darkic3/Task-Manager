<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Services\DayTimelineService;
use App\Services\Plan\NowNextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NowNextServiceTest extends TestCase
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

    private function timeline(User $user)
    {
        return app(DayTimelineService::class)->day($user, today()->startOfDay(), ['gaps' => false]);
    }

    public function test_empty_day_has_no_now_or_next(): void
    {
        $user = User::factory()->create();
        $nn = NowNextService::forDay($user, today()->startOfDay(), $this->timeline($user));
        $this->assertNull($nn['now']);
        $this->assertNull($nn['next']);
        $this->assertNull($nn['timer']);
    }

    public function test_untimed_item_is_next_not_now(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['title' => 'Read pages']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();

        $nn = NowNextService::forDay($user, today()->startOfDay(), $this->timeline($user));
        $this->assertNull($nn['now']);
        $this->assertNotNull($nn['next']);
        $this->assertSame('Read pages', $nn['next']['title']);
    }

    public function test_clocked_item_containing_now_is_now(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['title' => 'All day study']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();
        $item = PlanItem::forUser($user->id)->where('task_id', $task->id)->firstOrFail();
        $item->update(['start_time' => '00:00', 'end_time' => '23:59']);

        $nn = NowNextService::forDay($user, today()->startOfDay(), $this->timeline($user));
        $this->assertNotNull($nn['now']);
        $this->assertSame('All day study', $nn['now']['title']);
    }

    public function test_running_timer_wins_and_reports_elapsed(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['title' => 'Timed work']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();
        $item = PlanItem::forUser($user->id)->where('task_id', $task->id)->firstOrFail();
        TimeEntry::create([
            'user_id' => $user->id, 'plan_item_id' => $item->id,
            'started_at' => now()->subMinutes(10), 'status' => TimeEntry::STATUS_RUNNING,
        ]);

        $nn = NowNextService::forDay($user, today()->startOfDay(), $this->timeline($user));
        $this->assertNotNull($nn['timer']);
        $this->assertGreaterThanOrEqual(590, $nn['timer']['elapsed']);
        $this->assertNotNull($nn['now']);
        $this->assertSame('Timed work', $nn['now']['title']);
    }

    public function test_future_clocked_item_is_next_not_now(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['title' => 'Late session']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();
        $item = PlanItem::forUser($user->id)->where('task_id', $task->id)->firstOrFail();
        $item->update(['start_time' => '23:00', 'end_time' => '23:59']);

        $nn = NowNextService::forDay($user, today()->startOfDay(), $this->timeline($user));
        // Only deterministic when "now" is before 23:00.
        if (now()->format('H:i') < '23:00') {
            $this->assertNull($nn['now']);
            $this->assertNotNull($nn['next']);
            $this->assertSame('Late session', $nn['next']['title']);
        } else {
            $this->markTestSkipped('too late in the day for this assertion');
        }
    }

    public function test_nownext_endpoint_renders_card(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['title' => 'Card check']);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();

        $res = $this->actingAs($user)->getJson(route('plans.day.nownext', ['date' => today()->toDateString()]));
        $res->assertOk()->assertJson(['ok' => true]);
        $html = (string) $res->json('html');
        $this->assertStringContainsString('id="tlxNowNext"', $html);
        $this->assertStringContainsString('Card check', $html);
    }
}
