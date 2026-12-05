<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Goal extends Model
{
    use HasFactory;

    public const KIND_GENERAL = 'general';
    public const KIND_EXAM = 'exam';
    public const KIND_SKILL = 'skill';
    public const KIND_PROJECT = 'project';
    public const KIND_HABIT = 'habit';

    public const KINDS = [self::KIND_GENERAL, self::KIND_EXAM, self::KIND_SKILL, self::KIND_HABIT, self::KIND_PROJECT];

    /** Kinds that carry a target date (habit is ongoing). Labels only — no behavior difference. */
    public const DATED_KINDS = [self::KIND_GENERAL, self::KIND_EXAM, self::KIND_SKILL, self::KIND_PROJECT];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_COMPLETED, self::STATUS_ARCHIVED];

    public const CURVES = ['linear', 'ease_in', 'ease_out'];

    protected $fillable = [
        'user_id',
        'title',
        'kind',
        'target_date',
        'start_date',
        'ramp_end_date',
        'project_id',
        'baseline_daily_minutes',
        'ideal_daily_minutes',
        'ramp_curve',
        'block_min_minutes',
        'active_day_min_minutes',
        'rest_weekdays',
        'status',
    ];

    protected $casts = [
        'target_date' => 'date',
        'start_date' => 'date',
        'ramp_end_date' => 'date',
        'rest_weekdays' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function weekTargets(): HasMany
    {
        return $this->hasMany(GoalWeekTarget::class)->orderBy('week_start');
    }

    public function projectTargets(): HasMany
    {
        return $this->hasMany(GoalWeekProjectTarget::class)->orderBy('week_start');
    }

    public function dayTargets(): HasMany
    {
        return $this->hasMany(GoalDayTarget::class)->orderBy('date');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(GoalReview::class)->orderBy('week_start');
    }

    public function routineLinks(): HasMany
    {
        return $this->hasMany(GoalRoutineLink::class)->orderBy('sort_order')->orderBy('id');
    }

    public function projectLinks(): HasMany
    {
        return $this->hasMany(GoalProjectLink::class)->orderBy('sort_order')->orderBy('id');
    }

    /** All linked project ids: legacy project_id + pivot links. */
    public function allProjectIds(): array
    {
        $ids = [];
        if ($this->project_id) {
            $ids[] = (int) $this->project_id;
        }
        foreach ($this->projectLinks as $link) {
            $ids[] = (int) $link->project_id;
        }

        return array_values(array_unique($ids));
    }

    public function scopeForUser($query, int $userId)
    {
        return $query->where('goals.user_id', $userId);
    }

    public function scopeActive($query)
    {
        return $query->where('goals.status', self::STATUS_ACTIVE);
    }

    public function isDated(): bool
    {
        return in_array($this->kind ?? self::KIND_GENERAL, self::DATED_KINDS, true)
            && $this->target_date !== null;
    }

    /** Generic target date (deadline). Null = ongoing habit. */
    public function targetDate(): ?\Carbon\Carbon
    {
        return $this->target_date?->copy();
    }

    public static function weekStartFor($date): Carbon
    {
        return WeeklyPlan::weekStartFor($date);
    }

    /**
     * Project ids under any of the user's ACTIVE goals (B7.9).
     * Time recorded against these counts as study (is_study=true).
     *
     * @return array<int>
     */
    public static function studyProjectIdsForUser(int $userId): array
    {
        $roots = static::forUser($userId)->active()->whereNotNull('project_id')->pluck('project_id')->map(fn ($v) => (int) $v)->all();
        $pivot = \App\Models\GoalProjectLink::where('user_id', $userId)
            ->whereIn('goal_id', static::forUser($userId)->active()->pluck('id'))
            ->pluck('project_id')->map(fn ($v) => (int) $v)->all();
        $roots = array_values(array_unique(array_merge($roots, $pivot)));
        if ($roots === []) {
            return [];
        }
        $childrenOf = [];
        foreach (\App\Models\Project::where('user_id', $userId)->get(['id', 'parent_id']) as $p) {
            if ($p->parent_id !== null) {
                $childrenOf[(int) $p->parent_id][] = (int) $p->id;
            }
        }
        $ids = [];
        $stack = $roots;
        $guard = 0;
        while ($stack !== [] && $guard++ < 1000) {
            $cur = array_pop($stack);
            if (in_array($cur, $ids, true)) {
                continue;
            }
            $ids[] = $cur;
            foreach ($childrenOf[$cur] ?? [] as $ch) {
                $stack[] = $ch;
            }
        }

        return $ids;
    }
}
