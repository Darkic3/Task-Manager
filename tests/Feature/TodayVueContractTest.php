<?php

namespace Tests\Feature;

use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * V2: the Today fragment exposes a stable JSON contract and a single
 * row/zone endpoint for partial refreshes of the Vue rail island.
 */
class TodayVueContractTest extends TestCase
{
    use RefreshDatabase;

    private function day(): string
    {
        return today()->toDateString();
    }

    private function boxWithParent(User $user): array
    {
        $project = Project::factory()->create(['user_id' => $user->id, 'name' => 'Math']);
        $parent = Task::create(['user_id' => $user->id, 'title' => 'Chapter 2', 'status' => 'to_do', 'project_id' => $project->id]);
        $a = Task::create(['user_id' => $user->id, 'title' => 'Topic A', 'status' => 'to_do', 'parent_id' => $parent->id, 'project_id' => $project->id]);
        $b = Task::create(['user_id' => $user->id, 'title' => 'Topic B', 'status' => 'to_do', 'parent_id' => $parent->id, 'project_id' => $project->id]);

        $res = $this->actingAs($user)->postJson(route('plans.bundles.store'), [
            'week_start' => WeeklyPlan::weekStartFor($this->day())->toDateString(),
            'date' => $this->day(),
            'members' => [
                ['task_id' => $a->id, 'planned_quantity' => 10, 'quantity_unit' => 'page'],
                ['task_id' => $b->id, 'planned_quantity' => 10, 'quantity_unit' => 'page'],
            ],
        ]);
        $res->assertCreated();

        return [$parent, PlanItem::findOrFail($res->json('item.id'))];
    }

    public function test_fragment_returns_the_json_contract_with_html_fragments(): void
    {
        $user = User::factory()->create();
        [$parent, $item] = $this->boxWithParent($user);

        $res = $this->actingAs($user)->getJson(route('planner.today.fragment', ['date' => $this->day()]));
        $res->assertOk()->assertJson(['ok' => true, 'date' => $this->day()]);
        $json = $res->json();

        foreach (['zones', 'unzoned', 'routines', 'now_next', 'summary', 'counts', 'goal', 'decision_queue', 'periods', 'labels', 'html_parts', 'html'] as $key) {
            $this->assertArrayHasKey($key, $json, "contract is missing {$key}");
        }
        $this->assertIsString($json['html'], 'the full body html stays a string');
        foreach (['nownext', 'daypath', 'legend', 'queue', 'goal', 'empty'] as $key) {
            $this->assertArrayHasKey($key, $json['html_parts'], "html fragment {$key} is missing");
            $this->assertIsString($json['html_parts'][$key]);
        }
        $this->assertStringContainsString('id="plTodayNowNext"', $json['html_parts']['nownext']);
        $this->assertStringContainsString('data-plt-daypath', $json['html_parts']['daypath']);

        $rows = collect($json['zones'])->flatMap(fn ($zone) => $zone['rows'])
            ->merge($json['unzoned'])->merge($json['routines']);
        $bundle = $rows->first(fn ($row) => $row['kind'] === 'bundle');
        $this->assertNotNull($bundle, 'the study box must be a contract row');

        foreach (['key', 'kind', 'title', 'subtitle', 'state', 'start', 'end', 'zone_id', 'chips', 'actions', 'is_bundle', 'members', 'parent_task_id', 'html'] as $key) {
            $this->assertArrayHasKey($key, $bundle, "row contract is missing {$key}");
        }
        $this->assertTrue($bundle['is_bundle']);
        $this->assertSame($parent->id, (int) $bundle['parent_task_id']);
        $this->assertSame('Chapter 2', $bundle['title']);
        $this->assertCount(2, $bundle['members']);
        $this->assertArrayHasKey('update_url', $bundle['members'][0]);
        $this->assertIsArray($bundle['actions']);
        $this->assertIsArray($bundle['chips']);
        /* The box sheet owns every form now: no inline box or done forms. */
        $this->assertStringContainsString('pl-today-menu', $bundle['html']['actions']);
        $this->assertStringContainsString('data-plt-action', $bundle['html']['actions']);
        $this->assertStringNotContainsString('Done with time', $bundle['html']['actions']);
        $this->assertSame('', trim((string) $bundle['html']['forms']));
    }

    public function test_bundle_row_carries_the_recorded_session_and_modal_hook(): void
    {
        $user = User::factory()->create();
        [, $item] = $this->boxWithParent($user);

        \App\Models\TimeEntry::create([
            'user_id' => $user->id, 'plan_item_id' => $item->id,
            'started_at' => now()->subMinutes(40), 'ended_at' => now(),
            'duration_seconds' => 2400, 'status' => 'stopped',
            'is_study' => true, 'pages_read' => 13, 'activity_type' => 'reading',
        ]);
        \App\Models\DayLog::create([
            'user_id' => $user->id, 'date' => $this->day(), 'kind' => 'activity',
            'title' => 'Session', 'note' => 'recorded note', 'duration_seconds' => 2400,
            'amount' => 13, 'amount_unit' => 'page', 'plan_item_id' => $item->id,
            'logged_at' => '11:54',
        ]);
        $item->update(['session_closed_at' => now(), 'execution_status' => 'completed']);

        $json = $this->actingAs($user)
            ->getJson(route('planner.today.fragment', ['date' => $this->day()]))
            ->assertOk()->json();
        $bundle = collect($json['zones'])->flatMap(fn ($zone) => $zone['rows'])
            ->merge($json['unzoned'])->merge($json['routines'])
            ->first(fn ($row) => $row['kind'] === 'bundle');

        $this->assertNotNull($bundle['meta']['session']['closed_at']);
        $this->assertSame(40, (int) $bundle['meta']['session']['actual_minutes']);
        $this->assertEquals(13.0, (float) $bundle['meta']['session']['pages']);
        $this->assertSame('recorded note', $bundle['meta']['session']['note']);
        $this->assertStringContainsString('data-bundle-finish="'.$item->id.'"', (string) $json['html']);
        $this->assertStringContainsString('pl-today-bundle-session', (string) $json['html']);
    }

    public function test_fragment_render_html_keeps_the_legacy_shape(): void
    {
        $user = User::factory()->create();
        $this->boxWithParent($user);

        $json = $this->actingAs($user)
            ->getJson(route('planner.today.fragment', ['date' => $this->day(), 'render' => 'html']))
            ->assertOk()->json();

        $this->assertArrayHasKey('html', $json);
        $this->assertStringContainsString('id="plTodayRoot"', (string) $json['html']);
        $row = collect($json['zones'])->flatMap(fn ($z) => $z['rows'])
            ->merge($json['unzoned'])->merge($json['routines'])
            ->first(fn ($r) => $r['kind'] === 'bundle');
        $this->assertArrayHasKey('payload', $row);
        $this->assertArrayNotHasKey('html', $row, 'legacy shape has no per-row html fragments');
    }

    public function test_row_endpoint_returns_one_row_and_its_zone(): void
    {
        $user = User::factory()->create();
        [, $item] = $this->boxWithParent($user);

        $fragment = $this->actingAs($user)->getJson(route('planner.today.fragment', ['date' => $this->day()]))->json();
        $row = collect($fragment['zones'])->flatMap(fn ($z) => $z['rows'])
            ->merge($fragment['unzoned'])->merge($fragment['routines'])
            ->first(fn ($r) => $r['kind'] === 'bundle');
        $key = $row['key'];

        $res = $this->actingAs($user)->getJson(route('planner.today.row', ['date' => $this->day(), 'key' => $key]));
        $res->assertOk()->assertJson(['ok' => true, 'key' => $key]);
        $json = $res->json();
        $this->assertSame($key, $json['row']['key']);
        $this->assertSame('Chapter 2', $json['row']['title']);
        $this->assertTrue($json['row']['is_bundle']);
        $this->assertIsString($json['row']['html']['actions']);
        $this->assertArrayHasKey('counts', $json);
        $this->assertArrayHasKey('summary', $json);
        $this->assertArrayHasKey('zone', $json);
        $this->assertSame((int) $item->id, (int) $json['row']['payload']['plan_item_id']);

        /* One day zone plus a clocked log: ?zone= returns that whole zone. */
        $zone = \App\Models\DayZone::create([
            'user_id' => $user->id, 'name' => 'Day', 'kind' => 'focus',
            'start_time' => '00:00', 'end_time' => '23:59', 'sort_order' => 0, 'is_active' => true,
        ]);
        \App\Models\DayLog::create([
            'user_id' => $user->id, 'date' => $this->day(), 'kind' => \App\Models\DayLog::KIND_ACTIVITY,
            'title' => 'Clocked walk', 'start_time' => '10:00', 'end_time' => '10:30', 'duration_seconds' => 1800,
        ]);
        $fragment = $this->actingAs($user)->getJson(route('planner.today.fragment', ['date' => $this->day()]))->json();
        $zoned = collect($fragment['zones'])->flatMap(fn ($z) => $z['rows'])->first(fn ($r) => $r['kind'] === 'daylog');
        $this->assertNotNull($zoned);
        $zoneId = (int) $zoned['zone_id'];
        $this->assertSame((int) $zone->id, $zoneId);
        $this->assertGreaterThan(0, $zoneId);
        $zone = $this->actingAs($user)->getJson(route('planner.today.row', ['date' => $this->day(), 'zone' => $zoneId]))
            ->assertOk()->json();
        $this->assertSame($zoneId, (int) $zone['zone']['id']);
        $this->assertIsArray($zone['zone']['rows']);
        $this->assertContains($zoned['key'], collect($zone['zone']['rows'])->pluck('key')->all());
    }

    public function test_row_endpoint_checks_ownership_and_input(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->boxWithParent($owner);

        $fragment = $this->actingAs($owner)->getJson(route('planner.today.fragment', ['date' => $this->day()]))->json();
        $key = collect($fragment['zones'])->flatMap(fn ($z) => $z['rows'])->merge($fragment['unzoned'])->merge($fragment['routines'])->first()['key'];

        $this->actingAs($other)->getJson(route('planner.today.row', ['date' => $this->day(), 'key' => $key]))->assertNotFound();
        $this->actingAs($other)->getJson(route('planner.today.row', ['date' => $this->day(), 'zone' => 999999]))->assertNotFound();
        $this->actingAs($owner)->getJson(route('planner.today.row', ['date' => $this->day(), 'key' => 'no-such-row']))->assertNotFound();
        $this->actingAs($owner)->getJson(route('planner.today.row', ['date' => $this->day()]))->assertNotFound();
        $this->actingAs($owner)->getJson(route('planner.today.row', ['date' => 'bad-date', 'key' => $key]))->assertNotFound();
    }

    public function test_row_endpoint_rejects_a_guest(): void
    {
        $this->getJson(route('planner.today.row', ['date' => $this->day(), 'key' => 'task:1']))->assertUnauthorized();
        $this->getJson(route('planner.today.fragment', ['date' => $this->day()]))->assertUnauthorized();
    }

    public function test_page_loads_the_vue_island_unless_vue_is_zero(): void
    {
        $user = User::factory()->create();

        $on = $this->actingAs($user)->get(route('planner.index', ['view' => 'day', 'today_view' => 'today']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('data-vue="1"', $on);
        $this->assertStringContainsString('assets/js/planner-today-vue.js', $on);
        $this->assertStringContainsString('assets/vendor/vue/vue.global.prod.js', $on);
        $this->assertStringContainsString('data-row-url=', $on);

        $off = $this->actingAs($user)->get(route('planner.index', ['view' => 'day', 'today_view' => 'today', 'vue' => '0']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('data-vue="0"', $off);
        $this->assertStringNotContainsString('assets/js/planner-today-vue.js', $off);
        $this->assertStringContainsString('assets/js/planner-today.js', $off);

        /* URLs in the section carry the date once, not twice. */
        foreach (['data-url', 'data-nownext-url', 'data-row-url', 'data-review-url'] as $attr) {
            $this->assertMatchesRegularExpression('/' . $attr . '="[^"]*\?date=' . $this->day() . '"/', $on);
            $this->assertDoesNotMatchRegularExpression('/' . $attr . '="[^"]*\?date=[^"]*\?/', $on);
        }
    }

    public function test_fragment_parts_load_separately_and_routines_sit_in_their_zone(): void
    {
        $user = User::factory()->create();
        $this->boxWithParent($user);
        \App\Models\DayZone::create([
            'user_id' => $user->id, 'name' => 'Day', 'kind' => 'focus',
            'start_time' => '00:00', 'end_time' => '23:59', 'sort_order' => 0, 'is_active' => true,
        ]);
        $morning = \App\Models\Routine::create(['user_id' => $user->id, 'title' => 'Morning Walk', 'frequency' => 'daily', 'time_period' => 'morning']);
        \App\Models\Routine::create(['user_id' => $user->id, 'title' => 'Untimed Habit', 'frequency' => 'daily']);

        $base = route('planner.today.fragment', ['date' => $this->day()]);
        $rail = $this->actingAs($user)->getJson($base.'&part=rail')->assertOk()->json();
        $this->assertSame('rail', $rail['part']);
        $this->assertArrayHasKey('zones', $rail);
        $this->assertArrayHasKey('html_parts', $rail);
        $this->assertArrayHasKey('daypath', $rail['html_parts']);
        $this->assertArrayNotHasKey('nownext', $rail['html_parts']);

        $rows = collect($rail['zones'])->flatMap(fn ($z) => $z['rows']);
        $routine = $rows->first(fn ($r) => $r['key'] === 'routine:'.$morning->id);
        $this->assertNotNull($routine, 'a routine with a time period sits inside the zone');
        $this->assertSame($rail['zones'][0]['id'], $routine['zone_id']);
        $this->assertStringContainsString('pl-today-routine-panel', $routine['html']['routine']);
        $this->assertStringContainsString('routine-step', $routine['html']['routine']);
        $this->assertTrue(collect($rail['routines'])->contains(fn ($r) => $r['title'] === 'Untimed Habit'));

        foreach (['nownext' => 'now_next', 'goal' => 'goal', 'queue' => 'decision_queue'] as $part => $field) {
            $res = $this->actingAs($user)->getJson($base.'&part='.$part)->assertOk()->json();
            $this->assertSame($part, $res['part']);
            $this->assertArrayHasKey($field, $res);
            $this->assertArrayHasKey($part, $res['html_parts']);
        }
    }

    public function test_rail_json_has_rows_for_task_routine_bundle_and_workout(): void
    {
        $user = User::factory()->create();
        $day = $this->day();
        $project = Project::factory()->create(['user_id' => $user->id]);
        \App\Models\DayZone::create([
            'user_id' => $user->id, 'name' => 'Day', 'kind' => 'focus',
            'start_time' => '00:00', 'end_time' => '23:59', 'sort_order' => 0, 'is_active' => true,
        ]);

        $scheduled = Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id, 'due_date' => $day, 'title' => 'Scheduled task',
        ]);
        $this->actingAs($user)->postJson(route('tasks.add-to-day', $scheduled), [])->assertOk();
        Task::factory()->create([
            'user_id' => $user->id, 'project_id' => $project->id, 'due_date' => $day, 'title' => 'Open task',
        ]);
        $this->boxWithParent($user);
        \App\Models\Routine::create(['user_id' => $user->id, 'title' => 'Morning Walk', 'frequency' => 'daily', 'time_period' => 'morning']);
        \App\Models\Routine::create(['user_id' => $user->id, 'title' => 'Untimed Habit', 'frequency' => 'daily']);
        $wplan = \App\Models\WorkoutPlan::create(['user_id' => $user->id, 'title' => 'W', 'status' => 'active']);
        \App\Models\WorkoutDay::create([
            'workout_plan_id' => $wplan->id, 'weekday' => strtolower(today()->format('l')),
            'title' => 'Legs', 'type' => 'training',
        ]);

        $base = route('planner.today.fragment', ['date' => $day]);
        foreach ([$this->actingAs($user)->getJson($base)->assertOk()->json(),
                  $this->actingAs($user)->getJson($base.'&part=rail')->assertOk()->json()] as $json) {
            $zoneRows = collect($json['zones'])->flatMap(fn ($z) => $z['rows']);
            $all = $zoneRows->merge($json['unzoned'])->merge($json['routines']);
            foreach (['plan', 'task', 'bundle', 'routine', 'workout'] as $kind) {
                $this->assertTrue($all->contains(fn ($r) => $r['kind'] === $kind), "the rail JSON must contain a {$kind} row");
            }
            $this->assertNotEmpty($json['zones'][0]['rows'], 'zone 1 must carry rows');
            $this->assertSame(count($json['zones'][0]['rows']), $json['zones'][0]['item_count']);
            $this->assertContains('Untimed Habit', collect($json['routines'])->pluck('title')->all());
            $this->assertTrue($zoneRows->contains(fn ($r) => $r['title'] === 'Morning Walk'), 'a routine with a time period sits in a zone');
        }
    }

    public function test_contract_keys_match_the_keys_the_vue_island_reads(): void
    {
        $js = file_get_contents(public_path('assets/js/planner-today-vue.js'));
        $this->assertSame(1, preg_match('/var CONTRACT_KEYS = (\{[\s\S]*?\});/', $js, $m), 'CONTRACT_KEYS must exist in the Vue island');
        $jsKeys = json_decode($m[1], true);
        $this->assertIsArray($jsKeys);
        $this->assertSame(\App\Services\Plan\TodayContractService::CONTRACT_KEYS, $jsKeys, 'PHP and JS contract keys must match');

        $user = User::factory()->create();
        \App\Models\DayZone::create([
            'user_id' => $user->id, 'name' => 'Day', 'kind' => 'focus',
            'start_time' => '00:00', 'end_time' => '23:59', 'sort_order' => 0, 'is_active' => true,
        ]);
        $this->boxWithParent($user);
        $json = $this->actingAs($user)
            ->getJson(route('planner.today.fragment', ['date' => $this->day()]))
            ->assertOk()->json();

        $dayKeys = array_values(array_diff(array_keys($json), ['ok']));
        sort($dayKeys);
        $expected = $jsKeys['day'];
        sort($expected);
        $this->assertSame($expected, $dayKeys, 'day JSON keys must equal CONTRACT_KEYS.day');

        $row = collect($json['zones'])->flatMap(fn ($z) => $z['rows'])
            ->merge($json['unzoned'])->merge($json['routines'])->first();
        $this->assertNotNull($row);
        $rowKeys = array_keys($row);
        sort($rowKeys);
        $expectedRow = $jsKeys['row'];
        sort($expectedRow);
        $this->assertSame($expectedRow, $rowKeys, 'row JSON keys must equal CONTRACT_KEYS.row');

        $zone = $json['zones'][0];
        $zoneKeys = array_keys($zone);
        sort($zoneKeys);
        $expectedZone = $jsKeys['zone'];
        sort($expectedZone);
        $this->assertSame($expectedZone, $zoneKeys, 'zone JSON keys must equal CONTRACT_KEYS.zone');
    }

    public function test_lab_page_renders_the_same_today_shell(): void
    {
        $user = User::factory()->create();

        $on = $this->actingAs($user)->get(route('planner.today.lab', ['date' => $this->day()]))
            ->assertOk()->getContent();
        $this->assertStringContainsString('id="plTodayHost"', $on);
        $this->assertStringContainsString('class="pl-today-shell"', $on);
        $this->assertStringContainsString('data-vue="1"', $on);
        $this->assertStringContainsString('assets/js/planner-today-vue.js', $on);
        $this->assertStringContainsString('assets/js/planner-today.js', $on);
        $this->assertStringContainsString('assets/js/planner-today-add.js', $on);

        $off = $this->actingAs($user)->get(route('planner.today.lab', ['date' => $this->day(), 'vue' => '0']))
            ->assertOk()->getContent();
        $this->assertStringContainsString('data-vue="0"', $off);
        $this->assertStringNotContainsString('assets/js/planner-today-vue.js', $off);
    }

    public function test_fragment_accepts_a_single_date_query_with_and_without_vue(): void
    {
        $user = User::factory()->create();
        $this->boxWithParent($user);

        $url = route('planner.today.fragment', ['date' => $this->day()]);
        $this->assertSame(1, substr_count($url, 'date='));

        $this->actingAs($user)->getJson($url)
            ->assertOk()->assertJson(['ok' => true, 'date' => $this->day()]);
        $this->actingAs($user)->getJson($url . '&vue=0')
            ->assertOk()->assertJson(['ok' => true, 'date' => $this->day()]);

        $this->actingAs($user)->getJson(route('planner.today.nownext', ['date' => $this->day()]))->assertOk();
        $this->actingAs($user)->getJson(route('planner.today.review', ['date' => $this->day()]))->assertOk();
    }
}
