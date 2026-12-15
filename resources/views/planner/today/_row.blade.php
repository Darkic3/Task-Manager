@php
    $kind = $row['kind'] ?? 'plan';
    $state = $row['state'] ?? 'pending';
    $chips = $row['chips'] ?? [];
    $payload = $row['payload'] ?? [];
    $meta = $row['meta'] ?? [];
    $taskId = $payload['task_id'] ?? null;
    $itemId = $payload['plan_item_id'] ?? null;
    $actions = $row['actions'] ?? [];
    $formId = fn (string $name) => 'plt-'.$name.'-'.preg_replace('/[^a-z0-9]+/i', '-', (string) $row['key']);
    $workoutHref = null;
    if ($kind === 'workout') {
        $sessionId = $payload['session_id'] ?? null;
        $workoutDayId = $payload['workout_day_id'] ?? null;
        $workoutHref = $sessionId
            ? route('workouts.sessions.show', $sessionId)
            : ($workoutDayId ? route('workouts.days.show', $workoutDayId) : null);
    }
    $isDone = $state === 'completed';
    $stateIcon = match (true) {
        $isDone => 'bi-check-circle-fill',
        in_array($state, ['skipped', 'cancelled', 'violated'], true) => 'bi-x-circle-fill',
        in_array($state, ['in_progress', 'partial'], true) => 'bi-play-circle-fill',
        $kind === 'routine' => 'bi-arrow-repeat',
        $kind === 'workout' => 'bi-heart-pulse',
        default => 'bi-circle',
    };
    $openHref = $kind === 'routine'
        ? '#plRoutinesBody'
        : ($taskId ? route('tasks.show', $taskId) : null);
    $canDrag = in_array($kind, ['task', 'plan', 'bundle', 'workout', 'standalone'], true)
        && (!empty($payload['task_id']) || !empty($payload['plan_item_id']));
    $boxMembers = $kind === 'bundle' ? array_values($meta['members'] ?? []) : [];
    $boxTotal = count($boxMembers);
    $boxDone = count(array_filter($boxMembers, fn ($m) => ($m['status'] ?? '') === 'done'));
    $boxPct = $boxTotal > 0 ? (int) round($boxDone / $boxTotal * 100) : 0;
    $boxComplete = $boxTotal > 0 && $boxDone === $boxTotal;
@endphp
<div class="pl-today-row is-{{ $kind }} is-{{ $state }}"
     data-row-key="{{ $row['key'] }}"
     data-row-kind="{{ $kind }}"
     data-time="{{ $row['start'] ?? '' }}"
     data-plt-task="{{ $taskId ?? '' }}"
     data-plt-item="{{ $itemId ?? '' }}"
     data-actions="{{ implode(',', $actions) }}"
     @if($canDrag) draggable="true" @endif>
    <span class="pl-today-rail" aria-hidden="true"></span>
    @if($kind === 'bundle')
        <span class="pl-today-kindmark" aria-hidden="true">📦</span>
    @elseif($kind === 'workout')
        <span class="pl-today-kindmark" aria-hidden="true">🏋️</span>
    @endif
    <span class="pl-today-state" aria-hidden="true"><i class="bi {{ $stateIcon }}"></i></span>
    <div class="pl-today-main">
        <div class="pl-today-title-line">
            <span class="pl-today-title">{{ $row['title'] }}</span>
            @if($kind === 'routine')
                <span class="pl-today-kind-badge is-routine"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>{{ __('Routine') }}</span>
            @endif
            @if($isDone)
                <span class="pl-today-done-badge"><i class="bi bi-check2" aria-hidden="true"></i>{{ __('Done') }}</span>
            @endif
            @if(!empty($row['subtitle']))
                <span class="pl-today-sub">{{ $row['subtitle'] }}</span>
            @endif
            @if($kind === 'bundle' && $boxTotal > 0)
                @php
                    $boxMinutes = array_sum(array_map(fn ($m) => (int) ($m['minutes'] ?? 0), $boxMembers));
                @endphp
                <span class="pl-today-rowsub">{{ app_num($boxTotal) }} {{ __('topics') }}@if($boxMinutes > 0) · {{ app_num($boxMinutes) }} {{ __('min') }}@endif</span>
            @endif
        </div>
        @if($kind === 'bundle' && $boxTotal > 0)
            <div class="pl-today-segbar" aria-hidden="true">
                @foreach($boxMembers as $member)
                    @php $ms = $member['status'] ?? ''; @endphp
                    <i class="{{ $ms === 'done' ? 'is-done' : (in_array($ms, ['partial', 'in_progress'], true) ? 'is-partial' : '') }}"></i>
                @endforeach
            </div>
        @endif
        @if($boxTotal > 0)
            <div class="pl-today-box {{ $boxComplete ? 'is-done' : '' }}">
                <div class="pl-today-box-top">
                    <span class="pl-today-box-icon" aria-hidden="true"><i class="bi bi-collection"></i></span>
                    <span class="pl-today-box-head">
                        <span class="pl-today-box-label">{{ __('Execution box') }}</span>
                        <span class="pl-today-box-sub">{{ app_num($boxDone) }} / {{ app_num($boxTotal) }} {{ __('topics') }}{{ $boxComplete ? ' · '.__('Done') : '' }}</span>
                    </span>
                    <span class="pl-today-box-count">{{ app_num($boxPct) }}%</span>
                </div>
                <div class="pl-today-box-bar" role="progressbar" aria-valuenow="{{ $boxPct }}"
                     aria-valuemin="0" aria-valuemax="100"><i style="width:{{ $boxPct }}%"></i></div>
                <ul class="pl-today-box-list">
                    @foreach($boxMembers as $member)
                        @php
                            $memberDone = ($member['status'] ?? '') === 'done';
                            $memberMeta = [];
                            if (!empty($member['minutes'])) { $memberMeta[] = app_num((int) $member['minutes']).' '.__('min'); }
                            if (!empty($member['quantity'])) { $memberMeta[] = app_num($member['quantity']).(($member['unit'] ?? null) ? ' '.$member['unit'] : ''); }
                        @endphp
                        <li>
                            <button type="button" class="pl-today-box-item {{ $memberDone ? 'is-done' : '' }}"
                                    @if($itemId)
                                        data-plt-action="bundle-member"
                                        data-plt-url="{{ route('plans.bundles.members.update', ['item' => $itemId, 'task' => $member['task_id']]) }}"
                                        data-plt-status="{{ $memberDone ? 'pending' : 'done' }}"
                                    @else
                                        disabled
                                    @endif
                                    title="{{ $memberDone ? __('Mark as not done') : __('Done') }}">
                                <i class="bi {{ $memberDone ? 'bi-check-circle-fill' : 'bi-circle' }}" aria-hidden="true"></i>
                                <span class="pl-today-box-item-title">{{ $member['title'] }}</span>
                                @if($memberMeta)
                                    <span class="pl-today-box-item-meta" dir="ltr">{{ implode(' · ', $memberMeta) }}</span>
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
                @if($itemId && (in_array('bundle_finish', $actions, true) || in_array('bundle_members', $actions, true)))
                    <div class="pl-today-box-foot">
                        @if(in_array('bundle_finish', $actions, true))
                            <button type="button" class="pl-today-box-btn is-primary" data-plt-form-toggle="{{ $formId('bundle') }}">
                                <i class="bi bi-flag" aria-hidden="true"></i>{{ __('Record result') }}
                            </button>
                        @endif
                        @if(in_array('bundle_members', $actions, true))
                            <button type="button" class="pl-today-box-btn" data-plt-form-toggle="{{ $formId('box') }}">
                                <i class="bi bi-pencil" aria-hidden="true"></i>{{ __('Edit box topics') }}
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        @endif
        @if($chips)
            <div class="pl-today-chips">
                @foreach($chips as $chip)
                    <span class="pl-today-chip is-{{ $chip['tone'] ?? 'muted' }}"
                          @if(!empty($chip['numeric'])) dir="ltr" @endif
                          @if(!empty($chip['color'])) style="--chip-c:{{ $chip['color'] }}" @endif>
                        @if(!empty($chip['icon']))<i class="bi {{ $chip['icon'] }}" aria-hidden="true"></i>@endif
                        {{ $chip['text'] }}
                    </span>
                @endforeach
            </div>
        @endif
    </div>
    <div class="pl-today-actions">
        @include('planner.today._actions', [
            'row' => $row, 'kind' => $kind, 'actions' => $actions,
            'payload' => $payload, 'meta' => $meta, 'zones' => $zones ?? [],
            'date' => $date, 'formId' => $formId, 'workoutHref' => $workoutHref,
        ])
    </div>
    @if($openHref)
        <a class="pl-today-open" href="{{ $openHref }}" aria-label="{{ __('Open') }}"><i class="bi bi-arrow-up-right"></i></a>
    @endif
    @php
        $dayPlanActs = [];
        if ($taskId && $kind === 'task') {
            $dayPlanActs[] = ['act' => 'task-postpone', 'mode' => 'clear', 'url' => route('planner.tasks.postpone', $taskId), 'icon' => 'bi-box-arrow-up', 'label' => __('Remove from today')];
            $dayPlanActs[] = ['act' => 'task-fail', 'url' => route('planner.tasks.fail', $taskId), 'icon' => 'bi-x-octagon', 'label' => __('Not done'), 'danger' => true];
            $dayPlanActs[] = ['act' => 'task-postpone', 'mode' => 'tomorrow', 'url' => route('planner.tasks.postpone', $taskId), 'icon' => 'bi-arrow-right', 'label' => __('Tomorrow')];
            $dayPlanActs[] = ['act' => 'task-destroy', 'url' => route('tasks.destroy', $taskId), 'icon' => 'bi-trash3', 'label' => __('Delete task'), 'danger' => true, 'title' => $row['title']];
        } elseif ($itemId && in_array($kind, ['plan', 'bundle', 'standalone'], true)) {
            $dayPlanActs[] = ['act' => 'plan-remove', 'url' => route('plans.items.destroy', $itemId), 'icon' => 'bi-box-arrow-up', 'label' => __('Remove from today')];
            $dayPlanActs[] = ['act' => 'plan-cancel', 'url' => route('plans.items.cancel', $itemId), 'icon' => 'bi-x-octagon', 'label' => __('Not done'), 'danger' => true];
            $dayPlanActs[] = ['act' => 'plan-carry', 'url' => route('plans.items.carry', $itemId), 'icon' => 'bi-arrow-right', 'label' => __('Tomorrow')];
        }
    @endphp
    @if($dayPlanActs)
        <div class="pl-today-daybar" role="group" aria-label="{{ __('Day plan') }}">
            <span class="pl-today-daybar-label"><i class="bi bi-calendar3" aria-hidden="true"></i>{{ __('Day plan') }}</span>
            @foreach($dayPlanActs as $planAct)
                <button type="button" class="pl-today-daybar-btn {{ !empty($planAct['danger']) ? 'is-danger' : '' }}"
                        data-plt-action="{{ $planAct['act'] }}"
                        data-plt-url="{{ $planAct['url'] }}"
                        @if(!empty($planAct['mode'])) data-plt-mode="{{ $planAct['mode'] }}" @endif
                        @if(!empty($planAct['title'])) data-plt-title="{{ $planAct['title'] }}" @endif
                        title="{{ $planAct['label'] }}">
                    <i class="bi {{ $planAct['icon'] }}" aria-hidden="true"></i>{{ $planAct['label'] }}
                </button>
            @endforeach
        </div>
    @endif
    <div class="pl-today-forms">
        @include('planner.today._forms', [
            'row' => $row, 'actions' => $actions, 'payload' => $payload,
            'meta' => $meta, 'date' => $date, 'formId' => $formId,
        ])
    </div>
</div>
