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
<div class="tl-ctx" data-goal-card>
    @if(! $gc || ! ($gc['goal'] ?? null))
        <div class="tl-ctx-head">
            <span class="tl-ctx-ico" aria-hidden="true">🎯</span>
            <div class="tl-ctx-txt">
                <p class="tl-ctx-title">{{ __('No active goal yet.') }}</p>
                <p class="tl-ctx-sub">{{ __('Track weekly levels toward your goal.') }}</p>
            </div>
            <a class="tl-ctx-act" href="{{ route('goals.setup') }}">{{ __('Set up your goal') }}</a>
        </div>
    @else
        <div class="tl-ctx-head">
            <span class="tl-ctx-ico" aria-hidden="true">🎯</span>
            <div class="tl-ctx-txt">
                <p class="tl-ctx-title">{{ $gc['goal']->title }}</p>
                <p class="tl-ctx-sub pl-tnum">{{ app_date(\Carbon\Carbon::parse($gc['week_start'])) }}</p>
            </div>
            <a class="tl-ctx-act" href="{{ route('goals.edit') }}">{{ __('Goal settings') }}</a>
        </div>

        <div class="tl-ctx-body">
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
                <div class="tl-ctx-sec" data-goal-row="{{ $m }}">
                    <div class="tl-mrow-top">
                        <span class="tl-mname">{{ $meta['label'] }}</span>
                        <span class="tl-mval pl-tnum">{{ app_num($fmt($actual)) }} {{ $meta['unit'] }}</span>
                        <span class="tl-mtgt pl-tnum">/ {{ app_num($fmt($lv['floor'] ?? 0)) }} · {{ app_num($fmt($lv['target'] ?? 0)) }} · {{ app_num($fmt($lv['stretch'] ?? 0)) }}</span>
                        <span class="tl-mmsg">{{ $msg }}</span>
                    </div>
                    <div class="tl-mbar" role="img" aria-label="{{ $meta['label'] }}">
                        <i style="width:{{ max(0, min(100, $actual / $scale * 100)) }}%;"></i>
                        @foreach(['floor' => '#94a3b8', 'target' => '#0d9488', 'stretch' => '#065f46'] as $k => $c)
                            @if(($lv[$k] ?? null) !== null)
                                <u title="{{ $k }}" style="inset-inline-start:{{ $pct($lv[$k]) }}%;background:{{ $c }};"></u>
                            @endif
                        @endforeach
                    </div>
                    <p class="tl-mavg pl-tnum">{{ app_num($avgFmt($lv['floor'] ?? null)) }} / {{ app_num($avgFmt($lv['target'] ?? null)) }} / {{ app_num($avgFmt($lv['stretch'] ?? null)) }} {{ __('per day') }}</p>
                </div>
                @endif
            @endforeach
            @if(! empty($gc['projects']))
                <div class="tl-ctx-sec" data-goal-projects>
                    @foreach($gc['projects'] as $pr)
                        @php
                            $plv = $pr['levels']['minutes'] ?? null;
                            $hasPl = is_array($plv) && (($plv['floor'] ?? null) !== null || ($plv['target'] ?? null) !== null || ($plv['stretch'] ?? null) !== null);
                        @endphp
                        @if($hasPl || ($pr['minutes'] ?? 0) > 0)
                        <div class="tl-prow" data-goal-project-row="{{ $pr['project_id'] }}">
                            <span style="font-weight:800;">📁 {{ $pr['name'] }}</span>
                            <span class="pl-tnum">{{ app_num($fmt($pr['minutes'] ?? 0)) }} {{ __('min') }}</span>
                            @if($hasPl)<span class="pl-tnum" style="color:#94a3b8;">/ {{ app_num($fmt($plv['floor'] ?? 0)) }} · {{ app_num($fmt($plv['target'] ?? 0)) }} · {{ app_num($fmt($plv['stretch'] ?? 0)) }}</span>@endif
                        </div>
                        @endif
                    @endforeach
                </div>
            @endif
            @if($shown === 0)
                <div class="tl-ctx-empty">
                    <span class="e-ico" aria-hidden="true">📊</span>
                    <p>{{ __('No weekly levels yet — set minimum / target / stretch below.') }}</p>
                    @if($compact)
                        <a class="tl-ctx-act" href="{{ route('goals.edit') }}">{{ __('Edit weekly levels') }}</a>
                    @endif
                </div>
            @endif

            @if(! $compact && ! empty($gc['today']['share']))
                <div class="tl-ctx-sec" data-goal-today>
                    <p class="tl-ctx-cap">{{ __('Today') }}</p>
                    @foreach(['minutes' => __('Minutes'), 'blocks' => __('Blocks'), 'pages' => __('Pages')] as $m => $lbl)
                        @php $sh = $gc['today']['share'][$m]['floor'] ?? null; @endphp
                        @if($sh)
                            <p class="tl-share">{{ __('For the week minimum, :n :unit today is enough.', ['n' => app_num($sh['share_today']), 'unit' => $lbl]) }}</p>
                        @endif
                    @endforeach
                </div>
            @endif

            @if(! $compact)
            <details class="tl-details" data-goal-form-wrap>
                <summary>{{ __('Edit weekly levels') }}</summary>
                <div class="tl-details-body">
                    <form method="POST" action="{{ route('goals.weeks.update', $gc['week_start']) }}" data-goal-form>
                        @csrf @method('PUT')
                        <input type="hidden" name="origin" value="manual" data-goal-origin>
                        <input type="hidden" name="suggested_levels" value="" data-goal-suggested>
                        <div class="tl-prow" style="font-weight:800;">
                            <span>{{ __('Enter as') }}:</span>
                            <label style="display:flex;gap:4px;align-items:center;font-weight:700;"><input type="radio" name="input_mode" value="total" checked> {{ __('Weekly total') }}</label>
                            <label style="display:flex;gap:4px;align-items:center;font-weight:700;"><input type="radio" name="input_mode" value="daily"> {{ __('Daily average') }} (× {{ app_num($studyDays) }} {{ __('study days') }})</label>
                        </div>
                        <table class="tl-lv">
                            <thead><tr>
                                <th></th><th>{{ __('Minimum') }}</th><th>{{ __('Target') }}</th><th>{{ __('Stretch') }}</th><th>{{ __('Last week') }}</th>
                            </tr></thead>
                            <tbody>
                            @foreach($metricMeta as $m => $meta)
                                <tr>
                                    <td style="font-weight:800;">{{ $meta['label'] }}</td>
                                    @foreach(['floor', 'target', 'stretch'] as $k)
                                        <td>
                                            <input type="number" step="any" min="0" max="999999" name="levels[{{ $m }}][{{ $k }}]"
                                                value="{{ old("levels.{$m}.{$k}", $gc['levels'][$m][$k] ?? '') }}"
                                                placeholder="{{ $gc['prev_levels'][$m][$k] ?? '' }}">
                                        </td>
                                    @endforeach
                                    <td style="color:#94a3b8;white-space:nowrap;" class="pl-tnum">{{ __('Actual') }}: {{ app_num($fmt($gc['prev_actual'][$m] ?? 0)) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        <div class="tl-btn-row">
                            <button type="submit" class="pl-btn-primary">{{ __('Save levels') }}</button>
                            <button type="submit" form="goalCopyForm" class="pl-btn-ghost">{{ __('Copy from last week') }}</button>
                            <button type="button" data-goal-suggest data-url="{{ route('goals.weeks.suggest', $gc['week_start']) }}" class="pl-btn-ghost" style="border-style:dashed;color:#047857;">✨ {{ __('Suggest') }}</button>
                        </div>
                        @if(! empty($gc['projects']))
                        <details class="tl-details" data-goal-projects-form style="margin-top:8px;">
                            <summary>{{ __('Per-project levels') }}</summary>
                            <div class="tl-details-body" style="display:grid;gap:8px;">
                                @foreach($gc['projects'] as $pr)
                                    <div style="border:1px solid var(--pl-border);border-radius:10px;padding:8px 10px;">
                                        <div style="font-size:12.5px;font-weight:800;">📁 {{ $pr['name'] }}</div>
                                        <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px;">
                                            @foreach(['minutes' => __('Min'), 'blocks' => __('Blocks'), 'pages' => __('Pages'), 'tasks' => __('Tasks')] as $m => $mlbl)
                                                <div style="font-size:11.5px;color:#64748b;">{{ $mlbl }}<br>
                                                    @foreach(['floor' => 'F', 'target' => 'T', 'stretch' => 'S'] as $k => $kabbr)
                                                        <input type="number" step="any" min="0" max="999999" name="project_levels[{{ $pr['project_id'] }}][{{ $m }}][{{ $k }}]"
                                                            value="{{ old("project_levels.{$pr['project_id']}.{$m}.{$k}", $pr['levels'][$m][$k] ?? '') }}"
                                                            placeholder="{{ $kabbr }}" title="{{ $kabbr }}"
                                                            style="width:64px;padding:6px;border:1.5px solid var(--pl-border);border-radius:7px;">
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
                </div>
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
        </div>
    @endif
</div>
