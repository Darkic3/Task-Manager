/* Merged «Today» board loader + row actions (phase 3).
 * Fetches the server-rendered body from #plTodayHost[data-url], keeps zone
 * collapse state in localStorage, runs the row capabilities against the same
 * endpoints as the timeline, and exposes a tiny refresh API.
 * Scoped to #plTodayHost; never touches the legacy tlx/task sections.
 */
(function () {
  'use strict';

  var host = document.getElementById('plTodayHost');
  if (!host) return;

  var body = document.getElementById('plTodayBody');
  var countEl = document.getElementById('plTodayCount');
  var url = host.getAttribute('data-url');
  var date = host.getAttribute('data-date') || '';
  var toastEl = document.getElementById('plTodayToast');
  var entryEditEl = document.getElementById('plTodayEntryEdit');
  var toastEntry = null;
  var toastTimer = null;
  var i18n = {
    loading: host.getAttribute('data-i-loading') || 'Loading…',
    error: host.getAttribute('data-i-error') || 'Could not load.',
    retry: host.getAttribute('data-i-retry') || 'Retry',
    now: host.getAttribute('data-i-now') || 'Now',
    generic: 'Something went wrong. Please try again.',
    whyNotDone: 'Why not done?',
    newTitle: 'New title',
    estimatedHours: 'Estimated hours',
    pagesRead: 'Pages read?',
    timerStarted: 'Timer started',
    timerError: 'Could not start the timer',
    studySaved: 'Study session saved ✓',
  };
  var i18nEl = document.getElementById('plTodayI18n');
  if (i18nEl) {
    try { Object.assign(i18n, JSON.parse(i18nEl.textContent || '{}')); } catch (_) {}
  }
  var lastPayload = null;

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  function send(actionUrl, method, data) {
    return fetch(actionUrl, {
      method: method || 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrf(),
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify(data || {}),
      credentials: 'same-origin',
    }).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (json) {
        if (!res.ok || json.ok === false) {
          throw new Error(json.message || i18n.generic);
        }
        return json;
      });
    });
  }

  function ask(message, value, opts) {
    if (typeof window.promptSwal === 'function') {
      return window.promptSwal(message, value == null ? '' : String(value), opts || {});
    }
    return Promise.resolve(window.prompt(message, value == null ? '' : value));
  }

  function showToast(message, entry) {
    if (!toastEl) return;
    toastEntry = entry && entry.id ? entry : null;
    var text = toastEl.querySelector('[data-plt-toast-text]');
    if (text) text.textContent = message || '';
    var edit = toastEl.querySelector('[data-plt-toast-edit]');
    if (edit) edit.hidden = !toastEntry;
    toastEl.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(hideToast, 6000);
  }

  function hideToast() {
    if (!toastEl) return;
    toastEl.hidden = true;
    toastEntry = null;
  }

  function openEntryEdit(entry) {
    if (!entryEditEl || !entry || !entry.id) return;
    var minutes = entryEditEl.querySelector('[name="minutes"]');
    var quantity = entryEditEl.querySelector('[name="quantity"]');
    if (minutes) minutes.value = entry.duration_minutes != null ? entry.duration_minutes : '';
    if (quantity) quantity.value = entry.pages != null ? entry.pages : '';
    entryEditEl.hidden = false;
    if (minutes) minutes.focus();
  }

  function after(json) {
    json = json || {};
    var entry = json.entry || null;
    var message = (entry && entry.summary) || json.message || null;
    return refresh().then(function () {
      if (message) showToast(message, entry);
    });
  }

  /* ── Zone collapse state ─────────────────────────────────────── */
  function zoneKey(key) {
    return 'pltoday.zone.' + key;
  }

  function setCollapsed(section, head, collapsed, persist) {
    var groupBody = section.querySelector('.pl-today-group-body');
    if (groupBody) groupBody.hidden = collapsed;
    head.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    section.classList.toggle('is-collapsed', collapsed);
    if (persist === false) return;
    try {
      localStorage.setItem(zoneKey(section.getAttribute('data-group-key') || ''), collapsed ? '1' : '0');
    } catch (_) {}
  }

  function applyZoneStates(scope) {
    if (!scope || !scope.querySelectorAll) return;
    scope.querySelectorAll('[data-today-zone-toggle]').forEach(function (head) {
      var section = head.closest('.pl-today-group');
      if (!section) return;
      var stored = null;
      try {
        stored = localStorage.getItem(zoneKey(section.getAttribute('data-group-key') || ''));
      } catch (_) {}
      if (stored === null) return;
      setCollapsed(section, head, stored === '1', false);
    });
  }

  function toMinutes(value) {
    var parts = String(value || '').split(':');
    if (parts.length < 2) return null;
    var h = parseInt(parts[0], 10);
    var m = parseInt(parts[1], 10);
    if (isNaN(h) || isNaN(m)) return null;
    return h * 60 + m;
  }

  /* Marks the zone that contains the current clock with a small «الان» badge. */
  function paintNow() {
    if (!body) return;
    var now = new Date();
    var mins = now.getHours() * 60 + now.getMinutes();
    var clock = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
    body.querySelectorAll('.pl-today-group.is-zone').forEach(function (section) {
      var start = toMinutes(section.getAttribute('data-start'));
      var end = toMinutes(section.getAttribute('data-end'));
      if (start === null || end === null || end < start) return;
      if (mins < start || mins > end) return;
      section.classList.add('is-now');
      var head = section.querySelector('.pl-today-group-toggle');
      if (!head || head.querySelector('.pl-today-zone-now')) return;
      var badge = document.createElement('span');
      badge.className = 'pl-today-zone-now';
      badge.dir = 'ltr';
      badge.textContent = '● ' + clock;
      badge.title = i18n.now;
      var chev = head.querySelector('.pl-today-group-chev');
      head.insertBefore(badge, chev || null);
    });
  }

  /* ── Load / refresh ─────────────────────────────────────────── */
  function errorBox() {
    var box = document.createElement('div');
    box.className = 'pl-today-error';
    var p = document.createElement('p');
    p.textContent = i18n.error;
    p.style.margin = '0';
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.setAttribute('data-pl-today-retry', '');
    btn.textContent = i18n.retry;
    box.appendChild(p);
    box.appendChild(btn);
    return box;
  }

  function refresh() {
    if (!url || !body) return Promise.resolve();
    body.setAttribute('aria-busy', 'true');
    body.innerHTML = '';
    var skel = document.createElement('div');
    skel.className = 'pl-today-skel';
    skel.textContent = i18n.loading;
    body.appendChild(skel);

    return fetch(url, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        if (!json || !json.ok || !json.html) throw new Error('bad payload');
        body.innerHTML = json.html;
        lastPayload = json;
        if (countEl) countEl.textContent = json.counts ? String(json.counts.items || '') : '';
        applyZoneStates(body);
        paintNow();
        body.removeAttribute('aria-busy');
        document.dispatchEvent(new CustomEvent('pltoday:loaded', { detail: { date: json.date } }));
      })
      .catch(function () {
        body.innerHTML = '';
        body.appendChild(errorBox());
        body.removeAttribute('aria-busy');
      });
  }

  /* ── Row actions ────────────────────────────────────────────── */
  function runAction(btn) {
    var action = btn.getAttribute('data-plt-action');
    var actionUrl = btn.getAttribute('data-plt-url');
    var actionDate = btn.getAttribute('data-plt-date') || date;

    switch (action) {
      case 'task-toggle':
        return send(actionUrl, 'POST', {}).then(after);
      case 'plan-complete':
        return send(actionUrl, 'POST', { execution_status: 'completed' }).then(after);
      case 'task-timer':
        if (window.plStartTaskTimer) {
          window.plStartTaskTimer(
            Number(btn.getAttribute('data-plt-task')),
            btn.getAttribute('data-plt-title') || '',
            btn.getAttribute('data-plt-project') || ''
          );
        }
        return;
      case 'plan-timer': {
        var timerPayload = { plan_item_id: Number(btn.getAttribute('data-plt-item')) };
        var timerTask = btn.getAttribute('data-plt-task');
        if (timerTask) timerPayload.task_id = Number(timerTask);
        if (window.TM && window.TM.start) {
          window.TM.start(timerPayload).then(function () {
            showToast(i18n.timerStarted);
            refresh();
          }).catch(function () { showToast(i18n.timerError); });
        }
        return;
      }
      case 'task-focus':
        if (window.openFocusWorkstation) {
          window.openFocusWorkstation(
            Number(btn.getAttribute('data-plt-task')),
            btn.getAttribute('data-plt-title') || '',
            btn.getAttribute('data-plt-project') || ''
          );
        }
        return;
      case 'task-study':
        return ask(i18n.pagesRead, '', { input: 'number' }).then(function (pages) {
          if (pages === null || pages === undefined) return;
          return send('/planner/tasks/' + btn.getAttribute('data-plt-task') + '/complete-study', 'POST',
            pages === '' ? {} : { pages: pages }).then(function (json) {
            return refresh().then(function () { showToast(i18n.studySaved, json.entry || null); });
          });
        });
      case 'task-postpone':
        return send(actionUrl, 'POST', { action: btn.getAttribute('data-plt-mode') }).then(after);
      case 'task-fail':
        return ask(i18n.whyNotDone, '').then(function (note) {
          if (note === null || note === undefined) return;
          return send(actionUrl, 'POST', { note: note || null }).then(after);
        });
      case 'task-unfail':
        return send(actionUrl, 'POST', {}).then(after);
      case 'task-rename':
        return ask(i18n.newTitle, btn.getAttribute('data-plt-value') || '').then(function (title) {
          if (!title) return;
          return send('/planner/tasks/' + btn.getAttribute('data-plt-task') + '/title', 'POST', { title: title }).then(after);
        });
      case 'task-estimate':
        return ask(i18n.estimatedHours, '', { input: 'number' }).then(function (hours) {
          if (hours === null || hours === undefined || hours === '') return;
          return send('/planner/tasks/' + btn.getAttribute('data-plt-task') + '/estimate', 'POST', { estimated_hours: hours }).then(after);
        });
      case 'assign-zone':
        return send(actionUrl, 'POST', {
          task_ids: [Number(btn.getAttribute('data-plt-task'))],
          date: date,
          day_zone_id: btn.getAttribute('data-plt-zone') ? Number(btn.getAttribute('data-plt-zone')) : null,
        }).then(after);
      case 'plan-carry':
      case 'plan-cancel':
        return send(actionUrl, 'POST', {}).then(after);
      case 'block':
        return send(actionUrl, 'PATCH', { state: btn.getAttribute('data-plt-next') }).then(after);
      case 'goal-class':
        return send(actionUrl, 'PATCH', { goal_class: btn.getAttribute('data-plt-goal') }).then(after);
      case 'routine-toggle':
      case 'routine-skip':
      case 'routine-postpone':
        return send(actionUrl + (actionUrl.indexOf('?') >= 0 ? '&' : '?') + 'date=' + encodeURIComponent(actionDate), 'POST', {}).then(after);
      case 'bundle-member':
        return send(actionUrl, 'PATCH', { status: btn.getAttribute('data-plt-status') }).then(after);
      default:
        return;
    }
  }

  /* ── Delegated events ──────────────────────────────────────── */
  host.addEventListener('click', function (e) {
    if (!e.target.closest) return;

    if (e.target.closest('[data-pl-today-retry]')) {
      refresh();
      return;
    }
    if (e.target.closest('[data-plt-toast-close]')) {
      hideToast();
      return;
    }
    if (e.target.closest('[data-plt-toast-edit]')) {
      openEntryEdit(toastEntry);
      return;
    }
    if (e.target.closest('[data-plt-entry-cancel]')) {
      if (entryEditEl) entryEditEl.hidden = true;
      return;
    }

    var formToggle = e.target.closest('[data-plt-form-toggle]');
    if (formToggle) {
      var formId = formToggle.getAttribute('data-plt-form-toggle');
      var formBox = formId ? document.getElementById(formId) : null;
      if (formBox) {
        var willOpen = formBox.hidden;
        host.querySelectorAll('.pl-today-form').forEach(function (box) { if (box !== formBox) box.hidden = true; });
        formBox.hidden = !willOpen;
        if (willOpen) {
          var first = formBox.querySelector('input,select,textarea');
          if (first) first.focus();
        }
      }
      var openMenu = formToggle.closest('details.pl-today-menu');
      if (openMenu) openMenu.removeAttribute('open');
      return;
    }

    var formClose = e.target.closest('[data-plt-form-close]');
    if (formClose) {
      var boxToClose = formClose.closest('.pl-today-form');
      if (boxToClose) boxToClose.hidden = true;
      return;
    }

    var head = e.target.closest('[data-today-zone-toggle]');
    if (head && host.contains(head)) {
      var section = head.closest('.pl-today-group');
      if (section) setCollapsed(section, head, head.getAttribute('aria-expanded') !== 'false', true);
      return;
    }

    var actionBtn = e.target.closest('[data-plt-action]');
    if (actionBtn && host.contains(actionBtn)) {
      var menu = actionBtn.closest('details.pl-today-menu');
      if (menu) menu.removeAttribute('open');
      runAction(actionBtn);
    }
  });

  host.addEventListener('submit', function (e) {
    var form = e.target.closest ? e.target.closest('form[data-plt-form]') : null;
    if (!form) return;
    e.preventDefault();

    var method = (form.getAttribute('data-plt-method') || 'POST').toUpperCase();
    var data = {};
    new FormData(form).forEach(function (value, key) {
      data[key] = value === '' ? null : value;
    });
    if (form.getAttribute('data-plt-form-kind') === 'bundle') {
      data.members = [];
      form.querySelectorAll('[data-member-row]').forEach(function (rowEl) {
        var stateEl = rowEl.querySelector('[data-member-state]');
        data.members.push({
          task_id: Number(rowEl.getAttribute('data-task')),
          state: stateEl ? stateEl.value : 'done',
        });
      });
    }

    var submitBtn = form.querySelector('[type="submit"]');
    if (submitBtn) submitBtn.disabled = true;
    send(form.action, method, data)
      .then(function (json) {
        var formBox = form.closest('.pl-today-form');
        if (formBox) formBox.hidden = true;
        return after(json);
      })
      .catch(function (err) { showToast(err.message || i18n.generic); })
      .finally(function () { if (submitBtn) submitBtn.disabled = false; });
  });

  if (entryEditEl) {
    var entryForm = entryEditEl.querySelector('form[data-plt-entry-edit]');
    if (entryForm) {
      entryForm.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!toastEntry || !toastEntry.id) return;
        var template = entryForm.getAttribute('data-url-template') || '';
        var entryUrl = template.replace('__ID__', String(toastEntry.id));
        var fd = new FormData(entryForm);
        var quantity = fd.get('quantity');
        send(entryUrl, 'PATCH', {
          minutes: fd.get('minutes'),
          quantity: quantity === '' ? null : quantity,
        }).then(function () {
          entryEditEl.hidden = true;
          hideToast();
          return refresh();
        }).catch(function (err) { showToast(err.message || i18n.generic); });
      });
    }
  }

  /* The shared add sheet dispatches tlx:changed after a successful add. */
  document.addEventListener('tlx:changed', function (e) {
    var changedDate = e && e.detail ? e.detail.date : null;
    if (!changedDate || changedDate === date) refresh();
  });

  window.PlannerToday = {
    refresh: refresh,
    payload: function () { return lastPayload; },
    get date() { return date; },
  };

  refresh();
})();
