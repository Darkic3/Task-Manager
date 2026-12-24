/* Today-only combined add box.
 * Merges: browse projects → chapters → sections → tasks, multi-select,
 * one shared time box (day zone / exact hours / no time), new task, day log.
 * Scoped to #plTodayAdd; exposed as window.PlannerTodayAdd.
 */
(function () {
  'use strict';

  var root = document.getElementById('plTodayAdd');
  if (!root || window.__plTodayAddWired) return;
  window.__plTodayAddWired = true;

  var date = root.getAttribute('data-date') || '';
  var addUrl = root.getAttribute('data-add-url') || '';
  var browseUrl = root.getAttribute('data-browse-url') || '';
  var searchUrl = root.getAttribute('data-search-url') || '';
  var quickUrl = root.getAttribute('data-quick-url') || '';
  var logUrl = root.getAttribute('data-log-url') || '';
  var newZoneId = '';

  var listEl = document.getElementById('plTodayAddList');
  var crumbsEl = document.getElementById('plTodayAddCrumbs');
  var pickedEl = document.getElementById('plTodayAddPicked');
  var searchEl = document.getElementById('plTodayAddSearch');
  var clearEl = document.getElementById('plTodayAddClear');
  var selectAllEl = document.getElementById('plTodayAddSelectAll');
  var submitEl = document.getElementById('plTodayAddSubmit');
  var startEl = document.getElementById('plTodayAddStart');
  var endEl = document.getElementById('plTodayAddEnd');
  var durationEl = document.getElementById('plTodayAddDuration');
  var zonesEl = document.getElementById('plTodayAddZones');

  var picked = new Map();   // task id -> { title, minutes }
  var shown = [];           // task rows of the current list
  var current = '';         // '' = roots, '0' = no project, else project id
  var mode = 'zone';        // zone | clock | none
  var kind = 'bundle';      // bundle = one box, separate = one row per task
  var zoneId = '';          // '' = no zone
  var browsing = false;
  var busy = false;
  var openerEl = null;

  function L(key, fallback) {
    return root.getAttribute('data-i-' + key) || fallback || '';
  }
  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }
  function jsonFetch(url, opts) {
    opts = opts || {};
    opts.headers = Object.assign({
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'Content-Type': 'application/json',
    }, opts.headers || {});
    if (opts.method && opts.method !== 'GET') opts.headers['X-CSRF-TOKEN'] = csrf();
    opts.credentials = 'same-origin';
    return fetch(url, opts).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (body) {
        return { ok: res.ok, status: res.status, body: body };
      });
    });
  }
  function post(url, data) {
    return jsonFetch(url, { method: 'POST', body: JSON.stringify(data || {}) });
  }
  function note(text) {
    listEl.innerHTML = '';
    var p = document.createElement('div');
    p.className = 'pta-note';
    p.textContent = text;
    listEl.appendChild(p);
  }
  function minutesOf(t) {
    var h = parseFloat(t && t.estimated_hours);
    var m = isFinite(h) && h > 0 ? Math.round(h * 60) : 0;
    return m;
  }
  function fmtMinutes(m) {
    if (!m) return '';
    var h = Math.floor(m / 60);
    var r = m % 60;
    if (h && r) return h + 'h ' + r + 'm';
    if (h) return h + 'h';
    return r + ' ' + L('min', 'min');
  }
  function durationMinutes() {
    var a = startEl.value;
    var b = endEl.value;
    if (!a || !b) return 0;
    var pa = a.split(':').map(Number);
    var pb = b.split(':').map(Number);
    var m = (pb[0] * 60 + pb[1]) - (pa[0] * 60 + pa[1]);
    return m > 0 ? m : 0;
  }
  function syncDuration() {
    var m = durationMinutes();
    if (durationEl) durationEl.value = m ? fmtMinutes(m) : '—';
  }

  /* ── Time box mode ─────────────────────────────────────────── */
  function syncMode() {
    root.querySelectorAll('[data-pta-mode]').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-pta-mode') === mode);
    });
    root.querySelectorAll('[data-pta-mode-panel]').forEach(function (p) {
      p.hidden = p.getAttribute('data-pta-mode-panel') !== mode;
    });
    if (zonesEl) {
      zonesEl.querySelectorAll('[data-pta-zone]').forEach(function (b) {
        var val = b.getAttribute('data-pta-zone') || '';
        b.classList.toggle('is-active', mode === 'zone' && val !== '' && val === zoneId);
      });
    }
  }
  function setMode(next) {
    mode = next || 'zone';
    syncMode();
  }
  function setZone(id) {
    zoneId = id == null ? '' : String(id);
    syncMode();
  }

  /* ── Selection summary ─────────────────────────────────────── */
  function syncPicked() {
    var n = picked.size;
    pickedEl.innerHTML = '';
    pickedEl.hidden = n === 0;
    picked.forEach(function (t, id) {
      var chip = document.createElement('span');
      chip.className = 'pta-chip';
      var label = document.createElement('span');
      label.textContent = t.title || ('#' + id);
      chip.appendChild(label);
      var x = document.createElement('button');
      x.type = 'button';
      x.setAttribute('aria-label', 'remove');
      x.textContent = '✕';
      x.addEventListener('click', function () { picked.delete(id); refreshChecked(); syncPicked(); });
      chip.appendChild(x);
      pickedEl.appendChild(chip);
    });
    if (submitEl) {
      submitEl.disabled = busy || n === 0;
      submitEl.textContent = n ? (n + ' ' + L('tasks', 'tasks') + ' → ' + L('add', 'Add to today')) : L('add', 'Add to today');
    }
    if (selectAllEl) {
      var allOn = shown.length > 0 && shown.every(function (t) { return picked.has(Number(t.id)); });
      selectAllEl.textContent = allOn ? L('deselectall', 'Deselect all') : L('selectall', 'Select all here');
    }
    syncKind();
    syncDuration();
  }
  /* Only 2+ selected tasks can become a box. One task is always a single row. */
  function syncKind() {
    var wrap = document.getElementById('plTodayAddKind');
    if (wrap) wrap.hidden = picked.size < 2;
    root.querySelectorAll('[data-pta-kind]').forEach(function (b) {
      var on = b.getAttribute('data-pta-kind') === kind;
      b.classList.toggle('active', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    root.querySelectorAll('[data-pta-kind-hint]').forEach(function (p) {
      p.hidden = p.getAttribute('data-pta-kind-hint') !== kind;
    });
  }
  function refreshChecked() {
    listEl.querySelectorAll('[data-pta-task]').forEach(function (row) {
      var on = picked.has(Number(row.getAttribute('data-pta-task')));
      row.classList.toggle('is-checked', on);
      var cb = row.querySelector('input[type="checkbox"]');
      if (cb) cb.checked = on;
    });
  }

  /* ── Subtasks: tick a parent → offer to tick its subtasks too ─ */
  function descendantsOf(parentId) {
    var byParent = {};
    shown.forEach(function (t) {
      var pid = t.parent_id != null && t.parent_id !== '' ? Number(t.parent_id) : null;
      if (pid !== null) (byParent[pid] = byParent[pid] || []).push(Number(t.id));
    });
    var out = [];
    (function walk(pid) {
      (byParent[pid] || []).forEach(function (cid) {
        out.push(cid);
        walk(cid);
      });
    })(parentId);
    return out;
  }
  function taskById(id) {
    for (var i = 0; i < shown.length; i++) {
      if (Number(shown[i].id) === id) return shown[i];
    }
    return null;
  }
  function askSubtasks() {
    var msg = L('subtasks-confirm', 'Select all subtasks of this task too?');
    if (typeof window.confirmSwal === 'function') {
      return window.confirmSwal(msg, {});
    }
    if (window.Swal && typeof window.Swal.fire === 'function') {
      return window.Swal.fire({
        text: msg,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: L('yes', 'Yes'),
        cancelButtonText: L('cancel', 'Cancel'),
        reverseButtons: true,
      }).then(function (r) { return !!(r && r.isConfirmed); });
    }
    return Promise.resolve(window.confirm(msg));
  }
  function selectSubtasks(parentId) {
    var ids = descendantsOf(parentId);
    if (!ids.length) return;
    askSubtasks().then(function (ok) {
      if (!ok) return;
      ids.forEach(function (cid) {
        var t = taskById(cid);
        if (t) picked.set(cid, { title: t.title || '', minutes: minutesOf(t) });
      });
      refreshChecked();
      syncPicked();
    });
  }

  /* ── Rendering ─────────────────────────────────────────────── */
  function folderRow(project) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'pta-folder';
    var i = document.createElement('i');
    i.className = 'bi ' + (project.type === 'orphan' ? 'bi-inbox' : 'bi-folder2');
    i.setAttribute('aria-hidden', 'true');
    b.appendChild(i);
    var name = document.createElement('span');
    name.className = 'pta-folder-name';
    name.textContent = project.name || '';
    b.appendChild(name);
    var count = document.createElement('span');
    count.className = 'pta-folder-count';
    count.textContent = String(project.open_tasks || 0);
    b.appendChild(count);
    var chev = document.createElement('i');
    chev.className = 'bi bi-chevron-left';
    chev.setAttribute('aria-hidden', 'true');
    chev.style.color = '#c4b5fd';
    chev.style.fontSize = '11px';
    b.appendChild(chev);
    b.addEventListener('click', function () {
      searchEl.value = '';
      clearEl.hidden = true;
      current = String(project.id);
      loadBrowse(current);
    });
    return b;
  }

  function taskRow(t) {
    var id = Number(t.id);
    var depth = Number(t.depth || 0);
    var row = document.createElement('label');
    row.className = 'pta-task' + (picked.has(id) ? ' is-checked' : '');
    row.setAttribute('data-pta-task', String(id));
    row.style.marginInlineStart = (depth * 14) + 'px';

    var cb = document.createElement('input');
    cb.type = 'checkbox';
    cb.className = 'pl-qadd-check';
    cb.checked = picked.has(id);
    cb.setAttribute('aria-label', t.title || '');
    cb.addEventListener('change', function () {
      if (cb.checked) {
        picked.set(id, { title: t.title || '', minutes: minutesOf(t) });
        row.classList.toggle('is-checked', true);
        syncPicked();
        if (t.has_children) selectSubtasks(id);
      } else {
        picked.delete(id);
        if (t.has_children) {
          descendantsOf(id).forEach(function (cid) { picked.delete(cid); });
        }
        row.classList.toggle('is-checked', false);
        refreshChecked();
        syncPicked();
      }
    });
    row.appendChild(cb);

    var title = document.createElement('span');
    title.className = 'pta-task-title';
    title.textContent = t.title || '';
    row.appendChild(title);

    if (t.has_children) {
      var badge = document.createElement('span');
      badge.className = 'pta-task-badge';
      badge.textContent = L('bundle', 'bundle') + ' · ' + (t.children_count || 0);
      row.appendChild(badge);
    }
    var mins = minutesOf(t);
    if (mins) {
      var meta = document.createElement('span');
      meta.className = 'pta-task-meta';
      meta.textContent = fmtMinutes(mins);
      row.appendChild(meta);
    }
    return row;
  }

  function renderList(payload) {
    listEl.innerHTML = '';
    shown = [];
    var projects = payload.child_projects || [];
    var tasks = payload.tasks || [];
    projects.forEach(function (p) { listEl.appendChild(folderRow(p)); });
    tasks.forEach(function (t) {
      shown.push(t);
      listEl.appendChild(taskRow(t));
    });
    if (!projects.length && !tasks.length) note(L('empty', 'No tasks here.'));
  }

  function renderCrumbs(payload) {
    crumbsEl.innerHTML = '';
    var sepChar = document.documentElement.getAttribute('dir') === 'rtl' ? '‹' : '›';
    var makeBtn = function (label, target, isCurrent) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'pta-crumb' + (isCurrent ? ' is-current' : '');
      b.textContent = label;
      b.title = label;
      if (!isCurrent) {
        b.addEventListener('click', function () {
          searchEl.value = '';
          clearEl.hidden = true;
          current = target;
          loadBrowse(target);
        });
      }
      return b;
    };
    var sep = function () {
      var s = document.createElement('span');
      s.className = 'pta-crumb-sep';
      s.textContent = sepChar;
      return s;
    };
    crumbsEl.appendChild(makeBtn(L('all', 'All projects'), '', current === ''));
    (payload.breadcrumb || []).forEach(function (n) {
      crumbsEl.appendChild(sep());
      crumbsEl.appendChild(makeBtn(n.name, String(n.id), String(n.id) === String(current)));
    });
  }

  /* ── Loading ───────────────────────────────────────────────── */
  function loadBrowse(projectId) {
    browsing = true;
    note(L('loading', 'Loading…'));
    var q = projectId === '' || projectId === null || projectId === undefined
      ? ''
      : '?project_id=' + encodeURIComponent(projectId);
    jsonFetch(browseUrl + q, { method: 'GET' }).then(function (res) {
      browsing = false;
      if (!res.body || !res.body.ok) throw new Error('browse');
      if (res.body.current === null && projectId === '') renderCrumbs({ breadcrumb: [] });
      else renderCrumbs(res.body);
      renderList(res.body);
      syncPicked();
    }).catch(function () {
      browsing = false;
      note(L('error', 'Something went wrong.'));
    });
  }

  function loadSearch(q) {
    browsing = true;
    note(L('loading', 'Loading…'));
    jsonFetch(searchUrl + '?q=' + encodeURIComponent(q), { method: 'GET' }).then(function (res) {
      browsing = false;
      var tasks = (res.body && res.body.tasks) || [];
      listEl.innerHTML = '';
      shown = [];
      crumbsEl.innerHTML = '';
      if (!tasks.length) { note(L('noresult', 'No results.')); return; }
      tasks.forEach(function (t) {
        shown.push(t);
        var row = taskRow(t);
        if (t.project_path) {
          var meta = document.createElement('span');
          meta.className = 'pta-task-meta';
          meta.textContent = t.project_path;
          row.insertBefore(meta, row.children[1]);
        }
        listEl.appendChild(row);
      });
      syncPicked();
    }).catch(function () {
      browsing = false;
      note(L('error', 'Something went wrong.'));
    });
  }

  /* ── Open / close / tabs ───────────────────────────────────── */
  function switchTab(name) {
    root.querySelectorAll('[data-pta-tab]').forEach(function (b) {
      b.classList.toggle('active', b.getAttribute('data-pta-tab') === name);
    });
    root.querySelectorAll('[data-pta-panel]').forEach(function (p) {
      p.hidden = p.getAttribute('data-pta-panel') !== name;
    });
  }

  function setClock(start, end) {
    startEl.value = start || '';
    endEl.value = end || '';
    var ns = document.getElementById('plTodayAddNewStart');
    var ne = document.getElementById('plTodayAddNewEnd');
    var ls = document.getElementById('plTodayAddLogStart');
    var le = document.getElementById('plTodayAddLogEnd');
    if (ns) ns.value = start || '';
    if (ls) ls.value = start || '';
    if (ne) ne.value = end || '';
    if (le) le.value = end || '';
    syncDuration();
  }

  function open(tab, opts) {
    opts = opts || {};
    var active = document.activeElement;
    if (active && active !== document.body && !root.contains(active) && typeof active.focus === 'function') {
      openerEl = active;
    }
    root.hidden = false;
    document.body.classList.add('pl-modal-open');
    switchTab(tab || 'existing');
    if (opts.zoneId !== undefined && opts.zoneId !== null && opts.zoneId !== '') {
      setZone(opts.zoneId);
      setMode('zone');
      if (opts.start || opts.end) setClock(opts.start, opts.end);
    } else if ('start' in opts || 'end' in opts) {
      if (opts.start || opts.end) { setMode('clock'); setClock(opts.start, opts.end); }
      else setClock('', '');
    }
    if ((tab || 'existing') === 'existing') {
      if (!browsing && !listEl.children.length) loadBrowse(current);
      setTimeout(function () { if (searchEl) searchEl.focus(); }, 40);
    } else if (tab === 'new') {
      setTimeout(function () {
        var inp = root.querySelector('[data-pta-new] input[name="title"]');
        if (inp) inp.focus();
      }, 40);
    } else if (tab === 'log') {
      setTimeout(function () {
        var inp = root.querySelector('[data-pta-log] input[name="title"]');
        if (inp) inp.focus();
      }, 40);
    }
    syncMode();
    syncPicked();
  }
  function close() {
    root.hidden = true;
    hiddenZoneReset();
    document.body.classList.remove('pl-modal-open');
    var back = openerEl;
    openerEl = null;
    if (back && document.contains(back)) {
      try { back.focus({ preventScroll: true }); } catch (_) { try { back.focus(); } catch (__) {} }
    }
  }

  /* Day zone chips of the «New task» tab. */
  function hiddenZoneReset() {
    newZoneId = '';
    syncNewZones();
  }
  function syncNewZones() {
    root.querySelectorAll('[data-pta-new-zone]').forEach(function (btn) {
      var on = (btn.getAttribute('data-pta-new-zone') || '') === newZoneId;
      btn.classList.toggle('active', on);
    });
  }

  function refreshBoard() {
    if (window.PlannerToday && typeof window.PlannerToday.refresh === 'function') {
      window.PlannerToday.refresh();
    }
    if (window.refreshCounters) { try { window.refreshCounters(); } catch (_) {} }
  }
  function showError(form, msg) {
    var box = form.querySelector('[data-pta-error]');
    if (!box) return;
    box.textContent = msg || L('error', 'Something went wrong.');
    box.hidden = false;
  }
  function hideError(form) {
    var box = form.querySelector('[data-pta-error]');
    if (box) box.hidden = true;
  }

  /* ── Submit: existing tasks with one time box ──────────────── */
  function submitSelection() {
    if (busy || picked.size === 0) return;
    busy = true;
    submitEl.classList.add('is-loading');
    syncPicked();

    var payload = {
      task_ids: Array.from(picked.keys()),
      date: date,
      start_time: null,
      end_time: null,
      day_zone_id: null,
      // The user picks: 2+ tasks as ONE box, or each task as its own row.
      mode: (picked.size >= 2 && kind === 'bundle') ? 'bundle' : 'single',
    };
    if (mode === 'clock') {
      payload.start_time = startEl.value || null;
      payload.end_time = endEl.value || null;
    } else if (mode === 'zone' && zoneId) {
      payload.day_zone_id = Number(zoneId);
    }

    post(addUrl, payload).then(function (res) {
      busy = false;
      submitEl.classList.remove('is-loading');
      if (!res.ok || res.body.ok === false) throw new Error(res.body.message || L('error', 'Something went wrong.'));
      picked.clear();
      refreshChecked();
      syncPicked();
      close();
      refreshBoard();
    }).catch(function () {
      busy = false;
      submitEl.classList.remove('is-loading');
      syncPicked();
      if (listEl) {
        var warn = document.createElement('div');
        warn.className = 'pta-note';
        warn.style.color = '#b91c1c';
        warn.textContent = L('error', 'Something went wrong. Please try again.');
        listEl.appendChild(warn);
      }
    });
  }

  /* ── Submit: new task ──────────────────────────────────────── */
  function submitNew(form) {
    hideError(form);
    var title = (form.querySelector('input[name="title"]').value || '').trim();
    if (!title) return;
    var start = form.querySelector('[name="start_time"]').value || null;
    var end = form.querySelector('[name="end_time"]').value || null;
    var projectEl = form.querySelector('[name="project_id"]');
    var projectId = projectEl && projectEl.value !== '' ? Number(projectEl.value) : null;
    var btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    post(quickUrl, {
      title: title,
      date: date,
      priority: 'medium',
      project_id: projectId,
      day_zone_id: newZoneId ? Number(newZoneId) : null,
    }).then(function (res) {
      if (!res.ok || !res.body.task || !res.body.task.id) throw new Error(res.body.message || L('error', 'Something went wrong.'));
      var taskId = Number(res.body.task.id);
      if (!start && !end) return null;
      return post(addUrl, { task_ids: [taskId], date: date, start_time: start, end_time: end, mode: 'single' });
    }).then(function (second) {
      if (second && (!second.ok || second.body.ok === false)) throw new Error(L('error', 'Something went wrong.'));
      btn.disabled = false;
      form.reset();
      close();
      refreshBoard();
    }).catch(function (err) {
      btn.disabled = false;
      showError(form, err && err.message);
    });
  }

  /* ── Submit: day log ───────────────────────────────────────── */
  function submitLog(form) {
    hideError(form);
    var title = (form.querySelector('input[name="title"]').value || '').trim();
    if (!title) return;
    var btn = form.querySelector('button[type="submit"]');
    btn.disabled = true;
    var goalEl = form.querySelector('[name="goal_id"]');
    var projectEl = form.querySelector('[name="project_id"]');
    post(logUrl, {
      title: title,
      date: date,
      start_time: form.querySelector('[name="start_time"]').value || null,
      end_time: form.querySelector('[name="end_time"]').value || null,
      goal_class: form.querySelector('[name="goal_class"]').value || null,
      goal_id: goalEl && goalEl.value ? Number(goalEl.value) : null,
      project_id: projectEl && projectEl.value ? Number(projectEl.value) : null,
    }).then(function (res) {
      btn.disabled = false;
      if (!res.ok || res.body.ok === false) throw new Error(res.body.message || L('error', 'Something went wrong.'));
      form.reset();
      close();
      refreshBoard();
    }).catch(function (err) {
      btn.disabled = false;
      showError(form, err && err.message);
    });
  }

  /* ── Events ────────────────────────────────────────────────── */
  root.addEventListener('click', function (e) {
    if (e.target.closest('[data-pta-close]')) { close(); return; }
    var tabBtn = e.target.closest('[data-pta-tab]');
    if (tabBtn) { open(tabBtn.getAttribute('data-pta-tab')); return; }
    var kindBtn = e.target.closest('[data-pta-kind]');
    if (kindBtn) { kind = kindBtn.getAttribute('data-pta-kind') || 'bundle'; syncKind(); return; }
    var modeBtn = e.target.closest('[data-pta-mode]');
    if (modeBtn) { setMode(modeBtn.getAttribute('data-pta-mode')); return; }
    var newZoneBtn = e.target.closest('[data-pta-new-zone]');
    if (newZoneBtn) {
      var pick = newZoneBtn.getAttribute('data-pta-new-zone') || '';
      newZoneId = pick === newZoneId ? '' : pick;
      syncNewZones();
      return;
    }
    var zoneBtn = e.target.closest('[data-pta-zone]');
    if (zoneBtn) {
      var next = zoneBtn.getAttribute('data-pta-zone') || '';
      setZone(next === zoneId ? '' : next);
      return;
    }
    if (e.target.closest('#plTodayAddSubmit')) { submitSelection(); return; }
    if (e.target.closest('#plTodayAddSelectAll')) {
      var allOn = shown.length > 0 && shown.every(function (t) { return picked.has(Number(t.id)); });
      shown.forEach(function (t) {
        var id = Number(t.id);
        if (allOn) picked.delete(id);
        else picked.set(id, { title: t.title || '', minutes: minutesOf(t) });
      });
      refreshChecked();
      syncPicked();
    }
  });

  root.addEventListener('submit', function (e) {
    var form = e.target;
    if (form.matches('[data-pta-new]')) { e.preventDefault(); submitNew(form); return; }
    if (form.matches('[data-pta-log]')) { e.preventDefault(); submitLog(form); return; }
  });

  searchEl.addEventListener('input', function () {
    var q = searchEl.value.trim();
    clearEl.hidden = !q;
    if (q === '') loadBrowse(current);
    else loadSearch(q);
  });
  clearEl.addEventListener('click', function () {
    searchEl.value = '';
    clearEl.hidden = true;
    loadBrowse(current);
  });

  startEl.addEventListener('change', function () {
    if (startEl.value && !endEl.value) {
      var p = startEl.value.split(':').map(Number);
      var total = p[0] * 60 + p[1] + 60;
      total = Math.min(total, 23 * 60 + 59);
      endEl.value = String(Math.floor(total / 60)).padStart(2, '0') + ':' + String(total % 60).padStart(2, '0');
    }
    syncDuration();
  });
  endEl.addEventListener('change', syncDuration);

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !root.hidden) close();
  });

  /* Openers: the Today head «+», zone «+», toolbar Add / Log work. */
  document.addEventListener('click', function (e) {
    if (!e.target.closest) return;
    var opener = e.target.closest('[data-pltoday-add]');
    if (!opener) return;
    e.preventDefault();
    e.stopPropagation();
    open(opener.getAttribute('data-pltoday-add') || 'existing', {
      start: opener.getAttribute('data-start') || '',
      end: opener.getAttribute('data-end') || '',
      zoneId: opener.getAttribute('data-zone-id') || '',
    });
  }, true);

  syncMode();
  syncKind();

  window.PlannerTodayAdd = {
    open: open,
    close: close,
  };
})();
