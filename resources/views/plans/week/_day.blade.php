{{-- U1: single day column. Rendered by the board and by the ?partial=day
      endpoint (identical markup), so keep every dependency in $day or in
      the shared board payload (workoutSessions/planStats/goalShares/...). --}}
@php
    $cap = (int) ($day['capacity'] ?? 0);
    $plannedMin = (int) ($day['planned'] ?? $day['items']->sum('expected_minutes'));
    $capPct = $cap > 0 ? min(100, (int) round($plannedMin / $cap * 100)) : null;
    $overCap = $cap > 0 && $plannedMin > $cap;
    $isRest = ! empty($day['isRest']);
@endphp
<section class="pw-day{{ $day['isToday'] ? ' is-today' : '' }}{{ $isRest ? ' is-rest' : '' }}{{ $day['isToday'] ? ' m-active' : '' }}" data-day="{{ $day['date']->toDateString() }}" id="pw-day-{{ $day['date']->toDateString() }}">
    <div class="pw-day-head">
        <div>
            <div class="pw-day-name">{{ app()->getLocale() === 'fa' ? \Morilog\Jalali\Jalalian::fromCarbon($day['date'])->format('%A') : $day['date']->format('l') }}</div>
            <div class="pw-day-date">{{ app()->getLocale() === 'fa' ? app_date($day['date']) : $day['date']->format('M j') }}</div>
        </div>
        <span class="pw-day-count" data-day-count>{{ app_num($day['items']->count()) }}</span>
        @if($day['isToday'])<span class="pw-today-dot">{{ __('Today') }}</span>@endif
        @if($isRest)<span class="pw-rest-dot" title="{{ __('Rest day') }}">🌙</span>@endif
        <button type="button" class="pw-day-add" data-day-add data-date="{{ $day['date']->toDateString() }}" title="{{ __('Add to this day') }}" aria-label="{{ __('Add to this day') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>
        <a class="pw-mini-btn" href="{{ route('planner.index', ['view' => 'day', 'date' => $day['date']->toDateString()]) }}" title="{{ __('Day details') }}" aria-label="{{ __('Day details') }}"><i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        <button type="button" class="pw-day-toggle" data-day-toggle aria-expanded="true" aria-label="{{ __('Collapse day') }}"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
    </div>
    @if($capPct !== null)
        <div class="pw-cap" role="img" aria-label="{{ __('Planned vs capacity') }}">
            <div class="pw-cap-bar"><span style="width:{{ $capPct }}%;"></span></div>
            <span class="pw-cap-lbl pl-tnum">{{ app_num($plannedMin) }}/{{ app_num($cap) }}</span>
        </div>
        @if($overCap)
            <div class="pw-cap-over">{{ __('Over capacity') }}</div>
        @endif
    @endif
    <div class="pw-day-body">
        @php
            $mergeHintGroups = $day['items']
                ->filter(fn ($i) => empty($i->is_bundle) && $i->task_id && $i->task?->parent_id
                    && in_array($i->execution_status, [null, \App\Models\PlanItem::EXEC_NOT_STARTED], true)
                    && ($i->decision_status ?? \App\Models\PlanItem::DECISION_PENDING) === \App\Models\PlanItem::DECISION_PENDING
                    && ($i->timeEntries?->isEmpty() ?? true))
                ->groupBy(fn ($i) => (int) $i->task->parent_id)
                ->filter(fn ($g) => $g->count() >= 2);
        @endphp
        @foreach($mergeHintGroups as $mergeGroup)
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:11.5px;font-weight:700;color:#475569;border:1px dashed #cbd5e1;border-radius:8px;padding:6px 10px;margin-bottom:8px;">
                <span>{{ app_num($mergeGroup->count()) }} {{ __('topics') }} · «{{ $mergeGroup->first()->task?->parent?->title ?? '' }}»</span>
                <button type="button" class="pw-add-btn" style="min-height:36px;" data-plans-merge-bundle data-date="{{ $day['date']->toDateString() }}" data-item-ids="{{ $mergeGroup->pluck('id')->implode(',') }}">{{ __('Merge into one bundle') }}</button>
            </div>
        @endforeach
        {{-- Fixed group order: every period band always renders in
             config position (empty ones stay as drop targets),
             so assigning an item never moves a section. --}}
        @foreach($periodOrder as $pkey)
            @php
                $pmeta = $pkey === '__none' ? $periodMeta['__none'] : ($periodMeta[$pkey] ?? $periodMeta['__none']);
                $pitems = $day['items']->filter(fn ($i) => ($i->period ?? '__none') === $pkey)->sortBy(fn ($i) => $i->start_time ? substr((string) $i->start_time, 0, 5) : '99:99')->values();
            @endphp
            <div>
                <p class="pw-group-lbl" style="color:{{ $pmeta['color'] }};">
                    <i class="bi {{ $pmeta['icon'] }}"></i> {{ $pmeta['label'] }}
                </p>
                <div class="pw-drop" data-date="{{ $day['date']->toDateString() }}" data-period="{{ $pkey === '__none' ? '' : $pkey }}">
                    @foreach($pitems as $item)
                        @include('plans.week._item', ['item' => $item])
                    @endforeach
                </div>
            </div>
        @endforeach
        @if(($mode ?? 'planning') === 'review' && ! empty($day['unplanned']))
            <div>
                <p class="pw-group-lbl pw-unplanned-lbl"><i class="bi bi-plus-circle-dotted"></i> {{ __('Logged outside the plan') }}</p>
                <div class="pw-unplanned-list">
                    @foreach($day['unplanned'] as $row)
                        <div class="pw-unplanned-row" title="{{ $row['title'] ?? '' }}">
                            <span class="pw-unplanned-title">{{ $row['title'] ?? '' }}</span>
                            <span class="pw-unplanned-mins pl-tnum">{{ app_num($row['actual_minutes'] ?? 0) }}{{ __('min') }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
    <div class="pw-day-foot">
        <form class="pw-quickadd" data-quickadd data-date="{{ $day['date']->toDateString() }}" style="display:flex;gap:6px;width:100%;">
            <input type="search" class="cu-input pw-quickadd-input" name="title" maxlength="255" autocomplete="off"
                   placeholder="{{ __('Quick add…') }}" aria-label="{{ __('Quick add to this day') }}" style="flex:1;min-width:0;">
            <input type="hidden" name="task_id" value="">
            <button type="submit" class="pw-add-btn" style="flex:0 0 auto;min-width:44px;" aria-label="{{ __('Add') }}"><i class="bi bi-plus-lg"></i></button>
            <button type="button" class="pw-add-btn pw-quickadd-details" style="flex:0 0 auto;" title="{{ __('Details') }}">{{ __('Details') }}</button>
        </form>
        <div class="pw-quickadd-results" hidden></div>
        <div style="display:flex;gap:6px;margin-top:6px;">
            <button type="button" class="pw-add-btn" data-add="task" data-plans-add data-date="{{ $day['date']->toDateString() }}">
                <i class="bi bi-check2-square"></i> {{ __('Task') }}
            </button>
            <button type="button" class="pw-add-btn" data-add="personal" data-date="{{ $day['date']->toDateString() }}">
                <i class="bi bi-plus-lg"></i> {{ __('Personal') }}
            </button>
        </div>
    </div>
</section>
