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
<div class="tl-ctx" data-goal-today-widget>
    @if(empty($td) || ! isset($td['minutes']))
        <div class="tl-ctx-head">
            <span class="tl-ctx-ico amber" aria-hidden="true">☀️</span>
            <div class="tl-ctx-txt">
                <p class="tl-ctx-title">{{ __('No active goal yet.') }}</p>
                <p class="tl-ctx-sub">{{ __('Track weekly levels toward your goal.') }}</p>
            </div>
            <a class="tl-ctx-act" href="{{ route('goals.setup') }}">{{ __('Set up your goal') }}</a>
        </div>
    @else
        <div class="tl-ctx-head">
            <span class="tl-ctx-ico amber" aria-hidden="true">☀️</span>
            <div class="tl-ctx-txt">
                @php
                    $tdDay = isset($td['date']) ? \Carbon\Carbon::parse($td['date'])->startOfDay() : today()->startOfDay();
                    $tdDayName = $tdDay->isToday() ? __('Today') : ($tdDay->isYesterday() ? __('Yesterday') : ($tdDay->isTomorrow() ? __('Tomorrow') : null));
                @endphp
                <p class="tl-ctx-title">
                    @if($tdDayName){{ $tdDayName }} · <span class="pl-tnum">{{ app_date($td['date'] ?? today()->toDateString()) }}</span>@else{{ app_human_date($tdDay) }}@endif
                </p>
                <p class="tl-ctx-sub">
                    @if(! empty($td['is_rest']))🌙 {{ __('Rest day') }}@elseif($tdDay->isToday()){{ __('Set a target for today or log what you did.') }}@else{{ __('Set a target for this day or log what you did.') }}@endif
                </p>
            </div>
            @if(! empty($td['is_rest']))
                <span style="font-size:11px;font-weight:800;color:#8a6d1a;background:#fef9c3;border:1px solid #fde68a;border-radius:999px;padding:4px 12px;white-space:nowrap;">🌙 {{ __('Rest day') }}</span>
            @endif
        </div>
        <div class="tl-ctx-body">
            <div class="tl-stats">
                <div class="tl-stat"><b class="pl-tnum">{{ app_num($f($td['minutes'] ?? 0)) }}</b><span>{{ __('Minutes') }}</span></div>
                <div class="tl-stat"><b class="pl-tnum">{{ app_num($f($td['blocks'] ?? 0)) }}</b><span>{{ __('Blocks') }}</span></div>
                <div class="tl-stat"><b class="pl-tnum">{{ app_num($f($td['pages'] ?? 0)) }}</b><span>{{ __('Pages') }}</span></div>
            </div>
            @if($wholeTarget)
                @php
                    $tMin = $wholeTarget->minutes !== null ? (int) $wholeTarget->minutes : null;
                    $tBlk = $wholeTarget->blocks !== null ? (int) $wholeTarget->blocks : null;
                    $tPag = $wholeTarget->pages !== null ? (float) $wholeTarget->pages : null;
                    $wScale = max(1.0, (float) ($tMin ?? 0), (float) ($td['minutes'] ?? 0));
                @endphp
                <div class="tl-ctx-sec" data-today-goal-progress>
                    <p class="tl-ctx-cap">{{ __('Minutes goal') }}</p>
                    @if($tMin !== null)
                    <div>
                        <div class="tl-mrow-top"><span class="tl-mval pl-tnum">{{ app_num($td['minutes'] ?? 0) }} / {{ app_num($tMin) }}</span></div>
                        <div class="tl-mbar">
                            <i style="width:{{ max(0, min(100, ((float) ($td['minutes'] ?? 0)) / $wScale * 100)) }}%;"></i>
                            <u style="inset-inline-start:{{ max(0, min(100, $tMin / $wScale * 100)) }}%;background:#0d9488;"></u>
                        </div>
                    </div>
                    @endif
                    @if($tBlk !== null)<p class="tl-share">{{ __('Blocks') }}: <strong class="pl-tnum">{{ app_num($td['blocks'] ?? 0) }} / {{ app_num($tBlk) }}</strong></p>@endif
                    @if($tPag !== null)<p class="tl-share">{{ __('Pages') }}: <strong class="pl-tnum">{{ app_num($f($td['pages'] ?? 0)) }} / {{ app_num($f($tPag)) }}</strong></p>@endif
                </div>
                @foreach($projTargets as $pt)
                    <p class="tl-share">📁 {{ $pt->project?->name ?? ('#'.$pt->project_id) }}: <span class="pl-tnum">{{ app_num($pt->minutes ?? '–') }}{{ __('min') }} · {{ app_num($pt->blocks ?? '–') }}b · {{ app_num($pt->pages ?? '–') }}p</span></p>
                @endforeach
            @else
                <div class="tl-ctx-sec">
                    @if($avgDaily !== null)<p class="tl-share">{{ __('Weekly daily average') }}: <strong class="pl-tnum">{{ app_num($f($avgDaily)) }}</strong> {{ __('min') }}</p>@endif
                    @foreach(['minutes' => __('Minutes'), 'blocks' => __('Blocks'), 'pages' => __('Pages')] as $m => $lbl)
                        @php $shF = $share[$m]['floor'] ?? null; $shT = $share[$m]['target'] ?? null; @endphp
                        @if($shF)<p class="tl-share">{{ __('For the week minimum, :n :unit today is enough.', ['n' => app_num($shF['share_today']), 'unit' => $lbl]) }} ({{ __('remaining') }} {{ app_num($f($shF['remaining_week'])) }})</p>@endif
                        @if($shT)<p class="tl-share">{{ __('Remaining to week target') }} ({{ $lbl }}): <strong class="pl-tnum">{{ app_num($f($shT['remaining_week'])) }}</strong> · {{ __('today enough') }}: <strong class="pl-tnum">{{ app_num($shT['share_today']) }}</strong></p>@endif
                    @endforeach
                </div>
            @endif
            <details class="tl-details" data-today-goal-form-wrap>
                <summary>{{ __('Set today goal') }}</summary>
                <div class="tl-details-body">
                    <form method="POST" action="{{ route('goals.day-targets.store') }}" data-today-goal-form class="tl-form-grid">
                        @csrf
                        <input type="hidden" name="date" value="{{ $td['date'] ?? today()->toDateString() }}">
                        <label>{{ __('Minutes') }}<input type="number" name="minutes" min="1" max="1440" value="{{ $wholeTarget?->minutes }}" style="width:80px;padding:8px;border:1.5px solid #e2e8f0;border-radius:9px;"></label>
                        <label>{{ __('Blocks') }}<input type="number" name="blocks" min="1" max="100" value="{{ $wholeTarget?->blocks }}" style="width:70px;padding:8px;border:1.5px solid #e2e8f0;border-radius:9px;"></label>
                        <label>{{ __('Pages') }}<input type="number" step="0.5" name="pages" min="0.5" max="9999" value="{{ $wholeTarget?->pages }}" style="width:80px;padding:8px;border:1.5px solid #e2e8f0;border-radius:9px;"></label>
                        @if(isset($dayProjects) && count($dayProjects))
                            <label>{{ __('Project') }}
                                <select name="project_id" style="padding:8px;border:1.5px solid #e2e8f0;border-radius:9px;max-width:150px;">
                                    <option value="">{{ __('Whole goal') }}</option>
                                    @foreach($dayProjects as $pid => $pname)
                                        <option value="{{ $pid }}">{{ $pname }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                        <button type="submit" class="pl-btn-primary" style="padding:9px 18px;">{{ __('Save') }}</button>
                    </form>
                    <p class="tl-form-hint">{{ __('Empty form clears the target.') }}</p>
                </div>
            </details>
            @if($wc && $wkActual !== null && ($wkLevels !== []))
                @php
                    $scale = max(1.0, (float) ($wkLevels['stretch'] ?? $wkLevels['target'] ?? $wkLevels['floor'] ?? $wkActual), (float) $wkActual);
                    $w = fn ($v) => $v === null ? null : max(0, min(100, ((float) $v) / $scale * 100));
                @endphp
                <div class="tl-ctx-sec">
                    <p class="tl-ctx-cap">{{ __('Week') }}</p>
                    <div class="tl-mbar">
                        <i style="width:{{ max(0, min(100, ((float) $wkActual) / $scale * 100)) }}%;"></i>
                        @foreach(['floor' => '#94a3b8', 'target' => '#0d9488', 'stretch' => '#065f46'] as $k => $c)
                            @if(($wkLevels[$k] ?? null) !== null)
                                <u style="inset-inline-start:{{ $w($wkLevels[$k]) }}%;background:{{ $c }};"></u>
                            @endif
                        @endforeach
                    </div>
                    <p class="tl-mavg pl-tnum">{{ app_num($f($wkActual)) }} / {{ app_num($f($wkLevels['floor'] ?? null)) }} · {{ app_num($f($wkLevels['target'] ?? null)) }} · {{ app_num($f($wkLevels['stretch'] ?? null)) }}</p>
                </div>
            @endif
        </div>
    @endif
</div>
