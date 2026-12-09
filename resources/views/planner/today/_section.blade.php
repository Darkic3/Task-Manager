@include('planner.today._styles')
<section id="plTodayHost" class="pl-today-host"
         data-url="{{ route('planner.today.fragment', ['date' => $date->toDateString()]) }}"
         data-date="{{ $date->toDateString() }}"
         data-i-loading="{{ __('Loading today plan…') }}"
         data-i-error="{{ __('Could not load today plan.') }}"
         data-i-retry="{{ __('Retry') }}"
         data-i-now="{{ __('Now') }}"
         aria-label="{{ __('Today') }}">
    <div class="pl-today-shell">
        <div class="pl-today-head">
            <i class="bi bi-sun" aria-hidden="true"></i>
            <span class="pl-today-head-title">{{ __('Today') }}</span>
            <span class="pl-today-head-sub">{{ __('Timeline') }}</span>
            <span class="pl-today-count" id="plTodayCount" aria-live="polite"></span>
            <button type="button" class="pl-today-add" data-plans-add data-date="{{ $date->toDateString() }}"
                    aria-label="+ {{ __('Add') }}" title="+ {{ __('Add') }}">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
            </button>
        </div>
        <div id="plTodayBody" class="pl-today-body" aria-live="polite">
            <div class="pl-today-skel">{{ __('Loading today plan…') }}</div>
        </div>
    </div>
</section>
