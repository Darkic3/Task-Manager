@php
    $hm = fn ($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);
    $summary = $summary ?? [];
    $counts = $counts ?? [];
    $goalData = $goal ?? [];
@endphp
<div id="plTodayRoot" class="pl-today" data-date="{{ $date }}">
    @include('planner.today._nownext', ['nowNext' => $now_next ?? []])

    @include('planner.today._daypath', [
        'zones' => $zones ?? [],
        'summary' => $summary,
        'counts' => $counts,
        'date' => $date,
    ])

    @php
        $hasRows = !empty($unzoned) || !empty($routines)
            || collect($zones ?? [])->sum(fn ($zone) => (int) ($zone['item_count'] ?? 0)) > 0;
    @endphp
    @include('planner.today._legend', ['zones' => $zones ?? [], 'unzoned' => $unzoned ?? [], 'routines' => $routines ?? [], 'date' => $date])

    @include('planner.today._queue', ['decisionQueue' => $decision_queue ?? ['total' => 0], 'date' => $date])

    @include('planner.today._goal', ['goalData' => $goalData])

    @if($hasRows)
        @if(!empty($zones))
            <div class="pl-today-railcol">
                @foreach($zones as $zone)
                    @include('planner.today._zone', [
                        'zone' => $zone,
                        'variant' => 'zone',
                        'label' => __($zone['name'] ?? ''),
                        'groupKey' => 'zone:'.($zone['id'] ?? ''),
                    ])
                @endforeach
            </div>
        @endif

        @if(!empty($unzoned))
            @include('planner.today._zone', [
                'zone' => ['id' => null, 'rows' => $unzoned, 'gaps' => []],
                'variant' => 'unzoned',
                'label' => __('No time slot'),
                'groupKey' => 'unzoned',
                'hint' => __('Tasks without a time'),
            ])
        @endif

        @if(!empty($routines))
            @include('planner.today._zone', [
                'zone' => ['id' => null, 'rows' => $routines, 'gaps' => []],
                'variant' => 'routines',
                'label' => __('Routines'),
                'groupKey' => 'routines',
                'hint' => __('Repeating habits'),
            ])
        @endif
    @else
        @include('planner.today._empty')
    @endif
</div>
