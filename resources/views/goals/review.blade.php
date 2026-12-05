@extends('layouts.app')

@section('title', __('Weekly review'))

@section('content')
<div dir="rtl" style="max-width:780px;margin:0 auto;padding:20px;">
    <h1 style="font-size:19px;font-weight:800;">{{ __('Weekly review') }} — {{ $goal->title }}</h1>
    <p style="font-size:13px;color:#64748b;">
        {{ app_date($week) }} تا {{ app_date($weekEnd) }}
        <span style="margin-inline-start:8px;">
            <a href="{{ route('goals.review.show', $prevWeek->toDateString()) }}">→ {{ __('Prev week') }}</a>
            ·
            <a href="{{ route('goals.review.show', $nextWeek->toDateString()) }}">{{ __('Next week') }} ←</a>
        </span>
    </p>

    {{-- Summary: 4 metrics vs 3 levels --}}
    <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;margin:12px 0;">
        <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('Week summary') }}</h2>
        @php
            use App\Services\Goals\GoalMetricsService;
            $rows = [
                'minutes' => $metrics['minutes'], 'blocks' => $metrics['blocks'],
                'pages' => $metrics['pages'], 'tasks' => $metrics['tasks_done_leaf'] + $metrics['tasks_done_parent'],
                'active_days' => $metrics['active_days'] ?? 0,
            ];
            $plannedRows = [
                'minutes' => $planned['planned_minutes'] ?? 0, 'blocks' => $planned['planned_blocks'] ?? 0,
                'pages' => $planned['planned_pages'] ?? 0, 'tasks' => $planned['planned_tasks'] ?? 0,
                'active_days' => $planned['planned_active_days'] ?? 0,
            ];
            $max = max(1.0, (float) collect($metrics['moving_avg_7d'])->max('avg_minutes_7d'));
            $pts = [];
            foreach (array_values($metrics['moving_avg_7d']) as $i => $p) {
                $x = count($metrics['moving_avg_7d']) > 1 ? $i * (560 / (count($metrics['moving_avg_7d']) - 1)) : 0;
                $y = 110 - ((float) $p['avg_minutes_7d'] / $max) * 95;
                $pts[] = round($x, 1).','.round($y, 1);
            }
        @endphp
        <table style="width:100%;font-size:13px;border-collapse:collapse;">
            <thead><tr style="color:#94a3b8;"><th></th><th>{{ __('Actual') }}</th><th>{{ __('Planned') }}</th><th>{{ __('Minimum') }}</th><th>{{ __('Target') }}</th><th>{{ __('Stretch') }}</th></tr></thead>
            <tbody>
            @foreach($rows as $m => $actual)
                @php
                    $lv = $levels[$m] ?? ($m === 'tasks' ? ($levels['tasks'] ?? null) : null);
                    $has = is_array($lv) && (($lv['floor'] ?? null) !== null || ($lv['target'] ?? null) !== null || ($lv['stretch'] ?? null) !== null);
                    $f = fn ($v) => $v === null ? '–' : rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
                @endphp
                <tr data-review-row="{{ $m }}" style="border-top:1px solid #f1f5f9;">
                    <td style="font-weight:800;padding:6px;">{{ __($m) }}</td>
                    <td style="padding:6px;">{{ $f($actual) }}</td>
                    <td style="padding:6px;color:#0d9488;">{{ $f($plannedRows[$m] ?? 0) }}</td>
                    <td style="padding:6px;">{{ $has ? $f($lv['floor'] ?? null) : '–' }}</td>
                    <td style="padding:6px;">{{ $has ? $f($lv['target'] ?? null) : '–' }}</td>
                    <td style="padding:6px;">{{ $has ? $f($lv['stretch'] ?? null) : '–' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div style="margin-top:10px;">
            <div style="font-size:12px;color:#64748b;margin-bottom:4px;">{{ __('7-day moving average') }}</div>
            <svg viewBox="0 0 560 120" style="width:100%;height:120px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;" role="img" aria-label="{{ __('Moving average chart') }}">
                <polyline points="{{ implode(' ', $pts) }}" fill="none" stroke="#059669" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>
            </svg>
        </div>
        <div style="font-size:13px;color:#475569;margin-top:8px;display:grid;gap:2px;">
            <span>{{ __('Active days') }}: <strong>{{ $metrics['active_days'] }}</strong></span>
            <span>{{ __('Best day') }}: <strong>{{ $best['date'] ?? '–' }}</strong> ({{ $best['minutes'] ?? 0 }} {{ __('min') }})</span>
            @php
                $byAct = [];
                foreach (($metrics['by_activity_type'] ?? []) as $a => $m) { $byAct[] = '<strong>'.e($a).'</strong> '.e($m).'m'; }
                $byZone = [];
                foreach (($metrics['by_zone'] ?? []) as $z => $m) { $byZone[] = '<strong>#'.e($z).'</strong> '.e($m).'m'; }
                $carriedBits = [];
                foreach ($carried as $c) { $carriedBits[] = '<strong>'.e($c['title']).'</strong> ('.e($c['moves']).'×)'; }
            @endphp
            <span>{{ __('By activity') }}: {!! $byAct !== [] ? implode(', ', $byAct) : '–' !!}</span>
            <span>{{ __('Where studied') }}: {!! $byZone !== [] ? implode(', ', $byZone) : '–' !!}</span>
            <span>{{ __('Beyond plan') }}: {{ __('pulled forward :n times', ['n' => $metrics['pull_forward_count']]) }}</span>
            @if($carriedBits !== [])
                <span>{{ __('Moved many times') }}: {!! implode('، ', $carriedBits) !!}</span>
            @endif
        </div>
    </section>

    {{-- B7.7: per-project summary --}}
    @if(! empty($projectRows))
    <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;margin:12px 0;">
        <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('By project') }}</h2>
        <table style="width:100%;font-size:13px;border-collapse:collapse;">
            <thead><tr style="color:#94a3b8;"><th></th><th>{{ __('Minutes') }}</th><th>{{ __('Blocks') }}</th><th>{{ __('Pages') }}</th><th>{{ __('Tasks') }}</th></tr></thead>
            <tbody>
            @foreach($projectRows as $pr)
                <tr data-review-project-row="{{ $pr['project_id'] }}" style="border-top:1px solid #f1f5f9;">
                    <td style="font-weight:800;padding:6px;">📁 {{ $pr['name'] }}</td>
                    <td style="padding:6px;">{{ $pr['minutes'] }}@if(! empty($pr['levels']['minutes'])) <span style="color:#94a3b8;">/ {{ $pr['levels']['minutes']['floor'] ?? '–' }}·{{ $pr['levels']['minutes']['target'] ?? '–' }}·{{ $pr['levels']['minutes']['stretch'] ?? '–' }}</span>@endif</td>
                    <td style="padding:6px;">{{ $pr['blocks'] }}</td>
                    <td style="padding:6px;">{{ $pr['pages'] }}</td>
                    <td style="padding:6px;">{{ $pr['tasks'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
    @endif

    {{-- B7.7: planned but undone sections --}}
    @if(! empty($undone))
    <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;margin:12px 0;">
        <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('Planned but not done yet') }}</h2>
        @foreach($undone as $u)
            <div data-undone-row style="display:flex;gap:8px;font-size:13px;padding:5px 0;border-top:1px solid #f8fafc;">
                <span style="font-weight:700;">{{ $u['title'] }}</span>
                <span style="color:#94a3b8;">{{ $u['date'] }}</span>
                <span style="margin-inline-start:auto;color:#475569;">{{ $u['expected'] }} {{ $u['unit'] ?? '' }} · {{ __('done') }} {{ $u['done'] }}</span>
            </div>
        @endforeach
    </section>
    @endif

    {{-- Big leaks (no judgment) --}}
    <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;margin:12px 0;">
        <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('Biggest leaks of the week') }}</h2>
        @forelse($leaks as $l)
            <div style="display:flex;font-size:13px;padding:4px 0;border-top:1px solid #f8fafc;">
                <span>{{ $l['title'] }}</span>
                <span style="margin-inline-start:auto;color:#64748b;">{{ $l['minutes'] }} {{ __('min') }}</span>
            </div>
        @empty
            <p style="font-size:13px;color:#94a3b8;margin:0;">{{ __('No leaks recorded — calm week.') }}</p>
        @endforelse
    </section>

    {{-- Three questions (autosave) --}}
    <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;margin:12px 0;">
        <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('Three questions') }}</h2>
        <form id="reviewForm" method="POST" action="{{ route('goals.review.store', $week->toDateString()) }}" style="display:grid;gap:10px;">
            @csrf
            <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('What worked?') }}
                <textarea name="what_worked" rows="2" style="padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:9px;font-weight:400;">{{ old('what_worked', $review->what_worked ?? '') }}</textarea>
            </label>
            <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('What did not?') }}
                <textarea name="what_didnt" rows="2" style="padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:9px;font-weight:400;">{{ old('what_didnt', $review->what_didnt ?? '') }}</textarea>
            </label>
            <label style="display:grid;gap:4px;font-size:13px;font-weight:700;">{{ __('Focus next week?') }}
                <textarea name="next_focus" rows="2" style="padding:9px 12px;border:1.5px solid #e2e8f0;border-radius:9px;font-weight:400;">{{ old('next_focus', $review->next_focus ?? '') }}</textarea>
            </label>
            <div style="font-size:12px;color:#94a3b8;" data-autosave-note></div>
        </form>
    </section>

    {{-- Suggest (B4) + next week levels --}}
    <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;margin:12px 0;">
        <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('Next week levels') }} ({{ app_date($nextWeek) }})</h2>
        <button type="button" id="rvSuggest" data-url="{{ route('goals.weeks.suggest', $nextWeek->toDateString()) }}" style="padding:8px 18px;border-radius:9px;border:1.5px dashed #059669;background:#ecfdf5;color:#047857;font-weight:800;">✨ {{ __('Suggest') }}</button>
        <div id="rvSuggestOut" style="margin-top:8px;display:grid;gap:6px;font-size:13px;"></div>
        <form method="POST" action="{{ route('goals.weeks.update', $nextWeek->toDateString()) }}" id="rvLevelsForm" style="margin-top:8px;overflow-x:auto;">
            @csrf @method('PUT')
            <input type="hidden" name="origin" value="manual" id="rvOrigin">
            <input type="hidden" name="suggested_levels" value="" id="rvSuggested">
            @php $rvStudyDays = \App\Http\Controllers\GoalWeekTargetController::studyDays(auth()->user(), $goal, $nextWeek); @endphp
            <div style="display:flex;gap:12px;align-items:center;font-size:13px;margin-bottom:8px;">
                <span style="font-weight:800;">{{ __('Enter as') }}:</span>
                <label style="display:flex;gap:4px;align-items:center;"><input type="radio" name="input_mode" value="total" checked> {{ __('Weekly total') }}</label>
                <label style="display:flex;gap:4px;align-items:center;"><input type="radio" name="input_mode" value="daily"> {{ __('Daily average') }} (× {{ $rvStudyDays }} {{ __('study days') }})</label>
            </div>
            <table style="font-size:13px;border-collapse:collapse;">
                <thead><tr style="color:#94a3b8;"><th></th><th>{{ __('Minimum') }}</th><th>{{ __('Target') }}</th><th>{{ __('Stretch') }}</th></tr></thead>
                <tbody>
                @foreach(['minutes' => __('Minutes'), 'blocks' => __('Blocks'), 'pages' => __('Pages'), 'tasks' => __('Tasks'), 'active_days' => __('Active days')] as $m => $lbl)
                    <tr>
                        <td style="font-weight:800;padding:4px 6px;">{{ $lbl }}</td>
                        @foreach(['floor', 'target', 'stretch'] as $k)
                            <td style="padding:4px;"><input type="number" step="any" min="0" max="999999" name="levels[{{ $m }}][{{ $k }}]" value="{{ $nextLevels[$m][$k] ?? '' }}" style="width:90px;padding:6px 8px;border:1.5px solid #e2e8f0;border-radius:8px;"></td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div style="margin-top:8px;"><button type="submit" style="padding:9px 22px;border:none;border-radius:9px;background:#059669;color:#fff;font-weight:800;">{{ __('Save next week') }}</button></div>
        </form>
    </section>
</div>

<script>
(function () {
    // Autosave review (debounced).
    const form = document.getElementById('reviewForm');
    const note = document.querySelector('[data-autosave-note]');
    if (form) {
        let t = null;
        form.addEventListener('input', () => {
            clearTimeout(t);
            t = setTimeout(async () => {
                const fd = new FormData(form);
                try {
                    await fetch(form.action, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                        body: fd,
                    });
                    if (note) note.textContent = @json(__('Saved'));
                } catch (e) { /* offline: keep text */ }
            }, 800);
        });
    }
    // Suggest → prefill next-week form.
    const btn = document.getElementById('rvSuggest');
    const out = document.getElementById('rvSuggestOut');
    const lvForm = document.getElementById('rvLevelsForm');
    if (btn && out && lvForm) {
        btn.addEventListener('click', async () => {
            btn.disabled = true;
            try {
                const j = await (await fetch(btn.dataset.url, { headers: { Accept: 'application/json' } })).json();
                const s = j.suggestion;
                let html = '<ul style="margin:0;padding-inline-start:18px;color:#475569;">'
                    + (s.reasons || []).map(x => '<li>' + String(x.text_fa || '').replace(/</g, '&lt;') + '</li>').join('') + '</ul>';
                out.innerHTML = html + '<div><button type="button" id="rvApply" style="padding:7px 16px;border:none;border-radius:8px;background:#059669;color:#fff;font-weight:800;">اعمال در فرم</button></div>';
                document.getElementById('rvApply').addEventListener('click', () => {
                    for (const m of ['minutes', 'blocks', 'pages', 'tasks']) {
                        for (const k of ['floor', 'target', 'stretch']) {
                            const inp = lvForm.querySelector(`[name="levels[${m}][${k}]"]`);
                            const v = (s.levels || {})[m]?.[k];
                            if (inp && v !== undefined && v !== null) inp.value = v;
                        }
                    }
                    document.getElementById('rvSuggested').value = JSON.stringify(s.levels || {});
                    document.getElementById('rvOrigin').value = 'suggestion';
                });
                lvForm.addEventListener('input', () => {
                    const o = document.getElementById('rvOrigin');
                    if (o && o.value === 'suggestion') o.value = 'edited_suggestion';
                }, { once: false });
            } finally { btn.disabled = false; }
        });
    }
})();
</script>
@endsection
