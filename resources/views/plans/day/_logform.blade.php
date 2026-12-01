<div id="{{ $formId }}" {{ ($open ?? false) ? '' : 'hidden' }} style="border:1px solid #e2e8f0;border-radius:10px;padding:12px;background:#f8fafc;">
    <form data-json method="POST" action="{{ route('plans.day.daylog') }}">
        @csrf
        <input type="hidden" name="date" value="{{ $day->toDateString() }}">
        <div style="margin-bottom:8px;"><input name="title" maxlength="255" required placeholder="{{ __('What did you do?') }}" style="width:100%;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;"></div>
        <div style="display:flex;gap:8px;margin-bottom:8px;">
            <input type="time" name="start_time" value="{{ $start }}" style="flex:1;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;">
            <input type="time" name="end_time" value="{{ $end }}" style="flex:1;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;">
        </div>
        <div style="display:flex;gap:8px;">
            <select name="goal_class" style="flex:1;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;background:#fff;">
                <option value="">{{ __('No category') }}</option>
                <option value="aligned">{{ __('On track') }}</option>
                <option value="neutral">{{ __('Neutral') }}</option>
                <option value="leak">{{ __('Off track') }}</option>
            </select>
            <button type="submit" style="background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:8px;padding:8px 18px;font-size:13px;font-weight:700;cursor:pointer;">{{ __('Save') }}</button>
        </div>
    </form>
</div>
