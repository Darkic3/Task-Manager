@php
    $hasRows = !empty($unzoned) || !empty($routines)
        || collect($zones ?? [])->sum(fn ($zone) => (int) ($zone['item_count'] ?? 0)) > 0;
@endphp
@if($hasRows)
    <div class="pl-today-legend" role="note">
        <span class="pl-today-legend-item is-task"><i aria-hidden="true"></i>{{ __('Task') }}</span>
        <span class="pl-today-legend-item is-bundle"><i aria-hidden="true"></i>📦 {{ __('Bundle') }}</span>
        <span class="pl-today-legend-item is-workout"><i aria-hidden="true"></i>{{ __('Workout') }}</span>
        <span class="pl-today-legend-item is-routine"><i aria-hidden="true"></i>{{ __('Routine') }}</span>
        <span class="pl-today-legend-time">{{ __('Each item shows its clock next to the time line.') }}</span>
    </div>
@endif
