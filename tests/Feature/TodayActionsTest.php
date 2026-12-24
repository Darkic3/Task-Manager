<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Routine;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TodayActionsTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    private function planItemFor(User $user, ?Task $task = null, string $title = 'Deep work'): PlanItem
    {
        $week = WeeklyPlan::firstOrCreate(
            ['user_id' => $user->id, 'week_start' => WeeklyPlan::weekStartFor(today())->toDateString()],
            ['status' => WeeklyPlan::STATUS_DRAFT]
        );

        return PlanItem::create([
            'user_id' => $user->id,
            'weekly_plan_id' => $week->id,
            'task_id' => $task?->id,
            'title' => $task ? null : $title,
            'date' => today()->toDateString(),
            'decision_status' => PlanItem::DECISION_PENDING,
            'sort_order' => 0,
        ]);
    }

    public function test_timer_from_a_plan_item_links_the_time_entry(): void
    {
        $user = $this->user();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id, 'due_date' => today()->toDateString(),
        ]);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();
        $item = PlanItem::where('task_id', $task->id)->firstOrFail();

        $this->actingAs($user)->postJson(route('time.start'), ['plan_item_id' => $item->id])->assertCreated();

        $entry = TimeEntry::where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertSame($item->id, (int) $entry->plan_item_id);
        $this->assertSame($task->id, (int) $entry->task_id);
        $this->assertSame($task->project_id, (int) $entry->project_id);
    }

    public function test_timer_from_a_standalone_plan_item_has_no_task(): void
    {
        $user = $this->user();
        $item = $this->planItemFor($user);

        $this->actingAs($user)->postJson(route('time.start'), ['plan_item_id' => $item->id])->assertCreated();

        $entry = TimeEntry::where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertNull($entry->task_id);
        $this->assertSame($item->id, (int) $entry->plan_item_id);
    }

    public function test_timer_rejects_a_foreign_plan_item(): void
    {
        $user = $this->user();
        $other = User::factory()->create();
        $foreign = $this->planItemFor($other);

        $this->actingAs($user)->postJson(route('time.start'), ['plan_item_id' => $foreign->id])->assertStatus(422);
    }

    public function test_board_renders_the_row_action_hooks(): void
    {
        $user = $this->user();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $scheduled = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id, 'due_date' => today()->toDateString(),
        ]);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $scheduled), [])->assertOk();
        Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id, 'due_date' => today()->toDateString(),
        ]);
        Routine::factory()->create(['user_id' => $user->id]);

        $html = (string) $this->actingAs($user)
            ->getJson(route('planner.today.fragment', ['date' => today()->toDateString()]))
            ->assertOk()->json('html');

        $this->assertStringContainsString('pl-today-group is-zone', $html);
        $this->assertStringContainsString('data-plt-action="plan-complete"', $html);
        $this->assertStringContainsString('data-plt-action="task-toggle"', $html);
        $this->assertStringContainsString('data-routine-item', $html);
        $this->assertStringContainsString('pl-task pl-routine', $html);
        $this->assertStringContainsString('routine-check-box', $html);
        $this->assertStringContainsString('data-plt-form-toggle', $html);
        $this->assertStringContainsString('data-pltoday-add', $html);
    }

    public function test_nownext_endpoint_returns_the_live_strip(): void
    {
        $user = $this->user();

        $res = $this->actingAs($user)->getJson(route('planner.today.nownext', ['date' => today()->toDateString()]));

        $res->assertOk()->assertJson(['ok' => true, 'date' => today()->toDateString()]);
        $this->assertStringContainsString('id="plTodayNowNext"', (string) $res->json('html'));
    }

    public function test_empty_board_offers_the_add_shortcuts(): void
    {
        $user = $this->user();

        $html = (string) $this->actingAs($user)
            ->getJson(route('planner.today.fragment', ['date' => today()->toDateString()]))
            ->assertOk()->json('html');

        $this->assertStringContainsString('data-plt-add-tab="plan"', $html);
        $this->assertStringContainsString('data-plt-add-tab="log"', $html);
    }

    public function test_today_view_hosts_the_shared_add_sheet_and_bundle_picker(): void
    {
        $user = $this->user();

        $html = $this->actingAs($user)
            ->get(route('planner.index', ['view' => 'day', 'today_view' => 'today']))
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="plTodayHost"', $html);
        $this->assertStringContainsString('id="plTodayAdd"', $html);
        $this->assertStringContainsString('id="plansAddSheet"', $html);
        $this->assertStringContainsString('id="bundlePickerBackdrop"', $html);
    }

    public function test_scheduled_rows_are_draggable(): void
    {
        $user = $this->user();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $task = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id, 'due_date' => today()->toDateString(),
        ]);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();

        $html = (string) $this->actingAs($user)
            ->getJson(route('planner.today.fragment', ['date' => today()->toDateString()]))
            ->assertOk()->json('html');

        $this->assertMatchesRegularExpression('/data-plt-item="\d+"[^>]*draggable="true"/', $html);
    }
}
