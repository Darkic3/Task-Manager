/* Today rail island (Vue 3, vendored global build, no build step).
 *
 * Owns #plTodayBody only. Boots from GET /planner/today/fragment (JSON
 * contract + server-rendered HTML fragments for the now bar, the day path,
 * legend, queue, goal, actions menus and forms). Row-level actions do an
 * optimistic update and then patch a single row or zone through
 * GET /planner/today/row. Heavy sheets and forms stay the existing ones:
 * their clicks fall through to planner-today.js, whose refresh() delegates
 * to this island in Vue mode.
 *
 * Off switch: add ?vue=0 to the page URL (server then skips this script and
 * planner-today.js renders the plain HTML board as before).
 */
(function () {
  'use strict';

  var bridge = { active: false, refresh: function () { return Promise.resolve(null); }, refreshRow: function () {}, refreshZone: function () {} };
  window.PlannerTodayVue = bridge;

  /* Contract keys this island reads. Keep in sync with
     TodayContractService::CONTRACT_KEYS (the PHP test reads this constant). */
  var CONTRACT_KEYS = {
    "day": ["date", "zones", "unzoned", "routines", "now_next", "summary", "counts", "goal", "decision_queue", "periods", "labels", "html_parts", "html"],
    "zone": ["id", "name", "label", "kind", "start_time", "end_time", "has_clock", "start_label", "end_label", "capacity_minutes", "planned_minutes", "actual_minutes", "item_count", "pct", "done_pct", "left_label", "is_full", "is_empty", "count_label", "cap_label", "pct_label", "overlap", "gaps", "rows", "group_key", "variant"],
    "row": ["key", "kind", "title", "subtitle", "state", "start", "end", "zone_id", "group", "chips", "actions", "is_bundle", "members", "parent_task_id", "payload", "meta", "is_done", "can_drag", "open_href", "html"]
  };
  window.PlannerTodayVueContract = CONTRACT_KEYS;

  var host = document.getElementById('plTodayHost');
  var body = document.getElementById('plTodayBody');
  if (!host || !body || !window.Vue) return;
  if (host.getAttribute('data-vue') === '0') return;

  var Vue = window.Vue;
  var root = document.getElementById('plTodayRoot');
  var date = host.getAttribute('data-date') || (root && root.getAttribute('data-date')) || '';
  var url = host.getAttribute('data-url') || '';
  var rowUrl = host.getAttribute('data-row-url') || '';
  var csrfMeta = document.querySelector('meta[name="csrf-token"]');
  var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';
  var i18n = {};
  var i18nEl = document.getElementById('plTodayI18n');
  if (i18nEl) { try { i18n = JSON.parse(i18nEl.textContent || '{}'); } catch (_) {} }

  bridge.active = true;

  function pad2(n) { return String(n).padStart(2, '0'); }
  function esc(v) { return String(v == null ? '' : v).replace(/[&<>"]/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]; }); }
  function toMinutes(value) {
    var p = String(value || '').split(':');
    if (p.length < 2) return null;
    var h = parseInt(p[0], 10), m = parseInt(p[1], 10);
    if (isNaN(h) || isNaN(m)) return null;
    return h * 60 + m;
  }
  function slug(v) { return String(v || '').replace(/[^a-z0-9]+/gi, '-'); }
  function zoneKey(key) { return 'pltoday.zone.' + key; }
  function readStored(key) { try { return localStorage.getItem(zoneKey(key)); } catch (_) { return null; } }
  function writeStored(key, val) { try { localStorage.setItem(zoneKey(key), val ? '1' : '0'); } catch (_) {} }
  function todayStr() { var d = new Date(); return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()); }

  function api(urlToCall, method, payload) {
    return fetch(urlToCall, {
      method: method || 'GET',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      body: method && method !== 'GET' ? JSON.stringify(payload || {}) : undefined,
      credentials: 'same-origin',
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (json) {
        if (!res.ok || json.ok === false) throw new Error(json.message || i18n.generic || 'Error');
        return json;
      });
    });
  }

  function toast(message) {
    var box = document.getElementById('plTodayToast');
    if (!box || !message) return;
    var text = box.querySelector('[data-plt-toast-text]');
    if (text) text.textContent = message;
    box.hidden = false;
    clearTimeout(toast._t);
    toast._t = setTimeout(function () { box.hidden = true; }, 4000);
  }

  var state = Vue.reactive({
    zones: [], unzoned: [], routines: [],
    now_next: {}, summary: {}, counts: {}, goal: {}, decision_queue: {}, periods: {}, labels: {},
    html: { daypath: '', legend: '', queue: '', goal: '', empty: '' },
    parts: { rail: 'loading', goal: 'loading', queue: 'loading' },
    panel: null,
    collapsed: {},
    loading: false,
    nowMin: 0,
    clock: '',
    mountedAt: Date.now(),
  });

  function applyPayload(json) {
    state.zones = json.zones || [];
    state.unzoned = json.unzoned || [];
    state.routines = json.routines || [];
    state.now_next = json.now_next || {};
    state.summary = json.summary || {};
    state.counts = json.counts || {};
    state.goal = json.goal || {};
    state.decision_queue = json.decision_queue || { total: 0 };
    state.periods = json.periods || {};
    state.labels = json.labels || {};
    if (json.html_parts) mergeHtmlParts(json.html_parts);
    if (!readStoredAny()) syncCollapsedFromStorage();
  }
  function mergeHtmlParts(parts) {
    Object.keys(parts || {}).forEach(function (k) { if (parts[k] !== undefined && parts[k] !== null) state.html[k] = parts[k]; });
  }
  function readStoredAny() { return false; }
  function syncCollapsedFromStorage() {
    state.zones.forEach(function (z) {
      if (state.collapsed[z.group_key] === undefined) {
        var v = readStored(z.group_key);
        state.collapsed[z.group_key] = v === '1';
      }
    });
  }
  /* T3: zones have no accordion. Saved pltoday.zone.* keys are ignored and
     nothing is ever hidden by a stored collapse state. */
  function isCollapsed(key) { return false; }
  function setCollapsed(key, val) { /* no-op */ }

  /* ── shared row helpers ─────────────────────────────────────── */
  function stateIcon(row) {
    var s = row.state || 'pending';
    if (s === 'completed') return 'bi-check-circle-fill';
    if (s === 'skipped' || s === 'cancelled' || s === 'violated') return 'bi-x-circle-fill';
    if (s === 'in_progress' || s === 'partial') return 'bi-play-circle-fill';
    if (row.kind === 'routine') return 'bi-arrow-repeat';
    if (row.kind === 'workout') return 'bi-heart-pulse';
    return 'bi-circle';
  }
  var rowProps = ['row', 'date', 'labels'];

  var EMPTY = '<div></div>';

  var RowTask = {
    props: rowProps,
    computed: { stateIcon: function () { return stateIcon(this.row); } },
    template:
      '<div class="pl-today-row" :class="[\'is-\' + row.kind, \'is-\' + row.state]"' +
      ' :data-row-key="row.key" :data-row-kind="row.kind" :data-time="row.start || \'\'"' +
      ' :data-plt-task="row.payload.task_id || \'\'" :data-plt-item="row.payload.plan_item_id || \'\'"' +
      ' :data-actions="(row.actions || []).join(\',\')" :draggable="row.can_drag ? \'true\' : null">' +
      '<span class="pl-today-rail" aria-hidden="true"></span>' +
      '<span class="pl-today-state" aria-hidden="true"><i class="bi" :class="stateIcon"></i></span>' +
      '<div class="pl-today-main">' +
        '<div class="pl-today-title-line">' +
          '<span class="pl-today-title">{{ row.title }}</span>' +
          '<span v-if="row.kind === \'routine\'" class="pl-today-kind-badge is-routine"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>{{ labels.routine }}</span>' +
          '<span v-if="row.is_done" class="pl-today-done-badge"><i class="bi bi-check2" aria-hidden="true"></i>{{ labels.done }}</span>' +
          '<span v-if="row.subtitle" class="pl-today-sub">{{ row.subtitle }}</span>' +
        '</div>' +
        '<div v-if="row.chips && row.chips.length" class="pl-today-chips">' +
          '<span v-for="(chip, i) in row.chips.slice(0, 2)" :key="i" class="pl-today-chip" :class="\'is-\' + (chip.tone || \'muted\')"' +
          ' :dir="chip.numeric ? \'ltr\' : null" :style="chip.color ? { \'--chip-c\': chip.color } : null">' +
            '<i v-if="chip.icon" class="bi" :class="chip.icon" aria-hidden="true"></i> {{ chip.text }}' +
          '</span>' +
        '</div>' +
      '</div>' +
      '<div class="pl-today-actions" v-html="row.html.actions"></div>' +
      '<a v-if="row.open_href" class="pl-today-open" :href="row.open_href" :aria-label="labels.open"><i class="bi bi-arrow-up-right"></i></a>' +
      '<div class="pl-today-daybar-slot" v-html="row.html.daybar"></div>' +
      '<div class="pl-today-forms" v-html="row.html.forms"></div>' +
      '</div>',
  };

  var RowRoutine = {
    props: rowProps,
    computed: { stateIcon: function () { return stateIcon(this.row); } },
    template: null,
  };
  var _rowRoutineTemplate = (
    '<div class="pl-today-row" :class="[\'is-\' + row.kind, \'is-\' + row.state]"' +
    ' :data-row-key="row.key" :data-row-kind="row.kind" :data-time="row.start || \'\'"' +
    ' :data-plt-task="row.payload.task_id || \'\'" :data-plt-item="row.payload.plan_item_id || \'\'"' +
    ' :data-actions="(row.actions || []).join(\',\')" :draggable="row.can_drag ? \'true\' : null">' +
    '<span class="pl-today-rail" aria-hidden="true"></span>' +
    '<span class="pl-today-state" aria-hidden="true"><i class="bi" :class="stateIcon"></i></span>' +
    '<div class="pl-today-main">' +
      '<div class="pl-today-title-line">' +
        '<span class="pl-today-title">{{ row.title }}</span>' +
        '<span class="pl-today-kind-badge is-routine"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>{{ labels.routine }}</span>' +
        '<span v-if="row.is_done" class="pl-today-done-badge"><i class="bi bi-check2" aria-hidden="true"></i>{{ labels.done }}</span>' +
        '<span v-if="row.subtitle" class="pl-today-sub">{{ row.subtitle }}</span>' +
      '</div>' +
      '<div v-if="row.chips && row.chips.length" class="pl-today-chips">' +
        '<span v-for="(chip, i) in row.chips.slice(0, 2)" :key="i" class="pl-today-chip" :class="\'is-\' + (chip.tone || \'muted\')"' +
        ' :dir="chip.numeric ? \'ltr\' : null" :style="chip.color ? { \'--chip-c\': chip.color } : null">' +
          '<i v-if="chip.icon" class="bi" :class="chip.icon" aria-hidden="true"></i> {{ chip.text }}' +
        '</span>' +
      '</div>' +
    '</div>' +
    '<div class="pl-today-actions" v-html="row.html.actions"></div>' +
    '<a v-if="row.open_href" class="pl-today-open" :href="row.open_href" :aria-label="labels.open"><i class="bi bi-arrow-up-right"></i></a>' +
    '<div class="pl-today-daybar-slot" v-html="row.html.daybar"></div>' +
    '<div class="pl-today-forms" v-html="row.html.forms"></div>' +
    '<div v-if="row.html.routine" class="pl-today-routine-slot" v-html="row.html.routine"></div>' +
    '</div>'
  );
  RowRoutine.template = _rowRoutineTemplate;

  var _unusedRowRoutine = {
    props: rowProps,
    computed: { stateIcon: function () { return stateIcon(this.row); } },
    template:
      '<div class="pl-today-row" :class="[\'is-\' + row.kind, \'is-\' + row.state]"' +
      ' :data-row-key="row.key" :data-row-kind="row.kind" :data-time="row.start || \'\'"' +
      ' :data-plt-task="row.payload.task_id || \'\'" :data-plt-item="row.payload.plan_item_id || \'\'"' +
      ' :data-actions="(row.actions || []).join(\',\')" :draggable="row.can_drag ? \'true\' : null">' +
      '<span class="pl-today-rail" aria-hidden="true"></span>' +
      '<span class="pl-today-state" aria-hidden="true"><i class="bi" :class="stateIcon"></i></span>' +
      '<div class="pl-today-main">' +
        '<div class="pl-today-title-line">' +
          '<span class="pl-today-title">{{ row.title }}</span>' +
          '<span class="pl-today-kind-badge is-routine"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>{{ labels.routine }}</span>' +
          '<span v-if="row.is_done" class="pl-today-done-badge"><i class="bi bi-check2" aria-hidden="true"></i>{{ labels.done }}</span>' +
          '<span v-if="row.subtitle" class="pl-today-sub">{{ row.subtitle }}</span>' +
        '</div>' +
        '<div v-if="row.chips && row.chips.length" class="pl-today-chips">' +
          '<span v-for="(chip, i) in row.chips.slice(0, 2)" :key="i" class="pl-today-chip" :class="\'is-\' + (chip.tone || \'muted\')"' +
          ' :dir="chip.numeric ? \'ltr\' : null" :style="chip.color ? { \'--chip-c\': chip.color } : null">' +
            '<i v-if="chip.icon" class="bi" :class="chip.icon" aria-hidden="true"></i> {{ chip.text }}' +
          '</span>' +
        '</div>' +
      '</div>' +
      '<div class="pl-today-actions" v-html="row.html.actions"></div>' +
      '<a v-if="row.open_href" class="pl-today-open" :href="row.open_href" :aria-label="labels.open"><i class="bi bi-arrow-up-right"></i></a>' +
      '<div class="pl-today-daybar-slot" v-html="row.html.daybar"></div>' +
      '<div class="pl-today-forms" v-html="row.html.forms"></div>' +
      '</div>',
  };

  var RowWorkout = {
    props: rowProps,
    computed: { stateIcon: function () { return stateIcon(this.row); } },
    template:
      '<div class="pl-today-row" :class="[\'is-\' + row.kind, \'is-\' + row.state]"' +
      ' :data-row-key="row.key" :data-row-kind="row.kind" :data-time="row.start || \'\'"' +
      ' :data-plt-task="row.payload.task_id || \'\'" :data-plt-item="row.payload.plan_item_id || \'\'"' +
      ' :data-actions="(row.actions || []).join(\',\')" :draggable="row.can_drag ? \'true\' : null">' +
      '<span class="pl-today-rail" aria-hidden="true"></span>' +
      '<span class="pl-today-kindmark" aria-hidden="true">🏋️</span>' +
      '<span class="pl-today-state" aria-hidden="true"><i class="bi" :class="stateIcon"></i></span>' +
      '<div class="pl-today-main">' +
        '<div class="pl-today-title-line">' +
          '<span class="pl-today-title">{{ row.title }}</span>' +
          '<span v-if="row.is_done" class="pl-today-done-badge"><i class="bi bi-check2" aria-hidden="true"></i>{{ labels.done }}</span>' +
          '<span v-if="row.subtitle" class="pl-today-sub">{{ row.subtitle }}</span>' +
        '</div>' +
        '<div v-if="row.chips && row.chips.length" class="pl-today-chips">' +
          '<span v-for="(chip, i) in row.chips.slice(0, 2)" :key="i" class="pl-today-chip" :class="\'is-\' + (chip.tone || \'muted\')"' +
          ' :dir="chip.numeric ? \'ltr\' : null" :style="chip.color ? { \'--chip-c\': chip.color } : null">' +
            '<i v-if="chip.icon" class="bi" :class="chip.icon" aria-hidden="true"></i> {{ chip.text }}' +
          '</span>' +
        '</div>' +
      '</div>' +
      '<div class="pl-today-actions" v-html="row.html.actions"></div>' +
      '<a v-if="row.open_href" class="pl-today-open" :href="row.open_href" :aria-label="labels.open"><i class="bi bi-arrow-up-right"></i></a>' +
      '<div class="pl-today-daybar-slot" v-html="row.html.daybar"></div>' +
      '<div class="pl-today-forms" v-html="row.html.forms"></div>' +
      '</div>',
  };

  var RowFree = {
    props: rowProps,
    computed: { stateIcon: function () { return stateIcon(this.row); } },
    template:
      '<div class="pl-today-row" :class="[\'is-\' + row.kind, \'is-\' + row.state]"' +
      ' :data-row-key="row.key" :data-row-kind="row.kind" :data-time="row.start || \'\'"' +
      ' :data-plt-task="row.payload.task_id || \'\'" :data-plt-item="row.payload.plan_item_id || \'\'"' +
      ' :data-actions="(row.actions || []).join(\',\')" :draggable="row.can_drag ? \'true\' : null">' +
      '<span class="pl-today-rail" aria-hidden="true"></span>' +
      '<span class="pl-today-state" aria-hidden="true"><i class="bi" :class="stateIcon"></i></span>' +
      '<div class="pl-today-main">' +
        '<div class="pl-today-title-line">' +
          '<span class="pl-today-title">{{ row.title }}</span>' +
          '<span v-if="row.is_done" class="pl-today-done-badge"><i class="bi bi-check2" aria-hidden="true"></i>{{ labels.done }}</span>' +
          '<span v-if="row.subtitle" class="pl-today-sub">{{ row.subtitle }}</span>' +
        '</div>' +
        '<div v-if="row.chips && row.chips.length" class="pl-today-chips">' +
          '<span v-for="(chip, i) in row.chips.slice(0, 2)" :key="i" class="pl-today-chip" :class="\'is-\' + (chip.tone || \'muted\')"' +
          ' :dir="chip.numeric ? \'ltr\' : null" :style="chip.color ? { \'--chip-c\': chip.color } : null">' +
            '<i v-if="chip.icon" class="bi" :class="chip.icon" aria-hidden="true"></i> {{ chip.text }}' +
          '</span>' +
        '</div>' +
      '</div>' +
      '<div class="pl-today-actions" v-html="row.html.actions"></div>' +
      '<a v-if="row.open_href" class="pl-today-open" :href="row.open_href" :aria-label="labels.open"><i class="bi bi-arrow-up-right"></i></a>' +
      '<div class="pl-today-daybar-slot" v-html="row.html.daybar"></div>' +
      '<div class="pl-today-forms" v-html="row.html.forms"></div>' +
      '</div>',
  };

  var RowBundle = {
    props: rowProps,
    computed: {
      stateIcon: function () { return stateIcon(this.row); },
      members: function () { return this.row.members || []; },
      boxDone: function () { return this.members.filter(function (m) { return m.done; }).length; },
      boxPct: function () { return this.members.length ? Math.round(this.boxDone / this.members.length * 100) : 0; },
      boxComplete: function () { return this.members.length > 0 && this.boxDone === this.members.length; },
      boxMinutes: function () {
        return this.members.reduce(function (sum, m) { return sum + (parseInt(m.minutes, 10) || 0); }, 0);
      },
      hasFinish: function () { return (this.row.actions || []).indexOf('bundle_finish') !== -1; },
      hasMembers: function () { return (this.row.actions || []).indexOf('bundle_members') !== -1; },
    },
    methods: {
      formId: function (name) { return 'plt-' + name + '-' + slug(this.row.key); },
      metaText: function (m) {
        var parts = [];
        if (m.minutes) parts.push(m.minutes + ' ' + (this.labels.min || 'min'));
        if (m.quantity) parts.push(String(m.quantity) + (m.unit ? ' ' + m.unit : ''));
        return parts.join(' · ');
      },
      segClass: function (m) {
        if (m.done) return 'is-done';
        return (m.status === 'partial' || m.status === 'in_progress') ? 'is-partial' : '';
      },
    },
    template:
      '<div class="pl-today-row" :class="[\'is-bundle\', \'is-\' + row.state]"' +
      ' :data-row-key="row.key" data-row-kind="bundle" :data-time="row.start || \'\'"' +
      ' :data-plt-task="row.payload.task_id || \'\'" :data-plt-item="row.payload.plan_item_id || \'\'"' +
      ' :data-actions="(row.actions || []).join(\',\')" :draggable="row.can_drag ? \'true\' : null">' +
      '<span class="pl-today-rail" aria-hidden="true"></span>' +
      '<span class="pl-today-kindmark" aria-hidden="true">📦</span>' +
      '<span class="pl-today-state" aria-hidden="true"><i class="bi" :class="stateIcon"></i></span>' +
      '<div class="pl-today-main">' +
        '<div class="pl-today-title-line">' +
          '<span class="pl-today-title">{{ row.title }}</span>' +
          '<span v-if="row.is_done" class="pl-today-done-badge"><i class="bi bi-check2" aria-hidden="true"></i>{{ labels.done }}</span>' +
          '<span v-if="row.subtitle" class="pl-today-sub">{{ row.subtitle }}</span>' +
          '<span v-if="members.length" class="pl-today-rowsub">{{ members.length }} {{ labels.topics }}' +
            '<template v-if="boxMinutes > 0"> · {{ boxMinutes }} {{ labels.min }}</template></span>' +
        '</div>' +
        '<div v-if="members.length" class="pl-today-segbar" aria-hidden="true">' +
          '<i v-for="m in members" :key="m.task_id" :class="segClass(m)"></i>' +
        '</div>' +
        '<div v-if="members.length" class="pl-today-box" :class="{ \'is-done\': boxComplete }">' +
          '<div class="pl-today-box-top">' +
            '<span class="pl-today-box-icon" aria-hidden="true"><i class="bi bi-collection"></i></span>' +
            '<span class="pl-today-box-head">' +
              '<span class="pl-today-box-label">{{ labels.execution_box }}</span>' +
              '<span class="pl-today-box-sub">{{ boxDone }} / {{ members.length }} {{ labels.topics }}' +
                '<template v-if="boxComplete"> · {{ labels.done }}</template></span>' +
            '</span>' +
            '<span class="pl-today-box-count">{{ boxPct }}%</span>' +
          '</div>' +
          '<div class="pl-today-box-bar" role="progressbar" :aria-valuenow="boxPct" aria-valuemin="0" aria-valuemax="100"><i :style="{ width: boxPct + \'%\' }"></i></div>' +
          '<ul class="pl-today-box-list">' +
            '<li v-for="m in members" :key="m.task_id">' +
              '<button type="button" class="pl-today-box-item" :class="{ \'is-done\': m.done }"' +
              ' data-plt-action="bundle-member" :data-plt-url="m.update_url || null"' +
              ' :data-plt-status="m.done ? \'pending\' : \'done\'" :disabled="!m.update_url"' +
              ' :title="m.done ? labels.not_done : labels.done">' +
                '<i class="bi" :class="m.done ? \'bi-check-circle-fill\' : \'bi-circle\'" aria-hidden="true"></i>' +
                '<span class="pl-today-box-item-title">{{ m.title }}</span>' +
                '<span v-if="m.minutes || m.quantity" class="pl-today-box-item-meta" dir="ltr">{{ metaText(m) }}</span>' +
              '</button>' +
            '</li>' +
          '</ul>' +
          '<div v-if="hasFinish || hasMembers" class="pl-today-box-foot">' +
            '<button v-if="hasFinish" type="button" class="pl-today-box-btn is-primary" :data-plt-form-toggle="formId(\'bundle\')"><i class="bi bi-flag" aria-hidden="true"></i>{{ labels.record_result }}</button>' +
            '<button v-if="hasMembers" type="button" class="pl-today-box-btn" :data-plt-form-toggle="formId(\'box\')"><i class="bi bi-pencil" aria-hidden="true"></i>{{ labels.edit_box }}</button>' +
          '</div>' +
        '</div>' +
        '<div v-if="row.chips && row.chips.length" class="pl-today-chips">' +
          '<span v-for="(chip, i) in row.chips.slice(0, 2)" :key="i" class="pl-today-chip" :class="\'is-\' + (chip.tone || \'muted\')"' +
          ' :dir="chip.numeric ? \'ltr\' : null" :style="chip.color ? { \'--chip-c\': chip.color } : null">' +
            '<i v-if="chip.icon" class="bi" :class="chip.icon" aria-hidden="true"></i> {{ chip.text }}' +
          '</span>' +
        '</div>' +
      '</div>' +
      '<div class="pl-today-actions" v-html="row.html.actions"></div>' +
      '<a v-if="row.open_href" class="pl-today-open" :href="row.open_href" :aria-label="labels.open"><i class="bi bi-arrow-up-right"></i></a>' +
      '<div class="pl-today-daybar-slot" v-html="row.html.daybar"></div>' +
      '<div class="pl-today-forms" v-html="row.html.forms"></div>' +
      '</div>',
  };

  /* Simple row for an unknown kind or as the error fallback. */
  var RowGeneric = {
    props: rowProps,
    computed: { stateIcon: function () { return stateIcon(this.row); } },
    template:
      '<div class="pl-today-row" :class="[\'is-\' + row.kind, \'is-\' + row.state]"' +
      ' :data-row-key="row.key" :data-row-kind="row.kind" :data-time="row.start || \'\'"' +
      ' :data-actions="(row.actions || []).join(\',\')">' +
      '<span class="pl-today-state" aria-hidden="true"><i class="bi" :class="stateIcon"></i></span>' +
      '<div class="pl-today-main">' +
        '<div class="pl-today-title-line">' +
          '<span class="pl-today-title">{{ row.title || row.key }}</span>' +
          '<span v-if="row.subtitle" class="pl-today-sub">{{ row.subtitle }}</span>' +
        '</div>' +
        '<div v-if="row.chips && row.chips.length" class="pl-today-chips">' +
          '<span v-for="(chip, i) in row.chips.slice(0, 2)" :key="i" class="pl-today-chip" :class="\'is-\' + (chip.tone || \'muted\')" :dir="chip.numeric ? \'ltr\' : null">{{ chip.text }}</span>' +
        '</div>' +
      '</div>' +
      '<div class="pl-today-actions" v-html="row.html && row.html.actions"></div>' +
      '<div class="pl-today-forms" v-html="row.html && row.html.forms"></div>' +
      '</div>',
  };

  /* kind -> row component NAME (PascalCase). A nested component resolves
     children only from its own registry, so every rail section registers
     ROW_COMPONENTS below. An unknown kind becomes RowGeneric. */
  var ROW_KIND_MAP = { task: 'RowTask', plan: 'RowTask', standalone: 'RowTask', routine: 'RowRoutine', workout: 'RowWorkout', bundle: 'RowBundle', time: 'RowFree', daylog: 'RowFree' };
  function rowCompFor(row) { return ROW_KIND_MAP[row && row.kind] || 'RowGeneric'; }
  var ROW_COMPONENTS = {
    RowTask: RowTask, RowBundle: RowBundle, RowRoutine: RowRoutine,
    RowWorkout: RowWorkout, RowFree: RowFree, RowGeneric: RowGeneric,
  };

  /* One row = one boundary. A render error in a row never hides the other
     rows: the broken row becomes a simple title + ✓ line and the key is
     logged to the console. */
  var RowBoundary = {
    props: rowProps,
    components: ROW_COMPONENTS,
    data: function () { return { failed: false, comp: rowCompFor(this.row) }; },
    errorCaptured: function (err) {
      var key = this.row && this.row.key;
      try { console.error('[plToday] row render failed: ' + key, err); } catch (_) {}
      this.failed = true;
      return false;
    },
    template:
      '<div v-if="failed" class="pl-today-row is-fallback" :data-row-key="row.key" :data-row-kind="row.kind" :data-fallback="1">' +
        '<span class="pl-today-state" aria-hidden="true"><i class="bi bi-exclamation-triangle"></i></span>' +
        '<div class="pl-today-main"><div class="pl-today-title-line"><span class="pl-today-title">{{ row.title || row.key }}</span></div></div>' +
        '<div class="pl-today-actions"><button type="button" class="pl-today-act is-done" data-plt-action="row-fallback-done" :data-row-key="row.key" title="Done" aria-label="Done">✓</button></div>' +
      '</div>' +
      '<component v-else :is="comp" :row="row" :date="date" :labels="labels"></component>',
  };

  var RailZone = {
    props: ['zone', 'date', 'labels', 'nowMin', 'clock', 'nowTitle'],
    components: { RowBoundary: RowBoundary },
    computed: {
      bodyId: function () { return 'plTodayGroupBody-zone-' + this.zone.id; },
      startMin: function () { return toMinutes(this.zone.start_time); },
      endMin: function () { return toMinutes(this.zone.end_time); },
      isNow: function () {
        if (this.startMin === null || this.endMin === null || this.endMin < this.startMin) return false;
        return this.nowMin >= this.startMin && this.nowMin <= this.endMin;
      },
      rangeLabel: function () {
        if (!this.zone.has_clock) return '';
        return this.zone.start_label + '–' + this.zone.end_label;
      },
      visibleGaps: function () {
        var mins = this.nowMin, isToday = date === todayStr();
        return (this.zone.gaps || []).filter(function (g) {
          if ((g.minutes || 0) < 30) return false;
          var s = toMinutes(g.start);
          if (isToday && s !== null && s > mins) return false;
          return true;
        });
      },
      tone: function () {
        var palette = [['#6366f1', '#f5f6ff', '#e0e4ff'], ['#0ea5e9', '#f3f9ff', '#dbeeff'], ['#10b981', '#f2fdf8', '#d6f5e7'], ['#d97706', '#fffbf3', '#fdeccd'], ['#db2777', '#fff5fa', '#fbdceb'], ['#7c3aed', '#f8f5ff', '#e9defd']];
        var t = palette[(parseInt(this.zone.id || 0, 10) || 0) % palette.length];
        return { '--zone-c': t[0], '--zone-soft': t[1], '--zone-line': t[2] };
      },
    },
    template:
      '<section class="pl-today-group is-zone" :class="{ \'is-empty\': zone.is_empty, \'is-full\': zone.is_full, \'is-now\': isNow }"' +
      ' :data-group-key="zone.group_key" :data-zone-id="zone.id || \'\'" :data-start="zone.start_time || \'\'" :data-end="zone.end_time || \'\'" :style="tone">' +
      '<header class="pl-today-group-head">' +
        '<span class="pl-today-group-dot" aria-hidden="true"></span>' +
        '<button type="button" class="pl-today-group-toggle" data-today-zone-toggle tabindex="-1">' +
          '<span class="pl-today-group-names">' +
            '<span class="pl-today-group-name">{{ zone.label }}</span>' +
            '<span v-if="zone.has_clock" class="pl-today-group-range" dir="ltr">{{ rangeLabel }}</span>' +
            '<span v-if="zone.has_clock && zone.left_label" class="pl-today-group-left">{{ zone.left_label }}</span>' +
          '</span>' +
        '</button>' +
        '<button type="button" class="pl-today-group-add" data-pltoday-add="existing" :data-date="date" :data-zone-id="zone.id || \'\'"' +
          ' :data-zone-name="zone.name || \'\'" :data-start="zone.start_time || \'\'" :data-end="zone.end_time || \'\'"' +
          ' :aria-label="labels.add_aria" :title="labels.add_aria"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>' +
      '</header>' +
      '<div v-if="!zone.is_empty" :id="bodyId" class="pl-today-group-body" :class="{ \'has-clock\': zone.has_clock }"' +
        ' :data-start="zone.start_time || \'\'" :data-end="zone.end_time || \'\'">' +
        '<div v-if="zone.overlap" class="pl-today-overlap" role="note">⚠ {{ labels.overlap }}</div>' +
        '<row-boundary v-for="row in zone.rows" :key="row.key" :row="row" :date="date" :labels="labels"></row-boundary>' +
        '<div v-for="gap in visibleGaps" :key="gap.start" class="pl-today-gap" :data-plt-gap-start="gap.start" :data-plt-gap-minutes="gap.minutes">' +
          '<span class="pl-today-gap-line"></span>' +
          '<span class="pl-today-gap-time" dir="ltr">{{ gap.start_label }}–{{ gap.end_label }}</span>' +
          '<span class="pl-today-gap-min">{{ gap.minutes_label }}</span>' +
          '<span class="pl-today-gap-free">{{ labels.free }}</span>' +
          '<button type="button" class="pl-today-gap-btn" data-plt-gap-log :data-start="gap.start" :data-end="gap.end">{{ labels.log }}</button>' +
        '</div>' +
      '</div>' +
      '</section>',
  };

  var RailGroup = {
    props: ['groupKey', 'variant', 'rows', 'label', 'hint', 'date', 'labels'],
    components: { RowBoundary: RowBoundary },
    computed: {
      bodyId: function () { return 'plTodayGroupBody-' + slug(this.groupKey); },
    },
    template:
      '<section class="pl-today-group" :class="\'is-\' + variant" :data-group-key="groupKey" :data-zone-id="\'\'">' +
      '<header class="pl-today-group-head">' +
        '<span class="pl-today-group-dot" aria-hidden="true"></span>' +
        '<button type="button" class="pl-today-group-toggle" data-today-zone-toggle tabindex="-1">' +
          '<span class="pl-today-group-names">' +
            '<span class="pl-today-group-name">{{ label }}</span>' +
            '<span class="pl-today-group-count">{{ rows.length }}</span>' +
          '</span>' +
        '</button>' +
      '</header>' +
      '<div :id="bodyId" class="pl-today-group-body">' +
        '<row-boundary v-for="row in rows" :key="row.key" :row="row" :date="date" :labels="labels"></row-boundary>' +
      '</div>' +
      '</section>',
  };

  var NowBar = { props: ['html'], template: '<div class="pl-nowbar-slot" v-html="html"></div>' };
  var DayPath = { props: ['html'], template: '<div class="pl-daypath-slot" v-html="html"></div>' };
  var PartSkel = { template: '<div class="pl-today-part-skel" aria-hidden="true"><i></i><i></i></div>' };
  var PartErr = {
    props: ['part', 'label', 'retryLabel'],
    template: '<div class="pl-today-part-err" role="alert"><span>{{ label }}</span>' +
      '<button type="button" :data-plt-part-retry="part"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i> {{ retryLabel }}</button></div>',
  };

  var app = Vue.createApp({
    components: {
      RailZone: RailZone, RailGroup: RailGroup, RowBoundary: RowBoundary,
      RowTask: RowTask, RowBundle: RowBundle, RowRoutine: RowRoutine, RowWorkout: RowWorkout,
      RowFree: RowFree, RowGeneric: RowGeneric, NowBar: NowBar, DayPath: DayPath,
      PartSkel: PartSkel, PartErr: PartErr,
    },
    data: function () { return { state: state, date: date }; },
    computed: {
      hasRows: function () {
        return state.unzoned.length > 0 || state.routines.length > 0
          || state.zones.some(function (z) { return (z.item_count || 0) > 0; });
      },
      labels: function () { return state.labels || {}; },
      untimedRows: function () { return (state.unzoned || []).concat(state.routines || []); },
      openCount: function () { return (state.counts && state.counts.open) || 0; },
      queueTotal: function () { return (state.decision_queue && state.decision_queue.total) || 0; },
      dayPct: function () {
        var planned = Number((state.summary && state.summary.planned_minutes) || 0);
        var done = Number((state.summary && state.summary.done_minutes) || 0);
        return planned > 0 ? Math.min(100, Math.round(done / planned * 100)) : 0;
      },
      timerChip: function () {
        var t = state.now_next && state.now_next.timer;
        if (!t || t.status !== 'running') return null;
        return { title: t.title || '', elapsed: Number(t.elapsed || 0) };
      },
      goalChip: function () {
        var card = state.goal && state.goal.card;
        if (!card || !card.goal) return null;
        var today = Math.round(Number((card.today && card.today.minutes) || 0));
        var target = Math.round(Number((card.levels && card.levels.minutes && card.levels.minutes.target) || 0));
        return { today: today, target: target, pct: target > 0 ? Math.min(100, Math.round(today / target * 100)) : 0 };
      },
    },
    methods: {
      togglePanel: function (name) {
        state.panel = state.panel === name ? null : name;
      },
      todayStr: todayStr,
      fmtElapsed: function (sec) { return formatElapsed(Number(sec || 0)); },
    },
    template:
      '<div id="plTodayRoot" class="pl-today" :data-date="date">' +
        '<div class="pl-today-cmdbar">' +
          '<div class="pl-today-cmdchips">' +
            '<button type="button" class="pl-today-cmd-chip is-goal" :class="{ \'is-on\': state.panel === \'goal\' }"' +
              ' :title="labels.today_goal" @click="togglePanel(\'goal\')">' +
              '🎯 <template v-if="goalChip"><template v-if="goalChip.target > 0"><b dir="ltr">{{ goalChip.today }}/{{ goalChip.target }}</b>' +
              '<i class="pl-today-cmd-goalbar"><b :style="{ width: goalChip.pct + \'%\' }"></b></i></template>' +
              '<b v-else>{{ goalChip.today }} {{ labels.min }}</b></template>' +
              '<template v-else><b>{{ labels.goal_setup || \'—\' }}</b></template>' +
            '</button>' +
            '<span class="pl-today-cmd-chip is-open">{{ openCount }} {{ labels.open_word || \'open\' }}</span>' +
            '<button v-if="queueTotal > 0" type="button" class="pl-today-cmd-chip is-decision" :class="{ \'is-on\': state.panel === \'queue\' }"' +
              ' @click="togglePanel(\'queue\')"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ labels.decisions }} {{ queueTotal }}</button>' +
            '<span v-if="timerChip" class="pl-today-cmd-chip is-timer">' +
              '<i class="bi bi-stopwatch" aria-hidden="true"></i><b>{{ timerChip.title }}</b>' +
              '<span class="pl-today-cmd-timer" dir="ltr" :data-plt-elapsed="timerChip.elapsed">{{ fmtElapsed(timerChip.elapsed) }}</span>' +
              '<button type="button" class="pl-today-cmd-stop" data-plt-action="timer-stop" :aria-label="labels.done || \'Stop\'"><i class="bi bi-stop-fill" aria-hidden="true"></i></button>' +
            '</span>' +
            '<span class="pl-today-cmd-chip is-pct" dir="ltr" :title="labels.day_progress + \' \' + dayPct + \'%\'">{{ dayPct }}%</span>' +
          '</div>' +
          '<div class="pl-today-dayline" aria-hidden="true">' +
            '<i :style="{ width: dayPct + \'%\' }"></i>' +
            '<b v-if="date === todayStr()" :style="{ insetInlineStart: (state.nowMin / 1440 * 100) + \'%\' }"></b>' +
          '</div>' +
        '</div>' +
        '<div v-if="state.panel === \'goal\'" class="pl-today-panel" data-plt-panel="goal">' +
          '<div class="pl-today-panel-head"><span>{{ labels.today_goal }}</span><button type="button" data-plt-panel-close aria-label="{{ labels.close || \'Close\' }}">✕</button></div>' +
          '<div v-if="state.parts.goal === \'ready\'" class="pl-goal-slot" v-html="state.html.goal"></div>' +
          '<part-skel v-else-if="state.parts.goal === \'loading\'"></part-skel>' +
          '<part-err v-else part="goal" :label="labels.loading || \'…\'" :retry-label="labels.retry || \'Retry\'"></part-err>' +
        '</div>' +
        '<div v-if="state.panel === \'queue\'" class="pl-today-panel" data-plt-panel="queue">' +
          '<div class="pl-today-panel-head"><span>{{ labels.decisions }}</span><button type="button" data-plt-panel-close aria-label="{{ labels.close || \'Close\' }}">✕</button></div>' +
          '<div v-if="state.parts.queue === \'ready\'" class="pl-queue-slot" v-html="state.html.queue"></div>' +
          '<part-skel v-else-if="state.parts.queue === \'loading\'"></part-skel>' +
          '<part-err v-else part="queue" :label="labels.loading || \'…\'" :retry-label="labels.retry || \'Retry\'"></part-err>' +
        '</div>' +
        '<div class="pl-today-part" data-part="rail">' +
          '<part-skel v-if="state.parts.rail === \'loading\'"></part-skel>' +
          '<part-err v-else-if="state.parts.rail === \'error\'" part="rail" :label="labels.loading || \'…\'" :retry-label="labels.retry || \'Retry\'"></part-err>' +
          '<template v-else>' +
            '<template v-if="hasRows">' +
              '<div v-if="state.zones.length" class="pl-today-railcol">' +
                '<rail-zone v-for="z in state.zones" :key="z.group_key" :zone="z" :date="date" :labels="labels"' +
                  ' :now-min="state.nowMin" :clock="state.clock" :now-title="labels.now"></rail-zone>' +
              '</div>' +
              '<rail-group v-if="untimedRows.length" group-key="unzoned" variant="unzoned" :rows="untimedRows"' +
                ' :label="labels.unzoned" :hint="labels.unzoned_hint" :date="date" :labels="labels"></rail-group>' +
            '</template>' +
            '<div v-else class="pl-empty-slot" v-html="state.html.empty"></div>' +
          '</template>' +
        '</div>' +
      '</div>',
    mounted: function () {
      paintClock();
      this.$nextTick(paintRail);
    },
    updated: function () { this.$nextTick(paintRail); },
  });

  var mounted = false;
  function mountApp() {
    if (mounted) return;
    try {
      body.innerHTML = '<div id="pltVueRoot"></div>';
      app.mount('#pltVueRoot');
      mounted = true;
    } catch (err) {
      try { console.error('[plToday] island mount failed', err); } catch (_) {}
      fallbackToServer();
    }
  }
  app.config.errorHandler = function (err) {
    try { console.error('[plToday] island render failed', err); } catch (_) {}
    fallbackToServer();
  };

  /* ── whole-island fallback: show the server HTML with a small «simple view» bar ── */
  var fallbackBusy = false;
  function fallbackToServer() {
    if (fallbackBusy || !url) return;
    fallbackBusy = true;
    bridge.active = false;
    var notice = '<div class="pl-today-fallback-bar" role="status"><i class="bi bi-info-circle" aria-hidden="true"></i> '
      + esc(i18n.simpleView || 'Simple view') + '</div>';
    api(urlFor(url, { date: date })).then(function (json) {
      body.innerHTML = notice + (json && json.html ? json.html : '');
      body.removeAttribute('aria-busy');
      document.dispatchEvent(new CustomEvent('pltoday:loaded', { detail: { date: date, fallback: true } }));
    }).catch(function () {
      body.innerHTML = notice + '<div class="pl-today-error"><p>' + esc(i18n.generic || 'Error') + '</p></div>';
      body.removeAttribute('aria-busy');
    });
  }

  /* ── clock / rail paint ─────────────────────────────────────── */
  function paintClock() {
    var now = new Date();
    state.nowMin = now.getHours() * 60 + now.getMinutes();
    state.clock = pad2(now.getHours()) + ':' + pad2(now.getMinutes());
  }
  function paintRail() {
    var col = body.querySelector('.pl-today-railcol');
    if (!col) return;
    var nowZone = col.querySelector('.pl-today-group.is-now');
    if (!nowZone) { col.style.removeProperty('--plt-now-line'); }
    else { col.style.setProperty('--plt-now-line', Math.max(0, nowZone.offsetTop - col.offsetTop) + 'px'); }
  }

  /* ── store helpers ──────────────────────────────────────────── */
  function findRow(key) {
    var groups = [{ list: state.unzoned }, { list: state.routines }];
    state.zones.forEach(function (z) { groups.push({ list: z.rows, zone: z }); });
    for (var i = 0; i < groups.length; i++) {
      var list = groups[i].list || [];
      for (var j = 0; j < list.length; j++) {
        if (list[j].key === key) return { row: list[j], list: list, index: j, zone: groups[i].zone || null };
      }
    }
    return null;
  }
  function applyRowPatch(res) {
    var found = findRow(res.key);
    if (found) {
      found.list.splice(found.index, 1, res.row);
      if (found.zone && res.zone) {
        ['item_count', 'planned_minutes', 'actual_minutes', 'pct', 'done_pct', 'is_full', 'is_empty', 'count_label', 'cap_label', 'pct_label', 'left_label', 'overlap'].forEach(function (k) {
          if (res.zone[k] !== undefined) found.zone[k] = res.zone[k];
        });
      }
    }
    if (res.counts) state.counts = res.counts;
    if (res.summary) state.summary = res.summary;
    if (res.decision_queue) state.decision_queue = res.decision_queue;
    if (res.now_next) state.now_next = res.now_next;
  }
  function applyZonePatch(res) {
    var idx = state.zones.findIndex(function (z) { return String(z.id) === String(res.zone_id); });
    if (idx !== -1) state.zones.splice(idx, 1, res.zone);
    if (res.counts) state.counts = res.counts;
    if (res.summary) state.summary = res.summary;
    if (res.decision_queue) state.decision_queue = res.decision_queue;
    if (res.now_next) state.now_next = res.now_next;
  }

  function urlFor(base, params) {
    return window.PlannerToday && window.PlannerToday.url ? window.PlannerToday.url(base, params) : base;
  }

  function refreshRow(key) {
    if (!rowUrl || !key) return Promise.resolve(null);
    return api(urlFor(rowUrl, { date: date, key: key })).then(function (res) {
      applyRowPatch(res);
      return res;
    });
  }
  function refreshZone(zoneId) {
    if (!rowUrl || !zoneId) return refresh();
    return api(urlFor(rowUrl, { date: date, zone: zoneId })).then(function (res) {
      applyZonePatch(res);
      return res;
    });
  }

  function openMenuSnapshot() {
    var out = [];
    body.querySelectorAll('.pl-today-row').forEach(function (rowEl) {
      rowEl.querySelectorAll('details.pl-today-menu').forEach(function (d, i) {
        if (d.open) out.push(rowEl.getAttribute('data-row-key') + '|' + i);
      });
    });
    return out;
  }
  function restoreOpenMenus(snapshot) {
    if (!snapshot || !snapshot.length) return;
    Vue.nextTick(function () {
      snapshot.forEach(function (sig) {
        var parts = sig.split('|');
        var rowEl = body.querySelector('.pl-today-row[data-row-key="' + (window.CSS && CSS.escape ? CSS.escape(parts[0]) : parts[0]) + '"]');
        if (!rowEl) return;
        var d = rowEl.querySelectorAll('details.pl-today-menu')[parseInt(parts[1], 10)];
        if (d) d.open = true;
      });
    });
  }

  function applyRail(json) {
    state.zones = json.zones || [];
    state.unzoned = json.unzoned || [];
    state.routines = json.routines || [];
    state.periods = json.periods || {};
    if (json.labels) state.labels = json.labels;
    if (json.counts) state.counts = json.counts;
    if (json.summary) state.summary = json.summary;
    if (json.now_next) state.now_next = json.now_next;
    if (json.html_parts) mergeHtmlParts(json.html_parts);
  }

  /* ── staged loading: each part loads, fails and retries on its own ── */
  function loadPart(name) {
    if (!url) return Promise.resolve(null);
    state.parts[name] = 'loading';
    return api(urlFor(url, { date: date, part: name })).then(function (json) {
      if (name === 'rail') applyRail(json);
      if (name === 'goal') {
        state.goal = json.goal || {};
        if (json.labels) state.labels = json.labels;
        if (json.html_parts) mergeHtmlParts(json.html_parts);
      }
      if (name === 'queue') {
        state.decision_queue = json.decision_queue || { total: 0 };
        if (json.labels) state.labels = json.labels;
        if (json.html_parts) mergeHtmlParts(json.html_parts);
      }
      state.parts[name] = 'ready';
      if (name === 'rail') {
        mountApp();
        paintClock();
        var countEl = document.getElementById('plTodayCount');
        if (countEl && state.counts) countEl.textContent = String(state.counts.items || '');
        document.dispatchEvent(new CustomEvent('pltoday:loaded', { detail: { date: date } }));
      }
      return json;
    }).catch(function () {
      state.parts[name] = 'error';
      return null;
    });
  }
  function loadOtherParts() {
    return Promise.all([loadPart('goal'), loadPart('queue')]);
  }
  function refreshRail() {
    return loadPart('rail').then(function (json) { loadOtherParts(); return json; });
  }

  /* Full refresh of the island: rail first, then the rest in parallel. */
  function refresh() {
    if (!url) return Promise.resolve(null);
    state.loading = true;
    body.setAttribute('aria-busy', 'true');
    var menus = openMenuSnapshot();
    return loadPart('rail').then(function (json) {
      restoreOpenMenus(menus);
      state.loading = false;
      body.removeAttribute('aria-busy');
      return loadOtherParts().then(function () { return json; });
    });
  }

  /* ── quick actions: optimistic update, then one row/zone patch ── */
  var HANDLED = {
    'task-toggle': 1, 'routine-toggle': 1, 'plan-complete': 1, 'bundle-member': 1,
    'plan-carry': 1, 'plan-cancel': 1, 'task-postpone': 1, 'task-fail': 1, 'plan-remove': 1,
    'plan-timer': 1, 'task-timer': 1, 'timer-stop': 1,
    'routine-skip': 1, 'routine-postpone': 1, 'routine-step': 1, 'routine-step-skip': 1,
    'row-fallback-done': 1,
  };
  var REMOVING = { 'plan-carry': 1, 'plan-cancel': 1, 'task-postpone': 1, 'task-fail': 1, 'plan-remove': 1 };

  function removeRow(key) {
    var found = findRow(key);
    if (!found) return;
    found.list.splice(found.index, 1);
    if (found.zone) found.zone.item_count = found.list.length;
  }

  function optimistic(action, el) {
    var rowEl = el.closest ? el.closest('.pl-today-row') : null;
    var key = rowEl ? rowEl.getAttribute('data-row-key') : null;
    var found = key ? findRow(key) : null;
    if (!found) return { key: key, undo: function () {} };
    var row = found.row;
    var snapshot = JSON.parse(JSON.stringify(row));
    var undo = function () {
      var again = findRow(key);
      if (again) again.list.splice(again.index, 1, snapshot);
    };

    if (action === 'bundle-member') {
      var urlAttr = el.getAttribute('data-plt-url');
      var member = (row.members || []).filter(function (m) { return m.update_url === urlAttr; })[0];
      if (member) member.done = !member.done;
      return { key: key, undo: undo };
    }
    if (action === 'task-toggle' || action === 'routine-toggle' || action === 'plan-complete') {
      row.state = row.state === 'completed' ? 'pending' : 'completed';
      row.is_done = row.state === 'completed';
      return { key: key, undo: undo };
    }
    if (REMOVING[action]) {
      removeRow(key);
      return { key: key, undo: undo };
    }
    return { key: key, undo: undo };
  }

  function refreshAfterAction(key) {
    if (key) {
      return refreshRow(key).then(function () {
        document.dispatchEvent(new CustomEvent('pltoday:loaded', { detail: { date: date, partial: true, key: key } }));
      });
    }
    return refreshRail().then(function () {
      document.dispatchEvent(new CustomEvent('pltoday:loaded', { detail: { date: date, partial: true } }));
    });
  }

  function runAction(action, el) {
    var actionUrl = el.getAttribute('data-plt-url');
    var op = optimistic(action, el);
    var targetUrl = el.getAttribute('data-plt-url');
    var method = 'POST';
    var payload = {};
    if (action === 'task-postpone') payload = { mode: el.getAttribute('data-plt-mode') || 'clear' };
    if (action === 'bundle-member') payload = { status: el.getAttribute('data-plt-status') || 'done' };
    if (action === 'routine-skip' || action === 'routine-postpone' || action === 'routine-step' || action === 'routine-step-skip' || action === 'routine-toggle') {
      payload = { date: el.getAttribute('data-plt-date') || date };
    }

    /* Timer actions talk to the timer module, then patch only this row. */
    if (action === 'plan-timer') {
      if (!(window.TM && window.TM.start)) return;
      var tp = { plan_item_id: Number(el.getAttribute('data-plt-item')) };
      var tt = el.getAttribute('data-plt-task');
      if (tt) tp.task_id = Number(tt);
      window.TM.start(tp).then(function () {
        toast(i18n.timerStarted || 'Timer started');
        return refreshAfterAction(op.key);
      }).catch(function () { toast(i18n.timerError || i18n.generic || 'Error'); });
      return;
    }
    if (action === 'row-fallback-done') {
      refreshRow(el.getAttribute('data-row-key') || '').catch(function () {});
      return;
    }
    if (action === 'timer-stop') {
      if (window.TM && window.TM.stop) {
        window.TM.stop().then(function () { return refreshAfterAction(op.key); }).catch(function () { toast(i18n.generic || 'Error'); });
        return;
      }
    }
    if (action === 'task-timer') {
      if (window.plStartTaskTimer) {
        window.plStartTaskTimer(Number(el.getAttribute('data-plt-task')), el.getAttribute('data-plt-title') || '', el.getAttribute('data-plt-project') || '');
      }
      setTimeout(function () { refreshAfterAction(op.key); }, 500);
      return;
    }

    if (!targetUrl) { op.undo(); return; }

    api(targetUrl, method, payload).then(function (json) {
      if (json && json.message) toast(json.message);
      try { if (window.TM && window.TM.sync) window.TM.sync(); } catch (_) {}
      return refreshAfterAction(op.key);
    }).catch(function () {
      op.undo();
      toast(i18n.generic || 'Error');
    });
  }

  body.addEventListener('click', function (e) {
    var el = e.target.closest ? e.target.closest('[data-plt-action]') : null;
    if (!el) return;
    var action = el.getAttribute('data-plt-action');
    if (!HANDLED[action]) return;
    e.preventDefault();
    e.stopPropagation();
    runAction(action, el);
  }, true);

  /* ── one ticker: live elapsed + one payload refresh per minute ── */
  var ticks = 0;
  function formatElapsed(total) {
    var h = Math.floor(total / 3600), m = Math.floor((total % 3600) / 60), s = total % 60;
    return pad2(h) + ':' + pad2(m) + ':' + pad2(s);
  }
  setInterval(function () {
    ticks++;
    body.querySelectorAll('[data-plt-elapsed]').forEach(function (el) {
      var base = parseInt(el.getAttribute('data-plt-elapsed'), 10) || 0;
      if (!el._t0) el._t0 = Date.now();
      el.textContent = formatElapsed(base + Math.floor((Date.now() - el._t0) / 1000));
    });
    if (ticks % 60 === 0) {
      paintClock();
      if (!document.hidden) refresh();
    }
  }, 1000);

  window.addEventListener('scroll', function () { paintRail(); }, { passive: true });
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) { paintClock(); refresh(); }
  });

  body.addEventListener('click', function (e) {
    var close = e.target.closest ? e.target.closest('[data-plt-panel-close]') : null;
    if (close) { state.panel = null; return; }
    var btn = e.target.closest ? e.target.closest('[data-plt-part-retry]') : null;
    if (!btn) return;
    var part = btn.getAttribute('data-plt-part-retry');
    if (part === 'rail') refreshRail(); else loadPart(part);
  });

  bridge.refresh = refresh;
  bridge.refreshRail = refreshRail;
  bridge.refreshRow = refreshRow;
  bridge.refreshZone = refreshZone;

  /* Boot: use the initial Blade body as placeholder, then take over the data. */
  if (body.querySelector('#plTodayRoot')) {
    body.setAttribute('aria-busy', 'true');
  }
  function boot() {
    try { mountApp(); } catch (err) { fallbackToServer(); return; }
    loadPart('rail').then(function (json) {
      if (!json) return null;
      return loadOtherParts();
    });
  }
  /* planner-today.js loads as a later deferred script and provides the URL
     builder; wait for it before the first request. */
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
