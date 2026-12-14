@php
    $kind = $row['kind'] ?? 'plan';
    $state = $row['state'] ?? 'pending';
    $chips = $row['chips'] ?? [];
    $payload = $row['payload'] ?? [];
    $meta = $row['meta'] ?? [];
    $taskId = $payload['task_id'] ?? null;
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
    $stateIcon = match (true) {
        $state === 'completed' => 'bi-check-lg',
        in_array($state, ['skipped', 'cancelled', 'violated'], true) => 'bi-x-lg',
        in_array($state, ['in_progress', 'partial'], true) => 'bi-play-fill',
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
@endphp
<div class="pl-today-row is-{{ $kind }} is-{{ $state }}"
     data-row-key="{{ $row['key'] }}"
     data-row-kind="{{ $kind }}"
     data-plt-task="{{ $payload['task_id'] ?? '' }}"
     data-plt-item="{{ $payload['plan_item_id'] ?? '' }}"
     data-actions="{{ implode(',', $actions) }}"
     @if($canDrag) draggable="true" @endif>
    <span class="pl-today-rail" aria-hidden="true"></span>
    <span class="pl-today-state" aria-hidden="true"><i class="bi {{ $stateIcon }}"></i></span>
    <div class="pl-today-main">
        <div class="pl-today-title-line">
            <span class="pl-today-title">{{ $row['title'] }}</span>
            @if(!empty($row['subtitle']))
                <span class="pl-today-sub">{{ $row['subtitle'] }}</span>
            @endif
        </div>
        @if($boxTotal > 0)
            <div class="pl-today-box">
                <div class="pl-today-box-top">
                    <span class="pl-today-box-label">{{ __('Execution box') }}</span>
                    <span class="pl-today-box-count">{{ app_num($boxDone) }}/{{ app_num($boxTotal) }}</span>
                </div>
                <div class="pl-today-box-bar" role="progressbar" aria-valuenow="{{ $boxPct }}"
                     aria-valuemin="0" aria-valuemax="100"><i style="width:{{ $boxPct }}%"></i></div>
                <ul class="pl-today-box-list">
                    @foreach(array_slice($boxMembers, 0, 6) as $member)
                        @php $memberDone = ($member['status'] ?? '') === 'done'; @endphp
                        <li class="{{ $memberDone ? 'is-done' : '' }}">
                            <i class="bi {{ $memberDone ? 'bi-check-circle-fill' : 'bi-circle' }}" aria-hidden="true"></i>
                            <span>{{ $member['title'] }}</span>
                        </li>
                    @endforeach
                    @if($boxTotal > 6)
                        <li class="pl-today-box-more">+{{ app_num($boxTotal - 6) }}</li>
                    @endif
                </ul>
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
    <div class="pl-today-forms">
        @include('planner.today._forms', [
            'row' => $row, 'actions' => $actions, 'payload' => $payload,
            'meta' => $meta, 'date' => $date, 'formId' => $formId,
        ])
    </div>
</div>
