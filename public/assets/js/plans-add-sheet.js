/* G1: shared "Add to plan" sheet (planner fragment + week board).
   Open via window.openPlansAddSheet({date, zoneId, start, end, period, zoneName}, tab?).
   Submits to POST /plans/add; parents auto-bundle server-side. */
(function () {
  if (window.__plansAddSheetWired) return;
  window.__plansAddSheetWired = true;

  var ctx = { date: '', zoneId: '', start: '', end: '', period: '', zoneName: '' };
  var selected = new Map(); // leaf id -> task (from search results)
  var taskById = {};
  var lastQuery = '';
  var searchTimer = null;

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }
  function sheetEl() { return document.getElementById('plansAddSheet'); }
  function L(key, fallback) {
    var s = sheetEl();
    var v = s && s.getAttribute('data-i-' + key);
    return v || fallback || key;
  }
  function todayISO() {
    var d = new Date();
    var p = function (n) { return String(n).padStart(2, '0'); };
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
  }
  function saturdayWeekStart(dateStr) {
    var parts = String(dateStr || todayISO()).split('-').map(Number);
    var d = new Date(parts[0], (parts[1] || 1) - 1, parts[2] || 1);
    d.setDate(d.getDate() - ((d.getDay() + 1) % 7));
    var p = function (n) { return String(n).padStart(2, '0'); };
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
  }
  function post(url, data) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(data || {}),
    }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
  }
  function refreshContext(date) {
    if (window.TLX && typeof window.TLX.refresh === 'function') {
      window.TLX.refresh();
      document.dispatchEvent(new CustomEvent('tlx:changed', { detail: { date: date } }));
    } else if (typeof window.refreshDayColumn === 'function') {
      window.refreshDayColumn(date);
    } else {
      location.reload();
    }
  }
  function toast(msg, editItemId) {
    var box = document.getElementById('plansAddToast');
    if (!box) return;
    var label = box.querySelector('span');
    var btn = box.querySelector('button');
    label.textContent = msg;
    if (editItemId) {
      btn.hidden = false;
      btn.textContent = L('edit', 'Edit');
      btn.onclick = function () {
        box.hidden = true;
        var el = document.querySelector('[data-item="' + editItemId + '"]');
        if (el) {
          try { el.scrollIntoView({ block: 'center' }); } catch (_) {}
          el.classList.add('plans-add-flash');
          setTimeout(function () { el.classList.remove('plans-add-flash'); }, 1800);
        }
      };
    } else {
      btn.hidden = true;
      btn.onclick = null;
    }
    box.hidden = false;
    clearTimeout(box._t);
    box._t = setTimeout(function () { box.hidden = true; }, 4500);
  }

  function switchTab(name) {
    var sheet = sheetEl();
    if (!sheet) return;
    var panes = { task: '#plansAddTaskPane', log: '#plansAddLogPane', plan: '#plansAddPlanPane' };
    Object.keys(panes).forEach(function (k) {
      var el = sheet.querySelector(panes[k]);
      if (el) el.hidden = k !== name;
    });
    sheet.querySelectorAll('[data-plans-add-tab]').forEach(function (b) {
      var active = b.getAttribute('data-plans-add-tab') === name;
      b.classList.toggle('pl-btn-primary', active);
      b.classList.toggle('pl-btn-ghost', !active);
    });
  }

  function fillContext() {
    var sheet = sheetEl();
    if (!sheet) return;
    ctx.date = ctx.date || todayISO();
    var setVal = function (sel, val) { var el = sheet.querySelector(sel); if (el) el.value = val || ''; };
    setVal('#plansAddDate', ctx.date);
    setVal('#plansAddWeekStart', saturdayWeekStart(ctx.date));
    setVal('#plansAddZone', ctx.zoneId || '');
    setVal('#plansAddStart', ctx.start || '');
    setVal('#plansAddEnd', ctx.end || '');
    var logDate = sheet.querySelector('#plansAddLogPane input[name="date"]');
    if (logDate) logDate.value = ctx.date;
    var logStart = sheet.querySelector('#plansAddLogPane input[name="start_time"]');
    if (logStart) logStart.value = ctx.start || '';
    var logEnd = sheet.querySelector('#plansAddLogPane input[name="end_time"]');
    if (logEnd) logEnd.value = ctx.end || '';
    var bundleBtn = sheet.querySelector('#plansAddBundleBtn');
    if (bundleBtn) {
      bundleBtn.setAttribute('data-date', ctx.date);
      bundleBtn.setAttribute('data-zone-id', ctx.zoneId || '');
    }
    updateFooter();
  }

  window.openPlansAddSheet = function (inCtx, tab) {
    var sheet = sheetEl();
    if (!sheet) return;
    ctx = Object.assign({ date: todayISO(), zoneId: '', start: '', end: '', period: '', zoneName: '' }, inCtx || {});
    fillContext();
    sheet.hidden = false;
    switchTab(tab || 'task');
    if ((tab || 'task') === 'task') {
      loadResults(lastQuery);
      setTimeout(function () {
        var s = sheet.querySelector('#plansAddSearch');
        if (s) s.focus();
      }, 30);
    }
  };
  window.closePlansAddSheet = function () {
    var sheet = sheetEl();
    if (sheet) sheet.hidden = true;
  };

  function minutesOf(t) {
    var h = parseFloat(t && t.estimated_hours);
    return isFinite(h) && h > 0 ? Math.round(h * 60) : 0;
  }
  function updateFooter() {
    var sheet = sheetEl();
    if (!sheet) return;
    var summary = sheet.querySelector('#plansAddSummary');
    var contextEl = sheet.querySelector('#plansAddContext');
    var submit = sheet.querySelector('#plansAddSubmit');
    var mins = 0;
    selected.forEach(function (t) { mins += minutesOf(t); });
    if (summary) {
      summary.textContent = selected.size
        ? selected.size + ' ' + L('topics', 'topics') + (mins ? ' · ≈ ' + mins + ' ' + L('min', 'min') : '')
        : '';
    }
    if (contextEl) {
      contextEl.textContent = [ctx.date, ctx.zoneName, ctx.period].filter(Boolean).join(' · ');
    }
    if (submit) submit.disabled = selected.size === 0;
  }

  function leafRow(t, depth) {
    var row = document.createElement('div');
    row.className = 'plans-add-row';
    row.style.paddingInlineStart = (8 + depth * 16) + 'px';
    var cb = document.createElement('input');
    cb.type = 'checkbox';
    cb.className = 'plans-add-leaf-check';
    cb.dataset.taskId = t.id;
    cb.checked = selected.has(Number(t.id));
    cb.setAttribute('aria-label', t.title || '');
    var title = document.createElement('span');
    title.className = 't';
    title.textContent = t.title || '';
    row.appendChild(cb);
    row.appendChild(title);
    var mins = minutesOf(t);
    if (mins) {
      var meta = document.createElement('span');
      meta.className = 'm';
      meta.textContent = '≈ ' + mins + ' ' + L('min', 'min');
      row.appendChild(meta);
    }
    return row;
  }

  function renderResults(tasks) {
    var sheet = sheetEl();
    var box = sheet ? sheet.querySelector('#plansAddResults') : null;
    if (!box) return;
    box.innerHTML = '';
    var errBox = sheet.querySelector('#plansAddError');
    if (errBox) errBox.hidden = true;

    var byId = {};
    tasks.forEach(function (t) { byId[Number(t.id)] = t; taskById[Number(t.id)] = t; });
    var childrenOf = {};
    tasks.forEach(function (t) {
      if (t.parent_id) {
        (childrenOf[Number(t.parent_id)] = childrenOf[Number(t.parent_id)] || []).push(t);
      }
    });

    if (!tasks.length) {
      var empty = document.createElement('div');
      empty.className = 'plans-add-state';
      empty.textContent = L('empty', 'No results.');
      box.appendChild(empty);
      return;
    }

    var rendered = new Set();

    function renderNode(t, depth, container) {
      var id = Number(t.id);
      if (rendered.has(id)) return;
      rendered.add(id);
      var wrap = document.createElement('div');
      wrap.style.display = 'flex';
      wrap.style.flexDirection = 'column';
      wrap.style.gap = '4px';

      var row = document.createElement('div');
      row.className = 'plans-add-row plans-add-parent';
      row.style.paddingInlineStart = (8 + depth * 16) + 'px';
      var isParent = !!t.is_parent || (childrenOf[id] || []).length > 0;
      var kids = childrenOf[id] || [];

      var title = document.createElement('span');
      title.className = 't';
      title.textContent = t.title || '';
      row.appendChild(title);

      if (isParent) {
        var count = t.open_subtask_count || kids.length;
        var meta = document.createElement('span');
        meta.className = 'm';
        meta.textContent = count + ' ' + L('topics', 'topics');
        row.appendChild(meta);
        var bBtn = document.createElement('button');
        bBtn.type = 'button';
        bBtn.className = 'plans-add-bundle-btn';
        bBtn.dataset.bundleFor = id;
        bBtn.textContent = L('bundle', 'Add as bundle');
        row.appendChild(bBtn);
        var exBtn = document.createElement('button');
        exBtn.type = 'button';
        exBtn.className = 'plans-add-expand';
        exBtn.dataset.expandFor = id;
        exBtn.setAttribute('aria-label', t.title || '');
        exBtn.textContent = '▸';
        row.appendChild(exBtn);
      }
      wrap.appendChild(row);

      if (isParent && kids.length) {
        var childBox = document.createElement('div');
        childBox.className = 'plans-add-children';
        childBox.dataset.childrenFor = id;
        childBox.hidden = true;
        kids.forEach(function (k) { renderNode(k, depth + 1, childBox); });
        wrap.appendChild(childBox);
      } else if (isParent) {
        /* Parent without listed children: still expandable via its bundle button. */
      } else {
        /* Leaf handled by caller replacement below. */
        wrap.innerHTML = '';
        wrap.appendChild(leafRow(t, depth));
      }
      container.appendChild(wrap);
    }

    /* Synthetic groups for leaves whose parent is not in the result set. */
    var syntheticDone = {};

    tasks.forEach(function (t) {
      var id = Number(t.id);
      if (rendered.has(id)) return;
      if (t.is_parent || byId[Number(t.parent_id)]) {
        renderNode(t, 0, box);
        return;
      }
      if (t.parent_id && !syntheticDone[Number(t.parent_id)]) {
        syntheticDone[Number(t.parent_id)] = true;
        var pid = Number(t.parent_id);
        var wrap = document.createElement('div');
        wrap.style.display = 'flex';
        wrap.style.flexDirection = 'column';
        wrap.style.gap = '4px';
        var row = document.createElement('div');
        row.className = 'plans-add-row plans-add-parent';
        var title = document.createElement('span');
        title.className = 't';
        title.textContent = t.parent_title || '';
        row.appendChild(title);
        var bBtn = document.createElement('button');
        bBtn.type = 'button';
        bBtn.className = 'plans-add-bundle-btn';
        bBtn.dataset.bundleFor = pid;
        bBtn.textContent = L('bundle', 'Add as bundle');
        row.appendChild(bBtn);
        wrap.appendChild(row);
        var childBox = document.createElement('div');
        childBox.className = 'plans-add-children';
        childBox.hidden = true;
        wrap.appendChild(childBox);
        box.appendChild(wrap);
        (childrenOf[pid] || []).forEach(function (k) { renderNode(k, 1, childBox); });
        return;
      }
      if (t.parent_id && syntheticDone[Number(t.parent_id)]) return;
      renderNode(t, 0, box);
    });
  }

  function loadResults(q) {
    lastQuery = q || '';
    var sheet = sheetEl();
    if (!sheet) return;
    var box = sheet.querySelector('#plansAddResults');
    if (box) {
      box.innerHTML = '';
      var loading = document.createElement('div');
      loading.className = 'plans-add-state';
      loading.textContent = L('loading', 'Loading…');
      box.appendChild(loading);
    }
    var errBox = sheet.querySelector('#plansAddError');
    if (errBox) errBox.hidden = true;
    fetch('/plans-tasks/search?q=' + encodeURIComponent(lastQuery), {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok) throw new Error('bad search');
        renderResults(j.tasks || []);
      })
      .catch(function () {
        if (box) box.innerHTML = '';
        if (errBox) {
          errBox.hidden = false;
          errBox.querySelector('span').textContent = L('error', 'Something went wrong. Please try again.');
        }
      });
  }

  function submitIds(ids, wasBundleHint) {
    if (!ids.length) return Promise.resolve(null);
    var payload = {
      task_ids: ids,
      date: ctx.date,
      day_zone_id: ctx.zoneId === '' || ctx.zoneId == null ? null : parseInt(ctx.zoneId, 10),
      start_time: ctx.start || null,
      end_time: ctx.end || null,
      period: ctx.period || null,
      mode: wasBundleHint ? 'auto' : 'auto',
    };
    return post('/plans/add', payload).then(function (res) {
      if (!res.body.ok) throw new Error('add failed');
      var items = res.body.items || [];
      var first = items[0] || null;
      var isBundle = !!res.body.bundle || items.some(function (i) { return !!i.is_bundle; });
      window.closePlansAddSheet();
      refreshContext(ctx.date);
      toast(isBundle ? L('bundle-added', 'Bundle added') : L('added', 'Added.'), isBundle && first ? first.id : null);
      return res.body;
    }).catch(function () {
      toast(L('error', 'Something went wrong. Please try again.'), null);
      return null;
    });
  }

  /* Openers (capture: must win over page-local bubble handlers). */
  document.addEventListener('click', function (e) {
    var opener = e.target.closest ? e.target.closest('[data-plans-add]') : null;
    if (!opener) return;
    e.preventDefault();
    e.stopPropagation();
    window.openPlansAddSheet({
      date: opener.getAttribute('data-date') || undefined,
      zoneId: opener.getAttribute('data-zone-id') || '',
      period: opener.getAttribute('data-period') || '',
      zoneName: opener.getAttribute('data-zone-name') || '',
      start: opener.getAttribute('data-start') || '',
      end: opener.getAttribute('data-end') || '',
    }, 'task');
  }, true);

  document.addEventListener('click', function (e) {
    var root = sheetEl();
    if (!e.target.closest) return;
    var closeBtn = e.target.closest('[data-plans-add-close]');
    if (closeBtn) { window.closePlansAddSheet(); return; }
    var tabBtn = e.target.closest('[data-plans-add-tab]');
    if (tabBtn) { switchTab(tabBtn.getAttribute('data-plans-add-tab')); return; }
    if (!root || !root.contains(e.target)) {
      var mergeBtn = e.target.closest('[data-plans-merge-bundle]');
      if (mergeBtn) handleMerge(mergeBtn);
      return;
    }
    var bundleBtn = e.target.closest('.plans-add-bundle-btn');
    if (bundleBtn) {
      submitIds([parseInt(bundleBtn.dataset.bundleFor, 10)], true);
      return;
    }
    var expandBtn = e.target.closest('.plans-add-expand');
    if (expandBtn) {
      var wrap = expandBtn.closest('.plans-add-row');
      var childBox = wrap && wrap.parentElement ? wrap.parentElement.querySelector('[data-children-for="' + expandBtn.dataset.expandFor + '"]') : null;
      if (childBox) {
        childBox.hidden = !childBox.hidden;
        expandBtn.textContent = childBox.hidden ? '▸' : '▾';
      }
      return;
    }
    if (e.target.closest('#plansAddSubmit')) {
      submitIds(Array.from(selected.keys()), false);
      return;
    }
    if (e.target.closest('[data-plans-add-retry]')) {
      loadResults(lastQuery);
    }
  });
  document.addEventListener('change', function (e) {
    var cb = e.target.closest ? e.target.closest('.plans-add-leaf-check') : null;
    if (!cb) return;
    var id = parseInt(cb.dataset.taskId, 10);
    if (cb.checked) selected.set(id, taskById[id] || { id: id });
    else selected.delete(id);
    updateFooter();
  });
  document.addEventListener('input', function (e) {
    if (!e.target || e.target.id !== 'plansAddSearch') return;
    clearTimeout(searchTimer);
    var v = e.target.value.trim();
    searchTimer = setTimeout(function () { loadResults(v); }, 250);
  });

  function handleMerge(btn) {
    var ids = String(btn.getAttribute('data-item-ids') || '').split(',').map(function (v) { return parseInt(v, 10); }).filter(Boolean);
    var date = btn.getAttribute('data-date') || ctx.date;
    if (!ids.length || btn.disabled) return;
    btn.disabled = true;
    post('/plans/day/' + date + '/merge-bundle', { item_ids: ids })
      .then(function (res) {
        if (!res.body.ok) throw new Error('merge failed');
        refreshContext(date);
        toast(L('added', 'Added.'), null);
      })
      .catch(function () {
        btn.disabled = false;
        toast(L('error', 'Something went wrong. Please try again.'), null);
      });
  }

  /* Plan-pane submit (data-json on the shared sheet) closes the sheet locally. */
  document.addEventListener('submit', function (e) {
    var sheet = sheetEl();
    if (!sheet || !sheet.contains(e.target)) return;
    setTimeout(function () { window.closePlansAddSheet(); }, 900);
  });
})();
