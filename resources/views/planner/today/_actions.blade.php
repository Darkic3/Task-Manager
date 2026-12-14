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
@endphp
@if(in_array('toggle', $actions, true) && ($taskId || $isRoutine))
    <button type="button" class="pl-today-act is-primary"
            data-plt-action="{{ $isRoutine ? 'routine-toggle' : 'task-toggle' }}"
            data-plt-url="{{ $isRoutine ? route('planner.routines.toggle', $payload['routine_id']) : route('planner.tasks.toggle', $taskId) }}"
            @if($isRoutine) data-plt-date="{{ $date }}" @endif
            title="{{ __('Done') }}" aria-label="{{ __('Done') }}"><i class="bi bi-check2"></i></button>
@endif
@if(in_array('complete', $actions, true) && $itemId)
    <button type="button" class="pl-today-act is-primary"
            data-plt-action="plan-complete" data-plt-url="{{ route('plans.items.execution', $itemId) }}"
            title="{{ __('Done') }}" aria-label="{{ __('Done') }}"><i class="bi bi-check2"></i></button>
@endif
@if(in_array('timer', $actions, true))
    @if($itemId)
        <button type="button" class="pl-today-act"
                data-plt-action="plan-timer" data-plt-item="{{ $itemId }}" data-plt-task="{{ $taskId ?? '' }}"
                title="{{ __('Start timer') }}" aria-label="{{ __('Start timer') }}"><i class="bi bi-play-fill"></i></button>
    @elseif($taskId)
        <button type="button" class="pl-today-act"
                data-plt-action="task-timer" data-plt-task="{{ $taskId }}"
                data-plt-title="{{ $row['title'] }}" data-plt-project="{{ $row['subtitle'] ?? '' }}"
                title="{{ __('Start Timer') }}" aria-label="{{ __('Start Timer') }}"><i class="bi bi-play-fill"></i></button>
    @endif
@endif
@if(in_array('workout_start', $actions, true) && $workoutHref)
    <a class="pl-today-act is-primary" href="{{ $workoutHref }}"
       title="{{ __('Start') }}" aria-label="{{ __('Start') }}"><i class="bi bi-play-fill"></i></a>
@endif
@if(count($menu) || $itemId)
    <details class="pl-today-menu">
        <summary class="pl-today-act" aria-label="{{ __('More actions') }}" title="{{ __('More actions') }}"><i class="bi bi-three-dots"></i></summary>
        <div class="pl-today-menu-list">
            @if($itemId)
                <button type="button" data-plt-form-toggle="{{ $formId('done') }}">
                    <i class="bi bi-check2-circle"></i> {{ __('Done with time') }}
                </button>
            @endif
            @if(in_array('focus', $menu, true) && $taskId)
                <button type="button" data-plt-action="task-focus" data-plt-task="{{ $taskId }}"
                        data-plt-title="{{ $row['title'] }}" data-plt-project="{{ $row['subtitle'] ?? '' }}">
                    <i class="bi bi-bullseye"></i> {{ __('Focus Mode • Workstation') }}
                </button>
            @endif
            @if(in_array('study', $menu, true) && $taskId)
                <button type="button" data-plt-action="task-study" data-plt-task="{{ $taskId }}">
                    <i class="bi bi-mortarboard"></i> {{ __('Finish study session') }}
                </button>
            @endif
            @if(in_array('postpone', $menu, true) && $taskId)
                <button type="button" data-plt-action="task-postpone" data-plt-mode="tomorrow" data-plt-url="{{ route('planner.tasks.postpone', $taskId) }}">
                    <i class="bi bi-arrow-90deg-down"></i> {{ __('Postpone to tomorrow') }}
                </button>
                <button type="button" data-plt-form-toggle="{{ $formId('task-date') }}">
                    <i class="bi bi-calendar-event"></i> {{ __('Move to date') }}
                </button>
            @endif
            @if(in_array('clear_day', $menu, true) && $taskId)
                <button type="button" data-plt-action="task-postpone" data-plt-mode="clear" data-plt-url="{{ route('planner.tasks.postpone', $taskId) }}">
                    <i class="bi bi-x-lg"></i> {{ __('Remove from My Day') }}
                </button>
            @endif
            @if(in_array('fail', $menu, true) && $taskId)
                <button type="button" class="danger" data-plt-action="task-fail" data-plt-url="{{ route('planner.tasks.fail', $taskId) }}">
                    <i class="bi bi-x-octagon"></i> {{ __('Mark as failed') }}
                </button>
            @endif
            @if(in_array('unfail', $menu, true) && $taskId)
                <button type="button" data-plt-action="task-unfail" data-plt-url="{{ route('planner.tasks.unfail', $taskId) }}">
                    <i class="bi bi-arrow-counterclockwise"></i> {{ __('Undo fail') }}
                </button>
            @endif
            @if(in_array('rename', $menu, true) && $taskId)
                <button type="button" data-plt-action="task-rename" data-plt-task="{{ $taskId }}" data-plt-value="{{ $row['title'] }}">
                    <i class="bi bi-pencil"></i> {{ __('Rename') }}
                </button>
            @endif
            @if(in_array('estimate', $menu, true) && $taskId)
                <button type="button" data-plt-action="task-estimate" data-plt-task="{{ $taskId }}">
                    <i class="bi bi-hourglass-split"></i> {{ __('Estimated Time') }}
                </button>
            @endif
            @if(in_array('assign_zone', $menu, true) && $taskId && !empty($zones))
                <span class="pl-today-menu-cap">{{ __('Add to zone') }}</span>
                @foreach($zones as $zoneOption)
                    <button type="button" data-plt-action="assign-zone"
                            data-plt-task="{{ $taskId }}" data-plt-zone="{{ $zoneOption['id'] ?? '' }}"
                            data-plt-url="{{ route('plans.add') }}">
                        <i class="bi bi-plus-lg"></i> {{ __($zoneOption['name'] ?? '') }}
                        @if(!empty($zoneOption['start_time']))
                            <small dir="ltr">{{ app_num($zoneOption['start_time']) }}–{{ app_num($zoneOption['end_time'] ?? '') }}</small>
                        @endif
                    </button>
                @endforeach
            @endif
            @if(in_array('edit_actuals', $menu, true) && $itemId)
                <button type="button" data-plt-form-toggle="{{ $formId('actuals') }}"><i class="bi bi-pencil"></i> {{ __('Edit time/quantity') }}</button>
            @endif
            @if(in_array('set_time', $menu, true) && $itemId)
                <button type="button" data-plt-form-toggle="{{ $formId('time') }}"><i class="bi bi-clock"></i> {{ __('Set time') }}</button>
            @endif
            @if(in_array('carry', $menu, true) && $itemId)
                <button type="button" data-plt-action="plan-carry" data-plt-url="{{ route('plans.items.carry', $itemId) }}"><i class="bi bi-arrow-right"></i> {{ __('Tomorrow') }}</button>
            @endif
            @if(in_array('skip', $menu, true) && $itemId)
                <button type="button" class="danger" data-plt-action="plan-cancel" data-plt-url="{{ route('plans.items.cancel', $itemId) }}"><i class="bi bi-x-lg"></i> {{ __('Skip') }}</button>
            @endif
            @if(in_array('replace', $menu, true) && $itemId)
                <button type="button" data-plt-form-toggle="{{ $formId('replace') }}"><i class="bi bi-arrow-left-right"></i> {{ __('What did you do instead?') }}</button>
            @endif
            @if(in_array('block', $menu, true) && $blockEntryId)
                <button type="button" data-plt-action="block"
                        data-plt-url="{{ route('time.entries.block', $blockEntryId) }}"
                        data-plt-next="{{ $blockNext }}" data-plt-override="{{ $blockOverride }}">
                    <i class="bi {{ $blockIcon }}"></i> {{ __('Count as block') }}
                </button>
            @endif
            @if(in_array('goal_class', $menu, true) && !empty($payload['daylog_id']))
                <span class="pl-today-menu-cap">{{ __('Category') }}</span>
                @foreach(['aligned' => 'On track', 'neutral' => 'Neutral', 'leak' => 'Off track'] as $goalKey => $goalLabel)
                    <button type="button" class="{{ ($meta['goal_class'] ?? null) === $goalKey ? 'is-on' : '' }}"
                            data-plt-action="goal-class"
                            data-plt-url="{{ route('plans.daylogs.goal-class', $payload['daylog_id']) }}"
                            data-plt-goal="{{ $goalKey }}">
                        <i class="bi bi-circle-fill" style="color:{{ ['aligned' => '#65a30d', 'neutral' => '#94a3b8', 'leak' => '#d9a441'][$goalKey] }}"></i> {{ __($goalLabel) }}
                    </button>
                @endforeach
            @endif
            @if(in_array('bundle_members', $menu, true) && !empty($meta['members']))
                <button type="button" data-plt-form-toggle="{{ $formId('box') }}">
                    <i class="bi bi-collection"></i> {{ __('Edit box topics') }}
                </button>
                <span class="pl-today-menu-cap">{{ __('Members') }}</span>
                @foreach($meta['members'] as $member)
                    <button type="button" data-plt-action="bundle-member"
                            data-plt-url="{{ route('plans.bundles.members.update', ['item' => $itemId, 'task' => $member['task_id']]) }}"
                            data-plt-status="{{ ($member['status'] ?? 'pending') === 'done' ? 'pending' : 'done' }}">
                        <i class="bi {{ ($member['status'] ?? 'pending') === 'done' ? 'bi-check-square-fill' : 'bi-square' }}"></i>
                        {{ $member['title'] }}
                    </button>
                @endforeach
            @endif
            @if(in_array('bundle_finish', $menu, true) && $itemId)
                <button type="button" data-plt-form-toggle="{{ $formId('bundle') }}"><i class="bi bi-flag"></i> {{ __('Record result') }}</button>
            @endif
            @if(in_array('routine_log', $menu, true) && ($payload['tracking_mode'] ?? 'none') === 'value')
                <button type="button" data-plt-form-toggle="{{ $formId('routine-log') }}"><i class="bi bi-pencil-square"></i> {{ __('Log') }}</button>
            @endif
            @if(in_array('routine_slip', $menu, true) && !empty($payload['is_avoid']))
                <button type="button" data-plt-form-toggle="{{ $formId('routine-slip') }}"><i class="bi bi-exclamation-triangle"></i> {{ __('Log Slip') }}</button>
            @endif
            @if(in_array('routine_skip', $menu, true))
                <button type="button" data-plt-action="routine-skip" data-plt-date="{{ $date }}" data-plt-url="{{ route('planner.routines.skip', $payload['routine_id']) }}"><i class="bi bi-x-lg"></i> {{ __('Mark as not done') }}</button>
            @endif
            @if(in_array('routine_postpone', $menu, true))
                <button type="button" data-plt-action="routine-postpone" data-plt-date="{{ $date }}" data-plt-url="{{ route('planner.routines.postpone', $payload['routine_id']) }}"><i class="bi bi-arrow-right"></i> {{ __('Tomorrow') }}</button>
            @endif
        </div>
    </details>
@endif
