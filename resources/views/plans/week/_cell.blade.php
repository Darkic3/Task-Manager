@php
$rows = $bucket ? collect($bucket['rows']) : collect();
$planRows = $rows->where('source', 'plan')->values();
$n = $rows->count();
$planned = (int) $rows->sum('planned_minutes');
$actual = (int) $rows->sum('actual_minutes');
$unplanned = (int) $rows->where('origin', 'unplanned')->sum('actual_minutes');
$hasUnplanned = $rows->contains(fn($r) => ($r['origin'] ?? null) === 'unplanned');
$hasLeak = $rows->contains(fn($r) => ($r['goal_class'] ?? null) === 'leak');
$hasWorkout = $rows->contains(fn($r) => !empty($r['ids']['workout_day_id']));
$isFixed = $zone && ($zone->kind ?? null) === 'fixed';
$zoneId = $zone ? $zone->id : null;
$anchor = $zone ? 'zone-'.$zone->id : 'zone-none';
$href = route('plans.day.index', ['date' => $dateKey]).'#'.$anchor;
@endphp
<div class="wk-cell{{ ($isToday ?? false) ? ' is-today' : '' }}{{ $bucket ? '' : ' dim' }}"
    @if($bucket) data-cell-date="{{ $dateKey }}" data-cell-zone="{{ $zoneId ?? '' }}" @else data-cell-locked title="{{ __('Not active this day') }}" @endif
    data-cell-href="{{ $href }}">
    <div style="display:flex;align-items:center;gap:5px;">
        @if($isFixed)<span title="{{ __('Fixed') }}">▪</span>@endif
        @if($hasWorkout)<span title="{{ __('Workout') }}">🏋️</span>@endif
        <strong>{{ app_num($n) }}</strong>
        <span style="color:#64748b;">{{ $hm($planned) }} / {{ $hm($actual) }}</span>
        @if($hasUnplanned)<span style="width:7px;height:7px;border-radius:50%;background:#a78bfa;display:inline-block;" title="{{ __('Unplanned') }}"></span>@endif
        @if($hasLeak)<span style="width:7px;height:7px;border-radius:50%;background:#d9a441;display:inline-block;" title="{{ __('Off track') }}"></span>@endif
        <a href="{{ $href }}" style="margin-inline-start:auto;color:#94a3b8;text-decoration:none;font-size:11px;" title="{{ __('Open day') }}">⤴</a>
    </div>
    <div style="margin-top:3px;">
        @foreach($planRows->take(3) as $pr)
            <span class="wk-chip{{ ($pr['state'] ?? '') === 'completed' ? ' is-done' : '' }}" draggable="true" data-chip-item="{{ $pr['plan_item_id'] }}" title="{{ $pr['title'] }}">{{ \Illuminate\Support\Str::limit($pr['title'] ?? '', 24) }}</span>
        @endforeach
        @if($n > 3)<span style="font-size:11px;color:#94a3b8;">+{{ app_num($n - 3) }}</span>@endif
    </div>
    @if($bucket)
        <button type="button" data-toggle-form="wkadd-{{ $zoneId ?? 'none' }}-{{ $dateKey }}" class="wk-add">+ {{ __('Add') }}</button>
        <div id="wkadd-{{ $zoneId ?? 'none' }}-{{ $dateKey }}" hidden style="margin-top:4px;">
            <form data-json method="POST" action="{{ route('plans.items.store') }}">
                @csrf
                <input type="hidden" name="week_start" value="{{ $weekStart->toDateString() }}">
                <input type="hidden" name="date" value="{{ $dateKey }}">
                @if($zoneId)<input type="hidden" name="day_zone_id" value="{{ $zoneId }}">@endif
                <input name="title" maxlength="255" required placeholder="{{ __('Activity') }}" style="width:100%;border:1px solid #e2e8f0;border-radius:7px;padding:5px 8px;font-size:12px;margin-bottom:4px;">
                <button type="submit" style="width:100%;background:#059669;border:none;color:#fff;border-radius:7px;padding:5px;font-size:12px;font-weight:700;cursor:pointer;">{{ __('Save') }}</button>
            </form>
        </div>
    @endif
</div>
