@php
    $rc = $rateCard ?? ['state' => 'none'];
    $rcState = $rc['state'] ?? 'none';
@endphp
@if(in_array($rcState, ['suggest', 'collecting', 'waiting', 'current'], true))
<div class="pj-rate" data-rate-card style="margin-top:12px;border:1px solid #e5e7eb;background:#fff;border-radius:8px;padding:10px 12px;">
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <span style="font-size:12px;font-weight:700;color:#1f2328;"><i class="bi bi-speedometer2"></i> {{ __('Real speed') }}</span>
        @if($rcState === 'suggest' && ($rc['rate'] ?? null) !== null)
            <span style="font-size:12.5px;font-weight:600;color:#1f2328;">
                {{ __('Average :rate :unit/hour · based on :n tasks', ['rate' => app_num($rc['rate']), 'unit' => $rc['unit_label'] ?? '', 'n' => app_num($rc['sample_count'])]) }}
            </span>
            @if(($rc['current'] ?? null) !== null)
                <span style="font-size:11.5px;color:#6b6f78;">{{ __('Current: :rate', ['rate' => app_num($rc['current'])]) }}</span>
            @else
                <span style="font-size:11.5px;color:#6b6f78;">{{ __('Speed not defined') }}</span>
            @endif
            <span style="margin-inline-start:auto;display:inline-flex;gap:6px;">
                <form method="POST" action="{{ route('projects.rate.apply', $project) }}">@csrf
                    <button type="submit" class="pj-mini-btn" style="border-color:#16a34a;color:#15803d;">{{ __('Apply as project speed') }}</button>
                </form>
                <form method="POST" action="{{ route('projects.rate.dismiss', $project) }}">@csrf
                    <button type="submit" class="pj-mini-btn">{{ __('Dismiss') }}</button>
                </form>
            </span>
        @elseif($rcState === 'collecting')
            <span style="font-size:12px;color:#6b6f78;">
                {{ __(':n more tasks to suggestion', ['n' => app_num(max(0, (int) ($rc['remaining'] ?? 0)))]) }}
            </span>
        @elseif($rcState === 'waiting')
            <span style="font-size:12px;color:#6b6f78;">
                {{ __('Average :rate :unit/hour · based on :n tasks', ['rate' => app_num($rc['rate'] ?? 0), 'unit' => $rc['unit_label'] ?? '', 'n' => app_num($rc['sample_count'])]) }}
            </span>
        @elseif($rcState === 'current')
            <span style="font-size:12px;color:#29774b;">{{ __('Speed is up to date') }} ({{ app_num($rc['current'] ?? 0) }})</span>
        @endif
    </div>
</div>
@endif
