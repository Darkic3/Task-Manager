<?php

namespace Tests\Feature;

use App\Models\DayLog;
use App\Models\Project;
use App\Models\Routine;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Plan\TodayBoardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TodayBoardFragmentTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::factory()->create();
    }

    public function test_fragment_returns_one_row_per_thing_with_all_kinds(): void
    {
        $user = $this->user();
        $day = today()->toDateString();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $scheduled = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id,
            'due_date' => $day, 'title' => 'Scheduled task',
        ]);
        $open = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id,
            'due_date' => $day, 'title' => 'Open task',
        ]);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $scheduled), [])->assertOk();

        TimeEntry::create([
            'user_id' => $user->id,
            'started_at' => today()->setTime(10, 0),
            'ended_at' => today()->setTime(10, 25),
            'duration_seconds' => 1500,
            'status' => TimeEntry::STATUS_STOPPED,
            'description' => 'Free work',
        ]);
        DayLog::create([
            'user_id' => $user->id, 'date' => $day, 'kind' => DayLog::KIND_ACTIVITY,
            'title' => 'Read a chapter', 'amount' => 12, 'amount_unit' => 'page',
            'logged_at' => '11:00',
        ]);
        $routine = Routine::factory()->create(['user_id' => $user->id, 'title' => 'Morning walk']);
        $timedRoutine = Routine::factory()->create([
            'user_id' => $user->id, 'title' => 'Timed stretch',
            'start_time' => '08:00:00', 'end_time' => '08:30:00',
        ]);

        $res = $this->actingAs($user)->getJson(route('planner.today.fragment', ['date' => $day]));
        $res->assertOk()->assertJson(['ok' => true, 'date' => $day]);
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));

        $json = $res->json();
        $rows = collect($json['zones'])->flatMap(fn ($zone) => $zone['rows'])
            ->merge($json['unzoned'])
            ->merge($json['routines']);

        $this->assertTrue($rows->contains(
            fn ($row) => $row['kind'] === 'plan' && (int) ($row['payload']['task_id'] ?? 0) === $scheduled->id
        ), 'the scheduled task must be present as a plan row');
        $this->assertFalse($rows->contains(
            fn ($row) => $row['kind'] === 'task' && (int) ($row['payload']['task_id'] ?? 0) === $scheduled->id
        ), 'a scheduled task must never be duplicated as a task row');
        $this->assertTrue($rows->contains(
            fn ($row) => $row['kind'] === 'task' && (int) ($row['payload']['task_id'] ?? 0) === $open->id
        ));
        $this->assertTrue($rows->contains(fn ($row) => $row['kind'] === 'time'));
        $this->assertTrue($rows->contains(fn ($row) => $row['kind'] === 'daylog'));
        $this->assertTrue($rows->contains(
            fn ($row) => $row['kind'] === 'routine' && (int) ($row['payload']['routine_id'] ?? 0) === $routine->id
        ));
        $this->assertSame(1, $rows->filter(
            fn ($row) => $row['kind'] === 'routine' && (int) ($row['payload']['routine_id'] ?? 0) === $timedRoutine->id
        )->count(), 'a timed routine must appear once (timeline row merged with routine payload)');

        $this->assertSame($rows->count(), $rows->pluck('key')->unique()->count(), 'row keys must be unique');
        $this->assertGreaterThanOrEqual(1, $json['counts']['routines_total']);
        $this->assertArrayHasKey('planned_minutes', $json['summary']);
        $this->assertArrayHasKey('goal', $json);

        $html = (string) $json['html'];
        $this->assertStringContainsString('id="plTodayRoot"', $html);
        $this->assertStringContainsString('pl-today-row', $html);
        $this->assertStringContainsString($scheduled->title, $html);
        $this->assertStringContainsString($routine->title, $html);
    }

    public function test_fragment_rejects_guest_and_bad_date(): void
    {
        $this->getJson(route('planner.today.fragment', ['date' => today()->toDateString()]))->assertUnauthorized();

        $user = $this->user();
        $this->actingAs($user)->getJson(route('planner.today.fragment', ['date' => 'not-a-date']))->assertNotFound();
    }

    public function test_planner_view_switch_renders_the_requested_section(): void
    {
        $user = $this->user();

        $today = $this->actingAs($user)
            ->get(route('planner.index', ['view' => 'day', 'today_view' => 'today']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('id="plTodayHost"', $today);
        $this->assertStringNotContainsString('id="tlxHost"', $today);
        $this->assertStringNotContainsString('id="plPendingBody"', $today);

        $timeline = $this->actingAs($user)
            ->get(route('planner.index', ['view' => 'day', 'today_view' => 'timeline']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('id="tlxHost"', $timeline);
        $this->assertStringNotContainsString('id="plTodayHost"', $timeline);

        $tasks = $this->actingAs($user)
            ->get(route('planner.index', ['view' => 'day', 'today_view' => 'tasks']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('id="plPendingBody"', $tasks);
        $this->assertStringNotContainsString('id="tlxHost"', $tasks);
        $this->assertStringNotContainsString('id="plTodayHost"', $tasks);
    }

    public function test_bundle_members_are_not_listed_twice(): void
    {
        $user = $this->user();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $day = today()->toDateString();
        $a = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id, 'due_date' => $day]);
        $b = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id, 'due_date' => $day]);

        $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => WeeklyPlan::weekStartFor(today())->toDateString(),
            'date' => $day,
            'members' => [['task_id' => $a->id], ['task_id' => $b->id]],
        ])->assertCreated();

        $json = $this->actingAs($user)
            ->getJson(route('planner.today.fragment', ['date' => $day]))
            ->assertOk()->json();
        $rows = collect($json['zones'])->flatMap(fn ($zone) => $zone['rows'])
            ->merge($json['unzoned'])->merge($json['routines']);

        $this->assertCount(1, $rows->where('kind', 'bundle'));
        foreach ([$a, $b] as $member) {
            $this->assertFalse($rows->contains(
                fn ($row) => $row['kind'] === 'task' && (int) ($row['payload']['task_id'] ?? 0) === $member->id
            ), 'bundle members must not appear as standalone task rows');
        }
    }

    public function test_query_count_stays_flat_as_the_day_grows(): void
    {
        $user = $this->user();
        $project = Project::factory()->create(['user_id' => $user->id]);
        $day = today()->toDateString();

        $first = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id, 'due_date' => $day]);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $first), [])->assertOk();
        Routine::factory()->create(['user_id' => $user->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(TodayBoardService::class)->forDay($user, today());
        $base = count(DB::getQueryLog());

        for ($i = 0; $i < 8; $i++) {
            $task = Task::factory()->create(['user_id' => $user->id, 'project_id' => $project->id, 'due_date' => $day]);
            $this->actingAs($user)->postJson(route('tasks.add-to-day', $task), [])->assertOk();
        }
        for ($i = 0; $i < 3; $i++) {
            TimeEntry::create([
                'user_id' => $user->id,
                'started_at' => today()->setTime(9 + $i, 0),
                'ended_at' => today()->setTime(9 + $i, 20),
                'duration_seconds' => 1200,
                'status' => TimeEntry::STATUS_STOPPED,
            ]);
            DayLog::create([
                'user_id' => $user->id, 'date' => $day, 'kind' => DayLog::KIND_ACTIVITY,
                'title' => 'Extra log '.$i, 'logged_at' => '10:00',
            ]);
        }
        Routine::factory()->create(['user_id' => $user->id]);

        DB::flushQueryLog();
        app(TodayBoardService::class)->forDay($user, today());
        $grown = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual($base + 3, $grown, 'the board must not add queries per item (N+1)');
    }
}
