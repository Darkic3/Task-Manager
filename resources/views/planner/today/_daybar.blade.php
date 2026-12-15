@php
    $taskId = $payload['task_id'] ?? null;
    $itemId = $payload['plan_item_id'] ?? null;
    $dayPlanActs = [];
    if ($taskId && $kind === 'task') {
        $dayPlanActs[] = ['act' => 'task-postpone', 'mode' => 'clear', 'url' => route('planner.tasks.postpone', $taskId), 'icon' => 'bi-box-arrow-up', 'label' => __('Remove from today')];
        $dayPlanActs[] = ['act' => 'task-fail', 'url' => route('planner.tasks.fail', $taskId), 'icon' => 'bi-x-octagon', 'label' => __('Not done'), 'danger' => true];
        $dayPlanActs[] = ['act' => 'task-postpone', 'mode' => 'tomorrow', 'url' => route('planner.tasks.postpone', $taskId), 'icon' => 'bi-arrow-right', 'label' => __('Tomorrow')];
        $dayPlanActs[] = ['act' => 'task-destroy', 'url' => route('tasks.destroy', $taskId), 'icon' => 'bi-trash3', 'label' => __('Delete task'), 'danger' => true, 'title' => $row['title']];
    } elseif ($itemId && in_array($kind, ['plan', 'bundle', 'standalone'], true)) {
        $dayPlanActs[] = ['act' => 'plan-remove', 'url' => route('plans.items.destroy', $itemId), 'icon' => 'bi-box-arrow-up', 'label' => __('Remove from today')];
        $dayPlanActs[] = ['act' => 'plan-cancel', 'url' => route('plans.items.cancel', $itemId), 'icon' => 'bi-x-octagon', 'label' => __('Not done'), 'danger' => true];
        $dayPlanActs[] = ['act' => 'plan-carry', 'url' => route('plans.items.carry', $itemId), 'icon' => 'bi-arrow-right', 'label' => __('Tomorrow')];
    }
@endphp
@if($dayPlanActs)
    <div class="pl-today-daybar" role="group" aria-label="{{ __('Day plan') }}">
        <span class="pl-today-daybar-label"><i class="bi bi-calendar3" aria-hidden="true"></i>{{ __('Day plan') }}</span>
        @foreach($dayPlanActs as $planAct)
            <button type="button" class="pl-today-daybar-btn {{ !empty($planAct['danger']) ? 'is-danger' : '' }}"
                    data-plt-action="{{ $planAct['act'] }}"
                    data-plt-url="{{ $planAct['url'] }}"
                    @if(!empty($planAct['mode'])) data-plt-mode="{{ $planAct['mode'] }}" @endif
                    @if(!empty($planAct['title'])) data-plt-title="{{ $planAct['title'] }}" @endif
                    title="{{ $planAct['label'] }}">
                <i class="bi {{ $planAct['icon'] }}" aria-hidden="true"></i>{{ $planAct['label'] }}
            </button>
        @endforeach
    </div>
@endif
