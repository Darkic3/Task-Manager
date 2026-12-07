{{-- P1: planner "Today plan" fragment. Rendered by PlanDayController@fragment only (no layout).
      Wrapper ids are tlx-*; timeline rows reuse plans.day._zone/_card for parity (see decision log). --}}
@include('plans.day._inline_styles')
@php
$s = $timeline['summary'] ?? ['planned_minutes' => 0, 'done_minutes' => 0, 'unplanned_minutes' => 0];
$tlPlanned = max(0, (int) ($s['planned_minutes'] ?? 0));
$tlDone = max(0, (int) ($s['done_minutes'] ?? 0));
$tlUnplanned = max(0, (int) ($s['unplanned_minutes'] ?? 0));
/* H1: one-line status bar data (view-only; same $nowNext/$goalCard the cards below already use). */
$barNN = $nowNext ?? ['now' => null, 'next' => null, 'zone' => null, 'timer' => null];
$barNow = $barNN['now'] ?? null;
$barNext = $barNN['next'] ?? null;
$barTimer = $barNN['timer'] ?? null;
$barTitle = $barNow['title'] ?? ($barTimer['title'] ?? ($barNext['title'] ?? null));
$barInProgress = $barNow && in_array($barNow['state'] ?? null, ['in_progress', 'partial'], true);
$barNowPlanId = $barNow['plan_item_id'] ?? null;
$barNowIsWorkout = $barNow && ! empty($barNow['ids']['workout_day_id']);
$barToday = $goalCard['today'] ?? [];
$barGoalActual = (float) ($barToday['minutes'] ?? 0);
$barGoalTargetRow = isset($goalDayTargets) ? collect($goalDayTargets)->firstWhere('project_id', null) : null;
$barGoalTarget = $barGoalTargetRow ? ($barGoalTargetRow->minutes ?? null) : null;
$barGoalPct = $barGoalTarget ? min(100, (int) round($barGoalActual / max(1, (float) $barGoalTarget) * 100)) : 0;
@endphp
<section id="tlxRoot" class="tlx" data-date="{{ $day->toDateString() }}" aria-label="{{ __('Today plan') }}">
    <div id="tlxHead" class="tlx-blockhead">
        <span class="tlx-blockhead-title">{{ __('Today plan') }}</span>
        <button type="button" id="tlxCloseDayBtn" class="tlx-btn-ghost">🌙 {{ __('Close day') }}</button>
    </div>

    {{-- H1: one-line status bar. Clicking the Now/Next or Goal segment opens
         the existing full cards below as compact panels (default: collapsed). --}}
    <div id="tlxStatusBar" class="tlx-statusbar" role="status">
        <div class="tlx-status-seg tlx-status-now">
            <button type="button" class="tlx-status-toggle" data-tlx-bar-toggle="tlxNowNextPanel" aria-expanded="false" aria-controls="tlxNowNextPanel">
                @if($barNow)
                    <span class="tlx-status-dot" aria-hidden="true"></span>
                    <span>{{ __('Now') }}: <span class="tlx-status-title">{{ $barTitle }}</span></span>
                @elseif($barNext)
                    <span>{{ __('Next') }}: <span class="tlx-status-title">{{ $barNext['title'] ?? '' }}</span></span>
                @else
                    <span>{{ __('Nothing planned right now.') }}</span>
                @endif
            </button>
            @if($barNow && $barNowPlanId && ! $barNowIsWorkout)
                @if($barInProgress)
                    <button type="button" class="tlx-status-play" data-tlx-now-done data-url="{{ route('plans.items.execution', $barNowPlanId) }}" aria-label="{{ __('End') }}" title="{{ __('End') }}">✓</button>
                @else
                    <button type="button" class="tlx-status-play" data-tlx-now-start data-url="{{ route('plans.items.timer', $barNowPlanId) }}" aria-label="{{ __('Start') }}" title="{{ __('Start') }}">▶</button>
                @endif
            @elseif($barNext && ! empty($barNext['plan_item_id']) && empty($barNext['ids']['workout_day_id']))
                <button type="button" class="tlx-status-play" data-tlx-next-start data-url="{{ route('plans.items.timer', $barNext['plan_item_id']) }}" aria-label="{{ __('Start') }}" title="{{ __('Start') }}">▶</button>
            @elseif($barTimer)
                <button type="button" class="tlx-status-play" data-tlx-timer-stop data-url="{{ route('time.stop', $barTimer['id']) }}" aria-label="{{ __('End') }}" title="{{ __('End') }}">✓</button>
            @endif
        </div>

        <button type="button" class="tlx-status-seg tlx-status-goal" data-tlx-bar-toggle="tlxGoal" aria-expanded="false" aria-controls="tlxGoal">
            <span class="tlx-status-goal-label">{{ __('Today') }} · {{ __('Minutes goal') }}</span>
            <span class="tlx-status-bar" role="progressbar" aria-valuenow="{{ $barGoalPct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Minutes goal') }}"><i style="width:{{ $barGoalPct }}%;"></i></span>
            <span class="tlx-status-goal-text pl-tnum" dir="ltr">
                @if($barGoalTarget !== null && $barGoalTarget !== '')
                    {{ app_num((int) round($barGoalActual)) }}/{{ app_num((int) $barGoalTarget) }} {{ __('min') }}
                @else
                    {{ app_num((int) round($barGoalActual)) }} {{ __('min') }}
                @endif
            </span>
        </button>

        <div class="tlx-status-seg tlx-status-sum">
            <span>{{ __('Planned') }} <b class="tlx-tnum" dir="ltr">{{ app_num($hm($tlPlanned)) }}</b></span>
            <span class="tlx-dot" aria-hidden="true">·</span>
            <span>{{ __('Done') }} <b class="tlx-tnum" dir="ltr">{{ app_num($hm($tlDone)) }}</b></span>
            <span class="tlx-dot" aria-hidden="true">·</span>
            <span>{{ __('Unplanned') }} <b class="tlx-tnum" dir="ltr">{{ app_num($hm($tlUnplanned)) }}</b></span>
        </div>
    </div>

    <div id="tlxNowNextPanel" class="tlx-panel" hidden>
        @include('plans.day._nownext', ['nowNext' => ($nowNext ?? ['now' => null, 'next' => null, 'zone' => null, 'timer' => null]), 'day' => $day])
    </div>

    <div id="tlxSummary" class="tlx-summary" role="status">
        <span class="tlx-sum">{{ __('Planned') }} <b class="tlx-tnum" dir="ltr">{{ app_num($hm($tlPlanned)) }}</b></span>
        <span class="tlx-dot" aria-hidden="true">·</span>
        <span class="tlx-sum">{{ __('Done') }} <b class="tlx-tnum" dir="ltr">{{ app_num($hm($tlDone)) }}</b></span>
        <span class="tlx-dot" aria-hidden="true">·</span>
        <span class="tlx-sum">{{ __('Unplanned') }} <b class="tlx-tnum" dir="ltr">{{ app_num($hm($tlUnplanned)) }}</b></span>
    </div>

    <div id="tlxGoal" hidden>
        @include('plans._goal_card', ['goalCard' => $goalCard ?? null, 'compact' => true])
        @include('goals._today', ['todayData' => ($goalCard['today'] ?? []), 'weekCard' => ($goalCard ?? null), 'dayTargets' => ($goalDayTargets ?? collect()), 'dayProjects' => ($goalDayProjects ?? collect())])
    </div>

    @if(! empty($goalRest) && ($goalRest['is_rest'] ?? false))
        <div id="tlxRest" class="tlx-notice" data-goal-rest>
            <span aria-hidden="true">🌙</span>
            <span>{{ __('Rest day') }}</span>
        </div>
    @endif

    <div id="tlxZones">
        @forelse($timeline['zones'] as $zone)
            @include('plans.day._zone', ['zone' => $zone, 'day' => $day, 'gapsOn' => $gapsOn, 'hm' => $hm, 'scope' => 'tlx'])
        @empty
            <p id="tlxEmpty" class="tlx-empty">{{ __('Nothing planned yet.') }}</p>
        @endforelse
        <p id="tlxRoutineNote" class="tlx-note">
            <button type="button" class="tlx-info-btn" data-tlx-info aria-controls="tlxRoutineNotePop" aria-expanded="false" aria-label="{{ __('Timed routines stay read-only here.') }}">ⓘ</button>
            <span id="tlxRoutineNotePop" class="tlx-info-pop" hidden role="note">{{ __('Timed routines stay read-only here.') }} <a href="#plRoutinesBody">{{ __('Do it in the routines section') }}</a></span>
        </p>
    </div>

    @if(count($timeline['unzoned'] ?? []))
        <div id="tlxUnzoned" class="tlx-unzoned pl-zone" data-zone-drop="" data-date="{{ $day->toDateString() }}">
            <div class="pl-zone-head tlx-unzoned-head">
                <div class="row1">
                    <span class="tlx-zone-dot" aria-hidden="true"></span>
                    <span class="zname">{{ __('No time slot') }}</span>
                    <span class="zcap">{{ app_num(count($timeline['unzoned'])) }}</span>
                </div>
            </div>
            <div class="pl-zone-body">
                <div data-reorder data-date="{{ $day->toDateString() }}" data-zone="" style="display:flex;flex-direction:column;gap:8px;min-height:8px;">
                    @foreach(collect($timeline['unzoned'])->sortBy(fn($r) => $r['start'] ?? '99:99')->values() as $row)
                        @include('plans.day._card', ['row' => $row, 'day' => $day, 'hm' => $hm, 'scope' => 'tlx'])
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div id="tlxModals">
        @include('plans.bundles._finish-modal')
        @include('plans.bundles._picker-modal')
        {{-- H1b: one shared add sheet for every zone (JS fills date/zone/start/end on open). --}}
        <div id="tlxAddSheet" class="pl-sheet" hidden>
            <div class="pl-sheet-body" role="dialog" aria-modal="true" aria-label="{{ __('Add') }}">
                <div style="display:flex;gap:8px;margin-bottom:12px;" role="tablist">
                    <button type="button" class="pl-btn-primary" data-tlx-add-tab="log" style="flex:1;">{{ __('Log what I did') }}</button>
                    <button type="button" class="pl-btn-ghost" data-tlx-add-tab="plan" style="flex:1;">{{ __('Plan') }}</button>
                </div>
                <div id="tlxAddLogPane">
                    @include('plans.day._logform', ['formId' => 'tlx-add-log', 'day' => $day, 'start' => '', 'end' => '', 'open' => true, 'bare' => true])
                </div>
                <div id="tlxAddPlanPane" hidden>
                    <form data-json method="POST" action="{{ route('plans.items.store') }}">
                        @csrf
                        <input type="hidden" name="week_start" value="{{ \App\Models\WeeklyPlan::weekStartFor($day)->toDateString() }}">
                        <input type="hidden" name="date" id="tlxAddDate" value="{{ $day->toDateString() }}">
                        <input type="hidden" name="day_zone_id" id="tlxAddZone" value="">
                        <div class="pl-field"><label>{{ __('Activity') }}</label><input name="title" class="pl-input" maxlength="255" required placeholder="{{ __('Activity title') }}"></div>
                        <div class="pl-field"><label>{{ __('Start / End') }}</label>
                            <div style="display:flex;gap:8px;">
                                <input type="time" class="pl-input" name="start_time" id="tlxAddStart">
                                <input type="time" class="pl-input" name="end_time" id="tlxAddEnd">
                            </div>
                        </div>
                        <div style="display:flex;gap:8px;justify-content:flex-end;"><button type="button" class="pl-btn-ghost" data-tlx-add-close>{{ __('Cancel') }}</button><button type="submit" class="pl-btn-primary">{{ __('Add') }}</button></div>
                    </form>
                </div>
                <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:8px;">
                    <button type="button" class="pl-btn-ghost" data-bundle-pick id="tlxAddBundleBtn" data-date="{{ $day->toDateString() }}" data-zone-id="" style="flex:1;">📦 {{ __('Study bundle') }}</button>
                    <button type="button" class="pl-btn-ghost" data-tlx-add-close>{{ __('Close') }}</button>
                </div>
            </div>
        </div>
    </div>
    <div id="tlxExecModal" class="tlx-sheet" hidden>
        <div role="dialog" aria-modal="true" aria-label="{{ __('Log actual work') }}">
            <div class="tlx-field"><label for="tlxStatus">{{ __('Execution state') }}</label>
                <select id="tlxStatus"><option value="not_started">{{ __('Not started') }}</option><option value="in_progress">{{ __('In progress') }}</option><option value="partial">{{ __('Partially done') }}</option><option value="completed">{{ __('Completed') }}</option></select>
            </div>
            <div class="tlx-field"><label for="tlxMinutes">{{ __('Actual minutes') }}</label><input type="number" id="tlxMinutes" min="1" max="1440" inputmode="numeric"></div>
            <div class="tlx-field"><label for="tlxQty">{{ __('Actual quantity') }}</label><input type="number" id="tlxQty" step="0.01" min="0.01" inputmode="decimal"></div>
            <div class="tlx-field"><label for="tlxNote">{{ __('Note') }}</label><textarea id="tlxNote" rows="2" maxlength="2000"></textarea></div>
            <div><button type="button" id="tlxExecCancel">{{ __('Cancel') }}</button><button type="button" id="tlxExecSave">{{ __('Save') }}</button></div>
        </div>
    </div>
    <div id="tlxToast" class="tlx-toast" hidden><span></span></div>

    <div id="tlxCloseBar" class="tlx-closebar" hidden>
        <span>{{ __('Day is almost over — close it?') }}</span>
        <button type="button" id="tlxCloseBarOpen" class="tlx-btn-primary">{{ __('Close day') }}</button>
        <button type="button" id="tlxCloseBarHide" aria-label="{{ __('Dismiss') }}">✕</button>
    </div>

    <div id="tlxClosePanel" class="tlx-sheet" hidden>
        <div role="dialog" aria-modal="true" aria-labelledby="tlxCloseTitle">
            <h2 id="tlxCloseTitle">{{ __('Close day') }}</h2>
            @php $cd = $closeData ?? ['unfinished' => [], 'gaps' => [], 'sleep' => null, 'reflection' => null, 'summary' => [], 'tomorrow' => ['first' => [], 'total' => 0], 'zones' => []]; @endphp
            <div class="tlx-close-scroll">
                <section data-tlx-sec="unfinished">
                    <h3>{{ __('Unfinished') }} ({{ app_num(count($cd['unfinished'])) }})</h3>
                    @if(count($cd['unfinished']))
                        <button type="button" id="tlxCloseAllTomorrow" class="tlx-btn-ghost">{{ __('All → tomorrow') }}</button>
                        {{-- H1b: display-only grouping by zone (the parent container present in the payload). --}}
                        @php $tlxCloseGroups = collect($cd['unfinished'])->groupBy(fn ($u) => (string) ($u['zone_id'] ?? '')); @endphp
                        @foreach($tlxCloseGroups as $gZoneId => $gRows)
                        @php $gFirst = $gRows->first(); @endphp
                        <div class="tlx-close-group" data-tlx-close-group data-zone-id="{{ $gZoneId }}">
                            <div class="tlx-close-group-head">
                                <h4>{{ $gFirst['zone'] ?? __('No zone') }}</h4>
                                <button type="button" class="tlx-btn-ghost" data-tlx-group-tomorrow>{{ __('All → tomorrow') }}</button>
                            </div>
                        @foreach($gRows as $u)
                            <div class="tlx-close-row" data-tlx-close-row data-id="{{ $u['id'] }}" data-kind="{{ $u['kind'] }}">
                                <p class="tlx-close-title">{{ $u['title'] }}</p>
                                @if($u['start'] && $u['end'])
                                    <p class="tlx-nn-meta tlx-tnum" dir="ltr">{{ app_num($u['start']) }}–{{ app_num($u['end']) }}</p>
                                @endif
                                <div class="tlx-chips" role="radiogroup" aria-label="{{ $u['title'] }}">
                                    @if($u['kind'] !== 'workout')
                                        <label><input type="radio" name="tlx-act-{{ $u['id'] }}" value="tomorrow" checked> {{ __('Tomorrow') }}</label>
                                    @endif
                                    <label><input type="radio" name="tlx-act-{{ $u['id'] }}" value="today_zone" @if($u['kind'] === 'workout') checked @endif> {{ __('Today, another slot') }}</label>
                                    <label><input type="radio" name="tlx-act-{{ $u['id'] }}" value="backlog"> {{ __('Backlog') }}</label>
                                    <label><input type="radio" name="tlx-act-{{ $u['id'] }}" value="cancel"> {{ __('Skip') }}</label>
                                </div>
                                <select data-tlx-zone aria-label="{{ __('Zone') }}">
                                    @foreach(($cd['zones'] ?? []) as $z)
                                        <option value="{{ $z['id'] }}" @if(($u['zone_id'] ?? null) == $z['id']) selected @endif>{{ $z['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                        </div>
                        @endforeach
                    @else
                        <p class="tlx-empty">{{ __('Nothing unfinished.') }}</p>
                    @endif
                </section>
                @if(count($cd['gaps'] ?? []))
                    <section data-tlx-sec="gaps">
                        <h3>{{ __('Empty gaps') }}</h3>
                        @foreach(array_slice($cd['gaps'], 0, 5) as $gi => $g)
                            <div class="tlx-close-row">
                                <p class="tlx-tnum" dir="ltr">{{ app_num($g['start']) }}–{{ app_num($g['end']) }} · {{ app_num($g['minutes']) }}{{ __('min') }}</p>
                                <button type="button" data-tlx-gap-log="tlx-close-gap-{{ $gi }}">{{ __('What did you do?') }}</button>
                                @include('plans.day._logform', ['formId' => 'tlx-close-gap-'.$gi, 'day' => $day, 'start' => $g['start'], 'end' => $g['end'], 'open' => false])
                            </div>
                        @endforeach
                    </section>
                @endif
                <section data-tlx-sec="night">
                    <h3>{{ __('Night') }}</h3>
                    @if(! empty($cd['sleep']))
                        <div class="tlx-field"><label for="tlxSleep">{{ __('Bedtime') }} ({{ $cd['sleep']['title'] }})</label>
                            <input type="time" id="tlxSleep" data-routine="{{ $cd['sleep']['routine_id'] }}" data-logged="{{ $cd['sleep']['value'] !== null ? gmdate('H:i', (int) $cd['sleep']['value'] * 60) : '' }}" @if($cd['sleep']['target_time']) placeholder="{{ substr($cd['sleep']['target_time'], 0, 5) }}" @endif>
                        </div>
                    @endif
                    <div class="tlx-field"><label for="tlxReflection">{{ __('One-sentence reflection (optional)') }}</label>
                        <textarea id="tlxReflection" rows="2" maxlength="2000" data-reflection-id="{{ $cd['reflection']['id'] ?? '' }}" data-original="{{ $cd['reflection']['note'] ?? '' }}">{{ $cd['reflection']['note'] ?? '' }}</textarea>
                    </div>
                </section>
                <section data-tlx-sec="summary">
                    <h3>{{ __('Summary') }}</h3>
                    <p class="tlx-tnum">{{ __('Planned') }} {{ app_num($hm($cd['summary']['planned'] ?? 0)) }} · {{ __('Done') }} {{ app_num($hm($cd['summary']['done'] ?? 0)) }} · {{ __('Unplanned') }} {{ app_num($hm($cd['summary']['unplanned'] ?? 0)) }}</p>
                    <p>{{ __('Tomorrow') }} ({{ app_num($cd['tomorrow']['total'] ?? 0) }}): {{ implode('، ', array_slice($cd['tomorrow']['first'] ?? [], 0, 3)) }}</p>
                </section>
            </div>
            <div class="tlx-close-foot">
                <button type="button" id="tlxCloseCancel" class="tlx-btn-ghost">{{ __('Later') }}</button>
                <button type="button" id="tlxCloseSave" class="tlx-btn-primary" data-url="{{ route('plans.day.close', ['date' => $day->toDateString()]) }}">{{ __('Close day') }}</button>
            </div>
            <p class="tlx-form-error" id="tlxCloseError" role="alert" hidden></p>
        </div>
    </div>
</section>
