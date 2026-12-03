<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeeklyExpectation extends Model
{
    use HasFactory;

    public const METRIC_DURATION = 'duration';

    public const METRIC_QUANTITY = 'quantity';

    public const METRIC_FREQUENCY = 'frequency';

    public const METRIC_COMPLETION = 'completion';

    public const METRICS = [
        self::METRIC_DURATION,
        self::METRIC_QUANTITY,
        self::METRIC_FREQUENCY,
        self::METRIC_COMPLETION,
    ];

    protected $fillable = [
        'weekly_plan_id',
        'title',
        'category',
        'metric_type',
        'target_value',
        'unit',
        'metric_source',
        'routine_id',
        'sort_order',
    ];

    public const SOURCES = [
        'study_minutes',
        'study_blocks',
        'study_pages',
        'study_tasks',
        'routine_adherence',
    ];

    protected $casts = [
        'target_value' => 'decimal:2',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(WeeklyPlan::class, 'weekly_plan_id');
    }

    public function routine(): BelongsTo
    {
        return $this->belongsTo(Routine::class)->withTrashed();
    }
}
