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
                    'target' => $st['next'] ? __(':n to stretch', ['n' => $fmt($st['gap'])]) : __('On target'),
                    'floor' => __(':n to target', ['n' => $fmt($st['gap'])]),
                    default => __(':n to minimum', ['n' => $fmt($st['gap'] ?? 0)]),
                };
            @endphp
            @if(! $compact || $shown <= 2)
            <div data-goal-row="{{ $m }}" style="margin:8px 0;">
                <div style="display:flex;gap:8px;align-items:baseline;font-size:12.5px;">
                    <span style="font-weight:800;">{{ $meta['label'] }}</span>
                    <span style="color:#0f172a;font-weight:800;">{{ $fmt($actual) }} {{ $meta['unit'] }}</span>
                    <span style="color:#64748b;">/ {{ $fmt($lv['floor'] ?? 0) }} · {{ $fmt($lv['target'] ?? 0) }} · {{ $fmt($lv['stretch'] ?? 0) }}</span>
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
                <div style="display:flex;gap:8px;margin-top:8px;">
                    <button type="submit" style="padding:8px 18px;border:none;border-radius:9px;background:#059669;color:#fff;font-weight:800;">{{ __('Save levels') }}</button>
                    <button type="submit" form="goalCopyForm" style="padding:8px 18px;border-radius:9px;border:1px solid #a7f3d0;background:#fff;color:#047857;font-weight:700;">{{ __('Copy from last week') }}</button>
                </div>
            </form>
            <form id="goalCopyForm" method="POST" action="{{ route('goals.weeks.copy', $gc['week_start']) }}">@csrf</form>
        </details>
        @endif
    @endif
</div>
