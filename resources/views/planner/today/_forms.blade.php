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
@if($itemId)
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
@if($itemId && in_array('edit_actuals', $actions, true))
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
@if($itemId && in_array('set_time', $actions, true))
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
@if($itemId && in_array('bundle_finish', $actions, true) && !empty($meta['members']))
    <div class="pl-today-form" id="{{ $formId('bundle') }}" hidden>
        <form data-plt-form data-plt-form-kind="bundle" data-plt-method="POST" action="{{ route('plans.bundles.finish', $itemId) }}">
            <div class="pl-today-bundle-members">
                @foreach($meta['members'] as $member)
                    <div class="pl-today-bundle-member" data-member-row data-task="{{ $member['task_id'] }}">
                        <span>{{ $member['title'] }}</span>
                        <select data-member-state aria-label="{{ $member['title'] }}">
                            @foreach(['done' => __('Did all of it'), 'partial' => __('Did part of it'), 'skipped' => __('Skip')] as $value => $label)
                                <option value="{{ $value }}" @if(($member['status'] ?? '') === $value) selected @endif>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
            <div class="pl-today-form-grid">
                <label>{{ __('Duration (minutes)') }}<input type="number" name="duration_minutes" min="1" max="1440" inputmode="numeric"></label>
                <label>{{ __('Total pages read') }}<input type="number" name="total_pages" min="0" step="0.5" inputmode="decimal"></label>
                <label class="pl-today-form-wide">{{ __('Note (optional)') }}<textarea name="note" rows="2" maxlength="2000" placeholder="{{ __('Headings or a short note about this session') }}"></textarea></label>
            </div>
            <p class="pl-today-form-hint">{{ __('Time and pages build the speed average of this project.') }}</p>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Record result') }}</button>
            </div>
        </form>
    </div>
@endif
@if($itemId && in_array('bundle_members', $actions, true) && !empty($meta['members']))
    <div class="pl-today-form" id="{{ $formId('box') }}" hidden>
        <form data-plt-form data-plt-form-kind="box" data-plt-method="POST"
              action="{{ route('plans.bundles.members.sync', $itemId) }}"
              data-box-candidates-url="{{ route('plans.bundles.candidates', $itemId) }}">
            <p class="pl-today-form-hint">{{ __('Uncheck a topic to remove it. All topics stay in one project and section.') }}</p>
            <div class="pl-today-box-edit">
                @foreach($meta['members'] as $member)
                    <label class="pl-today-box-edit-row">
                        <input type="checkbox" data-box-keep value="{{ $member['task_id'] }}" checked>
                        <span>{{ $member['title'] }}</span>
                    </label>
                @endforeach
            </div>
            <div class="pl-today-box-add" data-box-candidates hidden>
                <span class="pl-today-box-add-title">{{ __('Add topics from this section') }}</span>
                <div data-box-candidate-list></div>
            </div>
            <div class="pl-today-form-foot">
                <button type="button" data-plt-form-close>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Save box') }}</button>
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
