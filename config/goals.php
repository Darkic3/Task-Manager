<?php

return [
    'floor_ratio' => 0.7,
    'stretch_ratio' => 1.2,
    'growth_pct' => 10,
    'growth_min_minutes_per_day' => 10,
    'growth_max_pct' => 20,
    'shrink_pct' => 10,
    'hold_threshold' => 0.6,
    'carried_threshold' => 3,
    'zone_underuse_ratio' => 0.25,
    'ramp_headroom' => 1.10,
    // Extra (documented): trend is "noticeable" when last-day 7d avg differs
    // from first-day 7d avg by more than this fraction.
    'trend_pct' => 20,
    // Fallback average block length (minutes) when last week has no blocks.
    'default_block_minutes' => 50,
];
