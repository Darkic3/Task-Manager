@php $decisionQueue = $decisionQueue ?? ['total' => 0]; @endphp
@if((int) ($decisionQueue['total'] ?? 0) > 0)
    <div class="pl-today-queue">
        <div class="pl-today-queue-head">
            <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
            <span class="pl-today-queue-title">{{ __('Needs a decision') }}</span>
            @if(!empty($decisionQueue['overdue_tasks']))
                <span class="pl-today-queue-chip">{{ __('Overdue') }} {{ app_num($decisionQueue['overdue_tasks']) }}</span>
            @endif
            @if(!empty($decisionQueue['unresolved_items']))
                <span class="pl-today-queue-chip">{{ __('Unresolved') }} {{ app_num($decisionQueue['unresolved_items']) }}</span>
            @endif
        </div>
        <div class="pl-today-queue-body">
            <button type="button" data-plt-open-review>{{ __('Review') }}</button>
        </div>
    </div>
@endif
