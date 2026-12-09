@php
    $hm = fn ($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);
    $summary = $summary ?? [];
    $counts = $counts ?? [];
    $goalData = $goal ?? [];
@endphp
<div id="plTodayRoot" class="pl-today" data-date="{{ $date }}">
    @include('planner.today._nownext', ['nowNext' => $now_next ?? []])

    <div class="pl-today-summary" role="status">
        <span>{{ __('Planned') }} <b dir="ltr">{{ app_num($hm($summary['planned_minutes'] ?? 0)) }}</b></span>
        <span class="pl-today-dot" aria-hidden="true">·</span>
        <span>{{ __('Done') }} <b dir="ltr">{{ app_num($hm($summary['done_minutes'] ?? 0)) }}</b></span>
        <span class="pl-today-dot" aria-hidden="true">·</span>
        <span>{{ __('Unplanned') }} <b dir="ltr">{{ app_num($hm($summary['unplanned_minutes'] ?? 0)) }}</b></span>
        <span class="pl-today-dot" aria-hidden="true">·</span>
        <span>{{ __('Routines') }} <b dir="ltr">{{ app_num($counts['routines_done'] ?? 0) }}/{{ app_num($counts['routines_total'] ?? 0) }}</b></span>
        <span class="pl-today-dot" aria-hidden="true">·</span>
        <span>{{ __('Open') }} <b>{{ app_num($counts['open'] ?? 0) }}</b></span>
    </div>

    @include('planner.today._goal', ['goalData' => $goalData])

    @php
        $hasRows = !empty($unzoned) || !empty($routines)
            || collect($zones ?? [])->sum(fn ($zone) => (int) ($zone['item_count'] ?? 0)) > 0;
    @endphp
    @if($hasRows)
        @foreach($zones ?? [] as $zone)
            @include('planner.today._zone', [
                'zone' => $zone,
                'variant' => 'zone',
                'label' => __($zone['name'] ?? ''),
                'groupKey' => 'zone:'.($zone['id'] ?? ''),
            ])
        @endforeach

        @if(!empty($unzoned))
            @include('planner.today._zone', [
                'zone' => ['id' => null, 'rows' => $unzoned, 'gaps' => []],
                'variant' => 'unzoned',
                'label' => __('No time slot'),
                'groupKey' => 'unzoned',
            ])
        @endif

        @if(!empty($routines))
            @include('planner.today._zone', [
                'zone' => ['id' => null, 'rows' => $routines, 'gaps' => []],
                'variant' => 'routines',
                'label' => __('Routines'),
                'groupKey' => 'routines',
            ])
        @endif
    @else
        @include('planner.today._empty')
    @endif
</div>
