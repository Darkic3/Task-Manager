{{-- @deprecated P4: standalone day page retired — /plans/day/* redirects to
      /planner?view=day. Kept for reference; action-free. Timeline partials
      (_zone/_card/_logform/_row) are still live via plans.day._fragment. --}}
@extends('layouts.app')

@section('title', __('Daily Execution'))

@include('plans._ui')

@push('styles')
<style>
.main-content { padding: 18px 20px 60px; background: #f8fafc; min-height: 100vh; }

/* Hero (shared weekly-planning look) */
.pe-hero {
    background: linear-gradient(135deg, #059669 0%, #0d9488 55%, #0891b2 100%);
    border-radius: 16px; padding: 20px 24px; margin-bottom: 16px;
    position: relative; overflow: hidden; color: #fff;
    box-shadow: 0 8px 20px rgba(5,150,105,.25);
}
.pe-hero::before {
    content: ''; position: absolute; top: -50px; inset-inline-end: -30px;
    width: 190px; height: 190px; background: rgba(255,255,255,.12); border-radius: 50%;
}
.pe-hero-top { display: flex; align-items: center; gap: 14px; position: relative; z-index: 1; flex-wrap: wrap; }
.pe-hero-ico {
    width: 48px; height: 48px; border-radius: 14px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; font-size: 22px;
    background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.25);
}
.pe-hero-title { font-weight: 800; font-size: 20px; margin: 0; }
.pe-hero-sub { font-size: 12.5px; opacity: .88; margin: 2px 0 0; font-weight: 500; }
.pe-hero-week {
    display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
    margin-top: 14px; position: relative; z-index: 1;
    background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.2);
    border-radius: 12px; padding: 10px 14px;
}
.pe-hero-range { display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 800; }
.pe-week-badge {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .6px;
    background: #fef08a; color: #713f12; border-radius: 20px; padding: 3px 12px;
}
.pe-hero-nav { display: flex; gap: 6px; margin-inline-start: auto; flex-wrap: wrap; }
.pe-glass-btn {
    padding: 6px 13px; border-radius: 8px; font-size: 12px; font-weight: 700;
    color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;
    background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.3); white-space: nowrap;
}
.pe-glass-btn:hover { background: rgba(255,255,255,.28); color: #fff; }
.pe-glass-btn.solid { background: #fff; color: #047857; border-color: #fff; }

/* Wrap-up banner */
.px-banner {
    display: flex; align-items: center; gap: 10px; flex-wrap: wrap;
    background: #fffbeb; border: 1px solid #fde68a; border-radius: 12px;
    padding: 10px 14px; margin-bottom: 14px; font-size: 13px; color: #92400e; font-weight: 600;
}
.px-banner a {
    margin-inline-start: auto; font-weight: 800; color: #b45309; text-decoration: none;
    border: 1px solid #fcd34d; border-radius: 8px; padding: 5px 12px; background: #fff;
}
.px-banner a:hover { background: #fef3c7; }

/* Summary */
.px-summary { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
.px-stat {
    display: flex; align-items: center; gap: 9px; background: white;
    border: 1px solid #e2e8f0; border-radius: 12px; padding: 9px 15px;
    font-size: 12px; color: #64748b; font-weight: 600;
}
.px-stat strong { font-size: 15px; color: #0f172a; font-weight: 800; }

/* Groups + rows */
.px-group { background: white; border: 1px solid #e2e8f0; border-radius: 14px; margin-bottom: 12px; overflow: hidden; }
.px-group-head {
    display: flex; align-items: center; gap: 8px; padding: 10px 16px;
    background: #f8fafc; border-bottom: 1px solid #f1f5f9;
    font-size: 13px; font-weight: 800; color: #334155;
}
.px-group-head .count { margin-inline-start: auto; background: #eef2f7; color: #475569; border-radius: 20px; font-size: 11px; font-weight: 800; padding: 1px 10px; }
.px-drop { display: flex; flex-direction: column; gap: 8px; padding: 10px; min-height: 40px; }
.px-drop.drag-over { background: #ecfdf5; outline: 2px dashed #059669; outline-offset: -2px; border-radius: 10px; }
.px-item {
    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;
    padding: 10px 12px; display: flex; gap: 9px; align-items: flex-start; cursor: grab;
}
.px-item:active { cursor: grabbing; }
.px-item.dragging { opacity: .45; }
.px-item.is-done { opacity: .66; }
.px-item.is-done .pw-item-title { text-decoration: line-through; }
.pw-grip { color: #cbd5e1; font-size: 14px; cursor: grab; flex-shrink: 0; margin-top: 2px; }
.pw-item-main { flex: 1; min-width: 0; }
.pw-item-title { font-size: 13.5px; font-weight: 800; color: #0f172a; margin: 0 0 5px; }
.pw-item-meta { display: flex; flex-wrap: wrap; gap: 5px; }
.pw-chip {
    font-size: 10.5px; font-weight: 700; color: #475569; background: #eef2f7;
    border-radius: 12px; padding: 2px 9px; display: inline-flex; align-items: center; gap: 4px;
}
.pw-chip.project { background: #ede9fe; color: #5b21b6; }
.pw-chip.task { background: #dbeafe; color: #1d4ed8; }
.pw-chip.standalone { background: #fef3c7; color: #92400e; }
.pw-chip.actual { background: #e0f2fe; color: #0369a1; }
.pw-chip.running { background: #fee2e2; color: #b91c1c; }
.pw-chip.exec-completed { background: #dcfce7; color: #15803d; }
.pw-chip.exec-in_progress { background: #dbeafe; color: #1d4ed8; }
.pw-chip.exec-partial { background: #fef3c7; color: #92400e; }
.pw-chip.exec-not_started { background: #f1f5f9; color: #64748b; }
.pw-exec-note { font-size: 11px; color: #94a3b8; margin: 4px 0 0; }
.pw-item-actions { display: flex; gap: 5px; flex-shrink: 0; }
.pw-mini-btn {
    width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid #e2e8f0; border-radius: 8px; background: white; color: #64748b;
    font-size: 13px; cursor: pointer; text-decoration: none;
}
.pw-mini-btn:hover { border-color: #059669; color: #059669; }
.pw-mini-btn.danger:hover { border-color: #fca5a5; color: #dc2626; }
.px-empty { padding: 22px; text-align: center; color: #94a3b8; font-size: 12.5px; }

/* Off-plan card */
.px-offplan { background: white; border: 1px solid #e2e8f0; border-radius: 14px; margin-bottom: 16px; overflow: hidden; }
.px-offplan-head { padding: 10px 16px; background: #f8fafc; border-bottom: 1px solid #f1f5f9; font-size: 13px; font-weight: 800; color: #334155; display: flex; align-items: center; gap: 8px; }
.px-offplan-body { padding: 14px 16px; }
.cu-label { display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 5px; }
.cu-input, .cu-select, .cu-textarea {
    width: 100%; border: 1.5px solid #e2e8f0; border-radius: 9px;
    padding: 8px 12px; font-size: 13px; color: #0f172a; background: white;
}
.cu-input:focus, .cu-select:focus, .cu-textarea:focus { outline: none; border-color: #059669; box-shadow: 0 0 0 3px rgba(5,150,105,.14); }
.pw-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
@media(max-width:500px) { .pw-row { grid-template-columns: 1fr; } }
.pw-field { margin-bottom: 12px; }
.cu-btn-save {
    padding: 8px 20px; background: linear-gradient(135deg,#059669,#0d9488);
    border: none; color: #fff; border-radius: 9px; font-size: 13px; font-weight: 700; cursor: pointer;
}
.cu-btn-save:hover { filter: brightness(1.07); }

/* Modal (shared look with week board) */
.pw-modal-backdrop {
    position: fixed; inset: 0; background: rgba(15,23,42,.5); z-index: 1050;
    display: flex; align-items: flex-start; justify-content: center;
    padding: 40px 14px; overflow-y: auto;
}
.pw-modal-backdrop[hidden] { display: none; }
.pw-modal { background: white; border-radius: 16px; width: 100%; max-width: 480px; overflow: hidden; animation: pwPop .16s ease; }
@keyframes pwPop { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: none; } }
.pw-modal-head {
    padding: 13px 18px; background: linear-gradient(135deg, #f0fdf4, #ecfeff);
    border-bottom: 1px solid #e2e8f0; font-size: 14px; font-weight: 800; color: #0f172a;
    display: flex; align-items: center; gap: 8px;
}
.pw-modal-head button { margin-inline-start: auto; border: none; background: none; font-size: 16px; color: #94a3b8; cursor: pointer; }
.pw-modal-body { padding: 18px; }
</style>
@endpush

@section('content')
<div class="main-content">

    <div class="pe-hero">
        <div class="pe-hero-top">
            <div class="pe-hero-ico"><i class="bi bi-sun"></i></div>
            <div>
                <h1 class="pe-hero-title">{{ __('Daily Execution') }}</h1>
                <p class="pe-hero-sub">{{ __('Work through today’s plan — in any order, at your own pace') }}</p>
            </div>
        </div>
        <div class="pe-hero-week">
            <span class="pe-hero-range"><i class="bi bi-calendar-day"></i> {{ $dayLabel }}</span>
            @if($isToday)
                <span class="pe-week-badge">{{ __('Today') }}</span>
            @endif
            <div class="pe-hero-nav">
                <a class="pe-glass-btn" href="{{ route('plans.day.index', ['date' => $prevDay->toDateString()]) }}">
                    <i class="bi bi-chevron-left"></i> {{ __('Prev day') }}
                </a>
                @unless($isToday)
                    <a class="pe-glass-btn solid" href="{{ route('plans.day.index') }}">{{ __('Today') }}</a>
                @endunless
                <a class="pe-glass-btn" href="{{ route('plans.day.index', ['date' => $nextDay->toDateString()]) }}">
                    {{ __('Next day') }} <i class="bi bi-chevron-right"></i>
                </a>
                <a class="pe-glass-btn" href="{{ route('plans.week.index', ['weekStart' => $weekStart->toDateString()]) }}">
                    <i class="bi bi-calendar-week"></i> {{ __('Weekly Planning') }}
                </a>
                <a class="pe-glass-btn" href="{{ route('plans.needs.index') }}">
                    <i class="bi bi-exclamation-circle"></i> {{ __('Needs Attention') }}
                </a>
            </div>
        </div>
    </div>

    @if($isPast && $pendingPastCount > 0)
        <div class="px-banner">
            <i class="bi bi-exclamation-triangle"></i>
            {{ __(':count unfinished activities from earlier days still need a decision.', ['count' => app_num($pendingPastCount)]) }}
            <a href="{{ route('plans.needs.index') }}">{{ __('Review now') }}</a>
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
                <button type="submit" class="tl-notice-btn">{{ __('Unmark') }}</button>
            </form>
        </div>
    @endif

    @if(!$plan)
        <div class="px-group"><div class="px-empty">
            {{ __('No weekly plan covers this date yet.') }}
            <a href="{{ route('plans.week.index', ['weekStart' => $weekStart->toDateString()]) }}">{{ __('Open weekly planning') }}</a>
        </div></div>
    @else
        <div class="px-summary">
            <div class="px-stat"><i class="bi bi-list-check" style="color:#059669;"></i> <strong>{{ app_num($items->count()) }}</strong> {{ __('activities') }}</div>
            <div class="px-stat"><i class="bi bi-stopwatch" style="color:#2563eb;"></i> <strong>{{ app_num(\App\Models\TimeEntry::formatDuration($actualSeconds)) }}</strong> {{ __('tracked') }}</div>
            @if($actualQuantity > 0)
                <div class="px-stat"><i class="bi bi-journal-check" style="color:#0369a1;"></i> <strong>{{ app_num(rtrim(rtrim(number_format($actualQuantity, 2, '.', ''), '0'), '.')) }}</strong> {{ __('recorded') }}</div>
            @endif
        </div>

        @forelse($groups as $group)
            <section class="px-group">
                <div class="px-group-head">
                    <i class="bi {{ $group['icon'] }}" style="color:{{ $group['color'] }};"></i>
                    {{ $group['label'] }}
                    <span class="count">{{ app_num($group['items']->count()) }}</span>
                </div>
                <div class="px-drop" data-date="{{ $day->toDateString() }}" data-period="{{ $group['key'] ?? '' }}">
                    @foreach($group['items'] as $item)
                        @include('plans.day._row', ['item' => $item])
                    @endforeach
                </div>
            </section>
        @empty
            <div class="px-group"><div class="px-empty">{{ __('Nothing allocated for this day yet.') }}</div></div>
        @endforelse

        {{-- Work outside the plan --}}
        <section class="px-offplan">
            <div class="px-offplan-head"><i class="bi bi-plus-circle" style="color:#059669;"></i> {{ __('Record work outside the plan') }}
                <button type="button" class="pw-mini-btn" data-bundle-pick data-date="{{ $day->toDateString() }}" style="margin-inline-start:auto;width:auto;padding:0 12px;height:44px;" title="{{ __('Study bundle') }}" aria-label="{{ __('Study bundle') }}">📦 {{ __('Bundle') }}</button>
            </div>
            <div class="px-offplan-body">
                <div class="pw-row">
                    <div class="pw-field">
                        <label class="cu-label" for="opTimeDesc">{{ __('What did you work on?') }}</label>
                        <input type="text" id="opTimeDesc" class="cu-input" maxlength="500" placeholder="{{ __('e.g. Extra study session') }}">
                    </div>
                    <div class="pw-field">
                        <label class="cu-label">{{ __('How long? (minutes)') }}</label>
                        <div style="display:flex;gap:6px;">
                            <input type="number" id="opTimeMin" class="cu-input" min="1" max="1440" placeholder="45">
                            <button type="button" class="cu-btn-save" id="opTimeSave">{{ __('Save time') }}</button>
                        </div>
                    </div>
                </div>
                <div class="pw-row">
                    <div class="pw-field" style="margin-bottom:0;">
                        <label class="cu-label" for="opQtyTitle">{{ __('What did you complete?') }}</label>
                        <input type="text" id="opQtyTitle" class="cu-input" maxlength="255" placeholder="{{ __('e.g. Chapter 4') }}">
                    </div>
                    <div class="pw-field" style="margin-bottom:0;">
                        <label class="cu-label">{{ __('Amount') }}</label>
                        <div style="display:flex;gap:6px;">
                            <input type="number" id="opQtyAmt" class="cu-input" step="0.01" min="0" placeholder="20">
                            <input type="text" id="opQtyUnit" class="cu-input" maxlength="30" placeholder="{{ __('pages') }}" style="max-width:96px;">
                            <button type="button" class="cu-btn-save" id="opQtySave">{{ __('Save') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endif

</div>

{{-- Execution modal --}}
<div class="pw-modal-backdrop" id="pxModal" hidden>
    <div class="pw-modal" role="dialog" aria-modal="true">
        <div class="pw-modal-head">
            <i class="bi bi-journal-plus"></i>
            <span id="pxModalTitle">{{ __('Log actual work') }}</span>
            <button type="button" data-close><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="pw-modal-body">
            <div class="pw-field" id="pxStatusWrap">
                <label class="cu-label" for="pxStatus">{{ __('Execution state') }}</label>
                <select id="pxStatus" class="cu-select">
                    <option value="not_started">{{ __('Not started') }}</option>
                    <option value="in_progress">{{ __('In progress') }}</option>
                    <option value="partial">{{ __('Partially done') }}</option>
                    <option value="completed">{{ __('Completed') }}</option>
                </select>
                <p class="cu-hint" id="pxStatusHint" style="font-size:11px;color:#94a3b8;margin-top:4px;"></p>
            </div>
            <div class="pw-row">
                <div class="pw-field">
                    <label class="cu-label" for="pxMinutes">{{ __('Actual minutes') }}</label>
                    <input type="number" id="pxMinutes" class="cu-input" min="1" max="1440" placeholder="45">
                </div>
                <div class="pw-field">
                    <label class="cu-label" for="pxQty">{{ __('Actual quantity') }}</label>
                    <div style="display:flex;gap:6px;">
                        <input type="number" id="pxQty" class="cu-input" step="0.01" min="0.01" placeholder="20" style="flex:1;">
                        <input type="text" id="pxQtyUnit" class="cu-input" maxlength="30" placeholder="{{ __('pages') }}" style="max-width:90px;">
                    </div>
                </div>
            </div>
            <div class="pw-field">
                <label class="cu-label" for="pxNote">{{ __('Note') }}</label>
                <textarea id="pxNote" class="cu-textarea" rows="2" maxlength="2000" style="width:100%;border:1.5px solid #e2e8f0;border-radius:9px;padding:8px 12px;font-size:13px;"></textarea>
            </div>
            <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px;">
                <button type="button" class="pw-mini-btn" data-close style="width:auto;padding:8px 16px;height:auto;">{{ __('Cancel') }}</button>
                <button type="button" id="pxSave" class="cu-btn-save">{{ __('Save') }}</button>
            </div>
        </div>
    </div>
</div>
@include('plans.bundles._finish-modal')
@include('plans.bundles._picker-modal')
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var board = document.querySelector('.main-content');
    if (!board || !document.querySelector('[data-item]') && !document.getElementById('opTimeSave')) {
        // Still wire off-plan forms even when the day has no items.
    }
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    function post(url, data) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(data),
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }
    function del(url) {
        return fetch(url, {
            method: 'DELETE',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }
    var failMsg = @json(__('Something went wrong. Please try again.'));

    function toast(msg) {
        var t = document.getElementById('pxToast');
        if (!t) {
            t = document.createElement('div');
            t.id = 'pxToast';
            t.setAttribute('role', 'status');
            t.style.cssText = 'position:fixed;bottom:18px;left:50%;transform:translateX(-50%);z-index:120;background:#0f172a;color:#fff;font-size:12.5px;font-weight:700;padding:10px 16px;border-radius:10px;box-shadow:0 8px 24px rgba(2,6,23,.25);max-width:90vw;';
            document.body.appendChild(t);
        }
        t.textContent = msg;
        t.hidden = false;
        clearTimeout(t._h);
        t._h = setTimeout(function () { t.hidden = true; }, 2000);
    }

    /* ── Reorder (same group) via drag ── */
    var dragged = null;
    document.querySelectorAll('.px-drop').forEach(function (zone) {
        zone.addEventListener('dragstart', function (e) {
            var card = e.target.closest('[data-item]');
            if (!card) return;
            dragged = card;
            card.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', card.dataset.id); } catch (_) {}
        });
        zone.addEventListener('dragend', function () {
            if (dragged) dragged.classList.remove('dragging');
            dragged = null;
            document.querySelectorAll('.px-drop.drag-over').forEach(function (el) { el.classList.remove('drag-over'); });
        });
        zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.classList.add('drag-over'); });
        zone.addEventListener('dragleave', function () { zone.classList.remove('drag-over'); });
        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            zone.classList.remove('drag-over');
            if (!dragged) return;
            zone.appendChild(dragged);
            var ids = Array.prototype.map.call(zone.querySelectorAll('[data-item]'), function (el, i) {
                return { id: parseInt(el.dataset.id, 10), sort_order: i };
            });
            if (!ids.length) return;
            post(@json(route('plans.items.reorder')), { items: ids }).then(function (res) {
                if (!res.body.ok) { alert(failMsg); window.location.reload(); }
            });
        });
    });

    /* ── Card actions ── */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-action]');
        if (!btn) return;
        var card = btn.closest('[data-item]');
        var id = card.dataset.id;

        if (btn.dataset.action === 'delete') {
            (async function () {
                var ok = (typeof confirmSwal === 'function') ? await confirmSwal(@json(__('Remove this allocation? The task itself stays untouched.')), { isDelete: true }) : confirm(@json(__('Remove this allocation? The task itself stays untouched.')));
                if (!ok) return;
                del(@json(route('plans.items.destroy', ['item' => '__ID__'])).replace('__ID__', id)).then(function (res) {
                    if (!res.body.ok) { toast(@json(__('Something went wrong. Please try again.'))); return; }
                    card.remove();
                    toast(@json(__('Removed.')));
                });
            })();
            return;
        }
        if (btn.dataset.action === 'timer') {
            post(@json(route('plans.items.timer', ['item' => '__ID__'])).replace('__ID__', id), {}).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                window.location.reload();
            });
            return;
        }
        if (btn.dataset.action === 'log') {
            openExecModal(card);
        }
    });

    /* ── Execution modal ── */
    var execModal = document.getElementById('pxModal');
    var execItemId = null;
    var execIsStandalone = true;
    var statusSel = document.getElementById('pxStatus');
    var statusWrap = document.getElementById('pxStatusWrap');
    var statusHint = document.getElementById('pxStatusHint');
    function openExecModal(card) {
        execItemId = card.dataset.id;
        execIsStandalone = card.dataset.standalone === '1';
        statusSel.value = card.dataset.execution || 'not_started';
        document.getElementById('pxMinutes').value = '';
        document.getElementById('pxQty').value = '';
        document.getElementById('pxQtyUnit').value = '';
        document.getElementById('pxNote').value = '';
        if (execIsStandalone) {
            statusWrap.style.display = '';
            statusHint.textContent = '';
        } else {
            statusWrap.style.display = '';
            statusHint.textContent = @json(__('Task-linked activities follow the task status. You can still record actual time and quantity.'));
        }
        execModal.hidden = false;
    }
    execModal.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', function () { execModal.hidden = true; }); });
    execModal.addEventListener('click', function (e) { if (e.target === execModal) execModal.hidden = true; });
    document.getElementById('pxSave').addEventListener('click', function () {
        var payload = {
            actual_minutes: document.getElementById('pxMinutes').value === '' ? null : parseInt(document.getElementById('pxMinutes').value, 10),
            actual_quantity: document.getElementById('pxQty').value === '' ? null : parseFloat(document.getElementById('pxQty').value),
            quantity_unit: document.getElementById('pxQtyUnit').value === '' ? null : document.getElementById('pxQtyUnit').value,
            note: document.getElementById('pxNote').value === '' ? null : document.getElementById('pxNote').value,
        };
        if (execIsStandalone) payload.execution_status = statusSel.value;
        post(@json(route('plans.items.execution', ['item' => '__ID__'])).replace('__ID__', execItemId), payload).then(function (res) {
            if (!res.body.ok) { alert(failMsg); return; }
            window.location.reload();
        });
    });

    /* ── Off-plan quick records ── */
    var opTimeSave = document.getElementById('opTimeSave');
    if (opTimeSave) {
        opTimeSave.addEventListener('click', function () {
            var mins = parseInt(document.getElementById('opTimeMin').value, 10);
            if (!mins || mins < 1) { alert(@json(__('Enter a valid duration first.'))); return; }
            var end = new Date();
            var start = new Date(end.getTime() - mins * 60000);
            function iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0') + ' ' + String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0') + ':00'; }
            post(@json(route('plans.day.time')), {
                description: document.getElementById('opTimeDesc').value || null,
                started_at: iso(start),
                ended_at: iso(end),
            }).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                window.location.reload();
            });
        });
        document.getElementById('opQtySave').addEventListener('click', function () {
            var title = document.getElementById('opQtyTitle').value.trim();
            if (!title) { alert(@json(__('Enter a title first.'))); return; }
            post(@json(route('plans.day.daylog')), {
                title: title,
                amount: document.getElementById('opQtyAmt').value === '' ? null : parseFloat(document.getElementById('opQtyAmt').value),
                amount_unit: document.getElementById('opQtyUnit').value === '' ? null : document.getElementById('opQtyUnit').value,
                date: @json($plan ? $day->toDateString() : null) || undefined,
            }).then(function (res) {
                if (!res.body.ok) { alert(failMsg); return; }
                window.location.reload();
            });
        });
    }
});
</script>
@endpush
