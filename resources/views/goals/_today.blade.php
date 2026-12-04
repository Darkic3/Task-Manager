{{-- Compact "today" widget (B6/B7, reusable). Props: $todayData (GoalMetricsService::today), $weekCard (optional), $dayTargets (today's GoalDayTarget rows), $dayProjects (project select options). No planner wiring (later phase). --}}
@php
    $td = $todayData ?? [];
    $wc = $weekCard ?? null;
    $f = fn ($v) => $v === null ? '–' : rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    $share = $td['share'] ?? [];
    $wkLevels = $wc['levels']['minutes'] ?? [];
    $wkActual = $wc['metrics']['minutes'] ?? null;
    $wholeTarget = collect($dayTargets ?? [])->firstWhere('project_id', null);
    $projTargets = collect($dayTargets ?? [])->filter(fn ($t) => $t->project_id !== null)->values();
    $avgDaily = ($wc && isset($wc['metrics']['minutes'])) ? round(((float) $wc['metrics']['minutes']) / max(1, (int) ($wc['study_days'] ?? 7)), 1) : null;
@endphp
<div data-goal-today-widget style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:12px 14px;margin-bottom:12px;">
    @if(empty($td) || ! isset($td['minutes']))
        <div style="display:flex;align-items:center;gap:8px;font-size:13px;color:#475569;">
            <span>🎯 {{ __('No active goal yet.') }}</span>
            <a href="{{ route('goals.setup') }}" style="margin-inline-start:auto;font-weight:800;color:#059669;">{{ __('Set up your goal') }}</a>
        </div>
    @else
        <div style="font-size:13.5px;font-weight:800;margin-bottom:6px;">☀️ {{ __('Today') }} · {{ app_date($td['date'] ?? today()->toDateString()) }}
            @if(! empty($td['is_rest']))<span style="font-size:11px;font-weight:700;color:#8a6d1a;background:#fef9c3;border-radius:12px;padding:2px 10px;">🌙 {{ __('Rest day') }}</span>@endif
        </div>
        <div style="display:flex;gap:14px;flex-wrap:wrap;font-size:13px;">
            <span>{{ __('Minutes') }}: <strong>{{ app_num($f($td['minutes'] ?? 0)) }}</strong></span>
            <span>{{ __('Blocks') }}: <strong>{{ app_num($f($td['blocks'] ?? 0)) }}</strong></span>
            <span>{{ __('Pages') }}: <strong>{{ app_num($f($td['pages'] ?? 0)) }}</strong></span>
        </div>
        @if($wholeTarget)
            @php
                $tMin = $wholeTarget->minutes !== null ? (int) $wholeTarget->minutes : null;
                $tBlk = $wholeTarget->blocks !== null ? (int) $wholeTarget->blocks : null;
                $tPag = $wholeTarget->pages !== null ? (float) $wholeTarget->pages : null;
                $wScale = max(1.0, (float) ($tMin ?? 0), (float) ($td['minutes'] ?? 0));
            @endphp
            <div data-today-goal-progress style="margin-top:8px;font-size:12.5px;display:grid;gap:4px;">
                @if($tMin !== null)
                <div>
                    <div style="display:flex;gap:8px;"><span>{{ __('Minutes goal') }}: <strong>{{ app_num($td['minutes'] ?? 0) }} / {{ app_num($tMin) }}</strong></span></div>
                    <div style="position:relative;height:8px;background:#f1f5f9;border-radius:99px;margin-top:4px;">
                        <div style="position:absolute;inset-inline-start:0;top:0;bottom:0;width:{{ max(0, min(100, ((float) ($td['minutes'] ?? 0)) / $wScale * 100)) }}%;background:#059669;border-radius:99px;"></div>
                        <span style="position:absolute;top:-2px;bottom:-2px;inset-inline-start:{{ max(0, min(100, $tMin / $wScale * 100)) }}%;width:2px;background:#0d9488;"></span>
                    </div>
                </div>
                @endif
                @if($tBlk !== null)<div>{{ __('Blocks') }}: <strong>{{ app_num($td['blocks'] ?? 0) }} / {{ app_num($tBlk) }}</strong></div>@endif
                @if($tPag !== null)<div>{{ __('Pages') }}: <strong>{{ app_num($f($td['pages'] ?? 0)) }} / {{ app_num($f($tPag)) }}</strong></div>@endif
            </div>
            @foreach($projTargets as $pt)
                <div style="font-size:12px;color:#475569;margin-top:2px;">📁 {{ $pt->project?->name ?? ('#'.$pt->project_id) }}: {{ $pt->minutes ?? '–' }}m · {{ $pt->blocks ?? '–' }}b · {{ $pt->pages ?? '–' }}p</div>
            @endforeach
        @else
            <div style="font-size:12.5px;color:#475569;margin-top:6px;display:grid;gap:2px;">
                @if($avgDaily !== null)<span>{{ __('Weekly daily average') }}: <strong>{{ app_num($f($avgDaily)) }}</strong> {{ __('min') }}</span>@endif
                @foreach(['minutes' => __('Minutes'), 'blocks' => __('Blocks'), 'pages' => __('Pages')] as $m => $lbl)
                    @php $shF = $share[$m]['floor'] ?? null; $shT = $share[$m]['target'] ?? null; @endphp
                    @if($shF)<span>{{ __('For the week minimum, :n :unit today is enough.', ['n' => app_num($shF['share_today']), 'unit' => $lbl]) }} ({{ __('remaining') }} {{ app_num($f($shF['remaining_week'])) }})</span>@endif
                    @if($shT)<span>{{ __('Remaining to week target') }} ({{ $lbl }}): <strong>{{ app_num($f($shT['remaining_week'])) }}</strong> · {{ __('today enough') }}: <strong>{{ app_num($shT['share_today']) }}</strong></span>@endif
                @endforeach
            </div>
        @endif
        <details data-today-goal-form-wrap style="margin-top:8px;">
            <summary style="font-size:12px;font-weight:800;color:#059669;cursor:pointer;">{{ __('Set today goal') }}</summary>
            <form method="POST" action="{{ route('goals.day-targets.store') }}" data-today-goal-form style="display:flex;gap:6px;flex-wrap:wrap;align-items:flex-end;margin-top:6px;">
                @csrf
                <input type="hidden" name="date" value="{{ $td['date'] ?? today()->toDateString() }}">
                <label style="font-size:11.5px;font-weight:700;">{{ __('Minutes') }}<br><input type="number" name="minutes" min="1" max="1440" value="{{ $wholeTarget?->minutes }}" style="width:80px;padding:6px;border:1.5px solid #e2e8f0;border-radius:7px;"></label>
                <label style="font-size:11.5px;font-weight:700;">{{ __('Blocks') }}<br><input type="number" name="blocks" min="1" max="100" value="{{ $wholeTarget?->blocks }}" style="width:70px;padding:6px;border:1.5px solid #e2e8f0;border-radius:7px;"></label>
                <label style="font-size:11.5px;font-weight:700;">{{ __('Pages') }}<br><input type="number" step="0.5" name="pages" min="0.5" max="9999" value="{{ $wholeTarget?->pages }}" style="width:80px;padding:6px;border:1.5px solid #e2e8f0;border-radius:7px;"></label>
                @if(isset($dayProjects) && count($dayProjects))
                    <label style="font-size:11.5px;font-weight:700;">{{ __('Project') }}<br>
                        <select name="project_id" style="padding:6px;border:1.5px solid #e2e8f0;border-radius:7px;max-width:150px;">
                            <option value="">{{ __('Whole goal') }}</option>
                            @foreach($dayProjects as $pid => $pname)
                                <option value="{{ $pid }}">{{ $pname }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <button type="submit" style="padding:7px 14px;border:none;border-radius:8px;background:#059669;color:#fff;font-weight:800;font-size:12px;">{{ __('Save') }}</button>
            </form>
            <p style="font-size:11px;color:#94a3b8;margin:4px 0 0;">{{ __('Empty form clears the target.') }}</p>
        </details>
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
