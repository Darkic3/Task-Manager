@php
    $hm = fn ($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);
    $summary = $summary ?? [];
    $counts = $counts ?? [];
    $goalData = $goal ?? [];
    $plannedMin = (int) ($summary['planned_minutes'] ?? 0);
    $doneMin = (int) ($summary['done_minutes'] ?? 0);
    $dayPct = $plannedMin > 0 ? min(100, (int) round($doneMin / $plannedMin * 100)) : 0;
    $gc = $goalData['card'] ?? null;
    $goalRow = $gc['goal'] ?? null;
    $goalTarget = (float) ($gc['levels']['minutes']['target'] ?? 0);
    $goalToday = (float) ($gc['today']['minutes'] ?? 0);
    $goalPct = $goalTarget > 0 ? min(100, (int) round($goalToday / $goalTarget * 100)) : 0;
    $queueTotal = (int) ($decision_queue['total'] ?? 0);
    $hasRows = !empty($unzoned) || !empty($routines)
        || collect($zones ?? [])->sum(fn ($zone) => (int) ($zone['item_count'] ?? 0)) > 0;
    $untimed = array_merge($unzoned ?? [], $routines ?? []);
@endphp
<div id="plTodayRoot" class="pl-today" data-date="{{ $date }}">
    <div class="pl-today-cmdbar">
        <div class="pl-today-cmdchips">
            <button type="button" class="pl-today-cmd-chip is-goal" data-plt-toggle-panel="goal"
                    title="{{ __('Today goal') }}">
                🎯
                @if($goalRow)
                    @if($goalTarget > 0)
                        <b dir="ltr">{{ app_num((int) $goalToday) }}/{{ app_num((int) $goalTarget) }}</b>
                        <i class="pl-today-cmd-goalbar"><b style="width:{{ $goalPct }}%"></b></i>
                    @else
                        <b>{{ app_num((int) $goalToday) }} {{ __('min') }}</b>
                    @endif
                @else
                    <b>{{ __('Set up your goal') }}</b>
                @endif
            </button>
            <span class="pl-today-cmd-chip is-open">{{ app_num((int) ($counts['open'] ?? 0)) }} {{ __('open') }}</span>
            @if($queueTotal > 0)
                <button type="button" class="pl-today-cmd-chip is-decision" data-plt-toggle-panel="queue">
                    <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                    {{ __('Decisions') }} {{ app_num($queueTotal) }}
                </button>
            @endif
            @if(!empty($now_next['timer']) && ($now_next['timer']['status'] ?? '') === 'running')
                <span class="pl-today-cmd-chip is-timer">
                    <i class="bi bi-stopwatch" aria-hidden="true"></i>
                    <b>{{ $now_next['timer']['title'] ?? '' }}</b>
                    <span class="pl-today-cmd-timer" dir="ltr" data-plt-elapsed="{{ (int) ($now_next['timer']['elapsed'] ?? 0) }}">{{ gmdate('H:i:s', (int) ($now_next['timer']['elapsed'] ?? 0)) }}</span>
                    <button type="button" class="pl-today-cmd-stop" data-plt-action="timer-stop" aria-label="Stop"><i class="bi bi-stop-fill" aria-hidden="true"></i></button>
                </span>
            @endif
            <span class="pl-today-cmd-chip is-pct" dir="ltr"
                  title="{{ __('Planned') }} {{ app_num($hm($plannedMin)) }} · {{ __('Done') }} {{ app_num($hm($doneMin)) }} · {{ __('Unplanned') }} {{ app_num($hm((int) ($summary['unplanned_minutes'] ?? 0))) }}">
                {{ app_num($dayPct) }}%
            </span>
        </div>
        <div class="pl-today-dayline" aria-hidden="true"><i style="width:{{ $dayPct }}%"></i></div>
    </div>

    <div class="pl-today-panel" data-plt-panel="goal" hidden>
        @include('planner.today._goal', ['goalData' => $goalData])
    </div>
    <div class="pl-today-panel" data-plt-panel="queue" hidden>
        @include('planner.today._queue', ['decisionQueue' => $decision_queue ?? ['total' => 0], 'date' => $date])
    </div>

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

        @if(!empty($untimed))
            @include('planner.today._zone', [
                'zone' => ['id' => null, 'rows' => $untimed, 'gaps' => []],
                'variant' => 'unzoned',
                'label' => __('No time slot'),
                'groupKey' => 'unzoned',
                'hint' => __('Tasks without a time'),
            ])
        @endif
    @else
        @include('planner.today._empty')
    @endif
</div>
