{{-- Goal this week (B3). Props: $goalCard, $compact=false. Neutral wording only: no red, no failure words. --}}
@php
    use App\Services\Goals\GoalMetricsService;
    $gc = $goalCard ?? null;
    $compact = $compact ?? false;
    $metricMeta = [
        'minutes' => ['label' => __('Minutes'), 'unit' => __('min'), 'actual' => $gc['metrics']['minutes'] ?? 0],
        'blocks' => ['label' => __('Blocks'), 'unit' => '', 'actual' => $gc['metrics']['blocks'] ?? 0],
        'pages' => ['label' => __('Pages'), 'unit' => '', 'actual' => $gc['metrics']['pages'] ?? 0],
        'tasks' => ['label' => __('Tasks'), 'unit' => '', 'actual' => $gc['metrics']['tasks_done_leaf'] ?? 0],
    ];
    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    $studyDays = max(1, (int) ($gc['study_days'] ?? 7));
    $avgFmt = fn ($v) => $v === null ? '–' : $fmt($v / $studyDays);
@endphp
<div data-goal-card style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:12px 14px;margin-bottom:12px;">
    @if(! $gc || ! ($gc['goal'] ?? null))
        <div style="display:flex;align-items:center;gap:8px;font-size:13px;color:#475569;">
            <span>🎯 {{ __('No active goal yet.') }}</span>
            <a href="{{ route('goals.setup') }}" style="margin-inline-start:auto;font-weight:800;color:#059669;">{{ __('Set up your goal') }}</a>
        </div>
    @else
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
            <strong style="font-size:13.5px;">🎯 {{ $gc['goal']->title }}</strong>
            <span style="font-size:11px;color:#94a3b8;">{{ app_date(\Carbon\Carbon::parse($gc['week_start'])) }}</span>
            <a href="{{ route('goals.edit') }}" style="margin-inline-start:auto;font-size:12px;font-weight:700;color:#059669;">{{ __('Goal settings') }}</a>
        </div>

        @php $shown = 0; @endphp
        @foreach($metricMeta as $m => $meta)
            @php
                $lv = $gc['levels'][$m] ?? null;
                if (! is_array($lv)) continue;
                if (($lv['floor'] ?? null) === null && ($lv['target'] ?? null) === null && ($lv['stretch'] ?? null) === null) continue;
                $shown++;
                $actual = (float) $meta['actual'];
                $st = GoalMetricsService::levelStatus($actual, ['floor' => $lv['floor'] ?? null, 'target' => $lv['target'] ?? null, 'stretch' => $lv['stretch'] ?? null]);
                $scale = max(1.0, (float) ($lv['stretch'] ?? $lv['target'] ?? $lv['floor'] ?? $actual), $actual);
                $pct = fn ($v) => $v === null ? null : max(0, min(100, $v / $scale * 100));
                $msg = match ($st['status']) {
                    'stretch' => __('Beyond plan ✦'),
                    'target' => $st['next'] ? __(':n to stretch', ['n' => app_num($fmt($st['gap']))]) : __('On target'),
                    'floor' => __(':n to target', ['n' => app_num($fmt($st['gap']))]),
                    default => __(':n to minimum', ['n' => app_num($fmt($st['gap'] ?? 0))]),
                };
            @endphp
            @if(! $compact || $shown <= 2)
            <div data-goal-row="{{ $m }}" style="margin:8px 0;">
                <div style="display:flex;gap:8px;align-items:baseline;font-size:12.5px;">
                    <span style="font-weight:800;">{{ $meta['label'] }}</span>
                    <span style="color:#0f172a;font-weight:800;">{{ app_num($fmt($actual)) }} {{ $meta['unit'] }}</span>
                    <span style="color:#64748b;">/ {{ app_num($fmt($lv['floor'] ?? 0)) }} · {{ app_num($fmt($lv['target'] ?? 0)) }} · {{ app_num($fmt($lv['stretch'] ?? 0)) }}</span>
                    <span style="color:#94a3b8;font-size:11.5px;">({{ app_num($avgFmt($lv['floor'] ?? null)) }}/{{ app_num($avgFmt($lv['target'] ?? null)) }}/{{ app_num($avgFmt($lv['stretch'] ?? null)) }} {{ __('per day') }})</span>
                    <span style="color:#94a3b8;">({{ app_num($avgFmt($lv['floor'] ?? null)) }}/{{ app_num($avgFmt($lv['target'] ?? null)) }}/{{ app_num($avgFmt($lv['stretch'] ?? null)) }} {{ __('per day') }})</span>
                    <span style="margin-inline-start:auto;color:#475569;">{{ $msg }}</span>
                </div>
                <div style="position:relative;height:8px;background:#f1f5f9;border-radius:99px;margin-top:4px;">
                    <div style="position:absolute;inset-inline-start:0;top:0;bottom:0;width:{{ max(0, min(100, $actual / $scale * 100)) }}%;background:#059669;border-radius:99px;"></div>
                    @foreach(['floor' => '#94a3b8', 'target' => '#0d9488', 'stretch' => '#065f46'] as $k => $c)
                        @if(($lv[$k] ?? null) !== null)
                            <span title="{{ $k }}" style="position:absolute;top:-2px;bottom:-2px;inset-inline-start:{{ $pct($lv[$k]) }}%;width:2px;background:{{ $c }};"></span>
                        @endif
                    @endforeach
                </div>
            </div>
            @endif
        @endforeach
        @if(! empty($gc['projects']))
            <div data-goal-projects style="border-top:1px dashed #e2e8f0;margin-top:8px;padding-top:6px;display:grid;gap:4px;">
                @foreach($gc['projects'] as $pr)
                    @php
                        $plv = $pr['levels']['minutes'] ?? null;
                        $hasPl = is_array($plv) && (($plv['floor'] ?? null) !== null || ($plv['target'] ?? null) !== null || ($plv['stretch'] ?? null) !== null);
                    @endphp
                    @if($hasPl || ($pr['minutes'] ?? 0) > 0)
                    <div data-goal-project-row="{{ $pr['project_id'] }}" style="display:flex;gap:8px;font-size:12px;color:#475569;">
                        <span style="font-weight:800;">📁 {{ $pr['name'] }}</span>
                        <span>{{ $fmt($pr['minutes'] ?? 0) }} {{ __('min') }}</span>
                        @if($hasPl)<span style="color:#94a3b8;">/ {{ $fmt($plv['floor'] ?? 0) }} · {{ $fmt($plv['target'] ?? 0) }} · {{ $fmt($plv['stretch'] ?? 0) }}</span>@endif
                    </div>
                    @endif
                @endforeach
            </div>
        @endif
        @if($shown === 0)
            <p style="font-size:12.5px;color:#64748b;margin:4px 0;">{{ __('No weekly levels yet — set minimum / target / stretch below.') }}</p>
        @endif

        @if(! $compact && ! empty($gc['today']['share']))
            <div data-goal-today style="font-size:12.5px;color:#475569;border-top:1px dashed #e2e8f0;margin-top:8px;padding-top:8px;display:grid;gap:2px;">
                @foreach(['minutes' => __('Minutes'), 'blocks' => __('Blocks'), 'pages' => __('Pages')] as $m => $lbl)
                    @php $sh = $gc['today']['share'][$m]['floor'] ?? null; @endphp
                    @if($sh)
                        <span>{{ __('For the week minimum, :n :unit today is enough.', ['n' => $sh['share_today'], 'unit' => $lbl]) }}</span>
                    @endif
                @endforeach
            </div>
        @endif

        @if(! $compact)
        <details data-goal-form-wrap style="margin-top:8px;">
            <summary style="font-size:12.5px;font-weight:800;color:#059669;cursor:pointer;">{{ __('Edit weekly levels') }}</summary>
            <form method="POST" action="{{ route('goals.weeks.update', $gc['week_start']) }}" data-goal-form style="margin-top:8px;overflow-x:auto;">
                @csrf @method('PUT')
                <input type="hidden" name="origin" value="manual" data-goal-origin>
                <input type="hidden" name="suggested_levels" value="" data-goal-suggested>
                <div style="display:flex;gap:12px;align-items:center;font-size:12.5px;margin-bottom:8px;">
                    <span style="font-weight:800;">{{ __('Enter as') }}:</span>
                    <label style="display:flex;gap:4px;align-items:center;"><input type="radio" name="input_mode" value="total" checked> {{ __('Weekly total') }}</label>
                    <label style="display:flex;gap:4px;align-items:center;"><input type="radio" name="input_mode" value="daily"> {{ __('Daily average') }} (× {{ $studyDays }} {{ __('study days') }})</label>
                </div>
                <table style="font-size:12.5px;border-collapse:collapse;min-width:100%;">
                    <thead><tr style="color:#94a3b8;">
                        <th></th><th>{{ __('Minimum') }}</th><th>{{ __('Target') }}</th><th>{{ __('Stretch') }}</th><th>{{ __('Last week') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach($metricMeta as $m => $meta)
                        <tr>
                            <td style="font-weight:800;padding:4px 6px;">{{ $meta['label'] }}</td>
                            @foreach(['floor', 'target', 'stretch'] as $k)
                                <td style="padding:4px;">
                                    <input type="number" step="any" min="0" max="999999" name="levels[{{ $m }}][{{ $k }}]"
                                        value="{{ old("levels.{$m}.{$k}", $gc['levels'][$m][$k] ?? '') }}"
                                        placeholder="{{ $gc['prev_levels'][$m][$k] ?? '' }}"
                                        style="width:90px;padding:6px 8px;border:1.5px solid #e2e8f0;border-radius:8px;">
                                </td>
                            @endforeach
                            <td style="padding:4px 6px;color:#94a3b8;white-space:nowrap;">{{ __('Actual') }}: {{ $fmt($gc['prev_actual'][$m] ?? 0) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap;">
                    <button type="submit" style="padding:8px 18px;border:none;border-radius:9px;background:#059669;color:#fff;font-weight:800;">{{ __('Save levels') }}</button>
                    <button type="submit" form="goalCopyForm" style="padding:8px 18px;border-radius:9px;border:1px solid #a7f3d0;background:#fff;color:#047857;font-weight:700;">{{ __('Copy from last week') }}</button>
                    <button type="button" data-goal-suggest data-url="{{ route('goals.weeks.suggest', $gc['week_start']) }}" style="padding:8px 18px;border-radius:9px;border:1.5px dashed #059669;background:#ecfdf5;color:#047857;font-weight:800;">✨ {{ __('Suggest') }}</button>
                </div>
                @if(! empty($gc['projects']))
                <details data-goal-projects-form style="margin-top:8px;">
                    <summary style="font-size:12.5px;font-weight:800;color:#059669;cursor:pointer;">{{ __('Per-project levels') }}</summary>
                    <div style="margin-top:6px;display:grid;gap:8px;">
                        @foreach($gc['projects'] as $pr)
                            <div style="border:1px solid #eef2f7;border-radius:8px;padding:6px 8px;">
                                <div style="font-size:12.5px;font-weight:800;">📁 {{ $pr['name'] }}</div>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px;">
                                    @foreach(['minutes' => __('Min'), 'blocks' => __('Blocks'), 'pages' => __('Pages'), 'tasks' => __('Tasks')] as $m => $mlbl)
                                        <div style="font-size:11.5px;color:#64748b;">{{ $mlbl }}<br>
                                            @foreach(['floor' => 'F', 'target' => 'T', 'stretch' => 'S'] as $k => $kabbr)
                                                <input type="number" step="any" min="0" max="999999" name="project_levels[{{ $pr['project_id'] }}][{{ $m }}][{{ $k }}]"
                                                    value="{{ old("project_levels.{$pr['project_id']}.{$m}.{$k}", $pr['levels'][$m][$k] ?? '') }}"
                                                    placeholder="{{ $kabbr }}" title="{{ $kabbr }}"
                                                    style="width:64px;padding:5px 6px;border:1.5px solid #e2e8f0;border-radius:7px;">
                                            @endforeach
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </details>
                @endif
                <div data-goal-suggest-result style="margin-top:8px;display:grid;gap:6px;"></div>
            </form>
            <form id="goalCopyForm" method="POST" action="{{ route('goals.weeks.copy', $gc['week_start']) }}">@csrf</form>
        </details>
        <script>
        (function () {
            const card = document.currentScript?.closest('[data-goal-card]');
            if (!card || card.dataset.goalSuggestWired) return;
            card.dataset.goalSuggestWired = '1';
            const btn = card.querySelector('[data-goal-suggest]');
            const box = card.querySelector('[data-goal-suggest-result]');
            const form = card.querySelector('[data-goal-form]');
            if (!btn || !box || !form) return;
            const originInput = form.querySelector('[data-goal-origin]');
            const snapInput = form.querySelector('[data-goal-suggested]');
            form.addEventListener('input', () => {
                if (originInput && originInput.value === 'suggestion') originInput.value = 'edited_suggestion';
            });
            btn.addEventListener('click', async () => {
                btn.disabled = true;
                box.innerHTML = '<span style="font-size:12.5px;color:#64748b;">…</span>';
                try {
                    const r = await fetch(btn.dataset.url, { headers: { 'Accept': 'application/json' } });
                    const j = await r.json();
                    if (!j.ok) throw new Error('bad');
                    const s = j.suggestion, cur = j.current_levels || {};
                    const fmt = v => (v === null || v === undefined || v === '') ? '–' : v;
                    let html = '<div style="background:#f8fafc;border:1px dashed #a7f3d0;border-radius:10px;padding:10px 12px;font-size:12.5px;display:grid;gap:6px;">';
                    for (const m of ['minutes', 'blocks']) {
                        const lv = (s.levels || {})[m];
                        if (!lv) continue;
                        const c = cur[m] || {};
                        html += '<div><strong>' + m + '</strong>: ' + fmt(c.floor) + '/' + fmt(c.target) + '/' + fmt(c.stretch)
                            + ' → <strong>' + lv.floor + '/' + lv.target + '/' + lv.stretch + '</strong></div>';
                    }
                    html += '<ul style="margin:0;padding-inline-start:18px;color:#475569;">'
                        + (s.reasons || []).map(x => '<li>' + String(x.text_fa || '').replace(/</g, '&lt;') + '</li>').join('')
                        + '</ul>';
                    html += '<div><button type="button" data-goal-apply style="padding:7px 16px;border:none;border-radius:8px;background:#059669;color:#fff;font-weight:800;">'
                        + 'اعمال در فرم' + '</button></div></div>';
                    box.innerHTML = html;
                    box.querySelector('[data-goal-apply]').addEventListener('click', () => {
                        for (const m of ['minutes', 'blocks', 'pages', 'tasks']) {
                            for (const k of ['floor', 'target', 'stretch']) {
                                const inp = form.querySelector(`[name="levels[${m}][${k}]"]`);
                                const v = (s.levels || {})[m]?.[k];
                                if (inp && v !== undefined && v !== null) inp.value = v;
                            }
                        }
                        if (snapInput) snapInput.value = JSON.stringify(s.levels || {});
                        if (originInput) originInput.value = 'suggestion';
                    });
                } catch (e) {
                    box.innerHTML = '';
                } finally {
                    btn.disabled = false;
                }
            });
        })();
        </script>
        @endif
    @endif
</div>
