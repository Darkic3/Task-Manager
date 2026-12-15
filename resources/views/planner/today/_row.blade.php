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
    $hasTick = in_array('toggle', $actions, true) || in_array('complete', $actions, true);
    $isSettled = in_array($state, ['completed', 'skipped', 'cancelled'], true);
    $stateIcon = match (true) {
        $isDone => 'bi-check-lg',
        in_array($state, ['skipped', 'cancelled', 'violated'], true) => 'bi-x-lg',
        in_array($state, ['in_progress', 'partial'], true) => 'bi-play-fill',
        default => 'bi-circle',
    };
    $openHref = $kind === 'routine'
        ? null
        : ($taskId ? route('tasks.show', $taskId) : null);
    $canDrag = in_array($kind, ['task', 'plan', 'bundle', 'workout', 'standalone'], true)
        && (!empty($payload['task_id']) || !empty($payload['plan_item_id']));
    $boxMembers = $kind === 'bundle' ? array_values($meta['members'] ?? []) : [];
    $boxTotal = count($boxMembers);
    $boxDone = count(array_filter($boxMembers, fn ($m) => in_array(($m['status'] ?? ''), ['done', 'completed'], true)));
    $boxMinutes = array_sum(array_map(fn ($m) => (int) ($m['minutes'] ?? 0), $boxMembers));
    $boxComplete = $boxTotal > 0 && $boxDone === $boxTotal;
    $hm = fn (int $m) => sprintf('%d:%02d', intdiv($m, 60), $m % 60);

    /* The row line shows at most two quiet chips: no clock (the rail owns it),
       no streak flame below three. */
    $shownChips = [];
    foreach ($chips as $chip) {
        if (($chip['tone'] ?? '') === 'time') {
            continue;
        }
        if (($chip['tone'] ?? '') === 'streak' && (int) ($meta['streak'] ?? 0) < 3) {
            continue;
        }
        $shownChips[] = $chip;
        if (count($shownChips) >= 2) {
            break;
        }
    }
@endphp
<div class="pl-today-row is-{{ $kind }} is-{{ $state }} {{ $isSettled ? 'is-settled' : '' }}"
     data-row-key="{{ $row['key'] }}"
     data-row-kind="{{ $kind }}"
     data-time="{{ $row['start'] ?? '' }}"
     data-plt-task="{{ $taskId ?? '' }}"
     data-plt-item="{{ $itemId ?? '' }}"
     data-actions="{{ implode(',', $actions) }}"
     @if($canDrag) draggable="true" @endif>
    @if(!empty($row['start']))
        <span class="pl-today-clock" aria-hidden="true">{{ app_num($row['start']) }}</span>
    @endif
    @if(! $hasTick && $kind !== 'bundle')
        <span class="pl-today-lead is-{{ $kind }}" aria-hidden="true">
            @if($kind === 'workout')
                🏋️
            @elseif(in_array($kind, ['time', 'daylog'], true))
                <i class="pl-today-lead-dash"></i>
            @elseif($isSettled)
                <i class="bi bi-check-lg"></i>
            @else
                <i class="bi bi-circle"></i>
            @endif
        </span>
    @endif
    @if($kind === 'bundle')
        <details class="pl-today-bundle {{ $boxComplete ? 'is-complete' : '' }}" name="plt-row-open">
            <summary class="pl-today-bundle-sum">
                <span class="pl-today-kindmark" aria-hidden="true">📦</span>
                <span class="pl-today-bundle-main">
                    <span class="pl-today-bundle-title">{{ $row['title'] }}</span>
                    <span class="pl-today-bundle-meta">
                        <b dir="ltr">{{ app_num($boxDone) }}/{{ app_num($boxTotal) }}</b>
                        <span aria-hidden="true">·</span>
                        <b dir="ltr">{{ app_num($hm($boxMinutes)) }}</b>
                    </span>
                </span>
                @if($boxTotal)
                    <span class="pl-today-bundle-steps" aria-hidden="true">
                        @foreach($boxMembers as $member)
                            @php $ms = $member['status'] ?? ''; @endphp
                            <i class="{{ in_array($ms, ['done', 'completed'], true) ? 'is-done' : (in_array($ms, ['partial', 'in_progress'], true) ? 'is-partial' : '') }}"></i>
                        @endforeach
                    </span>
                @endif
                <i class="bi bi-chevron-down pl-today-bundle-chev" aria-hidden="true"></i>
            </summary>
            <div class="pl-today-bundle-body">
                @if($boxTotal)
                    <ul class="pl-today-member-list">
                        @foreach($boxMembers as $member)
                            @php
                                $memberDone = in_array(($member['status'] ?? ''), ['done', 'completed'], true);
                                $memberMeta = [];
                                if (!empty($member['minutes'])) { $memberMeta[] = app_num((int) $member['minutes']).' '.__('min'); }
                                if (!empty($member['quantity'])) { $memberMeta[] = app_num($member['quantity']).(($member['unit'] ?? null) ? ' '.$member['unit'] : ''); }
                            @endphp
                            <li>
                                <button type="button" class="pl-today-member {{ $memberDone ? 'is-done' : '' }}"
                                        @if($itemId)
                                            data-plt-action="bundle-member"
                                            data-plt-url="{{ route('plans.bundles.members.update', ['item' => $itemId, 'task' => $member['task_id']]) }}"
                                            data-plt-status="{{ $memberDone ? 'pending' : 'done' }}"
                                        @else
                                            disabled
                                        @endif
                                        title="{{ $memberDone ? __('Mark as not done') : __('Done') }}">
                                    <span class="pl-today-member-tick" aria-hidden="true"><i class="bi {{ $memberDone ? 'bi-check-lg' : 'bi-circle' }}"></i></span>
                                    <span class="pl-today-member-title">{{ $member['title'] }}</span>
                                    @if($memberMeta)
                                        <span class="pl-today-member-val" dir="ltr">{{ implode(' · ', $memberMeta) }}</span>
                                    @endif
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if($itemId && (in_array('bundle_finish', $actions, true) || in_array('bundle_members', $actions, true)))
                    <div class="pl-today-bundle-foot">
                        @if(in_array('bundle_finish', $actions, true))
                            <button type="button" class="pl-today-bundle-btn is-primary" data-plt-form-toggle="{{ $formId('bundle') }}">
                                <i class="bi bi-flag" aria-hidden="true"></i>{{ __('Record result') }}
                            </button>
                        @endif
                        @if(in_array('bundle_members', $actions, true))
                            <button type="button" class="pl-today-bundle-btn" data-plt-form-toggle="{{ $formId('box') }}">
                                <i class="bi bi-pencil" aria-hidden="true"></i>{{ __('Edit box topics') }}
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        </details>
    @else
        <div class="pl-today-main">
            <div class="pl-today-title-line">
                <span class="pl-today-title">{{ $row['title'] }}</span>
            </div>
            @if(!empty($row['subtitle']) || $shownChips)
                <div class="pl-today-subline">
                    @if(!empty($row['subtitle']))
                        <span class="pl-today-sub">{{ $row['subtitle'] }}</span>
                    @endif
                    @if($shownChips)
                        <span class="pl-today-chips">
                            @foreach($shownChips as $chip)
                                <span class="pl-today-chip is-{{ $chip['tone'] ?? 'muted' }}"
                                      @if(!empty($chip['numeric'])) dir="ltr" @endif>
                                    @if(!empty($chip['icon']))<i class="bi {{ $chip['icon'] }}" aria-hidden="true"></i>@endif
                                    {{ $chip['text'] }}
                                </span>
                            @endforeach
                        </span>
                    @endif
                </div>
            @endif
        </div>
    @endif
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
    <div class="pl-today-forms">
        @include('planner.today._forms', [
            'row' => $row, 'actions' => $actions, 'payload' => $payload,
            'meta' => $meta, 'date' => $date, 'formId' => $formId,
        ])
        @if($kind === 'routine')
            @include('planner.today._routine-panel', [
                'row' => $row, 'kind' => $kind, 'actions' => $actions, 'payload' => $payload,
                'meta' => $meta, 'zones' => $zones ?? [], 'date' => $date, 'formId' => $formId,
            ])
        @endif
    </div>
</div>
