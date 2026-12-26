@php
    $taskId = $payload['task_id'] ?? null;
    $itemId = $payload['plan_item_id'] ?? null;
    $execState = match ($row['state'] ?? 'pending') {
        'completed' => 'completed',
        'in_progress' => 'in_progress',
        'partial' => 'partial',
        default => 'not_started',
    };
@endphp
@php $isBundleRow = ($row['kind'] ?? '') === 'bundle'; @endphp
@php $isDaylog = ($row['kind'] ?? '') === 'daylog' && ! empty($payload['daylog_id']); @endphp
@php $isSimpleTask = in_array($row['kind'] ?? 'plan', ['task', 'plan', 'standalone'], true) && ! $isBundleRow && ($taskId || $itemId); @endphp
@if(! $isSimpleTask)
@if($itemId && ! $isBundleRow)
    <div class="pl-today-form" id="{{ $formId('done') }}" hidden>
        <form data-plt-form data-plt-done data-plt-method="POST"
              action="{{ route('plans.items.execution', $itemId) }}"
              @if($taskId) data-plt-task-toggle="{{ route('planner.tasks.toggle', $taskId) }}" @endif>
            <div class="pl-today-form-grid">
                <label>{{ __('Duration (minutes)') }}<input type="number" name="actual_minutes" min="1" max="1440" inputmode="numeric"></label>
                <label>{{ __('Start') }}<input type="time" name="done_start"></label>
                <label>{{ __('End') }}<input type="time" name="done_end"></label>
            </div>
            <p class="pl-today-form-hint">{{ __('Leave it empty to record the planned time.') }}</p>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Record done') }}</button>
            </div>
        </form>
    </div>
@endif
@if($itemId && ! $isBundleRow && in_array('edit_actuals', $actions, true))
    <div class="pl-today-form" id="{{ $formId('actuals') }}" hidden>
        <form data-plt-form data-plt-method="POST" action="{{ route('plans.items.execution', $itemId) }}">
            <div class="pl-today-form-grid">
                <label>{{ __('Execution state') }}
                    <select name="execution_status">
                        @foreach(['not_started' => __('Not started'), 'in_progress' => __('In progress'), 'partial' => __('Partially done'), 'completed' => __('Completed')] as $value => $label)
                            <option value="{{ $value }}" @if($execState === $value) selected @endif>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('Actual minutes') }}<input type="number" name="actual_minutes" min="1" max="1440" inputmode="numeric"></label>
                <label>{{ __('Actual quantity') }}<input type="number" name="actual_quantity" step="0.01" min="0.01" inputmode="decimal"></label>
                <label>{{ __('Note') }}<input type="text" name="note" maxlength="2000"></label>
            </div>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Save') }}</button>
            </div>
        </form>
    </div>
@endif
@if($itemId && ! $isBundleRow && in_array('set_time', $actions, true))
    <div class="pl-today-form" id="{{ $formId('time') }}" hidden>
        <form data-plt-form data-plt-method="POST" action="{{ route('plans.items.move', $itemId) }}">
            <input type="hidden" name="date" value="{{ $date }}">
            <div class="pl-today-form-grid">
                <label>{{ __('Start') }}<input type="time" name="to_start_time" value="{{ $row['start'] }}"></label>
                <label>{{ __('End') }}<input type="time" name="to_end_time" value="{{ $row['end'] }}"></label>
            </div>
            <p class="pl-today-form-hint">{{ __('Empty both to clear the time.') }}</p>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Save') }}</button>
            </div>
        </form>
    </div>
@endif
@if($itemId && in_array('replace', $actions, true))
    <div class="pl-today-form" id="{{ $formId('replace') }}" hidden>
        <form data-plt-form data-plt-method="POST" action="{{ route('day-logs.store') }}">
            <input type="hidden" name="date" value="{{ $date }}">
            <input type="hidden" name="plan_item_id" value="{{ $itemId }}">
            <input type="hidden" name="kind" value="activity">
            <div class="pl-today-form-grid">
                <label>{{ __('What did you do instead?') }}<input type="text" name="title" value="{{ $row['title'] }}" maxlength="255" required></label>
                <label>{{ __('Start') }}<input type="time" name="start_time" value="{{ $row['start'] }}"></label>
                <label>{{ __('End') }}<input type="time" name="end_time" value="{{ $row['end'] }}"></label>
            </div>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Save') }}</button>
            </div>
        </form>
    </div>
@endif
@if($taskId && in_array('postpone', $actions, true))
    <div class="pl-today-form" id="{{ $formId('task-date') }}" hidden>
        <form data-plt-form data-plt-method="POST" action="{{ route('planner.tasks.schedule', $taskId) }}">
            <div class="pl-today-form-grid">
                <label>{{ __('Date') }}<input type="date" name="due_date" value="{{ $date }}" required></label>
            </div>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Save') }}</button>
            </div>
        </form>
    </div>
@endif
@endif
@if($isSimpleTask)
    @php $zoneIdNow = (int) ($payload['zone_id'] ?? 0); @endphp
    <div class="pl-today-form pl-today-schedule" id="{{ $formId('schedule') }}" hidden
         data-plt-schedule
         data-item-id="{{ $itemId ?? '' }}"
         data-task-id="{{ $taskId ?? '' }}"
         data-title="{{ $row['title'] ?? '' }}"
         data-expected-minutes="{{ $meta['expected_minutes'] ?? '' }}"
         data-expected-quantity="{{ $meta['expected_quantity'] ?? '' }}"
         data-unit="{{ $meta['quantity_unit'] ?? '' }}">
        <div class="pl-today-form-head">
            <div class="pl-today-form-heading">
                <span class="pl-today-form-title">{{ __('Time & day') }}</span>
                <span class="pl-today-form-sub">{{ $row['title'] ?? '' }}</span>
            </div>
            <button type="button" data-plt-form-close aria-label="{{ __('Close') }}">✕</button>
        </div>
        <form data-plt-form data-plt-schedule-form
              data-update-url="{{ $itemId ? route('plans.items.update', $itemId) : '' }}"
              data-add-url="{{ route('plans.add') }}"
              data-schedule-url="{{ $taskId ? route('planner.tasks.schedule', $taskId) : '' }}">
            <div class="pl-today-form-grid">
                <div class="pl-today-form-pair">
                    <label class="pl-today-field">
                        <span class="pl-today-field-label">{{ __('Date') }}</span>
                        <x-jalali-date name="date" :value="$date" :id="$formId('schedule-date')" class="pl-today-input" required />
                    </label>
                    <label class="pl-today-field">
                        <span class="pl-today-field-label">{{ __('Day zone') }}</span>
                        <select name="day_zone_id">
                            <option value="" data-start="" data-end="" data-period="">{{ __('No time slot') }}</option>
                            @foreach(($zones ?? []) as $zoneOption)
                                @php
                                    $zoId = (int) ($zoneOption['id'] ?? 0);
                                    $zoStart = !empty($zoneOption['start_time']) ? substr((string) $zoneOption['start_time'], 0, 5) : '';
                                    $zoEnd = !empty($zoneOption['end_time']) ? substr((string) $zoneOption['end_time'], 0, 5) : '';
                                @endphp
                                @if($zoId)
                                    <option value="{{ $zoId }}"
                                            data-start="{{ $zoStart }}" data-end="{{ $zoEnd }}"
                                            data-period="{{ $zoneOption['legacy_period'] ?? '' }}"
                                            @if($zoneIdNow === $zoId) selected @endif>
                                        {{ __($zoneOption['name'] ?? '') }}@if($zoStart) ({{ app_num($zoStart) }}–{{ app_num($zoEnd) }})@endif
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="pl-today-field">
                    <span class="pl-today-field-label">{{ __('Approximate time') }}</span>
                    <x-time-picker :id="$formId('schedule-time')" name="start_time" :value="$row['start'] ?? null"
                                   :presets="['06:00', '09:00', '12:00', '15:00', '18:00', '21:00']"
                                   :allow-empty="true" :show-adjust="true" />
                </div>
                <div class="pl-today-field">
                    <label class="pl-today-field-label" for="{{ $formId('schedule-minutes') }}">{{ __('Estimated duration (optional)') }}</label>
                    <div class="pl-today-duration">
                        <input type="number" name="expected_minutes" id="{{ $formId('schedule-minutes') }}"
                               min="1" max="10080" step="1" inputmode="numeric"
                               value="{{ $meta['expected_minutes'] ?? '' }}"
                               placeholder="{{ __('Minutes') }}">
                        <span class="pl-today-duration-unit">{{ __('min') }}</span>
                    </div>
                    <div class="pl-today-duration-presets" role="group" aria-label="{{ __('Estimated duration (optional)') }}">
                        @foreach([15, 30, 45, 60, 90] as $dm)
                            <button type="button" data-plt-duration="{{ $dm }}">{{ app_num($dm) }} {{ __('min') }}</button>
                        @endforeach
                    </div>
                </div>
            </div>
            <p class="pl-today-form-hint"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ __('Pick a zone, a day, or an approximate time. A different day moves the task.') }}</p>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Save') }}</button>
            </div>
        </form>
    </div>
    <div class="pl-today-form pl-today-move" id="{{ $formId('move') }}" hidden
         data-plt-move
         data-item-id="{{ $itemId ?? '' }}"
         data-task-id="{{ $taskId ?? '' }}"
         data-title="{{ $row['title'] ?? '' }}"
         data-current-date="{{ $date }}"
         data-current-zone="{{ $zoneIdNow }}"
         data-expected-minutes="{{ $meta['expected_minutes'] ?? '' }}"
         data-expected-quantity="{{ $meta['expected_quantity'] ?? '' }}"
         data-unit="{{ $meta['quantity_unit'] ?? '' }}">
        <div class="pl-today-form-head">
            <div class="pl-today-form-heading">
                <span class="pl-today-form-title">{{ __('Move to another day') }}</span>
                <span class="pl-today-form-sub">{{ $row['title'] ?? '' }}</span>
            </div>
            <button type="button" data-plt-form-close aria-label="{{ __('Close') }}">✕</button>
        </div>
        <form data-plt-form data-plt-move-form
              data-update-url="{{ $itemId ? route('plans.items.update', $itemId) : '' }}"
              data-add-url="{{ route('plans.add') }}"
              data-schedule-url="{{ $taskId ? route('planner.tasks.schedule', $taskId) : '' }}">
            <div class="pl-today-form-grid">
                <label class="pl-today-field">
                    <span class="pl-today-field-label">{{ __('New day') }}</span>
                    <x-jalali-date name="date" :value="$date" :id="$formId('move-date')" class="pl-today-input" required />
                </label>
                <div class="pl-today-move-quick" role="group" aria-label="{{ __('Quick pick') }}">
                    <button type="button" data-plt-move-quick="1"><i class="bi bi-arrow-right-short" aria-hidden="true"></i> {{ __('Tomorrow') }}</button>
                    <button type="button" data-plt-move-quick="7"><i class="bi bi-calendar3" aria-hidden="true"></i> {{ __('Next week') }}</button>
                </div>
                <div class="pl-today-form-pair">
                    <label class="pl-today-field">
                        <span class="pl-today-field-label">{{ __('Day zone') }}</span>
                        <select name="day_zone_id">
                            <option value="" data-start="" data-end="" data-period="">{{ __('No time slot') }}</option>
                            @foreach(($zones ?? []) as $zoneOption)
                                @php
                                    $zoId = (int) ($zoneOption['id'] ?? 0);
                                    $zoStart = !empty($zoneOption['start_time']) ? substr((string) $zoneOption['start_time'], 0, 5) : '';
                                    $zoEnd = !empty($zoneOption['end_time']) ? substr((string) $zoneOption['end_time'], 0, 5) : '';
                                @endphp
                                @if($zoId)
                                    <option value="{{ $zoId }}"
                                            data-start="{{ $zoStart }}" data-end="{{ $zoEnd }}"
                                            data-period="{{ $zoneOption['legacy_period'] ?? '' }}"
                                            @if($zoneIdNow === $zoId) selected @endif>
                                        {{ __($zoneOption['name'] ?? '') }}@if($zoStart) ({{ app_num($zoStart) }}–{{ app_num($zoEnd) }})@endif
                                    </option>
                                @endif
                            @endforeach
                        </select>
                    </label>
                    <div class="pl-today-field">
                        <span class="pl-today-field-label">{{ __('Time (optional)') }}</span>
                        <x-time-picker :id="$formId('move-time')" name="start_time" :value="$row['start'] ?? null"
                                       :compact="true" :allow-empty="true" :show-now="true" />
                    </div>
                </div>
            </div>
            <p class="pl-today-form-hint"><i class="bi bi-info-circle" aria-hidden="true"></i> {{ __('Move this task to another day. It leaves today.') }}</p>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Move task') }}</button>
            </div>
        </form>
    </div>
@endif
@if($isDaylog && in_array('daylog_move', $actions, true))
    <div class="pl-today-form" id="{{ $formId('daylog-move') }}" hidden>
        <form data-plt-form data-plt-method="PATCH" action="{{ route('plans.daylogs.meta', $payload['daylog_id']) }}">
            <div class="pl-today-form-grid">
                <label>{{ __('Date') }}<input type="date" name="date" value="{{ $date }}" max="{{ now()->toDateString() }}" required></label>
                <label>{{ __('Start') }}<input type="time" name="start_time" value="{{ $row['start'] }}"></label>
                <label>{{ __('End') }}<input type="time" name="end_time" value="{{ $row['end'] }}"></label>
            </div>
            <p class="pl-today-form-hint">{{ __('Move this log to another day or change its time.') }}</p>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Save') }}</button>
            </div>
        </form>
    </div>
@endif
@if($isDaylog && in_array('daylog_link', $actions, true))
    @php
        $logGoals = auth()->check()
            ? \App\Models\Goal::forUser(auth()->id())->active()->orderBy('title')->get(['id', 'title'])
            : collect();
        $logProjects = auth()->check()
            ? \App\Models\Project::where('user_id', auth()->id())->orderBy('name')->get(['id', 'name'])
            : collect();
        $logGoalId = (int) ($payload['goal_id'] ?? 0);
        $logProjectId = (int) ($payload['project_id'] ?? 0);
    @endphp
    <div class="pl-today-form" id="{{ $formId('daylog-link') }}" hidden>
        <form data-plt-form data-plt-method="PATCH" action="{{ route('plans.daylogs.meta', $payload['daylog_id']) }}">
            <div class="pl-today-form-grid">
                <label>{{ __('Goal') }}
                    <select name="goal_id">
                        <option value="">{{ __('No goal') }}</option>
                        @foreach($logGoals as $logGoal)
                            <option value="{{ $logGoal->id }}" @if($logGoalId === (int) $logGoal->id) selected @endif>{{ $logGoal->title }}</option>
                        @endforeach
                    </select>
                </label>
                <label>{{ __('Project') }}
                    <select name="project_id">
                        <option value="">{{ __('No project') }}</option>
                        @foreach($logProjects as $logProject)
                            <option value="{{ $logProject->id }}" @if($logProjectId === (int) $logProject->id) selected @endif>{{ $logProject->name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p class="pl-today-form-hint">{{ __('Pick the goal or project this work belongs to.') }}</p>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Save') }}</button>
            </div>
        </form>
    </div>
@endif
@if(!empty($payload['routine_id']) && in_array('routine_log', $actions, true) && ($payload['tracking_mode'] ?? 'none') === 'value')
    <div class="pl-today-form" id="{{ $formId('routine-log') }}" hidden>
        <form data-plt-form data-plt-method="POST" action="{{ route('planner.routines.log', $payload['routine_id']) }}">
            <input type="hidden" name="date" value="{{ $date }}">
            <div class="pl-today-form-grid">
                <label>{{ __('Value') }}<input type="number" step="any" name="value" value="{{ $payload['log_values']['value'] ?? '' }}" required></label>
            </div>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Log') }}</button>
            </div>
        </form>
    </div>
@endif
@if(!empty($payload['routine_id']) && !empty($payload['is_avoid']) && in_array('routine_slip', $actions, true))
    <div class="pl-today-form" id="{{ $formId('routine-slip') }}" hidden>
        <form data-plt-form data-plt-method="POST" action="{{ route('planner.routines.slip', $payload['routine_id']) }}">
            <input type="hidden" name="date" value="{{ $date }}">
            <div class="pl-today-form-grid">
                <label>{{ __('Exact time') }}<input type="datetime-local" name="occurred_at" value="{{ now()->format('Y-m-d\TH:i') }}"></label>
                <label>{{ __('Trigger (optional)') }}<input type="text" name="trigger" maxlength="100"></label>
                <label>{{ __('Note (optional)') }}<input type="text" name="note" maxlength="2000"></label>
                <label>{{ __('Mood (1-10)') }}<input type="number" name="mood" min="1" max="10"></label>
            </div>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Log Slip') }}</button>
            </div>
        </form>
    </div>
@endif
