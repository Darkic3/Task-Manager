@php
    $taskId = $payload['task_id'] ?? null;
    $itemId = $payload['plan_item_id'] ?? null;
    $isRoutine = $kind === 'routine';
    $blockEntryId = $payload['single_entry']['id'] ?? $payload['time_entry_id'] ?? null;
    $blockOverride = $meta['block_override'] ?? ($payload['single_entry']['override'] ?? 'auto');
    $blockNext = ['auto' => 'block', 'block' => 'skip', 'skip' => 'auto'][$blockOverride] ?? 'block';
    $blockIcon = ['auto' => 'bi-square', 'block' => 'bi-square-fill', 'skip' => 'bi-slash-circle'][$blockOverride] ?? 'bi-square';
    $menu = array_values(array_intersect($actions, [
        'postpone', 'clear_day', 'fail', 'unfail', 'rename', 'estimate', 'assign_zone',
        'focus', 'study', 'edit_actuals', 'set_time', 'carry', 'skip', 'replace',
        'bundle_members', 'bundle_finish', 'block', 'goal_class',
        'routine_log', 'routine_slip', 'routine_skip', 'routine_postpone',
    ]));
    $canToggle = in_array('toggle', $actions, true) && ($taskId || $isRoutine);
    $canComplete = in_array('complete', $actions, true) && $itemId;
    $hasRun = $canComplete || $isRoutine || (in_array('focus', $menu, true) && $taskId) || (in_array('study', $menu, true) && $taskId);
    $hasTime = (in_array('set_time', $menu, true) && $itemId)
        || (in_array('edit_actuals', $menu, true) && $itemId)
        || (in_array('estimate', $menu, true) && $taskId)
        || (in_array('rename', $menu, true) && $taskId);
    $hasMove = (in_array('postpone', $menu, true) && $taskId)
        || (in_array('clear_day', $menu, true) && $taskId)
        || (in_array('carry', $menu, true) && $itemId)
        || (in_array('assign_zone', $menu, true) && $taskId && !empty($zones));
    $hasClose = (in_array('skip', $menu, true) && $itemId)
        || (in_array('replace', $menu, true) && $itemId)
        || (in_array('fail', $menu, true) && $taskId)
        || (in_array('unfail', $menu, true) && $taskId)
        || (in_array('block', $menu, true) && $blockEntryId)
        || (in_array('routine_skip', $menu, true))
        || (in_array('routine_postpone', $menu, true));
    $hasLog = (in_array('routine_log', $menu, true) && ($payload['tracking_mode'] ?? 'none') === 'value')
        || (in_array('routine_slip', $menu, true) && !empty($payload['is_avoid']));
@endphp
@if($canToggle)
    <button type="button" class="pl-today-act is-done"
            data-plt-action="{{ $isRoutine ? 'routine-toggle' : 'task-toggle' }}"
            data-plt-url="{{ $isRoutine ? route('planner.routines.toggle', $payload['routine_id']) : route('planner.tasks.toggle', $taskId) }}"
            @if($isRoutine) data-plt-date="{{ $date }}" @endif
            title="{{ __('Done') }}" aria-label="{{ __('Done') }}">
        <i class="bi bi-check2" aria-hidden="true"></i><span class="pl-today-act-label">{{ __('Done') }}</span>
    </button>
@endif
@if($canComplete)
    <button type="button" class="pl-today-act is-done"
            data-plt-action="plan-complete" data-plt-url="{{ route('plans.items.execution', $itemId) }}"
            title="{{ __('Done') }}" aria-label="{{ __('Done') }}">
        <i class="bi bi-check2" aria-hidden="true"></i><span class="pl-today-act-label">{{ __('Done') }}</span>
    </button>
@endif
@if(in_array('timer', $actions, true))
    @if($itemId)
        <button type="button" class="pl-today-act is-icon"
                data-plt-action="plan-timer" data-plt-item="{{ $itemId }}" data-plt-task="{{ $taskId ?? '' }}"
                title="{{ __('Start timer') }}" aria-label="{{ __('Start timer') }}"><i class="bi bi-play-fill" aria-hidden="true"></i></button>
    @elseif($taskId)
        <button type="button" class="pl-today-act is-icon"
                data-plt-action="task-timer" data-plt-task="{{ $taskId }}"
                data-plt-title="{{ $row['title'] }}" data-plt-project="{{ $row['subtitle'] ?? '' }}"
                title="{{ __('Start Timer') }}" aria-label="{{ __('Start Timer') }}"><i class="bi bi-play-fill" aria-hidden="true"></i></button>
    @endif
@endif
@if(in_array('workout_start', $actions, true) && $workoutHref)
    <a class="pl-today-act is-done" href="{{ $workoutHref }}"
       title="{{ __('Start') }}" aria-label="{{ __('Start') }}">
        <i class="bi bi-play-fill" aria-hidden="true"></i><span class="pl-today-act-label">{{ __('Start') }}</span>
    </a>
@endif
@if($itemId || $hasRun || $hasTime || $hasMove || $hasClose || $hasLog)
    <details class="pl-today-menu">
        <summary class="pl-today-act is-menu" aria-label="{{ __('More actions') }}" title="{{ __('More actions') }}">
            <i class="bi bi-three-dots" aria-hidden="true"></i><span class="pl-today-act-label">{{ __('More') }}</span>
        </summary>
        <div class="pl-today-menu-list">
            @if($itemId)
                <button type="button" data-plt-form-toggle="{{ $formId('done') }}">
                    <i class="bi bi-check2-circle" aria-hidden="true"></i> {{ __('Done with time') }}
                </button>
            @endif
            @if($hasRun)
                <span class="pl-today-menu-cap">{{ __('Run') }}</span>
                @if(in_array('focus', $menu, true) && $taskId)
                    <button type="button" data-plt-action="task-focus" data-plt-task="{{ $taskId }}"
                            data-plt-title="{{ $row['title'] }}" data-plt-project="{{ $row['subtitle'] ?? '' }}">
                        <i class="bi bi-bullseye" aria-hidden="true"></i> {{ __('Focus Mode • Workstation') }}
                    </button>
                @endif
                @if(in_array('study', $menu, true) && $taskId)
                    <button type="button" data-plt-action="task-study" data-plt-task="{{ $taskId }}">
                        <i class="bi bi-mortarboard" aria-hidden="true"></i> {{ __('Finish study session') }}
                    </button>
                @endif
                @if(in_array('routine_log', $menu, true) && ($payload['tracking_mode'] ?? 'none') === 'value')
                    <button type="button" data-plt-form-toggle="{{ $formId('routine-log') }}">
                        <i class="bi bi-pencil-square" aria-hidden="true"></i> {{ __('Log') }}
                    </button>
                @endif
                @if(in_array('routine_slip', $menu, true) && !empty($payload['is_avoid']))
                    <button type="button" data-plt-form-toggle="{{ $formId('routine-slip') }}">
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i> {{ __('Log Slip') }}
                    </button>
                @endif
            @endif
            @if($hasTime)
                <span class="pl-today-menu-cap">{{ __('Time & effort') }}</span>
                @if(in_array('set_time', $menu, true) && $itemId)
                    <button type="button" data-plt-form-toggle="{{ $formId('time') }}">
                        <i class="bi bi-clock" aria-hidden="true"></i> {{ __('Set time') }}
                    </button>
                @endif
                @if(in_array('edit_actuals', $menu, true) && $itemId)
                    <button type="button" data-plt-form-toggle="{{ $formId('actuals') }}">
                        <i class="bi bi-pencil" aria-hidden="true"></i> {{ __('Edit time/quantity') }}
                    </button>
                @endif
                @if(in_array('estimate', $menu, true) && $taskId)
                    <button type="button" data-plt-action="task-estimate" data-plt-task="{{ $taskId }}">
                        <i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ __('Estimated Time') }}
                    </button>
                @endif
                @if(in_array('rename', $menu, true) && $taskId)
                    <button type="button" data-plt-action="task-rename" data-plt-task="{{ $taskId }}" data-plt-value="{{ $row['title'] }}">
                        <i class="bi bi-input-cursor-text" aria-hidden="true"></i> {{ __('Rename') }}
                    </button>
                @endif
            @endif
            @if($hasMove)
                <span class="pl-today-menu-cap">{{ __('Move') }}</span>
                @if(in_array('postpone', $menu, true) && $taskId)
                    <button type="button" data-plt-action="task-postpone" data-plt-mode="tomorrow" data-plt-url="{{ route('planner.tasks.postpone', $taskId) }}">
                        <i class="bi bi-arrow-90deg-down" aria-hidden="true"></i> {{ __('Postpone to tomorrow') }}
                    </button>
                    <button type="button" data-plt-form-toggle="{{ $formId('task-date') }}">
                        <i class="bi bi-calendar-event" aria-hidden="true"></i> {{ __('Move to date') }}
                    </button>
                @endif
                @if(in_array('carry', $menu, true) && $itemId)
                    <button type="button" data-plt-action="plan-carry" data-plt-url="{{ route('plans.items.carry', $itemId) }}">
                        <i class="bi bi-arrow-right" aria-hidden="true"></i> {{ __('Tomorrow') }}
                    </button>
                @endif
                @if(in_array('clear_day', $menu, true) && $taskId)
                    <button type="button" data-plt-action="task-postpone" data-plt-mode="clear" data-plt-url="{{ route('planner.tasks.postpone', $taskId) }}">
                        <i class="bi bi-x-lg" aria-hidden="true"></i> {{ __('Remove from My Day') }}
                    </button>
                @endif
                @if(in_array('assign_zone', $menu, true) && $taskId && !empty($zones))
                    <span class="pl-today-menu-cap">{{ __('Add to zone') }}</span>
                    @foreach($zones as $zoneOption)
                        <button type="button" data-plt-action="assign-zone"
                                data-plt-task="{{ $taskId }}" data-plt-zone="{{ $zoneOption['id'] ?? '' }}"
                                data-plt-url="{{ route('plans.add') }}">
                            <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __($zoneOption['name'] ?? '') }}
                            @if(!empty($zoneOption['start_time']))
                                <small dir="ltr">{{ app_num($zoneOption['start_time']) }}–{{ app_num($zoneOption['end_time'] ?? '') }}</small>
                            @endif
                        </button>
                    @endforeach
                @endif
            @endif
            @if($hasClose)
                <span class="pl-today-menu-cap">{{ __('Close') }}</span>
                @if(in_array('skip', $menu, true) && $itemId)
                    <button type="button" class="danger" data-plt-action="plan-cancel" data-plt-url="{{ route('plans.items.cancel', $itemId) }}">
                        <i class="bi bi-slash-circle" aria-hidden="true"></i> {{ __('Skip') }}
                    </button>
                @endif
                @if(in_array('replace', $menu, true) && $itemId)
                    <button type="button" data-plt-form-toggle="{{ $formId('replace') }}">
                        <i class="bi bi-arrow-left-right" aria-hidden="true"></i> {{ __('What did you do instead?') }}
                    </button>
                @endif
                @if(in_array('fail', $menu, true) && $taskId)
                    <button type="button" class="danger" data-plt-action="task-fail" data-plt-url="{{ route('planner.tasks.fail', $taskId) }}">
                        <i class="bi bi-x-octagon" aria-hidden="true"></i> {{ __('Mark as failed') }}
                    </button>
                @endif
                @if(in_array('unfail', $menu, true) && $taskId)
                    <button type="button" data-plt-action="task-unfail" data-plt-url="{{ route('planner.tasks.unfail', $taskId) }}">
                        <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> {{ __('Undo fail') }}
                    </button>
                @endif
                @if(in_array('block', $menu, true) && $blockEntryId)
                    <button type="button" data-plt-action="block"
                            data-plt-url="{{ route('time.entries.block', $blockEntryId) }}"
                            data-plt-next="{{ $blockNext }}" data-plt-override="{{ $blockOverride }}">
                        <i class="bi {{ $blockIcon }}" aria-hidden="true"></i> {{ __('Count as block') }}
                    </button>
                @endif
                @if(in_array('routine_skip', $menu, true))
                    <button type="button" data-plt-action="routine-skip" data-plt-date="{{ $date }}" data-plt-url="{{ route('planner.routines.skip', $payload['routine_id']) }}">
                        <i class="bi bi-x-lg" aria-hidden="true"></i> {{ __('Mark as not done') }}
                    </button>
                @endif
                @if(in_array('routine_postpone', $menu, true))
                    <button type="button" data-plt-action="routine-postpone" data-plt-date="{{ $date }}" data-plt-url="{{ route('planner.routines.postpone', $payload['routine_id']) }}">
                        <i class="bi bi-arrow-right" aria-hidden="true"></i> {{ __('Tomorrow') }}
                    </button>
                @endif
            @endif
            @if(in_array('goal_class', $menu, true) && !empty($payload['daylog_id']))
                <span class="pl-today-menu-cap">{{ __('Category') }}</span>
                @foreach(['aligned' => 'On track', 'neutral' => 'Neutral', 'leak' => 'Off track'] as $goalKey => $goalLabel)
                    <button type="button" class="{{ ($meta['goal_class'] ?? null) === $goalKey ? 'is-on' : '' }}"
                            data-plt-action="goal-class"
                            data-plt-url="{{ route('plans.daylogs.goal-class', $payload['daylog_id']) }}"
                            data-plt-goal="{{ $goalKey }}">
                        <i class="bi bi-circle-fill" style="color:{{ ['aligned' => '#65a30d', 'neutral' => '#94a3b8', 'leak' => '#d9a441'][$goalKey] }}" aria-hidden="true"></i> {{ __($goalLabel) }}
                    </button>
                @endforeach
            @endif
        </div>
    </details>
@endif
