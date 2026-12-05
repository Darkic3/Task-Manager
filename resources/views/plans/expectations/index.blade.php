@extends('layouts.app')

@section('title', __('Weekly Expectations'))

@push('styles')
<style>
.main-content { padding: 18px 20px 60px; background: #f8fafc; min-height: 100vh; }

/* ── Hero header ── */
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
.pe-hero-top { display: flex; align-items: center; gap: 14px; position: relative; z-index: 1; }
.pe-hero-ico {
    width: 48px; height: 48px; border-radius: 14px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; font-size: 22px;
    background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.25);
    backdrop-filter: blur(4px);
}
.pe-hero-title { font-weight: 800; font-size: 20px; margin: 0; letter-spacing: -.01em; }
.pe-hero-sub   { font-size: 12.5px; opacity: .88; margin: 2px 0 0; font-weight: 500; }
.pe-hero-week {
    display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
    margin-top: 14px; position: relative; z-index: 1;
    background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.2);
    border-radius: 12px; padding: 10px 14px; backdrop-filter: blur(4px);
}
.pe-hero-range { display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 800; }
.pe-hero-range i { font-size: 16px; opacity: .9; }
.pe-week-badge {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .6px;
    background: #fef08a; color: #713f12; border-radius: 20px; padding: 3px 12px;
    box-shadow: 0 0 12px rgba(254,240,138,.6);
}
.pe-hero-nav { display: flex; gap: 6px; margin-inline-start: auto; }
.pe-glass-btn {
    padding: 6px 13px; border-radius: 8px; font-size: 12px; font-weight: 700;
    color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;
    background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.3);
    transition: background .15s;
    white-space: nowrap;
}
.pe-glass-btn:hover { background: rgba(255,255,255,.28); color: #fff; }
.pe-glass-btn.solid { background: #fff; color: #047857; border-color: #fff; }
.pe-glass-btn.solid:hover { background: #ecfdf5; color: #065f46; }

/* ── Summary tiles ── */
.pe-summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 16px; }
@media(max-width:900px) { .pe-summary { grid-template-columns: repeat(2, 1fr); } }
.pe-stat {
    background: white; border: 1px solid #e2e8f0; border-radius: 14px;
    padding: 12px 14px; display: flex; align-items: center; gap: 11px;
    box-shadow: 0 1px 3px rgba(15,23,42,.05);
}
.pe-stat-ico {
    width: 38px; height: 38px; border-radius: 11px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; font-size: 17px;
}
.pe-stat-ico.total    { background: #ecfdf5; color: #059669; }
.pe-stat-ico.duration { background: #dbeafe; color: #1d4ed8; }
.pe-stat-ico.quantity { background: #fef3c7; color: #b45309; }
.pe-stat-ico.frequency{ background: #dcfce7; color: #15803d; }
.pe-stat-ico.completion{background:#ede9fe; color: #6d28d9; }
.pe-stat-num { font-size: 17px; font-weight: 800; color: #0f172a; line-height: 1.1; }
.pe-stat-num small { font-size: 11px; font-weight: 600; color: #94a3b8; }
.pe-stat-lbl { font-size: 11px; font-weight: 600; color: #64748b; }

/* ── Expectation cards ── */
.pe-section-head {
    display: flex; align-items: center; gap: 8px; margin: 0 2px 10px;
    font-size: 13px; font-weight: 800; color: #334155;
}
.pe-section-head .count {
    background: #e2e8f0; color: #475569; border-radius: 20px;
    font-size: 11px; font-weight: 700; padding: 1px 10px;
}
.pe-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px; }
@media(max-width:768px) { .pe-grid { grid-template-columns: 1fr; } }
.pe-card {
    background: white; border: 1px solid #e2e8f0; border-radius: 14px;
    padding: 14px 16px; display: flex; gap: 12px; align-items: flex-start;
    box-shadow: 0 1px 3px rgba(15,23,42,.04);
    transition: transform .15s, box-shadow .15s, border-color .15s;
    position: relative; overflow: hidden;
}
.pe-card::before {
    content: ''; position: absolute; inset-inline-start: 0; top: 0; bottom: 0; width: 4px;
    background: var(--pe-accent, #059669);
}
.pe-card:hover { transform: translateY(-2px); box-shadow: 0 10px 22px -12px rgba(15,23,42,.25); border-color: #cbd5e1; }
.pe-card.duration   { --pe-accent: #2563eb; }
.pe-card.quantity   { --pe-accent: #d97706; }
.pe-card.frequency  { --pe-accent: #16a34a; }
.pe-card.completion { --pe-accent: #7c3aed; }
.pe-card-ico {
    width: 42px; height: 42px; border-radius: 12px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; font-size: 19px;
}
.pe-card.duration   .pe-card-ico { background: #dbeafe; color: #1d4ed8; }
.pe-card.quantity   .pe-card-ico { background: #fef3c7; color: #b45309; }
.pe-card.frequency  .pe-card-ico { background: #dcfce7; color: #15803d; }
.pe-card.completion .pe-card-ico { background: #ede9fe; color: #6d28d9; }
.pe-card-main { flex: 1; min-width: 0; }
.pe-card-title { font-size: 14px; font-weight: 800; color: #0f172a; margin: 0 0 3px; }
.pe-card-meta { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.pe-metric {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .5px;
    border-radius: 20px; padding: 2px 10px; white-space: nowrap;
}
.pe-metric.duration   { background: #dbeafe; color: #1d4ed8; }
.pe-metric.quantity   { background: #fef3c7; color: #92400e; }
.pe-metric.frequency  { background: #dcfce7; color: #166534; }
.pe-metric.completion { background: #ede9fe; color: #5b21b6; }
.pe-card-cat { font-size: 11px; color: #94a3b8; font-weight: 600; }
.pe-card-target { text-align: end; flex-shrink: 0; }
.pe-card-target .num { font-size: 22px; font-weight: 800; color: #0f172a; line-height: 1; }
.pe-card-target .unit { font-size: 11px; font-weight: 600; color: #94a3b8; }
.pe-actions { display: flex; gap: 6px; margin-top: 8px; justify-content: flex-end; }
.pe-icon-btn {
    width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; color: #64748b;
    font-size: 13px; cursor: pointer; text-decoration: none; transition: all .15s;
}
.pe-icon-btn:hover { border-color: #6ee7b7; color: #059669; background: #ecfdf5; }
.pe-icon-btn.danger:hover { border-color: #fca5a5; color: #dc2626; background: #fef2f2; }

/* ── Empty states ── */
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
.pe-empty p { margin: 0 0 12px; font-weight: 600; }

/* ── Form ── */
.pe-layout { display: grid; grid-template-columns: 1fr 260px; gap: 12px; align-items: start; }
@media(max-width:900px) { .pe-layout { grid-template-columns: 1fr; } }
.pe-form-card {
    background: white; border: 1px solid #e2e8f0; border-radius: 14px;
    overflow: hidden; margin-bottom: 16px; box-shadow: 0 1px 3px rgba(15,23,42,.04);
}
.pe-form-head {
    padding: 12px 18px; background: linear-gradient(135deg, #f0fdf4, #ecfeff);
    border-bottom: 1px solid #e2e8f0; font-size: 13.5px; font-weight: 800; color: #0f172a;
    display: flex; align-items: center; gap: 8px;
}
.pe-form-head i { color: #059669; }
.pe-form-body { padding: 18px; }
.cu-field { margin-bottom: 14px; }
.cu-field:last-child { margin-bottom: 0; }
.cu-label { display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 5px; }
.cu-input {
    width: 100%; border: 1.5px solid #e2e8f0; border-radius: 9px;
    padding: 8px 12px; font-size: 13px; color: #0f172a; background: white;
    transition: border-color .15s, box-shadow .15s;
}
.cu-input:focus { outline: none; border-color: #059669; box-shadow: 0 0 0 3px rgba(5,150,105,.14); }
.cu-input.is-invalid { border-color: #dc2626; }
.cu-err  { font-size: 11px; color: #dc2626; margin-top: 3px; }
.cu-hint { font-size: 11px; color: #94a3b8; margin-top: 4px; }
.cu-field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
@media(max-width:500px) { .cu-field-row { grid-template-columns: 1fr; } }

/* Metric tiles */
.pe-tiles { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
@media(max-width:500px) { .pe-tiles { grid-template-columns: repeat(2, 1fr); } }
.pe-tile input { display: none; }
.pe-tile label {
    display: flex; flex-direction: column; align-items: center; gap: 5px;
    padding: 11px 6px; border: 2px solid #e2e8f0; border-radius: 11px;
    font-size: 11.5px; font-weight: 700; color: #64748b; cursor: pointer;
    transition: all .15s; text-align: center;
}
.pe-tile label i { font-size: 19px; }
.pe-tile.duration label i  { color: #2563eb; }
.pe-tile.quantity label i  { color: #d97706; }
.pe-tile.frequency label i { color: #16a34a; }
.pe-tile.completion label i{ color: #7c3aed; }
.pe-tile input:checked + label.duration   { border-color: #2563eb; background: #eff6ff; color: #1e40af; box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
.pe-tile input:checked + label.quantity   { border-color: #d97706; background: #fffbeb; color: #92400e; box-shadow: 0 0 0 3px rgba(217,119,6,.12); }
.pe-tile input:checked + label.frequency  { border-color: #16a34a; background: #f0fdf4; color: #166534; box-shadow: 0 0 0 3px rgba(22,163,74,.12); }
.pe-tile input:checked + label.completion { border-color: #7c3aed; background: #f5f3ff; color: #5b21b6; box-shadow: 0 0 0 3px rgba(124,58,237,.12); }
.pe-metric-hint {
    display: flex; gap: 7px; align-items: flex-start; margin-top: 8px;
    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 9px;
    padding: 8px 11px; font-size: 11.5px; color: #64748b; font-weight: 600;
}
.pe-metric-hint i { color: #059669; }

.cu-action-bar { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; }
.cu-btn-cancel {
    padding: 8px 16px; border: 1.5px solid #e2e8f0; border-radius: 9px;
    background: white; font-size: 13px; font-weight: 700; color: #64748b; text-decoration: none;
}
.cu-btn-cancel:hover { border-color: #cbd5e1; color: #0f172a; }
.cu-btn-save {
    padding: 8px 22px; background: linear-gradient(135deg, #059669, #0d9488);
    border: none; color: white; border-radius: 9px; font-size: 13px; font-weight: 700;
    cursor: pointer; box-shadow: 0 4px 10px -4px rgba(5,150,105,.5);
}
.cu-btn-save:hover { filter: brightness(1.07); }

/* Side helper */
.pe-side {
    background: white; border: 1px solid #e2e8f0; border-radius: 14px;
    overflow: hidden; position: sticky; top: 12px;
}
.pe-side-head { padding: 10px 14px; background: #f8fafc; border-bottom: 1px solid #f1f5f9; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .7px; color: #94a3b8; }
.pe-side-item { display: flex; gap: 9px; padding: 10px 14px; border-bottom: 1px solid #f8fafc; font-size: 11.5px; color: #64748b; line-height: 1.6; }
.pe-side-item:last-child { border-bottom: none; }
.pe-side-item i { color: #059669; flex-shrink: 0; margin-top: 2px; }
.pe-side-item strong { color: #0f172a; }
</style>
@endpush

@section('content')
<div class="main-content">

    {{-- Hero --}}
    <div class="pe-hero">
        <div class="pe-hero-top">
            <div class="pe-hero-ico"><i class="bi bi-bullseye"></i></div>
            <div>
                <h1 class="pe-hero-title">{{ __('Weekly Expectations') }}</h1>
                <p class="pe-hero-sub">{{ __('Measurable targets for one week — duration and quantity stay independent') }}</p>
            </div>
        </div>
        <div class="pe-hero-week">
            <span class="pe-hero-range"><i class="bi bi-calendar-week"></i> {{ $weekLabel }}</span>
            @if($isCurrentWeek)
                <span class="pe-week-badge">{{ __('Current week') }}</span>
            @endif
            <div class="pe-hero-nav">
                <a class="pe-glass-btn" href="{{ route('plans.expectations.index', ['weekStart' => $prevWeek->toDateString()]) }}">
                    <i class="bi bi-chevron-left"></i> {{ __('Prev week') }}
                </a>
                @unless($isCurrentWeek)
                    <a class="pe-glass-btn solid" href="{{ route('plans.expectations.index') }}">{{ __('Current week') }}</a>
                @endunless
                <a class="pe-glass-btn" href="{{ route('plans.expectations.index', ['weekStart' => $nextWeek->toDateString()]) }}">
                    {{ __('Next week') }} <i class="bi bi-chevron-right"></i>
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
                <button type="submit" class="cu-btn-save">
                    <i class="bi bi-plus-lg"></i> {{ __('Create weekly plan') }}
                </button>
            </form>
        </div>
    @else
        {{-- Summary tiles --}}
        <div class="pe-summary">
            <div class="pe-stat">
                <div class="pe-stat-ico total"><i class="bi bi-list-check"></i></div>
                <div>
                    <div class="pe-stat-num">{{ app_num($expectations->count()) }}</div>
                    <div class="pe-stat-lbl">{{ __('expectations') }}</div>
                </div>
            </div>
            @php
                $tileIcons = ['duration' => 'bi-stopwatch', 'quantity' => 'bi-layers', 'frequency' => 'bi-arrow-repeat', 'completion' => 'bi-check2-circle'];
            @endphp
            @foreach(['duration', 'quantity', 'frequency', 'completion'] as $metric)
                @if($expectations->where('metric_type', $metric)->isNotEmpty())
                    <div class="pe-stat">
                        <div class="pe-stat-ico {{ $metric }}"><i class="bi {{ $tileIcons[$metric] }}"></i></div>
                        <div>
                            <div class="pe-stat-num">{{ app_num(rtrim(rtrim(number_format($expectations->where('metric_type', $metric)->sum('target_value'), 2, '.', ''), '0'), '.')) }}
                                <small>{{ $expectations->where('metric_type', $metric)->first()->unit ?? '' }}</small>
                            </div>
                            <div class="pe-stat-lbl">{{ __($metric) }}</div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>

        {{-- Cards --}}
        @if($expectations->isNotEmpty())
            <p class="pe-section-head">
                <i class="bi bi-grid"></i> {{ __('Weekly Expectations') }}
                <span class="count">{{ app_num($expectations->count()) }}</span>
            </p>
            <div class="pe-grid">
                @php
                    $cardIcons = ['duration' => 'bi-stopwatch', 'quantity' => 'bi-layers', 'frequency' => 'bi-arrow-repeat', 'completion' => 'bi-check2-circle'];
                @endphp
                @foreach($expectations as $exp)
                    <div class="pe-card {{ $exp->metric_type }}">
                        <div class="pe-card-ico"><i class="bi {{ $cardIcons[$exp->metric_type] ?? 'bi-bullseye' }}"></i></div>
                        <div class="pe-card-main">
                            <p class="pe-card-title">{{ $exp->title }}</p>
                            <div class="pe-card-meta">
                                <span class="pe-metric {{ $exp->metric_type }}">{{ __($exp->metric_type) }}</span>
                                @if($exp->category)<span class="pe-card-cat">{{ $exp->category }}</span>@endif
                            </div>
                        </div>
                        <div class="pe-card-target">
                            <div class="num">{{ app_num(rtrim(rtrim(number_format((float) $exp->target_value, 2, '.', ''), '0'), '.')) }}</div>
                            <div class="unit">{{ $exp->unit ?? '' }}</div>
                            @if(array_key_exists($exp->id, ($actuals ?? [])) && ($actuals[$exp->id] ?? null) !== null)
                                <div class="unit" style="color:#047857;font-weight:800;">{{ __('Actual') }}: {{ app_num($actuals[$exp->id]) }}</div>
                            @endif
                            <div class="pe-actions">
                                <a class="pe-icon-btn"
                                   href="{{ route('plans.expectations.index', ['weekStart' => $week->toDateString(), 'edit' => $exp->id]) }}"
                                   title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></a>
                                <form action="{{ route('plans.expectations.destroy', $exp) }}" method="POST"
                                      onsubmit="return confirmSwal(this, {{ json_encode(__('Delete this expectation?')) }});">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="pe-icon-btn danger" title="{{ __('Delete') }}">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="pe-empty">
                <div class="pe-empty-ico"><i class="bi bi-bullseye"></i></div>
                <p>{{ __('No expectations yet — add the first target below.') }}</p>
            </div>
        @endif

        {{-- Form + helper --}}
        <div class="pe-layout">
            <div class="pe-form-card">
                <div class="pe-form-head">
                    <i class="bi {{ $editing ? 'bi-pencil-square' : 'bi-plus-circle' }}"></i>
                    {{ $editing ? __('Edit expectation') : __('Add expectation') }}
                </div>
                <div class="pe-form-body">
                    <form action="{{ $editing ? route('plans.expectations.update', $editing) : route('plans.expectations.store') }}" method="POST">
                        @csrf
                        @if($editing) @method('PUT') @endif
                        @unless($editing)
                            <input type="hidden" name="week_start" value="{{ $week->toDateString() }}">
                        @endunless

                        <div class="cu-field-row">
                            <div class="cu-field" style="margin-bottom:12px;">
                                <label for="pe_title" class="cu-label">{{ __('Title') }} <span style="color:#dc2626;">*</span></label>
                                <input type="text" id="pe_title" name="title"
                                       class="cu-input @error('title') is-invalid @enderror"
                                       value="{{ old('title', $editing->title ?? '') }}"
                                       placeholder="{{ __('e.g. کنکور - مطالعه') }}" required>
                                @error('title')<p class="cu-err">{{ $message }}</p>@enderror
                            </div>
                            <div class="cu-field" style="margin-bottom:12px;">
                                <label for="pe_category" class="cu-label">{{ __('Category') }}</label>
                                <input type="text" id="pe_category" name="category"
                                       class="cu-input @error('category') is-invalid @enderror"
                                       value="{{ old('category', $editing->category ?? '') }}"
                                       placeholder="{{ __('Optional') }}">
                                @error('category')<p class="cu-err">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        <div class="cu-field">
                            <span class="cu-label">{{ __('Metric type') }} <span style="color:#dc2626;">*</span></span>
                            <div class="pe-tiles">
                                @php
                                    $tileData = [
                                        'duration' => 'bi-stopwatch',
                                        'quantity' => 'bi-layers',
                                        'frequency' => 'bi-arrow-repeat',
                                        'completion' => 'bi-check2-circle',
                                    ];
                                    $selectedMetric = old('metric_type', $editing->metric_type ?? 'duration');
                                @endphp
                                @foreach($tileData as $metric => $icon)
                                    <div class="pe-tile {{ $metric }}">
                                        <input type="radio" id="pe_m_{{ $metric }}" name="metric_type"
                                               value="{{ $metric }}" {{ $selectedMetric === $metric ? 'checked' : '' }} required>
                                        <label for="pe_m_{{ $metric }}" class="{{ $metric }}">
                                            <i class="bi {{ $icon }}"></i> {{ __($metric) }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            <div class="pe-metric-hint"><i class="bi bi-info-circle"></i><span id="pe_metric_hint"></span></div>
                            @error('metric_type')<p class="cu-err">{{ $message }}</p>@enderror
                        </div>

                        <div class="cu-field-row">
                            <div class="cu-field" style="margin-bottom:0;">
                                <label for="pe_target" class="cu-label">{{ __('Target') }} <span style="color:#dc2626;">*</span></label>
                                <input type="number" id="pe_target" name="target_value" step="0.01" min="0.01" max="99999999.99"
                                       class="cu-input @error('target_value') is-invalid @enderror"
                                       value="{{ old('target_value', isset($editing) && $editing ? rtrim(rtrim(number_format((float) $editing->target_value, 2, '.', ''), '0'), '.') : '') }}"
                                       required>
                                @error('target_value')<p class="cu-err">{{ $message }}</p>@enderror
                            </div>
                            <div class="cu-field" style="margin-bottom:0;">
                                <label for="pe_unit" class="cu-label">{{ __('Unit') }}</label>
                                <input type="text" id="pe_unit" name="unit" list="pe-unit-list"
                                       class="cu-input @error('unit') is-invalid @enderror"
                                       value="{{ old('unit', $editing->unit ?? '') }}"
                                       placeholder="{{ __('minutes, pages, sessions…') }}">
                                <datalist id="pe-unit-list"></datalist>
                                @error('unit')<p class="cu-err">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <p class="cu-hint">{{ __('Shown exactly as stored — no conversion is applied.') }}</p>

                        <div class="cu-field-row">
                            <div class="cu-field" style="margin-bottom:0;">
                                <label for="pe_source" class="cu-label">{{ __('Link to real data (optional)') }}</label>
                                <select id="pe_source" name="metric_source" class="cu-input">
                                    <option value="">{{ __('Free text only') }}</option>
                                    @foreach(['study_minutes' => __('Study minutes'), 'study_blocks' => __('Study blocks'), 'study_pages' => __('Study pages'), 'study_tasks' => __('Study tasks'), 'routine_adherence' => __('Routine adherence %')] as $k => $lbl)
                                        <option value="{{ $k }}" @selected(old('metric_source', $editing->metric_source ?? '') === $k)>{{ $lbl }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="cu-field" style="margin-bottom:0;">
                                <label for="pe_routine" class="cu-label">{{ __('Routine (for adherence)') }}</label>
                                <select id="pe_routine" name="routine_id" class="cu-input">
                                    <option value="">{{ __('—') }}</option>
                                    @foreach($routines as $r)
                                        <option value="{{ $r->id }}" @selected((string) old('routine_id', $editing->routine_id ?? '') === (string) $r->id)>{{ $r->title }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <p class="cu-hint">{{ __('When linked, the actual value from study/routine data is shown next to the target.') }}</p>

                        <div class="cu-action-bar">
                            @if($editing)
                                <a href="{{ route('plans.expectations.index', ['weekStart' => $week->toDateString()]) }}" class="cu-btn-cancel">
                                    {{ __('Cancel') }}
                                </a>
                            @endif
                            <button type="submit" class="cu-btn-save">
                                <i class="bi bi-check-lg"></i>
                                {{ $editing ? __('Save changes') : __('Add expectation') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <aside class="pe-side">
                <div class="pe-side-head">{{ __('Metric type') }}</div>
                <div class="pe-side-item"><i class="bi bi-stopwatch"></i><span><strong>{{ __('duration') }}</strong> — {{ __('Target in minutes or hours (stored as entered, no conversion).') }}</span></div>
                <div class="pe-side-item"><i class="bi bi-layers"></i><span><strong>{{ __('quantity') }}</strong> — {{ __('Target in pages, tests, chapters, verses, …') }}</span></div>
                <div class="pe-side-item"><i class="bi bi-arrow-repeat"></i><span><strong>{{ __('frequency') }}</strong> — {{ __('Target in sessions or occurrences per week.') }}</span></div>
                <div class="pe-side-item"><i class="bi bi-check2-circle"></i><span><strong>{{ __('completion') }}</strong> — {{ __('Target in completed items.') }}</span></div>
            </aside>
        </div>
    @endif

</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var meta = @json($metricMeta);
    var hint = document.getElementById('pe_metric_hint');
    var unitList = document.getElementById('pe-unit-list');
    if (!hint) return;
    function refresh(metric) {
        var m = meta[metric];
        if (!m) return;
        hint.textContent = m.hint;
        unitList.innerHTML = '';
        m.units.forEach(function (u) {
            var opt = document.createElement('option');
            opt.value = u;
            unitList.appendChild(opt);
        });
    }
    document.querySelectorAll('input[name="metric_type"]').forEach(function (radio) {
        radio.addEventListener('change', function () { refresh(this.value); });
        if (radio.checked) refresh(radio.value);
    });
});
</script>
@endpush
