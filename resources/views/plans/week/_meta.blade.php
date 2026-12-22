{{-- Meta chips for one allocated activity. Shared by the normal card and the bundle popover. --}}
@if($isBundle)
    {{-- bundle type is shown by the card header icon --}}
@elseif($item->task?->project)
    <span class="pw-chip project"><i class="bi bi-folder"></i> {{ $item->task->project->name }}</span>
@elseif($item->task_id)
    <span class="pw-chip task"><i class="bi bi-check2-square"></i> {{ __('Task') }}</span>
@elseif($isWorkout)
    <span class="pw-chip" style="background:#ede9fe;color:#5b21b6;"><i class="bi bi-lightning-charge"></i> {{ __('Workout') }}</span>
@else
    <span class="pw-chip standalone"><i class="bi bi-sticky"></i> {{ __('Personal') }}</span>
@endif
@if($item->zone)
    <span class="pw-chip" style="background:#e0f2fe;color:#075985;"><i class="bi bi-broadcast-pin"></i> {{ $item->zone->name }}</span>
@endif
@if($item->start_time && $item->end_time)
    <span class="pw-chip"><i class="bi bi-clock"></i> {{ substr((string) $item->start_time, 0, 5) }}–{{ substr((string) $item->end_time, 0, 5) }}</span>
@elseif($item->start_time)
    <span class="pw-chip"><i class="bi bi-clock"></i> {{ substr((string) $item->start_time, 0, 5) }}</span>
@endif
@if($item->expected_minutes)
    <span class="pw-chip"><i class="bi bi-stopwatch"></i> {{ app_num($item->expected_minutes) }}{{ __('min') }}</span>
@endif
@if($item->expected_quantity !== null)
    <span class="pw-chip"><i class="bi bi-layers"></i> {{ app_num(rtrim(rtrim(number_format((float) $item->expected_quantity, 2, '.', ''), '0'), '.')) }} {{ $item->quantity_unit ?? '' }}</span>
@endif
@if($isDone)
    <span class="pw-chip done"><i class="bi bi-check2-circle"></i> {{ __('Done') }}</span>
@endif
@php
    $psItem = isset($planStats) ? ($planStats[$item->task_id] ?? null) : null;
    $partInfo = null;
    if ($psItem && !empty($psItem['parts'])) {
        foreach ($psItem['parts'] as $pt) {
            if ((int) $pt['plan_item_id'] === (int) $item->id) { $partInfo = $pt; break; }
        }
    }
@endphp
@if($partInfo)
    <span class="pw-chip" style="background:#f5f3ff;color:#6d28d9;">{{ __('Part :pos of :total', ['pos' => $partInfo['position'], 'total' => $partInfo['total']]) }}@if($partInfo['percent'] !== null) · {{ $partInfo['percent'] }}%@endif</span>
@endif
@if($isBundle)
    @php
        $bDenom = isset($goalShares) ? (float) ($goalShares['denoms']['minutes'] ?? 0) : 0;
        $bPct = ($bDenom > 0 && $item->expected_minutes) ? round((float) $item->expected_minutes / $bDenom * 100, 1) : null;
        $bTot = isset($goalShares) ? (float) ($goalShares['overall_total'] ?? 0) : 0;
        $bWsum = 0.0;
        foreach (($goalShares['weights'] ?? []) as $wtid => $w) {
            if ($bMembers->contains(fn ($m) => (int) $m->task_id === (int) $wtid)) $bWsum += (float) $w;
        }
        $bTotPct = $bTot > 0 && $bWsum > 0 ? round($bWsum / $bTot * 100, 1) : null;
        $bBold = $bTotal > 0 && $bDone === $bTotal;
    @endphp
    @if($bPct !== null)
        <span class="pw-chip" data-share-week style="{{ $bBold ? 'font-weight:800;border-color:#059669;color:#047857;' : '' }}">{{ __(':n٪ از هدف هفته', ['n' => app_num(rtrim(rtrim(number_format($bPct, 1, '.', ''), '0'), '.'))]) }}</span>
    @endif
    @if($bTotPct !== null)
        <span class="pw-chip" data-share-total style="{{ $bBold ? 'font-weight:800;border-color:#059669;color:#047857;' : '' }}">{{ __(':n٪ از کل هدف', ['n' => app_num(rtrim(rtrim(number_format($bTotPct, 1, '.', ''), '0'), '.'))]) }}</span>
    @endif
@else
    @include('plans._share-chips', ['item' => $item])
@endif
@if($item->workout_day_id && $ws && $ws->status === 'in_progress')
    <span class="pw-chip task">● {{ __('In progress') }}</span>
@endif
@if($isCancelled)
    <span class="pw-chip" style="background:#f1f5f9;color:#64748b;">{{ __('Skipped') }}</span>
@endif
