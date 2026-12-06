<?php

namespace Tests\Feature;

use App\Models\Goal;
use App\Models\GoalDayTarget;
use App\Models\GoalWeekProjectTarget;
use App\Models\GoalWeekTarget;
use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Goals\GoalCache;
use App\Services\Goals\GoalMetricsService;
use App\Services\Goals\GoalWeekCardService;
use App\Services\Goals\RampService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoalB7Test extends TestCase
{
    use RefreshDatabase;

    private function goal(User $user, array $over = []): Goal
    {
        return Goal::create(array_merge([
            'user_id' => $user->id, 'title' => 'My goal',
            'target_date' => today()->addMonths(3)->toDateString(),
            'start_date' => today()->subMonth()->toDateString(),
            'baseline_daily_minutes' => 30, 'ideal_daily_minutes' => 180,
            'status' => 'active',
        ], $over));
    }

    private function entry(User $user, int $minutes, Carbon $at, ?Task $task = null, array $over = []): TimeEntry
    {
        return TimeEntry::create(array_merge([
            'user_id' => $user->id, 'task_id' => $task?->id, 'project_id' => $task?->project_id,
            'started_at' => $at, 'ended_at' => $at->copy()->addMinutes($minutes),
            'duration_seconds' => $minutes * 60, 'status' => 'stopped',
            'is_study' => true,
        ], $over));
    }

    // ── 1) daily-average input mode ──
    public function test_daily_mode_converts_with_study_days(): void
    {
        $user = User::factory()->create();
        // Friday rest → 6 study days. Friday of current week:
        $goal = $this->goal($user, ['rest_weekdays' => [6]]);
        $ws = WeeklyPlan::weekStartFor(today())->toDateString();
        $res = $this->actingAs($user)->putJson(route('goals.weeks.update', $ws), [
            'input_mode' => 'daily',
            'levels' => ['minutes' => ['floor' => 10, 'target' => 20, 'stretch' => 30]],
        ])->assertOk();
        // 10/20/30 per day × 6 study days.
        $this->assertSame(60, $res->json('levels.minutes.floor'));
        $this->assertSame(120, $res->json('levels.minutes.target'));
        $this->assertSame(180, $res->json('levels.minutes.stretch'));

        $html = $this->actingAs($user)->get(route('plans.week.index', ['weekStart' => $ws]))->assertOk()->getContent();
        $this->assertStringContainsString('per day', $html);
    }

    // ── 2) per-project levels + by_project ──
    public function test_by_project_grouping_and_levels(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id]);
        $chA = Project::factory()->create(['user_id' => $user->id, 'parent_id' => $root->id]);
        $chB = Project::factory()->create(['user_id' => $user->id, 'parent_id' => $root->id]);
        $sub = Project::factory()->create(['user_id' => $user->id, 'parent_id' => $chA->id]);
        $goal = $this->goal($user, ['project_id' => $root->id]);
        $ws = WeeklyPlan::weekStartFor(today());

        $tA = Task::factory()->create(['user_id' => $user->id, 'project_id' => $chA->id]);
        $tSub = Task::factory()->create(['user_id' => $user->id, 'project_id' => $sub->id]); // rolls up to chA
        $tB = Task::factory()->create(['user_id' => $user->id, 'project_id' => $chB->id]);
        $this->entry($user, 30, $ws->copy()->addDays(1)->setTime(9, 0), $tA);
        $this->entry($user, 30, $ws->copy()->addDays(1)->setTime(11, 0), $tSub);
        $this->entry($user, 10, $ws->copy()->addDays(1)->setTime(13, 0), $tB, ['is_study' => false]);

        $w = GoalMetricsService::week($user, $goal, $ws);
        $byId = collect($w['by_project'])->keyBy('project_id');
        $this->assertSame(60, $byId[$chA->id]['minutes']);
        $this->assertSame(10, $byId[$chB->id]['minutes']);
        $this->assertArrayNotHasKey($sub->id, $byId->all());

        // Per-project levels upsert + validation.
        $wsKey = $ws->toDateString();
        $this->actingAs($user)->putJson(route('goals.weeks.update', $wsKey), [
            'levels' => ['minutes' => ['floor' => 10, 'target' => 20, 'stretch' => 30]],
            'project_levels' => [$chA->id => ['minutes' => ['floor' => 5, 'target' => 10, 'stretch' => 15]]],
        ])->assertOk();
        $this->assertDatabaseHas('goal_week_project_targets', ['goal_id' => $goal->id, 'project_id' => $chA->id]);

        $foreign = Project::factory()->create(['user_id' => $user->id]); // outside subtree
        $this->actingAs($user)->putJson(route('goals.weeks.update', $wsKey), [
            'levels' => [], 'project_levels' => [$foreign->id => ['minutes' => ['floor' => 1]]],
        ])->assertUnprocessable();

        // Card shows per-project rows.
        $html = $this->actingAs($user)->get(route('plans.week.index', ['weekStart' => $wsKey]))->assertOk()->getContent();
        $this->assertStringContainsString('data-goal-project-row="'.$chA->id.'"', $html);
    }

    // ── 3) day target + NULL uniqueness ──
    public function test_day_target_upsert_and_progress(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $today = today()->toDateString();
        $this->actingAs($user)->postJson(route('goals.day-targets.store'), [
            'date' => $today, 'minutes' => 45, 'blocks' => 2,
        ])->assertOk();
        // Second POST same day (null project) updates the same row.
        $this->actingAs($user)->postJson(route('goals.day-targets.store'), [
            'date' => $today, 'minutes' => 60,
        ])->assertOk();
        $this->assertSame(1, GoalDayTarget::where('goal_id', $goal->id)->whereDate('date', $today)->whereNull('project_id')->count());
        $this->assertSame(60, (int) GoalDayTarget::firstWhere('goal_id', $goal->id)->minutes);

        $task = Task::factory()->create(['user_id' => $user->id]);
        $this->entry($user, 30, today()->copy()->setTime(9, 0), $task);
        $html = (string) $this->actingAs($user)->getJson(route('plans.day.fragment', ['date' => $today]))->json('html');
        $this->assertStringContainsString('data-today-goal-progress', $html);
        $this->assertStringContainsString('30 / 60', $html);
    }

    // ── 4) rest day ──
    public function test_rest_day_excluded_but_counted(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        $mon = $ws->copy()->addDays(2); // Monday
        $this->entry($user, 60, $mon->copy()->setTime(9, 0));

        // Toggle rest on for Monday.
        $this->actingAs($user)->postJson(route('goals.weeks.rest.toggle', $ws->toDateString()), ['date' => $mon->toDateString()])
            ->assertOk()->assertJsonPath('is_rest', true);

        $w = GoalMetricsService::week($user, $goal, $ws);
        $this->assertSame(60, $w['minutes']); // still in totals
        $this->assertSame(0, $w['active_days']); // but not active
        $this->assertContains($mon->toDateString(), array_column(array_filter($w['daily'], fn ($d) => $d['is_rest']), 'date'));

        // Toggle off again.
        $this->actingAs($user)->postJson(route('goals.weeks.rest.toggle', $ws->toDateString()), ['date' => $mon->toDateString()])
            ->assertOk()->assertJsonPath('is_rest', false);
    }

    // ── 5) block override ──
    public function test_block_override_wins_over_threshold(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user, ['block_min_minutes' => 25]);
        $ws = WeeklyPlan::weekStartFor(today());
        $task = Task::factory()->create(['user_id' => $user->id]);
        // 10m session forced to block.
        $short = $this->entry($user, 10, $ws->copy()->addDays(1)->setTime(9, 0), $task);
        // 60m session forced to non-block.
        $long = $this->entry($user, 60, $ws->copy()->addDays(1)->setTime(11, 0), $task);

        $this->actingAs($user)->patchJson(route('time.entries.block', $short), ['state' => 'block'])->assertOk();
        $this->actingAs($user)->patchJson(route('time.entries.block', $long), ['state' => 'skip'])->assertOk();

        $w = GoalMetricsService::week($user, $goal, $ws);
        $this->assertSame(1, $w['blocks']); // only the forced one

        $other = User::factory()->create();
        $this->actingAs($other)->patchJson(route('time.entries.block', $short), ['state' => 'block'])->assertForbidden();
    }

    // ── 6) speed in suggestion ──
    public function test_suggest_includes_pages_from_speed(): void
    {
        $user = User::factory()->create();
        $book = Project::factory()->create(['user_id' => $user->id]);
        $goal = $this->goal($user, ['project_id' => $book->id]);
        $next = WeeklyPlan::weekStartFor(today()->addWeek());
        $prev = $next->copy()->subDays(7);
        \App\Models\GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $prev->toDateString(),
            'levels' => ['minutes' => ['floor' => 70, 'target' => 100, 'stretch' => 120]]]);
        $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $book->id]);
        for ($i = 0; $i < 5; $i++) {
            // 10 pages/hour, 5 active days, A=300 >= T=100 → growth.
            $this->entry($user, 60, $prev->copy()->addDays($i)->setTime(9, 0), $task, ['pages_read' => 10]);
        }
        $s = RampService::suggest($user, $goal, $next);
        $codes = array_column($s['reasons'], 'code');
        $this->assertContains('speed_pages', $codes);
        $this->assertArrayHasKey('pages', $s['levels']);
        $sp = collect($s['reasons'])->firstWhere('code', 'speed_pages');
        $this->assertSame($book->name, $sp['params']['book']);

        // Without project → no pages suggestion.
        $user2 = User::factory()->create();
        $goal2 = $this->goal($user2);
        $s2 = RampService::suggest($user2, $goal2, $next);
        $this->assertNotContains('speed_pages', array_column($s2['reasons'], 'code'));
    }

    // ── 7) review per-project + undone ──
    public function test_review_shows_projects_and_undone(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id]);
        $ch = Project::factory()->create(['user_id' => $user->id, 'parent_id' => $root->id]);
        $goal = $this->goal($user, ['project_id' => $root->id]);
        $ws = WeeklyPlan::weekStartFor(today()->subWeek());
        \App\Models\GoalWeekTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id, 'week_start' => $ws->toDateString(),
            'levels' => ['minutes' => ['floor' => 10, 'target' => 20, 'stretch' => 30]]]);
        \App\Models\GoalWeekProjectTarget::create(['user_id' => $user->id, 'goal_id' => $goal->id,
            'week_start' => $ws->toDateString(), 'project_id' => $ch->id,
            'levels' => ['minutes' => ['floor' => 5, 'target' => 10, 'stretch' => 15]]]);

        $open = Task::factory()->create(['user_id' => $user->id, 'project_id' => $ch->id, 'status' => 'to_do', 'planned_pages' => 20]);
        $week = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => $ws->toDateString()], ['status' => 'draft']);
        PlanItem::create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'task_id' => $open->id,
            'date' => $ws->copy()->addDays(1)->toDateString(), 'expected_quantity' => 10, 'quantity_unit' => 'page']);

        $html = $this->actingAs($user)->get(route('goals.review.show', $ws->toDateString()))->assertOk()->getContent();
        $this->assertStringContainsString('data-review-project-row="'.$ch->id.'"', $html);
        $this->assertStringContainsString('data-undone-row', $html);
        $this->assertStringContainsString($open->title, $html);
    }

    // ── 8) cache invalidation ──
    public function test_cache_busts_on_entry_write(): void
    {
        $user = User::factory()->create();
        $goal = $this->goal($user);
        $ws = WeeklyPlan::weekStartFor(today());
        $task = Task::factory()->create(['user_id' => $user->id]);

        $v0 = GoalCache::version($user->id);
        $card1 = GoalWeekCardService::data($user, $ws);
        $this->assertSame(0, $card1['metrics']['minutes']);

        $this->entry($user, 30, $ws->copy()->addDays(1)->setTime(9, 0), $task);
        $this->assertSame($v0 + 1, GoalCache::version($user->id));

        $card2 = GoalWeekCardService::data($user, $ws);
        $this->assertSame(30, $card2['metrics']['minutes']);
    }

    // ── 9) is_study flag for goal-project tasks ──
    public function test_plan_execution_flags_study_for_goal_tasks(): void
    {
        $user = User::factory()->create();
        $root = Project::factory()->create(['user_id' => $user->id]);
        $this->goal($user, ['project_id' => $root->id]);
        $inTask = Task::factory()->create(['user_id' => $user->id, 'project_id' => $root->id]);
        $outTask = Task::factory()->create(['user_id' => $user->id]);

        $week = WeeklyPlan::firstOrCreate(['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()], ['status' => 'draft']);
        $mkItem = fn ($t) => PlanItem::create(['user_id' => $user->id, 'weekly_plan_id' => $week->id, 'task_id' => $t->id, 'date' => today()->toDateString()]);

        $this->actingAs($user)->postJson(route('plans.items.execution', $mkItem($inTask)->id), ['actual_minutes' => 20])->assertOk();
        $this->actingAs($user)->postJson(route('plans.items.execution', $mkItem($outTask)->id), ['actual_minutes' => 20])->assertOk();

        $this->assertTrue((bool) TimeEntry::where('task_id', $inTask->id)->first()->is_study);
        $this->assertFalse((bool) TimeEntry::where('task_id', $outTask->id)->first()->is_study);
    }
}
