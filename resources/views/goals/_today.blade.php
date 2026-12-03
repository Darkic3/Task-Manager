{{-- Compact "today" widget (B6, reusable). Props: $todayData (GoalMetricsService::today), $weekCard (optional, for the week bar). No planner wiring (later phase). --}}
@php
    $td = $todayData ?? [];
    $wc = $weekCard ?? null;
    $f = fn ($v) => $v === null ? '–' : rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    $share = $td['share'] ?? [];
    $wkLevels = $wc['levels']['minutes'] ?? [];
    $wkActual = $wc['metrics']['minutes'] ?? null;
@endphp
<div data-goal-today-widget style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:12px 14px;margin-bottom:12px;">
    @if(empty($td) || ! isset($td['minutes']))
        <div style="display:flex;align-items:center;gap:8px;font-size:13px;color:#475569;">
            <span>🎯 {{ __('No active goal yet.') }}</span>
            <a href="{{ route('goals.setup') }}" style="margin-inline-start:auto;font-weight:800;color:#059669;">{{ __('Set up your goal') }}</a>
        </div>
    @else
        <div style="font-size:13.5px;font-weight:800;margin-bottom:6px;">☀️ {{ __('Today') }} · {{ $td['date'] ?? '' }}</div>
        <div style="display:flex;gap:14px;flex-wrap:wrap;font-size:13px;">
            <span>{{ __('Minutes') }}: <strong>{{ $f($td['minutes'] ?? 0) }}</strong></span>
            <span>{{ __('Blocks') }}: <strong>{{ $f($td['blocks'] ?? 0) }}</strong></span>
            <span>{{ __('Pages') }}: <strong>{{ $f($td['pages'] ?? 0) }}</strong></span>
        </div>
        <div style="font-size:12.5px;color:#475569;margin-top:6px;display:grid;gap:2px;">
            @foreach(['minutes' => __('Minutes'), 'blocks' => __('Blocks'), 'pages' => __('Pages')] as $m => $lbl)
                @php $sh = $share[$m]['floor'] ?? null; @endphp
                @if($sh)
                    <span>{{ __('For the week minimum, :n :unit today is enough.', ['n' => $sh['share_today'], 'unit' => $lbl]) }}</span>
                @endif
            @endforeach
        </div>
        @if($wc && $wkActual !== null && ($wkLevels !== []))
            @php
                $scale = max(1.0, (float) ($wkLevels['stretch'] ?? $wkLevels['target'] ?? $wkLevels['floor'] ?? $wkActual), (float) $wkActual);
                $w = fn ($v) => $v === null ? null : max(0, min(100, ((float) $v) / $scale * 100));
            @endphp
            <div style="position:relative;height:8px;background:#f1f5f9;border-radius:99px;margin-top:8px;">
                <div style="position:absolute;inset-inline-start:0;top:0;bottom:0;width:{{ $w($wkActual) }}%;background:#059669;border-radius:99px;"></div>
                @foreach(['floor' => '#94a3b8', 'target' => '#0d9488', 'stretch' => '#065f46'] as $k => $c)
                    @if(($wkLevels[$k] ?? null) !== null)
                        <span style="position:absolute;top:-2px;bottom:-2px;inset-inline-start:{{ $w($wkLevels[$k]) }}%;width:2px;background:{{ $c }};"></span>
                    @endif
                @endforeach
            </div>
            <div style="font-size:11.5px;color:#94a3b8;margin-top:2px;">{{ __('Week') }}: {{ $f($wkActual) }} / {{ $f($wkLevels['floor'] ?? null) }} · {{ $f($wkLevels['target'] ?? null) }} · {{ $f($wkLevels['stretch'] ?? null) }}</div>
        @endif
    @endif
</div>
