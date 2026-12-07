{{-- G1: shared "Add" sheet (planner fragment + week board).
     Opened via window.openPlansAddSheet(ctx) from public/assets/js/plans-add-sheet.js.
     Props: $addSheetDay (Carbon|string|null, default today) seeds the log/plan forms;
     JS overwrites date/zone/start/end from the opening context on every open. --}}
@php
    $addSheetDay = isset($addSheetDay) && $addSheetDay ? \Carbon\Carbon::parse($addSheetDay) : now();
@endphp
<style data-plans-add>
#plansAddSheet .plans-add-results { display: flex; flex-direction: column; gap: 4px; max-height: 46vh; overflow-y: auto; margin-bottom: 10px; }
#plansAddSheet .plans-add-row { display: flex; align-items: center; gap: 8px; min-height: 44px; padding: 6px 8px; border: 1px solid var(--pl-border, #e2e8f0); border-radius: 9px; background: var(--pl-surface, #fff); }
#plansAddSheet .plans-add-row .t { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12.5px; font-weight: 700; color: #1e293b; }
#plansAddSheet .plans-add-row .m { flex: none; font-size: 10.5px; color: #8a8f98; font-variant-numeric: tabular-nums; }
#plansAddSheet .plans-add-parent { background: #f8faff; }
#plansAddSheet .plans-add-bundle-btn { flex: none; min-height: 44px; padding: 0 12px; border-radius: 9px; border: 1px solid var(--pl-accent, #059669); background: var(--pl-accent, #059669); color: #fff; font-size: 12px; font-weight: 800; cursor: pointer; }
#plansAddSheet .plans-add-expand { flex: none; width: 44px; height: 44px; border: 0; background: none; color: #64748b; cursor: pointer; font-size: 13px; }
#plansAddSheet .plans-add-children { display: flex; flex-direction: column; gap: 4px; margin-inline-start: 14px; }
#plansAddSheet .plans-add-foot { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; border-top: 1px solid var(--pl-border, #e2e8f0); padding-top: 10px; margin-top: 4px; }
#plansAddSheet .plans-add-summary { font-size: 12px; font-weight: 800; color: #1e293b; font-variant-numeric: tabular-nums; }
#plansAddSheet .plans-add-context { font-size: 11px; color: #64748b; }
#plansAddSheet .plans-add-submit { margin-inline-start: auto; }
#plansAddSheet .plans-add-state { text-align: center; color: #94a3b8; font-size: 12px; font-weight: 600; padding: 18px 8px; }
#plansAddToast { position: fixed; bottom: 18px; inset-inline: 12px; z-index: 1200; display: flex; justify-content: center; pointer-events: none; }
#plansAddToast .plans-add-toast-in { pointer-events: auto; display: flex; align-items: center; gap: 10px; background: #0f172a; color: #fff; border-radius: 12px; padding: 10px 14px; font-size: 12.5px; font-weight: 700; box-shadow: 0 10px 28px rgba(2,6,23,.35); }
#plansAddToast button { border: 1px solid rgba(255,255,255,.4); background: none; color: #fff; border-radius: 8px; min-height: 36px; padding: 0 12px; font-weight: 800; cursor: pointer; font-family: inherit; }
.plans-add-flash { outline: 2px solid #059669 !important; outline-offset: 2px; }
</style>
<div id="plansAddSheet" class="pl-sheet" hidden
     data-i-bundle="{{ __('Add as bundle') }}"
     data-i-topics="{{ __('topics') }}"
     data-i-loading="{{ __('Loading…') }}"
     data-i-empty="{{ __('No results.') }}"
     data-i-error="{{ __('Something went wrong. Please try again.') }}"
     data-i-retry="{{ __('Retry') }}"
     data-i-edit="{{ __('Edit') }}"
     data-i-added="{{ __('Added.') }}"
     data-i-bundle-added="{{ __('Bundle added') }}"
     data-i-min="{{ __('min') }}">
    <div class="pl-sheet-body" role="dialog" aria-modal="true" aria-label="{{ __('Add') }}">
        <div style="display:flex;gap:8px;margin-bottom:12px;" role="tablist">
            <button type="button" class="pl-btn-primary" data-plans-add-tab="task" style="flex:1;">{{ __('Task') }}</button>
            <button type="button" class="pl-btn-ghost" data-plans-add-tab="log" style="flex:1;">{{ __('Log what I did') }}</button>
            <button type="button" class="pl-btn-ghost" data-plans-add-tab="plan" style="flex:1;">{{ __('Plan') }}</button>
        </div>

        <div id="plansAddTaskPane">
            <div class="pl-field">
                <input type="search" id="plansAddSearch" class="pl-input" autocomplete="off" placeholder="{{ __('Search tasks…') }}" aria-label="{{ __('Search tasks…') }}">
            </div>
            <div id="plansAddResults" class="plans-add-results" role="listbox" aria-label="{{ __('Tasks') }}"></div>
            <div id="plansAddError" class="plans-add-state" hidden>
                <span></span>
                <button type="button" class="pl-btn-ghost" data-plans-add-retry style="margin-inline-start:8px;">{{ __('Retry') }}</button>
            </div>
            <div class="plans-add-foot">
                <span class="plans-add-summary" id="plansAddSummary"></span>
                <span class="plans-add-context" id="plansAddContext"></span>
                <button type="button" class="pl-btn-primary plans-add-submit" id="plansAddSubmit" disabled>{{ __('Add') }}</button>
            </div>
        </div>

        <div id="plansAddLogPane" hidden>
            @include('plans.day._logform', ['formId' => 'plans-add-log', 'day' => $addSheetDay, 'start' => '', 'end' => '', 'open' => true, 'bare' => true])
        </div>

        <div id="plansAddPlanPane" hidden>
            <form data-json method="POST" action="{{ route('plans.items.store') }}">
                @csrf
                <input type="hidden" name="week_start" id="plansAddWeekStart" value="{{ \App\Models\WeeklyPlan::weekStartFor($addSheetDay)->toDateString() }}">
                <input type="hidden" name="date" id="plansAddDate" value="{{ $addSheetDay->toDateString() }}">
                <input type="hidden" name="day_zone_id" id="plansAddZone" value="">
                <div class="pl-field"><label>{{ __('Activity') }}</label><input name="title" class="pl-input" maxlength="255" required placeholder="{{ __('Activity title') }}"></div>
                <div class="pl-field"><label>{{ __('Start / End') }}</label>
                    <div style="display:flex;gap:8px;">
                        <input type="time" class="pl-input" name="start_time" id="plansAddStart">
                        <input type="time" class="pl-input" name="end_time" id="plansAddEnd">
                    </div>
                </div>
                <div style="display:flex;gap:8px;justify-content:flex-end;"><button type="button" class="pl-btn-ghost" data-plans-add-close>{{ __('Cancel') }}</button><button type="submit" class="pl-btn-primary">{{ __('Add') }}</button></div>
            </form>
        </div>

        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:8px;">
            <button type="button" class="pl-btn-ghost" data-bundle-pick id="plansAddBundleBtn" data-date="{{ $addSheetDay->toDateString() }}" data-zone-id="" style="flex:1;">📦 {{ __('Study bundle') }}</button>
            <button type="button" class="pl-btn-ghost" data-plans-add-close>{{ __('Close') }}</button>
        </div>
    </div>
</div>
<div id="plansAddToast" hidden><div class="plans-add-toast-in"><span></span><button type="button" hidden></button></div></div>
