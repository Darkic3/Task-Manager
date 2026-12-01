{{-- Single allocated activity card. Used by the week board and re-rendered in JSON responses. --}}
@php
    $displayTitle = $item->task?->title ?? $item->title;
    $isDone = ($item->task?->status ?? null) === 'completed';
@endphp
<div class="pw-item{{ $isDone ? ' is-done' : '' }}"
     draggable="true"
     data-item
     data-id="{{ $item->id }}"
     data-date="{{ $item->date->toDateString() }}"
     data-period="{{ $item->period ?? '' }}"
     data-task-id="{{ $item->task_id ?? '' }}"
     data-title="{{ $item->title ?? '' }}"
     data-expected-minutes="{{ $item->expected_minutes ?? '' }}"
     data-expected-quantity="{{ $item->expected_quantity !== null ? rtrim(rtrim(number_format((float) $item->expected_quantity, 2, '.', ''), '0'), '.') : '' }}"
     data-quantity-unit="{{ $item->quantity_unit ?? '' }}">
    <span class="pw-grip" title="{{ __('Drag to move') }}"><i class="bi bi-grip-vertical"></i></span>
    <div class="pw-item-main">
        <p class="pw-item-title">{{ $displayTitle }}</p>
        <div class="pw-item-meta">
            @if($item->task?->project)
                <span class="pw-chip project"><i class="bi bi-folder"></i> {{ $item->task->project->name }}</span>
            @elseif($item->task_id)
                <span class="pw-chip task"><i class="bi bi-check2-square"></i> {{ __('Task') }}</span>
            @else
                <span class="pw-chip standalone"><i class="bi bi-sticky"></i> {{ __('Personal') }}</span>
            @endif
            @if($item->expected_minutes)
                <span class="pw-chip"><i class="bi bi-stopwatch"></i> {{ app_num($item->expected_minutes) }}{{ __('min') }}</span>
            @endif
            @if($item->expected_quantity !== null)
                <span class="pw-chip"><i class="bi bi-layers"></i> {{ app_num(rtrim(rtrim(number_format((float) $item->expected_quantity, 2, '.', ''), '0'), '.')) }} {{ $item->quantity_unit ?? '' }}</span>
            @endif
            @if($isDone)
                <span class="pw-chip done"><i class="bi bi-check2-circle"></i> {{ __('Done') }}</span>
            @endif
        </div>
    </div>
    <div class="pw-item-actions">
        <button type="button" class="pw-mini-btn" data-action="history" title="{{ __('History') }}" aria-label="{{ __('History') }}"><i class="bi bi-clock-history" aria-hidden="true"></i></button>
        <button type="button" class="pw-mini-btn" data-action="edit" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="bi bi-pencil" aria-hidden="true"></i></button>
        <button type="button" class="pw-mini-btn danger" data-action="delete" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
    </div>
</div>
