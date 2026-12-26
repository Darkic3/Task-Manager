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

  /* Background data refresh is event driven. A minute tick only repaints
     the local clock/now marker; the rail is re-fetched when the tab comes
     back after this much staleness, never while the user is editing. */
  var STALE_MS = 5 * 60 * 1000;
  var lastLoadedAt = 0;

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
  function routinesHiddenStored() {
    try { return window.localStorage.getItem('pltoday.routines') === '0'; } catch (_) { return false; }
  }

  /* True while the person is filling a form or typing in the board. A
     background reload would replace that DOM and throw the input away. */
  function isUserEditing() {
    var ae = document.activeElement;
    if (ae && host.contains(ae)) {
      var tag = String(ae.tagName || '').toUpperCase();
      if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || ae.isContentEditable) return true;
    }
    return !!document.querySelector('.pl-today-form:not([hidden])');
  }

  /* Display helpers only: Persian digits and tabular numerals for text nodes.
     data-* attributes stay Latin because the action code reads them. */
  var FA_DIGITS = '۰۱۲۳۴۵۶۷۸۹';
  function isFa() { return String(document.documentElement.lang || '').indexOf('fa') === 0; }
  function num(v) {
    var s = String(v == null ? '' : v);
    return isFa() ? s.replace(/\d/g, function (d) { return FA_DIGITS[+d]; }) : s;
  }
  function pct(v) { return num(v) + (isFa() ? '٪' : '%'); }
  function hmLabel(minutes) {
    var m = Math.max(0, parseInt(minutes, 10) || 0);
    return num(Math.floor(m / 60) + ':' + pad2(m % 60));
  }
  function shortClock(v) { return String(v || '').slice(0, 5); }
  function isUntimedRoutine(r) { return r && r.kind === 'routine' && !r.start; }
  function chipOk(row, chip) {
    if (!chip) return false;
    if (chip.tone === 'time') return false;
    if (chip.tone === 'streak' && Number((row.meta && row.meta.streak) || 0) < 3) return false;
    return true;
  }
  var rowCommon = {
    computed: {
      hasTick: function () {
        var a = this.row.actions || [];
        return a.indexOf('toggle') !== -1 || a.indexOf('complete') !== -1;
      },
      visibleChips: function () {
        var row = this.row;
        return (row.chips || []).filter(function (c) { return chipOk(row, c); }).slice(0, 2);
      },
    },
    methods: { num: num },
  };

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
    showRoutines: !routinesHiddenStored(),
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

  /* One compact row line for every simple kind: [tick/lead] [title + meta]
     … [⋯]. The tick itself comes from the server-rendered actions HTML so
     every data-* action attribute stays untouched. */
  function simpleRowTemplate(withRoutine) {
    return '<div class="pl-today-row" :class="[\'is-\' + row.kind, \'is-\' + row.state, (row.meta && row.meta.project_color) ? \'has-project\' : \'\']"' +
      ' :style="(row.meta && row.meta.project_color) ? { \'--pj-c\': row.meta.project_color } : null"' +
      ' :data-row-key="row.key" :data-row-kind="row.kind" :data-time="row.start || \'\'" :data-end="row.end || \'\'"' +
      ' :data-plt-task="row.payload.task_id || \'\'" :data-plt-item="row.payload.plan_item_id || \'\'"' +
      ' :data-actions="(row.actions || []).join(\',\')" :draggable="row.can_drag ? \'true\' : null">' +
      '<span v-if="row.start" class="pl-today-clock" aria-hidden="true">{{ num(row.start) }}</span>' +
      '<span v-if="!hasTick" class="pl-today-lead" :class="\'is-\' + row.kind" aria-hidden="true">' +
        '<template v-if="row.kind === \'workout\'">🏋️</template>' +
        '<template v-else-if="row.kind === \'time\' || row.kind === \'daylog\'"><i class="pl-today-lead-dash"></i></template>' +
        '<i v-else class="bi" :class="row.state === \'completed\' ? \'bi-check-lg\' : \'bi-circle\'"></i>' +
      '</span>' +
      '<div class="pl-today-main">' +
        '<div class="pl-today-title-line">' +
          '<a v-if="row.open_href && row.kind !== \'routine\'" class="pl-today-title pl-today-open" :href="row.open_href" :title="row.title">{{ row.title }}</a>' +
          '<span v-else class="pl-today-title" :title="row.title">{{ row.title }}</span>' +
        '</div>' +
        '<div v-if="(row.meta && row.meta.project_name) || row.subtitle || visibleChips.length" class="pl-today-subline">' +
          '<span v-if="row.meta && row.meta.project_name" class="pl-today-proj"><i class="bi bi-folder2-open" aria-hidden="true"></i>{{ row.meta.project_name }}</span>' +
          '<span v-else-if="row.subtitle" class="pl-today-sub">{{ row.subtitle }}</span>' +
          '<span v-if="visibleChips.length" class="pl-today-chips">' +
            '<span v-for="(chip, i) in visibleChips" :key="i" class="pl-today-chip" :class="\'is-\' + (chip.tone || \'muted\')"' +
            ' :dir="chip.numeric ? \'ltr\' : null">' +
              '<i v-if="chip.icon" class="bi" :class="chip.icon" aria-hidden="true"></i> {{ chip.text }}' +
            '</span>' +
          '</span>' +
        '</div>' +
      '</div>' +
      '<div class="pl-today-actions" v-html="row.html.actions"></div>' +
      '<div class="pl-today-forms" v-html="row.html.forms"></div>' +
      (withRoutine ? '<div v-if="row.html.routine" class="pl-today-routine-slot" v-html="row.html.routine"></div>' : '') +
      '</div>';
  }

  var RowTask = { props: rowProps, mixins: [rowCommon], template: simpleRowTemplate(false) };

  /* A routine row shows the same full card as the routines box. The card HTML
     comes from the server; its buttons are the shared routine handlers. */
  var RowRoutine = {
    props: rowProps,
    template:
      '<div class="pl-today-row is-routine is-routine-card" :class="\'is-\' + row.state"' +
      ' :data-row-key="row.key" data-row-kind="routine" :data-time="row.start || \'\'" :data-end="row.end || \'\'"' +
      ' data-plt-task="" data-plt-item="" :data-actions="(row.actions || []).join(\',\')">' +
      '<div class="pl-today-routine-card" v-html="row.html && row.html.routine_card"></div>' +
      '</div>',
  };

  var RowWorkout = { props: rowProps, mixins: [rowCommon], template: simpleRowTemplate(false) };

  var RowFree = { props: rowProps, mixins: [rowCommon], template: simpleRowTemplate(false) };

  var RowBundle = {
    props: rowProps,
    computed: {
      members: function () { return this.row.members || []; },
      session: function () { return (this.row.meta && this.row.meta.session) || {}; },
      closed: function () { return !!this.session.closed_at; },
      sessionMinutes: function () { return parseInt(this.session.actual_minutes, 10) || 0; },
      sessionPages: function () { var p = parseFloat(this.session.pages); return isNaN(p) ? 0 : p; },
      sessionNote: function () { return String(this.session.note || '').slice(0, 120); },
      boxDone: function () { return this.members.filter(function (m) { return m.done; }).length; },
      boxComplete: function () { return this.members.length > 0 && this.boxDone === this.members.length; },
      boxMinutes: function () {
        return this.members.reduce(function (sum, m) { return sum + (parseInt(m.minutes, 10) || 0); }, 0);
      },
      metaLabel: function () {
        var out = num(this.boxDone) + '/' + num(this.members.length) + ' · ' + hmLabel(this.boxMinutes);
        if (this.sessionPages > 0) out += ' · ' + num(this.sessionPages) + ' ' + (this.labels.pages || 'pages');
        return out;
      },
      hasMembers: function () { return (this.row.actions || []).indexOf('bundle_members') !== -1; },
    },
    methods: {
      num: num,
      formId: function (name) { return 'plt-' + name + '-' + slug(this.row.key); },
      memberMeta: function (m) {
        var parts = [];
        if (m.done_quantity !== null && m.done_quantity !== undefined) parts.push(num(m.done_quantity));
        if (m.quantity) parts.push('/ ' + num(m.quantity) + (m.unit ? ' ' + m.unit : ''));
        else if (m.minutes) parts.push(num(m.minutes) + ' ' + (this.labels.min || 'min'));
        return parts.join(' ');
      },
      memberIcon: function (m) {
        if (m.done) return 'bi-check-lg';
        return (m.status === 'partial' || m.status === 'in_progress') ? 'bi-dash-lg' : 'bi-circle';
      },
      segClass: function (m) {
        if (m.done) return 'is-done';
        return (m.status === 'partial' || m.status === 'in_progress') ? 'is-partial' : '';
      },
    },
    template:
      '<div class="pl-today-row is-bundle" :class="\'is-\' + row.state"' +
      ' :data-row-key="row.key" data-row-kind="bundle" :data-time="row.start || \'\'" :data-end="row.end || \'\'"' +
      ' :data-plt-task="row.payload.task_id || \'\'" :data-plt-item="row.payload.plan_item_id || \'\'"' +
      ' :data-actions="(row.actions || []).join(\',\')" :draggable="row.can_drag ? \'true\' : null">' +
      '<span v-if="row.start" class="pl-today-clock" aria-hidden="true">{{ num(row.start) }}</span>' +
      '<details class="pl-today-bundle" :class="{ \'is-complete\': boxComplete }" name="plt-row-open">' +
        '<summary class="pl-today-bundle-sum">' +
          '<span class="pl-today-kindmark" aria-hidden="true">📦</span>' +
          '<span class="pl-today-bundle-main">' +
            '<span class="pl-today-bundle-title">{{ row.title }}</span>' +
            '<span class="pl-today-bundle-meta"><b>{{ metaLabel }}</b></span>' +
          '</span>' +
          '<span v-if="members.length" class="pl-today-bundle-steps" aria-hidden="true">' +
            '<i v-for="m in members" :key="m.task_id" :class="segClass(m)"></i>' +
          '</span>' +
          '<i class="bi bi-chevron-down pl-today-bundle-chev" aria-hidden="true"></i>' +
        '</summary>' +
        '<div class="pl-today-bundle-body">' +
          '<div v-if="sessionMinutes || sessionPages || sessionNote" class="pl-today-bundle-session">' +
            '<span v-if="sessionMinutes"><i class="bi bi-clock" aria-hidden="true"></i>{{ num(sessionMinutes) }} {{ labels.min }}</span>' +
            '<span v-if="sessionPages"><i class="bi bi-journal-text" aria-hidden="true"></i>{{ num(sessionPages) }} {{ labels.pages || \'pages\' }}</span>' +
            '<p v-if="sessionNote">{{ sessionNote }}</p>' +
          '</div>' +
          '<ul v-if="members.length" class="pl-today-member-list">' +
            '<li v-for="m in members" :key="m.task_id">' +
              '<button type="button" class="pl-today-member" :class="{ \'is-done\': m.done, \'is-readonly\': closed }"' +
              ' :data-plt-action="closed ? null : \'bundle-member\'" :data-plt-url="closed ? null : (m.update_url || null)"' +
              ' :data-plt-status="m.done ? \'pending\' : \'done\'" :disabled="closed || !m.update_url"' +
              ' :title="m.done ? labels.not_done : labels.done">' +
                '<span class="pl-today-member-tick" aria-hidden="true"><i class="bi" :class="memberIcon(m)"></i></span>' +
                '<span class="pl-today-member-title">{{ m.title }}</span>' +
                '<span v-if="m.minutes || m.quantity || m.done_quantity" class="pl-today-member-val" dir="ltr">{{ memberMeta(m) }}</span>' +
              '</button>' +
            '</li>' +
          '</ul>' +
          '<div v-if="row.payload.plan_item_id" class="pl-today-bundle-foot">' +
            '<button type="button" class="pl-today-bundle-btn is-primary" :data-bundle-finish="row.payload.plan_item_id">' +
              '<i class="bi" :class="closed ? \'bi-pencil\' : \'bi-flag\'" aria-hidden="true"></i>{{ closed ? labels.details : labels.record_result }}</button>' +
          '</div>' +
        '</div>' +
      '</details>' +
      '<div class="pl-today-actions" v-html="row.html.actions"></div>' +
      '<div class="pl-today-forms" v-html="row.html.forms"></div>' +
      '</div>',
  };

  /* Simple row for an unknown kind or as the error fallback. */
  var RowGeneric = {
    props: rowProps,
    mixins: [rowCommon],
    template:
      '<div class="pl-today-row" :class="[\'is-\' + row.kind, \'is-\' + row.state]"' +
      ' :data-row-key="row.key" :data-row-kind="row.kind" :data-time="row.start || \'\'"' +
      ' :data-actions="(row.actions || []).join(\',\')">' +
      '<span v-if="row.start" class="pl-today-clock" aria-hidden="true">{{ num(row.start) }}</span>' +
      '<span class="pl-today-lead" aria-hidden="true"><i class="bi bi-circle"></i></span>' +
      '<div class="pl-today-main">' +
        '<div class="pl-today-title-line">' +
          '<span class="pl-today-title">{{ row.title || row.key }}</span>' +
        '</div>' +
        '<div v-if="row.subtitle || visibleChips.length" class="pl-today-subline">' +
          '<span v-if="row.subtitle" class="pl-today-sub">{{ row.subtitle }}</span>' +
          '<span v-if="visibleChips.length" class="pl-today-chips">' +
            '<span v-for="(chip, i) in visibleChips" :key="i" class="pl-today-chip" :class="\'is-\' + (chip.tone || \'muted\')" :dir="chip.numeric ? \'ltr\' : null">{{ chip.text }}</span>' +
          '</span>' +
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
        return num(shortClock(this.zone.start_time)) + '–' + num(shortClock(this.zone.end_time));
      },
      visibleRows: function () {
        var rows = this.zone.rows || [];
        return state.showRoutines ? rows : rows.filter(function (r) { return r.kind !== 'routine'; });
      },
      isEmpty: function () { return this.visibleRows.length === 0; },
      zoneDone: function () {
        return this.visibleRows.filter(function (r) { return r.state === 'completed'; }).length;
      },
      untimedRoutines: function () {
        if (!state.showRoutines) return [];
        return this.visibleRows.filter(isUntimedRoutine);
      },
      otherRows: function () { return this.visibleRows.filter(function (r) { return !isUntimedRoutine(r); }); },
      freeLabel: function () {
        if (!this.zone.has_clock || this.startMin === null || this.endMin === null || this.endMin <= this.startMin) return '';
        return (this.labels.free || '') + ' · ' + hmLabel(this.endMin - this.startMin);
      },
      visibleGaps: function () {
        var mins = this.nowMin, isToday = date === todayStr();
        return (this.zone.gaps || []).filter(function (g) {
          var s = toMinutes(g.start);
          if (isToday && s !== null && s > mins) return false;
          return true;
        });
      },
    },
    methods: { num: num },
    template:
      '<section class="pl-today-group is-zone" :class="{ \'is-empty\': isEmpty, \'is-now\': isNow }"' +
      ' :data-group-key="zone.group_key" :data-zone-id="zone.id || \'\'" :data-start="zone.start_time || \'\'" :data-end="zone.end_time || \'\'">' +
      '<header class="pl-today-group-head">' +
        '<button type="button" class="pl-today-group-toggle" data-today-zone-toggle tabindex="-1">' +
          '<span class="pl-today-group-names">' +
            '<span class="pl-today-group-name">{{ zone.label }}</span>' +
            '<span v-if="zone.has_clock" class="pl-today-group-range"><bdi dir="ltr">{{ rangeLabel }}</bdi></span>' +
            '<span v-if="isEmpty && freeLabel" class="pl-today-group-free">{{ freeLabel }}</span>' +
            '<span v-if="!isEmpty" class="pl-today-group-done">{{ num(zoneDone) }}/{{ num(visibleRows.length) }} {{ labels.done }}</span>' +
          '</span>' +
        '</button>' +
        '<span v-if="zone.has_clock && !isEmpty && zone.pct !== null && zone.pct !== undefined" class="pl-today-group-meter" aria-hidden="true">' +
          '<span class="pl-today-group-bar"><i :style="{ width: Math.max(3, Math.min(100, zone.pct)) + \'%\' }"></i></span>' +
        '</span>' +
      '</header>' +
      '<div v-if="!isEmpty" :id="bodyId" class="pl-today-group-body" :class="{ \'has-clock\': zone.has_clock }"' +
        ' :data-start="zone.start_time || \'\'" :data-end="zone.end_time || \'\'">' +
        '<div v-if="untimedRoutines.length" class="pl-today-routine-strip">' +
          '<row-boundary v-for="row in untimedRoutines" :key="row.key" :row="row" :date="date" :labels="labels"></row-boundary>' +
        '</div>' +
        '<row-boundary v-for="row in otherRows" :key="row.key" :row="row" :date="date" :labels="labels"></row-boundary>' +
        '<template v-for="gap in visibleGaps" :key="gap.start">' +
          '<span v-if="gap.minutes < 30" class="pl-today-gap-notch" aria-hidden="true"></span>' +
          '<button v-else type="button" class="pl-today-gap" data-plt-gap-log' +
            ' :data-plt-gap-start="gap.start" :data-plt-gap-minutes="gap.minutes" :data-start="gap.start" :data-end="gap.end"' +
            ' :aria-label="(labels.log_work || labels.log) + \' \' + gap.start_label + \'–\' + gap.end_label">' +
            '<span class="pl-today-gap-time" dir="ltr">{{ gap.start_label }}–{{ gap.end_label }}</span>' +
            '<span class="pl-today-gap-free">{{ labels.free }}</span>' +
            '<span class="pl-today-gap-min">{{ gap.minutes_label }}</span>' +
            '<span class="pl-today-gap-cta"><i class="bi bi-pencil" aria-hidden="true"></i>{{ labels.log_work || labels.log }}</span>' +
          '</button>' +
        '</template>' +
      '</div>' +
      '</section>',
  };

  var RailGroup = {
    props: ['groupKey', 'variant', 'rows', 'label', 'hint', 'date', 'labels'],
    components: { RowBoundary: RowBoundary },
    computed: {
      bodyId: function () { return 'plTodayGroupBody-' + slug(this.groupKey); },
      visibleRows: function () {
        var rows = this.rows || [];
        return state.showRoutines ? rows : rows.filter(function (r) { return r.kind !== 'routine'; });
      },
      untimedRoutines: function () {
        if (!state.showRoutines) return [];
        return this.visibleRows.filter(isUntimedRoutine);
      },
      otherRows: function () { return this.visibleRows.filter(function (r) { return !isUntimedRoutine(r); }); },
    },
    methods: { num: num },
    template:
      '<section class="pl-today-group" :class="\'is-\' + variant" :data-group-key="groupKey" :data-zone-id="\'\'">' +
      '<header class="pl-today-group-head">' +
        '<button type="button" class="pl-today-group-toggle" data-today-zone-toggle tabindex="-1">' +
          '<span class="pl-today-group-names">' +
            '<span class="pl-today-group-name">{{ label }}</span>' +
            '<span class="pl-today-group-done">{{ num(visibleRows.length) }}</span>' +
          '</span>' +
        '</button>' +
      '</header>' +
      '<div :id="bodyId" class="pl-today-group-body">' +
        '<div v-if="untimedRoutines.length" class="pl-today-routine-strip">' +
          '<row-boundary v-for="row in untimedRoutines" :key="row.key" :row="row" :date="date" :labels="labels"></row-boundary>' +
        '</div>' +
        '<row-boundary v-for="row in otherRows" :key="row.key" :row="row" :date="date" :labels="labels"></row-boundary>' +
      '</div>' +
      '</section>',
  };

  var NowBar = { props: ['html'], template: '<div class="pl-nowbar-slot" v-html="html"></div>' };
  var DayPath = { props: ['html'], template: '<div class="pl-daypath-slot" v-html="html"></div>' };
  var PartSkel = { template: '<div class="pl-today-part-skel" aria-hidden="true"><i></i><i></i></div>' };
  /* Full-board placeholder shown the moment the island mounts, so the box
     keeps its shape while the rail data loads. */
  var BoardSkel = {
    template:
      '<div class="pl-today-skelboard" aria-hidden="true">' +
        '<div class="pl-skel-chips"><i style="width:82px"></i><i style="width:58px"></i><i style="width:78px"></i><i class="is-pct" style="width:46px"></i></div>' +
        '<div class="pl-skel-zone">' +
          '<div class="pl-skel-head"><i class="is-dot"></i><i class="is-name" style="width:96px"></i><i class="is-time" style="width:62px"></i><i class="is-meter"></i></div>' +
          '<div class="pl-skel-row"><i class="is-tick"></i><i class="is-line" style="width:62%"></i></div>' +
          '<div class="pl-skel-row"><i class="is-tick"></i><i class="is-line" style="width:44%"></i></div>' +
          '<div class="pl-skel-row"><i class="is-tick"></i><i class="is-line" style="width:54%"></i></div>' +
        '</div>' +
        '<div class="pl-skel-zone">' +
          '<div class="pl-skel-head"><i class="is-dot"></i><i class="is-name" style="width:74px"></i><i class="is-time" style="width:62px"></i><i class="is-meter"></i></div>' +
          '<div class="pl-skel-row"><i class="is-tick"></i><i class="is-line" style="width:70%"></i></div>' +
          '<div class="pl-skel-row"><i class="is-tick"></i><i class="is-line" style="width:38%"></i></div>' +
        '</div>' +
      '</div>',
  };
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
      PartSkel: PartSkel, BoardSkel: BoardSkel, PartErr: PartErr,
    },
    data: function () { return { state: state, date: date }; },
    computed: {
      hasRows: function () {
        var visible = function (r) { return state.showRoutines || r.kind !== 'routine'; };
        if ((state.unzoned || []).some(visible) || (state.routines || []).some(visible)) return true;
        return (state.zones || []).some(function (z) { return (z.rows || []).some(visible); });
      },
      labels: function () { return state.labels || {}; },
      untimedRows: function () {
        var rows = (state.unzoned || []).concat(state.routines || []);
        return state.showRoutines ? rows : rows.filter(function (r) { return r.kind !== 'routine'; });
      },
      openCount: function () {
        if (state.showRoutines) return (state.counts && state.counts.open) || 0;
        var all = [];
        (state.unzoned || []).forEach(function (r) { all.push(r); });
        (state.routines || []).forEach(function (r) { all.push(r); });
        (state.zones || []).forEach(function (z) { (z.rows || []).forEach(function (r) { all.push(r); }); });
        return all.filter(function (r) {
          return r.kind !== 'routine' && ['completed', 'skipped', 'cancelled', 'violated'].indexOf(r.state) === -1;
        }).length;
      },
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
      num: num,
      pctSign: pct,
      fmtElapsed: function (sec) { return formatElapsed(Number(sec || 0)); },
    },
    template:
      '<div id="plTodayRoot" class="pl-today" :data-date="date">' +
        '<div class="pl-today-cmdbar">' +
          '<div class="pl-today-cmdchips">' +
            '<button type="button" class="pl-today-cmd-chip is-goal" :class="{ \'is-on\': state.panel === \'goal\' }"' +
              ' :title="labels.today_goal" @click="togglePanel(\'goal\')">' +
              '🎯 <template v-if="goalChip"><b>{{ num(goalChip.target > 0 ? goalChip.target : goalChip.today) }}</b> {{ labels.min }}</template>' +
              '<template v-else><b>{{ labels.goal_setup || \'—\' }}</b></template>' +
            '</button>' +
            '<span class="pl-today-cmd-chip is-open"><b>{{ num(openCount) }}</b> {{ labels.open_word || \'open\' }}</span>' +
            '<button v-if="queueTotal > 0" type="button" class="pl-today-cmd-chip is-decision" :class="{ \'is-on\': state.panel === \'queue\' }"' +
              ' @click="togglePanel(\'queue\')"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ labels.decisions }} <b>{{ num(queueTotal) }}</b></button>' +
            '<span v-if="timerChip" class="pl-today-cmd-chip is-timer">' +
              '<i class="bi bi-stopwatch" aria-hidden="true"></i><b>{{ timerChip.title }}</b>' +
              '<span class="pl-today-cmd-timer" dir="ltr" :data-plt-elapsed="timerChip.elapsed">{{ fmtElapsed(timerChip.elapsed) }}</span>' +
              '<button type="button" class="pl-today-cmd-stop" data-plt-action="timer-stop" :aria-label="labels.done || \'Stop\'"><i class="bi bi-stop-fill" aria-hidden="true"></i></button>' +
            '</span>' +
            '<span class="pl-today-cmd-chip is-pct" :title="labels.day_progress + \' \' + dayPct + \'%\'">{{ pctSign(dayPct) }}</span>' +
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
          '<board-skel v-if="state.parts.rail === \'loading\'"></board-skel>' +
          '<part-err v-else-if="state.parts.rail === \'error\'" part="rail" :label="labels.loading || \'…\'" :retry-label="labels.retry || \'Retry\'"></part-err>' +
          '<template v-else>' +
            '<template v-if="hasRows">' +
              '<div v-if="state.zones.length" class="pl-today-railcol">' +
                '<rail-zone v-for="(z, zi) in state.zones" :key="z.group_key" :zone="z" :date="date" :labels="labels"' +
                  ' :style="{ \'--zi\': zi }"' +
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
  /* Rows that share time with another clocked row get a quiet marker. */
  function markOverlaps() {
    if (!body) return;
    body.querySelectorAll('.pl-today-group.is-zone').forEach(function (zone) {
      var rows = Array.prototype.slice.call(zone.querySelectorAll('.pl-today-row'));
      rows.forEach(function (r) { r.classList.remove('is-overlap'); });
      var items = [];
      rows.forEach(function (r) {
        var s = toMinutes(r.getAttribute('data-time'));
        var e = toMinutes(r.getAttribute('data-end'));
        if (s !== null && e !== null && e > s) items.push({ el: r, s: s, e: e });
      });
      for (var i = 0; i < items.length; i++) {
        for (var j = i + 1; j < items.length; j++) {
          if (items[i].s < items[j].e && items[j].s < items[i].e) {
            items[i].el.classList.add('is-overlap');
            items[j].el.classList.add('is-overlap');
          }
        }
      }
    });
  }

  /* Mark overlapping clocked rows. The current zone is shown by its own
     green header; no floating clock is drawn over the rows. */
  function paintRail() {
    var col = body.querySelector('.pl-today-railcol');
    if (!col) return;
    markOverlaps();
    var mark = col.querySelector('.pl-today-nowmark');
    if (mark) mark.remove();
    col.style.removeProperty('--plt-now-line');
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

  /* Never replace the rail while a form or a field is in use. After a submit
     the form is already hidden, so the action's own refresh still runs. */
  function canReload() { return !isUserEditing(); }

  function refreshRow(key) {
    if (!rowUrl || !key || !canReload()) return Promise.resolve(null);
    return api(urlFor(rowUrl, { date: date, key: key })).then(function (res) {
      applyRowPatch(res);
      lastLoadedAt = Date.now();
      return res;
    });
  }
  function refreshZone(zoneId) {
    if (!canReload()) return Promise.resolve(null);
    if (!rowUrl || !zoneId) return refresh();
    return api(urlFor(rowUrl, { date: date, zone: zoneId })).then(function (res) {
      applyZonePatch(res);
      lastLoadedAt = Date.now();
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
        lastLoadedAt = Date.now();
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
  function refreshRail(force) {
    if (!force && !canReload()) return Promise.resolve(null);
    var rail = loadPart('rail');
    loadOtherParts();
    return rail;
  }

  /* Full refresh of the island: rail first, then the rest in parallel.
     Background callers pass no force, so an open form keeps its input. */
  function refresh(force) {
    if (!url || (!force && !canReload())) return Promise.resolve(null);
    state.loading = true;
    body.setAttribute('aria-busy', 'true');
    var menus = openMenuSnapshot();
    var scroller = document.querySelector('main');
    var scrollTop = scroller ? scroller.scrollTop : (window.scrollY || 0);
    var rail = loadPart('rail');
    loadOtherParts();
    return rail.then(function (json) {
      restoreOpenMenus(menus);
      Vue.nextTick(function () {
        if (scroller) scroller.scrollTop = scrollTop; else window.scrollTo(0, scrollTop);
      });
      state.loading = false;
      body.removeAttribute('aria-busy');
      return json;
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
    var method = action === 'plan-remove' ? 'DELETE' : 'POST';
    var payload = {};
    if (action === 'task-postpone') payload = { mode: el.getAttribute('data-plt-mode') || 'clear' };
    if (action === 'plan-complete') payload = { execution_status: 'completed' };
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
      if (REMOVING[action]) {
        return refreshRail().then(function () {
          document.dispatchEvent(new CustomEvent('pltoday:loaded', { detail: { date: date, partial: true } }));
        });
      }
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

  /* ── one ticker: live elapsed + a local minute repaint ──
     The board data is not polled. The now marker, is-now zone and visible
     gaps are computed from the payload already loaded (state.nowMin). */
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
    if (ticks % 60 === 0) paintClock();
  }, 1000);

  window.addEventListener('scroll', function () { paintRail(); }, { passive: true });
  document.addEventListener('pltoday:routines', function (e) {
    var visible = !(e.detail && e.detail.visible === false);
    if (state.showRoutines !== visible) state.showRoutines = visible;
  });
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) return;
    paintClock();
    if (lastLoadedAt && Date.now() - lastLoadedAt >= STALE_MS && !isUserEditing()) refresh();
  });

  body.addEventListener('click', function (e) {
    var close = e.target.closest ? e.target.closest('[data-plt-panel-close]') : null;
    if (close) { state.panel = null; return; }
    var btn = e.target.closest ? e.target.closest('[data-plt-part-retry]') : null;
    if (!btn) return;
    var part = btn.getAttribute('data-plt-part-retry');
    if (part === 'rail') refreshRail(true); else loadPart(part);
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
    /* Goal and queue are tiny parts that load next to the rail. */
    loadPart('rail');
    loadOtherParts();
  }
  /* planner-today.js loads as a later deferred script and provides the URL
     builder; wait for it before the first request. */
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
