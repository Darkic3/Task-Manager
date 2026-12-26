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
  var nownextUrl = host.getAttribute('data-nownext-url');
  var addUrl = host.getAttribute('data-add-url');
  var reorderUrl = host.getAttribute('data-reorder-url');
  var moveUrlTemplate = host.getAttribute('data-move-url-template');
  var reviewUrl = host.getAttribute('data-review-url');
  var reviewApplyUrl = host.getAttribute('data-review-apply-url');
  var date = host.getAttribute('data-date') || '';
  var toastEl = document.getElementById('plTodayToast');
  var entryEditEl = document.getElementById('plTodayEntryEdit');
  var modalBackdrop = document.getElementById('plTodayModalBackdrop');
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
    deleteLog: 'Delete this log? This cannot be undone.',
  };
  var i18nEl = document.getElementById('plTodayI18n');
  if (i18nEl) {
    try { Object.assign(i18n, JSON.parse(i18nEl.textContent || '{}')); } catch (_) {}
  }
  var lastPayload = null;

  /* Routines visibility: a persisted switch in the board header. The Vue rail
     filters its rows from the same key; a CSS class covers the simple view. */
  var routinesToggle = document.getElementById('plTodayRoutinesToggle');
  var routinesHidden = false;
  try { routinesHidden = window.localStorage.getItem('pltoday.routines') === '0'; } catch (_) {}
  function applyRoutinesVisibility(announce) {
    host.classList.toggle('pl-routines-hidden', routinesHidden);
    if (routinesToggle) {
      routinesToggle.classList.toggle('is-off', routinesHidden);
      routinesToggle.setAttribute('aria-pressed', routinesHidden ? 'false' : 'true');
      var label = routinesHidden
        ? routinesToggle.getAttribute('data-label-show')
        : routinesToggle.getAttribute('data-label-hide');
      if (label) routinesToggle.setAttribute('title', label);
    }
    if (announce) {
      document.dispatchEvent(new CustomEvent('pltoday:routines', { detail: { visible: !routinesHidden } }));
    }
  }
  applyRoutinesVisibility(false);
  if (routinesToggle) {
    routinesToggle.addEventListener('click', function () {
      routinesHidden = !routinesHidden;
      try { window.localStorage.setItem('pltoday.routines', routinesHidden ? '0' : '1'); } catch (_) {}
      applyRoutinesVisibility(true);
    });
  }

  /* When the Vue rail island is active it owns #plTodayBody. This script keeps
     the heavy sheets/forms and delegates its refresh to the island. */
  function vueActive() {
    return !!(window.PlannerTodayVue && window.PlannerTodayVue.active);
  }

  /* The Today filter has one merged add box (browse + select + time box).
     It replaces the shared sheet here only; other views keep their own boxes. */
  function openAddBox(tab, opts) {
    var map = { task: 'existing', existing: 'existing', plan: 'new', new: 'new', log: 'log' };
    if (window.PlannerTodayAdd) {
      window.PlannerTodayAdd.open(map[tab] || 'existing', opts || null);
      return;
    }
    if (window.openPlansAddSheet) {
      window.openPlansAddSheet({ date: date, start: (opts || {}).start || '', end: (opts || {}).end || '' }, tab === 'log' ? 'log' : (tab === 'plan' ? 'plan' : 'task'));
      return;
    }
    var opener = host.querySelector('[data-pltoday-add], [data-plans-add]');
    if (opener) opener.click();
  }

  /* Single URL builder for this view: replaces an existing query key instead
     of appending a second one (e.g. data-url already carries ?date=...). */
  function buildUrl(base, params) {
    if (!base) return '';
    var u = new URL(base, window.location.origin);
    Object.keys(params || {}).forEach(function (k) {
      if (params[k] !== undefined && params[k] !== null && params[k] !== '') {
        u.searchParams.set(k, String(params[k]));
      }
    });
    return u.pathname + u.search + u.hash;
  }

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  /* After a drag: refresh only the rail part when the Vue island owns the body. */
  /* Command-bar chips open one panel at a time (plain HTML fallback). */
  function bindCommandBar() {
    if (!host) return;
    host.addEventListener('click', function (e) {
      var chip = e.target.closest ? e.target.closest('[data-plt-toggle-panel]') : null;
      if (!chip || vueActive()) return;
      var name = chip.getAttribute('data-plt-toggle-panel');
      host.querySelectorAll('[data-plt-panel]').forEach(function (p) {
        p.hidden = p.getAttribute('data-plt-panel') === name ? !p.hidden : true;
      });
    });
  }
  bindCommandBar();

  function afterDrag() {
    if (vueActive() && window.PlannerTodayVue.refreshRail) {
      return window.PlannerTodayVue.refreshRail();
    }
    return refresh();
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

  function anyOpenForm() {
    return host.querySelector('.pl-today-form:not([hidden])');
  }

  function syncModalBackdrop() {
    if (!modalBackdrop) return;
    modalBackdrop.hidden = !anyOpenForm();
  }

  /* Move an open modal to the host root: it leaves transformed or clipped
     row/zone ancestors, so the fixed layer sits above the backdrop. */
  function parkForm(box) {
    if (!box || box.parentElement === host) return;
    box._plHome = box.parentElement;
    host.appendChild(box);
  }

  function unparkForm(box) {
    if (!box) return;
    var home = box._plHome;
    box._plHome = null;
    if (home && home.isConnected) home.appendChild(box);
    else if (box.parentElement === host) box.remove();
  }

  function closeOpenForms(except) {
    host.querySelectorAll('.pl-today-form').forEach(function (box) {
      if (box === except || box.hidden) return;
      box.hidden = true;
      unparkForm(box);
      if (box.id) {
        host.querySelectorAll('[data-plt-form-toggle="' + box.id + '"]').forEach(function (b) {
          b.setAttribute('aria-expanded', 'false');
        });
      }
    });
    syncModalBackdrop();
  }

  function syncScheduleZone(timeInput) {
    var rowBox = timeInput.closest ? timeInput.closest('[data-plt-schedule],[data-plt-move]') : null;
    if (!rowBox) return;
    var select = rowBox.querySelector('select[name="day_zone_id"]');
    if (!select) return;
    var value = String(timeInput.value || '');
    if (!/^\d{2}:\d{2}$/.test(value)) return;
    var match = null;
    Array.prototype.forEach.call(select.options, function (opt) {
      if (match) return;
      var s = opt.getAttribute('data-start');
      var e = opt.getAttribute('data-end');
      if (!s || !e) return;
      if (value >= s && value < e) match = opt;
    });
    if (match) select.value = match.value;
  }

  /* Keep dynamically rendered Jalali pickers in sync with their hidden
     Gregorian input (the layout's DOMContentLoaded binding only covers
     inputs that exist on first load; Today rows arrive by fetch). */
  function syncJalaliInput(vis) {
    if (!vis || typeof window.jalaliToGregorian !== 'function') return;
    var hidden = document.getElementById(vis.getAttribute('data-target'));
    if (!hidden) return;
    var withTime = !vis.hasAttribute('data-jdp-only-date');
    var next = window.jalaliToGregorian(vis.value, withTime);
    if (hidden.value !== next) {
      hidden.value = next;
      hidden.dispatchEvent(new Event('input', { bubbles: true }));
      hidden.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }

  function syncJalaliFor(root) {
    if (!root || !root.querySelectorAll) return;
    root.querySelectorAll('[data-jdp][data-target]').forEach(function (vis) {
      syncJalaliInput(vis);
    });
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

  function after(json, rowKey) {
    json = json || {};
    var entry = json.entry || null;
    var message = (entry && entry.summary) || json.message || null;
    try { if (window.TM && window.TM.sync) window.TM.sync(); } catch (_) {}
    var done = rowKey && vueActive()
      ? window.PlannerTodayVue.refreshRow(rowKey).catch(function () {
          /* The row left this day (deleted or moved): reload the rail. */
          return window.PlannerTodayVue.refreshRail ? window.PlannerTodayVue.refreshRail() : refresh();
        }).then(function () { if (!vueActive()) refresh(); })
      : refresh();
    return done.then(function () {
      if (message) showToast(message, entry);
    });
  }

  function findRow(itemId, taskId) {
    if (!body) return null;
    var selector = itemId
      ? '[data-plt-item="' + itemId + '"]'
      : (taskId ? '[data-plt-task="' + taskId + '"]' : null);
    return selector ? body.querySelector(selector) : null;
  }

  function revealRow(row) {
    if (!row) return;
    var group = row.closest('.pl-today-group');
    if (group) {
      var head = group.querySelector('[data-today-zone-toggle]');
      if (head && head.getAttribute('aria-expanded') === 'false') setCollapsed(group, head, false, true);
    }
    try { row.scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch (_) { row.scrollIntoView(); }
    row.classList.add('is-flash');
    setTimeout(function () { row.classList.remove('is-flash'); }, 1600);
  }

  /* ── Day review ─────────────────────────────────────────────── */
  function closeReview() {
    var box = document.getElementById('plTodayReview');
    if (!box) return;
    box.hidden = true;
    box.innerHTML = '';
  }

  function openReview() {
    var box = document.getElementById('plTodayReview');
    if (!box || !reviewUrl) return;
    box.hidden = false;
    box.innerHTML = '<div class="pl-today-review-loading">' + i18n.loading + '</div>';
    fetch(reviewUrl, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        if (!json || !json.ok || !json.html) throw new Error('bad payload');
        box.innerHTML = json.html;
      })
      .catch(function () {
        closeReview();
        showToast(i18n.generic);
      });
  }

  function submitReview(form) {
    var items = [];
    form.querySelectorAll('[data-review-row]').forEach(function (rowEl) {
      var actionEl = rowEl.querySelector('[data-review-action]');
      var action = actionEl ? actionEl.value : 'keep';
      if (!action || action === 'keep') return;
      var item = {
        kind: rowEl.getAttribute('data-kind'),
        id: Number(rowEl.getAttribute('data-id')),
        action: action,
      };
      var dateEl = rowEl.querySelector('[data-review-date]');
      if (action === 'date' && dateEl && dateEl.value) item.date = dateEl.value;
      var sessionId = rowEl.getAttribute('data-session-id');
      if (sessionId) item.session_id = Number(sessionId);
      items.push(item);
    });

    var payload = { date: date, items: items };
    var reflection = form.querySelector('[name="reflection"]');
    var reflectionId = form.querySelector('[name="reflection_id"]');
    var sleepTime = form.querySelector('[name="sleep_time"]');
    var sleepRoutine = form.querySelector('[name="sleep_routine_id"]');
    if (reflection && reflection.value.trim() !== '') payload.reflection = reflection.value;
    if (reflectionId && reflectionId.value) payload.reflection_id = Number(reflectionId.value);
    if (sleepTime && sleepTime.value) payload.sleep_time = sleepTime.value;
    if (sleepRoutine && sleepRoutine.value) payload.sleep_routine_id = Number(sleepRoutine.value);

    if (!items.length && !payload.reflection && !payload.sleep_time) {
      closeReview();
      return;
    }
    if (!reviewApplyUrl) return;

    var btn = form.querySelector('[type="submit"]');
    if (btn) btn.disabled = true;
    send(reviewApplyUrl, 'POST', payload)
      .then(function () {
        closeReview();
        showToast(i18n.reviewSaved);
        refresh();
      })
      .catch(function (err) { showToast(err.message || i18n.generic); })
      .finally(function () { if (btn) btn.disabled = false; });
  }

  /* ── Evening close bar ─────────────────────────────────────── */
  function paintCloseBar() {
    var bar = document.getElementById('plTodayCloseBar');
    if (!bar || !body) return;
    var now = new Date();
    var todayKey = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
    if (date !== todayKey || now.getHours() < 20) {
      bar.hidden = true;
      return;
    }
    try {
      if (localStorage.getItem('pltoday.closebar.' + date) === '1') {
        bar.hidden = true;
        return;
      }
    } catch (_) {}
    bar.hidden = !body.querySelector('.pl-today-row:not(.is-completed):not(.is-skipped):not(.is-cancelled)');
  }

  function dismissCloseBar() {
    try { localStorage.setItem('pltoday.closebar.' + date, '1'); } catch (_) {}
    var bar = document.getElementById('plTodayCloseBar');
    if (bar) bar.hidden = true;
  }

  /* ── Zones have no accordion (T3) ────────────────────────────────
     Saved pltoday.zone.* keys are ignored and a zone body is never hidden. */
  function setCollapsed() { /* no-op */ }
  function applyZoneStates() { /* no-op */ }

  function toMinutes(value) {
    var parts = String(value || '').split(':');
    if (parts.length < 2) return null;
    var h = parseInt(parts[0], 10);
    var m = parseInt(parts[1], 10);
    if (isNaN(h) || isNaN(m)) return null;
    return h * 60 + m;
  }

  function pad2(n) { return String(n).padStart(2, '0'); }

  /* Marks the zone that contains the current clock, moves the live line on the
     rail and collapses finished past zones to a one-line summary. Safe to run
     every minute: the previous marks are cleared first. */
  function paintNow() {
    if (!body || vueActive()) return;
    var now = new Date();
    var mins = now.getHours() * 60 + now.getMinutes();
    var clock = pad2(now.getHours()) + ':' + pad2(now.getMinutes());
    var nowZone = null;
    body.querySelectorAll('.pl-today-group.is-zone').forEach(function (section) {
      section.classList.remove('is-now');
      section.querySelectorAll('.pl-today-zone-now').forEach(function (b) { b.remove(); });
    });
    body.querySelectorAll('.pl-today-group.is-zone').forEach(function (section) {
      var start = toMinutes(section.getAttribute('data-start'));
      var end = toMinutes(section.getAttribute('data-end'));
      if (start === null || end === null || end < start) return;
      if (mins < start || mins > end) return;
      section.classList.add('is-now');
      nowZone = section;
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
    paintNowLine(nowZone, mins);
    paintGaps(mins);
  }

  /* The current zone already has its own green header. Never draw a floating
     clock over the rows; just clear any older marker. */
  function paintNowLine() {
    var col = body.querySelector('.pl-today-railcol');
    if (!col) return;
    var mark = col.querySelector('.pl-today-nowmark');
    if (mark) mark.remove();
    col.style.removeProperty('--plt-now-line');
  }

  /* Only future gaps of today stay hidden; short gaps show as a quiet notch. */
  function paintGaps(mins) {
    var today = new Date();
    var todayStr = today.getFullYear() + '-' + pad2(today.getMonth() + 1) + '-' + pad2(today.getDate());
    var isToday = date === todayStr;
    body.querySelectorAll('.pl-today-gap').forEach(function (gapEl) {
      var start = toMinutes(gapEl.getAttribute('data-plt-gap-start'));
      gapEl.hidden = !!(isToday && start !== null && start > mins);
    });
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

  /* ── Day path: live clock head and jumps to a zone ───────────── */
  function paintDayPath() {
    if (!body || vueActive()) return;
    var path = body.querySelector('[data-plt-daypath]');
    if (!path) return;
    var start = toMinutes(path.getAttribute('data-start'));
    var end = toMinutes(path.getAttribute('data-end'));
    if (start === null || end === null || end <= start) return;
    var now = new Date();
    var mins = now.getHours() * 60 + now.getMinutes();
    var inside = mins >= start && mins <= end;
    var pct = Math.max(0, Math.min(100, (mins - start) / (end - start) * 100));
    path.style.setProperty('--now', pct.toFixed(2) + '%');
    var past = path.querySelector('[data-plt-daypath-past]');
    if (past) past.style.width = pct.toFixed(2) + '%';
    var head = path.querySelector('[data-plt-daypath-now]');
    if (head) {
      head.hidden = !inside;
      var clock = head.querySelector('b');
      if (clock) {
        clock.textContent = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
      }
    }
  }

  /* Opens the day at the zone that holds the current clock — once per date. */
  var nowScrolledFor = null;
  function prefersReducedMotion() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }
  function focusNowZone() {
    if (!body || nowScrolledFor === date) return;
    var zone = body.querySelector('.pl-today-group.is-zone.is-now');
    if (!zone) return;
    nowScrolledFor = date;
    var toggle = zone.querySelector('.pl-today-group-toggle');
    if (zone.classList.contains('is-collapsed') && toggle) toggle.click();
    zone.scrollIntoView({ block: 'center', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
  }

  function jumpToZone(id) {
    if (!body || !id) return;
    var zone = body.querySelector('.pl-today-group[data-zone-id="' + String(id) + '"]');
    if (!zone) return;
    var toggle = zone.querySelector('.pl-today-group-toggle');
    if (zone.classList.contains('is-collapsed') && toggle) toggle.click();
    zone.scrollIntoView({ block: 'center', behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
    zone.classList.add('is-jump');
    window.setTimeout(function () { zone.classList.remove('is-jump'); }, 1200);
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
    if (vueActive()) {
      return window.PlannerTodayVue.refresh().then(function (json) {
        lastPayload = json;
        return json;
      });
    }
    var hasContent = body.children.length > 0 && !body.querySelector('.pl-today-skel');
    body.setAttribute('aria-busy', 'true');
    if (hasContent) {
      /* Keep the old body in place while loading: no height jump, no lost scroll. */
      body.style.minHeight = body.offsetHeight + 'px';
      body.classList.add('is-busy');
    } else {
      body.innerHTML = '';
      var skel = document.createElement('div');
      skel.className = 'pl-today-skel';
      skel.textContent = i18n.loading;
      body.appendChild(skel);
    }

    return fetch(url, {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
      .then(function (res) { return res.json(); })
      .then(function (json) {
        if (!json || !json.ok || !json.html) throw new Error('bad payload');
        body.innerHTML = json.html;
        body.style.minHeight = '';
        body.classList.remove('is-busy');
        syncModalBackdrop();
        lastPayload = json;
        if (countEl) countEl.textContent = json.counts ? String(json.counts.items || '') : '';
        applyZoneStates(body);
        paintNow();
        markOverlaps();
        paintDayPath();
        focusNowZone();
        paintCloseBar();
        body.removeAttribute('aria-busy');
        document.dispatchEvent(new CustomEvent('pltoday:loaded', { detail: { date: json.date } }));
      })
      .catch(function () {
        body.style.minHeight = '';
        body.classList.remove('is-busy');
        body.innerHTML = '';
        body.appendChild(errorBox());
        syncModalBackdrop();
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
      case 'timer-stop':
        if (window.TM && window.TM.stop) {
          window.TM.stop().then(function () { refresh(); }).catch(function () { showToast(i18n.generic); });
        } else if (actionUrl) {
          send(actionUrl, 'POST', {}).then(after);
        }
        return;
      case 'goto-card':
        revealRow(findRow(btn.getAttribute('data-plt-target-item'), btn.getAttribute('data-plt-target-task')));
        return;
      case 'now-edit': {
        var targetRow = findRow(btn.getAttribute('data-plt-target-item'), btn.getAttribute('data-plt-target-task'));
        if (!targetRow) return;
        revealRow(targetRow);
        var editToggle = targetRow.querySelector('[data-plt-form-toggle^="plt-actuals-"]');
        if (editToggle) {
          setTimeout(function () { editToggle.click(); }, 80);
        } else {
          var openLink = targetRow.querySelector('a.pl-today-open');
          if (openLink) openLink.click();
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
      case 'plan-remove':
        return send(actionUrl, 'DELETE', {}).then(after);
      case 'block':
        return send(actionUrl, 'PATCH', { state: btn.getAttribute('data-plt-next') }).then(after);
      case 'goal-class':
        return send(actionUrl, 'PATCH', { goal_class: btn.getAttribute('data-plt-goal') }).then(after);
      case 'daylog-destroy': {
        var logConfirm = i18n.deleteLog || 'Delete this log? This cannot be undone.';
        var askLogDelete = typeof window.confirmSwal === 'function'
          ? window.confirmSwal(logConfirm, { isDelete: true })
          : Promise.resolve(window.confirm(logConfirm));
        return askLogDelete.then(function (ok) {
          if (!ok) return;
          return send(actionUrl, 'DELETE', {}).then(after);
        });
      }
      case 'routine-toggle':
      case 'routine-skip':
      case 'routine-postpone':
      case 'routine-step':
      case 'routine-step-skip':
        return send(buildUrl(actionUrl, { date: actionDate }), 'POST', {}).then(after);
      case 'bundle-member':
        return send(actionUrl, 'PATCH', { status: btn.getAttribute('data-plt-status') }).then(after);
      case 'task-destroy': {
        var confirmText = (i18n.deleteTask || 'Delete this task? This cannot be undone.');
        var askDelete;
        if (typeof window.confirmSwal === 'function') {
          askDelete = window.confirmSwal(confirmText, { isDelete: true });
        } else {
          askDelete = Promise.resolve(window.confirm(confirmText));
        }
        return askDelete.then(function (ok) {
          if (!ok) return;
          return send(actionUrl, 'DELETE', {}).then(after);
        });
      }
      default:
        return;
    }
  }

  /* Box editor: load the topics that may still join this box. */
  function loadBoxCandidates(form) {
    var box = form.querySelector('[data-box-candidates]');
    var url = form.getAttribute('data-box-candidates-url');
    if (!box || !url || box.getAttribute('data-loaded') === '1') return;
    box.hidden = false;
    box.setAttribute('data-loaded', '1');
    var list = box.querySelector('[data-box-candidate-list]');
    if (list) list.textContent = i18n.loading || '…';
    fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!list) return;
        list.innerHTML = '';
        var rows = (json && json.candidates) || [];
        if (!rows.length) {
          var p = document.createElement('p');
          p.className = 'pl-today-form-hint';
          p.textContent = i18n.noTopics || '';
          list.appendChild(p);
          return;
        }
        rows.forEach(function (topic) {
          var label = document.createElement('label');
          label.className = 'pl-today-box-edit-row';
          var cb = document.createElement('input');
          cb.type = 'checkbox';
          cb.setAttribute('data-box-add', '');
          cb.value = String(topic.id);
          var span = document.createElement('span');
          span.textContent = topic.title + (topic.parent_title ? ' · ' + topic.parent_title : '');
          label.appendChild(cb);
          label.appendChild(span);
          list.appendChild(label);
        });
      })
      .catch(function () {
        if (list) list.textContent = i18n.generic;
      });
  }

  /* ── Delegated events ──────────────────────────────────────── */
  host.addEventListener('click', function (e) {
    if (!e.target.closest) return;

    if (modalBackdrop && e.target === modalBackdrop) {
      closeOpenForms();
      return;
    }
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
    if (e.target.closest('[data-plt-open-review]')) {
      openReview();
      return;
    }
    if (e.target.closest('[data-plt-review-close]')) {
      closeReview();
      return;
    }
    if (e.target.closest('[data-plt-close-bar]')) {
      dismissCloseBar();
      return;
    }
    var zoneJump = e.target.closest('[data-plt-goto-zone]');
    if (zoneJump) {
      jumpToZone(zoneJump.getAttribute('data-plt-goto-zone'));
      return;
    }
    var gapBtn = e.target.closest('[data-plt-gap-log]');
    if (gapBtn) {
      closeReview();
      openAddBox('log', {
        start: gapBtn.getAttribute('data-start') || '',
        end: gapBtn.getAttribute('data-end') || '',
      });
      return;
    }
    var reviewBackdrop = e.target.closest('[data-plt-review-backdrop]');
    if (reviewBackdrop && e.target === reviewBackdrop) {
      closeReview();
      return;
    }

    var formToggle = e.target.closest('[data-plt-form-toggle]');
    if (formToggle) {
      var formId = formToggle.getAttribute('data-plt-form-toggle');
      var formBox = formId ? document.getElementById(formId) : null;
      if (formBox) {
        var willOpen = formBox.hidden;
        closeOpenForms(formBox);
        if (willOpen) parkForm(formBox);
        formBox.hidden = !willOpen;
        if (!willOpen) unparkForm(formBox);
        if (formId) {
          host.querySelectorAll('[data-plt-form-toggle="' + formId + '"]').forEach(function (b) {
            b.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
          });
        }
        syncModalBackdrop();
        if (willOpen) {
          if (window.TimePicker && typeof window.TimePicker.init === 'function') {
            window.TimePicker.init(formBox);
          }
          loadBoxCandidates(formBox);
          var first = formBox.querySelector('input:not([type="hidden"]):not([data-jdp]),select,textarea');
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
      if (boxToClose) {
        boxToClose.hidden = true;
        unparkForm(boxToClose);
        if (boxToClose.id) {
          host.querySelectorAll('[data-plt-form-toggle="' + boxToClose.id + '"]').forEach(function (b) {
            b.setAttribute('aria-expanded', 'false');
          });
        }
      }
      syncModalBackdrop();
      return;
    }

    var addTab = e.target.closest('[data-plt-add-tab]');
    if (addTab) {
      openAddBox(addTab.getAttribute('data-plt-add-tab') || 'task');
      return;
    }

    /* Optional duration quick chips in the schedule modal. */
    var durBtn = e.target.closest('[data-plt-duration]');
    if (durBtn) {
      var durForm = durBtn.closest('form');
      var durInput = durForm ? durForm.querySelector('input[name="expected_minutes"]') : null;
      if (durInput) {
        durInput.value = durBtn.getAttribute('data-plt-duration') || '';
        durInput.dispatchEvent(new Event('input', { bubbles: true }));
        var durWrap = durBtn.closest('.pl-today-duration-presets');
        if (durWrap) {
          durWrap.querySelectorAll('[data-plt-duration]').forEach(function (b) {
            b.classList.toggle('is-on', b === durBtn);
          });
        }
      }
      return;
    }

    /* Quick "tomorrow / next week" chips in the move modal. */
    var moveQuick = e.target.closest('[data-plt-move-quick]');
    if (moveQuick) {
      var moveBox = moveQuick.closest('[data-plt-move]');
      var moveFormEl = moveBox ? moveBox.querySelector('form') : null;
      if (moveFormEl) {
        var jump = parseInt(moveQuick.getAttribute('data-plt-move-quick'), 10) || 1;
        var baseStr = moveBox.getAttribute('data-current-date') || '';
        var baseDate = /^\d{4}-\d{2}-\d{2}$/.test(baseStr) ? new Date(baseStr + 'T00:00:00') : new Date();
        baseDate.setDate(baseDate.getDate() + jump);
        var iso = baseDate.getFullYear() + '-' + String(baseDate.getMonth() + 1).padStart(2, '0') + '-' + String(baseDate.getDate()).padStart(2, '0');
        var dateInput = moveFormEl.querySelector('input[name="date"]');
        if (dateInput) {
          dateInput.value = iso;
          if (dateInput.type === 'hidden' && dateInput.id && typeof window.jalaliSyncVisible === 'function') {
            window.jalaliSyncVisible(dateInput.id);
          }
          dateInput.dispatchEvent(new Event('change', { bubbles: true }));
        }
        moveBox.querySelectorAll('[data-plt-move-quick]').forEach(function (b) {
          b.classList.toggle('is-on', b === moveQuick);
        });
      }
      return;
    }

    /* T3: zone headers are not toggles. */
    var head = e.target.closest('[data-today-zone-toggle]');
    if (head && host.contains(head)) return;

    var actionBtn = e.target.closest('[data-plt-action]');
    if (actionBtn && host.contains(actionBtn)) {
      var menu = actionBtn.closest('details.pl-today-menu');
      if (menu) menu.removeAttribute('open');
      runAction(actionBtn);
    }
  });

  host.addEventListener('change', function (e) {
    var select = e.target.closest ? e.target.closest('[data-review-action]') : null;
    if (!select) return;
    var row = select.closest('[data-review-row]');
    var dateInput = row ? row.querySelector('[data-review-date]') : null;
    if (dateInput) dateInput.hidden = select.value !== 'date';
  });

  ['input', 'change'].forEach(function (evt) {
    host.addEventListener(evt, function (e) {
      var vis = e.target && e.target.closest ? e.target.closest('[data-jdp][data-target]') : null;
      if (vis) syncJalaliInput(vis);
    }, true);
  });

  host.addEventListener('input', function (e) {
    var timeInput = e.target.closest ? e.target.closest('[data-plt-schedule] input[name="start_time"], [data-plt-move] input[name="start_time"]') : null;
    if (timeInput) syncScheduleZone(timeInput);
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && anyOpenForm()) closeOpenForms();
  });

  document.addEventListener('pltoday:loaded', syncModalBackdrop);

  host.addEventListener('submit', function (e) {
    var reviewForm = e.target.closest ? e.target.closest('form[data-plt-review-form]') : null;
    if (reviewForm) {
      e.preventDefault();
      submitReview(reviewForm);
      return;
    }
    var form = e.target.closest ? e.target.closest('form[data-plt-form]') : null;
    if (!form) return;
    e.preventDefault();
    syncJalaliFor(form);

    /* Time & day modal: zone, date, approximate time and optional duration. */
    if (form.hasAttribute('data-plt-schedule-form')) {
      var schedBox = form.closest('[data-plt-schedule]');
      if (!schedBox) return;
      var sf = new FormData(form);
      var schedDate = sf.get('date');
      var schedZoneRaw = sf.get('day_zone_id');
      var schedTime = sf.get('start_time');
      var schedZone = schedZoneRaw ? Number(schedZoneRaw) : null;
      var schedItem = Number(schedBox.getAttribute('data-item-id') || 0);
      var schedTask = Number(schedBox.getAttribute('data-task-id') || 0);
      var zoneSelect = form.querySelector('[name="day_zone_id"]');
      var zoneOpt = zoneSelect && zoneSelect.options ? zoneSelect.options[zoneSelect.selectedIndex] : null;
      var schedPeriod = zoneOpt ? (zoneOpt.getAttribute('data-period') || null) : null;
      var schedMinutesRaw = sf.get('expected_minutes');
      var schedMinutes = schedMinutesRaw !== null && String(schedMinutesRaw).trim() !== '' ? Number(schedMinutesRaw) : null;
      if (schedMinutes !== null && (!isFinite(schedMinutes) || schedMinutes < 1 || schedMinutes > 10080)) {
        showToast(i18n.generic);
        return;
      }
      var schedBtn = form.querySelector('[type="submit"]');
      if (schedBtn) schedBtn.disabled = true;
      var schedReq;
      if (schedItem && form.getAttribute('data-update-url')) {
        var eq = schedBox.getAttribute('data-expected-quantity');
        var qUnit = schedBox.getAttribute('data-unit');
        schedReq = send(form.getAttribute('data-update-url'), 'PUT', {
          task_id: schedTask || null,
          title: schedTask ? null : (schedBox.getAttribute('data-title') || null),
          date: schedDate,
          day_zone_id: schedZone,
          period: schedPeriod,
          start_time: schedTime || null,
          end_time: null,
          expected_minutes: schedMinutes,
          expected_quantity: eq ? Number(eq) : null,
          quantity_unit: qUnit || null,
          workout_day_id: null,
        });
      } else if (schedTask) {
        if (schedZone || schedTime || schedMinutes !== null) {
          schedReq = send(addUrl || form.getAttribute('data-add-url'), 'POST', {
            task_ids: [schedTask],
            date: schedDate,
            day_zone_id: schedZone,
            start_time: schedTime || null,
            expected_minutes: schedMinutes,
          });
        } else {
          schedReq = send(form.getAttribute('data-schedule-url'), 'POST', { due_date: schedDate });
        }
      }
      if (!schedReq) { if (schedBtn) schedBtn.disabled = false; return; }
      schedReq
        .then(function (json) {
          var sFormBox = form.closest('.pl-today-form');
          if (sFormBox) { sFormBox.hidden = true; unparkForm(sFormBox); }
          syncModalBackdrop();
          return after(json || {}, null);
        })
        .catch(function (err) { showToast(err.message || i18n.generic); })
        .finally(function () { if (schedBtn) schedBtn.disabled = false; });
      return;
    }

    /* Move modal: move the task to another day (and optional time/zone). */
    if (form.hasAttribute('data-plt-move-form')) {
      var moveBox = form.closest('[data-plt-move]');
      if (!moveBox) return;
      var mf = new FormData(form);
      var moveDate = String(mf.get('date') || '').trim();
      if (!/^\d{4}-\d{2}-\d{2}$/.test(moveDate)) {
        showToast(i18n.generic);
        return;
      }
      var moveZoneRaw = mf.get('day_zone_id');
      var moveZone = moveZoneRaw ? Number(moveZoneRaw) : null;
      var moveTime = mf.get('start_time') || null;
      var moveItem = Number(moveBox.getAttribute('data-item-id') || 0);
      var moveTask = Number(moveBox.getAttribute('data-task-id') || 0);
      var moveSelect = form.querySelector('[name="day_zone_id"]');
      var moveOpt = moveSelect && moveSelect.options ? moveSelect.options[moveSelect.selectedIndex] : null;
      var movePeriod = moveOpt ? (moveOpt.getAttribute('data-period') || null) : null;
      var moveBtn = form.querySelector('[type="submit"]');
      if (moveBtn) moveBtn.disabled = true;
      var moveReq;
      if (moveItem && form.getAttribute('data-update-url')) {
        var mEm = moveBox.getAttribute('data-expected-minutes');
        var mEq = moveBox.getAttribute('data-expected-quantity');
        var mUnit = moveBox.getAttribute('data-unit');
        moveReq = send(form.getAttribute('data-update-url'), 'PUT', {
          task_id: moveTask || null,
          title: moveTask ? null : (moveBox.getAttribute('data-title') || null),
          date: moveDate,
          day_zone_id: moveZone,
          period: movePeriod,
          start_time: moveTime,
          end_time: null,
          expected_minutes: mEm ? Number(mEm) : null,
          expected_quantity: mEq ? Number(mEq) : null,
          quantity_unit: mUnit || null,
          workout_day_id: null,
        });
      } else if (moveTask) {
        if (moveZone || moveTime) {
          moveReq = send(addUrl || form.getAttribute('data-add-url'), 'POST', {
            task_ids: [moveTask],
            date: moveDate,
            day_zone_id: moveZone,
            start_time: moveTime,
          });
        } else {
          moveReq = send(form.getAttribute('data-schedule-url'), 'POST', { due_date: moveDate });
        }
      }
      if (!moveReq) { if (moveBtn) moveBtn.disabled = false; return; }
      moveReq
        .then(function (json) {
          var mFormBox = form.closest('.pl-today-form');
          if (mFormBox) { mFormBox.hidden = true; unparkForm(mFormBox); }
          syncModalBackdrop();
          return after(json || {}, null);
        })
        .catch(function (err) { showToast(err.message || i18n.generic); })
        .finally(function () { if (moveBtn) moveBtn.disabled = false; });
      return;
    }

    /* ✓ with time: minutes, or start/end, then complete the task as well. */
    if (form.hasAttribute('data-plt-done')) {
      var fd = new FormData(form);
      var minutes = fd.get('actual_minutes');
      var dStart = fd.get('done_start');
      var dEnd = fd.get('done_end');
      if ((!minutes || minutes === '') && dStart && dEnd) {
        var sa = String(dStart).split(':').map(Number);
        var ea = String(dEnd).split(':').map(Number);
        var calc = (ea[0] * 60 + ea[1]) - (sa[0] * 60 + sa[1]);
        if (calc > 0) minutes = String(calc);
      }
      var donePayload = { execution_status: 'completed' };
      if (minutes) donePayload.actual_minutes = Number(minutes);
      var taskToggleUrl = form.getAttribute('data-plt-task-toggle');
      var doneBtn = form.querySelector('[type="submit"]');
      if (doneBtn) doneBtn.disabled = true;
      send(form.action, 'POST', donePayload)
        .then(function (json) {
          if (taskToggleUrl) {
            return send(taskToggleUrl, 'POST', {}).then(function () { return json; });
          }
          return json;
        })
        .then(function (json) {
          var box = form.closest('.pl-today-form');
          if (box) { box.hidden = true; unparkForm(box); }
          syncModalBackdrop();
          var rowEl = form.closest('[data-row-key]');
          return after(json, rowEl ? rowEl.getAttribute('data-row-key') : null);
        })
        .catch(function (err) { showToast(err.message || i18n.generic); })
        .finally(function () { if (doneBtn) doneBtn.disabled = false; });
      return;
    }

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
    if (form.getAttribute('data-plt-form-kind') === 'box') {
      data.task_ids = [];
      form.querySelectorAll('[data-box-keep]:checked, [data-box-add]:checked').forEach(function (el) {
        data.task_ids.push(Number(el.value));
      });
    }
    if (form.getAttribute('data-plt-form-kind') === 'routine-sets') {
      data.sets = {};
      form.querySelectorAll('[data-set]').forEach(function (el) {
        if (el.value !== '') data.sets[el.getAttribute('data-set')] = Number(el.value);
      });
    }

    var submitBtn = form.querySelector('[type="submit"]');
    if (submitBtn) submitBtn.disabled = true;
    send(form.action, method, data)
      .then(function (json) {
        var formBox = form.closest('.pl-today-form');
        if (formBox) { formBox.hidden = true; unparkForm(formBox); }
        syncModalBackdrop();
        var rowEl = form.closest('[data-row-key]');
        return after(json, rowEl ? rowEl.getAttribute('data-row-key') : null);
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

  /* ── Drag & drop: reorder inside a zone, move across zones, schedule tasks ── */
  var dragRow = null;
  var dragFromZone = '';

  function clearDropMarks() {
    if (!body) return;
    body.querySelectorAll('.pl-today-group.is-drop').forEach(function (el) { el.classList.remove('is-drop'); });
    body.querySelectorAll('.pl-today-row.is-drop-before, .pl-today-row.is-drop-after').forEach(function (el) {
      el.classList.remove('is-drop-before', 'is-drop-after');
    });
  }

  if (body) {
    body.addEventListener('dragstart', function (e) {
      if (e.target.closest && e.target.closest('.pl-today-form')) { e.preventDefault(); return; }
      var row = e.target.closest ? e.target.closest('.pl-today-row[draggable="true"]') : null;
      if (!row) return;
      dragRow = row;
      var group = row.closest('.pl-today-group');
      dragFromZone = group ? (group.getAttribute('data-zone-id') || '') : '';
      row.classList.add('is-dragging');
      try {
        e.dataTransfer.setData('text/plain', row.getAttribute('data-row-key') || '');
        e.dataTransfer.effectAllowed = 'move';
      } catch (_) {}
    });

    body.addEventListener('dragend', function () {
      if (dragRow) dragRow.classList.remove('is-dragging');
      dragRow = null;
      dragFromZone = '';
      clearDropMarks();
    });

    body.addEventListener('dragover', function (e) {
      if (!dragRow) return;
      var group = e.target.closest ? e.target.closest('.pl-today-group') : null;
      if (!group) return;
      e.preventDefault();
      try { e.dataTransfer.dropEffect = 'move'; } catch (_) {}
      clearDropMarks();
      group.classList.add('is-drop');
      var over = e.target.closest ? e.target.closest('.pl-today-row') : null;
      if (over && over !== dragRow && group.contains(over) && over.getAttribute('draggable') === 'true') {
        var rect = over.getBoundingClientRect();
        over.classList.add(e.clientY < rect.top + rect.height / 2 ? 'is-drop-before' : 'is-drop-after');
      }
    });

    body.addEventListener('dragleave', function (e) {
      var group = e.target.closest ? e.target.closest('.pl-today-group') : null;
      if (group && e.relatedTarget && !group.contains(e.relatedTarget)) group.classList.remove('is-drop');
    });

    body.addEventListener('drop', function (e) {
      if (!dragRow) return;
      var group = e.target.closest ? e.target.closest('.pl-today-group') : null;
      if (!group) return;
      e.preventDefault();
      clearDropMarks();

      var targetZoneRaw = group.getAttribute('data-zone-id') || '';
      var targetZone = targetZoneRaw === '' ? null : Number(targetZoneRaw);
      var fromZone = dragFromZone === '' ? null : Number(dragFromZone);
      var row = dragRow;
      var itemId = Number(row.getAttribute('data-plt-item') || 0);
      var taskId = Number(row.getAttribute('data-plt-task') || 0);
      dragRow = null;

      var container = group.querySelector('.pl-today-group-body');
      if (container) {
        var after = null;
        var siblings = Array.prototype.slice.call(container.querySelectorAll('.pl-today-row[draggable="true"]:not(.is-dragging)'));
        siblings.forEach(function (sib) {
          if (after) return;
          var rect = sib.getBoundingClientRect();
          if (e.clientY < rect.top + rect.height / 2) after = sib;
        });
        if (after) container.insertBefore(row, after); else container.appendChild(row);
      }

      if (itemId && moveUrlTemplate) {
        if (targetZone === fromZone) {
          var items = [];
          if (container) {
            container.querySelectorAll('.pl-today-row[data-plt-item]').forEach(function (r, i) {
              var id = Number(r.getAttribute('data-plt-item') || 0);
              if (id) items.push({ id: id, sort_order: i });
            });
          }
          if (items.length && reorderUrl) {
            send(reorderUrl, 'POST', { items: items }).then(afterDrag).catch(function () { showToast(i18n.generic); afterDrag(); });
          }
        } else {
          send(moveUrlTemplate.replace('__ID__', String(itemId)), 'POST', { date: date, to_zone_id: targetZone })
            .then(afterDrag).catch(function () { showToast(i18n.generic); afterDrag(); });
        }
      } else if (taskId && addUrl) {
        send(addUrl, 'POST', { task_ids: [taskId], date: date, day_zone_id: targetZone })
          .then(afterDrag).catch(function () { showToast(i18n.generic); afterDrag(); });
      } else {
        afterDrag();
      }
    });
  }

  /* ── Timer tick (T3: no now/next strip and no 60s nownext poll) ── */
  if (!vueActive()) {
    setInterval(paintDayPath, 60000);
    setInterval(paintNow, 60000);
  }
  setInterval(paintCloseBar, 60000);
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) {
      paintCloseBar();
      paintDayPath();
      paintNow();
    }
  });

  function formatElapsed(total) {
    var h = Math.floor(total / 3600);
    var m = Math.floor((total % 3600) / 60);
    var s = total % 60;
    var pad = function (n) { return String(n).padStart(2, '0'); };
    return pad(h) + ':' + pad(m) + ':' + pad(s);
  }
  setInterval(function () {
    if (vueActive()) return;
    document.querySelectorAll('#plTodayBody [data-plt-elapsed]').forEach(function (el) {
      var base = parseInt(el.getAttribute('data-plt-elapsed'), 10) || 0;
      if (!el._t0) el._t0 = Date.now();
      el.textContent = formatElapsed(base + Math.floor((Date.now() - el._t0) / 1000));
    });
  }, 1000);

  window.PlannerToday = {
    url: buildUrl,
    refresh: refresh,
    payload: function () { return lastPayload; },
    get date() { return date; },
  };

  refresh();
})();
