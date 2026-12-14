/* P1 tlx: planner "Today plan" fragment loader. Scoped, no planner globals. */
(function () {
  if (window.TLX) return;
  var NS = {};
  window.TLX = NS;

  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  function toast(root, msg) {
    var box = root ? root.querySelector('#tlxToast') : null;
    if (!box) return;
    box.hidden = false;
    box.firstElementChild.textContent = msg;
    clearTimeout(box._t);
    box._t = setTimeout(function () { box.hidden = true; }, 2400);
  }

  /* H3: neutral 6s toast after a completion record, with an Edit button. */
  function showEntryToast(entry) {
    if (!entry) return;
    var root = document.querySelector('#tlxRoot');
    var box = root ? root.querySelector('#tlxEntryToast') : null;
    if (!box) return;
    box.querySelector('span').textContent = entry.summary || '';
    box._entry = entry;
    box.hidden = false;
    clearTimeout(box._t);
    box._t = setTimeout(function () { box.hidden = true; }, 6000);
  }
  /* H2: routines summary segment in the fragment status bar. */
  var daylogGoalClass = null;
  function fillStatusRoutines() {
    var host = document.getElementById('tlxHost');
    var el = document.querySelector('#tlxStatusRoutines');
    if (host && el) {
      var txt = host.getAttribute('data-routines-text');
      if (txt) el.textContent = txt;
    }
  }
  function loadDayLogRecent() {
    var wrap = document.getElementById('plDayLogRecent');
    if (!wrap) return;
    wrap.innerHTML = '';
    fetch('/planner/day-logs/candidates', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var names = [];
        ((j && j.habit) || []).concat((j && j.quit) || []).forEach(function (c) {
          if (c && c.name && names.indexOf(c.name) < 0) names.push(c.name);
        });
        names = names.slice(0, 5);
        names.forEach(function (name) {
          var b = document.createElement('button');
          b.type = 'button';
          b.className = 'lg-recent-chip';
          b.textContent = name;
          b.addEventListener('click', function () {
            var inp = document.getElementById('lgInput');
            if (inp) {
              inp.value = name;
              inp.dispatchEvent(new Event('input', { bubbles: true }));
              setTimeout(function () {
                var s = document.getElementById('lgSave');
                if (s) s.click();
              }, 60);
            }
          });
          wrap.appendChild(b);
        });
        wrap.hidden = !names.length;
      })
      .catch(function () { wrap.hidden = true; });
  }
  function enhanceDayLogSheet() {
    var capture = document.querySelector('#lgSection .lg-capture');
    var sheet = document.getElementById('plDayLogSheet');
    if (!capture || capture.dataset.plEnhanced) return;
    capture.dataset.plEnhanced = '1';
    var labels = {
      recent: (sheet && sheet.getAttribute('data-i-recent')) || 'Recent',
      aligned: (sheet && sheet.getAttribute('data-i-goal-aligned')) || 'On track',
      neutral: (sheet && sheet.getAttribute('data-i-goal-neutral')) || 'Neutral',
      leak: (sheet && sheet.getAttribute('data-i-goal-leak')) || 'Off track',
    };
    /* Recent one-tap chips (existing candidates endpoint). */
    var recent = document.createElement('div');
    recent.id = 'plDayLogRecent';
    recent.className = 'lg-recent-row';
    recent.hidden = true;
    var recentLabel = document.createElement('span');
    recentLabel.className = 'lg-recent-label';
    recentLabel.textContent = labels.recent;
    recent.appendChild(recentLabel);
    /* Goal three-state segment (applied to the just-saved entry). */
    var seg = document.createElement('div');
    seg.className = 'lg-goal-seg';
    seg.setAttribute('role', 'group');
    [['aligned', labels.aligned], ['neutral', labels.neutral], ['leak', labels.leak]].forEach(function (pair) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'lg-goal-btn';
      b.dataset.goalClass = pair[0];
      b.textContent = pair[1];
      b.addEventListener('click', function () {
        var wasActive = daylogGoalClass === pair[0];
        daylogGoalClass = wasActive ? null : pair[0];
        seg.querySelectorAll('.lg-goal-btn').forEach(function (x) {
          x.classList.toggle('is-on', !wasActive && x.dataset.goalClass === daylogGoalClass);
        });
      });
      seg.appendChild(b);
    });
    /* Mood emoji one-tap row (maps onto the existing mood kind + select). */
    var moodRow = document.createElement('div');
    moodRow.className = 'lg-mood-row';
    moodRow.setAttribute('role', 'group');
    [[String.fromCodePoint(0x1F61E), '2'], [String.fromCodePoint(0x1F610), '5'], [String.fromCodePoint(0x1F642), '7'], [String.fromCodePoint(0x1F604), '9'], [String.fromCodePoint(0x1F929), '10']].forEach(function (pair) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'lg-mood-btn';
      b.textContent = pair[0];
      b.dataset.moodValue = pair[1];
      b.addEventListener('click', function () {
        var kindBtn = document.querySelector('#lgSection [data-lg-kind="mood"]');
        if (kindBtn) kindBtn.click();
        var sel = document.getElementById('lgMood');
        if (sel) sel.value = pair[1];
        var inp = document.getElementById('lgInput');
        if (inp) inp.focus();
      });
      moodRow.appendChild(b);
    });
    capture.insertBefore(moodRow, capture.firstChild);
    capture.insertBefore(seg, moodRow);
    capture.insertBefore(recent, seg);

    /* After the composer saves, apply the chosen goal class to the new entry. */
    var saveBtn = document.getElementById('lgSave');
    if (saveBtn) {
      saveBtn.addEventListener('click', function () {
        if (!daylogGoalClass) return;
        var cls = daylogGoalClass;
        var section = document.getElementById('lgSection');
        var date = section && section.getAttribute('data-date') ? section.getAttribute('data-date') : todayISO();
        setTimeout(function () {
          fetch('/planner/day-logs?date=' + encodeURIComponent(date), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
              var entries = (j && j.entries) || [];
              if (!entries.length) return null;
              var latest = entries.reduce(function (a, e) { return e.id > a.id ? e : a; }, entries[0]);
              return patch('/plans/daylogs/' + latest.id + '/goal-class', { goal_class: cls });
            })
            .then(function () {
              if (window.TLX && window.TLX.refresh) window.TLX.refresh();
            })
            .catch(function () {});
        }, 900);
      });
    }
  }
  function todayISO() {
    var d = new Date();
    var p = function (n) { return String(n).padStart(2, '0'); };
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
  }
  document.addEventListener('tlx:entry', function (e) {
    if (e.detail) showEntryToast(e.detail);
  });

  var dupState = [];
  var hidWorkout = false;

  function restoreDupes() {
    dupState.forEach(function (d) {
      if (d.kind === 'done') {
        var db = document.getElementById('plDoneBody');
        if (db) {
          db.insertAdjacentHTML('beforeend', d.html);
          var ds = document.getElementById('plDoneSection');
          if (ds) ds.hidden = false;
        }
      } else if (window.PlannerDay && window.PlannerDay.mounted && window.PlannerDay.addTask) {
        window.PlannerDay.addTask({ id: d.id, group: d.group, html: d.html });
      } else {
        var pb = document.getElementById('plPendingBody');
        if (pb) pb.insertAdjacentHTML('beforeend', d.html);
      }
    });
    dupState = [];
    if (hidWorkout) {
      var mini = document.getElementById('plWorkoutMini');
      if (mini) mini.hidden = false;
      hidWorkout = false;
    }
    if (window.refreshCounters) window.refreshCounters();
  }

  function applyDupes(host, restore) {
    if (restore) { restoreDupes(); return; }
    if (!host || host.getAttribute('data-dedupe') !== '1') return;
    var ids = (host.getAttribute('data-scheduled-ids') || '').split(',').filter(Boolean);
    ids.forEach(function (id) {
      var row = document.querySelector('#plPendingBody [data-task-item][data-id="' + id + '"]');
      if (row) {
        var groupEl = row.closest('[data-period-group]');
        dupState.push({
          kind: 'pending', id: id,
          group: groupEl ? groupEl.getAttribute('data-period-group') : 'anytime',
          html: row.outerHTML,
        });
        var removed = false;
        if (window.PlannerDay && window.PlannerDay.mounted && window.PlannerDay.removeTask) {
          removed = window.PlannerDay.removeTask(id);
        }
        if (!removed) row.remove();
      }
      var done = document.querySelector('#plDoneBody [data-task-item][data-id="' + id + '"]');
      if (done) {
        dupState.push({ kind: 'done', id: id, html: done.outerHTML });
        done.remove();
      }
    });
    if (host.getAttribute('data-workout') === '1') {
      var mini = document.getElementById('plWorkoutMini');
      if (mini) { mini.hidden = true; hidWorkout = true; }
    }
    if (window.refreshCounters) window.refreshCounters();
  }

  /* H1: zone collapse state (per zone id, localStorage). Cosmetic only. */
  var zoneKey = function (id) { return 'tlx.zone.collapsed.' + id; };
  function zoneCollapsed(id, isEmpty) {
    try {
      var stored = localStorage.getItem(zoneKey(id));
      if (stored === '1') return true;
      if (stored === '0') return false;
    } catch (_) {}
    return !!isEmpty;
  }
  function setZoneCollapsed(head, collapsed) {
    if (!head) return;
    var id = head.getAttribute('data-tlx-zone-toggle');
    var section = head.closest ? head.closest('.pl-zone') : null;
    var bodyEl = document.getElementById(head.getAttribute('aria-controls') || '')
      || (section ? section.querySelector('[data-tlx-zone-body]') : null);
    if (bodyEl) bodyEl.hidden = collapsed;
    if (section) section.classList.toggle('is-collapsed', collapsed);
    head.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    try { localStorage.setItem(zoneKey(id), collapsed ? '1' : '0'); } catch (_) {}
  }
  function applyZoneStates(scopeEl) {
    if (!scopeEl || !scopeEl.querySelectorAll) return;
    scopeEl.querySelectorAll('[data-tlx-zone-toggle]').forEach(function (head) {
      var id = head.getAttribute('data-tlx-zone-toggle');
      var section = head.closest ? head.closest('.pl-zone') : null;
      var isEmpty = section && section.getAttribute('data-tlx-empty') === '1';
      setZoneCollapsed(head, zoneCollapsed(id, isEmpty));
    });
  }
  function toggleZone(head) {
    if (!head) return;
    setZoneCollapsed(head, head.getAttribute('aria-expanded') !== 'false');
  }

  function fetchFragment(host) {
    var url = host.getAttribute('data-url');
    var body = host.querySelector('#tlxBody');
    if (!url || !body) return Promise.resolve();
    body.innerHTML = '<div class="tlx-skel">Loading…</div>';
    return fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok || !j.html) throw new Error('bad fragment');
        body.innerHTML = j.html;
        applyZoneStates(body);
        fillStatusRoutines();
        applyDupes(host, false);
        // P3: the Now/Next card supersedes the legacy hero; keep the hero
        // only as a fallback while the fragment is unavailable.
        var hero = document.getElementById('plNextUp');
        if (hero) hero.setAttribute('hidden', '');
        paintCloseBar();
        document.dispatchEvent(new CustomEvent('tlx:changed', { detail: { date: j.date } }));
      })
      .catch(function () {
        applyDupes(host, true);
        body.innerHTML = '<p class="tlx-error">Could not load today plan.</p><button type="button" class="tlx-retry" id="tlxRetry">Retry</button>';
        var btn = body.querySelector('#tlxRetry');
        if (btn) btn.addEventListener('click', function () { fetchFragment(host); });
      });
  }
  NS.refresh = function () {
    var host = document.getElementById('tlxHost');
    if (host && host.style.display !== 'none') return fetchFragment(host);
    return Promise.resolve();
  };

  function post(url, data) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(data || {}),
      credentials: 'same-origin',
    }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
  }
  function patch(url, data) {
    return fetch(url, {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(data || {}),
      credentials: 'same-origin',
    }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
  }

  function ensureFinishSheet(planItemId) {
    if (typeof window.openBundleFinish === 'function') {
      window.openBundleFinish(planItemId);
      return Promise.resolve();
    }
    return fetch('/plans/bundles/' + planItemId + '/finish-sheet', {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok || !j.html) throw new Error('no sheet');
        var tmp = document.createElement('div');
        tmp.innerHTML = j.html;
        document.body.appendChild(tmp);
        if (typeof window.openBundleFinish === 'function') window.openBundleFinish(planItemId);
      });
  }
  NS.openFinish = ensureFinishSheet;

  // Floating timer hookup: when a stop carries bundle_prompt, open the same sheet.
  document.addEventListener('tm:timer', function () {});
  // TM store already calls window.openBundleFinish when present; provide fallback for stop forms.
  document.addEventListener('submit', function (e) {
    var form = e.target.closest ? e.target.closest('form[data-tm-stop]') : null;
    if (!form) return;
    // Let TM handle the stop; after it settles, refresh tlx if present.
    setTimeout(function () { NS.refresh(); }, 800);
  });

  /* H2: day-log bottom sheet. Kept out of bindHost so it also works in
     views without the "Today plan" host (e.g. the merged Today board). */
  function bindDayLogSheet() {
    var lgBody = document.getElementById('plDayLogSheetBody');
    var lgSection = document.getElementById('lgSection');
    if (lgSection && lgBody) lgBody.appendChild(lgSection);
    var lgSheet = document.getElementById('plDayLogSheet');
    if (!lgSheet || lgSheet.dataset.plBound) return;
    lgSheet.dataset.plBound = '1';
    document.querySelectorAll('[data-pl-daylog-open]').forEach(function (b) {
      b.addEventListener('click', function () {
        lgSheet.hidden = false;
        loadDayLogRecent();
        var inp = document.getElementById('lgInput');
        if (inp) inp.focus();
      });
    });
    lgSheet.querySelectorAll('[data-pl-daylog-close]').forEach(function (b) {
      b.addEventListener('click', function () { lgSheet.hidden = true; });
    });
    lgSheet.addEventListener('click', function (e) { if (e.target === lgSheet) lgSheet.hidden = true; });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !lgSheet.hidden) lgSheet.hidden = true;
    });
    enhanceDayLogSheet();
  }

  function bindHost() {
    var host = document.getElementById('tlxHost');
    if (!host) return;

    /* ══ H2 day layout: fragment + side rail (routines/workout) on desktop;
       legacy tasks section hidden behind the localStorage toggle; overdue
       collapsed; day-log section relocated into its sheet. DOM moves only —
       ids and the Vue island stay exactly where they were. ══ */
    (function relocateDayLayout() {
      if (document.querySelector('.pl-day-layout')) return;
      var layout = document.createElement('div');
      layout.className = 'pl-day-layout';
      host.parentElement.insertBefore(layout, host);
      layout.appendChild(host);
      var aside = document.createElement('aside');
      aside.className = 'pl-day-side';
      layout.appendChild(aside);
      var routines = document.querySelector('.pl-section-habit');
      if (routines) aside.appendChild(routines);
      var workout = document.getElementById('plWorkoutMini');
      if (workout) aside.appendChild(workout);

      var legacy = document.querySelector('.pl-section-primary');
      if (legacy) {
        legacy.classList.add('pl-legacy-section');
        var showLegacy = legacy.getAttribute('data-legacy-visible') === '1'
          || new URLSearchParams(location.search).get('legacy_grid') === '1';
        try { if (localStorage.getItem('pl.legacy') === '1') showLegacy = true; } catch (_) {}
        legacy.hidden = !showLegacy;
        var tog = document.getElementById('plLegacyToggle');
        if (tog) {
          tog.setAttribute('aria-pressed', showLegacy ? 'true' : 'false');
          tog.addEventListener('click', function () {
            var nowHidden = legacy.hidden;
            legacy.hidden = !nowHidden;
            tog.setAttribute('aria-pressed', nowHidden ? 'true' : 'false');
            try { localStorage.setItem('pl.legacy', nowHidden ? '1' : '0'); } catch (_) {}
          });
        }
      }

      var urgent = document.querySelector('.pl-urgent');
      if (urgent) {
        var ub = urgent.querySelector('#plOverdueBody');
        var uh = urgent.querySelector('.pl-section-head');
        if (ub && uh) {
          ub.hidden = true;
          uh.style.cursor = 'pointer';
          uh.addEventListener('click', function (e) {
            if (e.target.closest('button, a')) return;
            ub.hidden = !ub.hidden;
          });
        }
      }

      if (window.innerWidth < 640 && routines) {
        var rb = document.getElementById('plRoutinesBody');
        var rh = routines.querySelector('.pl-section-head');
        if (rb && rh) {
          rb.hidden = true;
          rh.style.cursor = 'pointer';
          rh.addEventListener('click', function (e) {
            if (e.target.closest('a, button')) return;
            rb.hidden = !rb.hidden;
          });
        }
      }
    })();
    var toggle = host.querySelector('#tlxToggle');
    var body = host.querySelector('#tlxBody');
    var open = true;
    try { open = (localStorage.getItem('tlx.open') || '1') !== '0'; } catch (_) {}
    function paint() {
      if (!body || !toggle) return;
      body.style.display = open ? '' : 'none';
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.textContent = open ? '−' : '+';
    }
    if (toggle) toggle.addEventListener('click', function () {
      open = !open;
      try { localStorage.setItem('tlx.open', open ? '1' : '0'); } catch (_) {}
      paint();
      if (open) fetchFragment(host);
    });
    paint();
    if (open) fetchFragment(host);

    /* ══ H1: status-bar panels, zone collapse, info popovers (cosmetic) ══ */
    host.addEventListener('click', function (e) {
      var root = host.querySelector('#tlxRoot');
      if (!root || !e.target.closest) return;
      /* G1: zone "+" opens the shared add sheet on its Task tab. */
      var addBtn = e.target.closest ? e.target.closest('[data-tlx-add-zone]') : null;
      if (addBtn && root.contains(addBtn)) {
        if (window.openPlansAddSheet) {
          window.openPlansAddSheet({
            date: addBtn.getAttribute('data-date') || undefined,
            zoneId: addBtn.getAttribute('data-tlx-add-zone') || '',
            start: addBtn.getAttribute('data-zone-start') || '',
            end: addBtn.getAttribute('data-zone-end') || '',
          }, 'task');
        }
        return;
      }
      var zoneHead = e.target.closest('[data-tlx-zone-toggle]');
      if (zoneHead && root.contains(zoneHead)) {
        /* Interactive children inside the header keep their own behaviour. */
        var innerEl = e.target.closest('a,button');
        if (innerEl && innerEl !== zoneHead && zoneHead.contains(innerEl)) return;
        toggleZone(zoneHead);
        return;
      }
      var barBtn = e.target.closest('[data-tlx-bar-toggle]');
      if (barBtn && root.contains(barBtn)) {
        var panel = document.getElementById(barBtn.getAttribute('data-tlx-bar-toggle'));
        if (panel) {
          panel.hidden = !panel.hidden;
          barBtn.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
        }
        return;
      }
      var infoBtn = e.target.closest('[data-tlx-info]');
      if (infoBtn && root.contains(infoBtn)) {
        root.querySelectorAll('.tlx-info-pop').forEach(function (pop) {
          if (pop.id !== infoBtn.getAttribute('aria-controls')) pop.hidden = true;
        });
        var pop2 = document.getElementById(infoBtn.getAttribute('aria-controls') || '');
        if (pop2) {
          pop2.hidden = !pop2.hidden;
          infoBtn.setAttribute('aria-expanded', pop2.hidden ? 'false' : 'true');
        }
      }
    });
    host.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter' && e.key !== ' ') return;
      var head = e.target.closest ? e.target.closest('[data-tlx-zone-toggle]') : null;
      if (!head) return;
      e.preventDefault();
      toggleZone(head);
    });

    /* ══ H3: entry toast actions + edit sheet (duration/quantity → manual) ══ */
    host.addEventListener('click', function (e) {
      var root = host.querySelector('#tlxRoot');
      if (!root || !e.target.closest) return;
      var failMsg = 'Something went wrong. Please try again.';
      if (e.target.closest('[data-tlx-entry-hide]')) {
        var box0 = root.querySelector('#tlxEntryToast');
        if (box0) box0.hidden = true;
        return;
      }
      if (e.target.closest('[data-tlx-entry-edit]')) {
        var box = root.querySelector('#tlxEntryToast');
        var entry = box && box._entry;
        var sheet = root.querySelector('#tlxEditEntrySheet');
        if (!entry || !sheet) return;
        sheet._entryId = entry.id;
        var minsInput = sheet.querySelector('#tlxEditEntryMinutes');
        var qtyInput = sheet.querySelector('#tlxEditEntryQty');
        if (minsInput) minsInput.value = entry.duration_minutes != null ? entry.duration_minutes : '';
        if (qtyInput) qtyInput.value = entry.pages != null ? entry.pages : '';
        var err0 = sheet.querySelector('#tlxEditEntryError');
        if (err0) err0.hidden = true;
        sheet.hidden = false;
        return;
      }
      if (e.target.closest('#tlxEditEntryCancel')) {
        var sheetC = root.querySelector('#tlxEditEntrySheet');
        if (sheetC) sheetC.hidden = true;
        return;
      }
      var saveBtn = e.target.closest('#tlxEditEntrySave');
      if (saveBtn) {
        var sheetS = root.querySelector('#tlxEditEntrySheet');
        var id = sheetS && sheetS._entryId;
        if (!id) return;
        var mins = parseInt((sheetS.querySelector('#tlxEditEntryMinutes') || {}).value, 10);
        var qtyRaw = (sheetS.querySelector('#tlxEditEntryQty') || {}).value;
        if (!mins || mins <= 0) {
          var err1 = sheetS.querySelector('#tlxEditEntryError');
          if (err1) { err1.textContent = failMsg; err1.hidden = false; }
          return;
        }
        saveBtn.disabled = true;
        patch('/time/entries/' + id + '/duration', {
          minutes: mins,
          quantity: qtyRaw === '' || qtyRaw == null ? null : parseFloat(qtyRaw),
        }).then(function (res) {
          saveBtn.disabled = false;
          if (!res.body.ok) {
            var err2 = sheetS.querySelector('#tlxEditEntryError');
            if (err2) { err2.textContent = (res.body.message || failMsg); err2.hidden = false; }
            return;
          }
          sheetS.hidden = true;
          var box2 = root.querySelector('#tlxEntryToast');
          if (box2) box2.hidden = true;
          var savedEntry = res.body.entry || null;
          fetchFragment(host).then(function () {
            if (savedEntry && savedEntry.summary) toast(root, savedEntry.summary);
          });
        }).catch(function () {
          saveBtn.disabled = false;
          var err3 = sheetS.querySelector('#tlxEditEntryError');
          if (err3) { err3.textContent = failMsg; err3.hidden = false; }
        });
      }
    });

    /* ══ H1: drag a card to another zone (same move/reorder endpoints as the
       standalone timeline page; the whole zone section is the drop target). ══ */
    var draggedCard = null;
    var draggedFromZone = null;
    var draggedTaskId = null;
    var draggedTaskEl = null;
    function clearDropMarks(scope) {
      (scope || host).querySelectorAll('[data-zone-drop].tl-over').forEach(function (el) { el.classList.remove('tl-over'); });
    }
    host.addEventListener('dragstart', function (e) {
      var taskRow = e.target.closest ? e.target.closest('[data-task-row]') : null;
      if (taskRow) {
        draggedTaskId = parseInt(taskRow.getAttribute('data-task-row'), 10);
        draggedTaskEl = taskRow;
        taskRow.style.opacity = '.45';
        try { e.dataTransfer.setData('text/plain', String(draggedTaskId)); e.dataTransfer.effectAllowed = 'move'; } catch (_) {}
        return;
      }
      var card = e.target.closest ? e.target.closest('[data-item]') : null;
      if (!card) return;
      draggedCard = card;
      var band = card.closest('[data-zone-drop]');
      draggedFromZone = band ? band.getAttribute('data-zone-drop') : null;
      card.style.opacity = '.45';
      try { e.dataTransfer.setData('text/plain', card.dataset.item); e.dataTransfer.effectAllowed = 'move'; } catch (_) {}
    });
    host.addEventListener('dragend', function () {
      if (draggedCard) draggedCard.style.opacity = '';
      if (draggedTaskEl) draggedTaskEl.style.opacity = '';
      draggedCard = null; draggedFromZone = null; draggedTaskId = null; draggedTaskEl = null;
      clearDropMarks(host);
    });
    host.addEventListener('dragover', function (e) {
      if (!draggedCard && !draggedTaskId) return;
      var band = e.target.closest ? e.target.closest('[data-zone-drop]') : null;
      if (!band) return;
      e.preventDefault();
      /* A collapsed zone expands so its body can receive the drop. */
      var head = band.querySelector('[data-tlx-zone-toggle]');
      if (head && head.getAttribute('aria-expanded') === 'false') setZoneCollapsed(head, false);
      clearDropMarks(host);
      band.classList.add('tl-over');
    });
    host.addEventListener('dragleave', function (e) {
      var band = e.target.closest ? e.target.closest('[data-zone-drop]') : null;
      if (band && e.relatedTarget && !band.contains(e.relatedTarget)) band.classList.remove('tl-over');
    });
    host.addEventListener('drop', function (e) {
      var band = e.target.closest ? e.target.closest('[data-zone-drop]') : null;
      if (!band || (!draggedCard && !draggedTaskId)) return;
      e.preventDefault();
      band.classList.remove('tl-over');
      if (draggedTaskId) {
        /* H2: drop an unscheduled due task onto a zone schedules it there. */
        var tid = draggedTaskId;
        if (draggedTaskEl) draggedTaskEl.style.opacity = '';
        draggedTaskId = null; draggedTaskEl = null;
        var zoneIdRaw = band.getAttribute('data-zone-drop');
        post('/plans/add', {
          task_ids: [tid],
          date: band.getAttribute('data-date'),
          day_zone_id: zoneIdRaw === '' || zoneIdRaw === null ? null : parseInt(zoneIdRaw, 10),
        }).then(function (res) {
          var root3 = host.querySelector('#tlxRoot');
          if (!res.body.ok) { if (root3) toast(root3, 'Something went wrong. Please try again.'); return; }
          fetchFragment(host);
        });
        return;
      }
      var card = draggedCard;
      var fromZone = draggedFromZone;
      draggedCard = null; draggedFromZone = null;
      card.style.opacity = '';
      var root2 = host.querySelector('#tlxRoot');
      var failMsg = 'Something went wrong. Please try again.';
      var zoneId = band.getAttribute('data-zone-drop');
      var date = band.getAttribute('data-date');
      var box = band.querySelector('[data-reorder]');
      if (zoneId === fromZone && box) {
        box.appendChild(card);
        var ids = Array.prototype.map.call(box.querySelectorAll('[data-item]'), function (el, i) {
          return { id: parseInt(el.dataset.item, 10), sort_order: i };
        });
        if (!ids.length) return;
        post('/plans/items/reorder', { items: ids }).then(function (res) {
          if (!res.body.ok && root2) toast(root2, failMsg);
          else fetchFragment(host);
        });
        return;
      }
      post('/plans/items/' + card.dataset.item + '/move', {
        date: date,
        to_zone_id: zoneId === '' || zoneId === null ? null : parseInt(zoneId, 10),
      }).then(function (res) {
        if (!res.body.ok) { if (root2) toast(root2, failMsg); return; }
        fetchFragment(host);
      });
    });

    // Delegate fragment actions: same endpoints as the day page, then refetch only the fragment.
    host.addEventListener('click', function (e) {
      var root = host.querySelector('#tlxRoot');
      var btn = e.target.closest ? e.target.closest('[data-action],[data-goal],[data-toggle-time],[data-bundle-finish],[data-bundle-check],[data-tlx-assign-zone]') : null;
      if (!btn || !root || !root.contains(btn)) return;
      var card = btn.closest('[data-row]');
      var failMsg = 'Something went wrong. Please try again.';
      if (btn.hasAttribute('data-goal')) {
        var url = btn.getAttribute('data-url');
        if (!url) return;
        var goal = btn.getAttribute('data-goal') || null;
        patch(url, { goal_class: goal === '' ? null : goal }).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          fetchFragment(host);
        });
        return;
      }
      if (btn.hasAttribute('data-bundle-finish')) {
        ensureFinishSheet(btn.getAttribute('data-bundle-finish'));
        return;
      }
      if (btn.hasAttribute('data-bundle-check')) return; // handled by bundle script
      if (btn.hasAttribute('data-tlx-assign-zone')) {
        /* H2: schedule an unscheduled due task into the dropped/chosen zone. */
        var assignMenu = btn.closest('details.pl-menu');
        if (assignMenu) assignMenu.removeAttribute('open');
        post('/plans/add', {
          task_ids: [parseInt(btn.getAttribute('data-task-id'), 10)],
          date: btn.getAttribute('data-date'),
          day_zone_id: parseInt(btn.getAttribute('data-zone-id'), 10) || null,
        }).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          var assignMsg = res.body.message || 'Saved.';
          fetchFragment(host).then(function () { toast(root, assignMsg); });
        });
        return;
      }
      var action = btn.getAttribute('data-action');
      if (!action || !btn.getAttribute('data-url')) return;
      if (action === 'task-toggle') {
        post(btn.getAttribute('data-url'), {}).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          var toggleEntry = res.body.entry || null;
          fetchFragment(host).then(function () { showEntryToast(toggleEntry); });
        });
        return;
      }
      if (action === 'done') {
        post(btn.getAttribute('data-url'), { execution_status: 'completed' }).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          var doneEntry = res.body.entry || null;
          fetchFragment(host).then(function () { showEntryToast(doneEntry); });
        });
        return;
      }
      if (action === 'timer') {
        post(btn.getAttribute('data-url'), {}).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          toast(root, 'Timer started.');
        });
        return;
      }
      if (action === 'carry' || action === 'pull') {
        post(btn.getAttribute('data-url'), {}).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          fetchFragment(host);
        });
        return;
      }
      if (action === 'cancel-item') {
        post(btn.getAttribute('data-url'), {}).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          fetchFragment(host);
        });
        return;
      }
      if (action === 'block') {
        patch(btn.getAttribute('data-url'), { state: btn.getAttribute('data-next') || 'block' }).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          fetchFragment(host);
        });
        return;
      }
      if (action === 'log') {
        var modal = root.querySelector('#tlxExecModal');
        if (modal) {
          modal.hidden = false;
          modal.setAttribute('data-url', btn.getAttribute('data-url'));
          modal.setAttribute('data-standalone', card ? card.getAttribute('data-standalone') : '1');
        }
        return;
      }
      if (btn.hasAttribute('data-toggle-time')) {
        var f = card ? card.querySelector('[data-time-form]') : null;
        if (f) f.hidden = !f.hidden;
      }
    });

    host.addEventListener('submit', function (e) {
      var form = e.target.closest ? e.target.closest('form[data-json],form[data-today-goal-form]') : null;
      if (!form) return;
      var root = host.querySelector('#tlxRoot');
      if (!root || !root.contains(form)) return;
      e.preventDefault();
      var data = {};
      new FormData(form).forEach(function (v, k) { if (k !== '_token' && k !== '_method') data[k] = v === '' ? null : v; });
      var method = (form.getAttribute('data-method') || 'POST').toUpperCase();
      fetch(form.action, {
        method: method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify(data),
        credentials: 'same-origin',
      })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (!j || !j.ok) { toast(root, 'Something went wrong. Please try again.'); return; }
          fetchFragment(host);
        })
        .catch(function () { toast(root, 'Something went wrong. Please try again.'); });
    });

    // Bundle finish save inside fragment: refetch tlx after close.
    document.addEventListener('click', function (e) {
      if (e.target && e.target.id === 'bundleFinishSave') {
        setTimeout(function () { NS.refresh(); }, 1200);
      }
      if (e.target && e.target.id === 'tlxExecCancel') {
        var m = document.getElementById('tlxExecModal');
        if (m) m.hidden = true;
      }
      if (e.target && e.target.id === 'tlxExecSave') {
        var modal = document.getElementById('tlxExecModal');
        var host = document.getElementById('tlxHost');
        var root = host ? host.querySelector('#tlxRoot') : null;
        if (!modal || !modal.getAttribute('data-url')) return;
        var minutesEl = document.getElementById('tlxMinutes');
        var qtyEl = document.getElementById('tlxQty');
        var noteEl = document.getElementById('tlxNote');
        var statusEl = document.getElementById('tlxStatus');
        var payload = {
          actual_minutes: minutesEl && minutesEl.value !== '' ? parseInt(minutesEl.value, 10) : null,
          actual_quantity: qtyEl && qtyEl.value !== '' ? parseFloat(qtyEl.value) : null,
          note: noteEl && noteEl.value !== '' ? noteEl.value : null,
        };
        if ((modal.getAttribute('data-standalone') || '1') === '1') payload.execution_status = statusEl ? statusEl.value : 'not_started';
        e.target.disabled = true;
        post(modal.getAttribute('data-url'), payload).then(function (res) {
          e.target.disabled = false;
          if (!res.body.ok) { if (root) toast(root, 'Something went wrong. Please try again.'); return; }
          modal.hidden = true;
          var execEntry = res.body.entry || null;
          var refreshed = NS.refresh();
          if (refreshed && refreshed.then) refreshed.then(function () { showEntryToast(execEntry); });
        }).catch(function () { e.target.disabled = false; });
      }
    });

    /* ══ P3: Now/Next actions + empty-state shortcuts ══ */
    host.addEventListener('click', function (e) {
      var root = host.querySelector('#tlxRoot');
      if (!root) return;
      var t = e.target.closest ? e.target.closest('[data-tlx-now-start],[data-tlx-now-done],[data-tlx-next-start],[data-tlx-timer-stop],[data-tlx-now-log],[data-tlx-now-carry],[data-tlx-goto-card],[data-tlx-empty-plan],[data-tlx-empty-log]') : null;
      if (!t || !root.contains(t)) return;
      var failMsg = 'Something went wrong. Please try again.';
      if (t.hasAttribute('data-tlx-now-start') || t.hasAttribute('data-tlx-next-start')) {
        post(t.getAttribute('data-url'), {}).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          toast(root, 'Timer started.');
          fetchFragment(host);
        });
        return;
      }
      if (t.hasAttribute('data-tlx-timer-stop')) {
        post(t.getAttribute('data-url'), {}).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          if (res.body.bundle_prompt && res.body.bundle_prompt.show) {
            ensureFinishSheet(res.body.bundle_prompt.plan_item_id);
          }
          fetchFragment(host);
        });
        return;
      }
      if (t.hasAttribute('data-tlx-now-done')) {
        post(t.getAttribute('data-url'), { execution_status: 'completed' }).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          var nowEntry = res.body.entry || null;
          fetchFragment(host).then(function () { showEntryToast(nowEntry); });
        });
        return;
      }
      if (t.hasAttribute('data-tlx-now-log')) {
        var modal = root.querySelector('#tlxExecModal');
        if (modal) {
          modal.hidden = false;
          modal.setAttribute('data-url', t.getAttribute('data-url'));
          var nowUrl = t.getAttribute('data-url') || '';
          var nowMatch = nowUrl.match(/(\d+)$/);
          var card = nowMatch ? root.querySelector('[data-item="' + nowMatch[1] + '"]') : null;
          modal.setAttribute('data-standalone', card ? card.getAttribute('data-standalone') : '1');
        }
        var menu = t.closest('details.tlx-menu');
        if (menu) menu.removeAttribute('open');
        return;
      }
      if (t.hasAttribute('data-tlx-now-carry')) {
        post(t.getAttribute('data-url'), {}).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          fetchFragment(host);
        });
        var menu2 = t.closest('details.tlx-menu');
        if (menu2) menu2.removeAttribute('open');
        return;
      }
      if (t.hasAttribute('data-tlx-goto-card')) {
        var sec = root.querySelector('[data-item="' + t.getAttribute('data-item') + '"]');
        if (sec && sec.scrollIntoView) { try { sec.scrollIntoView({ block: 'center' }); } catch (_) {} }
        var menu3 = t.closest('details.tlx-menu');
        if (menu3) menu3.removeAttribute('open');
        return;
      }
      if (t.hasAttribute('data-tlx-empty-plan')) {
        var add = root.querySelector('.pl-add-link');
        if (add) { add.click(); }
        else { var z = root.querySelector('#tlxZones'); if (z && z.scrollIntoView) z.scrollIntoView(); }
        return;
      }
      if (t.hasAttribute('data-tlx-empty-log')) {
        var gapBtn = root.querySelector('[data-tlx-gap-log], [data-toggle-form]');
        if (gapBtn) { gapBtn.click(); }
        return;
      }
    });

    /* ══ P3: close-day panel ══ */
    host.addEventListener('click', function (e) {
      var root = host.querySelector('#tlxRoot');
      if (!root) return;
      var openBtn = e.target.closest ? e.target.closest('#tlxCloseDayBtn,#tlxCloseBarOpen') : null;
      if (openBtn && root.contains(openBtn)) {
        var p = root.querySelector('#tlxClosePanel');
        if (p) p.hidden = false;
        var bar = root.querySelector('#tlxCloseBar');
        if (bar && openBtn.id === 'tlxCloseBarOpen') bar.hidden = true;
        return;
      }
      if (e.target.closest && e.target.closest('#tlxCloseBarHide')) {
        var bar2 = root.querySelector('#tlxCloseBar');
        if (bar2) bar2.hidden = true;
        try {
          var d = root.getAttribute('data-date');
          localStorage.setItem('tlx.closebar.dismiss.' + d, '1');
        } catch (_) {}
        return;
      }
      if (e.target.closest && e.target.closest('#tlxCloseCancel')) {
        var p2 = root.querySelector('#tlxClosePanel');
        if (p2) p2.hidden = true;
        return;
      }
      if (e.target.closest && e.target.closest('#tlxCloseAllTomorrow')) {
        root.querySelectorAll('[data-tlx-close-row]').forEach(function (row) {
          if (row.getAttribute('data-kind') === 'workout') return;
          var r = row.querySelector('input[value="tomorrow"]');
          if (r) r.checked = true;
        });
        return;
      }
      var gapBtn = e.target.closest ? e.target.closest('[data-tlx-gap-log]') : null;
      if (gapBtn && root.contains(gapBtn)) {
        var f = document.getElementById(gapBtn.getAttribute('data-tlx-gap-log'));
        if (f) f.hidden = !f.hidden;
        return;
      }
      var grpBtn = e.target.closest ? e.target.closest('[data-tlx-group-tomorrow]') : null;
      if (grpBtn && root.contains(grpBtn)) {
        var grp = grpBtn.closest('[data-tlx-close-group]');
        if (grp) {
          grp.querySelectorAll('[data-tlx-close-row]').forEach(function (row) {
            if (row.getAttribute('data-kind') === 'workout') return;
            var r = row.querySelector('input[value="tomorrow"]');
            if (r) r.checked = true;
          });
        }
        return;
      }
      if (e.target.closest && e.target.closest('#tlxCloseSave')) {
        tlxCloseSave(host, root, e.target.closest('#tlxCloseSave'));
      }
    });
  }

  /* P3: close-day submit: reflection + sleep first, then the batch. */
  function tlxCloseSave(host, root, btn) {
    var failMsg = 'Something went wrong. Please try again.';
    var err = root.querySelector('#tlxCloseError');
    if (err) err.hidden = true;
    btn.disabled = true;
    var panel = root.querySelector('#tlxClosePanel');
    var date = root.getAttribute('data-date');

    function saveReflection() {
      var ta = root.querySelector('#tlxReflection');
      if (!ta) return Promise.resolve();
      var note = ta.value.trim();
      if (!note) return Promise.resolve();
      if (note === (ta.getAttribute('data-original') || '')) return Promise.resolve();
      var rid = ta.getAttribute('data-reflection-id');
      if (rid) {
        return patch('/planner/day-logs/' + rid, { note: note });
      }
      return post('/planner/day-logs', {
        date: date, kind: 'journal', title: 'بازتاب روز', note: note,
      });
    }

    function saveSleep() {
      var inp = root.querySelector('#tlxSleep');
      if (!inp) return Promise.resolve();
      if (!inp.value) return Promise.resolve();
      if (inp.value === inp.getAttribute('data-logged')) return Promise.resolve();
      var parts = (inp.value || '').split(':');
      if (parts.length < 2) return Promise.resolve();
      var mins = parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
      var rid = inp.getAttribute('data-routine');
      return post('/planner/routines/' + rid + '/log?date=' + encodeURIComponent(date), { value: mins });
    }

    function saveBatch() {
      var items = [];
      root.querySelectorAll('[data-tlx-close-row]').forEach(function (row) {
        var checked = row.querySelector('input[type="radio"]:checked');
        if (!checked) return;
        var payload = { id: parseInt(row.getAttribute('data-id'), 10), action: checked.value };
        if (checked.value === 'today_zone') {
          var sel = row.querySelector('[data-tlx-zone]');
          payload.zone_id = sel ? parseInt(sel.value, 10) : null;
        }
        items.push(payload);
      });
      var saveBtn = panel ? panel.querySelector('#tlxCloseSave') : null;
      var url = saveBtn ? saveBtn.getAttribute('data-url') : null;
      if (!url) return Promise.resolve({ body: { ok: false, message: failMsg } });
      if (!items.length) return Promise.resolve({ body: { ok: true, applied: 0 } });
      return post(url, { items: items });
    }

    saveReflection()
      .then(saveSleep)
      .then(saveBatch)
      .then(function (res) {
        btn.disabled = false;
        if (!res.body.ok) {
          if (err) { err.textContent = res.body.message || failMsg; err.hidden = false; }
          return;
        }
        var p = root.querySelector('#tlxClosePanel');
        if (p) p.hidden = true;
        toast(root, 'روز بسته شد');
        fetchFragment(host);
      })
      .catch(function () {
        btn.disabled = false;
        if (err) { err.textContent = failMsg; err.hidden = false; }
      });
  }

  /* P3: evening close bar (20:00+, open items, dismissible per day). */
  function paintCloseBar() {
    var host = document.getElementById('tlxHost');
    var root = host ? host.querySelector('#tlxRoot') : null;
    if (!host || !root) return;
    var bar = root.querySelector('#tlxCloseBar');
    if (!bar) return;
    var open = root.querySelectorAll('[data-tlx-close-row]').length;
    if (!open) { bar.hidden = true; return; }
    if (new Date().getHours() < 20) { bar.hidden = true; return; }
    try {
      if (localStorage.getItem('tlx.closebar.dismiss.' + root.getAttribute('data-date')) === '1') { bar.hidden = true; return; }
    } catch (_) {}
    var panel = root.querySelector('#tlxClosePanel');
    bar.hidden = panel && !panel.hidden ? true : false;
  }

  /* P3: light now/next refresh every 60s + live timer tick. */
  setInterval(function () {
    var root = document.querySelector('#tlxRoot');
    if (!root || document.hidden) return;
    var host = document.getElementById('tlxHost');
    var url = host ? host.getAttribute('data-url') : null;
    if (!url) return;
    var date = root.getAttribute('data-date');
    fetch(url.replace(/\/fragment$/, '/nownext'), {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok || !j.html) return;
        var tmp = document.createElement('div');
        tmp.innerHTML = j.html;
        var fresh = tmp.querySelector('#tlxNowNext');
        var cur = root.querySelector('#tlxNowNext');
        if (fresh && cur) cur.replaceWith(fresh);
      })
      .catch(function () {});
  }, 60000);
  setInterval(function () {
    document.querySelectorAll('[data-tlx-elapsed]').forEach(function (el) {
      var base = parseInt(el.getAttribute('data-tlx-elapsed'), 10) || 0;
      if (!el._t0) el._t0 = Date.now();
      var s = base + Math.floor((Date.now() - el._t0) / 1000);
      var h = String(Math.floor(s / 3600)).padStart(2, '0');
      var m = String(Math.floor((s % 3600) / 60)).padStart(2, '0');
      var sec = String(s % 60).padStart(2, '0');
      el.textContent = h + ':' + m + ':' + sec;
    });
  }, 1000);
  document.addEventListener('visibilitychange', function () { paintCloseBar(); });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      bindDayLogSheet();
      bindHost();
    });
  } else {
    bindDayLogSheet();
    bindHost();
  }
})();
