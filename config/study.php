<?php

return [
    // Minimum valid samples + total minutes for a level to be accepted.
    'min_samples' => 3,
    'min_total_minutes' => 30,
    // Look-back window and recency boost.
    'window_days' => 60,
    'recent_days' => 14,
    'recent_weight' => 2,
    // Outlier gate: per-session speed > median * multiplier is dropped.
    'outlier_multiplier' => 5,
    // Minimum duration for a session to count as a speed sample.
    'min_seconds' => 60,
];
