@php
$color = $zone['color'] ?? null;
$hex = (is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color)) ? $color : null;
$tint = $hex ? $hex.'14' : 'var(--pl-soft)';
$bar = $hex ?? 'var(--pl-accent)';
$rows = collect($zone['rows'])->sortBy(fn($r) => $r['start'] ?? '99:99')->values();
$cap = $zone['capacity_minutes'];
$pct = ($cap && $cap > 0) ? min(100, (int) round($zone['planned_minutes'] / $cap * 100)) : null;
$isFixed = ($zone['kind'] ?? null) === 'fixed';
$clocked = $rows->filter(fn($r) => !empty($r['start']) && !empty($r['end']))->values();
$overlap = false;
for ($oi = 0; $oi < count($clocked) && !$overlap; $oi++) {
    for ($oj = $oi + 1; $oj < count($clocked); $oj++) {
        if ($clocked[$oi]['start'] < $clocked[$oj]['end'] && $clocked[$oj]['start'] < $clocked[$oi]['end']) { $overlap = true; break; }
    }
}
@endphp
@php
$scope = $scope ?? null;
$tlx = ($scope === 'tlx');
$zoneSectionId = $tlx ? 'tlx-zone-'.$zone['id'] : 'zone-'.$zone['id'];
$zoneBodyId = $tlx ? 'tlx-zone-body-'.$zone['id'] : 'zone-body-'.$zone['id'];
@endphp
<section class="pl-zone" data-zone-drop="{{ $zone['id'] }}" data-date="{{ $day->toDateString() }}" id="{{ $zoneSectionId }}" aria-label="{{ __($zone['name']) }}" style="background:linear-gradient(180deg, {{ $tint }}, var(--pl-surface) 90%);">
    <div class="pl-zone-head" style="border-inline-start:4px solid {{ $bar }};" @if($tlx) role="button" tabindex="0" data-tlx-zone-toggle="{{ $zone['id'] }}" aria-expanded="true" aria-controls="{{ $zoneBodyId }}" title="{{ __('Collapse') }}" @endif>
        <div class="row1">
            <span class="zname">{{ __($zone['name']) }}</span>
            @if($zone['start_time'] && $zone['end_time'])
                <span class="ztime pl-tnum" dir="ltr">{{ app_num($zone['start_time']) }}–{{ app_num($zone['end_time']) }}</span>
            @endif
            @if($isFixed)
                <span class="pl-chip">{{ __('Fixed') }}</span>
            @endif
            <span class="zcap"><span class="pl-tnum">{{ app_num($hm($zone['planned_minutes'])) }}</span> {{ __('of') }} {{ $cap ? app_num($hm($cap)) : '–' }}</span>
            @if($tlx)<span class="tlx-zone-chev" data-tlx-zone-chev aria-hidden="true">▾</span>@endif
        </div>
        @if($pct !== null)
            <div class="pl-zone-bar" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><i style="width:{{ $pct }}%;"></i></div>
        @endif
    </div>
    <div class="pl-zone-body" @if($tlx) id="{{ $zoneBodyId }}" data-tlx-zone-body="{{ $zone['id'] }}" @endif>
        @if($overlap)
            <div class="pl-chip warn" role="note">⚠ {{ __('Two timed activities overlap — consider moving one.') }}</div>
        @endif
        <div data-reorder data-date="{{ $day->toDateString() }}" data-zone="{{ $zone['id'] }}" style="display:flex;flex-direction:column;gap:8px;min-height:8px;">
            @forelse($rows as $row)
                @include('plans.day._card', ['row' => $row, 'day' => $day, 'hm' => $hm, 'compact' => $isFixed, 'scope' => $scope])
            @empty
                <p class="pl-empty">{{ __('Nothing here yet — tap + to plan something small.') }}</p>
            @endforelse
        </div>

        @if($gapsOn)
            @foreach(($zone['gaps'] ?? []) as $gi => $gap)
                <div class="pl-chip" style="align-self:flex-start;">
                    <span class="pl-tnum" dir="ltr">{{ app_num($gap['start']) }}–{{ app_num($gap['end']) }}</span> {{ __('free') }} <span class="pl-tnum">({{ app_num($hm($gap['minutes'])) }})</span>
                    <button type="button" class="pl-tbtn" data-toggle-form="gap-{{ $zone['id'] }}-{{ $gi }}" style="color:var(--pl-accent-ink);padding:6px 4px;">+ {{ __('Log it') }}</button>
                </div>
                @include('plans.day._logform', ['formId' => 'gap-'.$zone['id'].'-'.$gi, 'day' => $day, 'start' => $gap['start'], 'end' => $gap['end'], 'open' => false])
            @endforeach
        @endif

        <div>
            <button type="button" class="pl-add-link" data-toggle-form="bandadd-{{ $zone['id'] }}">+ {{ __('Add') }}</button>
            <div id="bandadd-{{ $zone['id'] }}" class="pl-sheet" hidden>
                <div class="pl-sheet-body">
                    <div style="display:flex;gap:8px;margin-bottom:12px;" role="tablist">
                        <button type="button" class="pl-btn-primary" data-sheet-tab="bandlog-{{ $zone['id'] }}" style="flex:1;">{{ __('Log what I did') }}</button>
                        <button type="button" class="pl-btn-ghost" data-sheet-tab="bandplan-{{ $zone['id'] }}" style="flex:1;">{{ __('Plan') }}</button>
                    </div>
                    @include('plans.day._logform', ['formId' => 'bandlog-'.$zone['id'], 'day' => $day, 'start' => $zone['start_time'], 'end' => $zone['end_time'], 'open' => true, 'bare' => true])
                    <div id="bandplan-{{ $zone['id'] }}" hidden>
                        <form data-json method="POST" action="{{ route('plans.items.store') }}">
                            @csrf
                            <input type="hidden" name="week_start" value="{{ \App\Models\WeeklyPlan::weekStartFor($day)->toDateString() }}">
                            <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                            <input type="hidden" name="day_zone_id" value="{{ $zone['id'] }}">
                            <div class="pl-field"><label>{{ __('Activity') }}</label><input name="title" class="pl-input" maxlength="255" required placeholder="{{ __('Activity title') }}"></div>
                            <div class="pl-field"><label>{{ __('Start / End') }}</label>
                                <div style="display:flex;gap:8px;">
                                    <input type="time" class="pl-input" name="start_time" value="{{ $zone['start_time'] }}">
                                    <input type="time" class="pl-input" name="end_time" value="{{ $zone['end_time'] }}">
                                </div>
                            </div>
                            <div style="display:flex;gap:8px;justify-content:flex-end;"><button type="button" class="pl-btn-ghost" data-close-sheet>{{ __('Cancel') }}</button><button type="submit" class="pl-btn-primary">{{ __('Add') }}</button></div>
                        </form>
                    </div>
                    <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:8px;">
                        <button type="button" class="pl-btn-ghost" data-bundle-pick data-date="{{ $day->toDateString() }}" data-zone-id="{{ $zone['id'] }}" style="flex:1;">📦 {{ __('Study bundle') }}</button>
                        <button type="button" class="pl-btn-ghost" data-close-sheet>{{ __('Close') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
