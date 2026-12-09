<?php

namespace App\Services\Plan;

/**
 * One renderable row of the merged «Today» board.
 *
 * A row is the single identity for one thing of the day: a task, a plan
 * item, a bundle, a workout block/session, a standalone activity, an
 * unplanned time entry, a day log or a routine. The board never emits two
 * rows for the same identity (see TodayBoardService).
 */
final class TodayRow
{
    public const KIND_TASK = 'task';

    public const KIND_PLAN = 'plan';

    public const KIND_BUNDLE = 'bundle';

    public const KIND_WORKOUT = 'workout';

    public const KIND_STANDALONE = 'standalone';

    public const KIND_TIME = 'time';

    public const KIND_DAYLOG = 'daylog';

    public const KIND_ROUTINE = 'routine';

    public const GROUP_ZONE = 'zone';

    public const GROUP_UNZONED = 'unzoned';

    public const GROUP_ROUTINES = 'routines';

    public function __construct(
        public string $key,
        public string $kind,
        public string $title,
        public ?string $subtitle = null,
        public string $group = self::GROUP_UNZONED,
        public ?int $zoneId = null,
        public ?string $period = null,
        public ?string $start = null,
        public ?string $end = null,
        public int $sort = 0,
        public string $state = 'pending',
        public array $chips = [],
        public array $actions = [],
        public array $payload = [],
        public array $meta = [],
    ) {}

    public function isSettled(): bool
    {
        return in_array($this->state, ['completed', 'skipped', 'cancelled'], true);
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'kind' => $this->kind,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'group' => $this->group,
            'zone_id' => $this->zoneId,
            'period' => $this->period,
            'start' => $this->start,
            'end' => $this->end,
            'sort' => $this->sort,
            'state' => $this->state,
            'chips' => $this->chips,
            'actions' => $this->actions,
            'payload' => $this->payload,
            'meta' => $this->meta,
        ];
    }
}
