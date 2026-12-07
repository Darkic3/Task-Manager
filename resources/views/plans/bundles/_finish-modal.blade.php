{{-- K2 bundle finish sheet: bottom-sheet on mobile, modal on desktop. One primary action. --}}
<div class="pw-modal-backdrop" id="bundleFinishBackdrop" hidden>
    <div class="pw-modal" role="dialog" aria-modal="true" aria-labelledby="bundleFinishTitle" style="max-width:560px;">
        <div class="pw-modal-head" style="position:sticky;top:0;z-index:2;">
            <i class="bi bi-flag" aria-hidden="true"></i>
            <span id="bundleFinishTitle">{{ __('Finish session') }}</span>
            <button type="button" data-bundle-close aria-label="{{ __('Close') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="pw-modal-body" id="bundleFinishBody">
            <p class="cu-hint" id="bundleFinishMeta" style="font-variant-numeric:tabular-nums;"></p>
            <div style="display:flex;gap:8px;margin-bottom:10px;">
                <button type="button" id="bundleAllDone" class="cu-btn-save" style="flex:1;padding:10px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-weight:800;min-height:44px;cursor:pointer;">{{ __('Did all of it') }}</button>
                <button type="button" id="bundleSomeDone" class="pw-add-btn" style="flex:1;min-height:44px;">{{ __('Did part of it') }}</button>
            </div>
            <div class="pw-field">
                <label class="cu-label" for="bundleDuration">{{ __('Duration (minutes)') }}</label>
                <input type="number" id="bundleDuration" class="cu-input" min="1" max="1440" inputmode="numeric">
            </div>
            <div class="pw-field">
                <label class="cu-label" for="bundleTotalPages">{{ __('Total pages read') }}</label>
                <input type="number" id="bundleTotalPages" class="cu-input" step="0.1" min="0" inputmode="decimal">
                <button type="button" id="bundlePerMemberToggle" style="border:none;background:none;color:#047857;font-weight:800;cursor:pointer;padding:8px 0;min-height:44px;">{{ __('Details per member') }}</button>
            </div>
            <div id="bundleFinishMembers" style="display:flex;flex-direction:column;gap:6px;margin-bottom:8px;"></div>
            <div class="pw-field">
                <span class="cu-label">{{ __('Activity') }}</span>
                <div id="bundleActivityChips" style="display:flex;gap:6px;flex-wrap:wrap;">
                    @foreach(['reading' => __('Study'), 'review' => __('Review'), 'test_analysis' => __('Test analysis'), 'memorization' => __('Memorization')] as $k => $lbl)
                        <button type="button" data-act="{{ $k }}" class="pw-crumb" style="min-height:44px;">{{ $lbl }}</button>
                    @endforeach
                </div>
            </div>
            <div class="pw-field" id="bundleRemainderWrap">
                <span class="cu-label">{{ __('Leftovers') }}</span>
                <p class="cu-hint" id="bundleRemainderSummary"></p>
                <div style="display:flex;gap:6px;flex-wrap:wrap;" role="radiogroup" aria-label="{{ __('Leftovers') }}">
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="bundleRem" value="tomorrow_same_zone" checked style="accent-color:#059669;min-width:20px;min-height:20px;"> {{ __('Tomorrow, same slot') }}</label>
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="bundleRem" value="today_other" style="accent-color:#059669;min-width:20px;min-height:20px;"> {{ __('Today, another slot') }}</label>
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="bundleRem" value="later" style="accent-color:#059669;min-width:20px;min-height:20px;"> {{ __('Later (no plan)') }}</label>
                </div>
            </div>
            <div class="pw-form-error" id="bundleFinishError" role="alert" hidden>
                <i class="bi bi-info-circle" aria-hidden="true"></i><span id="bundleFinishErrorText"></span>
                <button type="button" id="bundleFinishRetry">{{ __('Retry') }}</button>
            </div>
        </div>
        <div class="pw-modal-foot" style="position:sticky;bottom:0;background:#fff;border-top:1px solid #e2e8f0;padding:12px 18px calc(12px + env(safe-area-inset-bottom));display:flex;gap:8px;">
            <button type="button" class="pw-add-btn" data-bundle-close style="flex:1;min-height:44px;">{{ __('Later') }}</button>
            <button type="button" id="bundleFinishSave" class="cu-btn-save" style="flex:2;padding:10px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-weight:800;min-height:44px;cursor:pointer;">{{ __('Save') }}</button>
        </div>
    </div>
</div>
<script>
(function () {
    if (window.__bundleFinishWired) return;
    window.__bundleFinishWired = true;
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    var L = { min: @json(__('min')), left: @json(__('left')), saved: @json(__('Saved')), error: @json(__('Error')) };
    var backdrop = document.getElementById('bundleFinishBackdrop');
    if (!backdrop) return;
    var state = { itemId: null, members: [], duration: 0, key: null, activity: localStorage.getItem('bundle-act') || 'reading' };
    function post(url, data) {
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(data) })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }
    function openFinish(itemId) {
        state.itemId = itemId;
        state.key = 'k2-' + itemId + '-' + Date.now();
        backdrop.hidden = false;
        document.getElementById('bundleFinishError').hidden = true;
        fetch('/plans/bundles/' + itemId, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j.ok) return;
            state.members = (j.members || []).map(function (m) { return { task_id: m.task_id, title: m.title, planned: m.planned_quantity, unit: m.unit, state: (m.status === 'done' ? 'done' : 'pending'), qty: null }; });
            state.duration = Math.max(1, Math.round((j.stopped_seconds || 0) / 60));
            document.getElementById('bundleDuration').value = state.duration;
            document.getElementById('bundleFinishMeta').textContent = j.item.title + ' · ' + state.duration + ' ' + L.min;
            paintActivity();
            renderMembers();
        });
        setTimeout(function () { document.getElementById('bundleFinishSave').focus(); }, 50);
    }
    function closeFinish() { backdrop.hidden = true; }
    window.openBundleFinish = openFinish;
    backdrop.addEventListener('click', function (e) { if (e.target === backdrop || e.target.closest('[data-bundle-close]')) closeFinish(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !backdrop.hidden) closeFinish(); });
    document.getElementById('bundleAllDone').addEventListener('click', function () {
        state.members.forEach(function (m) { m.state = 'done'; m.qty = null; });
        renderMembers();
    });
    document.getElementById('bundleSomeDone').addEventListener('click', function () {
        state.members.forEach(function (m) { if (m.state === 'pending') m.state = 'skipped'; });
        renderMembers();
    });
    function paintActivity() {
        document.querySelectorAll('#bundleActivityChips [data-act]').forEach(function (b) {
            b.classList.toggle('is-current', b.dataset.act === state.activity);
        });
    }
    document.querySelectorAll('#bundleActivityChips [data-act]').forEach(function (b) {
        b.addEventListener('click', function () {
            state.activity = b.dataset.act;
            try { localStorage.setItem('bundle-act', state.activity); } catch (_) {}
            paintActivity();
        });
    });
    function renderMembers() {
        var box = document.getElementById('bundleFinishMembers');
        box.innerHTML = '';
        var left = 0;
        state.members.forEach(function (m, i) {
            if (m.state !== 'done') left++;
            var row = document.createElement('div');
            row.style.cssText = 'border:1px solid #e2e8f0;border-radius:10px;padding:8px;display:flex;gap:6px;align-items:center;background:#fff;';
            row.innerHTML = '<div style="flex:1;min-width:0;"><div class="t" style="font-size:12.5px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div></div>' +
                '<button type="button" data-s="done" style="min-width:44px;min-height:44px;border-radius:8px;border:1.5px solid #e2e8f0;background:#fff;">✓</button>' +
                '<button type="button" data-s="partial" style="min-width:44px;min-height:44px;border-radius:8px;border:1.5px solid #e2e8f0;background:#fff;">½</button>' +
                '<button type="button" data-s="skipped" style="min-width:44px;min-height:44px;border-radius:8px;border:1.5px solid #e2e8f0;background:#fff;">–</button>' +
                '<input type="number" step="0.1" min="0" inputmode="decimal" aria-label="qty" style="width:76px;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px;min-height:44px;display:none;">';
            row.querySelector('.t').textContent = m.title;
            var btns = row.querySelectorAll('button');
            btns.forEach(function (b) {
                var on = b.dataset.s === (m.state === 'pending' ? 'skipped' : m.state);
                b.style.background = on ? '#ecfdf5' : '#fff';
                b.style.borderColor = on ? '#059669' : '#e2e8f0';
                b.addEventListener('click', function () { m.state = b.dataset.s; if (m.state !== 'partial') m.qty = null; renderMembers(); });
            });
            var qi = row.querySelector('input');
            if (m.state === 'partial') {
                qi.style.display = '';
                qi.value = (m.qty !== null && m.qty !== undefined) ? m.qty : '';
                qi.addEventListener('input', function () { m.qty = qi.value === '' ? null : parseFloat(qi.value); });
            }
            box.appendChild(row);
        });
        document.getElementById('bundleRemainderSummary').textContent = left ? (left + ' ' + L.left) : '';
        document.getElementById('bundleRemainderWrap').style.display = left ? '' : 'none';
    }
    document.getElementById('bundleFinishSave').addEventListener('click', function () {
        var err = document.getElementById('bundleFinishError');
        err.hidden = true;
        var btn = document.getElementById('bundleFinishSave');
        btn.disabled = true;
        var rem = (document.querySelector('input[name="bundleRem"]:checked') || {}).value || 'tomorrow_same_zone';
        post('/plans/bundles/' + state.itemId + '/finish', {
            members: state.members.map(function (m) { return { task_id: m.task_id, state: (m.state === 'pending' ? 'skipped' : m.state), quantity: m.qty }; }),
            total_pages: document.getElementById('bundleTotalPages').value === '' ? null : parseFloat(document.getElementById('bundleTotalPages').value),
            duration_minutes: null,
            activity_type: state.activity,
            remainder: { action: rem },
            idempotency_key: state.key,
        }).then(function (res) {
            btn.disabled = false;
            if (!res.body.ok) {
                document.getElementById('bundleFinishErrorText').textContent = res.body.message || L.error;
                err.hidden = false;
                return;
            }
            closeFinish();
            var card = document.querySelector('[data-item="' + state.itemId + '"]');
            if (card && res.body.item_html) {
                var tmp = document.createElement('div');
                tmp.innerHTML = res.body.item_html;
                if (tmp.firstElementChild) card.replaceWith(tmp.firstElementChild);
            }
            if (res.body.entry) {
                document.dispatchEvent(new CustomEvent('tlx:entry', { detail: res.body.entry }));
            }
            if (window.pwToast && !document.getElementById('tlxEntryToast')) pwToast(L.saved);
        }).catch(function () {
            btn.disabled = false;
            document.getElementById('bundleFinishErrorText').textContent = L.error;
            err.hidden = false;
        });
    });
    document.addEventListener('click', function (e) {
        var t = e.target.closest('[data-bundle-timer]');
        if (t && !t.disabled) {
            t.disabled = true;
            fetch('/plans/items/' + t.dataset.bundleTimer + '/timer', { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .finally(function () { t.disabled = false; });
            return;
        }
        var b = e.target.closest('[data-bundle-finish]');
        if (b) { openFinish(b.dataset.bundleFinish); }
        var c = e.target.closest('[data-bundle-check]');
        if (c) {
            var card = c.closest('[data-item]');
            var to = c.dataset.checked === '1' ? 'pending' : 'done';
            fetch('/plans/bundles/' + card.dataset.id + '/members/' + c.dataset.task, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ status: to }) });
            c.dataset.checked = to === 'done' ? '1' : '0';
            c.textContent = to === 'done' ? '☑' : '☐';
        }
    });
})();
</script>
