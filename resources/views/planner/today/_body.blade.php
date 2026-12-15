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
    @if($hasRows)
        <div class="pl-today-legend" role="note">
            <span class="pl-today-legend-item is-task"><i aria-hidden="true"></i>{{ __('Task') }}</span>
            <span class="pl-today-legend-item is-bundle"><i aria-hidden="true"></i>📦 {{ __('Bundle') }}</span>
            <span class="pl-today-legend-item is-workout"><i aria-hidden="true"></i>{{ __('Workout') }}</span>
            <span class="pl-today-legend-item is-routine"><i aria-hidden="true"></i>{{ __('Routine') }}</span>
            <span class="pl-today-legend-time">{{ __('Each item shows its clock next to the time line.') }}</span>
        </div>
    @endif


    @php $decisionQueue = $decision_queue ?? ['total' => 0]; @endphp
    @if((int) ($decisionQueue['total'] ?? 0) > 0)
        <details class="pl-today-queue">
            <summary>
                <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                <span class="pl-today-queue-title">{{ __('Needs a decision') }}</span>
                @if(!empty($decisionQueue['overdue_tasks']))
                    <span class="pl-today-queue-chip">{{ __('Overdue') }} {{ app_num($decisionQueue['overdue_tasks']) }}</span>
                @endif
                @if(!empty($decisionQueue['unresolved_items']))
                    <span class="pl-today-queue-chip">{{ __('Unresolved') }} {{ app_num($decisionQueue['unresolved_items']) }}</span>
                @endif
            </summary>
            <div class="pl-today-queue-body">
                <button type="button" data-plt-open-review>{{ __('Review') }}</button>
            </div>
        </details>
    @endif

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
