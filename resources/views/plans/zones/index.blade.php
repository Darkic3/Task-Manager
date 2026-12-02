@extends('layouts.app')

@section('title', __('Day zones'))

@push('styles')
<style>
.pz-shell{padding:18px 20px 60px;background:#f8fafc;min-height:100vh}
.pz-wrap{max-width:1000px;margin:0 auto}
.pz-hero{background:linear-gradient(135deg,#059669 0%,#0d9488 55%,#0891b2 100%);border-radius:16px;padding:20px 24px;margin-bottom:16px;color:#fff;display:flex;gap:12px;align-items:flex-start}
.pz-hero i{font-size:22px;line-height:1.2}
.pz-hero h1{font-size:20px;font-weight:800;margin:0}
.pz-hero p{font-size:12.5px;opacity:.9;margin:4px 0 0;line-height:1.7}
.pz-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px;margin-bottom:14px}
.pz-card h2{font-size:14px;font-weight:800;color:#0f172a;margin:0 0 4px}
.pz-card .pz-sub{font-size:12px;color:#64748b;margin:0 0 12px;line-height:1.7}
.pz-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}
.pz-field label{display:block;font-size:11px;font-weight:800;color:#475569;margin-bottom:4px}
.pz-input,.pz-select{width:100%;border:1px solid #dbe3ee;border-radius:8px;padding:8px 10px;font-size:12.5px;color:#1e293b;background:#fff;font-variant-numeric:tabular-nums}
.pz-input[type="time"]{direction:ltr;text-align:center}
.pz-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:1px solid #dbe3ee;border-radius:9px;padding:8px 12px;font-size:12px;font-weight:700;color:#475569;background:#fff;cursor:pointer;text-decoration:none}
.pz-btn.primary{background:#059669;border-color:#059669;color:#fff}
.pz-btn.danger{color:#dc2626}
.pz-row{display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap;padding:12px 0;border-top:1px solid #f1f5f9}
.pz-row:first-of-type{border-top:0}
.pz-zone-name{font-weight:800;font-size:13px;color:#0f172a;min-width:140px}
.pz-zone-badge{font-size:11.5px;color:#475569;background:#f1f5f9;border-radius:7px;padding:4px 8px;font-variant-numeric:tabular-nums;white-space:nowrap}
.pz-warn{background:#fef3c7;border:1px solid #fcd34d;border-radius:10px;padding:10px 14px;font-size:12px;color:#92400e;margin-bottom:14px;line-height:1.7}
.pz-wdays{display:flex;gap:6px;flex-wrap:wrap}
.pz-wday{display:inline-flex;align-items:center;gap:4px;font-size:12px;color:#334155;background:#f8fafc;border:1px solid #e2e8f0;border-radius:7px;padding:4px 8px;cursor:pointer}
.pz-wday input{accent-color:#059669}
.pz-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.pz-grow{flex:1;min-width:140px}
@media(max-width:640px){
    .pz-row{align-items:stretch;flex-direction:column}
    .pz-zone-name{min-width:0}
    .pz-grow{min-width:0}
    .pz-btn{width:100%}
    .pz-actions .pz-btn{flex:1}
}
</style>
@endpush

@php
$wdNames = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
@endphp

@section('content')
<div class="pz-shell"><div class="pz-wrap">
    <div class="pz-hero">
        <i class="bi bi-clock-history" aria-hidden="true"></i>
        <div>
            <h1>{{ __('Day zones') }}</h1>
            <p>{{ __('Fixed daily time buckets. The old period label is kept as read-only fallback.') }}</p>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @foreach($warnings as $w)<div class="pz-warn">{{ $w }}</div>@endforeach

    <div class="pz-card">
        <h2>{{ __('Zones (:n)', ['n' => $zones->count()]) }}</h2>
        <p class="pz-sub">{{ __('Fixed daily time buckets. The old period label is kept as read-only fallback.') }}</p>
        @forelse($zones as $zone)
            <form method="POST" action="{{ route('plans.zones.update', $zone) }}" class="pz-row" aria-label="{{ $zone->name }}">
                @csrf @method('PUT')
                <div>
                    <div class="pz-zone-name">{{ $zone->name }}</div>
                    <span class="pz-zone-badge">{{ __($zone->kind) }} · {{ substr((string) $zone->start_time, 0, 5) }}–{{ substr((string) $zone->end_time, 0, 5) }}</span>
                </div>
                <div class="pz-field pz-grow"><label for="pz-name-{{ $zone->id }}">{{ __('Name *') }}</label><input class="pz-input" id="pz-name-{{ $zone->id }}" name="name" value="{{ old('name', $zone->name) }}" maxlength="60" required></div>
                <div class="pz-field" style="min-width:110px"><label for="pz-start-{{ $zone->id }}">{{ __('Start *') }}</label><input class="pz-input" id="pz-start-{{ $zone->id }}" type="time" name="start_time" value="{{ substr((string) $zone->start_time, 0, 5) }}" required></div>
                <div class="pz-field" style="min-width:110px"><label for="pz-end-{{ $zone->id }}">{{ __('End * (after start)') }}</label><input class="pz-input" id="pz-end-{{ $zone->id }}" type="time" name="end_time" value="{{ substr((string) $zone->end_time, 0, 5) }}" required></div>
                <div class="pz-field" style="min-width:110px"><label for="pz-kind-{{ $zone->id }}">{{ __('Kind *') }}</label><select class="pz-select" id="pz-kind-{{ $zone->id }}" name="kind">@foreach($kinds as $k)<option value="{{ $k }}" @selected($zone->kind === $k)>{{ __($k) }}</option>@endforeach</select></div>
                <div class="pz-field"><label for="pz-active-{{ $zone->id }}">{{ __('Active') }}</label><input id="pz-active-{{ $zone->id }}" type="checkbox" name="is_active" value="1" @checked($zone->is_active) style="width:18px;height:18px;accent-color:#059669"></div>
                <div class="pz-actions">
                    <button class="pz-btn primary" type="submit">{{ __('Save') }}</button>
                </div>
            </form>
            <form method="POST" action="{{ route('plans.zones.destroy', $zone) }}" onsubmit="return confirm(@json(__('Remove this zone?')))" style="margin:0 0 8px;display:flex;gap:8px;flex-wrap:wrap">
                @csrf @method('DELETE')
                <button class="pz-btn danger" type="submit">{{ __('Delete') }} · {{ $zone->name }}</button>
                <a class="pz-btn" href="{{ route('plans.week.index') }}">{{ __('Back to week') }}</a>
            </form>
            <form method="POST" action="{{ route('plans.zones.override.store', $zone) }}" class="pz-row" style="border-top:0;padding-top:0" aria-label="{{ __('Override for date:') }} {{ $zone->name }}">
                @csrf
                <span style="font-size:12px;color:#64748b">{{ __('Override for date:') }}</span>
                <input type="hidden" name="date" value="{{ $date }}">
                <div class="pz-field" style="min-width:130px"><label for="pz-ovd-{{ $zone->id }}">{{ __('Show') }}</label><input class="pz-input" id="pz-ovd-{{ $zone->id }}" type="date" name="date" value="{{ $date }}"></div>
                <div class="pz-field" style="min-width:110px"><label for="pz-ovs-{{ $zone->id }}">{{ __('Start *') }}</label><input class="pz-input" id="pz-ovs-{{ $zone->id }}" type="time" name="start_time" placeholder="HH:MM"></div>
                <div class="pz-field" style="min-width:110px"><label for="pz-ove-{{ $zone->id }}">{{ __('End * (after start)') }}</label><input class="pz-input" id="pz-ove-{{ $zone->id }}" type="time" name="end_time" placeholder="HH:MM"></div>
                <div class="pz-field"><label for="pz-ovh-{{ $zone->id }}">{{ __('Hide') }}</label><input id="pz-ovh-{{ $zone->id }}" type="checkbox" name="is_hidden" value="1" style="width:18px;height:18px;accent-color:#059669"></div>
                <div class="pz-actions"><button class="pz-btn" type="submit">{{ __('Save override') }}</button></div>
            </form>
        @empty
            <p style="font-size:12px;color:#64748b">{{ __('No zones yet. Create the first one below.') }}</p>
        @endforelse
    </div>

    <div class="pz-card">
        <h2>{{ __('New zone') }}</h2>
        <form method="POST" action="{{ route('plans.zones.store') }}">
            @csrf
            <div class="pz-grid">
                <div class="pz-field"><label for="pz-new-name">{{ __('Name *') }}</label><input class="pz-input" id="pz-new-name" name="name" required maxlength="60" value="{{ old('name') }}"></div>
                <div class="pz-field"><label for="pz-new-kind">{{ __('Kind *') }}</label><select class="pz-select" id="pz-new-kind" name="kind">@foreach($kinds as $k)<option value="{{ $k }}">{{ __($k) }}</option>@endforeach</select></div>
                <div class="pz-field"><label for="pz-new-start">{{ __('Start *') }}</label><input class="pz-input" id="pz-new-start" type="time" name="start_time" required value="{{ old('start_time') }}"></div>
                <div class="pz-field"><label for="pz-new-end">{{ __('End * (after start)') }}</label><input class="pz-input" id="pz-new-end" type="time" name="end_time" required value="{{ old('end_time') }}"></div>
                <div class="pz-field"><label for="pz-new-color">{{ __('Color') }}</label><input class="pz-input" id="pz-new-color" name="color" maxlength="20" value="{{ old('color') }}" placeholder="#059669"></div>
                <div class="pz-field"><label for="pz-new-cap">{{ __('Capacity (min)') }}</label><input class="pz-input" id="pz-new-cap" type="number" min="1" max="1440" name="capacity_minutes" value="{{ old('capacity_minutes') }}"></div>
            </div>
            <p style="font-size:11px;color:#94a3b8">{{ __('Weekdays: 0=Saturday … 6=Friday. Empty = every day. Overlaps only warn, they do not block.') }}</p>
            <fieldset style="border:0;padding:0;margin:0 0 12px">
                <legend style="font-size:12px;font-weight:800;color:#475569;margin-bottom:6px">{{ __('Weekdays (optional)') }}</legend>
                <div class="pz-wdays">
                    @for($d = 0; $d <= 6; $d++)<label class="pz-wday"><input type="checkbox" name="weekdays[]" value="{{ $d }}" @checked(in_array($d, old('weekdays', [])))> {{ __($wdNames[$d]) }}</label>@endfor
                </div>
            </fieldset>
            <button class="pz-btn primary" type="submit">{{ __('Create zone') }}</button>
        </form>
    </div>

    <div class="pz-card">
        <h2>{{ __('Resolved for :date', ['date' => $date]) }}</h2>
        <form method="GET" action="{{ route('plans.zones.index') }}" style="margin-bottom:10px;display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">
            <div class="pz-field" style="min-width:150px"><label for="pz-res-date">{{ __('Show') }}</label><input class="pz-input" style="max-width:160px" type="date" id="pz-res-date" name="date" value="{{ $date }}"></div>
            <div class="pz-actions"><button class="pz-btn" type="submit">{{ __('Show') }}</button></div>
        </form>
        <ul style="font-size:12px;color:#334155;font-variant-numeric:tabular-nums">@forelse($resolved as $r)<li>{{ $r['name'] }} · {{ $r['start_time'] }}–{{ $r['end_time'] }}</li>@empty<li>{{ __('No active zone for this date.') }}</li>@endforelse</ul>
    </div>
</div></div>
@endsection
