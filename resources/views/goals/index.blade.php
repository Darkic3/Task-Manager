@extends('layouts.app')

@section('title', __('Goals'))

@section('content')
<div dir="rtl" style="max-width:780px;margin:0 auto;padding:20px;">
    <h1 style="font-size:20px;font-weight:800;margin:0;">🎯 {{ $goal->title }}</h1>
    <p style="font-size:13px;color:#475569;margin:6px 0 0;">
        @if($daysToTarget !== null)
            <strong>{{ $daysToTarget }} {{ __('days to target') }}</strong> ·
        @endif
        {{ __('Ramp progress') }}: <strong>{{ $rampPct }}٪</strong>
        <span style="display:inline-block;width:120px;height:8px;background:#f1f5f9;border-radius:99px;vertical-align:middle;overflow:hidden;"><span style="display:block;height:100%;width:{{ $rampPct }}%;background:#059669;"></span></span>
        · {{ __('Ideal today') }}: <strong>{{ $idealToday }} {{ __('min') }}</strong>
        <a href="{{ route('goals.edit') }}" style="margin-inline-start:8px;font-weight:700;color:#059669;">{{ __('Settings') }}</a>
        <a href="{{ route('goals.review.show') }}" style="margin-inline-start:8px;font-weight:700;color:#059669;">{{ __('Weekly review') }}</a>
    </p>
    @if(! empty($overall) && (($overall['task_count'] ?? 0) > 0))
    <div dir="rtl" style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:10px 14px;margin-top:12px;" data-goal-overall>
        <div style="display:flex;gap:8px;align-items:center;font-size:13px;flex-wrap:wrap;">
            <span style="font-weight:800;">🎯 {{ __('Overall goal progress') }}</span>
            <strong>{{ $overall['overall_pct'] }}٪</strong>
            <span style="color:#64748b;">· {{ __('coverage') }} {{ $overall['coverage_pct'] }}٪</span>
            <span style="flex:1;"></span>
            <a href="{{ route('tasks.index', ['without_volume' => 1]) }}" style="font-weight:700;color:#059669;">{{ __('Tasks without volume') }}</a>
        </div>
        <div style="height:6px;background:#f1f5f9;border-radius:99px;overflow:hidden;margin-top:8px;"><span style="display:block;height:100%;width:{{ max(0, min(100, (float) $overall['overall_pct'])) }}%;background:#059669;"></span></div>
    </div>
    @endif

    {{-- Ramp chart: ideal (dashed) vs actual weekly daily average + target levels --}}
    <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;margin-top:12px;">
        <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('Ramp path') }}</h2>
        @php
            $n = max(1, count($chart));
            $maxV = 1.0;
            foreach ($chart as $c) { $maxV = max($maxV, (float) $c['actual_daily'], (float) $c['ideal_daily'], (float) ($c['target_daily'] ?? 0)); }
            $px = fn ($i) => $n > 1 ? $i * (560 / ($n - 1)) : 0;
            $py = fn ($v) => 110 - (((float) $v) / $maxV) * 95;
            $line = function ($key, $dash = null) use ($chart, $px, $py) {
                $pts = [];
                foreach (array_values($chart) as $i => $c) {
                    if (($c[$key] ?? null) === null) continue;
                    $pts[] = round($px($i), 1).','.round($py($c[$key]), 1);
                }
                return implode(' ', $pts);
            };
        @endphp
        <svg viewBox="0 0 560 120" style="width:100%;height:150px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;" role="img" aria-label="{{ __('Ramp chart') }}">
            <polyline points="{{ $line('ideal_daily') }}" fill="none" stroke="#94a3b8" stroke-width="2" stroke-dasharray="6 4"/>
            <polyline points="{{ $line('actual_daily') }}" fill="none" stroke="#059669" stroke-width="2.5" stroke-linejoin="round"/>
            <polyline points="{{ $line('target_daily') }}" fill="none" stroke="#d97706" stroke-width="2" stroke-dasharray="2 3"/>
        </svg>
        <div style="font-size:11.5px;color:#64748b;display:flex;gap:12px;margin-top:4px;">
            <span><span style="color:#94a3b8;">- - -</span> {{ __('Ideal path') }}</span>
            <span><span style="color:#059669;">━━</span> {{ __('Actual daily average') }}</span>
            <span><span style="color:#d97706;">···</span> {{ __('Weekly target') }}</span>
        </div>
    </section>

    {{-- Current week card (B3) + moving average --}}
    <div style="margin-top:12px;">
        @include('plans._goal_card', ['goalCard' => $weekCard])
    </div>

    {{-- Totals (only weeks hitting floor — never "failures") --}}
    <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;margin-top:12px;">
        <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('Totals') }}</h2>
        <div style="display:flex;gap:16px;flex-wrap:wrap;font-size:13px;">
            <span>{{ __('Hours') }}: <strong>{{ $totals['hours'] }}</strong></span>
            <span>{{ __('Pages') }}: <strong>{{ $totals['pages'] }}</strong></span>
            <span>{{ __('Blocks') }}: <strong>{{ $totals['blocks'] }}</strong></span>
            <span>{{ __('Tasks done') }}: <strong>{{ $totals['tasks'] }}</strong></span>
            <span>{{ __('Weeks at minimum') }}: <strong>{{ $totals['weeks_hit_floor'] }}/{{ $totals['weeks_total'] }}</strong></span>
        </div>
    </section>

    {{-- Supporting habits + last review --}}
    <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;margin-top:12px;">
        <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('Supporting habits') }}</h2>
        @forelse($habits['links'] as $link)
            @php $st = ($habits['stats'] ?? [])[$link->id] ?? []; $r = $link->routine; @endphp
            <div style="font-size:13px;padding:4px 0;border-top:1px solid #f8fafc;">
                <strong>{{ $r?->title ?? __('Removed routine') }}</strong>
                @if($r && !($st['trashed'] ?? false))
                    <span style="color:#64748b;">7d: {{ $st['adherence7'] ?? 0 }}% · 30d: {{ $st['adherence30'] ?? 0 }}% · 🔥{{ $st['streak'] ?? 0 }}</span>
                @endif
            </div>
        @empty
            <p style="font-size:13px;color:#94a3b8;margin:0;">{{ __('No habits linked yet.') }} <a href="{{ route('goals.edit') }}">{{ __('Add in settings') }}</a></p>
        @endforelse
    </section>

    <section style="background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:14px 16px;margin-top:12px;">
        <h2 style="font-size:14px;font-weight:800;margin:0 0 8px;">{{ __('Last review') }}</h2>
        @if($lastReview)
            <div style="font-size:13px;display:grid;gap:4px;">
                <div><strong>{{ __('What worked?') }}</strong> {{ $lastReview->what_worked ?? '–' }}</div>
                <div><strong>{{ __('What did not?') }}</strong> {{ $lastReview->what_didnt ?? '–' }}</div>
                <div><strong>{{ __('Focus next?') }}</strong> {{ $lastReview->next_focus ?? '–' }}</div>
            </div>
        @else
            <p style="font-size:13px;color:#94a3b8;margin:0;">{{ __('No review yet.') }} <a href="{{ route('goals.review.show') }}">{{ __('Write one') }}</a></p>
        @endif
    </section>
</div>
@endsection
