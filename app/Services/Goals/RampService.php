<?php

namespace App\Services\Goals;

use App\Models\Goal;
use App\Models\GoalWeekTarget;
use App\Models\PlanItem;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\DayTimelineService;
use Carbon\Carbon;

/**
 * Rule-based ramp suggestion engine (B4, no AI — button only, explainable).
 * suggest() is read-only: it NEVER writes anything.
 */
final class RampService
{
    public static function idealDailyMinutesOn(Goal $goal, Carbon $date): float
    {
        $base = (float) ($goal->baseline_daily_minutes ?? 0);
        $ideal = (float) ($goal->ideal_daily_minutes ?? 0);
        $start = $goal->start_date ? $goal->start_date->copy()->startOfDay() : null;
        $rampEnd = $goal->ramp_end_date
            ? $goal->ramp_end_date->copy()->startOfDay()
            : ($goal->target_date ? $goal->target_date->copy()->subDays(21)->startOfDay() : null);
        $day = $date->copy()->startOfDay();

        if ($start === null || $rampEnd === null || $rampEnd->lte($start)) {
            return round($ideal, 1);
        }
        if ($day->lte($start)) {
            return round($base, 1);
        }
        if ($day->gte($rampEnd)) {
            return round($ideal, 1);
        }

        $total = $start->diffInDays($rampEnd);
        $done = $start->diffInDays($day);
        $t = $total > 0 ? max(0.0, min(1.0, $done / $total)) : 1.0;
        $curve = $goal->ramp_curve ?? 'linear';
        $eased = match ($curve) {
            'ease_in' => $t * $t,
            'ease_out' => 1 - (1 - $t) * (1 - $t),
            default => $t,
        };

        return round($base + ($ideal - $base) * $eased, 1);
    }

    /** Sum of the 7 ideal daily values of the week. */
    public static function idealWeekly(Goal $goal, Carbon $weekStart): float
    {
        $start = WeeklyPlan::weekStartFor($weekStart)->startOfDay();
        $sum = 0.0;
        for ($i = 0; $i < 7; $i++) {
            $sum += self::idealDailyMinutesOn($goal, $start->copy()->addDays($i));
        }

        return round($sum, 1);
    }

    /**
     * @return array{levels:array, reasons:array, baseline_week:array}
     */
    public static function suggest(User $user, Goal $goal, Carbon $nextWeekStart): array
    {
        $cfg = config('goals');
        $nextWeek = WeeklyPlan::weekStartFor($nextWeekStart)->startOfDay();
        $prevWeek = $nextWeek->copy()->subDays(7);

        $prev = GoalMetricsService::week($user, $goal, $prevWeek);
        $prevTarget = GoalWeekTarget::where('user_id', $user->id)
            ->where('goal_id', $goal->id)
            ->whereDate('week_start', $prevWeek->toDateString())
            ->first(['levels']);
        $prevLevels = $prevTarget?->levels ?? [];

        $idealWeekly = self::idealWeekly($goal, $nextWeek);
        $baselineWeekly = ((float) ($goal->baseline_daily_minutes ?? 0)) * 7;

        $A = (float) $prev['minutes']; // actual daily avg basis is weekly total here
        $hasData = $prev['minutes'] > 0 || $prev['blocks'] > 0 || ($prev['active_days'] ?? 0) > 0;
        $T = isset($prevLevels['minutes']['target']) && $prevLevels['minutes']['target'] !== null
            ? (float) $prevLevels['minutes']['target']
            : self::idealWeekly($goal, $prevWeek);

        $reasons = [];
        if (! $hasData) {
            $target = (int) round($idealWeekly);
            $levels = self::splitLevels($target, $cfg);
            $reasons[] = self::reason('base_ideal', 'برای شروع، مسیر ایده‌آل این هفته مبناست؛ بعداً با ریتم واقعی تنظیم می‌شود.', []);
            $blocks = self::blockLevels($user, $goal, $prev, $target, $cfg);

            return [
                'levels' => ['minutes' => $levels, 'blocks' => $blocks],
                'reasons' => $reasons,
                'baseline_week' => self::baselineWeek($prevWeek, $prev),
            ];
        }

        $activeDays = (int) ($prev['active_days'] ?? 0);
        if ($A >= $T && $activeDays >= 5) {
            $base = max($T, $A);
            $grown = $base * (1 + ((float) $cfg['growth_pct']) / 100);
            $minInc = $base + ((float) $cfg['growth_min_minutes_per_day']) * 7;
            $candidate = max($grown, $minInc);
            $candidate = min($candidate, $base * (1 + ((float) $cfg['growth_max_pct']) / 100));
            $candidate = min($candidate, $idealWeekly * ((float) $cfg['ramp_headroom']));
            $target = (int) round(max($candidate, $base));
            $reasons[] = self::reason('growth', 'هدف هفته قبل را گرفتی؛ یک قدم کوچک بیشتر برای هفته بعد.', ['prev' => (int) round($A), 'new' => $target]);
        } elseif ($A >= ((float) $cfg['hold_threshold']) * $T) {
            $target = (int) round($T);
            $reasons[] = self::reason('hold', 'نزدیک بودی؛ همین هدف یک هفته دیگر می‌ماند تا ریتم تثبیت شود.', ['actual' => (int) round($A), 'target' => $target]);
        } else {
            $target = (int) round(max($baselineWeekly, $T * (1 - ((float) $cfg['shrink_pct']) / 100)));
            $reasons[] = self::reason('lighten', 'این هفته کمتر از برنامه شد؛ هدف کمی سبک‌تر تا ریتم برگردد.', ['actual' => (int) round($A), 'new' => $target]);
        }

        $levels = self::splitLevels($target, $cfg);
        $blocks = self::blockLevels($user, $goal, $prev, $target, $cfg);
        $pages = self::pagesFromSpeed($user, $goal, $target, $reasons);

        // Side rules (reasons only).
        $carried = self::carriedItems($user, $prevWeek, (int) $cfg['carried_threshold']);
        if ($carried !== []) {
            $titles = array_slice(array_column($carried, 'title'), 0, 5);
            $reasons[] = self::reason('carried_items', 'این آیتم‌ها چند بار جابه‌جا شدند؛ کوچک‌ترشان کن.', ['titles' => $titles, 'count' => count($carried)]);
        }
        if ((int) ($prev['pull_forward_count'] ?? 0) >= 2) {
            $reasons[] = self::reason('pull_forward', 'چند بار جلو افتادی؛ می‌توانی stretch را بالاتر ببری.', ['count' => (int) $prev['pull_forward_count']]);
        }
        $zone = self::underusedFocusZone($user, $prevWeek, (float) $cfg['zone_underuse_ratio']);
        if ($zone !== null) {
            $reasons[] = self::reason('zone_underuse', 'افزودن بلوک در بازه :zone پیشنهاد می‌شود.', ['zone' => $zone]);
        }
        $trend = self::trend($prev);
        if ($trend !== null) {
            $reasons[] = $trend;
        }

        $out = ['minutes' => $levels, 'blocks' => $blocks];
        if ($pages !== null) {
            $out['pages'] = $pages;
        }

        return [
            'levels' => $out,
            'reasons' => $reasons,
            'baseline_week' => self::baselineWeek($prevWeek, $prev),
        ];
    }

    /**
     * B7.6: minute→page conversion from the real reading speed.
     * Only when confidence is medium/high; appends the explainer reason.
     *
     * @return array{floor:int,target:int,stretch:int}|null
     */
    private static function pagesFromSpeed(User $user, Goal $goal, int $minutesTarget, array &$reasons): ?array
    {
        if ($goal->project_id === null) {
            return null;
        }
        $speed = \App\Services\Study\StudySpeedService::forProjects($user, [(int) $goal->project_id]);
        $s = $speed[(int) $goal->project_id] ?? null;
        if (! $s || ! in_array($s['confidence'] ?? null, ['medium', 'high'], true)) {
            return null;
        }
        $rate = (float) ($s['pages_per_hour'] ?? 0);
        if ($rate <= 0) {
            return null;
        }
        $cfg = config('goals');
        $target = max(1, (int) round($minutesTarget / 60 * $rate));
        $book = \App\Models\Project::where('id', $goal->project_id)->where('user_id', $user->id)->first(['name']);
        $reasons[] = self::reason(
            'speed_pages',
            'با سرعت :speed صفحه/ساعت در کتاب :book، سطح صفحه این هفته ≈ :pages است.',
            ['speed' => $s['pages_per_hour'], 'book' => $book?->name ?? ('#'.$goal->project_id), 'pages' => $target]
        );

        return self::splitLevels($target, $cfg);
    }

    /** @return array{floor:int,target:int,stretch:int} */
    private static function splitLevels(int $target, mixed $cfg): array
    {
        return [
            'floor' => (int) round($target * ((float) $cfg['floor_ratio'])),
            'target' => $target,
            'stretch' => (int) round($target * ((float) $cfg['stretch_ratio'])),
        ];
    }

    /** @return array{floor:int,target:int,stretch:int} */
    private static function blockLevels(User $user, Goal $goal, array $prev, int $minutesTarget, mixed $cfg): array
    {
        $avgLen = ((int) ($prev['blocks'] ?? 0)) > 0 && ((int) ($prev['minutes'] ?? 0)) > 0
            ? ((float) $prev['minutes']) / ((int) $prev['blocks'])
            : (float) ($cfg['default_block_minutes'] ?? 50);
        $avgLen = max(5.0, $avgLen);
        $target = max(1, (int) round($minutesTarget / $avgLen));

        return self::splitLevels($target, $cfg);
    }

    /** @return array{week_start:string, minutes:int, blocks:int, active_days:int} */
    private static function baselineWeek(Carbon $prevWeek, array $prev): array
    {
        return [
            'week_start' => $prevWeek->toDateString(),
            'minutes' => (int) ($prev['minutes'] ?? 0),
            'blocks' => (int) ($prev['blocks'] ?? 0),
            'active_days' => (int) ($prev['active_days'] ?? 0),
        ];
    }

    private static function reason(string $code, string $text, array $params): array
    {
        return ['code' => $code, 'text_fa' => $text, 'params' => $params];
    }

    /** Items moved >= threshold times in the week, with display titles. */
    private static function carriedItems(User $user, Carbon $week, int $threshold): array
    {
        $items = PlanItem::forUser($user->id)
            ->whereBetween('date', [$week->toDateString(), $week->copy()->addDays(6)->toDateString()])
            ->withCount('moves')
            ->with(['task:id,title'])
            ->get();

        $out = [];
        foreach ($items as $it) {
            if ((int) ($it->moves_count ?? 0) >= $threshold) {
                $out[] = ['id' => $it->id, 'title' => $it->task?->title ?? $it->title ?? ('#'.$it->id), 'moves' => (int) $it->moves_count];
            }
        }

        return $out;
    }

    private static function underusedFocusZone(User $user, Carbon $week, float $ratio): ?string
    {
        try {
            /** @var DayTimelineService $svc */
            $svc = app(DayTimelineService::class);
            $data = $svc->week($user, $week);
        } catch (\Throwable $e) {
            return null;
        }
        $agg = [];
        foreach ($data['days'] ?? [] as $day) {
            foreach ($day['zones'] ?? [] as $z) {
                $id = $z['zone']['id'] ?? null;
                if ($id === null) {
                    continue;
                }
                if (($z['zone']['kind'] ?? null) !== 'focus') {
                    continue;
                }
                $agg[$id]['name'] = $z['zone']['name'] ?? ('#'.$id);
                $agg[$id]['actual'] = ($agg[$id]['actual'] ?? 0) + (int) ($z['actual_minutes'] ?? 0);
                $cap = (int) ($z['zone']['capacity_minutes'] ?? 0);
                $agg[$id]['cap'] = max($agg[$id]['cap'] ?? 0, $cap);
            }
        }
        $worst = null;
        foreach ($agg as $row) {
            if (($row['cap'] ?? 0) <= 0) {
                continue;
            }
            $r = $row['actual'] / $row['cap'];
            if ($r < $ratio && ($worst === null || $r < $worst['ratio'])) {
                $worst = ['name' => $row['name'], 'ratio' => $r];
            }
        }

        return $worst['name'] ?? null;
    }

    private static function trend(array $prev): ?array
    {
        $series = $prev['moving_avg_7d'] ?? [];
        if (count($series) < 2) {
            return null;
        }
        $first = (float) ($series[0]['avg_minutes_7d'] ?? 0);
        $last = (float) ($series[count($series) - 1]['avg_minutes_7d'] ?? 0);
        if ($first <= 0) {
            return null;
        }
        $pct = ($last - $first) / $first * 100;
        $threshold = (float) (config('goals.trend_pct') ?? 20);
        if ($pct >= $threshold) {
            return self::reason('trend_up', 'ریتم روزهای آخر هفته رو به رشد بود؛ همین مسیر را نگه دار.', ['pct' => (int) round($pct)]);
        }
        if ($pct <= -$threshold) {
            return self::reason('trend_down', 'انرژی آخر هفته کمتر شد؛ هدف سبک‌تر هم اشکالی ندارد.', ['pct' => (int) round($pct)]);
        }

        return null;
    }
}
