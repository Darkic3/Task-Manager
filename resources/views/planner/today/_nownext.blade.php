@php
    $now = $nowNext['now'] ?? null;
    $next = $nowNext['next'] ?? null;
    $zone = $nowNext['zone'] ?? null;
    $timer = $nowNext['timer'] ?? null;
    $inProgress = $now && in_array($now['state'] ?? null, ['in_progress', 'partial'], true);
    $nowItem = $now['plan_item_id'] ?? null;
    $nowTask = $now['ids']['task_id'] ?? null;
    $nowWorkout = $now['ids']['workout_day_id'] ?? null;
    $nowTitle = $now['title'] ?? ($timer['title'] ?? null);
    $timerRunning = $timer && ($timer['status'] ?? null) === 'running';
    $elapsed = (int) ($timer['elapsed'] ?? 0);
    $nowStart = $now['start'] ?? null;
    $nowEnd = $now['end'] ?? null;
@endphp
<div id="plTodayNowNext" class="pl-today-nownext" role="status">
    @if($now || $timer)
        <div class="pl-today-nn-row">
            <span class="pl-today-nn-dot" aria-hidden="true"></span>
            <span class="pl-today-nn-label">{{ __('Now') }}:</span>
            <span class="pl-today-nn-title">{{ $nowTitle }}</span>
            @if($zone && !empty($zone['name']))
                <span class="pl-today-nn-zone">{{ $zone['name'] }} · {{ __(':n min left', ['n' => app_num($zone['remaining_minutes'] ?? 0)]) }}</span>
            @endif
            @if($timerRunning)
                <span class="pl-today-nn-time" dir="ltr" data-plt-elapsed="{{ $elapsed }}">{{ gmdate('H:i:s', $elapsed) }}</span>
            @elseif($nowStart && $nowEnd)
                <span class="pl-today-nn-time" dir="ltr">{{ app_num($nowStart) }}–{{ app_num($nowEnd) }}</span>
            @endif
            <span class="pl-today-nn-actions">
                @if($nowWorkout)
                    <a class="pl-today-act is-primary"
                       href="{{ !empty($now['ids']['session_id']) ? route('workouts.sessions.show', $now['ids']['session_id']) : route('workouts.days.show', $nowWorkout) }}"
                       title="{{ __('Start') }}"><i class="bi bi-play-fill"></i></a>
                @elseif($inProgress || $timerRunning)
                    @if($nowItem)
                        <button type="button" class="pl-today-act is-primary" data-plt-action="plan-complete" data-plt-url="{{ route('plans.items.execution', $nowItem) }}" title="{{ __('End') }}"><i class="bi bi-check2"></i></button>
                    @elseif($nowTask)
                        <button type="button" class="pl-today-act is-primary" data-plt-action="task-toggle" data-plt-url="{{ route('planner.tasks.toggle', $nowTask) }}" title="{{ __('Done') }}"><i class="bi bi-check2"></i></button>
                    @elseif($timer)
                        <button type="button" class="pl-today-act is-primary" data-plt-action="timer-stop" data-plt-url="{{ route('time.stop', $timer['id']) }}" title="{{ __('End') }}"><i class="bi bi-check2"></i></button>
                    @endif
                @else
                    @if($nowItem)
                        <button type="button" class="pl-today-act is-primary" data-plt-action="plan-timer" data-plt-item="{{ $nowItem }}" data-plt-task="{{ $nowTask ?? '' }}" title="{{ __('Start') }}"><i class="bi bi-play-fill"></i></button>
                    @elseif($nowTask)
                        <button type="button" class="pl-today-act is-primary" data-plt-action="task-timer" data-plt-task="{{ $nowTask }}" data-plt-title="{{ $nowTitle }}" title="{{ __('Start') }}"><i class="bi bi-play-fill"></i></button>
                    @endif
                @endif
                @if($nowItem || $nowTask)
                    <details class="pl-today-menu">
                        <summary class="pl-today-act" aria-label="{{ __('More actions') }}"><i class="bi bi-three-dots"></i></summary>
                        <div class="pl-today-menu-list">
                            <button type="button" data-plt-action="goto-card" data-plt-target-item="{{ $nowItem ?? '' }}" data-plt-target-task="{{ $nowTask ?? '' }}"><i class="bi bi-arrow-down-right"></i> {{ __('Details') }}</button>
                            <button type="button" data-plt-action="now-edit" data-plt-target-item="{{ $nowItem ?? '' }}" data-plt-target-task="{{ $nowTask ?? '' }}"><i class="bi bi-pencil"></i> {{ __('Edit time/quantity') }}</button>
                            @if($nowItem)
                                <button type="button" data-plt-action="plan-carry" data-plt-url="{{ route('plans.items.carry', $nowItem) }}"><i class="bi bi-arrow-right"></i> {{ __('Tomorrow') }}</button>
                            @elseif($nowTask)
                                <button type="button" data-plt-action="task-postpone" data-plt-mode="tomorrow" data-plt-url="{{ route('planner.tasks.postpone', $nowTask) }}"><i class="bi bi-arrow-90deg-down"></i> {{ __('Postpone to tomorrow') }}</button>
                            @endif
                        </div>
                    </details>
                @endif
            </span>
        </div>
    @endif

    @if($next)
        @php
            $nextItem = $next['plan_item_id'] ?? null;
            $nextTask = $next['ids']['task_id'] ?? null;
        @endphp
        <div class="pl-today-nn-row is-next">
            <span class="pl-today-nn-label">{{ __('Next') }}:</span>
            <span class="pl-today-nn-title">{{ $next['title'] ?? '' }}</span>
            @if(!empty($next['start']))
                <span class="pl-today-nn-time" dir="ltr">{{ app_num($next['start']) }}</span>
            @endif
            <span class="pl-today-nn-actions">
                @if($nextItem)
                    <button type="button" class="pl-today-act" data-plt-action="plan-timer" data-plt-item="{{ $nextItem }}" data-plt-task="{{ $nextTask ?? '' }}" title="{{ __('Start') }}"><i class="bi bi-play-fill"></i></button>
                @elseif($nextTask)
                    <button type="button" class="pl-today-act" data-plt-action="task-timer" data-plt-task="{{ $nextTask }}" data-plt-title="{{ $next['title'] ?? '' }}" title="{{ __('Start') }}"><i class="bi bi-play-fill"></i></button>
                @endif
                <button type="button" class="pl-today-act" data-plt-action="goto-card" data-plt-target-item="{{ $nextItem ?? '' }}" data-plt-target-task="{{ $nextTask ?? '' }}" title="{{ __('Details') }}"><i class="bi bi-arrow-down-right"></i></button>
            </span>
        </div>
    @endif

    @if(! $now && ! $next && ! $timer)
        <div class="pl-today-nn-empty">
            <span>{{ __('Nothing planned right now.') }}</span>
            <button type="button" data-plt-add-tab="plan"><i class="bi bi-calendar-plus"></i> {{ __('Plan') }}</button>
            <button type="button" data-plt-add-tab="log"><i class="bi bi-pencil"></i> {{ __('Log what I did') }}</button>
        </div>
    @endif
</div>
