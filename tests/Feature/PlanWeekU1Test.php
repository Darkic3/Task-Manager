<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanWeekU1Test extends TestCase
{
    use RefreshDatabase;

    private function signIn(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user;
    }

    public function test_pool_returns_user_scoped_tabs(): void
    {
        $user = $this->signIn();
        $other = User::factory()->create();

        Task::factory()->create(['user_id' => $user->id, 'title' => 'Pool Alpha', 'status' => 'to_do']);
        Task::factory()->create(['user_id' => $other->id, 'title' => 'Pool Other', 'status' => 'to_do']);

        $res = $this->getJson(route('plans.pool', ['week' => WeeklyPlan::weekStartFor(today())->toDateString()]));
        $res->assertOk()->assertJson(['ok' => true]);
        $titles = collect($res->json('goal_tasks'))->pluck('title');
        $this->assertTrue($titles->contains('Pool Alpha'));
        $this->assertFalse($titles->contains('Pool Other'));
        $this->assertArrayHasKey('overdue', $res->json());
        $this->assertArrayHasKey('bundles', $res->json());
    }

    public function test_pool_search_filters_by_title(): void
    {
        $user = $this->signIn();
        Task::factory()->create(['user_id' => $user->id, 'title' => 'UniqueZebraTask', 'status' => 'to_do']);
        Task::factory()->create(['user_id' => $user->id, 'title' => 'Common Task', 'status' => 'to_do']);

        $res = $this->getJson(route('plans.pool', ['q' => 'Zebra']));
        $res->assertOk();
        $titles = collect($res->json('goal_tasks'))->pluck('title');
        $this->assertTrue($titles->contains('UniqueZebraTask'));
        $this->assertFalse($titles->contains('Common Task'));
    }

    public function test_day_partial_returns_same_markup_shape(): void
    {
        $user = $this->signIn();
        $week = WeeklyPlan::weekStartFor(today())->toDateString();
        $day = WeeklyPlan::weekStartFor(today())->copy()->addDays(1)->toDateString();

        $res = $this->getJson(route('plans.week.index', ['weekStart' => $week])."?partial=day&weekStart={$week}&date={$day}&mode=planning");
        $res->assertOk()->assertJson(['ok' => true, 'date' => $day]);
        $this->assertStringContainsString('pw-day', (string) $res->json('html'));
    }

    public function test_index_modes_render(): void
    {
        $this->signIn();
        $week = WeeklyPlan::weekStartFor(today())->toDateString();

        $this->get(route('plans.week.index', ['weekStart' => $week, 'mode' => 'planning']))->assertOk();
        $this->get(route('plans.week.index', ['weekStart' => $week, 'mode' => 'review']))->assertOk();
    }
}
