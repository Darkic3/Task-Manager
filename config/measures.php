<?php

return [
    // Minimum completed leaf tasks before a real-rate suggestion is shown.
    'min_samples' => 5,
    // Relative change vs the current set rate that re-arms a suggestion.
    'suggest_threshold_ratio' => 0.15,
    // Measure kinds for project scale/speed profiles.
    // rate_mode: units_per_hour | minutes_per_unit | none
    'kinds' => [
        'reading' => [
            'label_fa' => 'مطالعه',
            'unit_label_fa' => 'صفحه',
            'rate_mode' => 'units_per_hour',
            'supports_history_suggestion' => true,
            'default_unit_minutes' => null,
        ],
        'practice' => [
            'label_fa' => 'تمرین',
            'unit_label_fa' => 'مسئله',
            'rate_mode' => 'units_per_hour',
            'supports_history_suggestion' => true,
            'default_unit_minutes' => null,
        ],
        'items' => [
            'label_fa' => 'موردی',
            'unit_label_fa' => 'مورد',
            'rate_mode' => 'units_per_hour',
            'supports_history_suggestion' => false,
            'default_unit_minutes' => null,
        ],
        'duration' => [
            'label_fa' => 'زمانی',
            'unit_label_fa' => 'دقیقه',
            'rate_mode' => 'none',
            'supports_history_suggestion' => false,
            'default_unit_minutes' => 1,
        ],
        'checkoff' => [
            'label_fa' => 'انجامی',
            'unit_label_fa' => 'بار',
            'rate_mode' => 'minutes_per_unit',
            'supports_history_suggestion' => false,
            'default_unit_minutes' => null,
        ],
    ],
];
