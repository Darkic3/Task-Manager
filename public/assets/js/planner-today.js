/* Merged «Today» board loader (phase 2).
 * Fetches the server-rendered body from #plTodayHost[data-url], keeps zone
 * collapse state in localStorage, and exposes a tiny refresh API so other
 * planner flows (add sheet, actions) can re-render the board in place.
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
  var i18n = {
    loading: host.getAttribute('data-i-loading') || 'Loading…',
    error: host.getAttribute('data-i-error') || 'Could not load.',
    retry: host.getAttribute('data-i-retry') || 'Retry',
    now: host.getAttribute('data-i-now') || 'Now',
  };
  var lastPayload = null;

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

  host.addEventListener('click', function (e) {
    if (!e.target.closest) return;
    if (e.target.closest('[data-pl-today-retry]')) {
      refresh();
      return;
    }
    var head = e.target.closest('[data-today-zone-toggle]');
    if (!head || !host.contains(head)) return;
    /* Nested buttons/links (zone "+", etc.) keep their own behaviour. */
    var inner = e.target.closest('button,a');
    if (inner && inner !== head && head.contains(inner)) return;
    var section = head.closest('.pl-today-group');
    if (!section) return;
    setCollapsed(section, head, head.getAttribute('aria-expanded') !== 'false', true);
  });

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
