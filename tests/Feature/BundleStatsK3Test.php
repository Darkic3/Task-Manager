<?php

namespace Tests\Feature;

use App\Models\Goal;
use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Goals\GoalMetricsService;
use App\Services\Goals\GoalOverallService;
use App\Services\Goals\GoalPlanMetricsService;
use App\Services\Reports\StudyReportService;
use App\Services\Study\StudySampleSource;
use App\Services\Study\StudySpeedService;
use App\Services\Study\TaskPlanStatsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BundleStatsK3Test extends TestCase
{
    use RefreshDatabase;

    private function setupGoal(User $user, Project $project): Goal
    {
        return Goal::create([
            'user_id' => $user->id,
            'title' => 'G',
            'target_date' => today()->addMonths(3)->toDateString(),
            'start_date' => today()->subMonth()->toDateString(),
            'project_id' => $project->id,
            'baseline_daily_minutes' => 30,
            'ideal_daily_minutes' => 180,
            'status' => 'active',
            'block_min_minutes' => 25,
            'active_day_min_minutes' => 20,
        ]);
    }

    public function test_bundle_session_counts_once_everywhere(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $project = Project::create(['user_id' => $user->id, 'name' => 'Book', 'measure_kind' => 'reading', 'rate_per_hour' => 10]);
        $goal = $this->setupGoal($user, $project);

        $subs = [];
        for ($i = 1; $i <= 4; $i++) {
            $subs[] = Task::create(['user_id' => $user->id, 'project_id' => $project->id, 'title' => "L$i", 'status' => 'to_do', 'planned_pages' => 10]);
        }
        $date = today()->toDateString();
        $week = WeeklyPlan::weekStartFor($date)->toDateString();
        $mk = $this->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $date,
            'members' => collect($subs)->map(fn ($t) => ['task_id' => $t->id, 'planned_quantity' => 3, 'quantity_unit' => 'page'])->all(),
        ]);
        $mk->assertCreated();
        $item = PlanItem::find($mk->json('item.id'));

        $this->postJson(route('plans.items.timer', $item))->assertCreated();
        $entry = TimeEntry::where('user_id', $user->id)->where('plan_item_id', $item->id)->latest('id')->first();
        $entry->update(['created_at' => now()->subHour(), 'started_at' => now()->subHour()]);
        $this->postJson('/time/entries/'.$entry->id.'/stop', [])->assertOk();

        $members = collect($subs)->map(fn ($t) => ['task_id' => $t->id, 'state' => 'done', 'quantity' => 3])->all();
        $fin = $this->postJson(route('plans.bundles.finish', $item), ['members' => $members, 'total_pages' => 12]);
        $fin->assertOk();

        // 1) Totals: 60 minutes counted once.
        $weekStart = WeeklyPlan::weekStartFor($date);
        $metrics = GoalMetricsService::week($user, $goal, $weekStart);
        $this->assertEquals(60, $metrics['minutes']);
        $this->assertEquals(12.0, $metrics['pages']);
        $this->assertEquals(1, $metrics['blocks']);

        // 2) Speed: one sample per member (4 samples from one session).
        $samples = StudySampleSource::forTasks($user, collect($subs)->pluck('id')->all(), now()->subDays(70), now()->addDay());
        $this->assertCount(4, $samples);
        $this->assertEquals(3600, (int) $samples->sum('seconds'));

        // 3) TaskPlanStats: scheduled 3 per task, done 3 per task, no overlap.
        $stats = TaskPlanStatsService::forTasks($user, [$subs[0]->id]);
        $this->assertEquals(3.0, $stats[$subs[0]->id]['scheduled_pages']);
        $this->assertEquals(3.0, $stats[$subs[0]->id]['done_pages']);

        // 4) Task subtree sums include shares.
        $this->assertEquals(3.0, $subs[0]->fresh()->actualStudyPages());

        // 5) StudyReport: session totals unchanged (60 min), split per task project.
        $rep = StudyReportService::summarize($user->id, Carbon::parse($date), Carbon::parse($date));
        $this->assertEquals(3600, $rep['session_minutes_total']);
        $this->assertEquals(12.0, $rep['session_pages_completed']);

        // 6) Overall weights: bundle members completed → done weight covers them.
        $overall = GoalOverallService::data($user, $goal);
        $this->assertGreaterThan(0, $overall['done_weight']);

        // 7) Planned side includes bundle.
        $planned = GoalPlanMetricsService::week($user, $goal, $weekStart);
        $this->assertEquals(12.0, $planned['planned_pages']);
        $this->assertEquals(4, $planned['planned_tasks']);
    }

    public function test_goal_without_project_counts_entry_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $a = Task::create(['user_id' => $user->id, 'title' => 'A', 'status' => 'to_do']);
        $date = today()->toDateString();
        $week = WeeklyPlan::weekStartFor($date)->toDateString();
        $mk = $this->postJson(route('plans.bundles.store'), [
            'week_start' => $week, 'date' => $date,
            'members' => [['task_id' => $a->id]],
        ]);
        $mk->assertCreated();
        $item = PlanItem::find($mk->json('item.id'));
        $this->postJson(route('plans.items.timer', $item))->assertCreated();
        $entry = TimeEntry::where('user_id', $user->id)->where('plan_item_id', $item->id)->latest('id')->first();
        $entry->update(['created_at' => now()->subMinutes(30), 'started_at' => now()->subMinutes(30)]);
        $this->postJson('/time/entries/'.$entry->id.'/stop', [])->assertOk();
        $this->postJson(route('plans.bundles.finish', $item), [
            'members' => [['task_id' => $a->id, 'state' => 'done', 'quantity' => 5]],
            'total_pages' => 5,
        ])->assertOk();

        $goal = Goal::create(['user_id' => $user->id, 'title' => 'Free', 'target_date' => today()->addMonths(3)->toDateString(), 'start_date' => today()->subMonth()->toDateString(), 'project_id' => null, 'baseline_daily_minutes' => 30, 'ideal_daily_minutes' => 180, 'status' => 'active', 'block_min_minutes' => 25, 'active_day_min_minutes' => 20]);
        $metrics = GoalMetricsService::week($user, $goal, WeeklyPlan::weekStartFor($date));
        $this->assertEquals(30, $metrics['minutes']);
        $this->assertEquals(5.0, $metrics['pages']);
    }
}
