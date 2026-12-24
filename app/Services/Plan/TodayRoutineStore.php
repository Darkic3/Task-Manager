<?php

namespace App\Services\Plan;

use App\Models\Routine;

/**
 * Request-scoped map of the decorated routines of the day.
 *
 * TodayBoardService fills it in forDay(); the row contract and the blade row
 * read the same Routine model back so a routine row on the Today board can
 * render the full routine card of the routines box (same UI, same actions).
 */
class TodayRoutineStore
{
    /** @var array<int, Routine> */
    private array $routines = [];

    /** @param iterable<Routine> $routines */
    public function setMany(iterable $routines): void
    {
        $this->routines = [];
        foreach ($routines as $routine) {
            if ($routine instanceof Routine) {
                $this->routines[(int) $routine->id] = $routine;
            }
        }
    }

    public function get(?int $id): ?Routine
    {
        return $id ? ($this->routines[$id] ?? null) : null;
    }
}
