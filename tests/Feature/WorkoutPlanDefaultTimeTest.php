<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkoutPlanDefaultTimeTest extends TestCase
{
    use RefreshDatabase;

    private function daysPayload(): array
    {
        return collect(['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'])
            ->map(fn ($weekday) => ['weekday' => $weekday, 'title' => 'Rest', 'type' => 'rest', 'notes' => '', 'exercises' => []])
            ->all();
    }

    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Plan',
            'status' => 'draft',
            'days' => $this->daysPayload(),
        ], $overrides);
    }

    public function test_form_shows_start_and_end_time_pickers(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get(route('workouts.plans.create'))->assertOk()->getContent();
        $this->assertStringContainsString('name="default_start_time"', $html);
        $this->assertStringContainsString('name="default_end_time"', $html);
        $this->assertStringContainsString('id="wPlanStart"', $html);
        $this->assertStringContainsString('id="wPlanEnd"', $html);

        app()->setLocale('fa');
        $html = $this->actingAs($user)->get(route('workouts.plans.create'))->assertOk()->getContent();
        $this->assertStringContainsString('زمان پیش‌فرض تمرین (اختیاری)', $html);
        $this->assertStringContainsString('شروع', $html);
    }

    public function test_empty_default_times_stay_null(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('workouts.plans.store'), $this->basePayload([
            'default_start_time' => '',
            'default_end_time' => '',
        ]))->assertRedirect();

        $plan = $user->workoutPlans()->firstOrFail();
        $this->assertNull($plan->default_start_time);
        $this->assertNull($plan->default_end_time);
    }

    public function test_start_and_end_times_are_stored(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('workouts.plans.store'), $this->basePayload([
            'default_start_time' => '06:00',
            'default_end_time' => '07:30',
        ]))->assertRedirect();

        $plan = $user->workoutPlans()->firstOrFail();
        $this->assertSame('06:00', substr((string) $plan->default_start_time, 0, 5));
        $this->assertSame('07:30', substr((string) $plan->default_end_time, 0, 5));
    }

    public function test_end_before_start_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('workouts.plans.store'), $this->basePayload([
            'default_start_time' => '08:00',
            'default_end_time' => '07:00',
        ]))->assertSessionHasErrors('default_end_time');
    }
}
