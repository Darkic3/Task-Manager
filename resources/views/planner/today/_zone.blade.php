@php
    $rows = $zone['rows'] ?? [];
    $count = count($rows);
    $isZone = $variant === 'zone';
    $cap = $isZone ? (int) ($zone['capacity_minutes'] ?? 0) : 0;
    $planned = $isZone ? (int) ($zone['planned_minutes'] ?? 0) : 0;
    $pct = ($isZone && $cap > 0) ? min(100, (int) round($planned / $cap * 100)) : null;
    $isEmpty = $count === 0;
    $zoneId = $zone['id'] ?? null;
    $bodyId = 'plTodayGroupBody-'.str_replace([':', '.'], '-', (string) $groupKey);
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
<section class="pl-today-group is-{{ $variant }} {{ $isEmpty ? 'is-empty' : '' }}"
         data-group-key="{{ $groupKey }}"
         data-zone-id="{{ $zoneId ?? '' }}"
         @if($isZone) data-start="{{ $zone['start_time'] ?? '' }}" data-end="{{ $zone['end_time'] ?? '' }}" @endif>
    <header class="pl-today-group-head">
        <button type="button" class="pl-today-group-toggle"
                aria-expanded="{{ $isEmpty ? 'false' : 'true' }}" aria-controls="{{ $bodyId }}"
                data-today-zone-toggle>
            <span class="pl-today-group-dot" aria-hidden="true"></span>
            <span class="pl-today-group-name">{{ $label }}</span>
            @if($isZone && !empty($zone['start_time']) && !empty($zone['end_time']))
                <span class="pl-today-group-time" dir="ltr">{{ app_num($zone['start_time']) }}–{{ app_num($zone['end_time']) }}</span>
            @endif
            @if($pct !== null)
                <span class="pl-today-group-cap" dir="ltr">{{ app_num($hm($planned)) }} / {{ app_num($hm($cap)) }}</span>
            @endif
            <span class="pl-today-group-count">{{ app_num($count) }} {{ __('tasks') }}</span>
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
                    aria-label="+ {{ __('Add') }}" title="+ {{ __('Add') }}"><span aria-hidden="true">+</span><span class="pl-today-group-add-label">{{ __('Add') }}</span></button>
        @endif
    </header>
    @if($pct !== null)
        <div class="pl-today-group-bar" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><i style="width:{{ $pct }}%"></i></div>
    @endif
    <div id="{{ $bodyId }}" class="pl-today-group-body" @if($isEmpty) hidden @endif>
        @if($overlap)
            <div class="pl-today-overlap" role="note">⚠ {{ __('Two timed activities overlap — consider moving one.') }}</div>
        @endif
        @foreach($rows as $row)
            @include('planner.today._row', ['row' => $row])
        @endforeach
        @if($isZone)
            @foreach(($zone['gaps'] ?? []) as $gap)
                <div class="pl-today-gap" aria-hidden="true">
                    <span class="pl-today-gap-line"></span>
                    <span class="pl-today-gap-time" dir="ltr">{{ app_num($gap['start']) }}–{{ app_num($gap['end']) }}</span>
                    <span class="pl-today-gap-min">{{ app_num($gap['minutes']) }} {{ __('min') }}</span>
                </div>
            @endforeach
        @endif
        @if($isEmpty)
            <p class="pl-today-group-empty">{{ __('Nothing planned yet.') }}</p>
        @endif
    </div>
</section>
