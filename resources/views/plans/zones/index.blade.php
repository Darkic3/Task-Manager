@extends('layouts.app')

@section('title', __('Day zones'))

@push('styles')
<style>
.pz-shell{padding:18px 20px 60px;background:#f8fafc;min-height:100vh}
.pz-wrap{max-width:1000px;margin:0 auto}
.pz-hero{background:linear-gradient(135deg,#059669 0%,#0d9488 55%,#0891b2 100%);border-radius:16px;padding:20px 24px;margin-bottom:16px;color:#fff}
.pz-hero h1{font-size:20px;font-weight:800;margin:0}
.pz-hero p{font-size:12.5px;opacity:.88;margin:4px 0 0}
.pz-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px;margin-bottom:14px}
.pz-card h2{font-size:14px;font-weight:800;color:#0f172a;margin:0 0 12px}
.pz-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px}
.pz-field label{display:block;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:#64748b;margin-bottom:4px}
.pz-input,.pz-select{width:100%;border:1px solid #dbe3ee;border-radius:8px;padding:8px 10px;font-size:12px;color:#1e293b;background:#fff}
.pz-btn{display:inline-flex;align-items:center;gap:6px;border:1px solid #dbe3ee;border-radius:9px;padding:8px 12px;font-size:12px;font-weight:700;color:#475569;background:#fff;cursor:pointer;text-decoration:none}
.pz-btn.primary{background:#059669;border-color:#059669;color:#fff}
.pz-btn.danger{color:#dc2626}
.pz-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:10px 0;border-top:1px solid #f1f5f9}
.pz-warn{background:#fef3c7;border:1px solid #fcd34d;border-radius:10px;padding:10px 14px;font-size:12px;color:#92400e;margin-bottom:14px}
@media(max-width:640px){.pz-row{align-items:stretch;flex-direction:column}}
</style>
@endpush

@section('content')
<div class="pz-shell"><div class="pz-wrap">
    <div class="pz-hero"><h1>{{ __('Day zones') }}</h1><p>{{ __('Fixed daily time buckets. The old period label is kept as read-only fallback.') }}</p></div>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
    @foreach($warnings as $w)<div class="pz-warn">{{ $w }}</div>@endforeach

    <div class="pz-card">
        <h2>{{ __('Zones (:n)', ['n' => $zones->count()]) }}</h2>
        @forelse($zones as $zone)
            <form method="POST" action="{{ route('plans.zones.update', $zone) }}" class="pz-row">
                @csrf @method('PUT')
                <strong style="min-width:140px">{{ $zone->name }}</strong>
                <span class="badge bg-light text-dark">{{ $zone->kind }} · {{ substr((string) $zone->start_time, 0, 5) }}–{{ substr((string) $zone->end_time, 0, 5) }}</span>
                <input class="pz-input" style="max-width:160px" name="name" value="{{ old('name', $zone->name) }}" maxlength="60" required>
                <input class="pz-input" style="max-width:110px" type="time" name="start_time" value="{{ substr((string) $zone->start_time, 0, 5) }}" required>
                <input class="pz-input" style="max-width:110px" type="time" name="end_time" value="{{ substr((string) $zone->end_time, 0, 5) }}" required>
                <select class="pz-select" style="max-width:120px" name="kind">@foreach($kinds as $k)<option value="{{ $k }}" @selected($zone->kind === $k)>{{ $k }}</option>@endforeach</select>
                <label style="font-size:12px"><input type="checkbox" name="is_active" value="1" @checked($zone->is_active)> {{ __('Active') }}</label>
                <button class="pz-btn primary" type="submit">{{ __('Save') }}</button>
            </form>
            <form method="POST" action="{{ route('plans.zones.destroy', $zone) }}" onsubmit="return confirm(@json(__('Remove this zone?')))" style="margin:-4px 0 8px">
                @csrf @method('DELETE')
                <button class="pz-btn danger" type="submit">{{ __('Delete') }} · {{ $zone->name }}</button>
                <a class="pz-btn" href="{{ route('plans.week.index') }}">{{ __('Back to week') }}</a>
            </form>
            <form method="POST" action="{{ route('plans.zones.override.store', $zone) }}" class="pz-row" style="border-top:0;padding-top:0">
                @csrf
                <span style="font-size:12px;color:#64748b">{{ __('Override for date:') }}</span>
                <input type="hidden" name="date" value="{{ $date }}">
                <input class="pz-input" style="max-width:130px" type="date" name="date" value="{{ $date }}">
                <input class="pz-input" style="max-width:110px" type="time" name="start_time" placeholder="HH:MM">
                <input class="pz-input" style="max-width:110px" type="time" name="end_time" placeholder="HH:MM">
                <label style="font-size:12px"><input type="checkbox" name="is_hidden" value="1"> {{ __('Hide') }}</label>
                <button class="pz-btn" type="submit">{{ __('Save override') }}</button>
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
                <div class="pz-field"><label>{{ __('Name *') }}</label><input class="pz-input" name="name" required maxlength="60" value="{{ old('name') }}"></div>
                <div class="pz-field"><label>{{ __('Kind *') }}</label><select class="pz-select" name="kind">@foreach($kinds as $k)<option value="{{ $k }}">{{ $k }}</option>@endforeach</select></div>
                <div class="pz-field"><label>{{ __('Start *') }}</label><input class="pz-input" type="time" name="start_time" required value="{{ old('start_time') }}"></div>
                <div class="pz-field"><label>{{ __('End * (after start)') }}</label><input class="pz-input" type="time" name="end_time" required value="{{ old('end_time') }}"></div>
                <div class="pz-field"><label>{{ __('Color') }}</label><input class="pz-input" name="color" maxlength="20" value="{{ old('color') }}" placeholder="#059669"></div>
                <div class="pz-field"><label>{{ __('Capacity (min)') }}</label><input class="pz-input" type="number" min="1" max="1440" name="capacity_minutes" value="{{ old('capacity_minutes') }}"></div>
            </div>
            <p style="font-size:11px;color:#94a3b8">{{ __('Weekdays: 0=Saturday … 6=Friday. Empty = every day. Overlaps only warn, they do not block.') }}</p>
            <div class="pz-field"><label>{{ __('Weekdays (optional)') }}</label>
                @for($d = 0; $d <= 6; $d++)<label style="font-size:12px;margin-inline-end:10px"><input type="checkbox" name="weekdays[]" value="{{ $d }}" @checked(in_array($d, old('weekdays', [])))> {{ $d }}</label>@endfor
            </div>
            <button class="pz-btn primary" type="submit">{{ __('Create zone') }}</button>
        </form>
    </div>

    <div class="pz-card">
        <h2>{{ __('Resolved for :date', ['date' => $date]) }}</h2>
        <form method="GET" action="{{ route('plans.zones.index') }}" style="margin-bottom:10px">
            <input class="pz-input" style="max-width:160px" type="date" name="date" value="{{ $date }}">
            <button class="pz-btn" type="submit">{{ __('Show') }}</button>
        </form>
        <ul style="font-size:12px;color:#334155">@forelse($resolved as $r)<li>{{ $r['name'] }} · {{ $r['start_time'] }}–{{ $r['end_time'] }}</li>@empty<li>{{ __('No active zone for this date.') }}</li>@endforelse</ul>
    </div>
</div></div>
@endsection
