{{-- K5 shared bundle picker (day views). Same endpoints as the week tab.
     Open via [data-bundle-pick] with optional data-date / data-zone-id. --}}
<div class="pw-modal-backdrop" id="bundlePickerBackdrop" hidden>
    <div class="pw-modal" role="dialog" aria-modal="true" aria-labelledby="bundlePickerTitle" style="max-width:560px;">
        <div class="pw-modal-head" style="position:sticky;top:0;z-index:2;">
            <i class="bi bi-collection" aria-hidden="true"></i>
            <span id="bundlePickerTitle">{{ __('Study bundle') }}</span>
            <button type="button" data-bundle-picker-close aria-label="{{ __('Close') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="pw-modal-body">
            <div id="bundlePickStep1">
                <div class="pw-field">
                    <label class="cu-label" for="bundlePickSearch">{{ __('Search topics') }}</label>
                    <input type="text" id="bundlePickSearch" class="cu-input" autocomplete="off" placeholder="{{ __('Type to search your tasks…') }}">
                </div>
                <div class="pw-search-results" id="bundlePickResults"></div>
                <div class="pw-sec"><i class="bi bi-check2-square"></i> {{ __('Selected') }} <span class="n" id="bundlePickCount">0</span></div>
                <div id="bundlePickChosen" style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px;"></div>
                <div style="display:flex;gap:8px;">
                    <button type="button" id="bundlePickNext" class="cu-btn-save" style="flex:1;padding:10px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-weight:800;min-height:44px;cursor:pointer;" disabled>{{ __('Next') }}</button>
                </div>
            </div>
            <div id="bundlePickStep2" hidden>
                <div class="pw-field">
                    <label class="cu-label" for="bundlePickTitle">{{ __('Bundle title') }}</label>
                    <input type="text" id="bundlePickTitle" class="cu-input" maxlength="255">
                </div>
                <div id="bundlePickMembers" style="display:flex;flex-direction:column;gap:6px;margin-bottom:8px;"></div>
                <div id="bundlePickSummary" style="background:#f0fdf4;border:1px solid #a7f3d0;border-radius:10px;padding:10px 12px;font-size:12.5px;font-weight:800;color:#065f46;margin-bottom:8px;font-variant-numeric:tabular-nums;"></div>
                <div class="pw-row">
                    <div class="pw-field">
                        <label class="cu-label" for="bundlePickDate">{{ __('Date') }}</label>
                        <input type="date" id="bundlePickDate" class="cu-input" dir="ltr">
                    </div>
                    <div class="pw-field">
                        <label class="cu-label" for="bundlePickTotal">{{ __('Total time (minutes)') }}</label>
                        <input type="number" id="bundlePickTotal" class="cu-input" min="1" max="10080" inputmode="numeric">
                    </div>
                </div>
                <div class="pw-row">
                    <div class="pw-field">
                        <label class="cu-label" for="bundlePickStart">{{ __('Start') }}</label>
                        <input type="time" id="bundlePickStart" class="cu-input">
                    </div>
                    <div class="pw-field">
                        <label class="cu-label" for="bundlePickEnd">{{ __('End') }}</label>
                        <input type="time" id="bundlePickEnd" class="cu-input">
                    </div>
                </div>
                <p class="cu-hint">{{ __('Saving an allocation never changes the task deadline.') }}</p>
                <div class="pw-form-error" id="bundlePickError" role="alert" hidden>
                    <i class="bi bi-info-circle" aria-hidden="true"></i><span id="bundlePickErrorText"></span>
                    <button type="button" id="bundlePickRetry">{{ __('Retry') }}</button>
                </div>
                <div style="display:flex;gap:8px;">
                    <button type="button" id="bundlePickBack" class="pw-add-btn" style="flex:1;min-height:44px;">{{ __('Back') }}</button>
                    <button type="button" id="bundlePickSave" class="cu-btn-save" style="flex:2;padding:10px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-weight:800;min-height:44px;cursor:pointer;">{{ __('Add to plan') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    if (window.__bundlePickerWired) return;
    window.__bundlePickerWired = true;
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    var backdrop = document.getElementById('bundlePickerBackdrop');
    if (!backdrop) return;
    var picked = new Map();
    var members = [];
    var zoneId = null;
    function post(url, data) {
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(data) })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }
    function showErr(msg) {
        var box = document.getElementById('bundlePickError');
        document.getElementById('bundlePickErrorText').textContent = msg;
        box.hidden = false;
    }
    window.openBundlePicker = function (opts) {
        opts = opts || {};
        zoneId = opts.zoneId || null;
        document.getElementById('bundlePickDate').value = opts.date || '';
        document.getElementById('bundlePickStep1').hidden = false;
        document.getElementById('bundlePickStep2').hidden = true;
        document.getElementById('bundlePickError').hidden = true;
        backdrop.hidden = false;
        setTimeout(function () { document.getElementById('bundlePickSearch').focus(); }, 50);
    };
    backdrop.addEventListener('click', function (e) { if (e.target === backdrop || e.target.closest('[data-bundle-picker-close]')) backdrop.hidden = true; });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !backdrop.hidden) backdrop.hidden = true; });
    var searchTimer = null;
    document.getElementById('bundlePickSearch').addEventListener('input', function (e) {
        clearTimeout(searchTimer);
        var q = e.target.value;
        searchTimer = setTimeout(function () {
            var box = document.getElementById('bundlePickResults');
            box.innerHTML = '<div class="pw-skel">' + @json(__('Loading…')) + '</div>';
            fetch(@json(route('plans.tasks.search')) + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); }).then(function (j) {
                    box.innerHTML = '';
                    (j.tasks || []).slice(0, 20).forEach(function (t) {
                        var b = document.createElement('button');
                        b.type = 'button';
                        b.className = 'pw-search-item' + (picked.has(t.id) ? ' is-checked' : '');
                        b.innerHTML = '<span class="t"></span><span class="p"></span>';
                        b.querySelector('.t').textContent = t.title;
                        b.querySelector('.p').textContent = t.project || '';
                        b.addEventListener('click', function () {
                            if (picked.has(t.id)) picked.delete(t.id); else picked.set(t.id, t);
                            b.classList.toggle('is-checked');
                            syncPick();
                        });
                        box.appendChild(b);
                    });
                    if (!box.children.length) box.innerHTML = '<p class="cu-hint">' + @json(__('No results.')) + '</p>';
                }).catch(function () { box.innerHTML = '<p class="cu-hint">' + @json(__('Something went wrong. Please try again.')) + '</p>'; });
        }, 300);
    });
    function syncPick() {
        document.getElementById('bundlePickCount').textContent = String(picked.size);
        document.getElementById('bundlePickNext').disabled = picked.size === 0;
        var chips = document.getElementById('bundlePickChosen');
        chips.innerHTML = '';
        picked.forEach(function (t) {
            var s = document.createElement('span');
            s.className = 'pw-chip project';
            s.textContent = t.title;
            chips.appendChild(s);
        });
    }
    document.getElementById('bundlePickNext').addEventListener('click', function () {
        var ids = Array.from(picked.keys());
        if (!ids.length) return;
        post(@json(route('plans.bundles.preview')), { task_ids: ids, quantities: {} }).then(function (res) {
            if (!res.body.ok) { showErr(@json(__('Something went wrong. Please try again.'))); return; }
            members = (res.body.preview.members || []).map(function (m) {
                return { task_id: m.task_id, title: m.title, quantity: m.quantity, unit: m.unit_label, minutes: m.minutes, has_volume: m.has_volume };
            });
            document.getElementById('bundlePickStep1').hidden = true;
            document.getElementById('bundlePickStep2').hidden = false;
            var first = (res.body.preview.members || [])[0];
            document.getElementById('bundlePickTitle').value = first && first.breadcrumb ? (first.breadcrumb + ' (' + members.length + ')') : (members.length + ' ' + @json(__('topics')));
            if (res.body.preview.total_minutes) document.getElementById('bundlePickTotal').value = res.body.preview.total_minutes;
            renderMembers(); renderSummary();
        }).catch(function () { showErr(@json(__('Something went wrong. Please try again.'))); });
    });
    document.getElementById('bundlePickBack').addEventListener('click', function () {
        document.getElementById('bundlePickStep2').hidden = true;
        document.getElementById('bundlePickStep1').hidden = false;
    });
    function renderMembers() {
        var box = document.getElementById('bundlePickMembers');
        box.innerHTML = '';
        members.forEach(function (m, i) {
            var row = document.createElement('div');
            row.style.cssText = 'display:flex;gap:6px;align-items:center;border:1px solid #e2e8f0;border-radius:10px;padding:8px;background:#fff;';
            row.innerHTML = '<div style="flex:1;min-width:0;"><div class="t" style="font-size:12.5px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div></div><input type="number" step="0.1" min="0" inputmode="decimal" aria-label="qty" style="width:76px;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px;min-height:44px;"><span class="u" style="font-size:11px;color:#94a3b8;"></span><button type="button" aria-label="remove" style="width:44px;height:44px;border:1px solid #e2e8f0;background:#fff;border-radius:8px;">✕</button>';
            row.querySelector('.t').textContent = m.title;
            var qi = row.querySelector('input');
            qi.value = (m.quantity !== null && m.quantity !== undefined) ? m.quantity : '';
            row.querySelector('.u').textContent = m.unit || '';
            qi.addEventListener('input', function () { m.quantity = qi.value === '' ? null : parseFloat(qi.value); renderSummary(); });
            row.querySelector('button').addEventListener('click', function () { members.splice(i, 1); renderMembers(); renderSummary(); });
            box.appendChild(row);
        });
    }
    function renderSummary() {
        var qty = members.reduce(function (a, m) { return a + (m.quantity || 0); }, 0);
        var mins = members.reduce(function (a, m) { return a + (m.minutes || 0); }, 0);
        document.getElementById('bundlePickSummary').textContent = members.length + ' · ' + qty + ' · ' + mins + ' ' + @json(__('min'));
    }
    document.getElementById('bundlePickSave').addEventListener('click', function () {
        document.getElementById('bundlePickError').hidden = true;
        var btn = document.getElementById('bundlePickSave');
        if (!members.length) { showErr(@json(__('A bundle needs at least one topic.'))); return; }
        btn.disabled = true;
        post(@json(route('plans.bundles.store')), {
            date: document.getElementById('bundlePickDate').value,
            day_zone_id: zoneId,
            start_time: document.getElementById('bundlePickStart').value || null,
            end_time: document.getElementById('bundlePickEnd').value || null,
            title: document.getElementById('bundlePickTitle').value.trim() || null,
            total_minutes: document.getElementById('bundlePickTotal').value === '' ? null : parseInt(document.getElementById('bundlePickTotal').value, 10),
            members: members.map(function (m) { return { task_id: m.task_id, planned_quantity: m.quantity, quantity_unit: m.unit, planned_minutes: m.minutes }; }),
        }).then(function (res) {
            btn.disabled = false;
            if (!res.body.ok) { showErr(res.body.message || @json(__('Something went wrong. Please try again.'))); return; }
            backdrop.hidden = true;
            picked.clear(); members = [];
            if (window.TLX && typeof window.TLX.refresh === 'function') {
                window.TLX.refresh();
                document.dispatchEvent(new CustomEvent('tlx:changed', { detail: { date: document.getElementById('bundlePickDate').value } }));
            } else if (typeof window.refreshDayColumn === 'function') {
                window.refreshDayColumn(document.getElementById('bundlePickDate').value);
            } else {
                location.reload();
            }
        }).catch(function () { btn.disabled = false; showErr(@json(__('Something went wrong. Please try again.'))); });
    });
    document.getElementById('bundlePickRetry').addEventListener('click', function () {
        document.getElementById('bundlePickError').hidden = true;
        document.getElementById('bundlePickSave').click();
    });
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-bundle-pick]');
        if (b) window.openBundlePicker({ date: b.dataset.date || '', zoneId: b.dataset.zoneId ? parseInt(b.dataset.zoneId, 10) : null });
    });
})();
</script>
