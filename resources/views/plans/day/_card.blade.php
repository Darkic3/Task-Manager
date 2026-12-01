@php
$src = $row['source'];
$isPlan = $src === 'plan';
$isRoutine = $src === 'routine';
$isUnplanned = ($row['origin'] ?? null) === 'unplanned';
$isDone = ($row['state'] ?? null) === 'completed';
$isGhost = (bool) ($row['is_ghost'] ?? false);
$compact = $compact ?? false;
$goal = $row['goal_class'] ?? null;
$dot = ['aligned' => '#65a30d', 'neutral' => '#94a3b8', 'leak' => '#d9a441'][$goal] ?? null;
$canDecide = $isPlan && in_array($row['state'] ?? '', ['pending', 'in_progress', 'partial'], true);
$moves = (int) ($row['moves_count'] ?? 0);
$isWorkout = $isPlan && !empty($row['ids']['workout_day_id']);
$workout = $row['workout'] ?? null;
@endphp

@if($isRoutine)
    <div data-row style="display:flex;align-items:center;gap:8px;font-size:12.5px;color:#475569;background:#f8fafc;border:1px solid #eef2f7;border-radius:8px;padding:7px 12px;">
        <i class="bi bi-arrow-repeat" style="color:#94a3b8;"></i>
        <span style="font-weight:700;">{{ $row['title'] }}</span>
        @if($row['start'] && $row['end'])<span style="color:#94a3b8;">{{ $row['start'] }}–{{ $row['end'] }}</span>@endif
        @if($isDone)<span style="color:#15803d;font-weight:800;">✓</span>@endif
    </div>
@else
    <div data-row data-standalone="{{ $isPlan && empty($row['ids']['task_id']) ? '1' : '0' }}" @if($isPlan) draggable="true" data-item="{{ $row['plan_item_id'] }}" data-planned="{{ $row['planned_minutes'] }}" @endif
        style="border-radius:10px;padding:10px 12px;display:flex;gap:9px;align-items:flex-start;background:{{ $isDone ? '#f0fdf4' : '#fff' }};border:1px {{ $isUnplanned ? 'dashed #c4b5fd' : 'solid '.($isDone ? '#bbf7d0' : '#e2e8f0') }};{{ $isGhost ? 'opacity:.72;' : '' }}{{ $compact ? 'padding-top:8px;padding-bottom:8px;' : '' }}">
        <div style="flex:1;min-width:0;">
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                @if($isWorkout)<span style="font-size:15px;">🏋️</span>@endif
                @if($dot)<span title="{{ __($goal) }}" style="width:9px;height:9px;border-radius:50%;background:{{ $dot }};flex-shrink:0;"></span>@endif
                <p style="margin:0;font-size:13.5px;font-weight:800;color:#0f172a;{{ $isDone ? 'text-decoration:line-through;' : '' }}">{{ $row['title'] }}</p>
                @if($isDone)<span style="color:#15803d;font-weight:800;">✓</span>@endif
            </div>
            @if($row['subtitle'])<div style="font-size:11px;color:#7c3aed;">{{ $row['subtitle'] }}</div>@endif
            <div style="display:flex;flex-wrap:wrap;gap:5px;margin-top:6px;">
                @if($row['start'] && $row['end'])
                    <span style="font-size:10.5px;font-weight:700;color:#475569;background:#eef2f7;border-radius:12px;padding:2px 9px;">{{ $row['start'] }}–{{ $row['end'] }}</span>
                @endif
                @if($row['planned_minutes'] > 0)
                    <span style="font-size:10.5px;font-weight:700;color:#475569;background:#eef2f7;border-radius:12px;padding:2px 9px;">{{ __('Plan') }} {{ $hm($row['planned_minutes']) }}</span>
                @endif
                @if($row['actual_minutes'] > 0)
                    <span style="font-size:10.5px;font-weight:700;color:#0369a1;background:#e0f2fe;border-radius:12px;padding:2px 9px;">{{ $hm($row['actual_minutes']) }}</span>
                @endif
                @if($row['pages'] > 0)
                    <span style="font-size:10.5px;font-weight:700;color:#475569;background:#eef2f7;border-radius:12px;padding:2px 9px;">{{ $row['pages'] }} {{ __('pages') }}</span>
                @endif
                @if(!empty($row['quantity']))
                    <span style="font-size:10.5px;font-weight:700;color:#475569;background:#eef2f7;border-radius:12px;padding:2px 9px;">{{ $row['quantity'] }} {{ $row['quantity_unit'] }}</span>
                @endif
                @if(!empty($workout) && (($workout['exercises'] ?? 0) > 0 || ($workout['sets'] ?? 0) > 0))
                    <span style="font-size:10.5px;font-weight:700;color:#0c4a6e;background:#e0f2fe;border-radius:12px;padding:2px 9px;">{{ app_num($workout['exercises']) }} {{ __('moves') }} · {{ app_num($workout['sets']) }} {{ __('sets') }}</span>
                @endif
                @if($isUnplanned)
                    <span style="font-size:10.5px;font-weight:800;color:#6d28d9;background:#ede9fe;border-radius:12px;padding:2px 9px;">{{ __('Unplanned') }}</span>
                @endif
                @if($isGhost && $row['start'] && $row['end'])
                    <span style="font-size:10.5px;font-weight:700;color:#92400e;background:#fef3c7;border-radius:12px;padding:2px 9px;">{{ __('Slot') }} {{ $row['start'] }}–{{ $row['end'] }}</span>
                @endif
                @if($moves >= 3)
                    <span style="font-size:10.5px;font-weight:700;color:#64748b;background:#f1f5f9;border-radius:12px;padding:2px 9px;">{{ __('Moved :n times', ['n' => app_num($moves)]) }}</span>
                @endif
            </div>
            @if($moves >= 3 && $isPlan)
                <div style="margin-top:6px;">
                    <button type="button" data-toggle-form="shrink-{{ $row['plan_item_id'] }}" style="font-size:11.5px;font-weight:700;color:#047857;background:none;border:none;padding:0;cursor:pointer;text-decoration:underline;">{{ __('Make it smaller') }}</button>
                    <div id="shrink-{{ $row['plan_item_id'] }}" hidden style="margin-top:6px;">
                        <form data-json data-method="PUT" method="POST" action="{{ route('plans.items.update', $row['plan_item_id']) }}" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                            @csrf
                            <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                            @if(!empty($row['ids']['task_id']))<input type="hidden" name="task_id" value="{{ $row['ids']['task_id'] }}">@else<input type="hidden" name="title" value="{{ $row['title'] }}">@endif
                            <label style="font-size:11.5px;color:#64748b;">{{ __('Minutes') }}</label>
                            <input type="number" name="expected_minutes" min="1" max="10080" value="{{ $row['planned_minutes'] > 0 ? $row['planned_minutes'] : '' }}" placeholder="30" style="width:90px;border:1.5px solid #e2e8f0;border-radius:8px;padding:6px 8px;font-size:13px;">
                            <button type="submit" style="background:#059669;border:none;color:#fff;border-radius:8px;padding:6px 14px;font-size:12.5px;font-weight:700;cursor:pointer;">{{ __('Save') }}</button>
                        </form>
                        <p style="font-size:11px;color:#94a3b8;margin:4px 0 0;">{{ __('Smaller steps are easier to start.') }}</p>
                    </div>
                </div>
            @endif
            @if(!empty($row['ids']['daylog_id']))
                <div style="display:flex;gap:5px;margin-top:7px;flex-wrap:wrap;" data-goal-chips>
                    @foreach(['aligned' => __('On track'), 'neutral' => __('Neutral'), 'leak' => __('Off track')] as $g => $label)
                        <button type="button" data-goal="{{ $g }}" data-url="{{ route('plans.daylogs.goal-class', $row['ids']['daylog_id']) }}"
                            style="font-size:11px;font-weight:700;border-radius:12px;padding:2px 10px;cursor:pointer;border:1px solid {{ $goal === $g ? '#059669' : '#e2e8f0' }};background:{{ $goal === $g ? '#ecfdf5' : '#fff' }};color:{{ $goal === $g ? '#047857' : '#64748b' }};">{{ $label }}</button>
                    @endforeach
                    @if($goal)
                        <button type="button" data-goal="" data-url="{{ route('plans.daylogs.goal-class', $row['ids']['daylog_id']) }}" style="font-size:11px;font-weight:700;border-radius:12px;padding:2px 10px;cursor:pointer;border:1px solid #e2e8f0;background:#fff;color:#94a3b8;">✕</button>
                    @endif
                </div>
            @endif
            @if($isWorkout)
                <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap;align-items:center;">
                    @if($row['state'] === 'completed')
                        <span style="font-size:12px;font-weight:800;color:#15803d;">✓ {{ $hm(max($row['actual_minutes'], 1)) }} · {{ app_num($workout['exercises'] ?? 0) }} {{ __('moves') }} · {{ app_num($workout['sets'] ?? 0) }} {{ __('sets') }}</span>
                    @elseif($row['state'] === 'in_progress' && !empty($row['ids']['session_id']))
                        <a href="{{ route('workouts.sessions.show', $row['ids']['session_id']) }}" style="font-size:12.5px;font-weight:800;color:#fff;background:#059669;border-radius:8px;padding:7px 16px;text-decoration:none;">{{ __('Continue workout') }}</a>
                    @else
                        <a href="{{ route('workouts.days.show', $row['ids']['workout_day_id']) }}" style="font-size:12.5px;font-weight:800;color:#fff;background:#059669;border-radius:8px;padding:7px 16px;text-decoration:none;">{{ __('Start workout') }}</a>
                    @endif
                </div>
                @if(empty($row['start']))
                    <p style="font-size:11px;color:#94a3b8;margin:6px 0 0;">{{ __('Tip: set a default time on the workout plan for a fixed slot.') }} <a href="{{ route('workouts.plans.index') }}" style="color:#059669;font-weight:700;">{{ __('Workout plans') }}</a></p>
                @endif
            @endif
            @if($isPlan && $canDecide)
                <div data-time-form hidden style="margin-top:8px;border-top:1px dashed #e2e8f0;padding-top:8px;">
                    <form data-json method="POST" action="{{ route('plans.items.move', $row['plan_item_id']) }}" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                        @csrf
                        <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                        <input type="time" name="to_start_time" value="{{ $row['start'] }}" data-tstart style="flex:1;border:1.5px solid #e2e8f0;border-radius:8px;padding:6px 8px;font-size:13px;">
                        <input type="time" name="to_end_time" value="{{ $row['end'] }}" data-tend style="flex:1;border:1.5px solid #e2e8f0;border-radius:8px;padding:6px 8px;font-size:13px;">
                        <button type="submit" style="background:#059669;border:none;color:#fff;border-radius:8px;padding:6px 14px;font-size:12.5px;font-weight:700;cursor:pointer;">{{ __('Save') }}</button>
                    </form>
                    <p style="font-size:11px;color:#94a3b8;margin:4px 0 0;">{{ __('Empty both to clear the time.') }}</p>
                </div>
                <div data-replace-form hidden style="margin-top:8px;border-top:1px dashed #e2e8f0;padding-top:8px;">
                    <form data-json method="POST" action="{{ route('day-logs.store') }}">
                        @csrf
                        <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                        <input type="hidden" name="plan_item_id" value="{{ $row['plan_item_id'] }}">
                        <input type="hidden" name="kind" value="activity">
                        <div style="margin-bottom:6px;"><input name="title" maxlength="255" required value="{{ $row['title'] }}" style="width:100%;border:1.5px solid #e2e8f0;border-radius:8px;padding:7px 10px;font-size:13px;"></div>
                        <div style="display:flex;gap:6px;">
                            <input type="time" name="start_time" value="{{ $row['start'] }}" style="flex:1;border:1.5px solid #e2e8f0;border-radius:8px;padding:7px 10px;font-size:13px;">
                            <input type="time" name="end_time" value="{{ $row['end'] }}" style="flex:1;border:1.5px solid #e2e8f0;border-radius:8px;padding:7px 10px;font-size:13px;">
                            <button type="submit" style="background:#059669;border:none;color:#fff;border-radius:8px;padding:7px 14px;font-size:13px;font-weight:700;cursor:pointer;">{{ __('Save') }}</button>
                        </div>
                    </form>
                </div>
            @endif
        </div>
        @if($isPlan)
            <div style="display:flex;gap:5px;flex-shrink:0;">
                @unless($isDone || $isWorkout)
                    <button type="button" data-action="done" data-url="{{ route('plans.items.execution', $row['plan_item_id']) }}" title="{{ __('Done') }}" style="width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;border:1px solid #e2e8f0;border-radius:8px;background:#fff;color:#059669;font-size:14px;cursor:pointer;">✓</button>
                    <button type="button" data-action="timer" data-url="{{ route('plans.items.timer', $row['plan_item_id']) }}" title="{{ __('Start timer') }}" style="width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;border:1px solid #e2e8f0;border-radius:8px;background:#fff;color:#64748b;font-size:13px;cursor:pointer;">▶</button>
                @endunless
                <button type="button" data-action="log" data-url="{{ route('plans.items.execution', $row['plan_item_id']) }}" title="{{ __('Log actuals') }}" style="width:28px;height:28px;display:inline-flex;align-items:center;justify-content:center;border:1px solid #e2e8f0;border-radius:8px;background:#fff;color:#64748b;font-size:13px;cursor:pointer;">✎</button>
            </div>
        @endif
    </div>
    @if($isPlan && $canDecide)
        <div style="display:flex;gap:6px;margin-top:-2px;">
            <button type="button" data-toggle-time style="font-size:11.5px;font-weight:700;color:#0369a1;background:none;border:none;padding:2px 0;cursor:pointer;">{{ __('Set time') }}</button>
            <span style="color:#e2e8f0;">·</span>
            <button type="button" data-action="carry" data-url="{{ route('plans.items.carry', $row['plan_item_id']) }}" style="font-size:11.5px;font-weight:700;color:#6d28d9;background:none;border:none;padding:2px 0;cursor:pointer;">{{ __('Tomorrow') }}</button>
            <span style="color:#e2e8f0;">·</span>
            <button type="button" data-action="cancel-item" data-url="{{ route('plans.items.cancel', $row['plan_item_id']) }}" style="font-size:11.5px;font-weight:700;color:#b45309;background:none;border:none;padding:2px 0;cursor:pointer;">{{ $isWorkout ? __('Not today — replace') : __('Skip') }}</button>
        </div>
    @endif
@endif
