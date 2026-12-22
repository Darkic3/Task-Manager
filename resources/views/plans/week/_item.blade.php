{{-- Single allocated activity card. Used by the week board and re-rendered in JSON responses. --}}
@php
    $isBundle = (bool) ($item->is_bundle ?? false);
    $bMembers = $isBundle ? ($item->relationLoaded('members') ? $item->members : $item->members()->with('task:id,title')->get()) : collect();
    $bDone = $bMembers->where('status', 'done')->count();
    $bTotal = $bMembers->count();
    $displayTitle = $isBundle ? ($item->title ?? __('Study bundle')) : ($item->task?->title ?? $item->title);
    $execKey = $isBundle ? $item->executionState()['key'] : null;
    $isDone = $isBundle ? ($execKey === 'completed') : (($item->task?->status ?? null) === 'completed'
        || (! $item->task_id && ($item->executionState()['key'] ?? null) === 'completed'));
    // Workout blocks have no task: their state comes from the session of the
    // same day (map provided by the board; absent in JSON re-renders).
    $ws = null;
    if (!empty($item->workout_day_id) && isset($workoutSessions)) {
        $ws = $workoutSessions->get($item->workout_day_id.'@'.$item->date->toDateString());
        if ($ws && $ws->status === 'completed') {
            $isDone = true;
        }
    }
    $isCancelled = ($item->decision_status ?? null) === \App\Models\PlanItem::DECISION_CANCELLED;
    $isWorkout = !empty($item->workout_day_id);
    $wsId = ($ws && isset($ws->id)) ? $ws->id : null;
@endphp
<div class="pw-item{{ $isDone ? ' is-done' : '' }}"
     draggable="true"
     data-item
     data-id="{{ $item->id }}"
     data-date="{{ $item->date->toDateString() }}"
     data-period="{{ $item->period ?? '' }}"
     data-start-time="{{ $item->start_time ? substr((string) $item->start_time, 0, 5) : '' }}"
     data-end-time="{{ $item->end_time ? substr((string) $item->end_time, 0, 5) : '' }}"
     data-task-id="{{ $item->task_id ?? '' }}"
     data-zone-id="{{ $item->day_zone_id ?? '' }}"
     data-title="{{ $item->title ?? '' }}"
     data-expected-minutes="{{ $item->expected_minutes ?? '' }}"
     data-expected-quantity="{{ $item->expected_quantity !== null ? rtrim(rtrim(number_format((float) $item->expected_quantity, 2, '.', ''), '0'), '.') : '' }}"
     data-quantity-unit="{{ $item->quantity_unit ?? '' }}"
     data-bundle="{{ $isBundle ? '1' : '0' }}>
    <span class="pw-grip" title="{{ __('Drag to move') }}"><i class="bi bi-grip-vertical"></i></span>
    <div class="pw-item-main">
        <p class="pw-item-title">{{ $displayTitle }}</p>
        @if($isBundle)
            <p style="margin:0 0 4px;font-size:11px;color:#64748b;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ app_num($bTotal) }} {{ __('topics') }}@if($item->expected_quantity !== null) · {{ app_num(rtrim(rtrim(number_format((float) $item->expected_quantity, 1, '.', ''), '0'), '.')) }} {{ $item->quantity_unit ?? '' }}@endif @if($item->expected_minutes) · {{ app_num($item->expected_minutes) }}{{ __('min') }}@endif</p>
            <div style="display:flex;gap:2px;margin:0 0 4px;" aria-hidden="true">
                @foreach($bMembers as $bm)
                    <span style="flex:1;height:5px;border-radius:3px;{{ ($bm->status ?? null) === 'done' ? 'background:#059669;' : 'background:#fff;border:1px solid #cbd5e1;' }}"></span>
                @endforeach
            </div>
            <p style="margin:0 0 4px;font-size:11px;font-weight:800;color:#065f46;font-variant-numeric:tabular-nums;">{{ app_num($bDone) }}/{{ app_num($bTotal) }}</p>
            <details style="margin:0 0 4px;">
                <summary style="font-size:11.5px;font-weight:800;color:#047857;cursor:pointer;min-height:44px;display:inline-flex;align-items:center;">{{ __('Members') }}</summary>
                <div style="display:flex;flex-direction:column;gap:4px;margin-top:4px;">
                    @foreach($bMembers as $bm)
                        <div style="display:flex;align-items:center;gap:6px;font-size:12px;color:#334155;">
                            <button type="button" data-bundle-check data-task="{{ $bm->task_id }}" data-checked="{{ ($bm->status ?? null) === 'done' ? '1' : '0' }}" aria-label="{{ __('Toggle member') }}" style="width:44px;height:44px;border:1px solid #e2e8f0;background:#fff;border-radius:8px;cursor:pointer;flex-shrink:0;">{{ ($bm->status ?? null) === 'done' ? '☑' : '☐' }}</button>
                            <span style="flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $bm->task?->title ?? ('#'.$bm->task_id) }}</span>
                            @if($bm->planned_quantity !== null)<span style="color:#94a3b8;font-variant-numeric:tabular-nums;">{{ app_num(rtrim(rtrim(number_format((float) $bm->planned_quantity, 1, '.', ''), '0'), '.')) }} {{ $bm->quantity_unit ?? '' }}</span>@endif
                            <a href="{{ route('tasks.show', $bm->task_id) }}" style="color:#059669;font-size:11px;" aria-label="{{ __('Open task') }}">↗</a>
                        </div>
                    @endforeach
                </div>
            </details>
        @endif
        <div class="pw-item-meta">
            @if($isBundle)
                <span class="pw-chip" style="background:#ede9fe;color:#5b21b6;"><i class="bi bi-collection"></i> {{ __('Bundle') }}</span>
            @elseif($item->task?->project)
                <span class="pw-chip project"><i class="bi bi-folder"></i> {{ $item->task->project->name }}</span>
            @elseif($item->task_id)
                <span class="pw-chip task"><i class="bi bi-check2-square"></i> {{ __('Task') }}</span>
            @elseif($isWorkout)
                <span class="pw-chip" style="background:#ede9fe;color:#5b21b6;"><i class="bi bi-lightning-charge"></i> {{ __('Workout') }}</span>
            @else
                <span class="pw-chip standalone"><i class="bi bi-sticky"></i> {{ __('Personal') }}</span>
            @endif
            @if($item->zone)
                <span class="pw-chip" style="background:#e0f2fe;color:#075985;"><i class="bi bi-broadcast-pin"></i> {{ $item->zone->name }}</span>
            @endif
            @if($item->start_time && $item->end_time)
                <span class="pw-chip"><i class="bi bi-clock"></i> {{ substr((string) $item->start_time, 0, 5) }}–{{ substr((string) $item->end_time, 0, 5) }}</span>
            @elseif($item->start_time)
                <span class="pw-chip"><i class="bi bi-clock"></i> {{ substr((string) $item->start_time, 0, 5) }}</span>
            @endif
            @if($item->expected_minutes)
                <span class="pw-chip"><i class="bi bi-stopwatch"></i> {{ app_num($item->expected_minutes) }}{{ __('min') }}</span>
            @endif
            @if($item->expected_quantity !== null)
                <span class="pw-chip"><i class="bi bi-layers"></i> {{ app_num(rtrim(rtrim(number_format((float) $item->expected_quantity, 2, '.', ''), '0'), '.')) }} {{ $item->quantity_unit ?? '' }}</span>
            @endif
            @if($isDone)
                <span class="pw-chip done"><i class="bi bi-check2-circle"></i> {{ __('Done') }}</span>
            @endif
            @php
                $psItem = isset($planStats) ? ($planStats[$item->task_id] ?? null) : null;
                $partInfo = null;
                if ($psItem && !empty($psItem['parts'])) {
                    foreach ($psItem['parts'] as $pt) {
                        if ((int) $pt['plan_item_id'] === (int) $item->id) { $partInfo = $pt; break; }
                    }
                }
            @endphp
            @if($partInfo)
                <span class="pw-chip" style="background:#f5f3ff;color:#6d28d9;">{{ __('Part :pos of :total', ['pos' => $partInfo['position'], 'total' => $partInfo['total']]) }}@if($partInfo['percent'] !== null) · {{ $partInfo['percent'] }}%@endif</span>
            @endif
            @if($isBundle)
                @php
                    $bDenom = isset($goalShares) ? (float) ($goalShares['denoms']['minutes'] ?? 0) : 0;
                    $bPct = ($bDenom > 0 && $item->expected_minutes) ? round((float) $item->expected_minutes / $bDenom * 100, 1) : null;
                    $bTot = isset($goalShares) ? (float) ($goalShares['overall_total'] ?? 0) : 0;
                    $bWsum = 0.0;
                    foreach (($goalShares['weights'] ?? []) as $wtid => $w) {
                        if ($bMembers->contains(fn ($m) => (int) $m->task_id === (int) $wtid)) $bWsum += (float) $w;
                    }
                    $bTotPct = $bTot > 0 && $bWsum > 0 ? round($bWsum / $bTot * 100, 1) : null;
                    $bBold = $bTotal > 0 && $bDone === $bTotal;
                @endphp
                @if($bPct !== null)
                    <span class="pw-chip" data-share-week style="{{ $bBold ? 'font-weight:800;border-color:#059669;color:#047857;' : '' }}">{{ __(':n٪ از هدف هفته', ['n' => app_num(rtrim(rtrim(number_format($bPct, 1, '.', ''), '0'), '.'))]) }}</span>
                @endif
                @if($bTotPct !== null)
                    <span class="pw-chip" data-share-total style="{{ $bBold ? 'font-weight:800;border-color:#059669;color:#047857;' : '' }}">{{ __(':n٪ از کل هدف', ['n' => app_num(rtrim(rtrim(number_format($bTotPct, 1, '.', ''), '0'), '.'))]) }}</span>
                @endif
            @else
                @include('plans._share-chips', ['item' => $item])
            @endif
            @if($item->workout_day_id && $ws && $ws->status === 'in_progress')
                <span class="pw-chip task">● {{ __('In progress') }}</span>
            @endif
            @if($isCancelled)
                <span class="pw-chip" style="background:#f1f5f9;color:#64748b;">{{ __('Skipped') }}</span>
            @endif
        </div>
    </div>
    <div class="pw-item-actions">
        @if($isBundle)
            @php $bUnrecorded = isset($unrecordedBundles) && isset($unrecordedBundles[(int) $item->id]); @endphp
            @if($bUnrecorded)
                <span class="pw-chip" style="background:#f8fafc;border:1px dashed #cbd5e1;color:#475569;">{{ __('Result not recorded') }}</span>
            @endif
            @if($bUnrecorded)
                <button type="button" class="pw-mini-btn pw-primary-act" data-bundle-finish="{{ $item->id }}" title="{{ __('Record result') }}" aria-label="{{ __('Record result') }}" style="border-color:#059669;color:#059669;width:auto;padding:0 10px;min-height:44px;font-size:12px;font-weight:800;">{{ __('Record') }}</button>
            @else
                <button type="button" class="pw-mini-btn pw-primary-act" data-bundle-timer="{{ $item->id }}" title="{{ __('Start') }}" aria-label="{{ __('Start') }}" style="border-color:#059669;color:#059669;"><i class="bi bi-play-fill" aria-hidden="true"></i></button>
            @endif
            <details class="pw-item-menu">
                <summary class="pw-mini-btn" aria-label="{{ __('More actions') }}"><i class="bi bi-three-dots" aria-hidden="true"></i></summary>
                <div class="pw-item-menu-list" role="menu">
                    <button type="button" data-action="history" role="menuitem"><i class="bi bi-clock-history" aria-hidden="true"></i> {{ __('History') }}</button>
                    <button type="button" data-action="rename" role="menuitem"><i class="bi bi-input-cursor-text" aria-hidden="true"></i> {{ __('Rename bundle') }}</button>
                    <button type="button" data-action="edit" data-bundle="1" role="menuitem"><i class="bi bi-pencil" aria-hidden="true"></i> {{ __('Edit bundle') }}</button>
                    <button type="button" class="danger" data-action="delete" role="menuitem"><i class="bi bi-trash" aria-hidden="true"></i> {{ __('Delete') }}</button>
                </div>
            </details>
        @elseif($isWorkout)
            {{-- Workout-specific actions: view program / start-continue / skip.
                 History + generic edit/delete are hidden here on purpose:
                 time changes happen via drag & drop, cancelling via skip. --}}
            <a class="pw-mini-btn" style="text-decoration:none;"
               href="{{ route('workouts.days.show', $item->workout_day_id) }}"
               title="{{ __('View workout program') }}" aria-label="{{ __('View workout program') }}">
                <i class="bi bi-eye" aria-hidden="true"></i>
            </a>
            @if($ws && ($ws->status ?? null) === 'in_progress' && $wsId)
                <a class="pw-mini-btn" style="text-decoration:none;border-color:#059669;color:#059669;"
                   href="{{ route('workouts.sessions.show', $wsId) }}"
                   title="{{ __('Continue workout') }}" aria-label="{{ __('Continue workout') }}">
                    <i class="bi bi-play-fill" aria-hidden="true"></i>
                </a>
            @elseif($ws && ($ws->status ?? null) === 'completed' && $wsId)
                <a class="pw-mini-btn" style="text-decoration:none;"
                   href="{{ route('workouts.sessions.show', $wsId) }}"
                   title="{{ __('View workout result') }}" aria-label="{{ __('View workout result') }}">
                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                </a>
            @elseif(!$isCancelled && !$isDone)
                <form method="POST" action="{{ route('workouts.sessions.start', $item->workout_day_id) }}" style="margin:0;">
                    @csrf
                    <input type="hidden" name="date" value="{{ $item->date->toDateString() }}">
                    <button type="submit" class="pw-mini-btn" style="border-color:#059669;color:#059669;"
                            title="{{ __('Start workout') }}" aria-label="{{ __('Start workout') }}">
                        <i class="bi bi-play-fill" aria-hidden="true"></i>
                    </button>
                </form>
            @endif
            @if(!$isCancelled && !$isDone)
                <button type="button" class="pw-mini-btn danger" data-action="workout-skip"
                        title="{{ __('Mark as not done') }}" aria-label="{{ __('Mark as not done') }}">
                    <i class="bi bi-x-circle" aria-hidden="true"></i>
                </button>
            @endif
        @else
            @if($isDone)
                <span class="pw-mini-btn pw-primary-act is-done" aria-label="{{ __('Done') }}" title="{{ __('Done') }}"><i class="bi bi-check-lg" aria-hidden="true"></i></span>
            @elseif($item->task_id)
                <button type="button" class="pw-mini-btn pw-primary-act" data-action="timer" data-url="{{ route('plans.items.timer', $item) }}" title="{{ __('Start timer') }}" aria-label="{{ __('Start timer') }}" style="border-color:#059669;color:#059669;"><i class="bi bi-play-fill" aria-hidden="true"></i></button>
            @else
                <button type="button" class="pw-mini-btn pw-primary-act" data-action="complete" title="{{ __('Mark done') }}" aria-label="{{ __('Mark done') }}" style="border-color:#059669;color:#059669;"><i class="bi bi-check-lg" aria-hidden="true"></i></button>
            @endif
            <details class="pw-item-menu">
                <summary class="pw-mini-btn" aria-label="{{ __('More actions') }}"><i class="bi bi-three-dots" aria-hidden="true"></i></summary>
                <div class="pw-item-menu-list" role="menu">
                    <button type="button" data-action="history" role="menuitem"><i class="bi bi-clock-history" aria-hidden="true"></i> {{ __('History') }}</button>
                    <button type="button" data-action="edit" role="menuitem"><i class="bi bi-pencil" aria-hidden="true"></i> {{ __('Edit') }}</button>
                    <button type="button" class="danger" data-action="delete" role="menuitem"><i class="bi bi-trash" aria-hidden="true"></i> {{ __('Delete') }}</button>
                </div>
            </details>
        @endif
    </div>
</div>
