@php $bare = $bare ?? false; @endphp
@if(!$bare)<div id="{{ $formId }}" class="pl-sheet" hidden><div class="pl-sheet-body">@endif
    <form data-json method="POST" action="{{ route('plans.day.daylog') }}" @if($bare) id="{{ $formId }}" @endif>
        @csrf
        <input type="hidden" name="date" value="{{ $day->toDateString() }}">
        <div class="pl-field"><label>{{ __('What did you do?') }}</label><input name="title" class="pl-input" maxlength="255" required placeholder="{{ __('What did you do?') }}"></div>
        <div class="pl-field"><label>{{ __('Start / End') }}</label>
            <div style="display:flex;gap:8px;">
                <input type="time" class="pl-input" name="start_time" value="{{ $start }}">
                <input type="time" class="pl-input" name="end_time" value="{{ $end }}">
            </div>
        </div>
        <div class="pl-field"><label>{{ __('Category') }}</label>
            <select name="goal_class" class="pl-select">
                <option value="">{{ __('No category') }}</option>
                <option value="aligned">{{ __('On track') }}</option>
                <option value="neutral">{{ __('Neutral') }}</option>
                <option value="leak">{{ __('Off track') }}</option>
            </select>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;">
            @if(!$bare)<button type="button" class="pl-btn-ghost" data-close-sheet>{{ __('Cancel') }}</button>@endif
            <button type="submit" class="pl-btn-primary">{{ __('Save') }}</button>
        </div>
    </form>
@if(!$bare)</div></div>@endif
