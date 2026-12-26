@php
    $taskId = $payload['task_id'] ?? null;
    $itemId = $payload['plan_item_id'] ?? null;
    $routineId = $payload['routine_id'] ?? null;
    $isRoutine = $kind === 'routine';
    $isDone = ($row['state'] ?? 'pending') === 'completed';
    $isSkipped = ($row['state'] ?? 'pending') === 'skipped';
    $blockEntryId = $payload['single_entry']['id'] ?? $payload['time_entry_id'] ?? null;
    $blockOverride = $meta['block_override'] ?? ($payload['single_entry']['override'] ?? 'auto');
    $blockNext = ['auto' => 'block', 'block' => 'skip', 'skip' => 'auto'][$blockOverride] ?? 'block';
    $blockIcon = ['auto' => 'bi-square', 'block' => 'bi-square-fill', 'skip' => 'bi-slash-circle'][$blockOverride] ?? 'bi-square';
    $isDaylog = ($kind === 'daylog') && ! empty($payload['daylog_id']);
    $menu = array_values(array_intersect($actions, [
        'postpone', 'clear_day', 'fail', 'unfail', 'rename', 'estimate', 'assign_zone',
        'focus', 'study', 'edit_actuals', 'set_time', 'carry', 'skip', 'replace', 'destroy',
        'bundle_members', 'bundle_finish', 'block', 'goal_class',
        'daylog_move', 'daylog_link', 'daylog_destroy',
        'routine_log', 'routine_slip', 'routine_skip', 'routine_postpone',
    ]));
    if ($kind === 'bundle') {
        $menu = array_values(array_diff($menu, ['edit_actuals', 'set_time']));
    }
    $canToggle = in_array('toggle', $actions, true) && ($taskId || $isRoutine);
    $canComplete = in_array('complete', $actions, true) && $itemId;
    $hasRun = $canComplete || $isRoutine || (in_array('focus', $menu, true) && $taskId) || (in_array('study', $menu, true) && $taskId);
    $hasTime = (in_array('set_time', $menu, true) && $itemId)
        || (in_array('edit_actuals', $menu, true) && $itemId)
        || (in_array('estimate', $menu, true) && $taskId)
        || (in_array('rename', $menu, true) && $taskId);
    $hasMove = (in_array('postpone', $menu, true) && $taskId)
        || (in_array('assign_zone', $menu, true) && $taskId && !empty($zones));
    $hasClose = (in_array('replace', $menu, true) && $itemId)
        || (in_array('unfail', $menu, true) && $taskId)
        || (in_array('block', $menu, true) && $blockEntryId)
        || (in_array('routine_skip', $menu, true))
        || (in_array('routine_postpone', $menu, true));
    $hasLog = (in_array('routine_log', $menu, true) && ($payload['tracking_mode'] ?? 'none') === 'value')
        || (in_array('routine_slip', $menu, true) && !empty($payload['is_avoid']));
    $hasGoal = in_array('goal_class', $menu, true) && !empty($payload['daylog_id']);
    $hasTimer = in_array('timer', $actions, true);
    $hasDaybar = ($taskId && $kind === 'task')
        || ($itemId && in_array($kind, ['plan', 'bundle', 'standalone'], true));
    $isSimpleTask = in_array($kind, ['task', 'plan', 'standalone'], true)
        && ($taskId || $itemId);

    /* One primary tick per row: square for tasks/plans, ring for routines. */
    $tick = null;
    if ($canToggle) {
        $tick = [
            'act' => $isRoutine ? 'routine-toggle' : 'task-toggle',
            'url' => $isRoutine ? route('planner.routines.toggle', $payload['routine_id']) : route('planner.tasks.toggle', $taskId),
            'date' => $isRoutine ? $date : null,
        ];
    } elseif ($canComplete) {
        $tick = [
            'act' => 'plan-complete',
            'url' => route('plans.items.execution', $itemId),
            'date' => null,
        ];
    }
    $routineSteps = $isRoutine ? ($meta['steps'] ?? []) : [];
    $routineTotal = count($routineSteps);
    $routineDone = $routineTotal ? collect($routineSteps)->where('completed', true)->count() : 0;
    $routinePct = $routineTotal ? (int) round($routineDone / $routineTotal * 100) : 0;
@endphp
@if($tick)
    <button type="button" class="pl-today-act is-tick {{ $isRoutine ? 'is-ring' : 'is-box' }} {{ $isDone ? 'is-on' : '' }}"
            data-plt-action="{{ $tick['act'] }}"
            data-plt-url="{{ $tick['url'] }}"
            @if($tick['date']) data-plt-date="{{ $tick['date'] }}" @endif
            @if($isRoutine && $routineTotal) style="--pt-ring:{{ $routinePct }}%" @endif
            title="{{ __('Done') }}" aria-label="{{ __('Done') }}">
        <i class="bi bi-check-lg" aria-hidden="true"></i>
    </button>
@endif
@if(in_array('workout_start', $actions, true) && $workoutHref)
    <a class="pl-today-act is-start" href="{{ $workoutHref }}"
       title="{{ __('Start') }}" aria-label="{{ __('Start') }}">
        <i class="bi bi-play-fill" aria-hidden="true"></i><span class="pl-today-act-label">{{ __('Start') }}</span>
    </a>
@endif
@if($isRoutine && $routineId)
    @if(! empty($meta['has_details']))
        <button type="button" class="pl-today-act is-expand" data-plt-form-toggle="{{ $formId('routine-details') }}"
                aria-expanded="false" title="{{ __('Details') }}" aria-label="{{ __('Details') }}"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
    @endif
    @if(in_array('routine_postpone', $actions, true))
        <button type="button" class="pl-today-act is-routine-postpone" data-plt-action="routine-postpone"
                data-plt-date="{{ $date }}" data-plt-url="{{ route('planner.routines.postpone', $routineId) }}"
                title="{{ __('Tomorrow') }}" aria-label="{{ __('Tomorrow') }}">
            <i class="bi bi-arrow-right-short" aria-hidden="true"></i><span class="pl-today-act-label">{{ __('Tomorrow') }}</span>
        </button>
    @endif
    @if(in_array('routine_skip', $actions, true))
        <button type="button" class="pl-today-act is-routine-skip {{ $isSkipped ? 'is-on' : '' }}" data-plt-action="routine-skip"
                data-plt-date="{{ $date }}" data-plt-url="{{ route('planner.routines.skip', $routineId) }}"
                title="{{ __('Mark as not done') }}" aria-label="{{ __('Mark as not done') }}">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    @endif
@endif
<div class="pl-today-actions-rest">
    @if($isSimpleTask || $itemId || $isDaylog || $hasRun || $hasTime || $hasMove || $hasClose || $hasLog || $hasGoal || $hasTimer || $hasDaybar)
        <details class="pl-today-menu" name="plt-row-open">
            <summary class="pl-today-act is-menu" aria-label="{{ __('More actions') }}" title="{{ __('More actions') }}">
                <i class="bi bi-three-dots" aria-hidden="true"></i>
            </summary>
            <div class="pl-today-menu-list">
                <div class="pl-today-menu-head">
                    <span class="pl-today-menu-head-title">{{ $row['title'] ?? '' }}</span>
                    <span class="pl-today-menu-head-sub">{{ __('Actions') }}</span>
                </div>
                @if($isSimpleTask)
                    @if(! $isDone)
                        @if($taskId)
                            <button type="button" data-plt-action="task-toggle" data-plt-url="{{ route('planner.tasks.toggle', $taskId) }}">
                                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                <span class="pl-today-menu-label">{{ __('Done') }}</span>
                            </button>
                        @elseif($itemId)
                            <button type="button" data-plt-action="plan-complete" data-plt-url="{{ route('plans.items.execution', $itemId) }}">
                                <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                <span class="pl-today-menu-label">{{ __('Done') }}</span>
                            </button>
                        @endif
                    @endif
                    @if($hasTimer)
                        @if($itemId)
                            <button type="button" data-plt-action="plan-timer" data-plt-item="{{ $itemId }}" data-plt-task="{{ $taskId ?? '' }}">
                                <i class="bi bi-play-fill" aria-hidden="true"></i>
                                <span class="pl-today-menu-label">{{ __('Start timer') }}</span>
                            </button>
                        @elseif($taskId)
                            <button type="button" data-plt-action="task-timer" data-plt-task="{{ $taskId }}"
                                    data-plt-title="{{ $row['title'] }}" data-plt-project="{{ $row['subtitle'] ?? '' }}">
                                <i class="bi bi-play-fill" aria-hidden="true"></i>
                                <span class="pl-today-menu-label">{{ __('Start Timer') }}</span>
                            </button>
                        @endif
                    @endif
                    <button type="button" class="is-featured" data-plt-form-toggle="{{ $formId('schedule') }}">
                        <i class="bi bi-clock-history" aria-hidden="true"></i>
                        <span class="pl-today-menu-label">{{ __('Time & day') }}</span>
                    </button>
                    <button type="button" data-plt-form-toggle="{{ $formId('move') }}">
                        <i class="bi bi-calendar-event" aria-hidden="true"></i>
                        <span class="pl-today-menu-label">{{ __('Move to another day') }}</span>
                    </button>
                    @if($itemId)
                        <button type="button" data-plt-action="plan-remove" data-plt-url="{{ route('plans.items.destroy', $itemId) }}">
                            <i class="bi bi-box-arrow-up" aria-hidden="true"></i>
                            <span class="pl-today-menu-label">{{ __('Remove from today') }}</span>
                        </button>
                    @elseif($taskId)
                        <button type="button" data-plt-action="task-postpone" data-plt-mode="clear" data-plt-url="{{ route('planner.tasks.postpone', $taskId) }}">
                            <i class="bi bi-box-arrow-up" aria-hidden="true"></i>
                            <span class="pl-today-menu-label">{{ __('Remove from today') }}</span>
                        </button>
                    @endif
                @else
                @if($isDaylog)
                    <span class="pl-today-menu-cap">{{ __('This log') }}</span>
                    @if(in_array('daylog_move', $menu, true))
                        <button type="button" data-plt-form-toggle="{{ $formId('daylog-move') }}">
                            <i class="bi bi-calendar-event" aria-hidden="true"></i> {{ __('Move / edit time') }}
                        </button>
                    @endif
                    @if(in_array('daylog_link', $menu, true))
                        <button type="button" data-plt-form-toggle="{{ $formId('daylog-link') }}">
                            <i class="bi bi-bullseye" aria-hidden="true"></i> {{ __('Assign to goal / project') }}
                        </button>
                    @endif
                    @if(in_array('daylog_destroy', $menu, true))
                        <button type="button" class="danger" data-plt-action="daylog-destroy"
                                data-plt-url="{{ route('day-logs.destroy', $payload['daylog_id']) }}">
                            <i class="bi bi-trash" aria-hidden="true"></i> {{ __('Delete log') }}
                        </button>
                    @endif
                @endif
                @if($itemId && $kind !== 'bundle')
                    <button type="button" data-plt-form-toggle="{{ $formId('done') }}">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i> {{ __('Done with time') }}
                    </button>
                @endif
                @if($hasTimer)
                    <span class="pl-today-menu-cap">{{ __('Run') }}</span>
                    @if($itemId)
                        <button type="button" data-plt-action="plan-timer" data-plt-item="{{ $itemId }}" data-plt-task="{{ $taskId ?? '' }}">
                            <i class="bi bi-play-fill" aria-hidden="true"></i> {{ __('Start timer') }}
                        </button>
                    @elseif($taskId)
                        <button type="button" data-plt-action="task-timer" data-plt-task="{{ $taskId }}"
                                data-plt-title="{{ $row['title'] }}" data-plt-project="{{ $row['subtitle'] ?? '' }}">
                            <i class="bi bi-play-fill" aria-hidden="true"></i> {{ __('Start Timer') }}
                        </button>
                    @endif
                @endif
                @if($hasRun)
                    @if(! $hasTimer)<span class="pl-today-menu-cap">{{ __('Run') }}</span>@endif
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
                    @if($isRoutine && $routineId)
                        <button type="button" data-plt-form-toggle="{{ $formId('routine-details') }}">
                            <i class="bi bi-list-check" aria-hidden="true"></i> {{ __('Details') }}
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
                        <button type="button" data-plt-form-toggle="{{ $formId('task-date') }}">
                            <i class="bi bi-calendar-event" aria-hidden="true"></i> {{ __('Move to date') }}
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
                                    <small dir="ltr">{{ app_num(substr($zoneOption['start_time'], 0, 5)) }}–{{ app_num(substr($zoneOption['end_time'] ?? '', 0, 5)) }}</small>
                                @endif
                            </button>
                        @endforeach
                    @endif
                @endif
                @if($hasClose)
                    <span class="pl-today-menu-cap">{{ __('Close') }}</span>
                    @if(in_array('replace', $menu, true) && $itemId)
                        <button type="button" data-plt-form-toggle="{{ $formId('replace') }}">
                            <i class="bi bi-arrow-left-right" aria-hidden="true"></i> {{ __('What did you do instead?') }}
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
                @if($hasGoal)
                    <span class="pl-today-menu-cap">{{ __('Category') }}</span>
                    @foreach(['aligned' => 'On track', 'neutral' => 'Neutral', 'leak' => 'Off track'] as $goalKey => $goalLabel)
                        <button type="button" class="{{ ($meta['goal_class'] ?? null) === $goalKey ? 'is-on' : '' }}"
                                data-plt-action="goal-class"
                                data-plt-url="{{ route('plans.daylogs.goal-class', $payload['daylog_id']) }}"
                                data-plt-goal="{{ $goalKey }}">
                            <i class="bi bi-circle-fill" aria-hidden="true"></i> {{ __($goalLabel) }}
                        </button>
                    @endforeach
                @endif
                @include('planner.today._daybar', [
                    'row' => $row, 'kind' => $kind, 'payload' => $payload,
                    'date' => $date, 'formId' => $formId,
                ])
                @endif
            </div>
        </details>
    @endif
</div>
