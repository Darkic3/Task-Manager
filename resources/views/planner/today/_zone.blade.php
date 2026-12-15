@php
    $rows = $zone['rows'] ?? [];
    $count = count($rows);
    $isZone = $variant === 'zone';
    $cap = $isZone ? (int) ($zone['capacity_minutes'] ?? 0) : 0;
    $planned = $isZone ? (int) ($zone['planned_minutes'] ?? 0) : 0;
    $actual = $isZone ? (int) ($zone['actual_minutes'] ?? 0) : 0;
    $pct = ($isZone && $cap > 0) ? min(100, (int) round($planned / $cap * 100)) : null;
    $left = ($isZone && $cap > 0) ? max(0, $cap - $planned) : null;
    $donePct = ($isZone && $cap > 0) ? min(100, (int) round($actual / $cap * 100)) : null;
    $isEmpty = $count === 0;
    $zoneId = $zone['id'] ?? null;
    $bodyId = 'plTodayGroupBody-'.str_replace([':', '.'], '-', (string) $groupKey);
    $hasClock = $isZone && !empty($zone['start_time']) && !empty($zone['end_time']);
    $spanMinutes = 0;
    if ($hasClock) {
        $spanMinutes = max(0,
            ((int) substr($zone['end_time'], 0, 2) * 60 + (int) substr($zone['end_time'], 3, 2))
            - ((int) substr($zone['start_time'], 0, 2) * 60 + (int) substr($zone['start_time'], 3, 2)));
    }
    $palette = [
        ['#6366f1', '#f5f6ff', '#e0e4ff'],
        ['#0ea5e9', '#f3f9ff', '#dbeeff'],
        ['#10b981', '#f2fdf8', '#d6f5e7'],
        ['#d97706', '#fffbf3', '#fdeccd'],
        ['#db2777', '#fff5fa', '#fbdceb'],
        ['#7c3aed', '#f8f5ff', '#e9defd'],
    ];
    $tone = $isZone ? $palette[((int) $zoneId) % count($palette)] : null;
    $toneStyle = $tone ? "--zone-c:{$tone[0]};--zone-soft:{$tone[1]};--zone-line:{$tone[2]}" : '';
    $startLabel = $hasClock ? app_num($zone['start_time']) : null;
    $endLabel = $hasClock ? app_num($zone['end_time']) : null;
    $clocked = collect($rows)->filter(fn ($row) => !empty($row['start']) && !empty($row['end']))->values();
    $overlap = false;
    for ($i = 0; $i < $clocked->count() && ! $overlap; $i++) {
        for ($j = $i + 1; $j < $clocked->count(); $j++) {
            if ($clocked[$i]['start'] < $clocked[$j]['end'] && $clocked[$j]['start'] < $clocked[$i]['end']) {
                $overlap = true;
                break;
            }
        }
    }
@endphp
<section class="pl-today-group is-{{ $variant }} {{ $isEmpty ? 'is-empty' : '' }} {{ ($isZone && $pct !== null && $pct >= 100) ? 'is-full' : '' }}"
         data-group-key="{{ $groupKey }}"
         data-zone-id="{{ $zoneId ?? '' }}"
         @if($isZone) style="{{ $toneStyle }}" data-start="{{ $zone['start_time'] ?? '' }}" data-end="{{ $zone['end_time'] ?? '' }}" @endif>
    <header class="pl-today-group-head">
        @if($hasClock)
            <span class="pl-today-zone-clock" dir="ltr" title="{{ $startLabel }}–{{ $endLabel }}">
                <b>{{ $startLabel }}</b>
                <i class="bi bi-arrow-down-short" aria-hidden="true"></i>
                <span>{{ $endLabel }}</span>
            </span>
        @endif
        <span class="pl-today-group-dot" aria-hidden="true"></span>
        <button type="button" class="pl-today-group-toggle"
                aria-expanded="{{ $isEmpty ? 'false' : 'true' }}" aria-controls="{{ $bodyId }}"
                data-today-zone-toggle>
            <span class="pl-today-group-names">
                <span class="pl-today-group-name">{{ $label }}</span>
                <span class="pl-today-group-count">{{ app_num($count) }} {{ __('tasks') }}</span>
                @if($hasClock && $pct !== null)
                    <span class="pl-today-group-cap" dir="ltr">{{ app_num($hm($planned)) }}/{{ app_num($hm($cap)) }}</span>
                @endif
                @if(!empty($hint))
                    <span class="pl-today-group-hint">{{ $hint }}</span>
                @endif
            </span>
            <i class="bi bi-chevron-down pl-today-group-chev" aria-hidden="true"></i>
        </button>
        @if($isZone)
            <button type="button" class="pl-today-group-add"
                    data-pltoday-add="existing"
                    data-date="{{ $date }}"
                    data-zone-id="{{ $zoneId ?? '' }}"
                    data-zone-name="{{ $zone['name'] ?? '' }}"
                    data-start="{{ $zone['start_time'] ?? '' }}"
                    data-end="{{ $zone['end_time'] ?? '' }}"
                    aria-label="+ {{ __('Add') }}" title="+ {{ __('Add') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>
        @endif
    </header>
    @if($hasClock)
        <div class="pl-today-zone-span">
            @if($spanMinutes > 0)
                <span class="pl-today-zone-span-dur">{{ __('Duration') }} {{ app_num($hm($spanMinutes)) }}</span>
            @endif
            @if($pct !== null)
                <span class="pl-today-zone-span-cap" dir="ltr">{{ app_num($hm($planned)) }} / {{ app_num($hm($cap)) }}</span>
                <span class="pl-today-zone-span-pct">{{ app_num($pct) }}%</span>
                @if($left !== null)
                    <span class="pl-today-zone-span-left">{{ app_num($hm($left)) }} {{ __('Left') }}</span>
                @endif
            @endif
        </div>
    @endif
    @if($hasClock)
        <div class="pl-today-group-meter">
            <div class="pl-today-group-bar" role="progressbar" aria-valuenow="{{ $pct ?? 0 }}" aria-valuemin="0" aria-valuemax="100">
                <i style="width:{{ $pct ?? 0 }}%"></i>
                @if($donePct !== null && $donePct > 0)
                    <b style="width:{{ $donePct }}%"></b>
                @endif
            </div>
        </div>
    @endif
    <div id="{{ $bodyId }}" class="pl-today-group-body {{ $hasClock ? 'has-clock' : '' }}" @if($isEmpty) hidden @endif
         @if($hasClock) data-start="{{ $zone['start_time'] }}" data-end="{{ $zone['end_time'] }}" @endif>
        @if($hasClock)
            <span class="pl-today-tl-cap is-start" aria-hidden="true">{{ $startLabel }}</span>
        @endif
        @if($overlap)
            <div class="pl-today-overlap" role="note">⚠ {{ __('Two timed activities overlap — consider moving one.') }}</div>
        @endif
        @foreach($rows as $row)
            @include('planner.today._row', ['row' => $row])
        @endforeach
        @if($isZone)
            @foreach(($zone['gaps'] ?? []) as $gap)
                <div class="pl-today-gap" data-plt-gap-start="{{ $gap['start'] }}" data-plt-gap-minutes="{{ (int) ($gap['minutes'] ?? 0) }}">
                    <span class="pl-today-gap-line"></span>
                    <span class="pl-today-gap-time" dir="ltr">{{ app_num($gap['start']) }}–{{ app_num($gap['end']) }}</span>
                    <span class="pl-today-gap-min">{{ app_num($gap['minutes']) }} {{ __('min') }}</span>
                    <span class="pl-today-gap-free">{{ __('Free') }}</span>
                    <button type="button" class="pl-today-gap-btn" data-plt-gap-log
                            data-start="{{ $gap['start'] }}" data-end="{{ $gap['end'] }}">{{ __('Log') }}</button>
                </div>
            @endforeach
        @endif
        @if($isEmpty)
            <p class="pl-today-group-empty">{{ __('Nothing planned yet.') }}</p>
        @endif
        @if($hasClock)
            <span class="pl-today-tl-cap is-end" aria-hidden="true">{{ $endLabel }}</span>
        @endif
    </div>
    @if($hasClock)
        <div class="pl-today-zone-end" aria-hidden="true">
            <span class="pl-today-zone-end-line"></span>
            <span class="pl-today-zone-end-label" dir="ltr">{{ __('Ends') }} {{ $endLabel }}</span>
        </div>
    @endif
</section>
