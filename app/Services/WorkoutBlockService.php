<?php

namespace App\Services;

use App\Models\DayZone;
use App\Models\DayZoneOverride;
use App\Models\PlanItem;
use App\Models\PlanMove;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Models\WorkoutDay;
use App\Models\WorkoutPlan;
use App\Models\WorkoutSession;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A5 workout blocks: one PlanItem per active-plan training day, generated
 * for today and future dates only. Idempotent via the unique
 * (user_id, date, workout_day_id) key; races are swallowed.
 *
 * Blocks are plain allocations: status/actuals always derive from the
 * WorkoutSession (DayTimelineService merges them, read-only).
 */
class WorkoutBlockService
{
    public function __construct(private readonly DayZoneService $zones) {}

    /**
     * Generate missing blocks for [$from, $to] (clamped to today..)
     * and clean up orphaned future blocks. Returns blocks created.
     */
    public function ensureBlocks(User $user, Carbon $from, Carbon $to): int
    {
        $start = $from->copy()->startOfDay()->max(today()->startOfDay());
        $end = $to->copy()->startOfDay();
        if ($start->gt($end)) {
            return 0;
        }

        $plans = $user->workoutPlans()->where('status', 'active')->with('days')->get();

        $zones = DayZone::forUser($user->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $overrides = DayZoneOverride::forUser($user->id)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get();

        // One-time placement for rows that predate zones (or were made
        // while the user had none): timed but unzoned and ungrouped rows
        // get their clock-derived zone. Rows the user explicitly ungrouped
        // (null times) are never touched.
        $this->backfillMissingZones($user, $start, $end, $zones, $overrides);

        if ($plans->isEmpty()) {
            $this->cleanupOrphans($user, $start, $end);
            $this->markMissed($user);

            return 0;
        }
        $weekCache = [];
        $created = 0;

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            // Same mapping as PlannerController@dayView: English day name.
            $weekday = strtolower($day->format('l'));
            foreach ($plans as $plan) {
                foreach ($plan->days->where('weekday', $weekday)->values() as $workoutDay) {
                    $created += $this->ensureBlock($user, $plan, $workoutDay, $day, $zones, $overrides, $weekCache) ? 1 : 0;
                }
            }
        }

        $this->cleanupOrphans($user, $start, $end);
        $this->markMissed($user);

        return $created;
    }

    /**
     * Missed workouts are final: pending past blocks with no session and no
     * recorded actuals become cancelled (reason auto_missed) so they never
     * surface in needs-attention, counts, or the upcoming drawer — and are
     * never carried into another day. Recorded work is never touched.
     */
    private function markMissed(User $user): int
    {
        $blocks = PlanItem::forUser($user->id)
            ->pending()
            ->whereNotNull('workout_day_id')
            ->whereDate('date', '<', today()->toDateString())
            ->withCount(['timeEntries', 'dayLogs'])
            ->get();

        if ($blocks->isEmpty()) {
            return 0;
        }

        $sessionKeys = WorkoutSession::where('user_id', $user->id)
            ->whereIn('workout_day_id', $blocks->pluck('workout_day_id')->unique()->values())
            ->whereDate('workout_date', '<', today()->toDateString())
            ->get(['workout_day_id', 'workout_date'])
            ->map(fn ($s) => $s->workout_day_id.'@'.($s->workout_date instanceof Carbon ? $s->workout_date->toDateString() : substr((string) $s->workout_date, 0, 10)))
            ->flip();

        $missed = 0;
        foreach ($blocks as $block) {
            $key = $block->workout_day_id.'@'.$block->date->toDateString();
            if (isset($sessionKeys[$key]) || $block->time_entries_count > 0 || $block->day_logs_count > 0) {
                continue; // something was recorded: keep the history as-is
            }
            $missed += $this->cancelAsMissed($block) ? 1 : 0;
        }

        // Legacy title-only shadows (workout_day_id NULL, created before the
        // column existed) for past days: same final state, matched by the
        // active plan's day title for that weekday so user rows are untouched.
        $titlesByWeekday = [];
        foreach ($user->workoutPlans()->where('status', 'active')->with('days')->get() as $plan) {
            foreach ($plan->days as $d) {
                $titlesByWeekday[strtolower($d->weekday)][] = $d->title;
            }
        }
        if (! empty($titlesByWeekday)) {
            $legacyBlocks = PlanItem::forUser($user->id)
                ->pending()
                ->whereNull('workout_day_id')
                ->whereDate('date', '<', today()->toDateString())
                ->withCount(['timeEntries', 'dayLogs'])
                ->get()
                ->filter(fn ($b) => in_array($b->title, $titlesByWeekday[strtolower(Carbon::parse($b->date->toDateString())->format('l'))] ?? [], true));
            $legacySessions = WorkoutSession::where('user_id', $user->id)
                ->whereDate('workout_date', '<', today()->toDateString())
                ->get(['workout_date', 'day_title'])
                ->map(fn ($s) => ($s->workout_date instanceof Carbon ? $s->workout_date->toDateString() : substr((string) $s->workout_date, 0, 10)).'@'.$s->day_title)
                ->flip();
            foreach ($legacyBlocks as $block) {
                $key = $block->date->toDateString().'@'.$block->title;
                if (isset($legacySessions[$key]) || $block->time_entries_count > 0 || $block->day_logs_count > 0) {
                    continue;
                }
                $missed += $this->cancelAsMissed($block) ? 1 : 0;
            }
        }

        return $missed;
    }

    /**
     * Flat unique day titles of the user's active workout plans. Used to
     * recognize (and exclude) pre-column legacy title shadows.
     *
     * @return string[]
     */
    public function activeDayTitles(User $user): array
    {
        $titles = [];
        foreach ($user->workoutPlans()->where('status', 'active')->with('days')->get() as $plan) {
            foreach ($plan->days as $day) {
                $titles[] = $day->title;
            }
        }

        return array_values(array_unique($titles));
    }

    private function cancelAsMissed(PlanItem $block): bool
    {
            DB::transaction(function () use ($block) {
                $block->moves()->create([
                    'from_date' => $block->date->toDateString(),
                    'to_date' => $block->date->toDateString(),
                    'from_period' => $block->period,
                    'to_period' => $block->period,
                    'from_time' => $block->start_time ? substr((string) $block->start_time, 0, 5) : null,
                    'to_time' => $block->start_time ? substr((string) $block->start_time, 0, 5) : null,
                    'from_zone_id' => $block->day_zone_id,
                    'to_zone_id' => $block->day_zone_id,
                    'move_type' => PlanMove::TYPE_CANCEL,
                    'reason' => 'auto_missed',
                ]);
                $block->update(['decision_status' => PlanItem::DECISION_CANCELLED]);
            });

        return true;
    }

    /**
     * Assign clock-derived zones to timed rows that have neither a zone
     * nor a period (e.g. blocks made before zones existed). Never touches
     * rows whose clock was explicitly cleared or that carry a period.
     */
    private function backfillMissingZones(User $user, Carbon $start, Carbon $end, Collection $zones, Collection $overrides): void
    {
        if ($zones->isEmpty()) {
            return;
        }
        $rows = PlanItem::forUser($user->id)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereNull('day_zone_id')
            ->whereNull('period')
            ->whereNotNull('start_time')
            ->get();
        if ($rows->isNotEmpty()) {
            $resolvedByDate = [];
            foreach ($rows as $row) {
                $key = $row->date->toDateString();
                $resolvedByDate[$key] ??= $this->resolvedFor($zones, $overrides, Carbon::parse($key));
                $zone = $this->zones->zoneFor($row, $resolvedByDate[$key]);
                if ($zone) {
                    $row->update(['day_zone_id' => $zone->id, 'period' => $zone->legacy_period]);
                }
            }
        }
        // Blocks that already have a zone but predate the period mirror
        // (created without it): fill the group label from their own zone.
        // Untouched when the zone is gone or custom (no legacy period).
        $ungrouped = PlanItem::forUser($user->id)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereNotNull('day_zone_id')
            ->whereNull('period')
            ->whereNotNull('start_time')
            ->with('zone:id,legacy_period')
            ->get();
        foreach ($ungrouped as $row) {
            if ($row->zone?->legacy_period) {
                $row->update(['period' => $row->zone->legacy_period]);
            }
        }
    }

    private function ensureBlock(User $user, WorkoutPlan $plan, WorkoutDay $workoutDay, Carbon $day, Collection $zones, Collection $overrides, array &$weekCache): bool
    {
        $dayKey = $day->toDateString();

        // Any existing row (pending OR decided) pins the slot: cancelling
        // must never regenerate, and double runs stay idempotent.
        $real = PlanItem::forUser($user->id)
            ->whereDate('date', $dayKey)
            ->where('workout_day_id', $workoutDay->id)
            ->first();
        if ($real) {
            $this->dedupeLegacyShadow($user, $real, $workoutDay->title, $dayKey);

            return false;
        }

        // Legacy rows created before the workout_day_id column existed
        // (title-only, workout_day_id NULL) describe the same slot. Heal
        // them in place instead of creating a second visible block.
        $legacy = PlanItem::forUser($user->id)
            ->whereDate('date', $dayKey)
            ->whereNull('workout_day_id')
            ->where('title', $workoutDay->title)
            ->withCount(['timeEntries', 'dayLogs'])
            ->orderBy('id')
            ->first();
        if ($legacy) {
            // A decided legacy row pins the slot like a real one: a
            // cancelled/backlog/carried workout must never regenerate.
            if ($legacy->decision_status !== PlanItem::DECISION_PENDING) {
                return false;
            }
            $startTime = $this->clock($plan->default_start_time);
            $endTime = $this->clock($plan->default_end_time);
            $expected = ($startTime && $endTime) ? $this->diffMinutes($startTime, $endTime) : null;
            $probe = new PlanItem(['user_id' => $user->id, 'title' => 'x', 'date' => $dayKey, 'start_time' => $legacy->start_time ?? $startTime]);
            $zoneId = $this->zones->zoneFor($probe, $this->resolvedFor($zones, $overrides, $day))?->id;
            $legacy->update([
                'workout_day_id' => $workoutDay->id,
                'start_time' => $legacy->start_time ?? $startTime,
                'end_time' => $legacy->end_time ?? $endTime,
                'day_zone_id' => $legacy->day_zone_id ?? $zoneId,
                'expected_minutes' => $legacy->expected_minutes ?? $expected,
            ]);

            return false;
        }

        $startTime = $this->clock($plan->default_start_time);
        $endTime = $this->clock($plan->default_end_time);
        $expected = ($startTime && $endTime) ? $this->diffMinutes($startTime, $endTime) : null;

        $weekKey = WeeklyPlan::weekStartFor($day)->toDateString();
        if (! isset($weekCache[$weekKey])) {
            $weekCache[$weekKey] = WeeklyPlan::firstOrCreate(
                ['user_id' => $user->id, 'week_start' => $weekKey],
                ['status' => WeeklyPlan::STATUS_DRAFT]
            );
        }
        /** @var WeeklyPlan $week */
        $week = $weekCache[$weekKey];

        $probe = new PlanItem(['user_id' => $user->id, 'title' => 'x', 'date' => $dayKey, 'start_time' => $startTime]);
        // Zone is the source of truth; the legacy period mirrors it so the
        // week board groups the block in its time band from day one.
        $zone = $this->zones->zoneFor($probe, $this->resolvedFor($zones, $overrides, $day));

        $sortOrder = (int) (PlanItem::where('weekly_plan_id', $week->id)->whereDate('date', $dayKey)->max('sort_order') ?? -1) + 1;

        try {
            PlanItem::create([
                'weekly_plan_id' => $week->id,
                'user_id' => $user->id,
                'title' => $workoutDay->title, // snapshot of the day title
                'date' => $dayKey,
                'period' => $zone?->legacy_period,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'day_zone_id' => $zone?->id,
                'workout_day_id' => $workoutDay->id,
                'expected_minutes' => $expected,
                'sort_order' => $sortOrder,
            ]);
        } catch (QueryException $e) {
            // Lost a creation race on (user_id, date, workout_day_id): the
            // other writer owns the slot now, which is the desired end state.
            return false;
        }

        return true;
    }

    /**
     * Remove a title-only legacy shadow (workout_day_id NULL, created
     * before the column existed) when the real block for the same slot
     * already exists. History moves are reassigned so nothing is lost;
     * rows with recorded actuals are never touched.
     */
    private function dedupeLegacyShadow(User $user, PlanItem $real, string $title, string $dayKey): void
    {
        $legacy = PlanItem::forUser($user->id)
            ->whereDate('date', $dayKey)
            ->whereNull('workout_day_id')
            ->where('title', $title)
            ->where('id', '!=', $real->id)
            ->withCount(['timeEntries', 'dayLogs'])
            ->orderBy('id')
            ->first();
        if (! $legacy) {
            return;
        }
        if ($legacy->decision_status !== PlanItem::DECISION_PENDING) {
            return;
        }
        if ($legacy->time_entries_count > 0 || $legacy->day_logs_count > 0) {
            return;
        }
        $hasSession = WorkoutSession::where('user_id', $user->id)
            ->whereDate('workout_date', $dayKey)
            ->where('day_title', $title)
            ->exists();
        if ($hasSession) {
            return;
        }
        DB::transaction(function () use ($legacy, $real) {
            $legacy->moves()->update(['plan_item_id' => $real->id]);
            $legacy->delete();
        });
    }

    /**
     * Delete future pending blocks whose day/plan is gone or inactive,
     * but only when nothing was ever recorded against them.
     */
    private function cleanupOrphans(User $user, Carbon $start, Carbon $end): int
    {
        $blocks = PlanItem::forUser($user->id)
            ->pending()
            ->whereNotNull('workout_day_id')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->with(['workoutDay:id,workout_plan_id', 'workoutDay.plan:id,status'])
            ->withCount(['timeEntries', 'dayLogs'])
            ->get();

        if ($blocks->isEmpty()) {
            return 0;
        }

        $sessionKeys = WorkoutSession::where('user_id', $user->id)
            ->whereBetween('workout_date', [$start->toDateString(), $end->toDateString()])
            ->get(['workout_day_id', 'workout_date'])
            ->map(fn ($s) => $s->workout_day_id.'@'.($s->workout_date instanceof Carbon ? $s->workout_date->toDateString() : substr((string) $s->workout_date, 0, 10)))
            ->flip();

        $deleted = 0;
        foreach ($blocks as $block) {
            $day = $block->workoutDay;
            $alive = $day && $day->plan && $day->plan->status === 'active';
            if ($alive) {
                continue;
            }
            $hasSession = isset($sessionKeys[$block->workout_day_id.'@'.$block->date->toDateString()]);
            if ($hasSession || $block->time_entries_count > 0 || $block->day_logs_count > 0) {
                continue; // recorded work is never auto-deleted
            }
            $block->delete();
            $deleted++;
        }

        return $deleted;
    }

    /**
     * Same resolution as DayZoneService::resolveForDate, from prefetched rows.
     */
    private function resolvedFor(Collection $zones, Collection $overrides, Carbon $day): array
    {
        $dayKey = $day->toDateString();
        $byZone = $overrides->filter(fn ($o) => ($o->date instanceof Carbon ? $o->date->toDateString() : substr((string) $o->date, 0, 10)) === $dayKey)->keyBy('day_zone_id');

        $resolved = [];
        foreach ($zones as $zone) {
            if (! $zone->applicableOn($day)) {
                continue;
            }
            $override = $byZone->get($zone->id);
            if ($override && $override->is_hidden) {
                continue;
            }
            $resolved[] = [
                'zone' => $zone,
                'name' => $override?->name ?? $zone->name,
                'start_time' => $this->clock($override?->start_time ?? $zone->start_time),
                'end_time' => $this->clock($override?->end_time ?? $zone->end_time),
                'is_hidden' => false,
            ];
        }
        usort($resolved, fn ($a, $b) => strcmp((string) $a['start_time'], (string) $b['start_time']));

        return array_values($resolved);
    }

    private function clock(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i');
        }
        $text = trim((string) $value);

        return strlen($text) >= 5 ? substr($text, 0, 5) : $text;
    }

    private function diffMinutes(string $start, string $end): ?int
    {
        $span = ((int) substr($end, 0, 2)) * 60 + ((int) substr($end, 3, 2))
            - (((int) substr($start, 0, 2)) * 60 + ((int) substr($start, 3, 2)));

        return $span > 0 ? $span : null;
    }
}
