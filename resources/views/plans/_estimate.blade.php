{{-- Shared task-estimate helper (week modal + day FAB). No markup, only JS. --}}
<script>
(function () {
    if (window.TaskEstimate) return;
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    var T = {
        estimateUrl: @json(route('plans.tasks.estimate', ['task' => '__ID__'])),
        saveUrl: @json(route('plans.tasks.estimate.save', ['task' => '__ID__'])),
        txtSkip: @json(__('Skip')),
        txtSave: @json(__('Save')),
        txtCancel: @json(__('Cancel')),
        txtVolume: @json(__('Volume')),
        txtMinutes: @json(__('Minutes')),
        txtSaveOnTask: @json(__('Save on task')),
        txtNeedsInfo: @json(__('Not enough info — enter volume and minutes')),
        txtSuggestRate: @json(__('Set project rate to :rate :unit/hour?')),
    };

    function urlFor(tpl, id) { return tpl.replace('__ID__', encodeURIComponent(id)); }

    function fetchEstimate(taskId, quantity) {
        var url = urlFor(T.estimateUrl, taskId);
        if (quantity !== undefined && quantity !== null && quantity !== '') {
            url += '?quantity=' + encodeURIComponent(quantity);
        }
        return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); })
            .then(function (res) { return res.body; });
    }

    function fillInto(els, est) {
        if (!est) return;
        if (els.minutesInput && est.minutes !== null && est.minutes !== undefined) els.minutesInput.value = est.minutes;
        if (els.qtyInput && est.quantity !== null && est.quantity !== undefined) els.qtyInput.value = est.quantity;
        if (els.unitInput) {
            if (est.unit_label) els.unitInput.value = est.unit_label;
            else if (!els.unitInput.value) els.unitInput.value = '';
        }
        if (els.hintEl) {
            if (est.source) { els.hintEl.textContent = est.reason || ''; els.hintEl.style.display = ''; }
            else { els.hintEl.textContent = ''; els.hintEl.style.display = 'none'; }
        }
    }

    /** Swal for needs_input. Resolves {volume, minutes} (+persist side-effects) or null when skipped. Never rejects. */
    function askForInputs(taskId, unitLabel) {
        if (!window.tmSwal) return Promise.resolve(null);
        var html = ''
            + '<div style="display:grid;gap:10px;text-align:start;">'
            + '<label style="font-size:12px;font-weight:700;">' + escapeHtml(T.txtVolume) + (unitLabel ? ' (' + escapeHtml(unitLabel) + ')' : '') + '<input id="teVolume" type="number" min="0" step="0.01" class="tm-swal-input" style="width:100%;margin-top:4px;"></label>'
            + '<label style="font-size:12px;font-weight:700;">' + escapeHtml(T.txtMinutes) + '<input id="teMinutes" type="number" min="0" step="1" class="tm-swal-input" style="width:100%;margin-top:4px;"></label>'
            + '<label style="font-size:12px;display:flex;gap:6px;align-items:center;"><input id="teSaveTask" type="checkbox" checked> ' + escapeHtml(T.txtSaveOnTask) + '</label>'
            + '</div>';
        return window.tmSwal.fire({
            title: T.txtNeedsInfo,
            html: html,
            showCancelButton: true,
            confirmButtonText: T.txtSave,
            cancelButtonText: T.txtSkip,
            focusConfirm: false,
            preConfirm: function () {
                var v = document.getElementById('teVolume')?.value;
                var m = document.getElementById('teMinutes')?.value;
                return {
                    volume: v === '' || v === undefined ? null : parseFloat(v),
                    minutes: m === '' || m === undefined ? null : parseFloat(m),
                    saveOnTask: !!document.getElementById('teSaveTask')?.checked,
                };
            },
        }).then(function (res) {
            if (!res || !res.isConfirmed) return null; // skipping never blocks adding
            var v = res.value || {};
            if ((v.volume === null || !(v.volume > 0)) && (v.minutes === null || !(v.minutes > 0))) return null;
            return persistInputs(taskId, v.volume, v.minutes, v.saveOnTask);
        }).catch(function () { return null; });
    }

    function persistInputs(taskId, volume, minutes, saveOnTask) {
        return fetch(urlFor(T.saveUrl, taskId), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ volume: volume, minutes: minutes, save_on_task: !!saveOnTask }),
        }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j || !j.ok) return { volume: volume, minutes: minutes };
            if (j.suggested_rate && window.confirmSwal) {
                var msg = T.txtSuggestRate.replace(':rate', j.suggested_rate).replace(':unit', '');
                return window.confirmSwal(msg, { icon: 'question' }).then(function (ok) {
                    if (!ok) return { volume: volume, minutes: minutes };
                    return fetch(urlFor(T.saveUrl, taskId), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({ volume: volume, minutes: minutes, save_on_task: !!saveOnTask, apply_rate: true }),
                    }).then(function () { return { volume: volume, minutes: minutes }; })
                        .catch(function () { return { volume: volume, minutes: minutes }; });
                });
            }
            return { volume: volume, minutes: minutes };
        }).catch(function () { return { volume: volume, minutes: minutes }; });
    }

    function escapeHtml(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    window.TaskEstimate = {
        fetch: fetchEstimate,
        fillInto: fillInto,
        askForInputs: askForInputs,
        persistInputs: persistInputs,
    };
})();
</script>
