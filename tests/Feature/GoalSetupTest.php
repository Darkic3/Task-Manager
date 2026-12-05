<?php

namespace Tests\Feature;

use App\Models\Goal;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoalSetupTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $over = []): array
    {
        return array_merge([
            'title' => 'My goal',
            'target_date' => today()->addMonths(6)->toDateString(),
            'start_date' => today()->toDateString(),
            'baseline_daily_minutes' => 30,
            'ideal_daily_minutes' => 180,
            'ramp_curve' => 'linear',
            'block_min_minutes' => 25,
            'active_day_min_minutes' => 20,
        ], $over);
    }

    public function test_setup_redirects_and_creates_goal(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('goals.index'))->assertRedirect(route('goals.setup'));
        $this->actingAs($user)->get(route('goals.setup'))->assertOk();
        $this->actingAs($user)->post(route('goals.store'), $this->payload())
            ->assertRedirect(route('goals.edit'));
        $this->assertDatabaseHas('goals', ['user_id' => $user->id, 'status' => 'active']);
        // Default ramp_end = target - 21 days.
        $goal = Goal::forUser($user->id)->active()->first();
        $this->assertSame(
            today()->addMonths(6)->subDays(21)->toDateString(),
            $goal->ramp_end_date->toDateString()
        );
    }

    public function test_only_one_active_goal(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('goals.store'), $this->payload())->assertRedirect();
        // Second create without confirmation → 422.
        $this->actingAs($user)->post(route('goals.store'), $this->payload())
            ->assertSessionHasErrors('goal');
        // With confirmation → archives old, creates new.
        $this->actingAs($user)->post(route('goals.store'), $this->payload(['archive_others' => true]))
            ->assertRedirect(route('goals.edit'));
        $this->assertSame(1, Goal::forUser($user->id)->active()->count());
        $this->assertSame(1, Goal::forUser($user->id)->where('status', 'archived')->count());
    }

    public function test_week_start_normalized_and_project_ownership(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $foreign = Project::factory()->create(['user_id' => $other->id]);
        // Foreign project rejected.
        $this->actingAs($user)->post(route('goals.store'), $this->payload(['project_id' => $foreign->id]))
            ->assertSessionHasErrors('project_id');

        $own = Project::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user)->post(route('goals.store'), $this->payload(['project_id' => $own->id]))
            ->assertRedirect(route('goals.edit'));
        $this->assertSame($own->id, Goal::forUser($user->id)->active()->first()->project_id);

        // Week target normalization (Wednesday → Saturday).
        $goal = Goal::forUser($user->id)->active()->first();
        $mid = \App\Models\WeeklyPlan::weekStartFor(today())->addDays(3);
        $wt = $goal->weekTargets()->create([
            'user_id' => $user->id,
            'week_start' => $mid->toDateString(),
            'levels' => ['minutes' => ['floor' => 100, 'target' => 200, 'stretch' => 300]],
        ]);
        $this->assertSame(
            \App\Models\WeeklyPlan::weekStartFor($mid)->toDateString(),
            $wt->fresh()->week_start->toDateString()
        );
    }

    public function test_validation_rules(): void
    {
        $user = User::factory()->create();
        // target before start.
        $this->actingAs($user)->post(route('goals.store'), $this->payload([
            'target_date' => today()->toDateString(), 'start_date' => today()->addDay()->toDateString(),
        ]))->assertSessionHasErrors('target_date');
        // ideal < baseline.
        $this->actingAs($user)->post(route('goals.store'), $this->payload([
            'baseline_daily_minutes' => 200, 'ideal_daily_minutes' => 100,
        ]))->assertSessionHasErrors('ideal_daily_minutes');
    }

    public function test_ownership_403(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner)->post(route('goals.store'), $this->payload())->assertRedirect();
        $goal = Goal::forUser($owner->id)->active()->first();
        // Direct model-scope check: other user cannot see it.
        $this->assertNull(Goal::forUser($other->id)->whereKey($goal->id)->first());
        // Other user's edit resolves to their own (none → 404).
        $this->actingAs($other)->get(route('goals.edit'))->assertNotFound();
    }
}
