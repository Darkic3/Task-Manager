<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyExpectation;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WeeklyExpectationsTest extends TestCase
{
    use RefreshDatabase;

    private function saturday(): string
    {
        return WeeklyPlan::weekStartFor(today())->toDateString();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'week_start' => $this->saturday(),
            'title' => 'کنکور - مطالعه',
            'category' => null,
            'metric_type' => 'duration',
            'target_value' => 1260,
            'unit' => 'minutes',
        ], $overrides);
    }

    // ── Navigation ────────────────────────────────────────────────

    public function test_guest_cannot_access_expectations(): void
    {
        $this->get(route('plans.expectations.index'))->assertRedirect(route('login'));
    }

    public function test_current_week_opens_without_a_plan(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('plans.expectations.index'));

        $response->assertOk();
        $response->assertSee(__('Create weekly plan'));
        $this->assertSame(0, WeeklyPlan::count());
    }

    public function test_previous_and_next_week_navigation_keeps_saturday_weeks(): void
    {
        $user = User::factory()->create();
        $week = WeeklyPlan::weekStartFor(today());

        $prev = $this->actingAs($user)->get(route('plans.expectations.index', [
            'weekStart' => $week->copy()->subDays(7)->toDateString(),
        ]));
        $prev->assertOk();

        $next = $this->actingAs($user)->get(route('plans.expectations.index', [
            'weekStart' => $week->copy()->addDays(7)->toDateString(),
        ]));
        $next->assertOk();

        // A mid-week date resolves to its Saturday.
        $mid = $this->actingAs($user)->get(route('plans.expectations.index', [
            'weekStart' => $week->copy()->addDays(3)->toDateString(),
        ]));
        $mid->assertOk();
        $this->assertSame($week->toDateString(), $mid->viewData('week')->toDateString());
    }

    public function test_invalid_week_start_redirects_to_current_week(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('plans.expectations.index', ['weekStart' => 'not-a-date']))
            ->assertRedirect(route('plans.expectations.index'));
    }

    public function test_missing_plan_can_be_created_without_duplicates(): void
    {
        $user = User::factory()->create();
        $week = $this->saturday();

        $this->actingAs($user)->post(route('plans.weeks.store'), ['week_start' => $week])->assertRedirect();
        $this->actingAs($user)->post(route('plans.weeks.store'), ['week_start' => $week])->assertRedirect();

        $this->assertSame(1, WeeklyPlan::where('user_id', $user->id)->where('week_start', $week)->count());
    }

    // ── CRUD ──────────────────────────────────────────────────────

    public function test_user_can_create_an_expectation(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('plans.expectations.store'), $this->payload());

        $response->assertRedirect();
        $this->assertDatabaseHas('weekly_expectations', [
            'title' => 'کنکور - مطالعه', 'metric_type' => 'duration', 'unit' => 'minutes',
        ]);
        $plan = WeeklyPlan::where('user_id', $user->id)->first();
        $this->assertNotNull($plan);
        $this->assertSame($this->saturday(), $plan->week_start->toDateString());
    }

    public function test_user_can_edit_an_expectation_and_stays_on_the_same_week(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('plans.expectations.store'), $this->payload());
        $exp = WeeklyExpectation::first();

        $response = $this->actingAs($user)->put(route('plans.expectations.update', $exp), [
            'title' => 'کنکور - مطالعه', 'metric_type' => 'quantity',
            'target_value' => 150, 'unit' => 'pages',
        ]);

        $response->assertRedirect(route('plans.expectations.index', ['weekStart' => $this->saturday()]));
        $this->assertSame('quantity', $exp->fresh()->metric_type);
        $this->assertSame('150.00', (string) $exp->fresh()->target_value);
    }

    public function test_user_can_delete_an_expectation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('plans.expectations.store'), $this->payload());
        $exp = WeeklyExpectation::first();

        $this->actingAs($user)->delete(route('plans.expectations.destroy', $exp))->assertRedirect();

        $this->assertSame(0, WeeklyExpectation::count());
        // The plan itself survives.
        $this->assertSame(1, WeeklyPlan::count());
    }

    public function test_identical_titles_and_duration_plus_quantity_coexist(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('plans.expectations.store'), $this->payload([
            'metric_type' => 'duration', 'target_value' => 1260, 'unit' => 'minutes',
        ]));
        $this->actingAs($user)->post(route('plans.expectations.store'), $this->payload([
            'metric_type' => 'quantity', 'target_value' => 150, 'unit' => 'pages',
        ]));

        $this->assertSame(2, WeeklyExpectation::count());
    }

    public function test_invalid_metric_types_and_targets_are_rejected(): void
    {
        $user = User::factory()->create();

        foreach ([
            ['metric_type' => 'energy'],
            ['target_value' => 0],
            ['target_value' => -5],
            ['target_value' => 'lots'],
            ['title' => ''],
            ['unit' => str_repeat('x', 31)],
        ] as $bad) {
            $this->actingAs($user)
                ->post(route('plans.expectations.store'), $this->payload($bad))
                ->assertSessionHasErrors();
        }

        $this->assertSame(0, WeeklyExpectation::count());
    }

    // ── Ownership ─────────────────────────────────────────────────

    public function test_user_cannot_view_another_users_plan(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $this->actingAs($owner)->post(route('plans.expectations.store'), $this->payload());

        $response = $this->actingAs($stranger)->get(route('plans.expectations.index', [
            'weekStart' => $this->saturday(),
        ]));

        // Stranger sees an empty page (their own missing plan), never the owner's rows.
        $response->assertOk();
        $response->assertSee(__('Create weekly plan'));
        $this->assertCount(0, $response->viewData('expectations'));
    }

    public function test_user_cannot_modify_or_delete_another_users_expectation(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $this->actingAs($owner)->post(route('plans.expectations.store'), $this->payload());
        $exp = WeeklyExpectation::first();

        $this->actingAs($stranger)
            ->put(route('plans.expectations.update', $exp), $this->payload(['title' => 'Hijacked']))
            ->assertForbidden();

        $this->actingAs($stranger)
            ->delete(route('plans.expectations.destroy', $exp))
            ->assertForbidden();

        $this->assertSame('کنکور - مطالعه', $exp->fresh()->title);
        $this->assertSame(1, WeeklyExpectation::count());
    }

    // ── Isolation ─────────────────────────────────────────────────

    public function test_creating_expectations_touches_no_tasks_or_plan_items(): void
    {
        $user = User::factory()->create();
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => null,
            'due_date' => '2026-12-10', 'time_period' => 'morning', 'due_time' => '08:00:00',
        ]);

        $this->actingAs($user)->post(route('plans.expectations.store'), $this->payload());

        $this->assertSame(0, PlanItem::count());
        $this->assertSame(1, Task::count());
        $task->refresh();
        $this->assertSame('2026-12-10', $task->due_date->toDateString());
        $this->assertSame('morning', $task->time_period);
    }
}
