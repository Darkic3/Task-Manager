@php
    $routineId = $payload['routine_id'] ?? null;
    $isAvoid = ! empty($payload['is_avoid']);
    $trackMode = $payload['tracking_mode'] ?? 'none';
    $logValues = $payload['log_values'] ?? [];
    $isDone = ($row['state'] ?? '') === 'completed';
    $isSkipped = ($row['state'] ?? '') === 'skipped';
    $steps = $meta['steps'] ?? [];
    $formId = $formId ?? fn (string $name) => 'plt-'.$name.'-'.preg_replace('/[^a-z0-9]+/i', '-', (string) $row['key']);
@endphp
@if($routineId)
<details class="pl-today-routine-panel">
    <summary><i class="bi bi-chevron-down" aria-hidden="true"></i>{{ __('Details') }}</summary>
    <div class="pl-today-routine-acts">
        @if(! $isAvoid && in_array('toggle', $actions, true))
            <button type="button" class="pl-today-routine-btn {{ $isDone ? 'is-on' : '' }}"
                    data-plt-action="routine-toggle" data-plt-date="{{ $date }}"
                    data-plt-url="{{ route('planner.routines.toggle', $routineId) }}">
                <i class="bi bi-check2" aria-hidden="true"></i>{{ __('Done') }}
            </button>
        @endif
        @if(in_array('routine_skip', $actions, true))
            <button type="button" class="pl-today-routine-btn {{ $isSkipped ? 'is-on' : '' }}"
                    data-plt-action="routine-skip" data-plt-date="{{ $date }}"
                    data-plt-url="{{ route('planner.routines.skip', $routineId) }}">
                <i class="bi bi-x-lg" aria-hidden="true"></i>{{ __('Not done') }}
            </button>
        @endif
        @if(! empty($payload['can_postpone']) && in_array('routine_postpone', $actions, true))
            <button type="button" class="pl-today-routine-btn"
                    data-plt-action="routine-postpone" data-plt-date="{{ $date }}"
                    data-plt-url="{{ route('planner.routines.postpone', $routineId) }}">
                <i class="bi bi-arrow-right" aria-hidden="true"></i>{{ __('Tomorrow') }}
            </button>
        @endif
    </div>

    @if(! $isAvoid && ! empty($steps))
        <ul class="pl-today-routine-steps">
            @foreach($steps as $step)
                <li class="{{ ! empty($step['completed']) ? 'is-done' : '' }} {{ ! empty($step['skipped']) ? 'is-skipped' : '' }}">
                    <button type="button" class="pl-today-routine-step"
                            data-plt-action="routine-step" data-plt-date="{{ $date }}"
                            data-plt-url="{{ route('planner.check-items.toggle', $step['id']) }}">
                        <i class="bi {{ ! empty($step['completed']) ? 'bi-check-circle-fill' : 'bi-circle' }}" aria-hidden="true"></i>
                        <span>{{ $step['name'] }}</span>
                    </button>
                    <button type="button" class="pl-today-routine-step-skip"
                            data-plt-action="routine-step-skip" data-plt-date="{{ $date }}"
                            data-plt-url="{{ route('planner.check-items.skip', $step['id']) }}"
                            aria-label="{{ __('Mark step as not done') }}">
                        <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    @if($trackMode === 'value')
        <form class="pl-today-routine-form" data-plt-form data-plt-method="POST"
              action="{{ route('planner.routines.log', $routineId) }}">
            <input type="hidden" name="date" value="{{ $date }}">
            <label>{{ __('Value') }}
                <input type="number" step="any" min="0" name="value" value="{{ $logValues['value'] ?? '' }}" required>
            </label>
            <button type="submit" class="pl-today-routine-btn">{{ __('Log') }}</button>
        </form>
    @endif

    @if($trackMode === 'sets' && ! empty($steps))
        @foreach($steps as $step)
            @php $logged = $step['sets'] ?? []; $target = max(1, (int) ($step['target_sets'] ?? 1)); @endphp
            <form class="pl-today-routine-form" data-plt-form data-plt-form-kind="routine-sets" data-plt-method="POST"
                  action="{{ route('planner.routines.log', $routineId) }}">
                <input type="hidden" name="date" value="{{ $date }}">
                <input type="hidden" name="item_id" value="{{ $step['id'] }}">
                <span class="pl-today-routine-form-name">{{ $step['name'] }}</span>
                @for($s = 1; $s <= $target; $s++)
                    <input type="number" step="any" min="0" data-set="{{ $s }}"
                           value="{{ $logged[$s] ?? '' }}" aria-label="{{ $step['name'] }} {{ __('Set :n', ['n' => app_num($s)]) }}">
                @endfor
                <button type="submit" class="pl-today-routine-btn">{{ __('Log') }}</button>
            </form>
        @endforeach
    @endif

    @if($isAvoid)
        <form class="pl-today-routine-form" data-plt-form data-plt-method="POST"
              action="{{ route('planner.routines.slip', $routineId) }}">
            <input type="hidden" name="date" value="{{ $date }}">
            <input type="datetime-local" name="occurred_at" value="{{ now()->format('Y-m-d\TH:i') }}" aria-label="{{ __('Exact time') }}">
            <input type="text" name="trigger" maxlength="100" placeholder="{{ __('Trigger (optional)') }}">
            <input type="text" name="note" maxlength="2000" placeholder="{{ __('Note (optional)') }}">
            <input type="number" name="mood" min="1" max="10" placeholder="{{ __('Mood (1-10)') }}">
            <button type="submit" class="pl-today-routine-btn">{{ __('Log Slip') }}</button>
        </form>
        <form class="pl-today-routine-form" data-plt-form data-plt-method="POST"
              action="{{ route('planner.routines.note', $routineId) }}">
            <input type="hidden" name="date" value="{{ $date }}">
            <select name="kind" aria-label="{{ __('Kind') }}">
                <option value="craving">{{ __('Craving') }}</option>
                <option value="note">{{ __('Note') }}</option>
            </select>
            <input type="text" name="note" maxlength="2000" placeholder="{{ __('Note') }}">
            <button type="submit" class="pl-today-routine-btn">{{ __('Save') }}</button>
        </form>
    @endif
</details>
@endif
