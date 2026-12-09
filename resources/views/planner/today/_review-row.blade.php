@php
    $rowDate = $date ?? today()->toDateString();
@endphp
<div class="pl-today-review-row"
     data-review-row
     data-kind="{{ $row['kind'] }}"
     data-id="{{ $row['id'] }}"
     data-session-id="{{ $row['session_id'] ?? '' }}">
    <div class="pl-today-review-main">
        <p class="pl-today-review-title">{{ $row['title'] }}</p>
        @if(!empty($row['subtitle']))
            <span class="pl-today-review-sub">{{ $row['subtitle'] }}</span>
        @endif
    </div>
    <select class="pl-today-review-action" data-review-action aria-label="{{ $row['title'] }}">
        @foreach(($row['options'] ?? []) as $option)
            <option value="{{ $option }}">{{ $optionLabels[$option] ?? $option }}</option>
        @endforeach
    </select>
    <input type="date" class="pl-today-review-date" data-review-date hidden value="{{ $rowDate }}" aria-label="{{ __('Date') }}">
</div>
