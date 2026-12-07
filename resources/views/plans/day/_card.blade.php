@php
$src = $row['source'];
$isPlan = $src === 'plan';
$isRoutine = $src === 'routine';
$isUnplanned = ($row['origin'] ?? null) === 'unplanned';
$isDone = ($row['state'] ?? null) === 'completed';
$isGhost = (bool) ($row['is_ghost'] ?? false);
$goal = $row['goal_class'] ?? null;
$dot = ['aligned' => '#65a30d', 'neutral' => '#94a3b8', 'leak' => '#d9a441'][$goal] ?? null;
$canDecide = $isPlan && in_array($row['state'] ?? [], ['pending', 'in_progress', 'partial'], true);
$moves = (int) ($row['moves_count'] ?? 0);
$isWorkout = $isPlan && !empty($row['ids']['workout_day_id']);
$workout = $row['workout'] ?? null;
$wsid = $row['ids']['session_id'] ?? null;
$primaryDone = $isPlan && !$isWorkout && $canDecide;
$blockEntry = $row['single_entry'] ?? null;
if ($blockEntry === null && !$isPlan && ($row['ids']['time_entry_id'] ?? null)) {
    $blockEntry = ['id' => $row['ids']['time_entry_id'], 'override' => $row['block_override'] ?? 'auto'];
}
$blockNext = ['auto' => 'block', 'block' => 'skip', 'skip' => 'auto'][$blockEntry['override'] ?? 'auto'] ?? 'block';
$blockLabel = ['auto' => '▢', 'block' => '■', 'skip' => '🚫'][$blockEntry['override'] ?? 'auto'] ?? '▢';
$primaryStart = $isWorkout && $row['state'] !== 'completed' && $row['state'] !== 'cancelled';
$startHref = $wsid && $row['state'] === 'in_progress'
    ? route('workouts.sessions.show', $wsid)
    : (!empty($row['ids']['workout_day_id']) ? route('workouts.days.show', $row['ids']['workout_day_id']) : null);
$tlxScope = (($scope ?? null) === 'tlx');
@endphp

@if(($row['source'] ?? null) === 'task')
    {{-- H2: due task without a PlanItem — same compact row; assign a zone to schedule it. --}}
    <div class="pl-card tlx-card" data-row draggable="true" data-task-row="{{ $row['ids']['task_id'] }}" data-standalone="0">
        <div class="pl-card-main">
            <div style="display:flex;align-items:center;gap:6px;">
                <p class="pl-title">{{ $row['title'] }}</p>
            </div>
            @if($row['subtitle'])<div class="pl-sub">{{ $row['subtitle'] }}</div>@endif
            <div class="pl-meta">
                @if($row['start'])
                    <span class="pl-chip pl-tnum" dir="ltr">{{ app_num($row['start']) }}</span>
                @endif
                @if($row['planned_minutes'] > 0)
                    <span class="pl-chip">{{ __('Plan') }} <span class="pl-tnum" dir="ltr">{{ app_num($hm($row['planned_minutes'])) }}</span></span>
                @endif
                @if($row['actual_minutes'] > 0)
                    <span class="pl-chip info"><span class="pl-tnum" dir="ltr">{{ app_num($hm($row['actual_minutes'])) }}</span></span>
                @endif
                @if(!empty($row['is_assumed']))
                    <span class="pl-chip warn" title="{{ __('Approximate') }}">{{ __('Approximate') }}</span>
                @endif
            </div>
        </div>
        <div class="pl-actions">
            <button type="button" class="pl-ibtn" data-action="task-toggle" data-url="{{ route('planner.tasks.toggle', $row['ids']['task_id']) }}" aria-label="{{ __('Done') }}" style="color:var(--pl-accent);">✓</button>
            @if(!empty($allZones ?? []))
                <details class="pl-menu">
                    <summary class="pl-ibtn" aria-label="{{ __('More actions') }}"><span aria-hidden="true">⋯</span></summary>
                    <div class="pl-menu-list">
                        @foreach(($allZones ?? []) as $zoneItem)
                            <button type="button" data-tlx-assign-zone data-task-id="{{ $row['ids']['task_id'] }}" data-zone-id="{{ $zoneItem['id'] ?? '' }}" data-date="{{ $day->toDateString() }}">→ {{ $zoneItem['name'] ?? '' }}</button>
                        @endforeach
                    </div>
                </details>
            @endif
        </div>
    </div>
@elseif($isRoutine)
    <div class="{{ $tlxScope ? 'tlx-card tlx-routine-row' : '' }}" data-row style="display:flex;align-items:center;gap:8px;font-size:12px;color:var(--pl-sub);background:var(--pl-soft);border:1px solid var(--pl-border);border-radius:8px;padding:8px 12px;">
        <i class="bi bi-arrow-repeat" style="color:var(--pl-faint);" aria-hidden="true"></i>
        <span style="font-weight:700;">{{ $row['title'] }}</span>
        @if($row['start'] && $row['end'])<span class="pl-tnum" style="color:var(--pl-faint);">{{ $row['start'] }}–{{ $row['end'] }}</span>@endif
        @if($isDone)<span style="color:#15803d;font-weight:800;" aria-label="{{ __('Done') }}">✓</span>@endif
    </div>
@else
    <div class="pl-card{{ $isDone ? ' is-done' : '' }}{{ $isUnplanned ? ' is-unplanned' : '' }}{{ $isGhost ? ' is-ghost' : '' }}{{ !empty($row['is_bundle']) ? ' is-bundle' : '' }}{{ $tlxScope ? ' tlx-card' : '' }}" data-row data-standalone="{{ $isPlan && empty($row['ids']['task_id']) ? '1' : '0' }}" @if($isPlan) draggable="true" data-item="{{ $row['plan_item_id'] }}" data-planned="{{ $row['planned_minutes'] }}" @endif>
        <div class="pl-card-main">
            <div style="display:flex;align-items:center;gap:6px;">
                @if($isWorkout)<span aria-hidden="true">🏋️</span>@endif
                <span data-goaldot>@if($dot)<span class="pl-dot" style="background:{{ $dot }};" title="{{ __($goal) }}"></span>@endif</span>
                <p class="pl-title">{{ $row['title'] }}</p>
                @if($isDone)<span style="color:#15803d;font-weight:800;" aria-hidden="true">✓</span>@endif
            </div>
            @if($row['subtitle'])<div class="pl-sub">{{ $row['subtitle'] }}</div>@endif
            @if(!empty($row['is_bundle']))
                <div style="display:flex;gap:2px;margin-top:6px;" aria-hidden="true">
                    @foreach(($row['members'] ?? []) as $m)
                        <span style="flex:1;height:5px;border-radius:3px;{{ ($m['status'] ?? null) === 'done' ? 'background:#059669;' : 'background:#fff;border:1px solid #cbd5e1;' }}"></span>
                    @endforeach
                </div>
                <p style="margin:4px 0 0;font-size:11px;font-weight:800;color:#065f46;font-variant-numeric:tabular-nums;">{{ app_num($row['members_done'] ?? 0) }}/{{ app_num($row['members_total'] ?? 0) }}</p>
                <details style="margin-top:4px;">
                    <summary style="font-size:11.5px;font-weight:800;color:#047857;cursor:pointer;min-height:44px;display:inline-flex;align-items:center;">{{ __('Members') }}</summary>
                    <div style="display:flex;flex-direction:column;gap:4px;margin-top:4px;">
                        @foreach(($row['members'] ?? []) as $m)
                            <div style="display:flex;align-items:center;gap:6px;font-size:12px;color:#334155;">
                                <button type="button" data-bundle-check data-task="{{ $m['task_id'] }}" data-checked="{{ ($m['status'] ?? null) === 'done' ? '1' : '0' }}" aria-label="{{ __('Toggle member') }}" style="width:44px;height:44px;border:1px solid #e2e8f0;background:#fff;border-radius:8px;cursor:pointer;flex-shrink:0;">{{ ($m['status'] ?? null) === 'done' ? '☑' : '☐' }}</button>
                                <span style="flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $m['title'] }}</span>
                                @if(!empty($m['quantity']))<span style="color:#94a3b8;font-variant-numeric:tabular-nums;">{{ app_num($m['quantity']) }} {{ $m['unit'] ?? '' }}</span>@endif
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
            <div class="pl-meta">
                @if($row['start'] && $row['end'])
                    <span class="pl-chip pl-tnum" dir="ltr">{{ app_num($row['start']) }}–{{ app_num($row['end']) }}</span>
                @endif
                @if($row['planned_minutes'] > 0)
                    <span class="pl-chip">{{ __('Plan') }} <span class="pl-tnum" dir="ltr">{{ app_num($hm($row['planned_minutes'])) }}</span></span>
                @endif
                @if($row['actual_minutes'] > 0)
                    <span class="pl-chip info"><span class="pl-tnum" dir="ltr">{{ app_num($hm($row['actual_minutes'])) }}</span></span>
                @endif
                @if(!empty($row['is_assumed']))
                    <span class="pl-chip warn" title="{{ __('Approximate') }}">{{ __('Approximate') }}</span>
                @endif
                @if($row['pages'] > 0)
                    <span class="pl-chip">{{ app_num($row['pages']) }} {{ __('pages') }}</span>
                @endif
                @if(!empty($row['quantity']))
                    <span class="pl-chip">{{ app_num($row['quantity']) }} {{ $row['quantity_unit'] }}</span>
                @endif
                @if(!empty($workout) && (($workout['exercises'] ?? 0) > 0 || ($workout['sets'] ?? 0) > 0))
                    <span class="pl-chip info">{{ app_num($workout['exercises']) }} {{ __('moves') }} · {{ app_num($workout['sets']) }} {{ __('sets') }}</span>
                @endif
                @if(!empty($row['study_part']))
                    <span class="pl-chip" style="background:#f5f3ff;color:#6d28d9;">{{ __('Part :pos of :total', ['pos' => app_num($row['study_part']['position']), 'total' => app_num($row['study_part']['total'])]) }}@if($row['study_part']['percent'] !== null) · {{ app_num($row['study_part']['percent']) }}%@endif</span>
                @endif
                @if($isUnplanned)
                    <span class="pl-chip violet">{{ __('Unplanned') }}</span>
                @endif
                @if($isGhost && $row['start'] && $row['end'])
                    <span class="pl-chip warn">{{ __('Slot') }} <span class="pl-tnum" dir="ltr">{{ app_num($row['start']) }}–{{ app_num($row['end']) }}</span></span>
                @endif
                @if($moves >= 3)
                    <span class="pl-chip">{{ __('Moved :n times', ['n' => app_num($moves)]) }}</span>
                @endif
            </div>
            @if($isWorkout && empty($row['start']))
                @if($tlxScope)
                    <span class="tlx-note tlx-card-note">
                        <button type="button" class="tlx-info-btn" data-tlx-info aria-controls="tlx-tip-{{ $row['plan_item_id'] ?? 'x' }}" aria-expanded="false" aria-label="{{ __('Tip: set a default time on the workout plan for a fixed slot.') }}">ⓘ</button>
                        <span id="tlx-tip-{{ $row['plan_item_id'] ?? 'x' }}" class="tlx-info-pop" hidden role="note">{{ __('Tip: set a default time on the workout plan for a fixed slot.') }} <a href="{{ route('workouts.plans.index') }}" style="color:var(--pl-accent-ink);font-weight:700;">{{ __('Workout plans') }}</a></span>
                    </span>
                @else
                    <p class="pl-hint">{{ __('Tip: set a default time on the workout plan for a fixed slot.') }} <a href="{{ route('workouts.plans.index') }}" style="color:var(--pl-accent-ink);font-weight:700;">{{ __('Workout plans') }}</a></p>
                @endif
            @endif
            @if(!empty($row['is_bundle']) && !empty($row['has_unrecorded']))
                <p style="margin:6px 0 0;font-size:11px;font-weight:800;color:#475569;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:8px;padding:6px 10px;">{{ __('Result not recorded') }}</p>
            @endif
            @if($isWorkout && $row['state'] === 'completed')
                <p style="margin:6px 0 0;font-size:var(--pl-fs-meta);font-weight:800;color:#15803d;">✓ <span class="pl-tnum" dir="ltr">{{ app_num($hm(max($row['actual_minutes'], 1))) }}</span>@if(!empty($workout)) · {{ app_num($workout['exercises'] ?? 0) }} {{ __('moves') }} · {{ app_num($workout['sets'] ?? 0) }} {{ __('sets') }}@endif</p>
            @endif
            @if(!empty($row['ids']['daylog_id']))
                <div class="pl-goalchips" data-goal-chips>
                    @foreach(['aligned' => __('On track'), 'neutral' => __('Neutral'), 'leak' => __('Off track')] as $g => $label)
                        <button type="button" class="pl-goal{{ $goal === $g ? ' is-on' : '' }}" data-goal="{{ $g }}" data-url="{{ route('plans.daylogs.goal-class', $row['ids']['daylog_id']) }}" aria-pressed="{{ $goal === $g ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                    @if($goal)
                        <button type="button" class="pl-goal" data-goal="" data-url="{{ route('plans.daylogs.goal-class', $row['ids']['daylog_id']) }}" aria-label="{{ __('Clear') }}">✕</button>
                    @endif
                </div>
            @endif
            @if($moves >= 3 && $isPlan)
                <div style="margin-top:6px;">
                    <button type="button" class="pl-tbtn" data-toggle-form="shrink-{{ $row['plan_item_id'] }}" style="color:var(--pl-accent-ink);text-decoration:underline;padding:6px 0;">{{ __('Make it smaller') }}</button>
                    <div id="shrink-{{ $row['plan_item_id'] }}" class="pl-sheet" hidden>
                        <div class="pl-sheet-body">
                            <form data-json data-method="PUT" method="POST" action="{{ route('plans.items.update', $row['plan_item_id']) }}">
                                @csrf
                                <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                                @if(!empty($row['ids']['task_id']))<input type="hidden" name="task_id" value="{{ $row['ids']['task_id'] }}">@else<input type="hidden" name="title" value="{{ $row['title'] }}">@endif
                                <div class="pl-field"><label>{{ __('Minutes') }}</label><input type="number" class="pl-input" name="expected_minutes" min="1" max="10080" value="{{ $row['planned_minutes'] > 0 ? $row['planned_minutes'] : '' }}" placeholder="30" inputmode="numeric"></div>
                                <div style="display:flex;gap:8px;justify-content:flex-end;"><button type="button" class="pl-btn-ghost" data-close-sheet>{{ __('Cancel') }}</button><button type="submit" class="pl-btn-primary">{{ __('Save') }}</button></div>
                            </form>
                            <p class="pl-hint">{{ __('Smaller steps are easier to start.') }}</p>
                        </div>
                    </div>
                </div>
            @endif
            @if($isPlan && $canDecide)
                <div data-time-form class="pl-sheet" hidden>
                    <div class="pl-sheet-body">
                        <form data-json method="POST" action="{{ route('plans.items.move', $row['plan_item_id']) }}">
                            @csrf
                            <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                            <div class="pl-field"><label>{{ __('Start / End') }}</label>
                                <div style="display:flex;gap:8px;">
                                    <input type="time" class="pl-input" name="to_start_time" value="{{ $row['start'] }}" data-tstart>
                                    <input type="time" class="pl-input" name="to_end_time" value="{{ $row['end'] }}" data-tend>
                                </div>
                            </div>
                            <div style="display:flex;gap:8px;justify-content:flex-end;"><button type="button" class="pl-btn-ghost" data-close-sheet>{{ __('Cancel') }}</button><button type="submit" class="pl-btn-primary">{{ __('Save') }}</button></div>
                        </form>
                        <p class="pl-hint">{{ __('Empty both to clear the time.') }}</p>
                    </div>
                </div>
                <div data-replace-form class="pl-sheet" hidden>
                    <div class="pl-sheet-body">
                        <form data-json method="POST" action="{{ route('day-logs.store') }}">
                            @csrf
                            <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                            <input type="hidden" name="plan_item_id" value="{{ $row['plan_item_id'] }}">
                            <input type="hidden" name="kind" value="activity">
                            <div class="pl-field"><label>{{ __('What did you do instead?') }}</label><input name="title" class="pl-input" maxlength="255" required value="{{ $row['title'] }}"></div>
                            <div class="pl-field"><label>{{ __('Start / End') }}</label>
                                <div style="display:flex;gap:8px;">
                                    <input type="time" class="pl-input" name="start_time" value="{{ $row['start'] }}">
                                    <input type="time" class="pl-input" name="end_time" value="{{ $row['end'] }}">
                                </div>
                            </div>
                            <div style="display:flex;gap:8px;justify-content:flex-end;"><button type="button" class="pl-btn-ghost" data-close-sheet>{{ __('Cancel') }}</button><button type="submit" class="pl-btn-primary">{{ __('Save') }}</button></div>
                        </form>
                    </div>
                </div>
            @endif
        </div>
        <div class="pl-actions">
            @if(!empty($row['is_bundle']) && !empty($row['has_unrecorded']))
                <button type="button" class="pl-ibtn" data-bundle-finish="{{ $row['plan_item_id'] }}" aria-label="{{ __('Record result') }}" title="{{ __('Record result') }}" style="color:var(--pl-accent);width:auto;padding:0 12px;font-size:12px;font-weight:800;min-height:44px;">{{ __('Record') }}</button>
            @endif
            @if($blockEntry)
                <button type="button" class="pl-ibtn" data-action="block" data-url="{{ route('time.entries.block', $blockEntry['id']) }}" data-next="{{ $blockNext }}" aria-label="{{ __('Count as block') }}" title="{{ __('Block override') }}: {{ $blockEntry['override'] ?? 'auto' }}">{{ $blockLabel }}</button>
            @endif
            @if($isPlan && !$isWorkout && in_array($row['state'] ?? null, ['pending', 'in_progress', 'partial'], true))
                <button type="button" class="pl-ibtn" data-action="timer" data-url="{{ route('plans.items.timer', $row['plan_item_id']) }}" aria-label="{{ __('Start timer') }}" title="{{ __('Start timer') }}">▶</button>
            @endif
            @if($primaryDone)
                <button type="button" class="pl-ibtn" data-action="done" data-url="{{ route('plans.items.execution', $row['plan_item_id']) }}" aria-label="{{ __('Done') }}" style="color:var(--pl-accent);">✓</button>
            @elseif($primaryStart && $startHref)
                <a class="pl-ibtn" href="{{ $startHref }}" aria-label="{{ $row['state'] === 'in_progress' ? __('Continue') : __('Start') }}" style="text-decoration:none;color:var(--pl-accent);">@if($row['state'] === 'in_progress')▶@else🏋️@endif</a>
            @endif
            @if($isPlan && ($canDecide || $isWorkout))
                <details class="pl-menu">
                    <summary class="pl-ibtn" aria-label="{{ __('More actions') }}"><span aria-hidden="true">⋯</span></summary>
                    <div class="pl-menu-list">
                        <button type="button" data-action="log" data-url="{{ route('plans.items.execution', $row['plan_item_id']) }}">✎ {{ __('Edit time/quantity') }}</button>
                        @if($canDecide)
                            <button type="button" data-toggle-time>{{ __('Set time') }}</button>
                            <button type="button" data-action="carry" data-url="{{ route('plans.items.carry', $row['plan_item_id']) }}">{{ __('Tomorrow') }}</button>
                            <button type="button" class="danger" data-action="cancel-item" data-url="{{ route('plans.items.cancel', $row['plan_item_id']) }}">{{ $isWorkout ? __('Not today — replace') : __('Skip') }}</button>
                        @endif
                    </div>
                </details>
            @elseif($isPlan)
                <button type="button" class="pl-ibtn" data-action="log" data-url="{{ route('plans.items.execution', $row['plan_item_id']) }}" aria-label="{{ __('Edit time/quantity') }}">✎</button>
            @endif
        </div>
    </div>
@endif
