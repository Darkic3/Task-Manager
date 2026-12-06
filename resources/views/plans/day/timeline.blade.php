{{-- @deprecated P4: standalone timeline retired — /plans/day/* redirects to
      /planner?view=day. Kept for reference; rows still render via the tlx fragment. --}}
@extends('layouts.app')

@section('title', __('Daily Timeline'))

@include('plans._ui')

@section('content')
<div class="pl-wrap"><div class="pl-inner">
@php
$hm = fn($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);
$s = $timeline['summary'];
$tlPlanned = max(0, (int) ($s['planned_minutes'] ?? 0));
$tlDone = max(0, (int) ($s['done_minutes'] ?? 0));
$tlUnplanned = max(0, (int) ($s['unplanned_minutes'] ?? 0));
$tlPct = $tlPlanned > 0 ? min(100, (int) round($tlDone / $tlPlanned * 100)) : ($tlDone > 0 ? 100 : 0);
// Center nav button always shows where you are: today / yesterday / tomorrow, else full date + weekday.
$tlCenterLabel = $isToday ? __('Today') : ($day->isYesterday() ? __('Yesterday') : ($day->isTomorrow() ? __('Tomorrow') : $dayLabel));
@endphp

    {{-- ── Day hero: date + progress + navigation ── --}}
    <section class="tl-hero" aria-label="{{ __('Daily Timeline') }}">
        <div class="tl-hero-top">
            <span class="tl-hero-ico" aria-hidden="true">📅</span>
            <div class="tl-hero-txt">
                <p class="tl-hero-eyebrow">{{ $isToday ? __('Today') : __('Daily Timeline') }}</p>
                <h1 class="tl-hero-title">{{ $dayLabel }}</h1>
                <p class="tl-hero-sub">{{ __('Planned') }} <b class="pl-tnum" dir="ltr">{{ app_num($hm($tlPlanned)) }}</b> · {{ __('Done') }} <b class="pl-tnum" dir="ltr">{{ app_num($hm($tlDone)) }}</b> · {{ __('Unplanned') }} <b class="pl-tnum" dir="ltr">{{ app_num($hm($tlUnplanned)) }}</b></p>
                <p class="tl-hero-jalali pl-tnum">{{ app_date($day) }}</p>
            </div>
            @if($isToday)
                <span class="tl-today-badge">{{ __('Today') }}</span>
            @endif
        </div>
        <div class="tl-progress" role="progressbar" aria-valuenow="{{ $tlPct }}" aria-valuemin="0" aria-valuemax="100" title="{{ $tlPct }}%">
            <i style="width:{{ $tlPct }}%;"></i>
        </div>
        <div class="tl-hero-nav">
            <span class="tl-nav-group">
                <a class="tl-nav-btn" href="{{ route('plans.day.index', ['date' => $prevDay->toDateString()] + ($gapsOn ? [] : ['gaps' => 0])) }}" aria-label="{{ __('Previous day') }}">‹ <span>{{ __('Previous day') }}</span></a>
                @if($isToday)
                    <span class="tl-nav-btn solid" aria-current="date">● <span>{{ $tlCenterLabel }}</span></span>
                @else
                    <a class="tl-nav-btn solid" href="{{ route('plans.day.index') }}" title="{{ __('Go to Today') }}" aria-label="{{ $tlCenterLabel }} · {{ __('Go to Today') }}">● <span>{{ $tlCenterLabel }}</span></a>
                @endif
                <a class="tl-nav-btn" href="{{ route('plans.day.index', ['date' => $nextDay->toDateString()] + ($gapsOn ? [] : ['gaps' => 0])) }}" aria-label="{{ __('Next day') }}"><span>{{ __('Next day') }}</span> ›</a>
            </span>
            <details class="pl-menu">
                <summary class="tl-nav-btn" aria-label="{{ __('More options') }}"><span aria-hidden="true">⋯</span></summary>
                <div class="pl-menu-list">
                    <a href="{{ route('plans.zones.index', ['date' => $day->toDateString()]) }}" style="display:flex;align-items:center;gap:9px;padding:11px 10px;font-size:13px;font-weight:700;color:var(--pl-ink);text-decoration:none;border-radius:8px;">{{ __('Day zones') }}</a>
                    <a href="{{ route('plans.week.index', ['weekStart' => $weekStart->toDateString()]) }}" style="display:flex;align-items:center;gap:9px;padding:11px 10px;font-size:13px;font-weight:700;color:var(--pl-ink);text-decoration:none;border-radius:8px;">{{ __('Weekly Planning') }}</a>
                    <a href="{{ route('plans.day.index', ['date' => $day->toDateString(), 'legacy' => 1]) }}" style="display:flex;align-items:center;gap:9px;padding:11px 10px;font-size:13px;font-weight:700;color:var(--pl-ink);text-decoration:none;border-radius:8px;">{{ __('Legacy view') }}</a>
                    <label style="display:flex;align-items:center;gap:9px;padding:11px 10px;font-size:13px;font-weight:700;color:var(--pl-ink);cursor:pointer;"><input type="checkbox" data-gaps-toggle @checked($gapsOn)> {{ __('Show gaps') }}</label>
                    <label style="display:flex;align-items:center;gap:9px;padding:11px 10px;font-size:13px;font-weight:700;color:var(--pl-ink);cursor:pointer;">{{ __('Date') }} <span class="pl-tnum" style="color:var(--pl-faint);font-size:12px;">{{ app_date($day) }}</span> <input type="date" value="{{ $day->toDateString() }}" data-day-picker dir="ltr" style="flex:1;border:1px solid var(--pl-border);border-radius:8px;padding:8px;font-size:13px;min-width:0;"></label>
                </div>
            </details>
        </div>
    </section>

    @if($pendingPastCount > 0)
        <div class="tl-notice warn" role="alert">
            <span class="tl-notice-ico" aria-hidden="true">⚠</span>
            <span>{{ __(':count unfinished activities from earlier days still need a decision.', ['count' => app_num($pendingPastCount)]) }}</span>
            <a class="tl-notice-btn" href="{{ route('plans.needs.index') }}">{{ __('Review now') }}</a>
        </div>
    @endif

    @include('plans._goal_card', ['goalCard' => $goalCard ?? null, 'compact' => true])
    @include('goals._today', ['todayData' => ($goalCard['today'] ?? []), 'weekCard' => ($goalCard ?? null), 'dayTargets' => ($goalDayTargets ?? collect()), 'dayProjects' => ($goalDayProjects ?? collect())])
    @if(! empty($goalRest) && ($goalRest['is_rest'] ?? false))
        <div class="tl-notice rest" data-goal-rest>
            <span class="tl-notice-ico" aria-hidden="true">🌙</span>
            <span>{{ __('Rest day') }} — {{ __('study still counts in the total') }}</span>
            <form method="POST" action="{{ route('goals.weeks.rest.toggle', $goalRest['week_start']) }}">
                @csrf
                <input type="hidden" name="date" value="{{ $goalRest['date'] }}">
                <button type="submit" class="tl-notice-btn">
                    {{ $goalRest['is_rest'] ? __('Unmark') : __('Mark rest') }}
                </button>
            </form>
        </div>
    @endif

    @forelse($timeline['zones'] as $zone)
        @include('plans.day._zone', ['zone' => $zone, 'day' => $day, 'gapsOn' => $gapsOn, 'hm' => $hm])
    @empty
        <div class="tl-empty">
            <span class="tl-empty-ico" aria-hidden="true">🗓️</span>
            <p class="tl-empty-title">{{ __('No zones yet — set up your day zones first.') }}</p>
            <p class="tl-empty-sub">{{ __('Fixed daily time buckets. The old period label is kept as read-only fallback.') }}</p>
            <a class="pl-btn-primary" style="text-decoration:none;" href="{{ route('plans.zones.index') }}">{{ __('Set up zones') }}</a>
        </div>
    @endforelse

    @if(count($timeline['unzoned']))
        <section class="pl-zone" id="zone-none" data-zone-drop="" data-date="{{ $day->toDateString() }}" aria-label="{{ __('No zone') }}" style="border-style:dashed;border-color:var(--pl-violet-border);">
            <div class="pl-zone-head"><div class="row1"><span class="zname" style="color:var(--pl-violet);">{{ __('No zone') }}</span></div></div>
            <div class="pl-zone-body">
                <div data-reorder data-date="{{ $day->toDateString() }}" data-zone="" style="display:flex;flex-direction:column;gap:8px;min-height:8px;">
                    @foreach(collect($timeline['unzoned'])->sortBy(fn($r) => $r['start'] ?? '99:99')->values() as $row)
                        @include('plans.day._card', ['row' => $row, 'day' => $day, 'hm' => $hm])
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if(($upcoming ?? collect())->count())
        <details class="pl-zone">
            <summary style="padding:12px 14px;font-size:13px;font-weight:800;color:var(--pl-ink);cursor:pointer;list-style:none;">{{ __('Coming up') }} · {{ app_num($upcoming->count()) }}</summary>
            <div style="padding:0 10px 10px;display:flex;flex-direction:column;gap:8px;">
                @foreach($upcoming as $up)
                    <div class="pl-card" style="padding:9px 12px;">
                        <div class="pl-card-main">
                            <p class="pl-title">{{ $up->task?->title ?? $up->title }}</p>
                            <div class="pl-sub pl-tnum">{{ app_date($up->date) }}</div>
                        </div>
                        <button type="button" class="pl-btn-primary" data-action="pull" data-url="{{ route('plans.items.pull-forward', $up) }}" style="padding:9px 14px;">{{ __('Today') }}</button>
                    </div>
                @endforeach
            </div>
        </details>
    @endif
</div></div>

<button type="button" class="pl-fab" data-toggle-form="plFabSheet" aria-label="{{ __('Add') }}">+</button>
<div id="plFabSheet" class="pl-sheet" hidden>
    <div class="pl-sheet-body">
        <div style="display:flex;gap:8px;margin-bottom:12px;" role="tablist">
            <button type="button" class="pl-btn-primary" data-sheet-tab="fabplan" style="flex:1;">{{ __('Plan') }}</button>
            <button type="button" class="pl-btn-ghost" data-sheet-tab="fablog" style="flex:1;">{{ __('Log what I did') }}</button>
        </div>
        <div id="fabplan">
            <form data-json method="POST" action="{{ route('plans.items.store') }}">
                @csrf
                <input type="hidden" name="week_start" value="{{ $weekStart->toDateString() }}">
                <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                <div class="pl-field"><label>{{ __('Task (optional)') }}</label><input id="fabTaskSearch" class="pl-input" maxlength="255" autocomplete="off" placeholder="{{ __('Search tasks…') }}"><input type="hidden" name="task_id" id="fabTaskId" value=""><div id="fabTaskResults"></div></div>
                <div class="pl-field"><label>{{ __('Activity') }}</label><input name="title" id="fabTitle" class="pl-input" maxlength="255" required placeholder="{{ __('Activity title') }}"></div>
                <div style="display:flex;gap:8px;">
                    <div class="pl-field" style="flex:1;"><label>{{ __('Minutes') }}</label><input type="number" class="pl-input" name="expected_minutes" id="fabMinutes" min="1" max="10080" inputmode="numeric"></div>
                    <div class="pl-field" style="flex:1;"><label>{{ __('Quantity') }}</label><input type="number" class="pl-input" name="expected_quantity" id="fabQty" step="0.01" min="0.01" inputmode="decimal"></div>
                    <div class="pl-field" style="max-width:96px;"><label>{{ __('Unit') }}</label><input type="text" class="pl-input" name="quantity_unit" id="fabQtyUnit" maxlength="30"></div>
                </div>
                <div id="fabEstimateHint" style="display:none;font-size:12px;font-weight:700;color:#15803d;margin-bottom:8px;"></div>
                <div class="pl-field"><label>{{ __('Start / End') }}</label>
                    <div style="display:flex;gap:8px;"><input type="time" class="pl-input" name="start_time"><input type="time" class="pl-input" name="end_time"></div>
                </div>
                <button type="submit" class="pl-btn-primary" style="width:100%;">{{ __('Add') }}</button>
            </form>
        </div>
        <div id="fablog" hidden>
            <form data-json method="POST" action="{{ route('plans.day.daylog') }}">
                @csrf
                <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                <div class="pl-field"><label>{{ __('What did you do?') }}</label><input name="title" class="pl-input" maxlength="255" required placeholder="{{ __('What did you do?') }}"></div>
                <div style="display:flex;gap:8px;justify-content:flex-end;"><button type="submit" class="pl-btn-primary" style="width:100%;">{{ __('Save') }}</button></div>
            </form>
        </div>
        <div style="display:flex;justify-content:flex-end;margin-top:8px;gap:8px;">
            <button type="button" class="pl-btn-ghost" data-bundle-pick data-date="{{ $day->toDateString() }}" style="flex:1;">📦 {{ __('Study bundle') }}</button>
            <button type="button" class="pl-btn-ghost" data-close-sheet>{{ __('Close') }}</button>
        </div>
    </div>
</div>

@include('plans._estimate')
@include('plans.bundles._finish-modal')
@include('plans.bundles._picker-modal')
{{-- Execution modal --}}
<div class="pl-sheet" id="tlModal" hidden>
    <div class="pl-sheet-body" role="dialog" aria-modal="true" aria-label="{{ __('Log actual work') }}">
        <h2 style="margin:0 0 12px;font-size:15px;font-weight:800;">{{ __('Log actual work') }}</h2>
        <div class="pl-field" id="tlStatusWrap">
            <label for="tlStatus">{{ __('Execution state') }}</label>
            <select id="tlStatus" class="pl-select">
                <option value="not_started">{{ __('Not started') }}</option>
                <option value="in_progress">{{ __('In progress') }}</option>
                <option value="partial">{{ __('Partially done') }}</option>
                <option value="completed">{{ __('Completed') }}</option>
            </select>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div class="pl-field"><label for="tlMinutes">{{ __('Actual minutes') }}</label><input type="number" id="tlMinutes" class="pl-input" min="1" max="1440" placeholder="45" inputmode="numeric"></div>
            <div class="pl-field"><label for="tlQty">{{ __('Actual quantity') }}</label><input type="number" id="tlQty" class="pl-input" step="0.01" min="0.01" placeholder="20" inputmode="decimal"></div>
        </div>
        <div class="pl-field"><label for="tlNote">{{ __('Note') }}</label><textarea id="tlNote" class="pl-input" rows="2" maxlength="2000"></textarea></div>
        <div style="display:flex;justify-content:flex-end;gap:8px;"><button type="button" class="pl-btn-ghost" data-close-sheet>{{ __('Cancel') }}</button><button type="button" id="tlSave" class="pl-btn-primary">{{ __('Save') }}</button></div>
    </div>
</div>
<div class="pl-toast" id="plToast" hidden><span></span></div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var failMsg = @json(__('Something went wrong. Please try again.'));
    var doneMsg = @json(__('Done'));
    function toast(msg) {
        var box = document.getElementById('plToast');
        box.hidden = false;
        box.firstElementChild.textContent = msg;
        clearTimeout(box._t);
        box._t = setTimeout(function () { box.hidden = true; }, 2400);
    }
    function post(url, data, btn) {
        if (btn) { btn.disabled = true; btn.closest('[data-row]')?.classList.add('is-busy'); }
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(data || {}) })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); })
            .finally(function () { if (btn) { btn.disabled = false; btn.closest('[data-row]')?.classList.remove('is-busy'); } });
    }
    function patch(url, data, btn) {
        if (btn) btn.disabled = true;
        return fetch(url, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(data || {}) })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); })
            .finally(function () { if (btn) btn.disabled = false; });
    }

    /* lift the card while its ⋯ menu is open so the menu paints above later siblings */
    document.addEventListener('toggle', function (e) {
        var d = e.target;
        if (!(d instanceof HTMLDetailsElement) || !d.classList.contains('pl-menu')) return;
        var card = d.closest('[data-row]');
        if (card) card.classList.toggle('menu-open', d.open);
    }, true);

    /* close open ⋯ menus on outside click / Escape */
    document.addEventListener('click', function (e) {
        document.querySelectorAll('details.pl-menu[open]').forEach(function (d) {
            if (!d.contains(e.target)) {
                d.removeAttribute('open');
                var card = d.closest('[data-row]');
                if (card) card.classList.remove('menu-open');
            }
        });
        if (e.key === undefined && e.target.closest && e.target.closest('[data-close-sheet]')) {
            var sh = e.target.closest('.pl-sheet');
            if (sh) sh.hidden = true;
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') document.querySelectorAll('.pl-sheet:not([hidden])').forEach(function (s) { s.hidden = true; });
    });

    /* gaps toggle */
    var gapsToggle = document.querySelector('[data-gaps-toggle]');
    try {
        if (gapsToggle && !/[?&]gaps=/.test(location.search) && localStorage.getItem('px-gaps') === '0') {
            var u0 = new URL(location.href); u0.searchParams.set('gaps', '0'); location.replace(u0.toString()); return;
        }
    } catch (_) {}
    if (gapsToggle) {
        gapsToggle.addEventListener('change', function () {
            try { localStorage.setItem('px-gaps', gapsToggle.checked ? '1' : '0'); } catch (_) {}
            var u = new URL(location.href);
            if (gapsToggle.checked) { u.searchParams.delete('gaps'); } else { u.searchParams.set('gaps', '0'); }
            location.href = u.toString();
        });
    }

    /* pending "set exact time" prompt after a zone drop (survives reload) */
    var setTimeMsg = @json(__('Moved to a new zone. Set an exact time?'));
    var pendingSetTime = null;
    try { pendingSetTime = localStorage.getItem('px-settime'); localStorage.removeItem('px-settime'); } catch (_) {}
    if (pendingSetTime) {
        var pc = document.querySelector('[data-item="' + pendingSetTime + '"]');
        var pf = pc ? pc.querySelector('[data-time-form]') : null;
        if (pc && pf) {
            pf.hidden = false;
            if (pc.scrollIntoView) { try { pc.scrollIntoView({ block: 'center' }); } catch (_) {} }
            toast(setTimeMsg);
        }
    }

    /* date picker */
    var picker = document.querySelector('[data-day-picker]');
    if (picker) {
        picker.addEventListener('change', function () {
            if (!picker.value) return;
            location.href = @json(route('plans.day.index')) + '/' + picker.value;
        });
    }

    /* collapsible inline forms + sheet tabs */
    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-toggle-form]');
        if (t) {
            var f = document.getElementById(t.getAttribute('data-toggle-form'));
            if (f) f.hidden = !f.hidden;
            return;
        }
        var tab = e.target.closest('[data-sheet-tab]');
        if (tab) {
            var showId = tab.getAttribute('data-sheet-tab');
            var sheet = tab.closest('.pl-sheet-body') || document;
            ['bandlog-', 'bandplan-', 'fablog', 'fabplan'].forEach(function (prefix) {
                sheet.querySelectorAll('[id^="' + prefix + '"]').forEach(function (p) {
                    p.hidden = (p.id !== showId);
                });
            });
            var show = document.getElementById(showId);
            if (show) show.hidden = false;
            tab.closest('.pl-sheet, .pl-zone-body, .pl-zone')?.querySelectorAll('[data-sheet-tab]').forEach(function (b) {
                b.classList.toggle('pl-btn-primary', b === tab);
                b.classList.toggle('pl-btn-ghost', b !== tab);
            });
            return;
        }
        var tt = e.target.closest('[data-toggle-time]');
        if (tt) {
            var card = tt.closest('[data-row]');
            var f2 = card ? card.querySelector('[data-time-form]') : null;
            if (!f2) return;
            f2.hidden = !f2.hidden;
            if (!f2.hidden) {
                var s = f2.querySelector('[data-tstart]'), en = f2.querySelector('[data-tend]');
                var planned = parseInt((card && card.dataset.planned) || '0', 10);
                if (s && en && s.value && !en.value && planned > 0) {
                    var parts = s.value.split(':');
                    var total = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10) + planned;
                    if (total < 1440) en.value = String(Math.floor(total / 60)).padStart(2, '0') + ':' + String(total % 60).padStart(2, '0');
                }
            }
            var menu = tt.closest('details.pl-menu');
            if (menu) menu.removeAttribute('open');
        }
    });

    /* FAB plan: task search → auto estimate (minutes + quantity, editable) */
    (function () {
        var search = document.getElementById('fabTaskSearch');
        if (!search || search.dataset.estWired) return;
        search.dataset.estWired = '1';
        var taskIdInput = document.getElementById('fabTaskId');
        var titleInput = document.getElementById('fabTitle');
        var minutesInput = document.getElementById('fabMinutes');
        var qtyInput = document.getElementById('fabQty');
        var unitInput = document.getElementById('fabQtyUnit');
        var hint = document.getElementById('fabEstimateHint');
        var results = document.getElementById('fabTaskResults');
        var timer = null;
        search.addEventListener('input', function () {
            clearTimeout(timer);
            taskIdInput.value = '';
            if (titleInput) titleInput.required = true;
            timer = setTimeout(function () {
                var q = search.value.trim();
                if (!q) { results.innerHTML = ''; return; }
                fetch('/plans-tasks/search?q=' + encodeURIComponent(q), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                }).then(function (r) { return r.json(); }).then(function (j) {
                    results.innerHTML = '';
                    (j.tasks || []).slice(0, 8).forEach(function (t) {
                        var b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'pw-search-item';
                        b.textContent = t.title + ((t.project ? ' · ' + t.project : ''));
                        b.addEventListener('click', function () {
                            taskIdInput.value = t.id;
                            search.value = t.title;
                            results.innerHTML = '';
                            if (titleInput) { titleInput.value = ''; titleInput.required = false; }
                            if (!window.TaskEstimate) return;
                            window.TaskEstimate.fetch(t.id).then(function (est) {
                                if (!est || !est.ok) return;
                                window.TaskEstimate.fillInto({ minutesInput: minutesInput, qtyInput: qtyInput, unitInput: unitInput, hintEl: hint }, est);
                                if (est.needs_input) {
                                    window.TaskEstimate.askForInputs(t.id, est.unit_label).then(function (got) {
                                        if (!got) return;
                                        if (got.minutes) minutesInput.value = Math.round(got.minutes);
                                        if (got.volume) qtyInput.value = got.volume;
                                    });
                                }
                            }).catch(function () {});
                        });
                        results.appendChild(b);
                    });
                }).catch(function () {});
            }, 250);
        });
        if (qtyInput) qtyInput.addEventListener('change', function () {
            var tid = taskIdInput.value;
            if (!tid || !window.TaskEstimate) return;
            var q = qtyInput.value === '' ? null : parseFloat(qtyInput.value);
            if (q === null || isNaN(q)) return;
            window.TaskEstimate.fetch(tid, q).then(function (est) {
                if (!est || !est.ok || est.minutes === null || est.minutes === undefined) return;
                minutesInput.value = est.minutes;
            }).catch(function () {});
        });
    })();

    /* card actions */
    var execUrl = null, execStandalone = true;
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-action]');
        if (!btn || btn.disabled) return;
        var card = btn.closest('[data-row]');
        if (btn.dataset.action === 'done') {
            post(btn.dataset.url, { execution_status: 'completed' }, btn).then(function (res) {
                if (!res.body.ok) { toast(failMsg); return; }
                if (card) { card.classList.add('is-done'); card.querySelectorAll('[data-action="done"], [data-toggle-time]').forEach(function (b) { b.remove(); }); }
                var m = card ? card.querySelector('.pl-menu') : null;
                if (m) m.remove();
                toast(doneMsg);
            });
            return;
        }
        if (btn.dataset.action === 'timer') {
            post(btn.dataset.url, {}, btn).then(function (res) {
                if (!res.body.ok) { toast(failMsg); return; }
                location.reload();
            });
            var tm = btn.closest('details.pl-menu');
            if (tm) tm.removeAttribute('open');
            return;
        }
        if (btn.dataset.action === 'block') {
            patch(btn.dataset.url, { state: btn.dataset.next || 'block' }, btn).then(function (res) {
                if (!res.body.ok) { toast(failMsg); return; }
                location.reload();
            });
            return;
        }
        if (btn.dataset.action === 'log') {
            execUrl = btn.dataset.url;
            execStandalone = card ? card.dataset.standalone === '1' : true;
            document.getElementById('tlStatusWrap').style.display = '';
            document.getElementById('tlModal').hidden = false;
            var lm = btn.closest('details.pl-menu');
            if (lm) lm.removeAttribute('open');
            return;
        }
        if (btn.dataset.action === 'cancel-item') {
            (async function () {
                var ok = (typeof confirmSwal === 'function') ? await confirmSwal(@json(__('Mark as not done? You can log a replacement right after.')), { isDelete: true }) : confirm(@json(__('Mark as not done? You can log a replacement right after.')));
                if (!ok) return;
                post(btn.dataset.url, {}, btn).then(function (res) {
                    if (!res.body.ok) { toast(failMsg); return; }
                    toast(@json(__('Marked as not done.')));
                    var f = card ? card.querySelector('[data-replace-form]') : null;
                    if (f) { f.hidden = false; f.scrollIntoView({ block: 'nearest' }); }
                    var cm = btn.closest('details.pl-menu');
                    if (cm) cm.remove();
                });
            })();
            return;
        }
        if (btn.dataset.action === 'carry' || btn.dataset.action === 'pull') {
            post(btn.dataset.url, {}, btn).then(function (res) {
                if (!res.body.ok) { toast(failMsg); return; }
                if (card) { card.style.transition = 'opacity .25s'; card.style.opacity = '0'; setTimeout(function () { card.remove(); }, 260); }
                toast(@json(__('Moved.')));
            });
            return;
        }
        var chip = e.target.closest('[data-goal]');
        if (chip && !chip.disabled) {
            patch(chip.dataset.url, { goal_class: chip.dataset.goal === '' ? null : chip.dataset.goal }, chip).then(function (res) {
                if (!res.body.ok) { toast(failMsg); return; }
                var wrap = chip.closest('[data-goal-chips]');
                var goal = res.body.goal_class || null;
                if (wrap) {
                    wrap.querySelectorAll('[data-goal]').forEach(function (c) {
                        var on = (c.dataset.goal || null) === goal;
                        c.classList.toggle('is-on', on);
                        c.setAttribute('aria-pressed', on ? 'true' : 'false');
                    });
                }
                var row = chip.closest('[data-row]');
                var dot = row ? row.querySelector('[data-goaldot]') : null;
                if (dot) {
                    var colors = { aligned: '#65a30d', neutral: '#94a3b8', leak: '#d9a441' };
                    dot.innerHTML = goal && colors[goal] ? '<span class="pl-dot" style="background:' + colors[goal] + ';"></span>' : '';
                }
                toast(doneMsg);
            });
        }
    });
    document.getElementById('tlSave').addEventListener('click', function () {
        if (!execUrl) return;
        var payload = {
            actual_minutes: document.getElementById('tlMinutes').value === '' ? null : parseInt(document.getElementById('tlMinutes').value, 10),
            actual_quantity: document.getElementById('tlQty').value === '' ? null : parseFloat(document.getElementById('tlQty').value),
            note: document.getElementById('tlNote').value === '' ? null : document.getElementById('tlNote').value,
        };
        if (execStandalone) payload.execution_status = document.getElementById('tlStatus').value;
        post(execUrl, payload, document.getElementById('tlSave')).then(function (res) {
            if (!res.body.ok) { toast(failMsg); return; }
            location.reload();
        });
    });

    /* inline quick forms submit as JSON then reload (supports data-method) */
    document.addEventListener('submit', function (e) {
        var form = e.target.closest('form[data-json]');
        if (!form) return;
        e.preventDefault();
        var data = {};
        new FormData(form).forEach(function (v, k) { if (k !== '_token' && k !== '_method') data[k] = v === '' ? null : v; });
        var method = (form.getAttribute('data-method') || 'POST').toUpperCase();
        fetch(form.action, { method: method, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(data) })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); })
            .then(function (res) {
                if (!res.body.ok) { toast(failMsg); return; }
                toast(doneMsg);
                setTimeout(function () { location.reload(); }, 450);
            });
    });

    /* drag & drop: card to zone band (zone change), inside band = reorder */
    var dragged = null, draggedZone = null;
    document.addEventListener('dragstart', function (e) {
        var card = e.target.closest ? e.target.closest('[data-item]') : null;
        if (!card) return;
        dragged = card;
        var band = card.closest('[data-zone-drop]');
        draggedZone = band ? band.getAttribute('data-zone-drop') : null;
        card.style.opacity = '.45';
        try { e.dataTransfer.setData('text/plain', card.dataset.item); e.dataTransfer.effectAllowed = 'move'; } catch (_) {}
    });
    document.addEventListener('dragend', function () {
        if (dragged) dragged.style.opacity = '';
        dragged = null; draggedZone = null;
        document.querySelectorAll('[data-zone-drop].tl-over').forEach(function (el) { el.classList.remove('tl-over'); });
    });
    document.querySelectorAll('[data-zone-drop]').forEach(function (band) {
        band.addEventListener('dragover', function (e) { e.preventDefault(); band.classList.add('tl-over'); });
        band.addEventListener('dragleave', function () { band.classList.remove('tl-over'); });
        band.addEventListener('drop', function (e) {
            e.preventDefault();
            band.classList.remove('tl-over');
            if (!dragged) return;
            var zoneId = band.getAttribute('data-zone-drop');
            var date = band.getAttribute('data-date');
            var box = band.querySelector('[data-reorder]');
            if (zoneId === draggedZone && box) {
                box.appendChild(dragged);
                var ids = Array.prototype.map.call(box.querySelectorAll('[data-item]'), function (el, i) {
                    return { id: parseInt(el.dataset.item, 10), sort_order: i };
                });
                if (!ids.length) return;
                post(@json(route('plans.items.reorder')), { items: ids }).then(function (res) {
                    if (!res.body.ok) toast(failMsg); else toast(doneMsg);
                });
                return;
            }
            post(@json(route('plans.items.move', ['item' => '__ID__'])).replace('__ID__', dragged.dataset.item), {
                date: date,
                to_zone_id: zoneId === '' ? null : parseInt(zoneId, 10),
            }).then(function (res) {
                if (!res.body.ok) { toast(failMsg); return; }
                // After a zone change, offer an exact time: remember the card,
                // reload for fresh server times, then open its time form.
                try { localStorage.setItem('px-settime', dragged.dataset.item); } catch (_) {}
                location.reload();
            });
        });
    });
});
</script>
@endpush
