<?php

namespace Tests\Feature;

use App\Models\DayLog;
use App\Models\PlanItem;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Plan\TaskSchedulingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlannerDayLayoutH2Test extends TestCase
{
    use RefreshDatabase;

    private function task(User $user, array $attrs = []): Task
    {
        return Task::factory()->create(array_merge([
            'user_id' => $user->id,
            'project_id' => Project::factory()->create(['user_id' => $user->id])->id,
            'status' => 'to_do',
            'due_date' => today()->toDateString(),
        ], $attrs));
    }

    public function test_day_view_compact_header_and_no_legacy_hero_or_note(): void
    {
        $user = User::factory()->create();
        $task = $this->task($user, ['title' => 'Due Today Task']);
        TaskSchedulingService::schedule($user, $task, today()->toDateString(), ['source' => 'test']);

        $html = $this->actingAs($user)->get(route('planner.index', ['view' => 'day']))->assertOk()->getContent();

        // Compact header affordances.
        $this->assertStringContainsString('pl-day-view', $html);
        $this->assertStringContainsString('data-pl-daylog-open', $html);
        $this->assertStringContainsString('pl-more-pop', $html);
        $this->assertStringContainsString('id="plLegacyToggle"', $html);
        $this->assertStringContainsString('id="plDayLogSheet"', $html);

        // Legacy hero + scheduled note are gone while the fragment is on.
        $this->assertStringNotContainsString('id="plNextUp"', $html);
        $this->assertStringNotContainsString('tlxScheduledNote', $html);

        // The legacy grid stays in the DOM (hidden client-side by default),
        // and counters are not duplicated in markup ids.
        $this->assertStringContainsString('id="plPendingBody"', $html);
        $this->assertSame(1, substr_count($html, 'id="plPendingCount"'));
    }

    public function test_legacy_grid_param_marks_section_visible(): void
    {
        $user = User::factory()->create();
        $this->task($user, ['title' => 'Legacy Visible Task']);

        $html = $this->actingAs($user)->get(route('planner.index', ['view' => 'day', 'legacy_grid' => 1]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('data-legacy-visible="1"', $html);
        $this->assertStringContainsString('Legacy Visible Task', $html);
    }

    public function test_unscheduled_due_task_appears_in_fragment_unzoned(): void
    {
        $user = User::factory()->create();
        $due = $this->task($user, ['title' => 'Unscheduled Due Task']);
        $scheduled = $this->task($user, ['title' => 'Scheduled Due Task']);
        TaskSchedulingService::schedule($user, $scheduled, today()->toDateString(), ['source' => 'test']);

        $frag = (string) $this->actingAs($user)
            ->getJson(route('plans.day.fragment', ['date' => today()->toDateString()]))
            ->assertOk()
            ->json('html');

        $this->assertStringContainsString('Unscheduled Due Task', $frag);
        $this->assertStringContainsString('Scheduled Due Task', $frag);
        $this->assertStringContainsString('data-task-row="'.$due->id.'"', $frag);
        // Exactly one row per task in the fragment (no double rendering).
        $this->assertSame(1, substr_count($frag, 'data-task-row="'.$due->id.'"'));
    }

    public function test_daylog_one_line_record_and_recent_candidates(): void
    {
        $user = User::factory()->create();

        // One-line record as the sheet composer sends it ("غذا و دوش ۴۵").
        $res = $this->actingAs($user)->postJson(route('day-logs.store'), [
            'date' => today()->toDateString(),
            'kind' => 'activity',
            'title' => 'غذا و دوش',
            'duration_seconds' => 45 * 60,
        ])->assertCreated();

        $entryId = $res->json('entry.id');
        $this->assertNotNull($entryId);
        $log = DayLog::find($entryId);
        $this->assertSame(45 * 60, (int) $log->duration_seconds);

        // Repeat the same title so it becomes a recent/repeat candidate.
        $this->actingAs($user)->postJson(route('day-logs.store'), [
            'date' => today()->toDateString(),
            'kind' => 'activity',
            'title' => 'غذا و دوش',
            'duration_seconds' => 30 * 60,
        ])->assertCreated();
        $this->actingAs($user)->postJson(route('day-logs.store'), [
            'date' => today()->toDateString(),
            'kind' => 'activity',
            'title' => 'غذا و دوش',
            'duration_seconds' => 20 * 60,
        ])->assertCreated();

        $candidates = $this->actingAs($user)->getJson(route('day-logs.candidates'))
            ->assertOk()
            ->json('habit');
        $this->assertNotEmpty($candidates);
        $this->assertSame('غذا و دوش', $candidates[0]['name']);
    }

    public function test_scheduled_counter_stays_exact_after_merge(): void
    {
        $user = User::factory()->create();
        $a = $this->task($user, ['title' => 'Counter A']);
        $b = $this->task($user, ['title' => 'Counter B']);
        TaskSchedulingService::schedule($user, $a, today()->toDateString(), ['source' => 'test']);
        // With dedupe, the scheduled task leaves the pending count exactly
        // once (it lives in the fragment list instead) — no double count.
        $counts = $this->actingAs($user)->getJson(route('planner.day-counts', ['date' => today()->toDateString(), 'dedupe' => 1]))
            ->assertOk()
            ->json();
        $this->assertSame(1, (int) $counts['scheduled']);
        $this->assertSame(1, (int) $counts['pending']);
        unset($b);
    }
}
