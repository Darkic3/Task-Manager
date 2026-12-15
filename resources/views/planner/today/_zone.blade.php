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

    /* Untimed routines in this zone: three or more fold into one calm group. */
    $untimedRoutines = collect($rows)->filter(fn ($row) => ($row['kind'] ?? '') === 'routine' && empty($row['start']))->values();
    $otherRows = collect($rows)->reject(fn ($row) => ($row['kind'] ?? '') === 'routine' && empty($row['start']))->values();
    $groupRoutines = $untimedRoutines->count() >= 3;
    $routinesDone = $untimedRoutines->filter(fn ($row) => ($row['state'] ?? '') === 'completed')->count();
@endphp
<section class="pl-today-group is-{{ $variant }} {{ $isEmpty ? 'is-empty' : '' }}"
         data-group-key="{{ $groupKey }}"
         data-zone-id="{{ $zoneId ?? '' }}"
         @if($isZone) data-start="{{ $zone['start_time'] ?? '' }}" data-end="{{ $zone['end_time'] ?? '' }}" @endif>
    <header class="pl-today-group-head">
        <button type="button" class="pl-today-group-toggle" data-today-zone-toggle tabindex="-1">
            <span class="pl-today-group-names">
                <span class="pl-today-group-name">{{ $label }}</span>
                @if($hasClock)
                    <span class="pl-today-group-range" dir="ltr">{{ $startLabel }}–{{ $endLabel }}</span>
                @endif
                @if($isZone && ! $isEmpty)
                    <span class="pl-today-group-done">{{ app_num($doneCount) }}/{{ app_num($count) }} {{ __('Done') }}</span>
                @endif
                @if(!empty($hint))
                    <span class="pl-today-group-hint">{{ $hint }}</span>
                @endif
            </span>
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
    <div id="{{ $bodyId }}" class="pl-today-group-body {{ $hasClock ? 'has-clock' : '' }}" @if($isEmpty) hidden @endif
         @if($hasClock) data-start="{{ $zone['start_time'] }}" data-end="{{ $zone['end_time'] }}" @endif>
        @if($overlap)
            <div class="pl-today-overlap" role="note">⚠ {{ __('Two timed activities overlap — consider moving one.') }}</div>
        @endif
        @foreach($otherRows as $row)
            @include('planner.today._row', ['row' => $row])
        @endforeach
        @if($groupRoutines)
            <details class="pl-today-routine-group" name="plt-routine-group">
                <summary class="pl-today-routine-group-sum">
                    <span class="pl-today-routine-group-ring" aria-hidden="true"></span>
                    <span class="pl-today-routine-group-name">{{ __('Routines') }} · {{ $label }}</span>
                    <b class="pl-today-routine-group-count">{{ app_num($routinesDone) }}/{{ app_num($untimedRoutines->count()) }}</b>
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </summary>
                <div class="pl-today-routine-grid">
                    @foreach($untimedRoutines as $row)
                        @include('planner.today._row', ['row' => $row])
                    @endforeach
                </div>
            </details>
        @else
            @foreach($untimedRoutines as $row)
                @include('planner.today._row', ['row' => $row])
            @endforeach
        @endif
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
    </div>
</section>
