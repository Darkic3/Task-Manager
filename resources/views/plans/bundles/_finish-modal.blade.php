@once
{{-- K2 bundle sheet: bottom-sheet on mobile, modal on desktop.
     One place for the whole box: the result tab records the session,
     the edit tab changes title, time and topics. --}}
<style>
#bundleFinishBackdrop {
    --bf-surface: #fff; --bf-surface-2: #fafafb; --bf-line: #ececf1; --bf-line-strong: #e2e2e9;
    --bf-ink: #1f2430; --bf-ink-2: #5c6270; --bf-ink-3: #9aa0ab;
    --bf-accent: #4f5bd5; --bf-accent-soft: #eef0ff;
    --bf-ok: #15803d; --bf-ok-soft: #effaf2;
    --bf-danger: #a85463; --bf-danger-soft: #fbf1f3;
    position: fixed; inset: 0; z-index: 1300; padding: 16px;
    display: flex; align-items: center; justify-content: center;
    background: rgba(31, 36, 48, .42); backdrop-filter: blur(3px);
    font-family: inherit; color: var(--bf-ink); font-variant-numeric: tabular-nums;
}
#bundleFinishBackdrop[hidden] { display: none; }
#bundleFinishBackdrop .pw-modal {
    width: min(600px, 100%); max-height: 90vh;
    display: flex; flex-direction: column;
    background: var(--bf-surface); color: var(--bf-ink);
    border: 1px solid var(--bf-line); border-radius: 10px;
    box-shadow: 0 24px 70px -24px rgba(15, 23, 42, .5);
    overflow: hidden;
}
#bundleFinishBackdrop .pw-modal-head {
    position: sticky; top: 0; z-index: 2;
    display: flex; align-items: center; gap: 8px;
    padding: 10px 14px; border-bottom: 1px solid var(--bf-line);
    background: var(--bf-surface); font-size: 13px; font-weight: 700;
}
#bundleFinishBackdrop .pw-modal-head > i { color: var(--bf-accent); }
#bundleFinishBackdrop .pw-modal-head button {
    margin-inline-start: auto; border: 0; background: none; color: var(--bf-ink-3);
    width: 32px; height: 32px; border-radius: 8px; cursor: pointer;
}
#bundleFinishBackdrop .pw-modal-head button:hover { background: var(--bf-surface-2); color: var(--bf-ink); }
#bundleFinishBackdrop .pw-modal-body { overflow: auto; padding: 12px 14px; display: grid; gap: 10px; }
#bundleFinishBackdrop .pw-modal-foot {
    position: sticky; bottom: 0; display: flex; gap: 8px;
    padding: 10px 14px calc(10px + env(safe-area-inset-bottom, 0px));
    border-top: 1px solid var(--bf-line); background: var(--bf-surface);
}
#bundleFinishBackdrop .pw-field { display: grid; gap: 4px; }
#bundleFinishBackdrop .cu-label { font-size: 12px; font-weight: 600; color: var(--bf-ink-2); }
#bundleFinishBackdrop .cu-input {
    width: 100%; min-height: 36px; padding: 6px 9px;
    border: 1px solid var(--bf-line-strong); border-radius: 8px;
    background: var(--bf-surface); color: var(--bf-ink);
    font: inherit; font-size: 13px;
}
#bundleFinishBackdrop textarea.cu-input { resize: vertical; min-height: 72px; }
#bundleFinishBackdrop .cu-hint { margin: 0; font-size: 12px; color: var(--bf-ink-3); }
.bf-tabs {
    display: flex; gap: 4px; padding: 6px 12px 0;
    border-bottom: 1px solid var(--bf-line); background: var(--bf-surface);
}
.bf-tab {
    flex: 1; min-height: 36px; padding: 0 10px; cursor: pointer;
    border: 0; border-bottom: 2px solid transparent; background: none;
    color: var(--bf-ink-2); font: inherit; font-size: 12.5px; font-weight: 600;
}
.bf-tab.is-on { color: var(--bf-accent); border-bottom-color: var(--bf-accent); }
.bf-pane { display: grid; gap: 10px; }
.bf-pane[hidden] { display: none !important; }
.bf-status {
    display: inline-flex; align-items: center; min-height: 22px; padding: 0 8px;
    border-radius: 999px; background: var(--bf-ok-soft); color: var(--bf-ok);
    border: 1px solid color-mix(in srgb, var(--bf-ok) 25%, #fff);
    font-size: 11px; font-weight: 600;
}
.bf-status[hidden] { display: none; }
.bf-summary {
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
    padding: 8px 10px; border-radius: 8px;
    background: var(--bf-surface-2); border: 1px solid var(--bf-line);
    font-size: 12px; font-weight: 500; color: var(--bf-ink-2);
}
.bf-summary[hidden] { display: none; }
.bf-summary b { font-weight: 700; color: var(--bf-ink); }
.bf-undo {
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
    padding: 8px 10px; border-radius: 8px;
    background: var(--bf-danger-soft); border: 1px solid color-mix(in srgb, var(--bf-danger) 25%, #fff);
    color: var(--bf-danger); font-size: 12px; font-weight: 500;
}
.bf-undo[hidden] { display: none; }
.bf-undo span { flex: 1 1 160px; min-width: 0; }
.bf-undo button {
    flex: 0 0 auto; min-height: 34px; padding: 0 10px; border-radius: 8px; cursor: pointer;
    border: 1px solid color-mix(in srgb, var(--bf-danger) 40%, #fff);
    background: var(--bf-surface); color: var(--bf-danger);
    font: inherit; font-size: 12px; font-weight: 600;
}
.bf-undo button:disabled { opacity: .55; cursor: default; }
.bf-quick { display: flex; gap: 8px; }
.bf-quick button {
    flex: 1; min-height: 40px; border-radius: 8px; cursor: pointer;
    border: 1px solid var(--bf-line-strong); background: var(--bf-surface);
    color: var(--bf-ink-2); font: inherit; font-size: 12.5px; font-weight: 600;
}
.bf-quick button:first-child { background: var(--bf-ok-soft); border-color: color-mix(in srgb, var(--bf-ok) 30%, #fff); color: var(--bf-ok); }
.bf-quick button:hover { border-color: var(--bf-accent); color: var(--bf-accent); }
.bf-member {
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
    padding: 8px; border: 1px solid var(--bf-line); border-radius: 8px;
    background: var(--bf-surface);
}
.bf-member + .bf-member { margin-top: 4px; }
.bf-member-main { flex: 1 1 180px; min-width: 0; }
.bf-member-title { font-size: 12.5px; font-weight: 600; color: var(--bf-ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bf-member-planned { font-size: 11px; font-weight: 500; color: var(--bf-ink-3); }
.bf-member-states { display: flex; gap: 4px; flex: none; }
.bf-member-states button {
    width: 36px; height: 36px; border-radius: 7px; cursor: pointer;
    border: 1px solid var(--bf-line-strong); background: var(--bf-surface);
    color: var(--bf-ink-2); font: inherit; font-size: 12px; font-weight: 600;
}
.bf-member-states button.is-on { background: var(--bf-ok-soft); border-color: var(--bf-ok); color: var(--bf-ok); }
.bf-qty {
    width: 72px; min-height: 36px; padding: 4px 7px;
    border: 1px solid var(--bf-line-strong); border-radius: 7px;
    background: var(--bf-surface); color: var(--bf-ink); font: inherit; font-size: 12.5px;
}
.bf-qty[hidden] { display: none; }
.bf-activity { display: flex; gap: 6px; flex-wrap: wrap; }
.bf-activity button {
    min-height: 34px; padding: 0 10px; border-radius: 999px; cursor: pointer;
    border: 1px solid var(--bf-line); background: var(--bf-surface-2);
    color: var(--bf-ink-2); font: inherit; font-size: 12px; font-weight: 500;
}
.bf-activity button.is-current { background: var(--bf-accent-soft); border-color: transparent; color: var(--bf-accent); font-weight: 600; }
#bundleFinishBackdrop .pw-form-error {
    display: flex; align-items: center; gap: 6px;
    padding: 8px 10px; border-radius: 8px;
    background: var(--bf-danger-soft); color: var(--bf-danger);
    font-size: 12px; font-weight: 500;
}
#bundleFinishBackdrop .pw-form-error[hidden] { display: none; }
#bundleFinishBackdrop .pw-form-error button {
    margin-inline-start: auto; min-height: 28px; padding: 0 8px;
    border: 1px solid color-mix(in srgb, var(--bf-danger) 35%, #fff);
    border-radius: 6px; background: var(--bf-surface); color: var(--bf-danger);
    font: inherit; font-size: 11px; font-weight: 600; cursor: pointer;
}
#bundleFinishBackdrop .pw-add-btn {
    min-height: 40px; border: 1px solid var(--bf-line-strong); border-radius: 8px;
    background: var(--bf-surface); color: var(--bf-ink-2);
    font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer;
}
#bundleFinishBackdrop .cu-btn-save {
    min-height: 40px; border: 0; border-radius: 8px;
    background: var(--bf-accent); color: #fff;
    font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer;
}
#bundleFinishBackdrop .cu-btn-save:disabled,
#bundleFinishBackdrop .pw-add-btn:disabled { opacity: .55; cursor: default; }
/* edit tab */
.bf-notice {
    padding: 8px 10px; border-radius: 8px;
    background: var(--bf-danger-soft); color: var(--bf-danger);
    border: 1px solid color-mix(in srgb, var(--bf-danger) 25%, #fff);
    font-size: 12px; font-weight: 500;
}
.bf-notice[hidden] { display: none; }
.bf-row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.bf-edit-members { display: grid; gap: 6px; }
.bf-edit-member {
    display: flex; align-items: center; gap: 6px; flex-wrap: wrap;
    padding: 8px; border: 1px solid var(--bf-line); border-radius: 8px;
    background: var(--bf-surface);
}
.bf-em-title {
    flex: 1 1 100%; min-width: 0; font-size: 12.5px; font-weight: 600;
    color: var(--bf-ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.bf-em-field {
    display: inline-flex; align-items: center; gap: 4px;
    font-size: 11px; font-weight: 500; color: var(--bf-ink-3);
}
.bf-em-field input {
    width: 76px; min-height: 34px; padding: 4px 7px;
    border: 1px solid var(--bf-line-strong); border-radius: 7px;
    background: var(--bf-surface); color: var(--bf-ink); font: inherit; font-size: 12.5px;
}
.bf-em-del {
    margin-inline-start: auto; width: 36px; height: 36px; flex: none;
    border: 1px solid var(--bf-line-strong); border-radius: 7px;
    background: var(--bf-surface); color: var(--bf-danger); cursor: pointer; font-size: 12px;
}
.bf-em-del:disabled, .bf-em-field input:disabled { opacity: .55; cursor: default; }
.bf-add-btn {
    width: 100%; min-height: 38px; border: 1px dashed var(--bf-line-strong); border-radius: 8px;
    background: var(--bf-surface-2); color: var(--bf-ink-2);
    font: inherit; font-size: 12.5px; font-weight: 600; cursor: pointer;
}
.bf-add-btn:disabled { opacity: .55; cursor: default; }
.bf-add-wrap { margin-top: 6px; display: grid; gap: 6px; }
.bf-add-wrap[hidden] { display: none; }
.bf-add-list { display: grid; gap: 4px; max-height: 180px; overflow: auto; }
.bf-cand {
    display: flex; align-items: center; gap: 8px; width: 100%; min-height: 36px;
    padding: 4px 8px; border: 1px solid var(--bf-line); border-radius: 8px;
    background: var(--bf-surface); color: var(--bf-ink); text-align: start;
    font: inherit; font-size: 12px; font-weight: 500; cursor: pointer;
}
.bf-cand > span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bf-cand small { font-size: 11px; color: var(--bf-ink-3); flex: none; max-width: 40%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bf-cand i { color: var(--bf-ok); flex: none; }
.bf-cand:disabled { opacity: .55; cursor: default; }
@media (max-width: 640px) {
    #bundleFinishBackdrop { align-items: flex-end; padding: 0; }
    #bundleFinishBackdrop .pw-modal { width: 100%; max-height: 92vh; border-radius: 16px 16px 0 0; border-bottom: 0; }
    #bundleFinishBackdrop .bf-member-states button,
    #bundleFinishBackdrop .bf-qty { min-height: 44px; }
    .bf-undo button { min-height: 44px; }
    .bf-tab { min-height: 44px; }
    .bf-em-del { width: 44px; height: 44px; }
    .bf-em-field input, .bf-cand, .bf-add-btn { min-height: 44px; }
    #bundleFinishBackdrop .cu-input { min-height: 44px; }
}
</style>
<div class="pw-modal-backdrop" id="bundleFinishBackdrop" hidden>
    <div class="pw-modal" role="dialog" aria-modal="true" aria-labelledby="bundleFinishTitle">
        <div class="pw-modal-head">
            <i class="bi bi-collection" aria-hidden="true"></i>
            <span id="bundleFinishTitle">{{ __('Execution box') }}</span>
            <span class="bf-status" id="bundleFinishStatus" hidden>{{ __('Done') }}</span>
            <button type="button" data-bundle-close aria-label="{{ __('Close') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="bf-tabs" role="tablist">
            <button type="button" class="bf-tab is-on" role="tab" data-bf-tab="result">{{ __('Result') }}</button>
            <button type="button" class="bf-tab" role="tab" data-bf-tab="edit">{{ __('Edit box') }}</button>
        </div>
        <div class="pw-modal-body" id="bundleFinishBody">
            <p class="cu-hint" id="bundleFinishMeta"></p>
            <div class="bf-pane" id="bundleResultPane">
                <div class="bf-summary" id="bundleFinishSummary" hidden></div>
                <div class="bf-undo" id="bundleUndoBox" hidden>
                    <span>{{ __('Result recorded. Edit and save, or undo it.') }}</span>
                    <button type="button" id="bundleUndo">{{ __('Undo result') }}</button>
                </div>
                <div class="bf-quick">
                    <button type="button" id="bundleAllDone">{{ __('Did all of it') }}</button>
                    <button type="button" id="bundleSomeDone">{{ __('Did part of it') }}</button>
                </div>
                <div class="pw-field">
                    <label class="cu-label" for="bundleDuration">{{ __('Duration (minutes)') }}</label>
                    <input type="number" id="bundleDuration" class="cu-input" min="1" max="1440" inputmode="numeric">
                </div>
                <div class="pw-field">
                    <label class="cu-label" for="bundleTotalPages">{{ __('Total pages read') }}</label>
                    <input type="number" id="bundleTotalPages" class="cu-input" step="0.1" min="0" inputmode="decimal">
                </div>
                <div id="bundleFinishMembers"></div>
                <div class="pw-field">
                    <span class="cu-label">{{ __('Activity') }}</span>
                    <div class="bf-activity" id="bundleActivityChips">
                        @foreach(['reading' => __('Study'), 'review' => __('Review'), 'test_analysis' => __('Test analysis'), 'memorization' => __('Memorization')] as $k => $lbl)
                            <button type="button" data-act="{{ $k }}">{{ $lbl }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="pw-field">
                    <label class="cu-label" for="bundleNote">{{ __('Note') }}</label>
                    <textarea id="bundleNote" class="cu-input" rows="3" maxlength="2000"
                              placeholder="{{ __('Headings or a short note about this session') }}"></textarea>
                </div>
                <div class="pw-field" id="bundleRemainderWrap">
                    <span class="cu-label">{{ __('Leftovers') }}</span>
                    <p class="cu-hint" id="bundleRemainderSummary"></p>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;" role="radiogroup" aria-label="{{ __('Leftovers') }}">
                        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="bundleRem" value="tomorrow_same_zone" checked style="accent-color:#4f5bd5;min-width:20px;min-height:20px;"> {{ __('Tomorrow, same slot') }}</label>
                        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="bundleRem" value="today_other" style="accent-color:#4f5bd5;min-width:20px;min-height:20px;"> {{ __('Today, another slot') }}</label>
                        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;"><input type="radio" name="bundleRem" value="later" style="accent-color:#4f5bd5;min-width:20px;min-height:20px;"> {{ __('Later (no plan)') }}</label>
                    </div>
                </div>
            </div>
            <div class="bf-pane" id="bundleEditPane" hidden>
                <div class="bf-notice" id="bfEditClosed" hidden>{{ __('Undo the recorded result first to edit the box.') }}</div>
                <div class="pw-field">
                    <label class="cu-label" for="bfTitle">{{ __('Bundle title') }}</label>
                    <input type="text" id="bfTitle" class="cu-input" maxlength="255" autocomplete="off">
                </div>
                <div class="bf-row2">
                    <div class="pw-field">
                        <label class="cu-label" for="bfStart">{{ __('Start') }}</label>
                        <input type="time" id="bfStart" class="cu-input">
                    </div>
                    <div class="pw-field">
                        <label class="cu-label" for="bfEnd">{{ __('End') }}</label>
                        <input type="time" id="bfEnd" class="cu-input">
                    </div>
                </div>
                <div class="pw-field">
                    <span class="cu-label">{{ __('Topics') }}</span>
                    <div id="bfEditMembers" class="bf-edit-members"></div>
                </div>
                <div>
                    <button type="button" class="bf-add-btn" id="bfAddToggle"><i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('Add topic') }}</button>
                    <div id="bfAddWrap" class="bf-add-wrap" hidden>
                        <input type="text" id="bfAddSearch" class="cu-input" autocomplete="off" placeholder="{{ __('Search topics') }}">
                        <div id="bfAddList" class="bf-add-list"></div>
                    </div>
                </div>
                <p class="cu-hint">{{ __('Only open topics from the same project and section can join the box.') }}</p>
            </div>
            <div class="pw-form-error" id="bundleFinishError" role="alert" hidden>
                <i class="bi bi-info-circle" aria-hidden="true"></i><span id="bundleFinishErrorText"></span>
                <button type="button" id="bundleFinishRetry">{{ __('Retry') }}</button>
            </div>
        </div>
        <div class="pw-modal-foot">
            <button type="button" class="pw-add-btn" data-bundle-close style="flex:1;">{{ __('Cancel') }}</button>
            <button type="button" id="bundleFinishSave" class="cu-btn-save" style="flex:2;">{{ __('Save') }}</button>
            <button type="button" id="bundleBoxSave" class="cu-btn-save" style="flex:2;" hidden>{{ __('Save box') }}</button>
        </div>
    </div>
</div>
<script>
(function () {
    if (window.__bundleFinishWired) return;
    window.__bundleFinishWired = true;
    var csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    var L = {
        min: @json(__('min')),
        left: @json(__('left')),
        saved: @json(__('Saved')),
        boxSaved: @json(__('Box saved')),
        error: @json(__('Error')),
        pages: @json(__('pages')),
        done: @json(__('Done')),
        undone: @json(__('Result undone')),
        undoConfirm: @json(__('Undo this result and return the box to not done?')),
        noTopics: @json(__('No other topics in this section.')),
        needTopic: @json(__('A bundle needs at least one topic.')),
    };
    var URLS = {
        show: @json(route('plans.bundles.show', ['item' => '__ID__'])),
        update: @json(route('plans.bundles.update', ['item' => '__ID__'])),
        finish: @json(route('plans.bundles.finish', ['item' => '__ID__'])),
        revert: @json(route('plans.bundles.revert', ['item' => '__ID__'])),
        candidates: @json(route('plans.bundles.candidates', ['item' => '__ID__'])),
        preview: @json(route('plans.bundles.preview')),
    };
    var backdrop = document.getElementById('bundleFinishBackdrop');
    if (!backdrop) return;
    var FA_DIGITS = '۰۱۲۳۴۵۶۷۸۹';
    function num(v) {
        var s = String(v == null ? '' : v);
        return String(document.documentElement.lang || '').indexOf('fa') === 0
            ? s.replace(/\d/g, function (d) { return FA_DIGITS[+d]; })
            : s;
    }
    function itemUrl(tpl) { return tpl.replace('__ID__', state.itemId); }
    var state = {
        itemId: null, members: [], duration: 0, pages: null, note: '', key: null, activity: localStorage.getItem('bundle-act') || 'reading',
        closed: false, tab: 'result',
        title: '', date: null, period: null, start: '', end: '', zoneId: null,
        edit: [], candidates: null, candLoaded: false,
    };

    function request(method, url, data) {
        return fetch(url, {
            method: method,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: data === undefined ? undefined : JSON.stringify(data),
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }
    function post(url, data) { return request('POST', url, data); }

    function setTab(tab) {
        state.tab = tab;
        document.querySelectorAll('.bf-tab').forEach(function (b) {
            var on = b.dataset.bfTab === tab;
            b.classList.toggle('is-on', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        document.getElementById('bundleResultPane').hidden = tab !== 'result';
        document.getElementById('bundleEditPane').hidden = tab !== 'edit';
        document.getElementById('bundleFinishSave').hidden = tab !== 'result';
        document.getElementById('bundleBoxSave').hidden = tab !== 'edit';
        document.getElementById('bundleFinishError').hidden = true;
        if (tab === 'edit') {
            paintEditLock();
            loadCandidates();
        }
    }

    function openFinish(itemId, opts) {
        opts = opts || {};
        state.itemId = itemId;
        state.key = 'k2-' + itemId + '-' + Date.now();
        state.candLoaded = false;
        state.candidates = null;
        backdrop.hidden = false;
        document.getElementById('bundleFinishError').hidden = true;
        document.getElementById('bfAddWrap').hidden = true;
        fetch(itemUrl(URLS.show), { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j.ok) return;
            var s = j.session || {};
            var it = j.item || {};
            state.closed = !!s.closed_at;
            state.title = it.title || '';
            state.date = it.date || null;
            state.period = it.period || null;
            state.start = it.start_time || '';
            state.end = it.end_time || '';
            state.zoneId = it.day_zone_id || null;
            state.members = (j.members || []).map(function (m) {
                return {
                    task_id: m.task_id, title: m.title, planned: m.planned_quantity, unit: m.unit,
                    minutes: m.minutes, state: m.status || 'pending',
                    qty: (m.done_quantity !== null && m.done_quantity !== undefined) ? m.done_quantity : null,
                };
            });
            state.edit = (j.members || []).map(function (m) {
                return {
                    task_id: m.task_id, title: m.title, quantity: m.planned_quantity,
                    unit: m.unit || null, minutes: m.minutes,
                };
            });
            state.duration = s.duration_minutes !== null && s.duration_minutes !== undefined
                ? s.duration_minutes
                : Math.round((j.stopped_seconds || 0) / 60);
            state.pages = s.pages !== null && s.pages !== undefined ? s.pages : null;
            state.note = s.note || '';
            state.activity = s.activity_type || state.activity;
            document.getElementById('bundleDuration').value = state.duration || '';
            document.getElementById('bundleTotalPages').value = state.pages !== null ? state.pages : '';
            document.getElementById('bundleNote').value = state.note;
            document.getElementById('bfTitle').value = state.title;
            document.getElementById('bfStart').value = state.start;
            document.getElementById('bfEnd').value = state.end;
            document.getElementById('bundleFinishMeta').textContent = state.title + (state.duration ? ' · ' + num(state.duration) + ' ' + L.min : '') + (state.pages !== null ? ' · ' + num(state.pages) + ' ' + L.pages : '');
            var status = document.getElementById('bundleFinishStatus');
            status.hidden = !state.closed;
            status.textContent = state.closed ? L.done : '';
            document.getElementById('bundleUndoBox').hidden = !state.closed;
            paintSummary();
            paintActivity();
            renderMembers();
            renderEditMembers();
            setTab(opts.tab === 'edit' ? 'edit' : 'result');
        });
        setTimeout(function () {
            if (opts.tab === 'edit') document.getElementById('bfTitle').focus();
            else document.getElementById('bundleFinishSave').focus();
        }, 50);
    }

    function paintSummary() {
        var box = document.getElementById('bundleFinishSummary');
        var done = state.members.filter(function (m) { return m.state === 'done'; }).length;
        if (!state.members.length) { box.hidden = true; return; }
        box.hidden = false;
        var bits = [done + '/' + state.members.length];
        if (state.duration) bits.push(state.duration + ' ' + L.min);
        if (state.pages !== null) bits.push(state.pages + ' ' + L.pages);
        box.textContent = num(bits.join(' · '));
    }

    function closeFinish() { backdrop.hidden = true; }
    function refreshAfterResult() {
        if (window.PlannerTodayVue && window.PlannerTodayVue.refreshRow) {
            window.PlannerTodayVue.refreshRow('plan:' + state.itemId);
        } else if (window.PlannerToday && window.PlannerToday.refresh) {
            window.PlannerToday.refresh();
        } else if (typeof window.refreshDayColumn === 'function' && state.date) {
            window.refreshDayColumn(state.date);
        } else if (window.TLX && typeof window.TLX.refresh === 'function') {
            window.TLX.refresh();
        }
    }
    function showErr(msg) {
        document.getElementById('bundleFinishErrorText').textContent = msg || L.error;
        document.getElementById('bundleFinishError').hidden = false;
    }
    window.openBundleFinish = openFinish;
    backdrop.addEventListener('click', function (e) { if (e.target === backdrop || e.target.closest('[data-bundle-close]')) closeFinish(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !backdrop.hidden) closeFinish(); });
    document.querySelectorAll('.bf-tab').forEach(function (b) {
        b.addEventListener('click', function () { setTab(b.dataset.bfTab); });
    });

    document.getElementById('bundleAllDone').addEventListener('click', function () {
        state.members.forEach(function (m) { m.state = 'done'; });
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
        state.members.forEach(function (m) {
            if (m.state !== 'done') left++;
            var row = document.createElement('div');
            row.className = 'bf-member';
            row.innerHTML = '<div class="bf-member-main"><div class="bf-member-title"></div><div class="bf-member-planned"></div></div>' +
                '<div class="bf-member-states">' +
                    '<button type="button" data-s="done">✓</button>' +
                    '<button type="button" data-s="partial">½</button>' +
                    '<button type="button" data-s="skipped">–</button>' +
                '</div>' +
                '<input class="bf-qty" type="number" step="0.1" min="0" inputmode="decimal" aria-label="qty" hidden>';
            row.querySelector('.bf-member-title').textContent = m.title;
            var planned = [];
            if (m.planned !== null && m.planned !== undefined) planned.push(num(m.planned) + (m.unit ? ' ' + m.unit : ''));
            if (m.minutes) planned.push(num(m.minutes) + ' ' + L.min);
            row.querySelector('.bf-member-planned').textContent = planned.join(' · ');
            var visual = m.state === 'pending' ? 'skipped' : m.state;
            row.querySelectorAll('.bf-member-states button').forEach(function (b) {
                b.classList.toggle('is-on', b.dataset.s === visual);
                b.addEventListener('click', function () {
                    m.state = b.dataset.s;
                    if (m.state === 'skipped') m.qty = null;
                    renderMembers();
                });
            });
            var qi = row.querySelector('.bf-qty');
            if (m.state === 'partial' || m.state === 'done') {
                qi.hidden = false;
                qi.value = (m.qty !== null && m.qty !== undefined) ? m.qty : '';
                qi.placeholder = m.planned !== null && m.planned !== undefined ? m.planned : '';
                qi.addEventListener('input', function () { m.qty = qi.value === '' ? null : parseFloat(qi.value); });
            }
            box.appendChild(row);
        });
        document.getElementById('bundleRemainderSummary').textContent = left ? (left + ' ' + L.left) : '';
        document.getElementById('bundleRemainderWrap').style.display = left ? '' : 'none';
        paintSummary();
    }

    /* ── edit tab ─────────────────────────────────────────────── */
    function paintEditLock() {
        var locked = state.closed;
        document.getElementById('bfEditClosed').hidden = !locked;
        ['bfTitle', 'bfStart', 'bfEnd'].forEach(function (id) {
            document.getElementById(id).disabled = locked;
        });
        document.getElementById('bfAddToggle').disabled = locked;
        document.getElementById('bundleBoxSave').disabled = locked;
    }

    function renderEditMembers() {
        var box = document.getElementById('bfEditMembers');
        box.innerHTML = '';
        if (!state.edit.length) {
            var p = document.createElement('p');
            p.className = 'cu-hint';
            p.textContent = L.needTopic;
            box.appendChild(p);
            return;
        }
        state.edit.forEach(function (m, i) {
            var row = document.createElement('div');
            row.className = 'bf-edit-member';
            var title = document.createElement('span');
            title.className = 'bf-em-title';
            title.textContent = m.title;
            row.appendChild(title);

            var qtyLabel = document.createElement('label');
            qtyLabel.className = 'bf-em-field';
            qtyLabel.textContent = @json(__('Quantity'));
            var qi = document.createElement('input');
            qi.type = 'number'; qi.step = '0.1'; qi.min = '0'; qi.inputMode = 'decimal';
            qi.value = (m.quantity !== null && m.quantity !== undefined) ? m.quantity : '';
            qi.disabled = state.closed;
            qi.addEventListener('input', function () { m.quantity = qi.value === '' ? null : parseFloat(qi.value); });
            qtyLabel.appendChild(qi);
            if (m.unit) {
                var unit = document.createElement('span');
                unit.textContent = m.unit;
                qtyLabel.appendChild(unit);
            }
            row.appendChild(qtyLabel);

            var minLabel = document.createElement('label');
            minLabel.className = 'bf-em-field';
            minLabel.textContent = @json(__('Minutes'));
            var mi = document.createElement('input');
            mi.type = 'number'; mi.step = '1'; mi.min = '0'; mi.inputMode = 'numeric';
            mi.value = (m.minutes !== null && m.minutes !== undefined) ? m.minutes : '';
            mi.disabled = state.closed;
            mi.addEventListener('input', function () { m.minutes = mi.value === '' ? null : parseInt(mi.value, 10); });
            minLabel.appendChild(mi);
            row.appendChild(minLabel);

            var del = document.createElement('button');
            del.type = 'button';
            del.className = 'bf-em-del';
            del.setAttribute('aria-label', @json(__('Remove')));
            del.title = @json(__('Remove'));
            del.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
            del.disabled = state.closed;
            del.addEventListener('click', function () {
                state.edit.splice(i, 1);
                renderEditMembers();
                state.candLoaded = false;
                if (!document.getElementById('bfAddWrap').hidden) loadCandidates();
                else renderCandidates();
            });
            row.appendChild(del);
            box.appendChild(row);
        });
    }

    function loadCandidates() {
        if (state.closed) { state.candidates = []; state.candLoaded = true; renderCandidates(); return; }
        if (state.candLoaded) { renderCandidates(); return; }
        fetch(itemUrl(URLS.candidates), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                state.candidates = j.ok ? (j.candidates || []) : [];
                state.candLoaded = true;
                renderCandidates();
            })
            .catch(function () { state.candidates = []; state.candLoaded = true; renderCandidates(); });
    }

    function renderCandidates() {
        var list = document.getElementById('bfAddList');
        if (!list) return;
        list.innerHTML = '';
        if (!state.candLoaded) {
            var loading = document.createElement('p');
            loading.className = 'cu-hint';
            loading.textContent = @json(__('Loading…'));
            list.appendChild(loading);
            return;
        }
        var q = (document.getElementById('bfAddSearch').value || '').trim().toLowerCase();
        var rows = (state.candidates || []).filter(function (c) {
            if (!q) return true;
            return String(c.title || '').toLowerCase().indexOf(q) !== -1
                || String(c.parent_title || '').toLowerCase().indexOf(q) !== -1;
        });
        if (!rows.length) {
            var empty = document.createElement('p');
            empty.className = 'cu-hint';
            empty.textContent = L.noTopics;
            list.appendChild(empty);
            return;
        }
        rows.forEach(function (c) {
            var added = state.edit.some(function (m) { return m.task_id === c.id; });
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'bf-cand';
            b.disabled = added || state.closed;
            var span = document.createElement('span');
            span.textContent = c.title;
            b.appendChild(span);
            if (c.parent_title) {
                var sm = document.createElement('small');
                sm.textContent = c.parent_title;
                b.appendChild(sm);
            }
            var ic = document.createElement('i');
            ic.className = 'bi ' + (added ? 'bi-check-lg' : 'bi-plus-lg');
            ic.setAttribute('aria-hidden', 'true');
            b.appendChild(ic);
            b.addEventListener('click', function () { addCandidate(c, b); });
            list.appendChild(b);
        });
    }

    function addCandidate(c, btn) {
        if (state.closed || state.edit.some(function (m) { return m.task_id === c.id; })) return;
        btn.disabled = true;
        post(URLS.preview, { task_ids: [c.id], quantities: {} })
            .then(function (res) {
                var est = null;
                if (res.body && res.body.ok && res.body.preview && res.body.preview.members && res.body.preview.members[0]) {
                    est = res.body.preview.members[0];
                }
                if (state.edit.some(function (m) { return m.task_id === c.id; })) return;
                state.edit.push({
                    task_id: c.id,
                    title: c.title,
                    quantity: est && est.quantity !== null && est.quantity !== undefined ? est.quantity : null,
                    unit: est && est.unit_label ? est.unit_label : null,
                    minutes: est && est.minutes !== null && est.minutes !== undefined ? est.minutes : null,
                });
                renderEditMembers();
                renderCandidates();
            })
            .catch(function () {
                btn.disabled = false;
                showErr(L.error);
            });
    }

    document.getElementById('bfAddToggle').addEventListener('click', function () {
        var wrap = document.getElementById('bfAddWrap');
        wrap.hidden = !wrap.hidden;
        if (!wrap.hidden) {
            loadCandidates();
            setTimeout(function () { document.getElementById('bfAddSearch').focus(); }, 30);
        }
    });
    document.getElementById('bfAddSearch').addEventListener('input', renderCandidates);

    document.getElementById('bundleBoxSave').addEventListener('click', function () {
        document.getElementById('bundleFinishError').hidden = true;
        if (state.closed) return;
        if (!state.edit.length) { showErr(L.needTopic); return; }
        var btn = document.getElementById('bundleBoxSave');
        btn.disabled = true;
        var payload = {
            date: state.date,
            period: state.period || null,
            day_zone_id: state.zoneId || null,
            start_time: document.getElementById('bfStart').value || null,
            end_time: document.getElementById('bfEnd').value || null,
            title: document.getElementById('bfTitle').value.trim() || null,
            members: state.edit.map(function (m) {
                return {
                    task_id: m.task_id,
                    planned_quantity: m.quantity,
                    quantity_unit: m.unit,
                    planned_minutes: m.minutes,
                };
            }),
        };
        request('PUT', itemUrl(URLS.update), payload).then(function (res) {
            btn.disabled = state.closed;
            if (!res.body || !res.body.ok) {
                showErr((res.body && res.body.message) || L.error);
                return;
            }
            closeFinish();
            refreshAfterResult();
            if (window.pwToast) pwToast(L.boxSaved);
        }).catch(function () {
            btn.disabled = false;
            showErr(L.error);
        });
    });

    /* ── result tab actions ───────────────────────────────────── */
    document.getElementById('bundleUndo').addEventListener('click', function () {
        if (!state.closed || !state.itemId) return;
        var ask = (typeof window.confirmSwal === 'function')
            ? window.confirmSwal(L.undoConfirm, { isDelete: true })
            : Promise.resolve(window.confirm(L.undoConfirm));
        Promise.resolve(ask).then(function (ok) {
            if (!ok) return;
            var undoBtn = document.getElementById('bundleUndo');
            undoBtn.disabled = true;
            document.getElementById('bundleFinishError').hidden = true;
            post(itemUrl(URLS.revert), {})
                .then(function (res) {
                    undoBtn.disabled = false;
                    if (!res.body || !res.body.ok) {
                        showErr((res.body && res.body.message) || L.error);
                        return;
                    }
                    state.closed = false;
                    refreshAfterResult();
                    if (window.pwToast) pwToast(L.undone);
                    openFinish(state.itemId, { tab: 'edit' });
                })
                .catch(function () {
                    undoBtn.disabled = false;
                    showErr(L.error);
                });
        });
    });

    document.getElementById('bundleFinishSave').addEventListener('click', function () {
        var err = document.getElementById('bundleFinishError');
        err.hidden = true;
        var btn = document.getElementById('bundleFinishSave');
        btn.disabled = true;
        var rem = (document.querySelector('input[name="bundleRem"]:checked') || {}).value || 'tomorrow_same_zone';
        var duration = document.getElementById('bundleDuration').value;
        post(itemUrl(URLS.finish), {
            members: state.members.map(function (m) { return { task_id: m.task_id, state: (m.state === 'pending' ? 'skipped' : m.state), quantity: m.qty }; }),
            total_pages: document.getElementById('bundleTotalPages').value === '' ? null : parseFloat(document.getElementById('bundleTotalPages').value),
            duration_minutes: duration === '' ? null : parseInt(duration, 10),
            activity_type: state.activity,
            note: document.getElementById('bundleNote').value.trim() || null,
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
            refreshAfterResult();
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
@endonce
