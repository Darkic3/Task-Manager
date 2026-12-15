{{--
    Day path: one horizontal map of the whole plan day.
    Zone segments are proportional to their clock span, the live clock sits on
    the rail, and the four headline numbers sit under it.
--}}
@php
    $toMin = function ($t) {
        if (! $t) { return null; }
        $p = explode(':', (string) $t);
        return (int) $p[0] * 60 + (int) ($p[1] ?? 0);
    };
    $palette = ['#6366f1', '#0ea5e9', '#10b981', '#d97706', '#db2777', '#7c3aed'];
    $zoned = collect($zones ?? [])->filter(fn ($z) => ! empty($z['start_time']) && ! empty($z['end_time']))->values();
    $dayStart = $zoned->min(fn ($z) => $toMin($z['start_time'])) ?? 6 * 60;
    $dayEnd = $zoned->max(fn ($z) => $toMin($z['end_time'])) ?? 24 * 60;
    if ($dayEnd <= $dayStart) { $dayEnd = $dayStart + 60; }
    $span = $dayEnd - $dayStart;
    $isToday = ($date ?? '') === now()->toDateString();
    $nowMin = (int) now()->format('H') * 60 + (int) now()->format('i');
    $plannedMinutes = (int) ($summary['planned_minutes'] ?? 0);
    $doneMinutes = (int) ($summary['done_minutes'] ?? 0);
    $unplannedMinutes = (int) ($summary['unplanned_minutes'] ?? 0);
    $dayPct = $plannedMinutes > 0 ? min(100, (int) round($doneMinutes / $plannedMinutes * 100)) : 0;
    $open = (int) ($counts['open'] ?? 0);
    $nowPct = $isToday ? max(0, min(100, ($nowMin - $dayStart) / max(1, $span) * 100)) : 0;
@endphp
<div class="pl-today-daypath" style="--now:{{ round($nowPct, 2) }}%" data-plt-daypath data-start="{{ sprintf('%02d:%02d', intdiv($dayStart, 60), $dayStart % 60) }}" data-end="{{ sprintf('%02d:%02d', intdiv($dayEnd, 60), $dayEnd % 60) }}">
    <div class="pl-today-daypath-head">
        <span class="pl-today-daypath-title"><i class="bi bi-signpost-split" aria-hidden="true"></i> {{ __('The shape of the day') }}</span>
        @if($isToday)
            <span class="pl-today-daypath-now" data-plt-daypath-now dir="ltr" hidden><i aria-hidden="true"></i><b>{{ now()->format('H:i') }}</b></span>
        @endif
        <span class="pl-today-daypath-open">{{ app_num($open) }} {{ __('open') }}</span>
    </div>

    <div class="pl-today-track" role="group" aria-label="{{ __('The shape of the day') }}">
        @if($zoned->isEmpty())
            <span class="pl-today-track-seg is-plain" style="inset-inline-start:0;width:100%"></span>
        @else
            @foreach($zoned as $i => $zone)
                @php
                    $zs = $toMin($zone['start_time']);
                    $ze = $toMin($zone['end_time']);
                    $left = max(0, min(100, ($zs - $dayStart) / $span * 100));
                    $width = max(1.5, min(100 - $left, ($ze - $zs) / $span * 100));
                    $color = $palette[((int) ($zone['id'] ?? $i)) % count($palette)];
                @endphp
                <button type="button" class="pl-today-track-seg {{ ($zone['item_count'] ?? 0) ? '' : 'is-empty' }}"
                        style="inset-inline-start:{{ round($left, 2) }}%;width:{{ round($width, 2) }}%;--seg:{{ $color }}"
                        data-plt-goto-zone="{{ $zone['id'] ?? '' }}"
                        aria-label="{{ __($zone['name'] ?? '') }} · {{ app_num($zone['start_time']) }}–{{ app_num($zone['end_time']) }}"
                        title="{{ __($zone['name'] ?? '') }} · {{ app_num($zone['start_time']) }}–{{ app_num($zone['end_time']) }}"></button>
            @endforeach
        @endif
        <span class="pl-today-track-past" data-plt-daypath-past aria-hidden="true"></span>
        @if($isToday)
            <span class="pl-today-track-head" aria-hidden="true"><i></i></span>
        @endif
    </div>

    <div class="pl-today-track-ticks" aria-hidden="true">
        @foreach($zoned as $i => $zone)
            @php $left = max(0, min(100, ($toMin($zone['start_time']) - $dayStart) / $span * 100)); @endphp
            <span style="inset-inline-start:{{ round($left, 2) }}%">{{ app_num(substr($zone['start_time'], 0, 5)) }}</span>
        @endforeach
        <span class="is-end" style="inset-inline-start:100%">{{ app_num(sprintf('%02d:%02d', intdiv($dayEnd, 60) % 24, $dayEnd % 60)) }}</span>
    </div>

    <div class="pl-today-stats">
        <div class="pl-today-stat is-planned">
            <span class="k">{{ __('Planned') }}</span>
            <b class="v" dir="ltr">{{ app_num($hm($plannedMinutes)) }}</b>
        </div>
        <div class="pl-today-stat is-done">
            <span class="k">{{ __('Done') }}</span>
            <b class="v" dir="ltr">{{ app_num($hm($doneMinutes)) }}</b>
        </div>
        <div class="pl-today-stat is-out">
            <span class="k">{{ __('Unplanned') }}</span>
            <b class="v" dir="ltr">{{ app_num($hm($unplannedMinutes)) }}</b>
        </div>
        <div class="pl-today-stat is-routines">
            <span class="k">{{ __('Routines') }}</span>
            <b class="v" dir="ltr">{{ app_num($counts['routines_done'] ?? 0) }}/{{ app_num($counts['routines_total'] ?? 0) }}</b>
        </div>
        <div class="pl-today-ring" style="--pct:{{ $dayPct }}" role="img"
             aria-label="{{ __('Day progress') }} {{ app_num($dayPct) }}%">
            <span>{{ app_num($dayPct) }}<i>%</i></span>
        </div>
    </div>
</div>
