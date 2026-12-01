@php
$color = $zone['color'] ?? null;
$tint = (is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color)) ? $color.'14' : '#f1f5f9';
$border = (is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color)) ? $color.'55' : '#e2e8f0';
$rows = collect($zone['rows'])->sortBy(fn($r) => $r['start'] ?? '99:99')->values();
$cap = $zone['capacity_minutes'];
$pct = ($cap && $cap > 0) ? min(100, (int) round($zone['planned_minutes'] / $cap * 100)) : null;
$isFixed = ($zone['kind'] ?? null) === 'fixed';
@endphp
<section id="zone-{{ $zone['id'] }}" data-zone-drop="{{ $zone['id'] }}" data-date="{{ $day->toDateString() }}" style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;margin-bottom:12px;overflow:hidden;">
    <div style="background:{{ $tint }};border-bottom:1px solid {{ $border }};padding:10px 14px;{{ $isFixed ? 'padding-top:8px;padding-bottom:8px;' : '' }}">
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
            <strong style="font-size:13.5px;color:#0f172a;">{{ $zone['name'] }}</strong>
            @if($zone['start_time'] && $zone['end_time'])
                <span style="font-size:11.5px;color:#64748b;font-weight:700;">{{ $zone['start_time'] }}–{{ $zone['end_time'] }}</span>
            @endif
            @if($isFixed)
                <span style="font-size:10px;font-weight:800;color:#64748b;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:1px 8px;">{{ __('Fixed') }}</span>
            @endif
            <span style="margin-inline-start:auto;font-size:11.5px;color:#475569;font-weight:600;">
                {{ $hm($zone['planned_minutes']) }} {{ __('planned of') }} {{ $cap ? $hm($cap) : '–' }} {{ __('capacity') }}
            </span>
        </div>
        @if($pct !== null)
            <div style="height:4px;background:rgba(15,23,42,.08);border-radius:4px;margin-top:8px;overflow:hidden;">
                <div style="height:100%;width:{{ $pct }}%;background:{{ $border }};border-radius:4px;"></div>
            </div>
        @endif
    </div>
    <div style="padding:10px;display:flex;flex-direction:column;gap:8px;{{ $isFixed ? 'padding-top:8px;padding-bottom:8px;gap:6px;' : '' }}">
        @php
        $clocked = collect($zone['rows'])->filter(fn($r) => !empty($r['start']) && !empty($r['end']))->values();
        $overlap = false;
        for ($oi = 0; $oi < count($clocked) && !$overlap; $oi++) {
            for ($oj = $oi + 1; $oj < count($clocked); $oj++) {
                if ($clocked[$oi]['start'] < $clocked[$oj]['end'] && $clocked[$oj]['start'] < $clocked[$oi]['end']) { $overlap = true; break; }
            }
        }
        @endphp
        @if($overlap)
            <div style="font-size:11.5px;color:#92400e;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:6px 10px;">{{ __('Two timed activities overlap — consider moving one.') }}</div>
        @endif
        <div data-reorder data-date="{{ $day->toDateString() }}" data-zone="{{ $zone['id'] }}" style="display:flex;flex-direction:column;gap:8px;min-height:8px;">
        @foreach($rows as $row)
            @include('plans.day._card', ['row' => $row, 'day' => $day, 'hm' => $hm, 'compact' => $isFixed])
        @endforeach
        </div>

        @if($gapsOn)
            @foreach(($zone['gaps'] ?? []) as $gi => $gap)
                <div style="border:1px dashed #cbd5e1;border-radius:10px;padding:8px 12px;font-size:12px;color:#94a3b8;display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <i class="bi bi-hourglass-split"></i>
                    {{ __(':range free (:mins)', ['range' => $gap['start'].'–'.$gap['end'], 'mins' => $hm($gap['minutes'])]) }}
                    <button type="button" data-toggle-form="gap-{{ $zone['id'] }}-{{ $gi }}" style="margin-inline-start:auto;border:1px solid #e2e8f0;background:#fff;border-radius:8px;padding:5px 12px;font-size:12px;font-weight:700;color:#059669;cursor:pointer;">+ {{ __('Log it') }}</button>
                </div>
                @include('plans.day._logform', ['formId' => 'gap-'.$zone['id'].'-'.$gi, 'day' => $day, 'start' => $gap['start'], 'end' => $gap['end'], 'open' => false])
            @endforeach
        @endif

        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" data-toggle-form="bandlog-{{ $zone['id'] }}" style="flex:1;border:1px dashed #94d3b8;background:#f0fdf4;border-radius:10px;padding:8px;font-size:12.5px;font-weight:700;color:#047857;cursor:pointer;">+ {{ __('Log what I did') }}</button>
            <button type="button" data-toggle-form="bandplan-{{ $zone['id'] }}" style="flex:1;border:1px dashed #cbd5e1;background:#fff;border-radius:10px;padding:8px;font-size:12.5px;font-weight:700;color:#475569;cursor:pointer;">+ {{ __('Plan') }}</button>
        </div>
        @include('plans.day._logform', ['formId' => 'bandlog-'.$zone['id'], 'day' => $day, 'start' => $zone['start_time'], 'end' => $zone['end_time'], 'open' => false])
        <div id="bandplan-{{ $zone['id'] }}" hidden style="border:1px solid #e2e8f0;border-radius:10px;padding:12px;background:#f8fafc;">
            <form data-json method="POST" action="{{ route('plans.items.store') }}">
                @csrf
                <input type="hidden" name="week_start" value="{{ \App\Models\WeeklyPlan::weekStartFor($day)->toDateString() }}">
                <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                <input type="hidden" name="day_zone_id" value="{{ $zone['id'] }}">
                <div style="margin-bottom:8px;"><input name="title" maxlength="255" required placeholder="{{ __('Activity title') }}" style="width:100%;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;"></div>
                <div style="display:flex;gap:8px;">
                    <input type="time" name="start_time" value="{{ $zone['start_time'] }}" style="flex:1;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;">
                    <input type="time" name="end_time" value="{{ $zone['end_time'] }}" style="flex:1;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;">
                    <button type="submit" style="background:#059669;border:none;color:#fff;border-radius:8px;padding:8px 16px;font-size:13px;font-weight:700;cursor:pointer;">{{ __('Add') }}</button>
                </div>
            </form>
        </div>
    </div>
</section>
