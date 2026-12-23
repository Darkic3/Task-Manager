@php
    $rows = $zone['rows'] ?? [];
    $count = count($rows);
    $isZone = $variant === 'zone';
    $isEmpty = $count === 0;
    $zoneId = $zone['id'] ?? null;
    $bodyId = 'plTodayGroupBody-'.str_replace([':', '.'], '-', (string) $groupKey);
    $hasClock = $isZone && !empty($zone['start_time']) && !empty($zone['end_time']);
    $startLabel = $hasClock ? app_num(substr((string) $zone['start_time'], 0, 5)) : null;
    $endLabel = $hasClock ? app_num(substr((string) $zone['end_time'], 0, 5)) : null;
    $doneCount = count(array_filter($rows, fn ($row) => ($row['state'] ?? '') === 'completed'));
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

    /* Untimed routines in this zone: always visible, in a calm routine strip. */
    $untimedRoutines = collect($rows)->filter(fn ($row) => ($row['kind'] ?? '') === 'routine' && empty($row['start']))->values();
    $otherRows = collect($rows)->reject(fn ($row) => ($row['kind'] ?? '') === 'routine' && empty($row['start']))->values();
    $zonePct = null;
    if ($hasClock && (int) ($zone['capacity_minutes'] ?? 0) > 0) {
        $zonePct = min(100, (int) round(((int) ($zone['planned_minutes'] ?? 0)) / max(1, (int) $zone['capacity_minutes']) * 100));
    }
    $freeLabel = '';
    if ($isEmpty && $hasClock) {
        [$sh, $sm] = array_map('intval', array_pad(explode(':', (string) $zone['start_time']), 2, 0));
        [$eh, $em] = array_map('intval', array_pad(explode(':', (string) $zone['end_time']), 2, 0));
        $freeMin = max(0, ($eh * 60 + $em) - ($sh * 60 + $sm));
        if ($freeMin > 0) {
            $freeLabel = __('Free').' · '.app_num(sprintf('%d:%02d', intdiv($freeMin, 60), $freeMin % 60));
        }
    }
@endphp
<section class="pl-today-group is-{{ $variant }} {{ $isEmpty ? 'is-empty' : '' }} {{ ($isZone && ! $isEmpty && $zonePct !== null && $zonePct >= 100) ? 'is-full' : '' }}"
         data-group-key="{{ $groupKey }}"
         data-zone-id="{{ $zoneId ?? '' }}"
         @if($isZone) data-start="{{ $zone['start_time'] ?? '' }}" data-end="{{ $zone['end_time'] ?? '' }}" @endif>
    <header class="pl-today-group-head">
        <button type="button" class="pl-today-group-toggle" data-today-zone-toggle tabindex="-1">
            <span class="pl-today-group-names">
                <span class="pl-today-group-name">{{ $label }}</span>
                @if($hasClock)
                    <span class="pl-today-group-range"><bdi dir="ltr">{{ $startLabel }}–{{ $endLabel }}</bdi></span>
                @endif
                @if($freeLabel !== '')
                    <span class="pl-today-group-free">{{ $freeLabel }}</span>
                @endif
                @if($isZone && ! $isEmpty)
                    <span class="pl-today-group-done">{{ app_num($doneCount) }}/{{ app_num($count) }} {{ __('Done') }}</span>
                @endif
                @if(!empty($hint))
                    <span class="pl-today-group-hint">{{ $hint }}</span>
                @endif
            </span>
        </button>
        @if($isZone && ! $isEmpty && $zonePct !== null)
            <span class="pl-today-group-meter" aria-hidden="true">
                <span class="pl-today-group-bar"><i style="width:{{ max(3, (int) $zonePct) }}%"></i></span>
            </span>
        @endif
    </header>
    <div id="{{ $bodyId }}" class="pl-today-group-body {{ $hasClock ? 'has-clock' : '' }}" @if($isEmpty) hidden @endif
         @if($hasClock) data-start="{{ $zone['start_time'] }}" data-end="{{ $zone['end_time'] }}" @endif>
        @foreach($otherRows as $row)
            @include('planner.today._row', ['row' => $row])
        @endforeach
        @if($untimedRoutines->count())
            <div class="pl-today-routine-strip">
                @foreach($untimedRoutines as $row)
                    @include('planner.today._row', ['row' => $row])
                @endforeach
            </div>
        @endif
        @if($isZone)
            @foreach(($zone['gaps'] ?? []) as $gap)
                @if((int) ($gap['minutes'] ?? 0) < 30)
                    <span class="pl-today-gap-notch" aria-hidden="true"></span>
                @else
                    <button type="button" class="pl-today-gap"
                            data-plt-gap-log data-start="{{ $gap['start'] }}" data-end="{{ $gap['end'] }}"
                            data-plt-gap-start="{{ $gap['start'] }}" data-plt-gap-minutes="{{ (int) ($gap['minutes'] ?? 0) }}"
                            aria-label="{{ __('Log work') }} {{ app_num($gap['start']) }}–{{ app_num($gap['end']) }}">
                        <span class="pl-today-gap-time" dir="ltr">{{ app_num($gap['start']) }}–{{ app_num($gap['end']) }}</span>
                        <span class="pl-today-gap-free">{{ __('Free') }}</span>
                        <span class="pl-today-gap-min">{{ app_num($gap['minutes']) }} {{ __('min') }}</span>
                        <span class="pl-today-gap-cta"><i class="bi bi-pencil" aria-hidden="true"></i>{{ __('Log work') }}</span>
                    </button>
                @endif
            @endforeach
        @endif
    </div>
</section>
