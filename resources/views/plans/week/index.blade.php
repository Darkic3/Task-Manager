@extends('layouts.app')

@section('title', __('Weekly Planning'))

@include('plans._ui')

@push('styles')
<style>
.main-content { padding: 18px 20px 60px; background: #f8fafc; min-height: 100vh; }

/* ── Hero ── */
.pe-hero {
    background: linear-gradient(135deg, #059669 0%, #0d9488 55%, #0891b2 100%);
    border-radius: 16px; padding: 20px 24px; margin-bottom: 16px;
    position: relative; overflow: hidden; color: #fff;
    box-shadow: 0 8px 20px rgba(5,150,105,.25);
}
.pe-hero::before {
    content: ''; position: absolute; top: -50px; inset-inline-end: -30px;
    width: 190px; height: 190px; background: rgba(255,255,255,.12); border-radius: 50%;
}
.pe-hero::after {
    content: ''; position: absolute; bottom: -60px; inset-inline-end: 130px;
    width: 130px; height: 130px; background: rgba(255,255,255,.08); border-radius: 50%;
}
.pe-hero-top { display: flex; align-items: center; gap: 14px; position: relative; z-index: 1; flex-wrap: wrap; }
.pe-hero-ico {
    width: 48px; height: 48px; border-radius: 14px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; font-size: 22px;
    background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.25);
}
.pe-hero-title { font-weight: 800; font-size: 20px; margin: 0; }
.pe-hero-sub { font-size: 12.5px; opacity: .88; margin: 2px 0 0; font-weight: 500; }
.pe-hero-week {
    display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
    margin-top: 14px; position: relative; z-index: 1;
    background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.2);
    border-radius: 12px; padding: 10px 14px;
}
.pe-hero-range { display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 800; }
.pe-week-badge {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .6px;
    background: #fef08a; color: #713f12; border-radius: 20px; padding: 3px 12px;
}
.pe-hero-nav { display: flex; gap: 6px; margin-inline-start: auto; flex-wrap: wrap; }
.pe-glass-btn {
    padding: 6px 13px; border-radius: 8px; font-size: 12px; font-weight: 700;
    color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;
    background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.3); white-space: nowrap;
}
.pe-glass-btn:hover { background: rgba(255,255,255,.28); color: #fff; }
.pe-glass-btn.solid { background: #fff; color: #047857; border-color: #fff; }

/* ── Expectations strip ── */
.pe-exp-strip {
    display: flex; gap: 8px; overflow-x: auto; padding-bottom: 6px; margin-bottom: 14px;
    scrollbar-width: thin;
}
.pe-exp-chip {
    flex-shrink: 0; background: white; border: 1px solid #e2e8f0; border-radius: 11px;
    padding: 7px 13px; font-size: 12px; color: #334155; display: flex; align-items: center; gap: 8px;
}
.pe-exp-chip strong { font-weight: 800; color: #0f172a; }
.pe-exp-chip .u { color: #94a3b8; font-weight: 600; }
.pe-exp-manage {
    flex-shrink: 0; display: inline-flex; align-items: center; gap: 6px;
    border: 1.5px dashed #94a3b8; border-radius: 11px; padding: 7px 13px;
    font-size: 12px; font-weight: 700; color: #059669; text-decoration: none; background: transparent;
}
.pe-exp-manage:hover { border-color: #059669; background: #ecfdf5; }

/* ── Board ── */
.pw-board {
    display: grid; grid-template-columns: repeat(7, minmax(230px, 1fr)); gap: 10px;
    overflow-x: auto; padding-bottom: 10px; scroll-snap-type: x proximity;
}
.pw-day {
    background: white; border: 1px solid #e2e8f0; border-radius: 14px;
    min-width: 230px; scroll-snap-align: start;
    display: flex; flex-direction: column; max-height: 70vh;
}
.pw-day.is-today { border-color: #059669; box-shadow: 0 0 0 2px rgba(5,150,105,.25); }
.pw-day-head {
    padding: 10px 12px; border-bottom: 1px solid #f1f5f9;
    display: flex; align-items: center; gap: 8px;
    position: sticky; top: 0; background: white; border-radius: 14px 14px 0 0; z-index: 1;
}
.pw-day.is-today .pw-day-head { background: #ecfdf5; }
.pw-day-name { font-size: 13px; font-weight: 800; color: #0f172a; }
.pw-day-date { font-size: 11px; color: #94a3b8; font-weight: 600; }
.pw-day-count {
    margin-inline-start: auto; background: #f1f5f9; color: #475569;
    font-size: 11px; font-weight: 800; border-radius: 20px; padding: 1px 9px;
}
.pw-day.is-today .pw-day-count { background: #059669; color: #fff; }
.pw-day-body { padding: 8px; overflow-y: auto; display: flex; flex-direction: column; gap: 10px; }
.pw-group-lbl {
    display: flex; align-items: center; gap: 6px;
    font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .5px;
    color: #94a3b8; margin: 2px 2px 5px;
}
.pw-group-lbl i { font-size: 12px; }
.pw-drop {
    display: flex; flex-direction: column; gap: 6px; min-height: 34px;
    border-radius: 9px; padding: 3px; transition: background .12s, outline .12s;
}
.pw-drop.drag-over { background: #ecfdf5; outline: 2px dashed #059669; outline-offset: -2px; }
.pw-day-foot { padding: 8px; border-top: 1px solid #f8fafc; display: flex; gap: 6px; }
.pw-add-btn {
    flex: 1; border: 1px dashed #cbd5e1; background: transparent; border-radius: 8px;
    font-size: 11.5px; font-weight: 700; color: #64748b; padding: 6px 4px; cursor: pointer;
    display: inline-flex; align-items: center; justify-content: center; gap: 4px;
}
.pw-add-btn:hover { border-color: #059669; color: #059669; background: #ecfdf5; }

/* ── Item card ── */
.pw-item {
    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;
    padding: 8px 9px; display: flex; gap: 7px; align-items: flex-start;
    cursor: grab; transition: box-shadow .12s, opacity .12s;
}
.pw-item:active { cursor: grabbing; }
.pw-item.dragging { opacity: .45; }
.pw-item.is-done { opacity: .62; }
.pw-item.is-done .pw-item-title { text-decoration: line-through; }
.pw-grip { color: #cbd5e1; font-size: 13px; cursor: grab; flex-shrink: 0; margin-top: 1px; }
.pw-item-main { flex: 1; min-width: 0; }
.pw-item-title { font-size: 12.5px; font-weight: 700; color: #0f172a; margin: 0 0 4px; line-height: 1.4; }
.pw-item-meta { display: flex; flex-wrap: wrap; gap: 4px; }
.pw-chip {
    font-size: 10px; font-weight: 700; color: #475569; background: #eef2f7;
    border-radius: 12px; padding: 1px 8px; display: inline-flex; align-items: center; gap: 3px;
    max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.pw-chip.project { background: #ede9fe; color: #5b21b6; }
.pw-chip.task { background: #dbeafe; color: #1d4ed8; }
.pw-chip.standalone { background: #fef3c7; color: #92400e; }
.pw-chip.done { background: #dcfce7; color: #15803d; }
.pw-item-actions { display: flex; flex-direction: column; gap: 3px; flex-shrink: 0; }
.pw-mini-btn {
    width: 24px; height: 24px; display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid #e2e8f0; border-radius: 6px; background: white; color: #94a3b8;
    font-size: 11px; cursor: pointer;
}
.pw-mini-btn:hover { border-color: #059669; color: #059669; }
.pw-mini-btn.danger:hover { border-color: #fca5a5; color: #dc2626; }
.pw-mini-btn:focus-visible, .pw-add-btn:focus-visible, .pw-day-toggle:focus-visible { outline: 2px solid #059669; outline-offset: 2px; }
.pw-day-toggle { display: none; margin-inline-start: auto; border: 1px solid #e2e8f0; background: #fff; border-radius: 8px; width: 40px; height: 40px; font-size: 15px; color: #475569; cursor: pointer; flex-shrink: 0; }

/* ── Mobile: single column accordion, today open ── */
@media (max-width: 720px) {
    .pw-board { display: flex; flex-direction: column; overflow-x: visible; }
    .pw-day { min-width: 0; max-height: none; }
    .pw-day-toggle { display: inline-flex; align-items: center; justify-content: center; }
    .pw-day.is-collapsed .pw-day-body, .pw-day.is-collapsed .pw-day-foot { display: none; }
    .pw-day.is-collapsed .pw-day-toggle i { transform: rotate(-90deg); }
    .pw-day-toggle i { transition: transform .15s ease; display: inline-flex; }
}

/* ── Empty plan ── */
.pe-empty {
    background: white; border: 1.5px dashed #cbd5e1; border-radius: 14px;
    padding: 34px 16px; text-align: center; color: #94a3b8; font-size: 13px; margin-bottom: 16px;
}
.pe-empty .pe-empty-ico {
    width: 56px; height: 56px; margin: 0 auto 10px; border-radius: 18px;
    background: linear-gradient(135deg, #ecfdf5, #ccfbf1);
    display: flex; align-items: center; justify-content: center;
    font-size: 26px; color: #059669;
}

/* ── Modal ── */
.pw-modal-backdrop {
    position: fixed; inset: 0; background: rgba(15,23,42,.5); z-index: 1050;
    display: flex; align-items: flex-start; justify-content: center;
    padding: 40px 14px; overflow-y: auto;
}
.pw-modal-backdrop[hidden] { display: none; }
.pw-modal {
    background: white; border-radius: 16px; width: 100%; max-width: 520px;
    box-shadow: 0 24px 60px -12px rgba(15,23,42,.4); overflow: hidden;
    animation: pwPop .16s ease;
}
@keyframes pwPop { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: none; } }
.pw-modal-head {
    padding: 13px 18px; background: linear-gradient(135deg, #f0fdf4, #ecfeff);
    border-bottom: 1px solid #e2e8f0; font-size: 14px; font-weight: 800; color: #0f172a;
    display: flex; align-items: center; gap: 8px;
}
.pw-modal-head i { color: #059669; }
.pw-modal-head button { margin-inline-start: auto; border: none; background: none; font-size: 16px; color: #94a3b8; cursor: pointer; }
.pw-modal-body { padding: 18px; }
.pw-mode-tabs { display: flex; background: #f1f5f9; border-radius: 10px; padding: 3px; gap: 2px; margin-bottom: 14px; }
.pw-mode-tab {
    flex: 1; border: none; background: transparent; border-radius: 8px; padding: 7px;
    font-size: 12.5px; font-weight: 700; color: #64748b; cursor: pointer;
}
.pw-mode-tab.active { background: white; color: #0f172a; box-shadow: 0 2px 6px rgba(0,0,0,.08); }
.pw-search-results { display: flex; flex-direction: column; gap: 5px; max-height: 210px; overflow-y: auto; margin-top: 8px; }
.pw-search-item {
    display: flex; align-items: center; gap: 8px; width: 100%; text-align: start;
    border: 1px solid #e2e8f0; border-radius: 9px; background: white;
    padding: 8px 11px; cursor: pointer; font-size: 12.5px;
}
.pw-search-item:hover, .pw-search-item.selected { border-color: #059669; background: #ecfdf5; }
.pw-search-item .t { font-weight: 700; color: #0f172a; }
.pw-search-item .p { font-size: 11px; color: #94a3b8; margin-inline-start: auto; flex-shrink: 0; }
.cu-label { display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 5px; }
.cu-input, .cu-select {
    width: 100%; border: 1.5px solid #e2e8f0; border-radius: 9px;
    padding: 8px 12px; font-size: 13px; color: #0f172a; background: white;
}
.cu-input:focus, .cu-select:focus { outline: none; border-color: #059669; box-shadow: 0 0 0 3px rgba(5,150,105,.14); }
.cu-hint { font-size: 11px; color: #94a3b8; margin-top: 4px; }
.pw-field { margin-bottom: 13px; }
.pw-field:last-child { margin-bottom: 0; }
.pw-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
@media(max-width:500px) { .pw-row { grid-template-columns: 1fr; } }
.pw-chosen-task {
    display: flex; align-items: center; gap: 8px; background: #ecfdf5;
    border: 1px solid #a7f3d0; border-radius: 9px; padding: 8px 11px;
    font-size: 12.5px; font-weight: 700; color: #065f46; margin-bottom: 12px;
}
.pw-chosen-task button { margin-inline-start: auto; border: none; background: none; color: #059669; cursor: pointer; font-size: 13px; }
.pw-history-list { display: flex; flex-direction: column; gap: 8px; }
.pw-history-row {
    border: 1px solid #e2e8f0; border-radius: 9px; padding: 8px 11px; font-size: 12px; color: #475569;
}
.pw-history-row .mv { font-weight: 800; color: #0f172a; }
.pw-history-row .rsn { color: #94a3b8; font-size: 11px; }
</style>
@endpush

@section('content')
<div class="main-content">

    <div class="pe-hero">
        <div class="pe-hero-top">
            <div class="pe-hero-ico"><i class="bi bi-calendar-week"></i></div>
            <div>
                <h1 class="pe-hero-title">{{ __('Weekly Planning') }}</h1>
                <p class="pe-hero-sub">{{ __('Manually distribute activities across the seven days — no automatic scheduling') }}</p>
            </div>
        </div>
        <div class="pe-hero-week">
            <span class="pe-hero-range"><i class="bi bi-calendar-week"></i> {{ $weekLabel }}</span>
            @if($isCurrentWeek)
                <span class="pe-week-badge">{{ __('Current week') }}</span>
            @endif
            <div class="pe-hero-nav">
                <a class="pe-glass-btn" href="{{ route('plans.week.index', ['weekStart' => $prevWeek->toDateString()]) }}">
                    <i class="bi bi-chevron-left"></i> {{ __('Prev week') }}
                </a>
                @unless($isCurrentWeek)
                    <a class="pe-glass-btn solid" href="{{ route('plans.week.index') }}">{{ __('Current week') }}</a>
                @endunless
                <a class="pe-glass-btn" href="{{ route('plans.week.index', ['weekStart' => $nextWeek->toDateString()]) }}">
                    {{ __('Next week') }} <i class="bi bi-chevron-right"></i>
                </a>
                <a class="pe-glass-btn" href="{{ route('plans.expectations.index', ['weekStart' => $week->toDateString()]) }}">
                    <i class="bi bi-bullseye"></i> {{ __('Weekly Expectations') }}
                </a>
                <a class="pe-glass-btn" href="{{ route('plans.day.index') }}">
                    <i class="bi bi-sun"></i> {{ __('Daily Execution') }}
                </a>
                <a class="pe-glass-btn" href="{{ route('plans.needs.index') }}">
                    <i class="bi bi-exclamation-circle"></i> {{ __('Needs Attention') }}
                    @if($pendingPastCount > 0)
                        <span class="pe-week-badge">{{ app_num($pendingPastCount) }}</span>
                    @endif
                </a>
            </div>
        </div>
    </div>

    @if(!$plan)
        <div class="pe-empty">
            <div class="pe-empty-ico"><i class="bi bi-calendar-plus"></i></div>
            <p>{{ __('No plan exists for this week yet.') }}</p>
            <form action="{{ route('plans.weeks.store') }}" method="POST">
                @csrf
                <input type="hidden" name="week_start" value="{{ $week->toDateString() }}">
                <button type="submit" class="cu-btn-save" style="padding:8px 22px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;">
                    <i class="bi bi-plus-lg"></i> {{ __('Create weekly plan') }}
                </button>
            </form>
        </div>
    @else
        {{-- Expectations strip --}}
        <div class="pe-exp-strip">
            @foreach($expectations as $exp)
                <span class="pe-exp-chip">
                    <i class="bi bi-bullseye" style="color:#059669;"></i>
                    <strong>{{ $exp->title }}</strong>
                    <span>{{ app_num(rtrim(rtrim(number_format((float) $exp->target_value, 2, '.', ''), '0'), '.')) }} <span class="u">{{ $exp->unit ?? '' }}</span></span>
                </span>
            @endforeach
            <span class="pe-exp-chip" style="border-style:dashed;">
                <i class="bi bi-stopwatch" style="color:#64748b;"></i>
                {{ __(':min min planned', ['min' => app_num($plannedMinutes)]) }}
            </span>
            <a class="pe-exp-manage" href="{{ route('plans.expectations.index', ['weekStart' => $week->toDateString()]) }}">
                <i class="bi bi-pencil-square"></i> {{ __('Manage expectations') }}
            </a>
        </div>

        {{-- Board --}}
        <div class="pw-board" id="pwBoard">
            @foreach($days as $day)
                <section class="pw-day{{ $day['isToday'] ? ' is-today' : '' }}" data-day="{{ $day['date']->toDateString() }}">
                    <div class="pw-day-head">
                        <div>
                            <div class="pw-day-name">{{ app()->getLocale() === 'fa' ? \Morilog\Jalali\Jalalian::fromCarbon($day['date'])->format('%A') : $day['date']->format('l') }}</div>
                            <div class="pw-day-date">{{ app()->getLocale() === 'fa' ? app_date($day['date']) : $day['date']->format('M j') }}</div>
                        </div>
                        <span class="pw-day-count" data-day-count>{{ app_num($day['items']->count()) }}</span>
                        <button type="button" class="pw-day-toggle" data-day-toggle aria-expanded="true" aria-label="{{ __('Collapse day') }}"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                    </div>
                    <div class="pw-day-body">
                        {{-- Workout: its own block of the day (state comes from the session) --}}
                        @php
                            $wrows = collect(($timelineWeek['days'][$day['date']->toDateString()] ?? [])['zones'] ?? [])
                                ->flatMap(fn ($z) => $z['rows'] ?? [])
                                ->merge(($timelineWeek['days'][$day['date']->toDateString()] ?? [])['unzoned'] ?? [])
                                ->filter(fn ($r) => !empty($r['ids']['workout_day_id']) || ($r['source'] ?? null) === 'workout')
                                ->values();
                        @endphp
                        @if($wrows->count())
                            <section class="pl-wstrip" aria-label="{{ __('Workout') }}">
                                <span aria-hidden="true">🏋️</span>
                                @foreach($wrows as $wr)
                                    @php
                                        $wid = $wr['ids']['workout_day_id'] ?? null;
                                        $wsid = $wr['ids']['session_id'] ?? null;
                                        $wstate = $wr['state'] ?? 'pending';
                                        $wgo = $wstate === 'in_progress' && $wsid
                                            ? route('workouts.sessions.show', $wsid)
                                            : ($wid ? route('workouts.days.show', $wid) : null);
                                    @endphp
                                    <span class="t">{{ $wr['title'] }}</span>
                                    @if(!empty($wr['start']) && !empty($wr['end']))
                                        <span class="s pl-tnum">{{ $wr['start'] }}–{{ $wr['end'] }}</span>
                                    @endif
                                    @if(($wr['actual_minutes'] ?? 0) > 0)
                                        <span class="s pl-tnum">{{ sprintf('%d:%02d', intdiv($wr['actual_minutes'], 60), $wr['actual_minutes'] % 60) }}</span>
                                    @endif
                                    @if(!empty($wr['workout']) && (($wr['workout']['exercises'] ?? 0) > 0 || ($wr['workout']['sets'] ?? 0) > 0))
                                        <span class="s">{{ app_num($wr['workout']['exercises']) }} {{ __('moves') }} · {{ app_num($wr['workout']['sets']) }} {{ __('sets') }}</span>
                                    @endif
                                    @if($wstate === 'completed')
                                        <span class="st-done">✓ {{ __('Done') }}</span>
                                    @elseif($wstate === 'in_progress')
                                        <span class="st-prog">● {{ __('In progress') }}</span>
                                    @elseif($wstate === 'cancelled')
                                        <span style="color:var(--pl-faint);font-weight:700;">{{ __('Skipped') }}</span>
                                    @endif
                                    @if($wgo && $wstate !== 'completed' && $wstate !== 'cancelled')
                                        <a class="open" href="{{ $wgo }}">{{ $wstate === 'in_progress' ? __('Continue') : __('Start') }}</a>
                                    @endif
                                @endforeach
                            </section>
                        @endif
                        @foreach($day['groups'] as $group)
                            <div>
                                <p class="pw-group-lbl" style="color:{{ $group['color'] }};">
                                    <i class="bi {{ $group['icon'] }}"></i> {{ $group['label'] }}
                                </p>
                                <div class="pw-drop" data-date="{{ $day['date']->toDateString() }}" data-period="{{ $group['key'] ?? '' }}">
                                    @foreach($group['items'] as $item)
                                        @include('plans.week._item', ['item' => $item])
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                        {{-- Empty period groups are still drop targets --}}
                        @foreach($periodOrder as $pkey)
                            @if($pkey !== '__none' && !$day['items']->contains(fn ($i) => ($i->period ?? '__none') === $pkey))
                                <div>
                                    <p class="pw-group-lbl" style="color:{{ $periodMeta[$pkey]['color'] }};">
                                        <i class="bi {{ $periodMeta[$pkey]['icon'] }}"></i> {{ $periodMeta[$pkey]['label'] }}
                                    </p>
                                    <div class="pw-drop" data-date="{{ $day['date']->toDateString() }}" data-period="{{ $pkey }}"></div>
                                </div>
                            @endif
                        @endforeach
                        @if(!$day['items']->contains(fn ($i) => $i->period === null))
                            <div>
                                <p class="pw-group-lbl" style="color:{{ $periodMeta['__none']['color'] }};">
                                    <i class="bi {{ $periodMeta['__none']['icon'] }}"></i> {{ $periodMeta['__none']['label'] }}
                                </p>
                                <div class="pw-drop" data-date="{{ $day['date']->toDateString() }}" data-period=""></div>
                            </div>
                        @endif
                    </div>
                    <div class="pw-day-foot">
                        <button type="button" class="pw-add-btn" data-add="task" data-date="{{ $day['date']->toDateString() }}">
                            <i class="bi bi-check2-square"></i> {{ __('Task') }}
                        </button>
                        <button type="button" class="pw-add-btn" data-add="personal" data-date="{{ $day['date']->toDateString() }}">
                            <i class="bi bi-plus-lg"></i> {{ __('Personal') }}
                        </button>
                    </div>
                </section>
            @endforeach
        </div>
    @endif

</div>

{{-- ── Add / edit modal ── --}}
<div class="pw-modal-backdrop" id="pwModal" hidden>
    <div class="pw-modal" role="dialog" aria-modal="true">
        <div class="pw-modal-head">
            <i class="bi bi-calendar-plus"></i>
            <span id="pwModalTitle">{{ __('Allocate activity') }}</span>
            <button type="button" data-close aria-label="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="pw-modal-body">
            <div class="pw-mode-tabs" id="pwModeTabs">
                <button type="button" class="pw-mode-tab active" data-mode="task">{{ __('Existing task') }}</button>
                <button type="button" class="pw-mode-tab" data-mode="personal">{{ __('Standalone activity') }}</button>
            </div>

            <div id="pwTaskPane">
                <div class="pw-field">
                    <label class="cu-label" for="pwSearch">{{ __('Search tasks') }}</label>
                    <input type="text" id="pwSearch" class="cu-input" placeholder="{{ __('Type to search your tasks…') }}" autocomplete="off">
                    <div class="pw-search-results" id="pwResults"></div>
                </div>
                <div class="pw-chosen-task" id="pwChosen" hidden>
                    <i class="bi bi-check2-square"></i><span id="pwChosenTitle"></span>
                    <button type="button" id="pwChosenClear" title="{{ __('Change') }}"><i class="bi bi-x-circle"></i></button>
                </div>
            </div>

            <div id="pwPersonalPane" hidden>
                <div class="pw-field">
                    <label class="cu-label" for="pwTitle">{{ __('Title') }}</label>
                    <input type="text" id="pwTitle" class="cu-input" maxlength="255" placeholder="{{ __('e.g. Review mathematics notes') }}">
                </div>
            </div>

            <div class="pw-row">
                <div class="pw-field">
                    <label class="cu-label" for="pwDate">{{ __('Date') }}</label>
                    <input type="date" id="pwDate" class="cu-input">
                </div>
                <div class="pw-field">
                    <label class="cu-label" for="pwPeriod">{{ __('Period') }}</label>
                    <select id="pwPeriod" class="cu-select">
                        <option value="">{{ __('Anytime') }}</option>
                        @foreach($periodMeta as $pkey => $pmeta)
                            @if($pkey !== '__none')
                                <option value="{{ $pkey }}">{{ $pmeta['label'] }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="pw-row">
                <div class="pw-field">
                    <label class="cu-label" for="pwMinutes">{{ __('Expected minutes') }}</label>
                    <input type="number" id="pwMinutes" class="cu-input" min="1" max="10080" placeholder="90">
                </div>
                <div class="pw-field">
                    <label class="cu-label" for="pwQty">{{ __('Expected quantity') }}</label>
                    <div style="display:flex;gap:6px;">
                        <input type="number" id="pwQty" class="cu-input" step="0.01" min="0.01" placeholder="20" style="flex:1;">
                        <input type="text" id="pwQtyUnit" class="cu-input" maxlength="30" placeholder="{{ __('pages') }}" style="max-width:96px;">
                    </div>
                </div>
            </div>
            <p class="cu-hint">{{ __('Saving an allocation never changes the task deadline.') }}</p>

            <div class="cu-action-bar" style="display:flex;justify-content:flex-end;gap:8px;margin-top:16px;">
                <button type="button" class="pw-add-btn" data-close style="flex:0;padding:8px 16px;">{{ __('Cancel') }}</button>
                <button type="button" id="pwSave" class="cu-btn-save" style="padding:8px 22px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;">
                    {{ __('Save') }}
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ── History modal ── --}}
<div class="pw-modal-backdrop" id="pwHistoryModal" hidden>
    <div class="pw-modal" role="dialog" aria-modal="true">
        <div class="pw-modal-head">
            <i class="bi bi-clock-history"></i>
            <span>{{ __('Movement history') }}</span>
            <button type="button" data-close aria-label="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="pw-modal-body">
            <div class="pw-history-list" id="pwHistoryList"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var board = document.getElementById('pwBoard');
    if (!board) return;

    /* mobile accordion: today starts open, other days collapsed */
    board.querySelectorAll('.pw-day').forEach(function (sec) {
        var btn = sec.querySelector('[data-day-toggle]');
        if (!btn) return;
        btn.addEventListener('click', function () {
            var collapsed = sec.classList.toggle('is-collapsed');
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        });
    });
    if (window.innerWidth <= 720) {
        board.querySelectorAll('.pw-day:not(.is-today)').forEach(function (sec) {
            sec.classList.add('is-collapsed');
            var btn = sec.querySelector('[data-day-toggle]');
            if (btn) btn.setAttribute('aria-expanded', 'false');
        });
    }

    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var searchUrl = @json(route('plans.tasks.search'));
    var storeUrl = @json(route('plans.items.store'));
    var weekStart = @json($week->toDateString());

    function post(url, data) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(data),
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    function put(url, data) {
        return fetch(url, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(data),
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    function del(url) {
        return fetch(url, {
            method: 'DELETE',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    /* ── Drag & drop ── */
    var dragged = null;

    board.addEventListener('dragstart', function (e) {
        var card = e.target.closest('[data-item]');
        if (!card) return;
        dragged = card;
        card.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', card.dataset.id); } catch (_) {}
    });

    board.addEventListener('dragend', function () {
        if (dragged) dragged.classList.remove('dragging');
        dragged = null;
        board.querySelectorAll('.pw-drop.drag-over').forEach(function (el) { el.classList.remove('drag-over'); });
    });

    board.querySelectorAll('.pw-drop').forEach(function (zone) {
        zone.addEventListener('dragover', function (e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            zone.classList.add('drag-over');
        });
        zone.addEventListener('dragleave', function () { zone.classList.remove('drag-over'); });
        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            zone.classList.remove('drag-over');
            if (!dragged) return;
            var card = dragged;
            var itemId = card.dataset.id;
            var fromDate = card.dataset.date;
            var fromPeriod = card.dataset.period || '';
            var toDate = zone.dataset.date;
            var toPeriod = zone.dataset.period || '';

            if (fromDate === toDate && fromPeriod === toPeriod) {
                // Same group → persist new order.
                persistOrder(zone);
                return;
            }
            post(@json(route('plans.items.move', ['item' => '__ID__'])).replace('__ID__', itemId), {
                date: toDate,
                period: toPeriod === '' ? null : toPeriod,
            }).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                if (res.body.cross_week) { window.location.reload(); return; }
                zone.appendChild(card);
                card.dataset.date = toDate;
                card.dataset.period = toPeriod;
                refreshCounts();
                persistOrder(zone);
                var oldZone = board.querySelector('.pw-drop[data-date="' + fromDate + '"][data-period="' + fromPeriod + '"]');
                if (oldZone) persistOrder(oldZone, true);
            });
        });
    });

    function persistOrder(zone, silent) {
        var ids = Array.prototype.map.call(
            zone.querySelectorAll('[data-item]'),
            function (el, i) { return { id: parseInt(el.dataset.id, 10), sort_order: i }; }
        );
        if (!ids.length) return;
        post(@json(route('plans.items.reorder')), { items: ids }).then(function (res) {
            if (!res.body.ok && !silent) alert(failMsg);
        });
    }

    function refreshCounts() {
        board.querySelectorAll('.pw-day').forEach(function (day) {
            var n = day.querySelectorAll('[data-item]').length;
            var badge = day.querySelector('[data-day-count]');
            if (badge) badge.textContent = n;
        });
    }

    var failMsg = @json(__('Something went wrong. Please try again.'));

    /* ── Modal ── */
    var modal = document.getElementById('pwModal');
    var historyModal = document.getElementById('pwHistoryModal');
    var mode = 'task';
    var editingId = null;
    var chosenTaskId = null;

    var searchInput = document.getElementById('pwSearch');
    var resultsBox = document.getElementById('pwResults');
    var chosenBox = document.getElementById('pwChosen');
    var chosenTitle = document.getElementById('pwChosenTitle');
    var titleInput = document.getElementById('pwTitle');
    var dateInput = document.getElementById('pwDate');
    var periodSel = document.getElementById('pwPeriod');
    var minutesInput = document.getElementById('pwMinutes');
    var qtyInput = document.getElementById('pwQty');
    var qtyUnitInput = document.getElementById('pwQtyUnit');

    function openModal() { modal.hidden = false; }
    function closeModals() { modal.hidden = true; historyModal.hidden = true; }

    modal.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', closeModals); });
    historyModal.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', closeModals); });
    modal.addEventListener('click', function (e) { if (e.target === modal) closeModals(); });
    historyModal.addEventListener('click', function (e) { if (e.target === historyModal) closeModals(); });

    function setMode(m) {
        mode = m;
        document.querySelectorAll('#pwModeTabs .pw-mode-tab').forEach(function (t) {
            t.classList.toggle('active', t.dataset.mode === m);
        });
        document.getElementById('pwTaskPane').hidden = (m !== 'task');
        document.getElementById('pwPersonalPane').hidden = (m !== 'personal');
    }
    document.querySelectorAll('#pwModeTabs .pw-mode-tab').forEach(function (t) {
        t.addEventListener('click', function () { setMode(t.dataset.mode); });
    });

    function resetForm() {
        editingId = null;
        chosenTaskId = null;
        searchInput.value = '';
        resultsBox.innerHTML = '';
        chosenBox.hidden = true;
        titleInput.value = '';
        minutesInput.value = '';
        qtyInput.value = '';
        qtyUnitInput.value = '';
        document.getElementById('pwModalTitle').textContent = @json(__('Allocate activity'));
        setMode('task');
    }

    board.querySelectorAll('[data-add]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            resetForm();
            dateInput.value = btn.dataset.date;
            periodSel.value = '';
            setMode(btn.dataset.add === 'personal' ? 'personal' : 'task');
            openModal();
            if (mode === 'task') searchInput.focus(); else titleInput.focus();
        });
    });

    var searchTimer = null;
    searchInput.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
            fetch(searchUrl + '?q=' + encodeURIComponent(searchInput.value), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }).then(function (r) { return r.json(); }).then(function (j) {
                resultsBox.innerHTML = '';
                (j.tasks || []).forEach(function (t) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'pw-search-item';
                    b.innerHTML = '';
                    var s1 = document.createElement('span'); s1.className = 't'; s1.textContent = t.title;
                    var s2 = document.createElement('span'); s2.className = 'p';
                    s2.textContent = (t.project ? t.project + ' · ' : '') + (t.due_date || '');
                    b.appendChild(s1); b.appendChild(s2);
                    b.addEventListener('click', function () {
                        chosenTaskId = t.id;
                        chosenTitle.textContent = t.title;
                        chosenBox.hidden = false;
                        resultsBox.innerHTML = '';
                    });
                    resultsBox.appendChild(b);
                });
            });
        }, 250);
    });

    document.getElementById('pwChosenClear').addEventListener('click', function () {
        chosenTaskId = null;
        chosenBox.hidden = true;
    });

    document.getElementById('pwSave').addEventListener('click', function () {
        var payload = {
            date: dateInput.value,
            period: periodSel.value === '' ? null : periodSel.value,
            expected_minutes: minutesInput.value === '' ? null : parseInt(minutesInput.value, 10),
            expected_quantity: qtyInput.value === '' ? null : parseFloat(qtyInput.value),
            quantity_unit: qtyUnitInput.value === '' ? null : qtyUnitInput.value,
        };
        if (mode === 'task') {
            if (!chosenTaskId && !editingId) { alert(@json(__('Choose a task first.'))); return; }
            if (chosenTaskId) payload.task_id = chosenTaskId;
            payload.title = null;
        } else {
            if (titleInput.value.trim() === '' && !editingId) { alert(@json(__('Enter a title first.'))); return; }
            payload.title = titleInput.value.trim() === '' ? null : titleInput.value.trim();
            payload.task_id = null;
        }

        var req;
        if (editingId) {
            req = put(@json(route('plans.items.update', ['item' => '__ID__'])).replace('__ID__', editingId), payload);
        } else {
            payload.week_start = weekStart;
            req = post(storeUrl, payload);
        }
        req.then(function (res) {
            if (!res.body.ok) { alert(failMsg); return; }
            window.location.reload();
        });
    });

    /* ── Card actions (delegated) ── */
    board.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-action]');
        if (!btn) return;
        var card = btn.closest('[data-item]');
        var id = card.dataset.id;

        if (btn.dataset.action === 'delete') {
            if (!confirm(@json(__('Remove this allocation? The task itself stays untouched.')))) return;
            del(@json(route('plans.items.destroy', ['item' => '__ID__'])).replace('__ID__', id)).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                card.remove();
                refreshCounts();
            });
            return;
        }

        if (btn.dataset.action === 'history') {
            fetch(@json(route('plans.items.history', ['item' => '__ID__'])).replace('__ID__', id), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }).then(function (r) { return r.json(); }).then(function (j) {
                var list = document.getElementById('pwHistoryList');
                list.innerHTML = '';
                if (!j.moves || !j.moves.length) {
                    list.innerHTML = '<p class="cu-hint">' + @json(__('No movements yet.')) + '</p>';
                } else {
                    j.moves.forEach(function (m) {
                        var row = document.createElement('div');
                        row.className = 'pw-history-row';
                        var mv = document.createElement('div');
                        mv.className = 'mv';
                        mv.textContent = (m.from_date || '—') + ' → ' + (m.to_date || '—') + ' · ' + m.move_type;
                        row.appendChild(mv);
                        if (m.reason) {
                            var rs = document.createElement('div');
                            rs.className = 'rsn';
                            rs.textContent = m.reason;
                            row.appendChild(rs);
                        }
                        list.appendChild(row);
                    });
                }
                historyModal.hidden = false;
            });
            return;
        }

        if (btn.dataset.action === 'edit') {
            resetForm();
            editingId = id;
            document.getElementById('pwModalTitle').textContent = @json(__('Edit allocation'));
            if (card.dataset.taskId) {
                setMode('task');
                chosenTaskId = parseInt(card.dataset.taskId, 10);
                chosenTitle.textContent = card.querySelector('.pw-item-title').textContent;
                chosenBox.hidden = false;
            } else {
                setMode('personal');
                titleInput.value = card.dataset.title;
            }
            dateInput.value = card.dataset.date;
            periodSel.value = card.dataset.period || '';
            minutesInput.value = card.dataset.expectedMinutes || '';
            qtyInput.value = card.dataset.expectedQuantity || '';
            qtyUnitInput.value = card.dataset.quantityUnit || '';
            openModal();
        }
    });
});
</script>
@endpush
