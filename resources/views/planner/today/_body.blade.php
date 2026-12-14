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

    @php
        $plannedMinutes = (int) ($summary['planned_minutes'] ?? 0);
        $doneMinutes = (int) ($summary['done_minutes'] ?? 0);
        $dayPct = $plannedMinutes > 0 ? min(100, (int) round($doneMinutes / $plannedMinutes * 100)) : 0;
    @endphp
    @if($plannedMinutes > 0)
        <div class="pl-today-progress" role="progressbar" aria-valuenow="{{ $dayPct }}"
             aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Day progress') }}">
            <i style="width:{{ $dayPct }}%"></i>
            <span>{{ app_num($dayPct) }}%</span>
        </div>
    @endif

    @php
        $hasRows = !empty($unzoned) || !empty($routines)
            || collect($zones ?? [])->sum(fn ($zone) => (int) ($zone['item_count'] ?? 0)) > 0;
    @endphp
    @if($hasRows)
        <div class="pl-today-legend" role="note">
            <span class="pl-today-legend-item is-task"><i aria-hidden="true"></i>{{ __('Task') }}</span>
            <span class="pl-today-legend-item is-bundle"><i aria-hidden="true"></i>{{ __('Box') }}</span>
            <span class="pl-today-legend-item is-workout"><i aria-hidden="true"></i>{{ __('Workout') }}</span>
            <span class="pl-today-legend-item is-routine"><i aria-hidden="true"></i>{{ __('Routine') }}</span>
            <span class="pl-today-legend-time">{{ __('Each item shows its clock next to the time line.') }}</span>
        </div>
    @endif

    @php $decisionQueue = $decision_queue ?? ['total' => 0]; @endphp
    @if((int) ($decisionQueue['total'] ?? 0) > 0)
        <div class="pl-today-queue">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span class="pl-today-queue-title">{{ __('Needs a decision') }}</span>
            @if(!empty($decisionQueue['overdue_tasks']))
                <span class="pl-today-queue-chip">{{ __('Overdue') }} {{ app_num($decisionQueue['overdue_tasks']) }}</span>
            @endif
            @if(!empty($decisionQueue['unresolved_items']))
                <span class="pl-today-queue-chip">{{ __('Unresolved') }} {{ app_num($decisionQueue['unresolved_items']) }}</span>
            @endif
            <button type="button" data-plt-open-review>{{ __('Review') }}</button>
        </div>
    @endif

    @include('planner.today._goal', ['goalData' => $goalData])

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
