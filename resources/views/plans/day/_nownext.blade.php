{{-- P3: Now/Next card. Props: $nowNext (NowNextService::forDay), $day. --}}
@php
$now = $nowNext['now'] ?? null;
$next = $nowNext['next'] ?? null;
$zone = $nowNext['zone'] ?? null;
$timer = $nowNext['timer'] ?? null;
$inProgress = $now && in_array($now['state'] ?? null, ['in_progress', 'partial'], true);
$nowIsWorkout = $now && ! empty($now['ids']['workout_day_id']);
$nowPlanId = $now['plan_item_id'] ?? null;
$nowTitle = $now['title'] ?? ($timer['title'] ?? null);
@endphp
<section id="tlxNowNext" class="tlx-nownext" aria-label="{{ __('Now and next') }}">
    <div class="tlx-nn-top">
        <span class="tlx-nn-badge">● {{ __('Now') }}</span>
        @if($zone && ($zone['name'] ?? null))
            <span class="tlx-nn-zone">{{ $zone['name'] }} · {{ __(':n min left', ['n' => app_num($zone['remaining_minutes'] ?? 0)]) }}</span>
            @if(($zone['free_minutes'] ?? 0) > 0)
                <span class="tlx-nn-free">{{ __(':n min free', ['n' => app_num($zone['free_minutes'])]) }}</span>
            @endif
        @endif
    </div>

    @if($now)
        <div class="tlx-nn-row" data-tlx-now>
            <div class="tlx-nn-main">
                <p class="tlx-nn-title">{{ $nowTitle }}</p>
                @if($timer && ($timer['status'] ?? null) === 'running')
                    <p class="tlx-nn-meta tlx-tnum" dir="ltr" data-tlx-elapsed="{{ (int) ($timer['elapsed'] ?? 0) }}">{{ gmdate('H:i:s', (int) ($timer['elapsed'] ?? 0)) }}</p>
                @elseif(! empty($now['start']) && ! empty($now['end']))
                    <p class="tlx-nn-meta tlx-tnum" dir="ltr">{{ app_num($now['start']) }}–{{ app_num($now['end']) }}</p>
                @endif
            </div>
            <div class="tlx-nn-actions">
                @if($nowIsWorkout)
                    @php
                        $wsid = $now['ids']['session_id'] ?? null;
                        $wHref = $wsid && ($now['state'] ?? null) === 'in_progress'
                            ? route('workouts.sessions.show', $wsid)
                            : (! empty($now['ids']['workout_day_id']) ? route('workouts.days.show', $now['ids']['workout_day_id']) : null);
                    @endphp
                    @if($wHref)
                        <a class="tlx-btn-primary" href="{{ $wHref }}">{{ ($now['state'] ?? null) === 'in_progress' ? __('Continue') : __('Start') }}</a>
                    @endif
                @elseif($nowPlanId)
                    @if($inProgress)
                        <button type="button" class="tlx-btn-primary" data-tlx-now-done data-url="{{ route('plans.items.execution', $nowPlanId) }}">✓ {{ __('End') }}</button>
                    @else
                        <button type="button" class="tlx-btn-primary" data-tlx-now-start data-url="{{ route('plans.items.timer', $nowPlanId) }}">▶ {{ __('Start') }}</button>
                    @endif
                @elseif($timer)
                    <button type="button" class="tlx-btn-primary" data-tlx-timer-stop data-url="{{ route('time.stop', $timer['id']) }}">✓ {{ __('End') }}</button>
                @endif
                @if($nowPlanId)
                    <details class="tlx-menu">
                        <summary aria-label="{{ __('More actions') }}">⋯</summary>
                        <div class="tlx-menu-list">
                            <button type="button" data-tlx-now-log data-url="{{ route('plans.items.execution', $nowPlanId) }}">✎ {{ __('Edit time/quantity') }}</button>
                            <button type="button" data-tlx-now-carry data-url="{{ route('plans.items.carry', $nowPlanId) }}">{{ __('Tomorrow') }}</button>
                            <button type="button" data-tlx-goto-card data-item="{{ $nowPlanId }}">{{ __('Details') }}</button>
                        </div>
                    </details>
                @endif
            </div>
        </div>
    @endif

    @if($next)
        <div class="tlx-nn-row is-next" data-tlx-next>
            <div class="tlx-nn-main">
                <p class="tlx-nn-next-label">{{ __('Next') }}</p>
                <p class="tlx-nn-title">{{ $next['title'] }}</p>
                @if(! empty($next['start']))
                    <p class="tlx-nn-meta tlx-tnum" dir="ltr">{{ app_num($next['start']) }}</p>
                @endif
            </div>
            @if(! empty($next['plan_item_id']) && empty($next['ids']['workout_day_id']))
                <button type="button" class="tlx-btn-ghost" data-tlx-next-start data-url="{{ route('plans.items.timer', $next['plan_item_id']) }}">▶</button>
            @endif
        </div>
    @endif

    @if(! $now && ! $next)
        <div class="tlx-nn-empty" data-tlx-empty>
            <p>{{ __('Nothing planned right now.') }}</p>
            <div>
                <button type="button" class="tlx-btn-primary" data-tlx-empty-plan>+ {{ __('Plan') }}</button>
                <button type="button" class="tlx-btn-ghost" data-tlx-empty-log>+ {{ __('Log what I did') }}</button>
            </div>
        </div>
    @endif
</section>
