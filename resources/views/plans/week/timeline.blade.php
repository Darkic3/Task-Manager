@extends('layouts.app')

@section('title', __('Weekly Planning'))

@push('styles')
<style>
.main-content { padding: 18px 20px 60px; background: #f8fafc; min-height: 100vh; }
.pe-hero { background: linear-gradient(135deg, #059669 0%, #0d9488 55%, #0891b2 100%); border-radius: 16px; padding: 20px 24px; margin-bottom: 16px; position: relative; overflow: hidden; color: #fff; box-shadow: 0 8px 20px rgba(5,150,105,.25); }
.pe-hero-top { display: flex; align-items: center; gap: 14px; position: relative; z-index: 1; flex-wrap: wrap; }
.pe-hero-ico { width: 48px; height: 48px; border-radius: 14px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 22px; background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.25); }
.pe-hero-title { font-weight: 800; font-size: 20px; margin: 0; }
.pe-hero-sub { font-size: 12.5px; opacity: .88; margin: 2px 0 0; font-weight: 500; }
.pe-hero-week { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-top: 14px; position: relative; z-index: 1; background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.2); border-radius: 12px; padding: 10px 14px; }
.pe-hero-range { display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 800; }
.pe-week-badge { font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .6px; background: #fef08a; color: #713f12; border-radius: 20px; padding: 3px 12px; }
.pe-hero-nav { display: flex; gap: 6px; margin-inline-start: auto; flex-wrap: wrap; }
.pe-glass-btn { padding: 6px 13px; border-radius: 8px; font-size: 12px; font-weight: 700; color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 5px; background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.3); white-space: nowrap; }
.pe-glass-btn:hover { background: rgba(255,255,255,.28); color: #fff; }
.pe-glass-btn.solid { background: #fff; color: #047857; border-color: #fff; }
.pe-exp-strip { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 6px; margin-bottom: 14px; scrollbar-width: thin; }
.pe-exp-chip { flex-shrink: 0; background: white; border: 1px solid #e2e8f0; border-radius: 11px; padding: 7px 13px; font-size: 12px; color: #334155; display: flex; align-items: center; gap: 8px; }
.pe-exp-chip strong { font-weight: 800; color: #0f172a; }
.pe-exp-chip .u { color: #94a3b8; font-weight: 600; }
.pe-exp-manage { flex-shrink: 0; display: inline-flex; align-items: center; gap: 6px; border: 1.5px dashed #94a3b8; border-radius: 11px; padding: 7px 13px; font-size: 12px; font-weight: 700; color: #059669; text-decoration: none; background: transparent; }
.pe-exp-manage:hover { border-color: #059669; background: #ecfdf5; }
.pe-empty { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 34px 20px; text-align: center; color: #64748b; font-size: 13px; }
.wk-sum { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
.wk-stat { display: flex; align-items: center; gap: 8px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 8px 14px; font-size: 12px; color: #64748b; font-weight: 600; }
.wk-stat strong { font-size: 15px; color: #0f172a; font-weight: 800; }
.wk-scroll { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 14px; background: #fff; }
.wk-grid { display: grid; min-width: 1180px; }
.wk-row { display: contents; }
.wk-head, .wk-label, .wk-cell { padding: 8px 10px; border-bottom: 1px solid #f1f5f9; font-size: 12px; min-width: 0; }
.wk-head { background: #f8fafc; font-weight: 800; color: #0f172a; text-align: center; }
.wk-head.is-today { background: #ecfdf5; }
.wk-head .d { display: block; font-size: 11px; font-weight: 600; color: #94a3b8; }
.wk-head .m { display: block; font-size: 11px; font-weight: 700; color: #475569; margin-top: 2px; }
.wk-label { background: #f8fafc; font-weight: 800; color: #334155; position: sticky; inset-inline-start: 0; z-index: 2; display: flex; align-items: center; gap: 6px; }
.wk-label .t { font-size: 11px; font-weight: 600; color: #94a3b8; display: block; }
.wk-cell { min-height: 74px; cursor: pointer; }
.wk-cell:hover { background: #f8fafc; }
.wk-cell.is-today { background: #f0fdf4; }
.wk-cell.dim { opacity: .45; background: repeating-linear-gradient(45deg, #f8fafc, #f8fafc 6px, #f1f5f9 6px, #f1f5f9 12px); cursor: default; }
.wk-cell.wk-over { outline: 2px dashed #059669; outline-offset: -2px; background: #ecfdf5; }
.wk-chip { display: inline-flex; align-items: center; gap: 4px; font-size: 11px; font-weight: 700; background: #eef2f7; color: #334155; border-radius: 10px; padding: 2px 8px; margin: 1px 2px; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; cursor: grab; }
.wk-chip.is-done { background: #dcfce7; color: #15803d; text-decoration: line-through; }
.wk-add { border: 1px dashed #cbd5e1; background: transparent; border-radius: 8px; font-size: 11px; font-weight: 700; color: #64748b; padding: 3px 10px; cursor: pointer; margin-top: 4px; }
.wk-add:hover { border-color: #059669; color: #059669; }
@media(max-width:640px){ .wk-stat{flex:1 1 30%;} }
</style>
@endpush

@section('content')
<div class="main-content">
@php
$hm = fn($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);
$tw = $timelineWeek;
$todayKey = today()->toDateString();
$weekPlanned = 0; $weekDone = 0; $weekUnplanned = 0;
$weekGoals = ['aligned' => 0, 'neutral' => 0, 'leak' => 0, 'unclassified' => 0];
foreach ($tw['days'] as $d) { $weekPlanned += $d['summary']['planned_minutes']; $weekDone += $d['summary']['done_minutes']; $weekUnplanned += $d['summary']['unplanned_minutes']; foreach ($weekGoals as $g => $v) { $weekGoals[$g] += $d['summary']['by_goal_class'][$g] ?? 0; } }
$dayKeys = array_keys($tw['days']);
@endphp

    <div class="pe-hero">
        <div class="pe-hero-top">
            <div class="pe-hero-ico"><i class="bi bi-calendar-week"></i></div>
            <div>
                <h1 class="pe-hero-title">{{ __('Weekly Planning') }}</h1>
                <p class="pe-hero-sub">{{ __('A zone-by-week overview — tap a cell to open the day') }}</p>
            </div>
        </div>
        <div class="pe-hero-week">
            <span class="pe-hero-range"><i class="bi bi-calendar-week"></i> {{ $weekLabel }}</span>
            @if($isCurrentWeek)
                <span class="pe-week-badge">{{ __('Current week') }}</span>
            @endif
            <div class="pe-hero-nav">
                <a class="pe-glass-btn" href="{{ route('plans.week.index', ['weekStart' => $prevWeek->toDateString()]) }}">{{ __('Prev week') }}</a>
                @unless($isCurrentWeek)
                    <a class="pe-glass-btn solid" href="{{ route('plans.week.index') }}">{{ __('Current week') }}</a>
                @endunless
                <a class="pe-glass-btn" href="{{ route('plans.week.index', ['weekStart' => $nextWeek->toDateString()]) }}">{{ __('Next week') }}</a>
                <a class="pe-glass-btn" href="{{ route('plans.expectations.index', ['weekStart' => $week->toDateString()]) }}">{{ __('Weekly Expectations') }}</a>
                <a class="pe-glass-btn" href="{{ route('plans.day.index') }}">{{ __('Daily Execution') }}</a>
                <a class="pe-glass-btn" href="{{ route('plans.needs.index') }}">
                    {{ __('Needs Attention') }}
                    @if($pendingPastCount > 0)
                        <span class="pe-week-badge">{{ app_num($pendingPastCount) }}</span>
                    @endif
                </a>
            </div>
        </div>
    </div>

    @if(!$plan)
        <div class="pe-empty">
            <p>{{ __('No plan exists for this week yet.') }}</p>
            <form action="{{ route('plans.weeks.store') }}" method="POST">
                @csrf
                <input type="hidden" name="week_start" value="{{ $week->toDateString() }}">
                <button type="submit" style="padding:8px 22px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;">{{ __('Create weekly plan') }}</button>
            </form>
        </div>
    @else
        <div class="pe-exp-strip">
            @foreach($expectations as $exp)
                <span class="pe-exp-chip"><i class="bi bi-bullseye" style="color:#059669;"></i><strong>{{ $exp->title }}</strong><span>{{ app_num(rtrim(rtrim(number_format((float) $exp->target_value, 2, '.', ''), '0'), '.')) }} <span class="u">{{ $exp->unit ?? '' }}</span></span></span>
            @endforeach
            <span class="pe-exp-chip" style="border-style:dashed;"><i class="bi bi-stopwatch" style="color:#64748b;"></i> {{ __(':min min planned', ['min' => app_num($plannedMinutes)]) }}</span>
            <a class="pe-exp-manage" href="{{ route('plans.expectations.index', ['weekStart' => $week->toDateString()]) }}">{{ __('Manage expectations') }}</a>
        </div>

        <div class="wk-sum">
            <div class="wk-stat">{{ __('Planned') }} <strong>{{ $hm($weekPlanned) }}</strong></div>
            <div class="wk-stat">{{ __('Done') }} <strong>{{ $hm($weekDone) }}</strong></div>
            <div class="wk-stat">{{ __('Unplanned') }} <strong>{{ $hm($weekUnplanned) }}</strong></div>
            @if($weekGoals['leak'] > 0)<div class="wk-stat"><span style="width:9px;height:9px;border-radius:50%;background:#d9a441;display:inline-block;"></span> {{ __('Off track') }} <strong>{{ $hm($weekGoals['leak']) }}</strong></div>@endif
        </div>

        <div class="wk-scroll">
            <div class="wk-grid" style="grid-template-columns: 168px repeat(7, minmax(150px, 1fr));">
                <div class="wk-row">
                    <div class="wk-head" style="position:sticky;inset-inline-start:0;z-index:2;"></div>
                    @foreach($dayKeys as $dk)
                        @php $dd = $tw['days'][$dk]; $isT = $dk === $todayKey; $cap = array_sum(array_map(fn($z) => $z['capacity_minutes'] ?? 0, $dd['zones'])); @endphp
                        <div class="wk-head{{ $isT ? ' is-today' : '' }}">
                            {{ app()->getLocale() === 'fa' ? \Morilog\Jalali\Jalalian::fromDateTime($dk)->format('%A') : \Carbon\Carbon::parse($dk)->format('l') }}
                            <span class="d">{{ app()->getLocale() === 'fa' ? app_date($dk) : \Carbon\Carbon::parse($dk)->format('M j') }}</span>
                            <span class="m">{{ $hm($dd['summary']['planned_minutes']) }} / {{ $hm($cap) }}</span>
                        </div>
                    @endforeach
                </div>
                @foreach($zoneTemplate as $zt)
                    <div class="wk-row">
                        <div class="wk-label"><span><span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:{{ $zt->color ?? '#94a3b8' }};margin-inline-end:6px;"></span>{{ $zt->name }}<span class="t">{{ $zt->start_time ? substr((string) $zt->start_time, 0, 5).'–'.substr((string) $zt->end_time, 0, 5) : '' }}</span></span></div>
                        @foreach($dayKeys as $dk)
                            @php $bucket = collect($tw['days'][$dk]['zones'])->firstWhere('id', $zt->id); @endphp
                            @include('plans.week._cell', ['bucket' => $bucket, 'zone' => $zt, 'dateKey' => $dk, 'weekStart' => $week, 'hm' => $hm, 'isToday' => $dk === $todayKey])
                        @endforeach
                    </div>
                @endforeach
                <div class="wk-row">
                    <div class="wk-label"><span>{{ __('No zone') }}</span></div>
                    @foreach($dayKeys as $dk)
                        @include('plans.week._cell', ['bucket' => ['zone' => null, 'rows' => $tw['days'][$dk]['unzoned'], 'planned_minutes' => 0, 'actual_minutes' => 0, 'item_count' => count($tw['days'][$dk]['unzoned']), 'unplanned_minutes' => array_sum(array_map(fn($r) => $r['actual_minutes'], $tw['days'][$dk]['unzoned']))], 'zone' => null, 'dateKey' => $dk, 'weekStart' => $week, 'hm' => $hm, 'isToday' => $dk === $todayKey])
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var failMsg = @json(__('Something went wrong. Please try again.'));
    function post(url, data) {
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(data || {}) })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    /* cell click opens the day (unless interacting with controls) */
    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-toggle-form]');
        if (t) { var f = document.getElementById(t.getAttribute('data-toggle-form')); if (f) f.hidden = !f.hidden; return; }
        var cell = e.target.closest('[data-cell-href]');
        if (!cell) return;
        if (e.target.closest('button,form,a,input,select,textarea,[draggable="true"]')) return;
        location.href = cell.getAttribute('data-cell-href');
    });

    /* drag chips across cells */
    var dragged = null;
    document.addEventListener('dragstart', function (e) {
        var chip = e.target.closest ? e.target.closest('[data-chip-item]') : null;
        if (!chip) return;
        dragged = chip;
        try { e.dataTransfer.setData('text/plain', chip.dataset.chipItem); e.dataTransfer.effectAllowed = 'move'; } catch (_) {}
    });
    document.addEventListener('dragend', function () {
        dragged = null;
        document.querySelectorAll('.wk-cell.wk-over').forEach(function (el) { el.classList.remove('wk-over'); });
    });
    document.querySelectorAll('[data-cell-date]').forEach(function (cell) {
        if (cell.hasAttribute('data-cell-locked')) return;
        cell.addEventListener('dragover', function (e) { e.preventDefault(); cell.classList.add('wk-over'); });
        cell.addEventListener('dragleave', function () { cell.classList.remove('wk-over'); });
        cell.addEventListener('drop', function (e) {
            e.preventDefault();
            cell.classList.remove('wk-over');
            if (!dragged) return;
            var zone = cell.getAttribute('data-cell-zone');
            post(@json(route('plans.items.move', ['item' => '__ID__'])).replace('__ID__', dragged.dataset.chipItem), {
                date: cell.getAttribute('data-cell-date'),
                to_zone_id: zone === '' ? null : parseInt(zone, 10),
            }).then(function (res) {
                if (!res.body.ok) { alert(failMsg); }
                location.reload();
            });
        });
    });

    /* quick add forms */
    document.addEventListener('submit', function (e) {
        var form = e.target.closest('form[data-json]');
        if (!form) return;
        e.preventDefault();
        var data = {};
        new FormData(form).forEach(function (v, k) { if (k !== '_token') data[k] = v === '' ? null : v; });
        post(form.action, data).then(function (res) {
            if (!res.body.ok) { alert(failMsg); return; }
            location.reload();
        });
    });
});
</script>
@endpush
