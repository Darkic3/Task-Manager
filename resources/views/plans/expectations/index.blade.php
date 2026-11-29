@extends('layouts.app')

@section('title', __('Weekly Expectations'))

@push('styles')
<style>
.main-content { padding: 14px 16px 60px; background: #f7f8fa; min-height: 100vh; }

/* Header */
.pe-header {
    background: linear-gradient(135deg, #059669 0%, #0d9488 100%);
    border-radius: 8px; padding: 12px 16px; margin-bottom: 14px;
    position: relative; overflow: hidden; color: #fff;
}
.pe-header::before {
    content: ''; position: absolute; top: -20px; right: -20px;
    width: 80px; height: 80px; background: rgba(255,255,255,.08); border-radius: 50%;
}
.pe-header-title { font-weight: 700; font-size: 17px; margin: 0; position: relative; z-index: 1; }
.pe-header-sub   { font-size: 12px; opacity: .85; margin: 2px 0 0; position: relative; z-index: 1; }

/* Week navigator */
.pe-weeknav {
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
    background: white; border: 1px solid #e3e4e8; border-radius: 8px;
    padding: 10px 14px; margin-bottom: 14px;
}
.pe-week-range { font-size: 13px; font-weight: 700; color: #1a1d23; }
.pe-week-badge {
    font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px;
    background: #d1fae5; color: #065f46; border-radius: 20px; padding: 2px 10px;
}
.pe-nav-btn {
    padding: 6px 12px; border: 1px solid #e3e4e8; border-radius: 7px; background: white;
    color: #374151; font-size: 12px; font-weight: 600; text-decoration: none;
    display: inline-flex; align-items: center; gap: 5px;
}
.pe-nav-btn:hover { border-color: #6ee7b7; color: #065f46; }
.pe-nav-btn.today { background: #059669; border-color: #059669; color: #fff; }
.pe-nav-btn.today:hover { background: #047857; color: #fff; }

/* Summary strip */
.pe-summary {
    display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 14px;
}
.pe-stat {
    display: flex; align-items: center; gap: 8px; background: white;
    border: 1px solid #e3e4e8; border-radius: 10px; padding: 8px 16px;
    font-size: 12px; color: #6b7280; font-weight: 600;
}
.pe-stat strong { font-size: 15px; color: #1a1d23; font-weight: 800; }

/* Expectation cards */
.pe-list { display: flex; flex-direction: column; gap: 10px; margin-bottom: 14px; }
.pe-card {
    background: white; border: 1px solid #e3e4e8; border-radius: 8px;
    padding: 12px 16px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
}
.pe-card-main { flex: 1; min-width: 200px; }
.pe-card-title { font-size: 14px; font-weight: 700; color: #1a1d23; margin: 0; }
.pe-card-cat { font-size: 11px; color: #8a8f98; }
.pe-metric {
    font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px;
    border-radius: 20px; padding: 2px 10px; white-space: nowrap;
}
.pe-metric.duration   { background: #dbeafe; color: #1d4ed8; }
.pe-metric.quantity   { background: #fef3c7; color: #92400e; }
.pe-metric.frequency  { background: #dcfce7; color: #166534; }
.pe-metric.completion { background: #ede9fe; color: #5b21b6; }
.pe-target { font-size: 13px; font-weight: 800; color: #1a1d23; white-space: nowrap; }
.pe-target small { font-weight: 600; color: #8a8f98; }
.pe-actions { display: flex; gap: 6px; margin-inline-start: auto; }
.pe-icon-btn {
    width: 30px; height: 30px; display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid #e3e4e8; border-radius: 7px; background: white; color: #6b7280;
    font-size: 13px; cursor: pointer; text-decoration: none;
}
.pe-icon-btn:hover { border-color: #6ee7b7; color: #065f46; }
.pe-icon-btn.danger:hover { border-color: #fca5a5; color: #dc2626; }
.pe-empty {
    background: white; border: 1px dashed #d3d5db; border-radius: 8px;
    padding: 28px 16px; text-align: center; color: #9ca3af; font-size: 13px;
}
.pe-empty i { display: block; font-size: 26px; margin-bottom: 8px; color: #d1d5db; }

/* Form */
.cu-field { margin-bottom: 14px; }
.cu-field:last-child { margin-bottom: 0; }
.cu-label { display: block; font-size: 12px; font-weight: 600; color: #374151; margin-bottom: 4px; }
.cu-input, .cu-select {
    width: 100%; border: 1px solid #d3d5db; border-radius: 6px;
    padding: 7px 10px; font-size: 13px; color: #111827; background: white;
}
.cu-input:focus, .cu-select:focus { outline: none; border-color: #059669; box-shadow: 0 0 0 2px rgba(5,150,105,.15); }
.cu-input.is-invalid, .cu-select.is-invalid { border-color: #dc2626; }
.cu-err  { font-size: 11px; color: #dc2626; margin-top: 3px; }
.cu-hint { font-size: 11px; color: #9ca3af; margin-top: 3px; }
.cu-field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
@media(max-width:500px) { .cu-field-row { grid-template-columns: 1fr; } }
.pe-form-card { background: white; border: 1px solid #e3e4e8; border-radius: 8px; overflow: hidden; margin-bottom: 14px; }
.pe-form-head { padding: 10px 16px; background: #fafbfc; border-bottom: 1px solid #e3e4e8; font-size: 13px; font-weight: 700; color: #1a1d23; }
.pe-form-body { padding: 16px; }
.cu-action-bar { display: flex; justify-content: flex-end; gap: 8px; margin-top: 14px; }
.cu-btn-cancel {
    padding: 6px 14px; border: 1.5px solid #d3d5db; border-radius: 6px;
    background: white; font-size: 13px; font-weight: 600; color: #6b7280; text-decoration: none;
}
.cu-btn-save {
    padding: 6px 18px; background: #059669; border: 1px solid #059669;
    color: white; border-radius: 6px; font-size: 13px; font-weight: 600; cursor: pointer;
}
.cu-btn-save:hover { background: #047857; }
</style>
@endpush

@section('content')
<div class="main-content">

    <div class="pe-header">
        <h1 class="pe-header-title">{{ __('Weekly Expectations') }}</h1>
        <p class="pe-header-sub">{{ __('Measurable targets for one week — duration and quantity stay independent') }}</p>
    </div>

    {{-- Week navigator --}}
    <div class="pe-weeknav">
        <a class="pe-nav-btn" href="{{ route('plans.expectations.index', ['weekStart' => $prevWeek->toDateString()]) }}">
            <i class="bi bi-chevron-left"></i> {{ __('Prev week') }}
        </a>
        @unless($isCurrentWeek)
            <a class="pe-nav-btn today" href="{{ route('plans.expectations.index') }}">{{ __('Current week') }}</a>
        @endunless
        <span class="pe-week-range">
            {{ $week->format('D, M j') }} &ndash; {{ $weekEnd->format('D, M j, Y') }}
        </span>
        @if($isCurrentWeek)
            <span class="pe-week-badge">{{ __('Current week') }}</span>
        @endif
        <a class="pe-nav-btn" href="{{ route('plans.expectations.index', ['weekStart' => $nextWeek->toDateString()]) }}" style="margin-inline-start:auto;">
            {{ __('Next week') }} <i class="bi bi-chevron-right"></i>
        </a>
    </div>

    @if(!$plan)
        <div class="pe-empty">
            <i class="bi bi-calendar-week"></i>
            {{ __('No plan exists for this week yet.') }}
            <form action="{{ route('plans.weeks.store') }}" method="POST" style="margin-top:12px;">
                @csrf
                <input type="hidden" name="week_start" value="{{ $week->toDateString() }}">
                <button type="submit" class="cu-btn-save">
                    <i class="bi bi-plus-lg"></i> {{ __('Create weekly plan') }}
                </button>
            </form>
        </div>
    @else
        {{-- Static target summary (no progress inference) --}}
        @if($expectations->isNotEmpty())
            <div class="pe-summary">
                <div class="pe-stat"><i class="bi bi-list-check"></i> <strong>{{ $expectations->count() }}</strong> {{ __('expectations') }}</div>
                @foreach($expectations->groupBy('metric_type') as $metric => $rows)
                    <div class="pe-stat">
                        <span class="pe-metric {{ $metric }}">{{ __($metric) }}</span>
                        <strong>{{ rtrim(rtrim(number_format($rows->sum('target_value'), 2, '.', ''), '0'), '.') }}</strong>
                        <span>{{ $rows->first()->unit ?? '' }}</span>
                    </div>
                @endforeach
            </div>

            <div class="pe-list">
                @foreach($expectations as $exp)
                    <div class="pe-card">
                        <div class="pe-card-main">
                            <p class="pe-card-title">{{ $exp->title }}</p>
                            @if($exp->category)<span class="pe-card-cat">{{ $exp->category }}</span>@endif
                        </div>
                        <span class="pe-metric {{ $exp->metric_type }}">{{ __($exp->metric_type) }}</span>
                        <span class="pe-target">
                            {{ rtrim(rtrim(number_format((float) $exp->target_value, 2, '.', ''), '0'), '.') }}
                            <small>{{ $exp->unit ?? '' }}</small>
                        </span>
                        <div class="pe-actions">
                            <a class="pe-icon-btn"
                               href="{{ route('plans.expectations.index', ['weekStart' => $week->toDateString(), 'edit' => $exp->id]) }}"
                               title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></a>
                            <form action="{{ route('plans.expectations.destroy', $exp) }}" method="POST"
                                  onsubmit="return confirm({{ json_encode(__('Delete this expectation?')) }});">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="pe-icon-btn danger" title="{{ __('Delete') }}">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="pe-empty">
                <i class="bi bi-bullseye"></i>
                {{ __('No expectations yet — add the first target below.') }}
            </div>
        @endif

        {{-- Create / edit form --}}
        <div class="pe-form-card">
            <div class="pe-form-head">
                {{ $editing ? __('Edit expectation') : __('Add expectation') }}
            </div>
            <div class="pe-form-body">
                <form action="{{ $editing ? route('plans.expectations.update', $editing) : route('plans.expectations.store') }}" method="POST" id="pe-form">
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
                                   placeholder="{{ __('e.g. کنکور - مطالعه') }}" required autofocus>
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

                    <div class="cu-field-row">
                        <div class="cu-field" style="margin-bottom:12px;">
                            <label for="pe_metric" class="cu-label">{{ __('Metric type') }} <span style="color:#dc2626;">*</span></label>
                            <select id="pe_metric" name="metric_type"
                                    class="cu-select @error('metric_type') is-invalid @enderror" required>
                                @foreach(array_keys($metricMeta) as $metric)
                                    <option value="{{ $metric }}"
                                        {{ old('metric_type', $editing->metric_type ?? 'duration') === $metric ? 'selected' : '' }}>
                                        {{ __($metric) }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="cu-hint" id="pe_metric_hint"></p>
                            @error('metric_type')<p class="cu-err">{{ $message }}</p>@enderror
                        </div>
                        <div class="cu-field" style="margin-bottom:12px;">
                            <label for="pe_target" class="cu-label">{{ __('Target') }} <span style="color:#dc2626;">*</span></label>
                            <input type="number" id="pe_target" name="target_value" step="0.01" min="0.01" max="99999999.99"
                                   class="cu-input @error('target_value') is-invalid @enderror"
                                   value="{{ old('target_value', isset($editing) && $editing ? rtrim(rtrim(number_format((float) $editing->target_value, 2, '.', ''), '0'), '.') : '') }}"
                                   required>
                            @error('target_value')<p class="cu-err">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div class="cu-field">
                        <label for="pe_unit" class="cu-label">{{ __('Unit') }}</label>
                        <input type="text" id="pe_unit" name="unit" list="pe-unit-list"
                               class="cu-input @error('unit') is-invalid @enderror"
                               value="{{ old('unit', $editing->unit ?? '') }}"
                               placeholder="{{ __('minutes, pages, sessions…') }}">
                        <datalist id="pe-unit-list"></datalist>
                        <p class="cu-hint">{{ __('Shown exactly as stored — no conversion is applied.') }}</p>
                        @error('unit')<p class="cu-err">{{ $message }}</p>@enderror
                    </div>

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
    @endif

</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var meta = @json($metricMeta);
    var metricSel = document.getElementById('pe_metric');
    var hint = document.getElementById('pe_metric_hint');
    var unitList = document.getElementById('pe-unit-list');
    if (!metricSel) return;
    function refresh() {
        var m = meta[metricSel.value];
        if (!m) return;
        hint.textContent = m.hint;
        unitList.innerHTML = '';
        m.units.forEach(function (u) {
            var opt = document.createElement('option');
            opt.value = u;
            unitList.appendChild(opt);
        });
    }
    metricSel.addEventListener('change', refresh);
    refresh();
});
</script>
@endpush
