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
        document.dispatchEvent(new CustomEvent('tlx:changed', { detail: { date: j.date } }));
      })
      .catch(function () {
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

  function bindHost() {
    var host = document.getElementById('tlxHost');
    if (!host) return;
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

    // Delegate fragment actions: same endpoints as the day page, then refetch only the fragment.
    host.addEventListener('click', function (e) {
      var root = host.querySelector('#tlxRoot');
      var btn = e.target.closest ? e.target.closest('[data-action],[data-goal],[data-toggle-time],[data-bundle-finish],[data-bundle-check]') : null;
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
      var action = btn.getAttribute('data-action');
      if (!action || !btn.getAttribute('data-url')) return;
      if (action === 'done') {
        post(btn.getAttribute('data-url'), { execution_status: 'completed' }).then(function (res) {
          if (!res.body.ok) { toast(root, failMsg); return; }
          fetchFragment(host);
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
        var payload = {
          actual_minutes: document.getElementById('tlxMinutes').value === '' ? null : parseInt(document.getElementById('tlxMinutes').value, 10),
          actual_quantity: document.getElementById('tlxQty').value === '' ? null : parseFloat(document.getElementById('tlxQty').value),
          note: document.getElementById('tlxNote').value === '' ? null : document.getElementById('tlxNote').value,
        };
        if ((modal.getAttribute('data-standalone') || '1') === '1') payload.execution_status = document.getElementById('tlxStatus').value;
        e.target.disabled = true;
        post(modal.getAttribute('data-url'), payload).then(function (res) {
          e.target.disabled = false;
          if (!res.body.ok) { if (root) toast(root, 'Something went wrong. Please try again.'); return; }
          modal.hidden = true;
          NS.refresh();
        }).catch(function () { e.target.disabled = false; });
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindHost);
  } else {
    bindHost();
  }
})();
