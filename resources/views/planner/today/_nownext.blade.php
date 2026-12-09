@php
    $now = $nowNext['now'] ?? null;
    $next = $nowNext['next'] ?? null;
    $timer = $nowNext['timer'] ?? null;
    $nowTitle = $now['title'] ?? ($timer['title'] ?? null);
@endphp
<div class="pl-today-nownext" role="status">
    @if($now)
        <span class="pl-today-nn-dot" aria-hidden="true"></span>
        <span class="pl-today-nn-label">{{ __('Now') }}:</span>
        <span class="pl-today-nn-title">{{ $nowTitle }}</span>
        @if(!empty($now['start']) && !empty($now['end']))
            <span class="pl-today-nn-time" dir="ltr">{{ app_num($now['start']) }}–{{ app_num($now['end']) }}</span>
        @endif
    @elseif($next)
        <span class="pl-today-nn-label">{{ __('Next') }}:</span>
        <span class="pl-today-nn-title">{{ $next['title'] ?? '' }}</span>
        @if(!empty($next['start']))
            <span class="pl-today-nn-time" dir="ltr">{{ app_num($next['start']) }}</span>
        @endif
    @else
        <span class="pl-today-nn-label">{{ __('Nothing planned right now.') }}</span>
    @endif
</div>
