@extends('layouts.app')
@section('title', __('Split task into parts'))
@section('content')
<div style="max-width:760px;margin:0 auto;padding:20px;">
    <h1 style="font-size:18px;">{{ __('Split into parts') }} — {{ $task->title }}</h1>
    <p style="font-size:13px;color:#64748b;" data-split-meta>
        {{ __('Planned') }}: <strong data-f-planned>{{ $stats['planned_pages'] ?? '–' }}</strong> ·
        {{ __('Scheduled') }}: <strong>{{ $stats['scheduled_pages'] }}</strong> ·
        {{ __('Done') }}: <strong>{{ $stats['done_pages'] }}</strong> ·
        {{ __('Unscheduled') }}: <strong>{{ $stats['unscheduled_pages'] ?? '–' }}</strong>
    </p>
    <p style="font-size:13px;color:#475569;" data-speed-line>
        @if($speed['pages_per_hour'])
            {{ __('Speed') }}: <strong data-f-speed>{{ $speed['pages_per_hour'] }}</strong> {{ __('p/h') }}
            ({{ $speed['source'] }} · {{ $speed['confidence'] }} · {{ $speed['sample_count'] }} {{ __('samples') }})
        @else
            {{ __('No reliable speed yet — enter manually') }}
        @endif
    </p>
    <form id="splitForm" method="POST" action="{{ route('plans.tasks.split.store', $task) }}">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
        <div style="display:grid;gap:10px;">
            <label>{{ __('Mode') }}
                <select name="mode" id="splitMode" style="width:100%;padding:8px;border:1px solid #e2e8f0;border-radius:8px;">
                    <option value="parts_count">{{ __('Parts count') }}</option>
                    <option value="pages_per_part">{{ __('Pages per part') }}</option>
                    <option value="minutes_per_part">{{ __('Minutes per part') }}</option>
                    <option value="custom_percents">{{ __('Custom percents') }}</option>
                </select>
            </label>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <label>{{ __('Parts count') }}<br><input type="number" name="parts_count" value="4" min="1" max="50" style="padding:8px;border:1px solid #e2e8f0;border-radius:8px;width:140px;"></label>
                <label>{{ __('Pages per part') }}<br><input type="number" name="pages_per_part" step="0.5" style="padding:8px;border:1px solid #e2e8f0;border-radius:8px;width:140px;"></label>
                <label>{{ __('Minutes per part') }}<br><input type="number" name="minutes_per_part" style="padding:8px;border:1px solid #e2e8f0;border-radius:8px;width:140px;"></label>
                <label>{{ __('Custom percents (comma separated)') }}<br><input type="text" id="customPercents" placeholder="50,30,20" style="padding:8px;border:1px solid #e2e8f0;border-radius:8px;width:200px;"></label>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <label>{{ __('Speed (pages/hour, optional)') }}<br><input type="number" name="speed_pages_per_hour" step="0.1" value="{{ $speed['pages_per_hour'] ?? '' }}" style="padding:8px;border:1px solid #e2e8f0;border-radius:8px;width:160px;"></label>
                <label>{{ __('Total pages (if no target)') }}<br><input type="number" name="planned_pages" step="0.5" value="{{ $stats['planned_pages'] ?? '' }}" style="padding:8px;border:1px solid #e2e8f0;border-radius:8px;width:160px;"></label>
                <label style="align-self:end;"><input type="checkbox" name="set_planned_pages" value="1"> {{ __('Save as planned_pages') }}</label>
                <label style="align-self:end;"><input type="checkbox" name="make_subtasks" value="1"> {{ __('Make subtasks') }}</label>
            </div>
            <button type="button" id="previewBtn" style="padding:10px;border-radius:8px;border:1px solid #7c3aed;color:#7c3aed;background:#fff;font-weight:700;">{{ __('Preview') }}</button>
            <div id="previewBox" style="font-size:13px;color:#334155;"></div>
            <div id="partsBox" style="display:grid;gap:8px;"></div>
            <button type="submit" id="saveBtn" style="padding:12px;border-radius:8px;border:none;background:#7c3aed;color:#fff;font-weight:800;">{{ __('Save parts') }}</button>
        </div>
    </form>
</div>
<script>
(function () {
    const form = document.getElementById('splitForm');
    const previewBox = document.getElementById('previewBox');
    const partsBox = document.getElementById('partsBox');
    const saveBtn = document.getElementById('saveBtn');
    let previewParts = [];
    document.getElementById('previewBtn').addEventListener('click', async () => {
        const fd = new FormData(form);
        const mode = fd.get('mode');
        const params = new URLSearchParams({ mode });
        if (fd.get('parts_count')) params.set('parts_count', fd.get('parts_count'));
        if (fd.get('pages_per_part')) params.set('pages_per_part', fd.get('pages_per_part'));
        if (fd.get('minutes_per_part')) params.set('minutes_per_part', fd.get('minutes_per_part'));
        if (fd.get('speed_pages_per_hour')) params.set('speed_pages_per_hour', fd.get('speed_pages_per_hour'));
        const cp = document.getElementById('customPercents').value.trim();
        if (mode === 'custom_percents' && cp) {
            cp.split(',').forEach(v => params.append('custom_percents[]', v.trim()));
        }
        const res = await fetch(@json(route('plans.tasks.split.preview', $task)) + '?' + params.toString(), { headers: { Accept: 'application/json' } });
        const j = await res.json();
        previewParts = j.parts || [];
        previewBox.innerHTML = '<strong>' + @json(__('Speed')) + ':</strong> ' + (j.speed.pages_per_hour ?? '–') + ' (' + j.speed.source + ' · ' + j.speed.confidence + ')';
        partsBox.innerHTML = '';
        const today = new Date().toISOString().slice(0, 10);
        previewParts.forEach((p, i) => {
            const row = document.createElement('div');
            row.style.cssText = 'display:flex;gap:6px;align-items:center;flex-wrap:wrap;border:1px solid #eef2f7;border-radius:8px;padding:8px;';
            row.innerHTML = '<strong>#' + (i + 1) + '</strong>'
                + '<label>pages <input type="number" step="0.1" name="parts[' + i + '][expected_quantity]" value="' + p.pages + '" style="width:90px;padding:6px;border:1px solid #e2e8f0;border-radius:6px;"></label>'
                + '<label>minutes <input type="number" name="parts[' + i + '][expected_minutes]" value="' + (p.expected_minutes ?? '') + '" style="width:90px;padding:6px;border:1px solid #e2e8f0;border-radius:6px;"></label>'
                + '<label>date <input type="date" name="parts[' + i + '][date]" value="' + today + '" required style="padding:6px;border:1px solid #e2e8f0;border-radius:6px;"></label>'
                + '<label>zone <input type="number" name="parts[' + i + '][day_zone_id]" style="width:80px;padding:6px;border:1px solid #e2e8f0;border-radius:6px;"></label>';
            partsBox.appendChild(row);
        });
    });
    form.addEventListener('submit', (e) => {
        const cp = document.getElementById('customPercents').value.trim();
        if (form.mode.value === 'custom_percents' && cp) {
            cp.split(',').forEach(v => {
                const h = document.createElement('input');
                h.type = 'hidden'; h.name = 'custom_percents[]'; h.value = v.trim();
                form.appendChild(h);
            });
        }
        saveBtn.disabled = true;
    });
})();
</script>
@endsection
