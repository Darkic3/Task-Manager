@extends('layouts.app')

@section('title', __('Needs Attention'))

@push('styles')
<style>
.main-content { padding: 18px 20px 60px; background: #f8fafc; min-height: 100vh; }
.pe-hero {
    background: linear-gradient(135deg, #b45309 0%, #d97706 55%, #ea580c 100%);
    border-radius: 16px; padding: 20px 24px; margin-bottom: 16px;
    position: relative; overflow: hidden; color: #fff;
    box-shadow: 0 8px 20px rgba(180,83,9,.25);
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
.pe-hero-nav { display: flex; gap: 6px; margin-inline-start: auto; flex-wrap: wrap; position: relative; z-index: 1; }
.pe-glass-btn {
    padding: 6px 13px; border-radius: 8px; font-size: 12px; font-weight: 700;
    color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;
    background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.3); white-space: nowrap;
}
.pe-glass-btn:hover { background: rgba(255,255,255,.28); color: #fff; }
.na-list { display: flex; flex-direction: column; gap: 10px; }
.na-card {
    background: white; border: 1px solid #e2e8f0; border-radius: 14px;
    padding: 13px 16px; border-inline-start: 4px solid #f59e0b;
}
.na-card-top { display: flex; align-items: flex-start; gap: 10px; flex-wrap: wrap; }
.na-card-main { flex: 1; min-width: 220px; }
.na-title { font-size: 14px; font-weight: 800; color: #0f172a; margin: 0 0 3px; }
.na-meta { display: flex; flex-wrap: wrap; gap: 5px; font-size: 11px; color: #64748b; }
.na-chip {
    font-size: 10.5px; font-weight: 700; background: #eef2f7; color: #475569;
    border-radius: 12px; padding: 2px 9px; display: inline-flex; align-items: center; gap: 4px;
}
.na-chip.age { background: #fef3c7; color: #92400e; }
.na-chip.done { background: #dcfce7; color: #15803d; }
.na-actions { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
.na-btn {
    font-size: 12px; font-weight: 700; border-radius: 8px; padding: 6px 13px;
    border: 1px solid #e2e8f0; background: white; color: #334155; cursor: pointer;
    display: inline-flex; align-items: center; gap: 5px; text-decoration: none;
}
.na-btn:hover { border-color: #059669; color: #059669; }
.na-btn.warn:hover { border-color: #d97706; color: #b45309; }
.na-btn.danger:hover { border-color: #fca5a5; color: #dc2626; }
.na-resched {
    display: none; gap: 8px; flex-wrap: wrap; margin-top: 10px;
    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px;
}
.na-resched.open { display: flex; }
.na-resched input, .na-resched select {
    border: 1.5px solid #e2e8f0; border-radius: 8px; padding: 6px 10px; font-size: 12.5px; background: white;
}
.na-empty {
    background: white; border: 1.5px dashed #cbd5e1; border-radius: 14px;
    padding: 36px 16px; text-align: center; color: #94a3b8; font-size: 13px;
}
.na-empty .ico {
    width: 56px; height: 56px; margin: 0 auto 10px; border-radius: 18px;
    background: linear-gradient(135deg, #f0fdf4, #ccfbf1);
    display: flex; align-items: center; justify-content: center;
    font-size: 26px; color: #059669;
}
</style>
@endpush

@section('content')
<div class="main-content">

    <div class="pe-hero">
        <div class="pe-hero-top">
            <div class="pe-hero-ico"><i class="bi bi-exclamation-circle"></i></div>
            <div>
                <h1 class="pe-hero-title">{{ __('Needs Attention') }}</h1>
                <p class="pe-hero-sub">{{ __('Unfinished allocations stay here until you decide — nothing moves automatically') }}</p>
            </div>
            <div class="pe-hero-nav">
                <a class="pe-glass-btn" href="{{ route('planner.index', ['view' => 'day']) }}"><i class="bi bi-sun"></i> {{ __('Daily Execution') }}</a>
                <a class="pe-glass-btn" href="{{ route('plans.week.index') }}"><i class="bi bi-calendar-week"></i> {{ __('Weekly Planning') }}</a>
            </div>
        </div>
    </div>

    @if($items->isEmpty())
        <div class="na-empty">
            <div class="ico"><i class="bi bi-check2-all"></i></div>
            {{ __('All clear — no unresolved activities.') }}
        </div>
    @else
        <div class="na-list" id="naList">
            @foreach($items as $item)
                @php
                    $age = (int) $today->diffInDays($item->date, true);
                    $exec = $item->executionState();
                    $linkedSeconds = (int) $item->timeEntries->where('status', \App\Models\TimeEntry::STATUS_STOPPED)->sum('duration_seconds');
                    $linkedQty = (float) $item->dayLogs->sum('amount');
                @endphp
                <div class="na-card" data-item="{{ $item->id }}">
                    <div class="na-card-top">
                        <div class="na-card-main">
                            <p class="na-title">{{ $item->task?->title ?? $item->title }}</p>
                            <div class="na-meta">
                                <span class="na-chip age"><i class="bi bi-hourglass-split"></i> {{ __(':n days overdue', ['n' => app_num($age)]) }}</span>
                                <span class="na-chip"><i class="bi bi-calendar3"></i> {{ app_date($item->date) }}</span>
                                @if($item->period)
                                    <span class="na-chip">{{ $item->period }}</span>
                                @endif
                                @if($item->task?->project)
                                    <span class="na-chip"><i class="bi bi-folder"></i> {{ $item->task->project->name }}</span>
                                @endif
                                <span class="na-chip">{{ $exec['label'] }}</span>
                                @if($linkedSeconds > 0)
                                    <span class="na-chip"><i class="bi bi-clock"></i> {{ \App\Models\TimeEntry::formatDuration($linkedSeconds) }}</span>
                                @endif
                                @if($linkedQty > 0)
                                    <span class="na-chip"><i class="bi bi-journal-check"></i> {{ app_num(rtrim(rtrim(number_format($linkedQty, 2, '.', ''), '0'), '.')) }}</span>
                                @endif
                                @if($exec['key'] === 'completed' || ($item->task && $item->task->status === 'completed'))
                                    <span class="na-chip done"><i class="bi bi-check2-circle"></i> {{ __('Done but undecided') }}</span>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="na-actions">
                        <button type="button" class="na-btn" data-toggle-resched><i class="bi bi-calendar-arrow-up"></i> {{ __('Reschedule') }}</button>
                        <button type="button" class="na-btn warn" data-decide="backlog"><i class="bi bi-inboxes"></i> {{ __('Backlog') }}</button>
                        <button type="button" class="na-btn danger" data-decide="cancel"><i class="bi bi-x-circle"></i> {{ __('Cancel') }}</button>
                    </div>
                    <div class="na-resched">
                        <input type="date" data-f="date" value="{{ $item->date->toDateString() }}">
                        <select data-f="period">
                            <option value="">{{ __('Anytime') }}</option>
                            @foreach(config('routines.periods', []) as $pkey => $pmeta)
                                <option value="{{ $pkey }}" {{ $item->period === $pkey ? 'selected' : '' }}>{{ __($pmeta['label'] ?? $pkey) }}</option>
                            @endforeach
                        </select>
                        <input type="text" data-f="reason" maxlength="2000" placeholder="{{ __('Reason (optional)') }}" style="flex:1;min-width:160px;">
                        <button type="button" class="na-btn" data-confirm-resched><i class="bi bi-check-lg"></i> {{ __('Move') }}</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var list = document.getElementById('naList');
    if (!list) return;
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var failMsg = @json(__('Something went wrong. Please try again.'));

    function toast(msg) {
        var t = document.getElementById('naToast');
        if (!t) {
            t = document.createElement('div');
            t.id = 'naToast';
            t.setAttribute('role', 'status');
            t.style.cssText = 'position:fixed;bottom:18px;inset-inline:0;margin:0 auto;width:max-content;max-width:90vw;background:#0f172a;color:#fff;font-size:12.5px;font-weight:700;padding:10px 16px;border-radius:10px;z-index:120;box-shadow:0 8px 24px rgba(2,6,23,.25);';
            document.body.appendChild(t);
        }
        t.textContent = msg;
        t.hidden = false;
        clearTimeout(t._h);
        t._h = setTimeout(function () { t.hidden = true; }, 2000);
    }

    function post(url, data) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(data || {}),
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    list.addEventListener('click', function (e) {
        var card = e.target.closest('[data-item]');
        if (!card) return;
        var id = card.dataset.item;

        var toggler = e.target.closest('[data-toggle-resched]');
        if (toggler) {
            card.querySelector('.na-resched').classList.toggle('open');
            return;
        }

        var decider = e.target.closest('[data-decide]');
        if (decider) {
            var action = decider.dataset.decide;
            var msg = action === 'backlog'
                ? @json(__('Keep this activity in the backlog?'))
                : @json(__('Cancel this allocation? History is preserved.'));
            (async function () {
                var ok = (typeof confirmSwal === 'function') ? await confirmSwal(msg, { isDelete: true }) : confirm(msg);
                if (!ok) return;
                var url = action === 'backlog'
                    ? @json(route('plans.needs.backlog', ['item' => '__ID__'])).replace('__ID__', id)
                    : @json(route('plans.needs.cancel', ['item' => '__ID__'])).replace('__ID__', id);
                post(url, {}).then(function (res) {
                    if (!res.body.ok) { toast(failMsg); return; }
                    card.remove();
                    if (!list.querySelector('[data-item]')) window.location.reload();
                    else toast(@json(__('Done.')));
                });
            })();
            return;
        }

        var mover = e.target.closest('[data-confirm-resched]');
        if (mover) {
            var box = card.querySelector('.na-resched');
            post(@json(route('plans.items.move', ['item' => '__ID__'])).replace('__ID__', id), {
                date: box.querySelector('[data-f="date"]').value,
                period: box.querySelector('[data-f="period"]').value === '' ? null : box.querySelector('[data-f="period"]').value,
                move_type: 'carry',
                reason: box.querySelector('[data-f="reason"]').value || null,
            }).then(function (res) {
                if (!res.body.ok) { toast(failMsg); return; }
                card.remove();
                if (!list.querySelector('[data-item]')) window.location.reload();
                else toast(@json(__('Moved.')));
            });
        }
    });
});
</script>
@endpush
