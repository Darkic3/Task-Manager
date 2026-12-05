{{-- Per-item goal share chips (R5.5). Needs $goalShares (PlanWeek/Day controllers). Silent when absent. --}}
@php
    $sh = $goalShares ?? null;
    $shTaskId = $item->task_id ?? null;
    $shShow = $sh && $shTaskId && isset($sh['weights'][$shTaskId]) && ! empty($sh['denoms']);
    $shBold = $shShow && (($sh['statuses'][$shTaskId] ?? null) === 'completed' || ($item->task?->status ?? null) === 'completed');
@endphp
@if($shShow)
    @php
        $shW = (float) $sh['weights'][$shTaskId];
        $shTotal = (float) ($sh['overall_total'] ?? 0);
        $shOverallPct = $shTotal > 0 ? $shW / $shTotal * 100 : 0;
        $shDenom = null; $shItemVal = null;
        foreach (['minutes', 'blocks', 'pages', 'tasks', 'active_days'] as $shM) {
            if (! isset($sh['denoms'][$shM])) continue;
            $shV = match ($shM) {
                'minutes' => $item->expected_minutes !== null ? (float) $item->expected_minutes : null,
                'blocks' => ($item->expected_minutes !== null && (int) $item->expected_minutes >= (int) ($sh['block_min'] ?? 25)) ? 1.0 : null,
                'pages' => $item->expected_quantity !== null ? (float) $item->expected_quantity : null,
                'tasks' => 1.0,
                'active_days' => 1.0,
                default => null,
            };
            if ($shV !== null && $shV > 0) { $shDenom = (float) $sh['denoms'][$shM]; $shItemVal = $shV; break; }
        }
        $shWeekPct = ($shDenom && $shDenom > 0 && $shItemVal) ? $shItemVal / $shDenom * 100 : null;
        $shR1 = fn ($v) => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
    @endphp
    @if($shWeekPct !== null)
        <span class="pw-chip" data-share-week style="{{ $shBold ? 'font-weight:800;border-color:#059669;color:#047857;' : '' }}">{{ __(':n٪ از هدف هفته', ['n' => app_num($shR1($shWeekPct))]) }}</span>
    @endif
    <span class="pw-chip" data-share-total style="{{ $shBold ? 'font-weight:800;border-color:#059669;color:#047857;' : '' }}">{{ __(':n٪ از کل هدف', ['n' => app_num($shR1($shOverallPct))]) }}</span>
@endif
