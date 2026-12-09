@php
    $kind = $row['kind'] ?? 'plan';
    $state = $row['state'] ?? 'pending';
    $chips = $row['chips'] ?? [];
    $payload = $row['payload'] ?? [];
    $taskId = $payload['task_id'] ?? null;
    $actions = $row['actions'] ?? [];
    $stateIcon = match (true) {
        $state === 'completed' => 'bi-check-lg',
        in_array($state, ['skipped', 'cancelled', 'violated'], true) => 'bi-x-lg',
        in_array($state, ['in_progress', 'partial'], true) => 'bi-play-fill',
        $kind === 'routine' => 'bi-arrow-repeat',
        $kind === 'workout' => 'bi-heart-pulse',
        default => 'bi-circle',
    };
    $openHref = $kind === 'routine'
        ? '#plRoutinesBody'
        : ($taskId ? route('tasks.show', $taskId) : null);
@endphp
<div class="pl-today-row is-{{ $kind }} is-{{ $state }}"
     data-row-key="{{ $row['key'] }}"
     data-row-kind="{{ $kind }}"
     data-actions="{{ implode(',', $actions) }}">
    <span class="pl-today-rail" aria-hidden="true"></span>
    <span class="pl-today-state" aria-hidden="true"><i class="bi {{ $stateIcon }}"></i></span>
    <div class="pl-today-main">
        <div class="pl-today-title-line">
            <span class="pl-today-title">{{ $row['title'] }}</span>
            @if(!empty($row['subtitle']))
                <span class="pl-today-sub">{{ $row['subtitle'] }}</span>
            @endif
        </div>
        @if($chips)
            <div class="pl-today-chips">
                @foreach($chips as $chip)
                    <span class="pl-today-chip is-{{ $chip['tone'] ?? 'muted' }}"
                          @if(!empty($chip['numeric'])) dir="ltr" @endif
                          @if(!empty($chip['color'])) style="--chip-c:{{ $chip['color'] }}" @endif>
                        @if(!empty($chip['icon']))<i class="bi {{ $chip['icon'] }}" aria-hidden="true"></i>@endif
                        {{ $chip['text'] }}
                    </span>
                @endforeach
            </div>
        @endif
    </div>
    @if($openHref)
        <a class="pl-today-open" href="{{ $openHref }}" aria-label="{{ __('Open') }}"><i class="bi bi-arrow-up-right"></i></a>
    @endif
</div>
