<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use HasFactory;

    /**
     * Study convention (کنکور ارشد): 1 weight unit = 1 study page.
     * Reports sum weight as "pages read"; Project daily goals with unit
     * `pages` compare against the same number. Validated 0–99 in
     * TaskController store/update.
     */
    public const WEIGHT_UNIT_PAGES = 'pages';

    protected $fillable = [
        'user_id',
        'project_id',
        'parent_id',
        'title',
        'description',
        'due_date',
        'time_period',
        'due_time',
        'priority',
        'status',
        'weight',
        'planned_pages',
        'volume',
        'auto_weight',
        'sort_order',
        'completed_at',
        'estimated_hours',
        'failed_at',
        'fail_note',
    ];

    protected $casts = [
        'due_date' => 'date',
        'completed_at' => 'datetime',
        'failed_at' => 'datetime',
        'auto_weight' => 'boolean',
        'volume' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function timeEntries()
    {
        return $this->hasMany(TimeEntry::class);
    }

    /** Direct plan allocations of this task (PlanItem.task_id). */
    public function planItems()
    {
        return $this->hasMany(PlanItem::class, 'task_id')->orderBy('date')->orderBy('sort_order')->orderBy('id');
    }

    /** Bundle memberships of this task (PlanItemTask rows). */
    public function bundleMemberships()
    {
        return $this->hasMany(PlanItemTask::class, 'task_id')->orderBy('sort_order')->orderBy('id');
    }

    public function parent()
    {
        return $this->belongsTo(Task::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Task::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    public function childrenRecursive()
    {
        return $this->children()->with('childrenRecursive');
    }

    /** A parent task may be completed only after every descendant is completed. */
    public function hasIncompleteDescendants(array $alsoCompleting = []): bool
    {
        $frontier = [$this->id];
        $guard = 0;

        while ($frontier !== [] && $guard++ < 1000) {
            $children = static::where('user_id', $this->user_id)
                ->whereIn('parent_id', $frontier)
                ->get(['id', 'status']);

            if ($children->contains(fn (self $child) => $child->status !== 'completed' && ! in_array((int) $child->id, $alsoCompleting, true))) {
                return true;
            }

            $frontier = $children->pluck('id')->all();
        }

        return false;
    }

    /** Reopen completed task/project ancestors when a descendant is reopened. */
    public function reopenCompletedAncestors(): void
    {
        $parent = $this->parent;
        $guard = 0;
        while ($parent && $guard++ < 100) {
            if ($parent->status === 'completed') {
                $parent->update(['status' => 'to_do', 'completed_at' => null]);
            }
            $parent = $parent->parent;
        }

        if ($this->project_id) {
            $project = $this->project;
            $guard = 0;
            while ($project && $guard++ < 100) {
                if ($project->status === 'completed') {
                    $project->update(['status' => 'in_progress']);
                }
                $project = $project->parent;
            }
        }
    }

    public static function statusProgress(string $status): float
    {
        return match ($status) {
            'completed' => 100.0,
            'in_review' => 75.0,
            'in_progress' => 50.0,
            'on_hold' => 10.0,
            default => 0.0,
        };
    }

    /**
     * Split decimal hours into [hours, minutes] for form inputs.
     */
    public static function splitHours($decimal): array
    {
        if ($decimal === null || $decimal === '') {
            return ['', ''];
        }
        $total = (int) round((float) $decimal * 60);
        $h = intdiv($total, 60);
        $m = $total % 60;

        return [$h > 0 ? $h : '', $m > 0 ? $m : ''];
    }

    /**
     * Combine hours + minutes inputs into decimal hours (null when empty).
     */
    public static function combineEstimate($hours, $minutes, $fallback = null): ?float
    {
        if (($hours === null || $hours === '') && ($minutes === null || $minutes === '')) {
            return ($fallback !== null && $fallback !== '') ? round((float) $fallback, 2) : null;
        }
        $total = ((int) ($hours ?? 0)) * 60 + ((int) ($minutes ?? 0));

        return $total > 0 ? round($total / 60, 2) : null;
    }

    /**
     * Human label like "1h 30m", "45m" or "2h" (null when unset).
     * Persian locale gets "۱ ساعت ۳۰ دقیقه" style labels.
     */
    public function estimatedLabel(): ?string
    {
        if ($this->estimated_hours === null) {
            return null;
        }
        [$h, $m] = static::splitHours($this->estimated_hours);
        $h = (int) $h;
        $m = (int) $m;
        if (app()->getLocale() === 'fa') {
            if ($h > 0 && $m > 0) {
                return app_num($h).' '.__('hour').' '.app_num($m).' '.__('minute');
            }
            if ($h > 0) {
                return app_num($h).' '.__('hour');
            }
            if ($m > 0) {
                return app_num($m).' '.__('minute');
            }

            return null;
        }
        if ($h > 0 && $m > 0) {
            return "{$h}h {$m}m";
        }
        if ($h > 0) {
            return "{$h}h";
        }
        if ($m > 0) {
            return "{$m}m";
        }

        return null;
    }

    /**
     * Pages this task is worth (manual weight, NULL-safe).
     * See WEIGHT_UNIT_PAGES: 1 weight unit = 1 study page.
     */
    public function pages(): float
    {
        return max(0.0, (float) ($this->weight ?? 1));
    }

    /**
     * Manual weight adjusted by time spent when auto_weight is on:
     * manual × (1 + actual/estimated), or manual × (1 + actual/10h).
     */
    public function effectiveWeight(): float
    {
        $manual = $this->pages();
        if (! $this->auto_weight) {
            return $manual;
        }

        $hours = $this->ownTimeSeconds() / 3600;
        if ($hours <= 0) {
            return $manual;
        }

        $estimated = (float) ($this->estimated_hours ?? 0);
        $factor = $estimated > 0 ? $hours / $estimated : $hours / 10;

        return round($manual * (1 + $factor), 2);
    }

    public function ownTimeSeconds(): int
    {
        if ($this->relationLoaded('timeEntries')) {
            $done = (int) $this->timeEntries->where('status', TimeEntry::STATUS_STOPPED)->sum('duration_seconds');
            $active = $this->timeEntries
                ->whereIn('status', [TimeEntry::STATUS_RUNNING, TimeEntry::STATUS_PAUSED])
                ->sum(fn ($e) => $e->elapsedSeconds());

            return $done + $active;
        }

        $done = (int) $this->timeEntries()
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->sum('duration_seconds');
        $active = $this->timeEntries()
            ->whereIn('status', [TimeEntry::STATUS_RUNNING, TimeEntry::STATUS_PAUSED])
            ->get()->sum(fn ($e) => $e->elapsedSeconds());

        return $done + $active;
    }

    public function totalTimeSeconds(): int
    {
        $ids = array_merge([$this->id], $this->descendantTaskIds());

        if (count($ids) === 1 && $this->relationLoaded('timeEntries')) {
            return $this->ownTimeSeconds();
        }

        $done = (int) TimeEntry::whereIn('task_id', $ids)
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->sum('duration_seconds');
        $active = TimeEntry::whereIn('task_id', $ids)
            ->whereIn('status', [TimeEntry::STATUS_RUNNING, TimeEntry::STATUS_PAUSED])
            ->get()->sum(fn ($e) => $e->elapsedSeconds());

        return $done + $active;
    }

    public function descendantTaskIds(): array
    {
        // Prefer already-loaded recursive relations (no queries).
        if ($this->relationLoaded('childrenRecursive')) {
            return $this->collectDescendantIds($this->childrenRecursive);
        }
        if ($this->relationLoaded('children')) {
            return $this->collectDescendantIds($this->children);
        }

        $ids = [];
        $stack = $this->children()->pluck('id')->all();
        $guard = 0;
        while (! empty($stack) && $guard++ < 1000) {
            $id = array_pop($stack);
            $ids[] = $id;
            foreach (Task::where('parent_id', $id)->pluck('id')->all() as $childId) {
                $stack[] = $childId;
            }
        }

        return $ids;
    }

    private function collectDescendantIds($children): array
    {
        $ids = [];
        foreach ($children as $child) {
            $ids[] = $child->id;
            if ($child instanceof self) {
                if ($child->relationLoaded('childrenRecursive')) {
                    $ids = array_merge($ids, $this->collectDescendantIds($child->childrenRecursive));
                } elseif ($child->relationLoaded('children')) {
                    $ids = array_merge($ids, $this->collectDescendantIds($child->children));
                }
            }
        }

        return $ids;
    }

    public function aggregateWeight(): float
    {
        if ($this->children->isEmpty()) {
            return $this->effectiveWeight();
        }

        $weight = 0.0;
        foreach ($this->children as $child) {
            $weight += $child->aggregateWeight();
        }

        return $weight;
    }

    /**
     * Progress (0-100): weighted average of subtasks, or own status if leaf.
     * Legacy behavior preserved: based on weight/status, NOT study sessions.
     */
    public function progressPercent(int $depth = 0): float
    {
        if ($depth > 50 || $this->children->isEmpty()) {
            return static::statusProgress($this->status);
        }

        $total = 0.0;
        $weighted = 0.0;
        foreach ($this->children as $child) {
            $w = $child->aggregateWeight();
            if ($w <= 0) {
                continue;
            }
            $total += $w;
            $weighted += $w * $child->progressPercent($depth + 1);
        }

        return $total > 0 ? round($weighted / $total, 1) : static::statusProgress($this->status);
    }

    // ── Study foundation (planned vs actual) ─────────────────────
    //
    // planned_pages: nullable study target (NULL = unknown, never invented).
    // actual pages/seconds: SUM over stopped study TimeEntries in subtree.
    // Parent direct sessions are ALWAYS counted (never silently dropped);
    // new direct sessions on non-leaf tasks are rejected at the controller
    // layer to prevent future double-counting.

    public function plannedStudyPages(): ?float
    {
        return $this->planned_pages !== null ? max(0.0, (float) $this->planned_pages) : null;
    }

    /** Subtree task ids including self (cycle-safe, iterative). */
    public function studySubtreeIds(): array
    {
        $ids = [(int) $this->id];
        $stack = [(int) $this->id];
        $guard = 0;
        while (! empty($stack) && $guard++ < 1000) {
            $children = static::where('user_id', $this->user_id)
                ->whereIn('parent_id', $stack)->pluck('id')->all();
            $children = array_values(array_diff(array_map('intval', $children), $ids));
            if ($children === []) {
                break;
            }
            $ids = array_merge($ids, $children);
            $stack = $children;
        }

        return $ids;
    }

    public function actualStudyPages(): float
    {
        $ids = $this->studySubtreeIds();
        $direct = (float) TimeEntry::whereIn('task_id', $ids)
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->where('is_study', true)
            ->whereNotNull('pages_read')
            ->sum('pages_read');
        $shared = (float) \App\Models\TimeEntryTaskShare::whereIn('task_id', $ids)
            ->where('user_id', $this->user_id)
            ->sum('pages');

        return round(max(0.0, $direct + $shared), 1);
    }

    public function actualStudySeconds(): int
    {
        $ids = $this->studySubtreeIds();
        $direct = (int) TimeEntry::whereIn('task_id', $ids)
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->where('is_study', true)
            ->sum('duration_seconds');
        $shared = (int) \App\Models\TimeEntryTaskShare::whereIn('task_id', $ids)
            ->where('user_id', $this->user_id)
            ->sum('seconds');

        return $direct + $shared;
    }

    public function subtreePlannedPages(): ?float
    {
        $ids = $this->studySubtreeIds();
        $sum = static::whereIn('id', $ids)->whereNotNull('planned_pages')->sum('planned_pages');

        $hasAny = static::whereIn('id', $ids)->whereNotNull('planned_pages')->exists();

        return $hasAny ? round(max(0.0, (float) $sum), 1) : null;
    }

    public function remainingStudyPages(): ?float
    {
        $planned = $this->subtreePlannedPages();
        if ($planned === null) {
            return null;
        }

        return round(max(0.0, $planned - $this->actualStudyPages()), 1);
    }

    /** Study progress 0-100 capped; null when target unknown. Extra pages preserved in actual. */
    public function studyProgressPercent(): ?float
    {
        $planned = $this->subtreePlannedPages();
        if ($planned === null || $planned <= 0) {
            return null;
        }

        return round(min(100.0, $this->actualStudyPages() / $planned * 100), 2);
    }

    /** True when this task has children AND own direct study sessions (legacy overlap flag). */
    public function hasLegacyParentDirectSessions(): bool
    {
        if ($this->children->isEmpty() && ! $this->relationLoaded('childrenRecursive')) {
            if (static::where('parent_id', $this->id)->exists() === false) {
                return false;
            }
        } else {
            if ($this->children->isEmpty()) {
                return false;
            }
        }

        return TimeEntry::where('task_id', $this->id)
            ->where('status', TimeEntry::STATUS_STOPPED)
            ->where('is_study', true)
            ->exists();
    }

    public function studySessions()
    {
        return $this->hasMany(TimeEntry::class)->where('is_study', true)->orderByDesc('started_at');
    }

    /**
     * Effective volume for this task (S1-compatible).
     * - effective kind = reading → planned_pages (legacy study target)
     * - otherwise → volume column
     * weight / auto_weight / planned_pages behavior is untouched.
     */
    public function volumeOrNull(): ?float
    {
        try {
            $kind = \App\Services\Measure\ProjectMeasureResolver::forTask($this)['kind'] ?? null;
        } catch (\Throwable $e) {
            $kind = null;
        }
        if ($kind === 'reading') {
            return $this->planned_pages !== null ? max(0.0, (float) $this->planned_pages) : null;
        }

        return $this->volume !== null ? max(0.0, (float) $this->volume) : null;
    }

    /**
     * Inverse of volumeOrNull(): stores into planned_pages for reading,
     * into volume otherwise. Persists the task.
     */
    public function setVolume(float $value): void
    {
        try {
            $kind = \App\Services\Measure\ProjectMeasureResolver::forTask($this)['kind'] ?? null;
        } catch (\Throwable $e) {
            $kind = null;
        }
        if ($kind === 'reading') {
            $this->planned_pages = max(0.0, $value);
        } else {
            $this->volume = max(0.0, $value);
        }
        $this->save();
    }

    public function getStatusColorAttribute()
    {
        switch ($this->status) {
            case 'to_do':
                return 'primary';
            case 'in_progress':
                return 'warning';
            case 'on_hold':
                return 'secondary';
            case 'in_review':
                return 'info';
            case 'completed':
                return 'success';
            default:
                return 'secondary';
        }
    }

    public function checklistItems()
    {
        return $this->hasMany(ChecklistItem::class);
    }

    /**
     * Explicit "failed / won't do it" marker (independent of status).
     * A failed task renders red with its note until it is undone or completed.
     */
    public function isFailed(): bool
    {
        return $this->failed_at !== null;
    }

    public function fail(?string $note = null, $rescheduleDate = null): void
    {
        $this->failed_at = now();
        if ($note !== null) {
            $this->fail_note = mb_substr(trim($note), 0, 2000) ?: null;
        }
        if (! $rescheduleDate) {
            $this->save();
            return;
        }
        // S1″: fail marker persists first; the date move goes through the
        // single scheduling point (task ⇄ item + PlanMove stay together).
        $this->save();
        $user = $this->user ?? User::where('id', $this->user_id)->first();
        $dateKey = Carbon::parse($rescheduleDate)->toDateString();
        if ($user) {
            \App\Services\Plan\TaskSchedulingService::reschedule(
                $user, $this->fresh(), $dateKey, ['source' => 'planner.fail', 'reason' => 'fail-reschedule']
            );
            $this->refresh();
        } else {
            $this->due_date = $dateKey;
            $this->save();
        }
    }

    public function unfail(): void
    {
        $this->failed_at = null;
        $this->fail_note = null;
        $this->save();
    }

    /**
     * Human label for the assigned time-of-day period, if any.
     */
    public function periodLabel(): ?string
    {
        if (! $this->time_period) {
            return null;
        }

        $label = config("routines.periods.{$this->time_period}.label");

        return $label ? __($label) : __(ucfirst((string) $this->time_period));
    }

    public function periodIcon(): ?string
    {
        if (! $this->time_period) {
            return null;
        }

        return config("routines.periods.{$this->time_period}.icon");
    }

    public function periodColor(): ?string
    {
        if (! $this->time_period) {
            return null;
        }

        return config("routines.periods.{$this->time_period}.color");
    }

    /**
     * Scheduling order for the assigned period (matches routines' config).
     */
    public function periodOrder(): int
    {
        if (! $this->time_period) {
            return 99;
        }

        return (int) config("routines.periods.{$this->time_period}.order", 99);
    }

    /**
     * Exact time the task is planned for, formatted for display (null when unset).
     */
    public function dueTimeLabel(): ?string
    {
        if (! $this->due_time) {
            return null;
        }

        try {
            return app_time($this->due_time) ?: null;
        } catch (\Exception $e) {
            return null;
        }
    }
}
