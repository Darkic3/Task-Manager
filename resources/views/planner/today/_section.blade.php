@include('planner.today._styles')
<section id="plTodayHost" class="pl-today-host"
         data-url="{{ route('planner.today.fragment', ['date' => $date->toDateString()]) }}"
         data-nownext-url="{{ route('planner.today.nownext', ['date' => $date->toDateString()]) }}"
         data-row-url="{{ route('planner.today.row', ['date' => $date->toDateString()]) }}"
         data-vue="{{ request()->query('vue') === '0' ? '0' : '1' }}"
         data-add-url="{{ route('plans.add') }}"
         data-reorder-url="{{ route('plans.items.reorder') }}"
         data-move-url-template="{{ route('plans.items.move', ['item' => '__ID__']) }}"
         data-review-url="{{ route('planner.today.review', ['date' => $date->toDateString()]) }}"
         data-review-apply-url="{{ route('planner.today.review.apply') }}"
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
            <button type="button" class="pl-today-routines-toggle" id="plTodayRoutinesToggle"
                    data-plt-routines-toggle aria-pressed="true"
                    title="{{ __('Hide routines') }}"
                    data-label-show="{{ __('Show routines') }}"
                    data-label-hide="{{ __('Hide routines') }}">
                <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                <span class="pl-today-routines-toggle-text">{{ __('Routines') }}</span>
                <span class="pl-today-routines-toggle-switch" aria-hidden="true"><span class="pl-today-routines-toggle-knob"></span></span>
            </button>
            <button type="button" class="pl-today-add" data-plt-open-review
                    aria-label="{{ __('Day review') }}" title="{{ __('Day review') }}">
                <i class="bi bi-moon-stars" aria-hidden="true"></i>
            </button>
            <button type="button" class="pl-today-add" data-pltoday-add="existing"
                    data-date="{{ $date->toDateString() }}"
                    aria-label="+ {{ __('Add') }}" title="+ {{ __('Add') }}">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
            </button>
        </div>
        <div id="plTodayBody" class="pl-today-body" aria-live="polite">
            <div class="pl-today-skelboard" role="status">
                <span class="pl-today-sr">{{ __('Loading today plan…') }}</span>
                <div class="pl-skel-chips" aria-hidden="true"><i style="width:82px"></i><i style="width:58px"></i><i style="width:78px"></i><i class="is-pct" style="width:46px"></i></div>
                <div class="pl-skel-zone" aria-hidden="true">
                    <div class="pl-skel-head"><i class="is-dot"></i><i class="is-name" style="width:96px"></i><i class="is-time" style="width:62px"></i><i class="is-meter"></i></div>
                    <div class="pl-skel-row"><i class="is-tick"></i><i class="is-line" style="width:62%"></i></div>
                    <div class="pl-skel-row"><i class="is-tick"></i><i class="is-line" style="width:44%"></i></div>
                    <div class="pl-skel-row"><i class="is-tick"></i><i class="is-line" style="width:54%"></i></div>
                </div>
                <div class="pl-skel-zone" aria-hidden="true">
                    <div class="pl-skel-head"><i class="is-dot"></i><i class="is-name" style="width:74px"></i><i class="is-time" style="width:62px"></i><i class="is-meter"></i></div>
                    <div class="pl-skel-row"><i class="is-tick"></i><i class="is-line" style="width:70%"></i></div>
                    <div class="pl-skel-row"><i class="is-tick"></i><i class="is-line" style="width:38%"></i></div>
                </div>
            </div>
        </div>
    </div>

    @php
        $plTodayI18n = [
            'generic' => __('Something went wrong. Please try again.'),
            'whyNotDone' => __('Why not done?'),
            'newTitle' => __('New title'),
            'estimatedHours' => __('Estimated hours'),
            'pagesRead' => __('Pages read?'),
            'timerStarted' => __('Timer started'),
            'timerError' => __('Could not start the timer'),
            'studySaved' => __('Study session saved ✓'),
            'reviewSaved' => __('Day review saved'),
            'loading' => __('Loading…'),
            'noTopics' => __('No other topics in this section.'),
            'boxSaved' => __('Box saved'),
            'deleteTask' => __('Delete this task? This cannot be undone.'),
            'goToNow' => __('Go to now'),
            'simpleView' => __('Simple view'),
        ];
    @endphp
    <script type="application/json" id="plTodayI18n">{!! json_encode($plTodayI18n, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

    <div id="plTodayToast" class="pl-today-toast" hidden role="status">
        <div class="pl-today-toast-in">
            <span data-plt-toast-text></span>
            <button type="button" data-plt-toast-edit hidden>{{ __('Edit') }}</button>
            <button type="button" data-plt-toast-close aria-label="{{ __('Dismiss') }}">✕</button>
        </div>
    </div>

    <div id="plTodayEntryEdit" class="pl-today-entry-edit" hidden>
        <form data-plt-entry-edit data-url-template="{{ route('time.entries.duration', ['entry' => '__ID__']) }}">
            <label>{{ __('Duration (minutes)') }}<input type="number" name="minutes" min="1" max="1440" inputmode="numeric"></label>
            <label>{{ __('Quantity') }}<input type="number" name="quantity" step="0.1" min="0" inputmode="decimal"></label>
            <div class="pl-today-entry-foot">
                <button type="button" data-plt-entry-cancel>{{ __('Cancel') }}</button>
                <button type="submit">{{ __('Save') }}</button>
            </div>
        </form>
    </div>

    <div id="plTodayReview" class="pl-today-review" hidden></div>

    <div id="plTodayModalBackdrop" class="pl-today-modal-backdrop" hidden></div>

    @include('plans.bundles._finish-modal')

    <div id="plTodayCloseBar" class="pl-today-closebar" hidden>
        <span>{{ __('Day is almost over — close it?') }}</span>
        <button type="button" data-plt-open-review>{{ __('Review') }}</button>
        <button type="button" data-plt-close-bar aria-label="{{ __('Dismiss') }}">✕</button>
    </div>

    @include('planner.today._add-modal', ['date' => $date])
    @include('plans._add-sheet', ['addSheetDay' => $date])
    @include('plans.bundles._picker-modal')

    @if(request()->query('vue') !== '0')
        <script src="{{ asset('assets/vendor/vue/vue.global.prod.js') }}?v=3.4.38"></script>
        <script src="{{ asset('assets/js/planner-today-vue.js') }}?v={{ filemtime(public_path('assets/js/planner-today-vue.js')) }}" defer></script>
    @endif
</section>
