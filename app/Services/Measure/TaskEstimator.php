<?php

namespace App\Services\Measure;

use App\Models\Task;
use App\Models\User;
use App\Services\Study\StudySpeedService;

/**
 * Estimates minutes + quantity when adding a task to a day/week plan.
 * One-way: fills the form at creation time, never rewrites stored rows.
 *
 * Chain:
 *  a) task volume (or given split quantity) + project manual rate
 *  b) history speed (medium/high confidence, display-only)
 *  c) task estimated_hours
 *  d) needs_input
 */
final class TaskEstimator
{
    /**
     * @return array{minutes:?int,quantity:?float,unit_label:?string,source:?string,rate_per_hour:?float,needs_input:bool,reason:string}
     */
    public static function estimate(User $user, Task $task, ?float $quantity = null): array
    {
        $volume = $quantity ?? $task->volumeOrNull();
        $profile = ProjectMeasureResolver::forTask($task);
        $unit = $profile['unit_label'] ?? null;
        $kind = $profile['kind'] ?? null;

        // (a) manual project rate.
        if ($volume !== null && $volume > 0 && $profile !== null) {
            $minutes = self::minutesFromRate($kind, $volume, $profile);
            if ($minutes !== null) {
                $rate = $profile['rate_per_hour'] ?? null;
                if ($kind === 'checkoff') {
                    $rate = null;
                }

                return [
                    'minutes' => $minutes,
                    'quantity' => round($volume, 2),
                    'unit_label' => $unit,
                    'source' => 'measure',
                    'rate_per_hour' => $rate !== null ? (float) $rate : null,
                    'needs_input' => false,
                    'reason' => __('From :volume :unit ÷ :rate', [
                        'volume' => rtrim(rtrim(number_format($volume, 2, '.', ''), '0'), '.'),
                        'unit' => $unit ?? '',
                        'rate' => self::rateLabel($kind, $profile),
                    ]),
                ];
            }
        }

        // (b) history speed (display-only, never stored).
        if ($volume !== null && $volume > 0) {
            try {
                $speed = StudySpeedService::forTask($user, $task->fresh(), 'reading');
            } catch (\Throwable $e) {
                $speed = null;
            }
            $pagesPerHour = $speed['pages_per_hour'] ?? null;
            $confidence = $speed['confidence'] ?? 'low';
            if ($pagesPerHour && (float) $pagesPerHour > 0 && in_array($confidence, ['medium', 'high'], true)) {
                return [
                    'minutes' => max(1, (int) round($volume / (float) $pagesPerHour * 60)),
                    'quantity' => round($volume, 2),
                    'unit_label' => $unit,
                    'source' => 'history',
                    'rate_per_hour' => round((float) $pagesPerHour, 2),
                    'needs_input' => false,
                    'reason' => __('From past speed: :rate :unit/hour', [
                        'rate' => $pagesPerHour,
                        'unit' => $unit ?? '',
                    ]),
                ];
            }
        }

        // (c) task estimated_hours.
        if ($task->estimated_hours !== null && (float) $task->estimated_hours > 0) {
            return [
                'minutes' => max(1, (int) round((float) $task->estimated_hours * 60)),
                'quantity' => $volume,
                'unit_label' => $unit,
                'source' => 'task',
                'rate_per_hour' => null,
                'needs_input' => false,
                'reason' => __('From task estimate'),
            ];
        }

        // (d) not enough info.
        return [
            'minutes' => null,
            'quantity' => $volume,
            'unit_label' => $unit,
            'source' => null,
            'rate_per_hour' => null,
            'needs_input' => true,
            'reason' => __('Not enough info — enter volume and minutes'),
        ];
    }

    private static function minutesFromRate(?string $kind, float $volume, array $profile): ?int
    {
        if ($kind === 'checkoff') {
            $mpu = $profile['minutes_per_unit'] ?? null;
            if ($mpu === null || (float) $mpu <= 0) {
                return null;
            }

            return max(1, (int) round($volume * (float) $mpu));
        }
        if ($kind === 'duration') {
            return max(1, (int) round($volume));
        }
        $rate = $profile['rate_per_hour'] ?? null;
        if ($rate === null || (float) $rate <= 0) {
            return null;
        }

        return max(1, (int) round($volume / (float) $rate * 60));
    }

    private static function rateLabel(?string $kind, array $profile): string
    {
        if ($kind === 'checkoff') {
            return trim(($profile['minutes_per_unit'] ?? '?').' '.__('min/unit'));
        }
        if ($kind === 'duration') {
            return __('duration');
        }

        return trim(($profile['rate_per_hour'] ?? '?').' '.($profile['unit_label'] ?? '').'/'.__('hour'));
    }
}
