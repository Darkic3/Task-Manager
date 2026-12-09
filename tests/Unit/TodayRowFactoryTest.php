<?php

namespace Tests\Unit;

use App\Services\Plan\TodayRow;
use App\Services\Plan\TodayRowFactory;
use Tests\TestCase;

class TodayRowFactoryTest extends TestCase
{
    private TodayRowFactory $factory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->factory = new TodayRowFactory;
    }

    private function raw(array $overrides = []): array
    {
        return array_replace_recursive([
            'key' => 'plan:10',
            'source' => 'plan',
            'origin' => 'planned',
            'state' => 'pending',
            'title' => 'Write',
            'subtitle' => 'Project',
            'start' => '09:00',
            'end' => '09:30',
            'planned_minutes' => 30,
            'actual_minutes' => 12,
            'pages' => 2,
            'quantity' => null,
            'quantity_unit' => null,
            'workout' => null,
            'is_bundle' => false,
            'members_done' => 0,
            'members_total' => 0,
            'has_unrecorded' => false,
            'moves_count' => 0,
            'ids' => [
                'task_id' => 5, 'workout_day_id' => null, 'session_id' => null,
                'time_entry_id' => null, 'daylog_id' => null,
            ],
            'plan_item_id' => 10,
        ], $overrides);
    }

    public function test_plan_row_maps_kind_chips_and_actions(): void
    {
        $row = $this->factory->fromTimeline($this->raw(['moves_count' => 3]), 2, 0, '2026-12-09', true);

        $this->assertSame(TodayRow::KIND_PLAN, $row->kind);
        $this->assertSame('zone:2', $row->group);
        $this->assertContains('timer', $row->actions);
        $this->assertContains('complete', $row->actions);
        $this->assertContains('carry', $row->actions);
        $this->assertContains('set_time', $row->actions);
        $this->assertSame(5, $row->payload['task_id']);
        $this->assertSame(10, $row->payload['plan_item_id']);
        $this->assertContains('09:00–09:30', array_column($row->chips, 'text'));
    }

    public function test_bundle_row_exposes_members_and_record_action(): void
    {
        $row = $this->factory->fromTimeline($this->raw([
            'key' => 'plan:20',
            'plan_item_id' => 20,
            'is_bundle' => true,
            'members_done' => 1,
            'members_total' => 2,
            'has_unrecorded' => true,
            'ids' => ['task_id' => null],
        ]), null, 1, '2026-12-09', false);

        $this->assertSame(TodayRow::KIND_BUNDLE, $row->kind);
        $this->assertContains('bundle_members', $row->actions);
        $this->assertContains('bundle_finish', $row->actions);
        $this->assertContains('1/2 '.__('topics'), array_column($row->chips, 'text'));
    }

    public function test_workout_plan_row_gets_workout_action(): void
    {
        $row = $this->factory->fromTimeline($this->raw([
            'key' => 'plan:30',
            'plan_item_id' => 30,
            'ids' => ['task_id' => null, 'workout_day_id' => 7],
        ]), 3, 2, '2026-12-09', true);

        $this->assertSame(TodayRow::KIND_WORKOUT, $row->kind);
        $this->assertContains('workout_start', $row->actions);
    }

    public function test_task_row_without_clock_can_assign_zone(): void
    {
        $row = $this->factory->fromTimeline($this->raw([
            'key' => 'task:8',
            'source' => 'task',
            'plan_item_id' => null,
            'start' => null,
            'end' => null,
            'ids' => ['task_id' => 8],
        ]), null, 3, '2026-12-09', false);

        $this->assertSame(TodayRow::KIND_TASK, $row->kind);
        $this->assertContains('toggle', $row->actions);
        $this->assertContains('assign_zone', $row->actions);
        $this->assertSame(TodayRow::GROUP_UNZONED, $row->group);
    }

    public function test_time_row_block_override_action(): void
    {
        $row = $this->factory->fromTimeline($this->raw([
            'key' => 'te:4',
            'source' => 'time',
            'origin' => 'unplanned',
            'plan_item_id' => null,
            'single_entry' => ['id' => 4, 'override' => 'auto'],
            'ids' => ['task_id' => null, 'time_entry_id' => 4],
        ]), null, 4, '2026-12-09', false);

        $this->assertSame(TodayRow::KIND_TIME, $row->kind);
        $this->assertContains('block', $row->actions);
        $this->assertSame('time:4', $row->key);
    }

    public function test_daylog_row_gets_goal_class_action(): void
    {
        $row = $this->factory->fromTimeline($this->raw([
            'key' => 'dl:6',
            'source' => 'daylog',
            'origin' => 'unplanned',
            'plan_item_id' => null,
            'goal_class' => 'aligned',
            'ids' => ['task_id' => null, 'daylog_id' => 6],
        ]), null, 5, '2026-12-09', false);

        $this->assertSame(TodayRow::KIND_DAYLOG, $row->kind);
        $this->assertContains('goal_class', $row->actions);
        $this->assertSame('daylog:6', $row->key);
    }

    public function test_routine_key_is_normalized_and_linked(): void
    {
        $row = $this->factory->fromTimeline($this->raw([
            'key' => 'rt:9',
            'source' => 'routine',
            'plan_item_id' => null,
            'ids' => ['task_id' => null],
        ]), 1, 6, '2026-12-09', true);

        $this->assertSame(TodayRow::KIND_ROUTINE, $row->kind);
        $this->assertSame('routine:9', $row->key);
        $this->assertSame(9, $row->payload['routine_id']);
        $this->assertContains('open', $row->actions);
    }
}
