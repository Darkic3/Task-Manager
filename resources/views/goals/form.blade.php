@extends('layouts.app')

@section('title', $mode === 'setup' ? __('Set up your goal') : __('Edit goal'))

@section('content')
<div dir="rtl" style="max-width:720px;margin:0 auto;padding:20px;">
    <h1 style="font-size:19px;font-weight:800;margin-bottom:4px;">{{ $mode === 'setup' ? __('Set up your goal') : __('Edit goal') }}</h1>
    <p style="font-size:13px;color:#64748b;margin-bottom:16px;">{{ __('One active goal. Weekly levels and reviews come in later steps.') }}</p>

    @if($errors->any())
        <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:13px;color:#b91c1c;">
            <ul style="margin:0;padding-inline-start:18px;">
                @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
            </ul>
        </div>
    @endif
    @if(session('success'))
        <div style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:13px;color:#047857;">{{ session('success') }}</div>
    @endif

    <form method="POST" action="{{ $mode === 'setup' ? route('goals.store') : route('goals.update') }}" style="display:grid;gap:12px;background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:18px;">
        @csrf
        @if($mode !== 'setup') @method('PUT') @endif

        <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('Title') }}
            <input type="text" name="title" required maxlength="120" value="{{ old('title', $goal?->title) }}" placeholder="{{ __('e.g. Senior exam') }}" style="padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:9px;font-weight:400;">
        </label>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('Start date') }}
                <x-jalali-date name="start_date" :value="old('start_date', $goal?->start_date?->toDateString())" required />
            </label>
            <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('Exam date') }}
                <x-jalali-date name="exam_date" :value="old('exam_date', $goal?->exam_date?->toDateString())" required />
            </label>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('Baseline (min/day)') }}
                <input type="number" name="baseline_daily_minutes" required min="0" max="1440" value="{{ old('baseline_daily_minutes', $goal?->baseline_daily_minutes ?? 30) }}" style="padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:9px;font-weight:400;">
            </label>
            <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('Ideal (min/day)') }}
                <input type="number" name="ideal_daily_minutes" required min="0" max="1440" value="{{ old('ideal_daily_minutes', $goal?->ideal_daily_minutes ?? 180) }}" style="padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:9px;font-weight:400;">
            </label>
        </div>

        <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('Study project (root)') }}
            <select name="project_id" style="padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:9px;font-weight:400;">
                <option value="">{{ __('No project') }}</option>
                @foreach($projects as $p)
                    <option value="{{ $p->id }}" @selected((string) old('project_id', $goal?->project_id) === (string) $p->id)>{{ $p->name }}</option>
                @endforeach
            </select>
        </label>

        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;">
            <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('Block min (min)') }}
                <input type="number" name="block_min_minutes" min="1" max="255" value="{{ old('block_min_minutes', $goal?->block_min_minutes ?? 25) }}" style="padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:9px;font-weight:400;">
            </label>
            <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('Active day min') }}
                <input type="number" name="active_day_min_minutes" min="1" max="255" value="{{ old('active_day_min_minutes', $goal?->active_day_min_minutes ?? 20) }}" style="padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:9px;font-weight:400;">
            </label>
            <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('Ramp curve') }}
                <select name="ramp_curve" style="padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:9px;font-weight:400;">
                    @foreach(['linear' => __('Linear'), 'ease_in' => __('Ease in'), 'ease_out' => __('Ease out')] as $k => $lbl)
                        <option value="{{ $k }}" @selected(old('ramp_curve', $goal?->ramp_curve ?? 'linear') === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </label>
        </div>

        <fieldset style="border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;">
            <legend style="font-size:12.5px;font-weight:800;padding:0 6px;">{{ __('Rest weekdays (0=Saturday)') }}</legend>
            @php $rest = old('rest_weekdays', $goal?->rest_weekdays ?? [6]); if (!is_array($rest)) $rest = []; @endphp
            <div style="display:flex;gap:10px;flex-wrap:wrap;font-size:13px;">
                @foreach([0 => __('Sat'), 1 => __('Sun'), 2 => __('Mon'), 3 => __('Tue'), 4 => __('Wed'), 5 => __('Thu'), 6 => __('Fri')] as $d => $lbl)
                    <label style="display:flex;gap:4px;align-items:center;font-weight:400;"><input type="checkbox" name="rest_weekdays[]" value="{{ $d }}" @checked(in_array($d, array_map('intval', $rest), true))> {{ $lbl }}</label>
                @endforeach
            </div>
        </fieldset>

        @if($mode === 'setup' && \App\Models\Goal::forUser(auth()->id())->active()->exists())
            <label style="display:flex;gap:8px;align-items:center;font-size:13px;"><input type="checkbox" name="archive_others" value="1"> {{ __('Archive my current active goal and replace it') }}</label>
        @endif

        <div data-ramp-preview style="font-size:13px;color:#475569;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:10px;padding:10px 12px;"></div>

        <div style="display:flex;gap:8px;justify-content:flex-end;">
            @if($mode !== 'setup')
                <button type="submit" form="goalArchiveForm" style="padding:9px 18px;border-radius:9px;border:1px solid #fecaca;background:#fff;color:#b91c1c;font-weight:700;">{{ __('Archive') }}</button>
            @endif
            <button type="submit" style="padding:9px 22px;border-radius:9px;border:none;background:#059669;color:#fff;font-weight:800;">{{ $mode === 'setup' ? __('Create goal') : __('Save') }}</button>
        </div>
    </form>

    @if($mode !== 'setup')
    <form id="goalArchiveForm" method="POST" action="{{ route('goals.archive') }}" style="display:none;">@csrf</form>
    @endif

    @if($mode !== 'setup' && isset($goal))
    <div style="margin-top:14px;display:grid;gap:10px;">
        <a href="{{ route('goals.review.show') }}" style="display:block;text-align:center;padding:10px;border-radius:10px;background:#0d9488;color:#fff;font-weight:800;text-decoration:none;">{{ __('Weekly review') }}</a>
        <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;">
            <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('Supporting habits') }}</h2>
            @forelse(($routineLinks ?? collect()) as $link)
                @php $st = ($routineStats ?? [])[$link->id] ?? []; $r = $link->routine; @endphp
                <div style="display:flex;gap:8px;align-items:center;font-size:13px;padding:6px 0;border-top:1px solid #f8fafc;">
                    <span>💤</span>
                    <span style="font-weight:800;">{{ $r?->title ?? __('Removed routine') }}</span>
                    @if($r && $st && !($st['trashed'] ?? false))
                        <span style="color:#64748b;">{{ $link->role }}</span>
                        <span style="color:#64748b;">7d: {{ $st['adherence7'] ?? 0 }}% · 30d: {{ $st['adherence30'] ?? 0 }}% · 🔥{{ $st['streak'] ?? 0 }}</span>
                        @if($r->isTimeValue() && ($st['avg_this'] ?? null) !== null)
                            <span style="color:#047857;">{{ $r->formatValue($st['avg_this']) }} vs {{ $st['avg_prev'] !== null ? $r->formatValue($st['avg_prev']) : '–' }}</span>
                        @endif
                        @if($link->target_note)<span style="color:#94a3b8;">{{ $link->target_note }}</span>@endif
                    @elseif($r && ($st['trashed'] ?? false))
                        <span style="color:#b91c1c;">{{ __('Removed') }}</span>
                    @endif
                    <form method="POST" action="{{ route('goals.routines.destroy', $link) }}" style="margin-inline-start:auto;">@csrf @method('DELETE')
                        <button style="border:1px solid #fecaca;background:#fff;color:#b91c1c;border-radius:8px;padding:4px 10px;font-size:12px;">{{ __('Remove') }}</button>
                    </form>
                </div>
            @empty
                <p style="font-size:13px;color:#94a3b8;">{{ __('No habits linked yet.') }}</p>
            @endforelse
            <form method="POST" action="{{ route('goals.routines.store') }}" style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px;align-items:flex-end;">
                @csrf
                <label style="font-size:12px;font-weight:700;">{{ __('Routine') }}<br>
                    <select name="routine_id" required style="padding:8px;border:1.5px solid #e2e8f0;border-radius:8px;min-width:180px;">
                        <option value="">—</option>
                        @foreach(($routines ?? []) as $r)
                            <option value="{{ $r->id }}">{{ $r->title }}</option>
                        @endforeach
                    </select>
                </label>
                <label style="font-size:12px;font-weight:700;">{{ __('Role') }}<br>
                    <select name="role" required style="padding:8px;border:1.5px solid #e2e8f0;border-radius:8px;">
                        @foreach(['wake' => __('Wake'), 'sleep' => __('Sleep'), 'avoid' => __('Avoid'), 'build' => __('Build'), 'other' => __('Other')] as $k => $lbl)
                            <option value="{{ $k }}">{{ $lbl }}</option>
                        @endforeach
                    </select>
                </label>
                <label style="font-size:12px;font-weight:700;">{{ __('Note') }}<br>
                    <input type="text" name="target_note" maxlength="255" style="padding:8px;border:1.5px solid #e2e8f0;border-radius:8px;">
                </label>
                <button style="padding:9px 18px;border:none;border-radius:9px;background:#059669;color:#fff;font-weight:800;">{{ __('Link') }}</button>
            </form>
        </section>
    </div>
    @endif
</div>

<script>
(function () {
    const startInput = document.querySelector('[name="start_date"]');
    const examInput = document.querySelector('[name="exam_date"]');
    const baseInput = document.querySelector('[name="baseline_daily_minutes"]');
    const idealInput = document.querySelector('[name="ideal_daily_minutes"]');
    const box = document.querySelector('[data-ramp-preview]');
    function fmt(d) { return d || '–'; }
    function tick() {
        const s = startInput?.value, e = examInput?.value;
        const b = parseInt(baseInput?.value || '0', 10), i = parseInt(idealInput?.value || '0', 10);
        const unit = @json(__('min'));
        if (!s || !e) { box.textContent = ''; return; }
        const sd = new Date(s), ed = new Date(e);
        if (isNaN(sd) || isNaN(ed)) { box.textContent = ''; return; }
        const mid = new Date((sd.getTime() + ed.getTime()) / 2);
        const midVal = Math.round((b + i) / 2);
        const rampEnd = new Date(ed.getTime() - 21 * 864e5);
        box.textContent = @json(__('Ramp preview')) + ': ' + fmt(s) + ' → ' + b + unit + ' · ' + fmt(mid.toISOString().slice(0,10)) + ' ≈ ' + midVal + unit + ' · ' + fmt(rampEnd.toISOString().slice(0,10)) + ' → ' + fmt(e);
    }
    [startInput, examInput, baseInput, idealInput].forEach(el => el && el.addEventListener('input', tick));
    tick();
})();
</script>
@endsection
