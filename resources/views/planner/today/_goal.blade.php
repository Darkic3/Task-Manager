@php
    $gc = $goalData['card'] ?? null;
    $goal = $gc['goal'] ?? null;
    $levels = $gc['levels']['minutes'] ?? null;
    $actual = (float) ($gc['metrics']['minutes'] ?? 0);
    $todayMinutes = (float) ($gc['today']['minutes'] ?? 0);
    $fmt = fn ($v) => $v === null ? '–' : rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    $rest = !empty($goalData['rest']['is_rest']);
    $target = (float) ($levels['target'] ?? 0);
    $goalPct = $target > 0 ? min(100, (int) round($todayMinutes / $target * 100)) : 0;
@endphp
<details class="pl-today-goal">
    <summary>
        <span class="pl-today-goal-ico" aria-hidden="true">🎯</span>
        @if($goal)
            <span class="pl-today-goal-title">{{ data_get($goal, 'title') }}</span>
            @if($rest)<span class="pl-today-rest" style="margin:0;">🌙 {{ __('Rest day') }}</span>@endif
            <span class="pl-today-goal-today">{{ __('Today') }}: <b dir="ltr">{{ app_num((int) $todayMinutes) }}</b> {{ __('min') }}</span>
        @else
            <span class="pl-today-goal-title">{{ __('No active goal yet.') }}</span>
        @endif
        <i class="bi bi-chevron-down pl-today-goal-chev" aria-hidden="true"></i>
    </summary>
    <div class="pl-today-goal-body">
    @if($goal)
        <div class="pl-today-goal-bar" role="progressbar" aria-valuenow="{{ $goalPct }}" aria-valuemin="0" aria-valuemax="100"
             aria-label="{{ __('Goal progress') }}"><i style="width:{{ $goalPct }}%"></i></div>
        <div class="pl-today-goal-foot">
            <span class="pl-today-goal-today">{{ __('Today') }}: <b dir="ltr">{{ app_num((int) $todayMinutes) }}</b> {{ __('min') }}</span>
            @if($levels)
                <span class="pl-today-goal-metrics" dir="ltr">{{ app_num($fmt($actual)) }} / {{ app_num($fmt($levels['floor'] ?? null)) }} · {{ app_num($fmt($levels['target'] ?? null)) }} · {{ app_num($fmt($levels['stretch'] ?? null)) }} {{ __('min') }}</span>
            @else
                <span class="pl-today-goal-metrics" dir="ltr">{{ app_num($fmt($actual)) }} {{ __('min') }}</span>
            @endif
            <a class="pl-today-goal-link" href="{{ route('goals.edit') }}">{{ __('Goal settings') }}</a>
        </div>
    @else
        <a class="pl-today-goal-link" href="{{ route('goals.setup') }}">{{ __('Set up your goal') }}</a>
    @endif
    </div>
</details>
