@extends('layouts.app')

@section('title', __('Weekly Planning'))

@include('plans._ui')

@push('styles')
<style>
.main-content { padding: 18px 20px 60px; background: #f8fafc; min-height: 100vh; }
@media(max-width:720px){ .main-content{ padding: 12px 12px 96px; } }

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
.pe-hero-title { font-weight: 800; font-size: 20px; margin: 0; line-height: 1.4; }
.pe-hero-sub { font-size: 12.5px; opacity: .88; margin: 2px 0 0; font-weight: 500; line-height: 1.7; }
.pe-hero-week {
    display: flex; align-items: center; gap: 10px 14px; flex-wrap: wrap;
    margin-top: 14px; position: relative; z-index: 1;
    background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.2);
    border-radius: 12px; padding: 10px 14px;
}
.pe-hero-range { display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 800; font-variant-numeric: tabular-nums; }
.pe-week-badge {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .6px;
    background: #fef08a; color: #713f12; border-radius: 20px; padding: 3px 12px;
    font-variant-numeric: tabular-nums;
}
.pe-hero-nav { display: flex; gap: 6px; margin-inline-start: auto; flex-wrap: wrap; }
.pe-glass-btn {
    padding: 8px 13px; border-radius: 8px; font-size: 12px; font-weight: 700;
    color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;
    background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.3); white-space: nowrap;
    min-height: 36px;
}
.pe-glass-btn:hover { background: rgba(255,255,255,.28); color: #fff; }
.pe-glass-btn.solid { background: #fff; color: #047857; border-color: #fff; }
@media(max-width:720px){
    .pe-hero{ padding: 16px; border-radius: 14px; }
    .pe-hero-ico{ width: 42px; height: 42px; font-size: 19px; }
    .pe-hero-title{ font-size: 17px; }
    .pe-hero-week{ padding: 8px 10px; }
    .pe-hero-nav{ margin-inline-start: 0; width: 100%; }
    .pe-hero-nav .pe-glass-btn{ flex: 1 1 auto; justify-content: center; min-height: 44px; font-size: 12.5px; }
}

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

/* ── Week strip: jump to any day, load at a glance ── */
.pw-jump {
    display: flex; gap: 8px; margin-bottom: 12px;
}
.pw-jump a {
    flex: 1 1 0; min-width: 0; text-decoration: none;
    background: #fff; border: 1px solid #e2e8f0; border-radius: 14px;
    padding: 8px 6px 7px; display: flex; flex-direction: column; align-items: center; gap: 1px;
    color: #475569; transition: border-color .12s, box-shadow .12s, transform .12s;
    font-variant-numeric: tabular-nums;
}
.pw-jump a:hover { border-color: #6ee7b7; box-shadow: 0 2px 10px rgba(5,150,105,.14); transform: translateY(-1px); }
.pw-jump-dow {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .4px;
    color: #94a3b8; white-space: nowrap; max-width: 100%; overflow: hidden; text-overflow: ellipsis;
}
.pw-jump-date { font-size: 17px; font-weight: 800; color: #0f172a; line-height: 1.25; }
.pw-jump-n {
    font-size: 10px; font-weight: 800; color: #64748b; background: #f1f5f9;
    border-radius: 12px; padding: 1px 9px; margin-top: 3px; font-variant-numeric: tabular-nums;
}
.pw-jump a.is-today {
    background: linear-gradient(135deg, #059669, #0d9488); border-color: #059669; color: #fff;
    box-shadow: 0 4px 14px rgba(5,150,105,.32);
}
.pw-jump a.is-today .pw-jump-dow, .pw-jump a.is-today .pw-jump-date { color: #fff; }
.pw-jump a.is-today .pw-jump-n { background: rgba(255,255,255,.22); color: #fff; }
.pw-jump a.is-active { border-color: #059669; box-shadow: 0 0 0 2px rgba(5,150,105,.3); }
.pw-jump a.is-today.is-active { box-shadow: 0 0 0 2px rgba(5,150,105,.55), 0 4px 14px rgba(5,150,105,.32); }
.pw-jump a:focus-visible { outline: 2px solid #059669; outline-offset: 2px; }

/* ── Board ── */
.pw-board {
    display: grid; grid-template-columns: repeat(7, minmax(230px, 1fr)); gap: 10px;
    overflow-x: auto; padding-bottom: 10px; scroll-snap-type: x proximity;
}
/* Tablet: flowing grid instead of a squeezed 7-column strip */
@media (min-width: 721px) and (max-width: 1199px) {
    .pw-board { grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); overflow-x: visible; scroll-snap-type: none; }
}
@media (max-width: 1199px) {
    .pw-day { scroll-margin-top: 8px; }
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
.pw-day-date { font-size: 11px; color: #94a3b8; font-weight: 600; font-variant-numeric: tabular-nums; }
.pw-day-count {
    margin-inline-start: auto; background: #f1f5f9; color: #475569;
    font-size: 11px; font-weight: 800; border-radius: 20px; padding: 1px 9px;
    font-variant-numeric: tabular-nums;
}
.pw-day.is-today .pw-day-count { background: #059669; color: #fff; }
.pw-today-dot {
    font-size: 10px; font-weight: 800; color: #047857; background: #d1fae5;
    border-radius: 20px; padding: 2px 10px; white-space: nowrap;
}
.pw-day-body { padding: 8px; overflow-y: auto; display: flex; flex-direction: column; gap: 10px; }
.pw-day-body::-webkit-scrollbar { width: 6px; }
.pw-day-body::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 3px; }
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
    min-height: 36px;
}
.pw-add-btn:hover { border-color: #059669; color: #059669; background: #ecfdf5; }
@media(max-width:720px){
    .pw-day-foot{ padding: 10px; }
    .pw-add-btn{ min-height: 44px; font-size: 12.5px; }
}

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
.pw-grip { color: #cbd5e1; font-size: 13px; cursor: grab; flex-shrink: 0; margin-top: 1px; padding: 2px; }
.pw-item-main { flex: 1; min-width: 0; }
.pw-item-title { font-size: 12.5px; font-weight: 700; color: #0f172a; margin: 0 0 4px; line-height: 1.5; overflow-wrap: anywhere; }
.pw-item-meta { display: flex; flex-wrap: wrap; gap: 4px; font-variant-numeric: tabular-nums; }
.pw-chip {
    font-size: 10px; font-weight: 700; color: #475569; background: #eef2f7;
    border-radius: 12px; padding: 2px 8px; display: inline-flex; align-items: center; gap: 3px;
    max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    font-variant-numeric: tabular-nums;
}
.pw-chip.project { background: #ede9fe; color: #5b21b6; }
.pw-chip.task { background: #dbeafe; color: #1d4ed8; }
.pw-chip.standalone { background: #fef3c7; color: #92400e; }
.pw-chip.done { background: #dcfce7; color: #15803d; }
.pw-item-actions { display: flex; flex-direction: column; gap: 3px; flex-shrink: 0; }
.pw-mini-btn {
    width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid #e2e8f0; border-radius: 6px; background: white; color: #94a3b8;
    font-size: 12px; cursor: pointer;
}
.pw-mini-btn:hover { border-color: #059669; color: #059669; }
.pw-mini-btn.danger:hover { border-color: #fca5a5; color: #dc2626; }
.pw-mini-btn:focus-visible, .pw-add-btn:focus-visible, .pw-day-toggle:focus-visible, .pw-jump a:focus-visible { outline: 2px solid #059669; outline-offset: 2px; }
.pw-day-toggle { display: none; margin-inline-start: auto; border: 1px solid #e2e8f0; background: #fff; border-radius: 8px; width: 40px; height: 40px; font-size: 15px; color: #475569; cursor: pointer; flex-shrink: 0; }

/* ── Mobile: single column accordion, today open ── */
@media (max-width: 720px) {
    .pw-board { display: flex; flex-direction: column; overflow-x: visible; }
    .pw-jump {
        position: sticky; top: 0; z-index: 5; background: #f8fafc;
        padding: 6px 2px 10px; margin: 0 -2px 6px; overflow-x: auto;
        scroll-snap-type: x proximity; scrollbar-width: none;
    }
    .pw-jump::-webkit-scrollbar { display: none; }
    .pw-jump a { flex: 0 0 auto; min-width: 72px; scroll-snap-align: start; padding: 8px 10px 7px; }
    .pw-day { scroll-margin-top: 96px; }
    .pw-day { min-width: 0; max-height: none; }
    .pw-day-head { padding: 12px; position: sticky; top: 0; }
    .pw-day-body { padding: 10px; }
    .pw-day-toggle { display: inline-flex; align-items: center; justify-content: center; min-width: 44px; min-height: 44px; }
    .pw-day.is-collapsed .pw-day-body, .pw-day.is-collapsed .pw-day-foot { display: none; }
    .pw-day.is-collapsed .pw-day-toggle i { transform: rotate(-90deg); }
    .pw-day-toggle i { transition: transform .15s ease; display: inline-flex; }
    .pw-item { padding: 10px 11px; }
    .pw-item-title { font-size: 13.5px; }
    .pw-grip { font-size: 16px; padding: 8px 4px; }
    .pw-mini-btn { width: 40px; height: 40px; font-size: 14px; }
    .pw-group-lbl { font-size: 11.5px; margin: 6px 2px; }
    .pw-drop { min-height: 44px; }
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
/* Mobile: bottom sheet */
@media (max-width: 720px) {
    .pw-modal-backdrop { align-items: flex-end; padding: 0; }
    .pw-modal {
        border-radius: 20px 20px 0 0; max-width: 100%;
        max-height: 92dvh; overflow-y: auto;
        animation: pwSheet .2s ease;
    }
    .pw-modal-body { padding: 16px 16px 28px; }
    .cu-input, .cu-select { font-size: 16px; padding: 10px 12px; }
    .pw-mode-tab { padding: 10px 7px; font-size: 13px; }
}
@keyframes pwSheet { from { opacity: .4; transform: translateY(24px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) {
    .pw-modal, .pw-item, .pw-drop, .pw-day-toggle i { animation: none; transition: none; }
}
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
    font-variant-numeric: tabular-nums;
}
.cu-input[type="time"], .cu-input[type="date"] { direction: ltr; text-align: start; }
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

    @include('plans._goal_card', ['goalCard' => $goalCard ?? null])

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
        {{-- Week strip: jump to any day, with per-day load at a glance --}}
        <nav class="pw-jump" aria-label="{{ __('Jump to day') }}">
            @foreach($days as $day)
                <a href="#pw-day-{{ $day['date']->toDateString() }}" class="{{ $day['isToday'] ? 'is-today is-active' : '' }}" @if($day['isToday']) aria-current="date" @endif>
                    <span class="pw-jump-dow">{{ app()->getLocale() === 'fa' ? \Morilog\Jalali\Jalalian::fromCarbon($day['date'])->format('%A') : $day['date']->format('D') }}</span>
                    <span class="pw-jump-date">{{ app()->getLocale() === 'fa' ? app_num(\Morilog\Jalali\Jalalian::fromCarbon($day['date'])->format('j')) : $day['date']->format('j') }}</span>
                    <span class="pw-jump-n">{{ app_num($day['items']->count()) }}</span>
                </a>
            @endforeach
        </nav>
        <div class="pw-board" id="pwBoard">
            @foreach($days as $day)
                <section class="pw-day{{ $day['isToday'] ? ' is-today' : '' }}" data-day="{{ $day['date']->toDateString() }}" id="pw-day-{{ $day['date']->toDateString() }}">
                    <div class="pw-day-head">
                        <div>
                            <div class="pw-day-name">{{ app()->getLocale() === 'fa' ? \Morilog\Jalali\Jalalian::fromCarbon($day['date'])->format('%A') : $day['date']->format('l') }}</div>
                            <div class="pw-day-date">{{ app()->getLocale() === 'fa' ? app_date($day['date']) : $day['date']->format('M j') }}</div>
                        </div>
                        <span class="pw-day-count" data-day-count>{{ app_num($day['items']->count()) }}</span>
                        @if($day['isToday'])<span class="pw-today-dot">{{ __('Today') }}</span>@endif
                        <a class="pw-mini-btn" href="{{ route('plans.day.index', ['date' => $day['date']->toDateString()]) }}" style="margin-inline-start:auto;">{{ __('Day details') }}</a>
                        <button type="button" class="pw-day-toggle" data-day-toggle aria-expanded="true" aria-label="{{ __('Collapse day') }}"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                    </div>
                    <div class="pw-day-body">
                        {{-- Fixed group order: every period band always renders in
                             config position (empty ones stay as drop targets),
                             so assigning an item never moves a section. --}}
                        @foreach($periodOrder as $pkey)
                            @php
                                $pmeta = $pkey === '__none' ? $periodMeta['__none'] : ($periodMeta[$pkey] ?? $periodMeta['__none']);
                                $pitems = $day['items']->filter(fn ($i) => ($i->period ?? '__none') === $pkey)->sortBy(fn ($i) => $i->start_time ? substr((string) $i->start_time, 0, 5) : '99:99')->values();
                            @endphp
                            <div>
                                <p class="pw-group-lbl" style="color:{{ $pmeta['color'] }};">
                                    <i class="bi {{ $pmeta['icon'] }}"></i> {{ $pmeta['label'] }}
                                </p>
                                <div class="pw-drop" data-date="{{ $day['date']->toDateString() }}" data-period="{{ $pkey === '__none' ? '' : $pkey }}">
                                    @foreach($pitems as $item)
                                        @include('plans.week._item', ['item' => $item])
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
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

<div id="pwToast" hidden style="position:fixed;bottom:18px;inset-inline:0;margin:0 auto;width:max-content;max-width:90vw;background:#0f172a;color:#fff;font-size:12.5px;font-weight:700;padding:10px 16px;border-radius:10px;z-index:120;box-shadow:0 8px 24px rgba(2,6,23,.25);" role="status"></div>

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
                <div id="pwTaskStats" style="font-size:12px;color:#475569;margin-top:6px;" hidden></div>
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
                    <label class="cu-label" for="pwStart">{{ __('Start') }}</label>
                    <input type="time" id="pwStart" class="cu-input">
                </div>
                <div class="pw-field">
                    <label class="cu-label" for="pwEnd">{{ __('End') }}</label>
                    <input type="time" id="pwEnd" class="cu-input">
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
            <p class="cu-hint" id="pwEstimateHint" style="display:none;color:#047857;font-weight:700;"></p>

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
@include('plans._estimate')
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var board = document.getElementById('pwBoard');
    if (!board) return;

    /* mobile accordion: today starts open, other days collapsed */
    var collapseDayMsg = @json(__('Collapse day'));
    var expandDayMsg = @json(__('Expand day'));
    board.querySelectorAll('.pw-day').forEach(function (sec) {
        var btn = sec.querySelector('[data-day-toggle]');
        if (!btn) return;
        btn.addEventListener('click', function () {
            var collapsed = sec.classList.toggle('is-collapsed');
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            btn.setAttribute('aria-label', collapsed ? expandDayMsg : collapseDayMsg);
            /* manual toggle never auto-closes others; just re-sync the ring */
            syncJumpActive();
        });
    });
    if (window.innerWidth <= 720) {
        board.querySelectorAll('.pw-day:not(.is-today)').forEach(function (sec) {
            sec.classList.add('is-collapsed');
            var btn = sec.querySelector('[data-day-toggle]');
            if (btn) { btn.setAttribute('aria-expanded', 'false'); btn.setAttribute('aria-label', expandDayMsg); }
        });
    }

    /* week strip: tapping a day opens ONLY it (others auto-close),
       then jumps to it. Manual accordion toggles stay independent. */
    document.querySelectorAll('.pw-jump a').forEach(function (a) {
        a.addEventListener('click', function () {
            var sec = document.querySelector(a.getAttribute('href'));
            if (!sec) return;
            board.querySelectorAll('.pw-day').forEach(function (s) {
                if (s !== sec && !s.classList.contains('is-collapsed')) {
                    s.classList.add('is-collapsed');
                    var b = s.querySelector('[data-day-toggle]');
                    if (b) { b.setAttribute('aria-expanded', 'false'); b.setAttribute('aria-label', expandDayMsg); }
                }
            });
            if (sec.classList.contains('is-collapsed')) {
                sec.classList.remove('is-collapsed');
                var btn = sec.querySelector('[data-day-toggle]');
                if (btn) { btn.setAttribute('aria-expanded', 'true'); btn.setAttribute('aria-label', collapseDayMsg); }
            }
            syncJumpActive();
        });
    });

    /* mobile ring rule: the ring follows the OPEN day in view —
       none open = none ringed; one open = it; many open = nearest to middle */
    function syncJumpActive() {
        if (window.innerWidth > 720) return;
        var open = [];
        board.querySelectorAll('.pw-day').forEach(function (s) {
            if (!s.classList.contains('is-collapsed')) open.push(s);
        });
        document.querySelectorAll('.pw-jump a.is-active').forEach(function (x) { x.classList.remove('is-active'); });
        if (!open.length) return;
        var pick = open[0];
        if (open.length > 1) {
            var mid = window.innerHeight / 2, best = null;
            open.forEach(function (s) {
                var r = s.getBoundingClientRect();
                var d = (r.top <= mid && r.bottom >= mid) ? 0 : Math.min(Math.abs(r.top - mid), Math.abs(r.bottom - mid));
                if (best === null || d < best) { best = d; pick = s; }
            });
        }
        var link = document.querySelector('.pw-jump a[href="#' + pick.id + '"]');
        if (link) link.classList.add('is-active');
    }

    /* week strip: highlight the day currently in view.
       Single-column (mobile) only: on wide boards every column is visible
       at once, so a last-wins observer would ring a random day. */
    if (window.innerWidth <= 720 && 'IntersectionObserver' in window) {
        var jumpObs = new IntersectionObserver(function () { syncJumpActive(); }, { rootMargin: '-35% 0px -55% 0px' });
        board.querySelectorAll('.pw-day').forEach(function (sec) { jumpObs.observe(sec); });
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
                if (res.body.cross_week || toPeriod !== fromPeriod) {
                    // Period change may auto-fit the clock/zone: reload for
                    // fresh values, then offer setting an exact time.
                    try { localStorage.setItem('pw-settime', itemId); } catch (_) {}
                    window.location.reload();
                    return;
                }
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
        var faDigits = document.documentElement.lang === 'fa';
        board.querySelectorAll('.pw-day').forEach(function (day) {
            var n = day.querySelectorAll('[data-item]').length;
            var badge = day.querySelector('[data-day-count]');
            if (badge) badge.textContent = faDigits ? Number(n).toLocaleString('fa-IR') : n;
            var jump = document.querySelector('.pw-jump a[href="#pw-day-' + day.dataset.date + '"] .pw-jump-n');
            if (jump) jump.textContent = faDigits ? Number(n).toLocaleString('fa-IR') : n;
        });
    }

    var failMsg = @json(__('Something went wrong. Please try again.'));

    function pwToast(msg) {
        var t = document.getElementById('pwToast');
        t.textContent = msg;
        t.hidden = false;
        clearTimeout(t._h);
        t._h = setTimeout(function () { t.hidden = true; }, 3200);
    }

    /* pending "set exact time" prompt after a period drop (survives reload) */
    var pwSetTimeMsg = @json(__('Moved. Set an exact time in this zone?'));
    var pwPending = null;
    try { pwPending = localStorage.getItem('pw-settime'); localStorage.removeItem('pw-settime'); } catch (_) {}
    if (pwPending) {
        var pwCard = document.querySelector('.pw-item[data-id="' + pwPending + '"]');
        var pwEdit = pwCard ? pwCard.querySelector('[data-action="edit"]') : null;
        if (pwEdit) { pwEdit.click(); pwToast(pwSetTimeMsg); }
    }

    /* today is always the selected day on load: the strip centers on its
       chip (all screens), and mobile lands on its column. */
    try { localStorage.removeItem('pw-selday'); } catch (_) {}
    var todayLink = document.querySelector('.pw-jump a.is-today');
    var landingSec = board.querySelector('.pw-day.is-today');
    if (todayLink) {
        document.querySelectorAll('.pw-jump a.is-active').forEach(function (x) { x.classList.remove('is-active'); });
        todayLink.classList.add('is-active');
        if ('scrollIntoView' in todayLink) {
            try { todayLink.scrollIntoView({ block: 'nearest', inline: 'center' }); } catch (_) {}
        }
    }
    if (!pwPending && window.innerWidth <= 720 && landingSec && 'scrollIntoView' in landingSec) {
        try { landingSec.scrollIntoView(); } catch (_) {}
    }
    syncJumpActive();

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
    var startInput = document.getElementById('pwStart');
    var endInput = document.getElementById('pwEnd');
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
        startInput.value = '';
        endInput.value = '';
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
                        chosenBox.hidden = true;
                        resultsBox.innerHTML = '';
                        var statsBox = document.getElementById('pwTaskStats');
                        if (statsBox) {
                            statsBox.hidden = false;
                            statsBox.textContent = @json(__('Loading plan stats…'));
                            fetch('/plans/tasks/' + t.id + '/split/preview?mode=parts_count&parts_count=2', {
                                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            }).then(function (r) { return r.json(); }).then(function (j) {
                                if (!j.ok) { statsBox.hidden = true; return; }
                                var s = j.stats || {};
                                var fmt = function (v) { return (v === null || v === undefined) ? '–' : v; };
                                statsBox.textContent = @json(__('Planned')) + ': ' + fmt(s.planned_pages) + ' · ' + @json(__('Scheduled')) + ': ' + fmt(s.scheduled_pages) + ' · ' + @json(__('Done')) + ': ' + fmt(s.done_pages) + ' · ' + @json(__('Unscheduled')) + ': ' + fmt(s.unscheduled_pages);
                            }).catch(function () { statsBox.hidden = true; });
                        }
                        if (window.TaskEstimate) {
                            window.TaskEstimate.fetch(t.id).then(function (est) {
                                if (!est || !est.ok) return;
                                window.TaskEstimate.fillInto({
                                    minutesInput: minutesInput,
                                    qtyInput: qtyInput,
                                    unitInput: qtyUnitInput,
                                    hintEl: document.getElementById('pwEstimateHint'),
                                }, est);
                                if (est.needs_input) {
                                    window.TaskEstimate.askForInputs(t.id, est.unit_label).then(function (got) {
                                        if (!got) return;
                                        if (got.minutes) minutesInput.value = Math.round(got.minutes);
                                        if (got.volume) qtyInput.value = got.volume;
                                    });
                                }
                            }).catch(function () {});
                        }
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

    // Re-estimate minutes when the quantity changes (split parts).
    var qtyTimer = null;
    qtyInput.addEventListener('input', function () {
        if (!chosenTaskId || !window.TaskEstimate) return;
        clearTimeout(qtyTimer);
        qtyTimer = setTimeout(function () {
            var q = qtyInput.value === '' ? null : parseFloat(qtyInput.value);
            if (q === null || isNaN(q)) return;
            window.TaskEstimate.fetch(chosenTaskId, q).then(function (est) {
                if (!est || !est.ok || est.minutes === null || est.minutes === undefined) return;
                minutesInput.value = est.minutes;
                var hint = document.getElementById('pwEstimateHint');
                if (hint && est.source) { hint.textContent = est.reason || ''; hint.style.display = ''; }
            }).catch(function () {});
        }, 400);
    });

    document.getElementById('pwSave').addEventListener('click', function () {
        var payload = {
            date: dateInput.value,
            period: periodSel.value === '' ? null : periodSel.value,
            start_time: startInput.value === '' ? null : startInput.value,
            end_time: endInput.value === '' ? null : endInput.value,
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
            if (editingId) { window.location.reload(); return; }
            // Insert the new card without a full reload, then refresh the goal card.
            try {
                if (res.body.html) {
                    var day = res.body.item ? res.body.item.date : payload.date;
                    var period = res.body.item ? (res.body.item.period || '') : (payload.period || '');
                    var zone = document.querySelector('.pw-drop[data-date="' + day + '"][data-period="' + period + '"]');
                    if (zone) {
                        zone.insertAdjacentHTML('beforeend', res.body.html);
                        var badge = document.querySelector('[data-day="' + day + '"] [data-day-count]');
                        if (badge) badge.textContent = String(zone.querySelectorAll('[data-item]').length);
                    }
                }
            } catch (e) { /* fall through to card refresh */ }
            closeModals();
            resetForm();
            refreshGoalCard();
        });
    });

    function refreshGoalCard() {
        var url = @json(route('goals.weeks.card', ['weekStart' => '__WS__'])).replace('__WS__', weekStart);
        fetch(url, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j || !j.ok || !j.html) { window.location.reload(); return; }
            document.querySelectorAll('[data-goal-card]').forEach(function (el) {
                var tmp = document.createElement('div');
                tmp.innerHTML = j.html;
                var fresh = tmp.firstElementChild;
                if (fresh) {
                    el.replaceWith(fresh);
                    if (window.wireGoalCard) window.wireGoalCard(fresh);
                }
            });
        }).catch(function () { window.location.reload(); });
    }

    /* ── Card actions (delegated) ── */
    board.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-action]');
        if (!btn) return;
        var card = btn.closest('[data-item]');
        var id = card.dataset.id;

        if (btn.dataset.action === 'workout-skip') {
            if (!confirm(@json(__('Mark this workout as not done for this day?')))) return;
            del(@json(route('plans.items.destroy', ['item' => '__ID__'])).replace('__ID__', id)).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                // Workout cancel keeps history (cancelled, not deleted) — reload
                // so the Skipped chip + session state render correctly.
                window.location.reload();
            });
            return;
        }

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
            startInput.value = card.dataset.startTime || '';
            endInput.value = card.dataset.endTime || '';
            minutesInput.value = card.dataset.expectedMinutes || '';
            qtyInput.value = card.dataset.expectedQuantity || '';
            qtyUnitInput.value = card.dataset.quantityUnit || '';
            openModal();
        }
    });
});
</script>
@endpush
