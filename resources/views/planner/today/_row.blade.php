@php
    $kind = $row['kind'] ?? 'plan';
    $state = $row['state'] ?? 'pending';
    $chips = $row['chips'] ?? [];
    $payload = $row['payload'] ?? [];
    $meta = $row['meta'] ?? [];
    $taskId = $payload['task_id'] ?? null;
    $itemId = $payload['plan_item_id'] ?? null;
    $projectName = $meta['project_name'] ?? null;
    $projectColor = $meta['project_color'] ?? null;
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
@php
    $routineModel = $kind === 'routine'
        ? app(\App\Services\Plan\TodayRoutineStore::class)->get((int) ($payload['routine_id'] ?? 0))
        : null;
@endphp
@if($routineModel)
    <div class="pl-today-row is-routine is-routine-card is-{{ $state }} {{ $isSettled ? 'is-settled' : '' }}"
         data-row-key="{{ $row['key'] }}"
         data-row-kind="{{ $kind }}"
         data-time="{{ $row['start'] ?? '' }}"
         data-end="{{ $row['end'] ?? '' }}"
         data-plt-task=""
         data-plt-item=""
         data-actions="{{ implode(',', $actions) }}">
        @include('planner._routine-row', ['routine' => $routineModel, 'routineDate' => \Carbon\Carbon::parse($date), 'count' => true])
    </div>
@else
<div class="pl-today-row is-{{ $kind }} is-{{ $state }} {{ $isSettled ? 'is-settled' : '' }} {{ $projectColor ? 'has-project' : '' }}"
     data-row-key="{{ $row['key'] }}"
     data-row-kind="{{ $kind }}"
     data-time="{{ $row['start'] ?? '' }}"
     data-end="{{ $row['end'] ?? '' }}"
     data-plt-task="{{ $taskId ?? '' }}"
     data-plt-item="{{ $itemId ?? '' }}"
     data-actions="{{ implode(',', $actions) }}"
     @if($projectColor) style="--pj-c: {{ $projectColor }}" @endif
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
        @php
            $session = $meta['session'] ?? [];
            $closed = !empty($session['closed_at']);
            $sessionMinutes = (int) ($session['actual_minutes'] ?? 0);
            $sessionPages = (float) ($session['pages'] ?? 0);
            $sessionNote = trim((string) ($session['note'] ?? ''));
        @endphp
        <details class="pl-today-bundle {{ $boxComplete ? 'is-complete' : '' }}" name="plt-row-open">
            <summary class="pl-today-bundle-sum">
                <span class="pl-today-kindmark" aria-hidden="true">📦</span>
                <span class="pl-today-bundle-main">
                    <span class="pl-today-bundle-title" title="{{ $row['title'] }}">{{ $row['title'] }}</span>
                    <span class="pl-today-bundle-meta">
                        <b dir="ltr">{{ app_num($boxDone) }}/{{ app_num($boxTotal) }}</b>
                        <span aria-hidden="true">·</span>
                        <b dir="ltr">{{ app_num($hm($boxMinutes)) }}</b>
                        @if($sessionPages > 0)
                            <span aria-hidden="true">·</span>
                            <b dir="ltr">{{ app_num($sessionPages) }} {{ __('pages') }}</b>
                        @endif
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
                @if($sessionMinutes > 0 || $sessionPages > 0 || $sessionNote !== '')
                    <div class="pl-today-bundle-session">
                        @if($sessionMinutes > 0)
                            <span><i class="bi bi-clock" aria-hidden="true"></i>{{ app_num($sessionMinutes) }} {{ __('min') }}</span>
                        @endif
                        @if($sessionPages > 0)
                            <span><i class="bi bi-journal-text" aria-hidden="true"></i>{{ app_num($sessionPages) }} {{ __('pages') }}</span>
                        @endif
                        @if($sessionNote !== '')
                            <p>{{ \Illuminate\Support\Str::limit($sessionNote, 120) }}</p>
                        @endif
                    </div>
                @endif
                @if($boxTotal)
                    <ul class="pl-today-member-list">
                        @foreach($boxMembers as $member)
                            @php
                                $memberDone = in_array(($member['status'] ?? ''), ['done', 'completed'], true);
                                $memberPartial = in_array(($member['status'] ?? ''), ['partial', 'in_progress'], true);
                                $memberMeta = [];
                                if (($member['done_quantity'] ?? null) !== null) {
                                    $memberMeta[] = app_num($member['done_quantity']);
                                }
                                if (!empty($member['quantity'])) {
                                    $memberMeta[] = '/ ' . app_num($member['quantity']) . (($member['unit'] ?? null) ? ' ' . $member['unit'] : '');
                                } elseif (!empty($member['minutes'])) {
                                    $memberMeta[] = app_num((int) $member['minutes']) . ' ' . __('min');
                                }
                            @endphp
                            <li>
                                @if($itemId && ! $closed)
                                    <button type="button" class="pl-today-member {{ $memberDone ? 'is-done' : '' }}"
                                            data-plt-action="bundle-member"
                                            data-plt-url="{{ route('plans.bundles.members.update', ['item' => $itemId, 'task' => $member['task_id']]) }}"
                                            data-plt-status="{{ $memberDone ? 'pending' : 'done' }}"
                                            title="{{ $memberDone ? __('Mark as not done') : __('Done') }}">
                                        <span class="pl-today-member-tick" aria-hidden="true"><i class="bi {{ $memberDone ? 'bi-check-lg' : ($memberPartial ? 'bi-dash-lg' : 'bi-circle') }}"></i></span>
                                        <span class="pl-today-member-title">{{ $member['title'] }}</span>
                                        @if($memberMeta)
                                            <span class="pl-today-member-val" dir="ltr">{{ implode(' ', $memberMeta) }}</span>
                                        @endif
                                    </button>
                                @else
                                    <div class="pl-today-member is-readonly {{ $memberDone ? 'is-done' : '' }}">
                                        <span class="pl-today-member-tick" aria-hidden="true"><i class="bi {{ $memberDone ? 'bi-check-lg' : ($memberPartial ? 'bi-dash-lg' : 'bi-circle') }}"></i></span>
                                        <span class="pl-today-member-title">{{ $member['title'] }}</span>
                                        @if($memberMeta)
                                            <span class="pl-today-member-val" dir="ltr">{{ implode(' ', $memberMeta) }}</span>
                                        @endif
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if($itemId)
                    <div class="pl-today-bundle-foot">
                        <button type="button" class="pl-today-bundle-btn is-primary" data-bundle-finish="{{ $itemId }}">
                            <i class="bi {{ $closed ? 'bi-pencil' : 'bi-flag' }}" aria-hidden="true"></i>{{ $closed ? __('Details') : __('Record result') }}
                        </button>
                    </div>
                @endif
            </div>
        </details>
    @else
        <div class="pl-today-main">
            <div class="pl-today-title-line">
                <span class="pl-today-title" title="{{ $row['title'] }}">{{ $row['title'] }}</span>
            </div>
            @if(!empty($row['subtitle']) || $shownChips)
                <div class="pl-today-subline">
                    @if($projectName && $projectColor && $kind !== 'bundle')
                        <span class="pl-today-proj"><i class="bi bi-folder2-open" aria-hidden="true"></i>{{ $projectName }}</span>
                    @elseif(!empty($row['subtitle']))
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
            'meta' => $meta, 'zones' => $zones ?? [], 'date' => $date, 'formId' => $formId,
        ])
        @if($kind === 'routine')
            @include('planner.today._routine-panel', [
                'row' => $row, 'kind' => $kind, 'actions' => $actions, 'payload' => $payload,
                'meta' => $meta, 'zones' => $zones ?? [], 'date' => $date, 'formId' => $formId,
            ])
        @endif
    </div>
</div>
@endif
