@extends('layouts.app')

@section('title', __('Daily Timeline'))

@push('styles')
<style>
.tl-wrap{padding:16px 14px 70px;background:#f8fafc;min-height:100vh}
.tl-inner{max-width:760px;margin:0 auto}
.tl-hero{background:linear-gradient(135deg,#059669 0%,#0d9488 55%,#0891b2 100%);border-radius:16px;padding:18px 20px;margin-bottom:12px;color:#fff;box-shadow:0 8px 20px rgba(5,150,105,.25)}
.tl-hero h1{font-size:19px;font-weight:800;margin:0}
.tl-hero .sub{font-size:12px;opacity:.9;margin:2px 0 0}
.tl-nav{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:12px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);border-radius:12px;padding:8px 12px}
.tl-nav .date{font-size:14px;font-weight:800;display:flex;align-items:center;gap:8px}
.tl-badge{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.6px;background:#fef08a;color:#713f12;border-radius:20px;padding:3px 12px}
.tl-glass{padding:6px 13px;border-radius:8px;font-size:12px;font-weight:700;color:#fff;text-decoration:none;display:inline-flex;align-items:center;gap:5px;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.3);white-space:nowrap}
.tl-glass:hover{background:rgba(255,255,255,.28);color:#fff}
.tl-glass.solid{background:#fff;color:#047857;border-color:#fff}
.tl-date-input{background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.3);border-radius:8px;color:#fff;font-size:12px;padding:6px 10px;color-scheme:dark}
.tl-links{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 12px}
.tl-link{font-size:12px;font-weight:700;color:#059669;text-decoration:none;border:1px solid #d1e7dd;background:#fff;border-radius:9px;padding:6px 12px;display:inline-flex;align-items:center;gap:6px}
.tl-banner{display:flex;align-items:center;gap:10px;flex-wrap:wrap;background:#fffbeb;border:1px solid #fde68a;border-radius:12px;padding:10px 14px;margin-bottom:12px;font-size:13px;color:#92400e;font-weight:600}
.tl-banner a{margin-inline-start:auto;font-weight:800;color:#b45309;text-decoration:none;border:1px solid #fcd34d;border-radius:8px;padding:5px 12px;background:#fff}
.tl-summary{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}
.tl-stat{display:flex;align-items:center;gap:8px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:8px 14px;font-size:12px;color:#64748b;font-weight:600}
.tl-stat strong{font-size:15px;color:#0f172a;font-weight:800}
.tl-gaps-toggle{margin-inline-start:auto;display:flex;align-items:center;gap:6px;font-size:12px;color:#475569;font-weight:600}
[data-zone-drop].tl-over{outline:2px dashed #059669;outline-offset:-2px;}
@media(max-width:640px){.tl-stat{flex:1 1 30%}}
</style>
@endpush

@section('content')
<div class="tl-wrap"><div class="tl-inner">
@php
$hm = fn($m) => sprintf('%d:%02d', intdiv((int) $m, 60), ((int) $m) % 60);
$s = $timeline['summary'];
@endphp

    <div class="tl-hero">
        <h1>{{ __('Daily Timeline') }}</h1>
        <p class="sub">{{ __('One day, zone by zone — plan and reality side by side') }}</p>
        <div class="tl-nav">
            <span class="date"><i class="bi bi-calendar-day"></i> {{ $dayLabel }}</span>
            @if($isToday)<span class="tl-badge">{{ __('Today') }}</span>@endif
            <span style="display:flex;gap:6px;margin-inline-start:auto;flex-wrap:wrap;">
                <a class="tl-glass" href="{{ route('plans.day.index', ['date' => $prevDay->toDateString()] + ($gapsOn ? [] : ['gaps' => 0])) }}">{{ __('Prev') }}</a>
                @unless($isToday)<a class="tl-glass solid" href="{{ route('plans.day.index') }}">{{ __('Today') }}</a>@endunless
                <a class="tl-glass" href="{{ route('plans.day.index', ['date' => $nextDay->toDateString()] + ($gapsOn ? [] : ['gaps' => 0])) }}">{{ __('Next') }}</a>
                <input type="date" class="tl-date-input" value="{{ $day->toDateString() }}" data-day-picker>
            </span>
        </div>
    </div>

    <div class="tl-links">
        <a class="tl-link" href="{{ route('plans.zones.index', ['date' => $day->toDateString()]) }}"><i class="bi bi-sliders"></i> {{ __('Day zones') }}</a>
        <a class="tl-link" href="{{ route('plans.week.index', ['weekStart' => $weekStart->toDateString()]) }}"><i class="bi bi-calendar-week"></i> {{ __('Weekly Planning') }}</a>
        <a class="tl-link" href="{{ route('plans.day.index', ['date' => $day->toDateString(), 'legacy' => 1]) }}"><i class="bi bi-clock-history"></i> {{ __('Legacy view') }}</a>
    </div>

    @if($pendingPastCount > 0)
        <div class="tl-banner">
            <i class="bi bi-exclamation-triangle"></i>
            {{ __(':count unfinished activities from earlier days still need a decision.', ['count' => app_num($pendingPastCount)]) }}
            <a href="{{ route('plans.needs.index') }}">{{ __('Review now') }}</a>
        </div>
    @endif

    <div class="tl-summary">
        <div class="tl-stat"><i class="bi bi-list-check" style="color:#059669;"></i> {{ __('Planned') }} <strong>{{ $hm($s['planned_minutes']) }}</strong></div>
        <div class="tl-stat"><i class="bi bi-check-circle" style="color:#2563eb;"></i> {{ __('Done') }} <strong>{{ $hm($s['done_minutes']) }}</strong></div>
        <div class="tl-stat"><i class="bi bi-plus-circle-dotted" style="color:#9333ea;"></i> {{ __('Unplanned') }} <strong>{{ $hm($s['unplanned_minutes']) }}</strong></div>
        <label class="tl-gaps-toggle"><input type="checkbox" data-gaps-toggle @checked($gapsOn)> {{ __('Show gaps') }}</label>
    </div>

    @forelse($timeline['zones'] as $zone)
        @include('plans.day._zone', ['zone' => $zone, 'day' => $day, 'gapsOn' => $gapsOn, 'hm' => $hm])
    @empty
        <div class="tl-banner" style="background:#fff;border-color:#e2e8f0;color:#475569;">
            <i class="bi bi-sliders"></i>
            {{ __('No zones yet — set up your day zones first.') }}
            <a href="{{ route('plans.zones.index') }}" style="color:#059669;border-color:#d1e7dd;">{{ __('Set up zones') }}</a>
        </div>
    @endforelse

    @if(count($timeline['unzoned']))
        <section id="zone-none" data-zone-drop="" data-date="{{ $day->toDateString() }}" style="background:#fff;border:1px dashed #c4b5fd;border-radius:14px;margin-bottom:12px;overflow:hidden;">
            <div style="padding:8px 14px;font-size:12.5px;font-weight:800;color:#6d28d9;">{{ __('No zone') }}</div>
            <div style="padding:10px;display:flex;flex-direction:column;gap:8px;">
                <div data-reorder data-date="{{ $day->toDateString() }}" data-zone="" style="display:flex;flex-direction:column;gap:8px;min-height:8px;">
                    @foreach(collect($timeline['unzoned'])->sortBy(fn($r) => $r['start'] ?? '99:99')->values() as $row)
                        @include('plans.day._card', ['row' => $row, 'day' => $day, 'hm' => $hm])
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if(($upcoming ?? collect())->count())
        <details style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;margin-bottom:12px;overflow:hidden;">
            <summary style="padding:10px 14px;font-size:13px;font-weight:800;color:#334155;cursor:pointer;">{{ __('Coming up') }} · {{ $upcoming->count() }}</summary>
            <div style="padding:0 10px 10px;display:flex;flex-direction:column;gap:8px;">
                @foreach($upcoming as $up)
                    <div style="display:flex;align-items:center;gap:8px;font-size:13px;background:#f8fafc;border:1px solid #eef2f7;border-radius:8px;padding:8px 12px;">
                        <span style="font-weight:700;color:#0f172a;">{{ $up->task?->title ?? $up->title }}</span>
                        <span style="font-size:11px;color:#94a3b8;">{{ $up->date->toDateString() }}</span>
                        <button type="button" data-action="pull" data-url="{{ route('plans.items.pull-forward', $up) }}" style="margin-inline-start:auto;font-size:12px;font-weight:700;color:#047857;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:8px;padding:5px 12px;cursor:pointer;">{{ __('Today') }}</button>
                    </div>
                @endforeach
            </div>
        </details>
    @endif
</div></div>

{{-- Execution modal (actual minutes / quantity) --}}
<div class="pw-modal-backdrop" id="tlModal" hidden style="position:fixed;inset:0;background:rgba(15,23,42,.5);z-index:1050;display:flex;align-items:flex-start;justify-content:center;padding:40px 14px;overflow-y:auto;">
    <div style="background:#fff;border-radius:16px;width:100%;max-width:480px;overflow:hidden;">
        <div style="padding:13px 18px;background:linear-gradient(135deg,#f0fdf4,#ecfeff);border-bottom:1px solid #e2e8f0;font-size:14px;font-weight:800;display:flex;gap:8px;align-items:center;">
            <i class="bi bi-journal-plus"></i> {{ __('Log actual work') }}
            <button type="button" data-close style="margin-inline-start:auto;border:none;background:none;font-size:16px;color:#94a3b8;cursor:pointer;">✕</button>
        </div>
        <div style="padding:18px;">
            <div style="margin-bottom:12px;" id="tlStatusWrap">
                <label style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">{{ __('Execution state') }}</label>
                <select id="tlStatus" style="width:100%;border:1.5px solid #e2e8f0;border-radius:9px;padding:8px 12px;font-size:13px;">
                    <option value="not_started">{{ __('Not started') }}</option>
                    <option value="in_progress">{{ __('In progress') }}</option>
                    <option value="partial">{{ __('Partially done') }}</option>
                    <option value="completed">{{ __('Completed') }}</option>
                </select>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px;">
                <div><label style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">{{ __('Actual minutes') }}</label><input type="number" id="tlMinutes" min="1" max="1440" placeholder="45" style="width:100%;border:1.5px solid #e2e8f0;border-radius:9px;padding:8px 12px;font-size:13px;"></div>
                <div><label style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">{{ __('Actual quantity') }}</label><input type="number" id="tlQty" step="0.01" min="0.01" placeholder="20" style="width:100%;border:1.5px solid #e2e8f0;border-radius:9px;padding:8px 12px;font-size:13px;"></div>
            </div>
            <div style="margin-bottom:12px;"><label style="display:block;font-size:12px;font-weight:700;color:#334155;margin-bottom:5px;">{{ __('Note') }}</label><textarea id="tlNote" rows="2" maxlength="2000" style="width:100%;border:1.5px solid #e2e8f0;border-radius:9px;padding:8px 12px;font-size:13px;"></textarea></div>
            <div style="display:flex;justify-content:flex-end;gap:8px;">
                <button type="button" data-close style="border:1px solid #e2e8f0;background:#fff;border-radius:8px;padding:8px 16px;font-size:13px;cursor:pointer;">{{ __('Cancel') }}</button>
                <button type="button" id="tlSave" style="background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-size:13px;font-weight:700;padding:8px 20px;cursor:pointer;">{{ __('Save') }}</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var failMsg = @json(__('Something went wrong. Please try again.'));
    function post(url, data) {
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(data || {}) })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }
    function patch(url, data) {
        return fetch(url, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(data || {}) })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    /* gaps toggle: URL param drives the service, choice persists locally */
    var gapsToggle = document.querySelector('[data-gaps-toggle]');
    try {
        if (gapsToggle && !/[?&]gaps=/.test(location.search) && localStorage.getItem('px-gaps') === '0') {
            var u = new URL(location.href); u.searchParams.set('gaps', '0'); location.replace(u.toString()); return;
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

    /* date picker */
    var picker = document.querySelector('[data-day-picker]');
    if (picker) {
        picker.addEventListener('change', function () {
            if (!picker.value) return;
            var u = new URL(@json(route('plans.day.index')), location.origin);
            u.pathname += '/' + picker.value;
            location.href = u.toString();
        });
    }

    /* collapsible inline forms */
    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-toggle-form]');
        if (t) {
            var f = document.getElementById(t.getAttribute('data-toggle-form'));
            if (f) f.hidden = !f.hidden;
        }
        var c = e.target.closest('#tlModal [data-close]');
        if (c) document.getElementById('tlModal').hidden = true;
    });
    document.getElementById('tlModal').addEventListener('click', function (e) {
        if (e.target.id === 'tlModal') e.target.hidden = true;
    });

    /* inline forms: time popover toggle (prefills end from planned length) */
    document.addEventListener('click', function (e) {
        var tt = e.target.closest('[data-toggle-time]');
        if (!tt) return;
        var card = tt.closest('[data-row]');
        var f = card ? card.querySelector('[data-time-form]') : null;
        if (!f) return;
        f.hidden = !f.hidden;
        if (!f.hidden) {
            var s = f.querySelector('[data-tstart]'), en = f.querySelector('[data-tend]');
            var planned = parseInt((card && card.dataset.planned) || '0', 10);
            if (s && en && s.value && !en.value && planned > 0) {
                var parts = s.value.split(':');
                var total = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10) + planned;
                if (total < 1440) en.value = String(Math.floor(total / 60)).padStart(2, '0') + ':' + String(total % 60).padStart(2, '0');
            }
        }
    });

    /* card actions */
    var execUrl = null, execStandalone = true;
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-action]');
        if (!btn) return;
        var card = btn.closest('[data-row]');
        if (btn.dataset.action === 'done') {
            post(btn.dataset.url, { execution_status: 'completed' }).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                location.reload();
            });
        }
        if (btn.dataset.action === 'timer') {
            post(btn.dataset.url, {}).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                location.reload();
            });
        }
        if (btn.dataset.action === 'log') {
            execUrl = btn.dataset.url;
            execStandalone = card && card.dataset.standalone === '1';
            document.getElementById('tlStatusWrap').style.display = '';
            document.getElementById('tlModal').hidden = false;
        }
        if (btn.dataset.action === 'cancel-item') {
            if (!confirm(@json(__('Mark as not done? You can log a replacement right after.')))) return;
            post(btn.dataset.url, {}).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                var f = card ? card.querySelector('[data-replace-form]') : null;
                if (f) { f.hidden = false; f.scrollIntoView({ block: 'nearest' }); }
                else { location.reload(); }
            });
        }
        if (btn.dataset.action === 'carry' || btn.dataset.action === 'pull') {
            post(btn.dataset.url, {}).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                location.reload();
            });
        }
        var chip = e.target.closest('[data-goal]');
        if (chip) {
            patch(chip.dataset.url, { goal_class: chip.dataset.goal === '' ? null : chip.dataset.goal }).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                location.reload();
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
        post(execUrl, payload).then(function (res) {
            if (!res.body.ok) { alert(failMsg); return; }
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
        var headers = { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' };
        fetch(form.action, { method: method, headers: headers, body: JSON.stringify(data) })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); })
            .then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                location.reload();
            });
    });

    /* drag & drop: card onto a zone band moves (zone change), inside a band reorders */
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
                    if (!res.body.ok) { alert(failMsg); location.reload(); }
                });
                return;
            }
            var payload = { date: date, to_zone_id: zoneId === '' ? null : parseInt(zoneId, 10) };
            var itemId = dragged.dataset.item;
            post(@json(route('plans.items.move', ['item' => '__ID__'])).replace('__ID__', itemId), payload).then(function (res) {
                if (!res.body.ok) { alert(failMsg); }
                location.reload();
            });
        });
    });
});
</script>
@endpush
