<?php

namespace Tests\Feature;

use App\Models\Goal;
use App\Models\GoalRoutineLink;
use App\Models\Routine;
use App\Models\RoutineLog;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyExpectation;
use App\Models\WeeklyPlan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoalReviewTest extends TestCase
{
    use RefreshDatabase;

    private function goal(User $user): Goal
    {
        return Goal::create([
            'user_id' => $user->id, 'title' => 'My goal',
            'target_date' => today()->addMonths(3)->toDateString(),
            'start_date' => today()->subMonth()->toDateString(),
            'baseline_daily_minutes' => 30, 'ideal_daily_minutes' => 180,
            'status' => 'active',
        ]);
    }

    private function entry(User $user, int $minutes, Carbon $at): TimeEntry
    {
        return TimeEntry::create([
            'user_id' => $user->id, 'started_at' => $at, 'ended_at' => $at->copy()->addMinutes($minutes),
            'duration_seconds' => $minutes * 60, 'status' => 'stopped', 'is_study' => true,
        ]);
    }

    public function test_review_renders_and_saves(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today()->subWeek());
        $task = Task::factory()->create(['user_id' => $user->id]);
        $this->entry($user, 40, $ws->copy()->addDays(1)->setTime(9, 0));
        \App\Models\GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $ws->toDateString(),
            'levels' => ['minutes' => ['floor' => 100, 'target' => 200, 'stretch' => 300]]]);
        \App\Models\DayLog::create(['user_id' => $user->id, 'date' => $ws->copy()->addDays(1)->toDateString(), 'kind' => 'activity',
            'title' => 'Scrolling', 'duration_seconds' => 1800, 'goal_class' => 'leak']);

        $html = $this->actingAs($user)->get(route('goals.review.show', $ws->toDateString()))->assertOk()->getContent();
        $this->assertStringContainsString('data-review-row="minutes"', $html);
        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('Scrolling', $html);

        // Default = last week.
        $this->actingAs($user)->get(route('goals.review.show'))->assertOk();

        // Save review (autosave path = JSON).
        $this->actingAs($user)->postJson(route('goals.review.store', $ws->toDateString()), [
            'what_worked' => 'mornings', 'what_didnt' => 'late nights', 'next_focus' => 'sleep',
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('goal_reviews', ['goal_id' => $goal->id, 'week_start' => $ws->toDateString(), 'what_worked' => 'mornings']);

        // Update again (upsert, one row).
        $this->actingAs($user)->post(route('goals.review.store', $ws->toDateString()), ['what_worked' => 'even more'])->assertRedirect();
        $this->assertSame(1, \App\Models\GoalReview::where('goal_id', $goal->id)->count());
    }

    public function test_routine_links_ownership_and_soft_delete(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $goal = $this->goal($owner);
        $routine = Routine::factory()->create(['user_id' => $owner->id, 'title' => 'Sleep', 'tracking_mode' => 'value', 'value_kind' => 'time']);

        $this->actingAs($owner)->post(route('goals.routines.store'), ['routine_id' => $routine->id, 'role' => 'sleep'])
            ->assertRedirect();
        $link = GoalRoutineLink::first();
        $this->assertSame('sleep', $link->role);
        // withTrashed: soft-delete routine, link page still renders "Removed".
        $routine->delete();
        $html = $this->actingAs($owner)->get(route('goals.edit'))->assertOk()->getContent();
        $this->assertStringContainsString('Removed', $html);

        // Other user cannot delete.
        $this->actingAs($other)->delete(route('goals.routines.destroy', $link))->assertForbidden();
        // Owner can.
        $this->actingAs($owner)->delete(route('goals.routines.destroy', $link))->assertRedirect();
        $this->assertSame(0, GoalRoutineLink::count());
    }

    public function test_expectation_with_metric_source(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        $plan = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => $ws->toDateString()], ['status' => 'draft']);
        $task = Task::factory()->create(['user_id' => $user->id]);
        $this->entry($user, 60, $ws->copy()->addDays(1)->setTime(9, 0));

        $exp = $plan->expectations()->create([
            'title' => 'Study', 'metric_type' => 'duration', 'target_value' => 300, 'unit' => 'minutes',
            'metric_source' => 'study_minutes',
        ]);
        $html = $this->actingAs($user)->get(route('plans.expectations.index', ['weekStart' => $ws->toDateString()]))->assertOk()->getContent();
        $this->assertStringContainsString('Actual', $html);

        // Routine adherence source.
        $routine = Routine::factory()->create(['user_id' => $user->id, 'title' => 'Wake']);
        $exp2 = $plan->expectations()->create([
            'title' => 'Wake up', 'metric_type' => 'frequency', 'target_value' => 80, 'unit' => '%',
            'metric_source' => 'routine_adherence', 'routine_id' => $routine->id,
        ]);
        $html2 = $this->actingAs($user)->get(route('plans.expectations.index', ['weekStart' => $ws->toDateString()]))->assertOk()->getContent();
        $this->assertStringContainsString('Actual', $html2);

        // Validation: bad source rejected, foreign routine rejected.
        $this->actingAs($user)->post(route('plans.expectations.store'), [
            'week_start' => $ws->toDateString(), 'title' => 'x', 'metric_type' => 'duration',
            'target_value' => 5, 'metric_source' => 'bogus',
        ])->assertSessionHasErrors('metric_source');
        $foreign = Routine::factory()->create(['user_id' => User::factory()->create()->id]);
        $this->actingAs($user)->post(route('plans.expectations.store'), [
            'week_start' => $ws->toDateString(), 'title' => 'y', 'metric_type' => 'duration',
            'target_value' => 5, 'routine_id' => $foreign->id,
        ])->assertSessionHasErrors('routine_id');
    }
}
