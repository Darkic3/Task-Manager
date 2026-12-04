@once
@push('styles')
<style>
/* ── plans design tokens (single source; day + week views) ── */
:root {
    --pl-bg: #f8fafc;
    --pl-surface: #ffffff;
    --pl-soft: #f1f5f9;
    --pl-border: #e2e8f0;
    --pl-ink: #0f172a;
    --pl-sub: #475569;
    --pl-faint: #94a3b8;
    --pl-accent: #059669;
    --pl-accent-ink: #047857;
    --pl-accent-soft: #ecfdf5;
    --pl-accent-border: #a7f3d0;
    --pl-info: #0369a1;
    --pl-info-soft: #e0f2fe;
    --pl-violet: #6d28d9;
    --pl-violet-soft: #ede9fe;
    --pl-violet-border: #c4b5fd;
    --pl-warn: #92400e;
    --pl-warn-soft: #fffbeb;
    --pl-warn-border: #fde68a;
    --pl-leak-dot: #d9a441;
    --pl-ok-dot: #65a30d;
    --pl-radius: 14px;
    --pl-radius-sm: 10px;
    --pl-fs-title: 14px;
    --pl-fs-meta: 12px;
    --pl-fs-micro: 11px;
    --pl-tap: 44px;
}
.pl-wrap { background: var(--pl-bg); min-height: 100vh; }
.pl-inner { max-width: 760px; margin: 0 auto; padding: 16px 14px 110px; }
.pl-tnum { font-variant-numeric: tabular-nums; }
@media (prefers-reduced-motion: reduce) { * { animation: none !important; transition: none !important; } }

/* focus + touch */
.pl-wrap button:focus-visible, .pl-wrap a:focus-visible, .pl-wrap input:focus-visible,
.pl-wrap select:focus-visible, .pl-wrap textarea:focus-visible, .pl-wrap summary:focus-visible {
    outline: 2px solid var(--pl-accent); outline-offset: 2px;
}
.pl-tap { min-height: var(--pl-tap); min-width: var(--pl-tap); }

/* generic icon button */
.pl-ibtn {
    width: var(--pl-tap); height: var(--pl-tap);
    display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;
    border: 1px solid var(--pl-border); border-radius: 10px;
    background: var(--pl-surface); color: var(--pl-sub); font-size: 15px; cursor: pointer;
}
.pl-ibtn:hover { border-color: var(--pl-accent); color: var(--pl-accent); }
.pl-ibtn.is-on { border-color: var(--pl-accent); color: var(--pl-accent); background: var(--pl-accent-soft); }
.pl-ibtn:disabled { opacity: .45; cursor: default; }

/* text button */
.pl-tbtn { background: none; border: none; padding: 10px 4px; font-size: var(--pl-fs-meta); font-weight: 700; cursor: pointer; }
.pl-tbtn:active { opacity: .6; }

/* ── card ── */
.pl-card {
    background: var(--pl-surface); border: 1px solid var(--pl-border); border-radius: var(--pl-radius-sm);
    padding: 12px; display: flex; gap: 9px; align-items: flex-start;
}
.pl-card.is-done { background: #f0fdf4; border-color: #bbf7d0; }
.pl-card.is-done .pl-title { text-decoration: line-through; color: var(--pl-sub); }
.pl-card.is-unplanned { border-style: dashed; border-color: var(--pl-violet-border); }
.pl-card.is-ghost { background: var(--pl-soft); border-style: dashed; }
.pl-card.menu-open { position: relative; z-index: 50; }
.pl-card.is-busy { opacity: .55; pointer-events: none; }
.pl-card-main { flex: 1; min-width: 0; }
.pl-title { margin: 0; font-size: var(--pl-fs-title); font-weight: 800; color: var(--pl-ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pl-sub { font-size: var(--pl-fs-micro); color: var(--pl-violet); margin-top: 1px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pl-meta { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 6px; }
.pl-chip {
    font-size: var(--pl-fs-micro); font-weight: 700; color: var(--pl-sub); background: var(--pl-soft);
    border-radius: 12px; padding: 3px 9px; display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;
}
.pl-chip.info { color: var(--pl-info); background: var(--pl-info-soft); }
.pl-chip.warn { color: var(--pl-warn); background: var(--pl-warn-soft); }
.pl-chip.violet { color: var(--pl-violet); background: var(--pl-violet-soft); }
.pl-chip .dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.pl-actions { display: flex; gap: 6px; flex-shrink: 0; align-items: flex-start; }

/* ── ⋯ menu (native details) ── */
.pl-menu { position: relative; flex-shrink: 0; }
.pl-menu > summary { list-style: none; }
.pl-menu > summary::-webkit-details-marker { display: none; }
.pl-menu-list {
    position: absolute; inset-inline-end: 0; top: calc(100% + 6px); z-index: 1150;
    background: var(--pl-surface); border: 1px solid var(--pl-border); border-radius: 12px;
    box-shadow: 0 12px 32px rgba(15,23,42,.14); padding: 6px; min-width: 190px;
    display: flex; flex-direction: column;
}
.pl-menu-list button {
    display: flex; align-items: center; gap: 9px; width: 100%;
    background: none; border: none; border-radius: 8px; padding: 11px 10px;
    font-size: 13px; font-weight: 700; color: var(--pl-ink); cursor: pointer; text-align: start;
}
.pl-menu-list button:hover { background: var(--pl-soft); }
.pl-menu-list button.danger { color: #b45309; }

/* ── bottom-sheet on mobile / small modal on desktop ── */
.pl-sheet[hidden] { display: none; }
@media (max-width: 640px) {
    .pl-sheet:not([hidden]) {
        position: fixed; inset-inline: 0; bottom: 0; z-index: 1060;
        background: var(--pl-surface); border-radius: 18px 18px 0 0;
        box-shadow: 0 -12px 40px rgba(15,23,42,.22);
        max-height: 82vh; overflow-y: auto; padding: 14px 16px calc(20px + env(safe-area-inset-bottom));
        animation: plSheetUp .18s ease;
    }
    .pl-sheet:not([hidden])::before {
        content: ''; display: block; width: 40px; height: 4px; border-radius: 4px;
        background: var(--pl-border); margin: 0 auto 10px;
    }
    @keyframes plSheetUp { from { transform: translateY(24px); opacity: .6; } to { transform: none; opacity: 1; } }
}
@media (min-width: 641px) {
    .pl-sheet:not([hidden]) {
        position: fixed; inset: 0; z-index: 1060; display: flex;
        align-items: flex-start; justify-content: center; padding: 60px 14px;
        background: rgba(15,23,42,.5);
    }
    .pl-sheet-body {
        background: var(--pl-surface); border-radius: 16px; width: 100%; max-width: 480px;
        max-height: calc(100vh - 120px); overflow-y: auto; padding: 18px;
    }
}
.pl-field { margin-bottom: 12px; }
.pl-field > label { display: block; font-size: var(--pl-fs-meta); font-weight: 700; color: var(--pl-sub); margin-bottom: 5px; }
.pl-input, .pl-select {
    width: 100%; border: 1.5px solid var(--pl-border); border-radius: 9px;
    padding: 10px 12px; font-size: 14px; color: var(--pl-ink); background: var(--pl-surface);
}
.pl-input:focus, .pl-select:focus { outline: none; border-color: var(--pl-accent); box-shadow: 0 0 0 3px rgba(5,150,105,.14); }
.pl-input[type="time"], .pl-input[type="number"] { font-variant-numeric: tabular-nums; }
.pl-btn-primary {
    background: linear-gradient(135deg, #059669, #0d9488); border: none; color: #fff;
    border-radius: 9px; font-size: 13px; font-weight: 700; padding: 11px 20px; cursor: pointer;
    min-height: var(--pl-tap);
}
.pl-btn-ghost {
    background: var(--pl-surface); border: 1px solid var(--pl-border); color: var(--pl-sub);
    border-radius: 9px; font-size: 13px; font-weight: 700; padding: 11px 16px; cursor: pointer;
    min-height: var(--pl-tap);
}
.pl-hint { font-size: var(--pl-fs-micro); color: var(--pl-faint); margin: 4px 0 0; }
details.pl-more > summary { font-size: var(--pl-fs-meta); font-weight: 700; color: var(--pl-accent-ink); cursor: pointer; padding: 8px 0; }

/* ── FAB (mobile only) ── */
.pl-fab {
    position: fixed; inset-inline-end: 16px; bottom: calc(18px + env(safe-area-inset-bottom)); z-index: 1050;
    width: 56px; height: 56px; border-radius: 50%; border: none; cursor: pointer;
    background: linear-gradient(135deg, #059669, #0d9488); color: #fff; font-size: 26px; line-height: 1;
    box-shadow: 0 8px 24px rgba(5,150,105,.4); display: none; align-items: center; justify-content: center;
}
@media (max-width: 640px) { .pl-fab { display: inline-flex; } }

/* ── toast ── */
.pl-toast {
    position: fixed; bottom: calc(24px + env(safe-area-inset-bottom)); inset-inline: 0; z-index: 1200;
    display: flex; justify-content: center; pointer-events: none; padding: 0 16px;
}
.pl-toast span {
    background: #0f172a; color: #fff; font-size: 13px; font-weight: 600;
    border-radius: 12px; padding: 11px 18px; box-shadow: 0 8px 24px rgba(0,0,0,.25);
    max-width: 100%; animation: plToastIn .18s ease;
}
@keyframes plToastIn { from { transform: translateY(8px); opacity: 0; } to { transform: none; opacity: 1; } }

/* ── zone band ── */
.pl-zone { background: var(--pl-surface); border: 1px solid var(--pl-border); border-radius: var(--pl-radius); margin-bottom: 12px; }
[data-zone-drop].tl-over { outline: 2px dashed var(--pl-accent); outline-offset: -2px; background: var(--pl-accent-soft); }
.pl-zone-head { padding: 10px 14px; border-bottom: 1px solid var(--pl-border); border-radius: var(--pl-radius) var(--pl-radius) 0 0; }
.pl-zone-head .row1 { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.pl-zone-head .zname { font-size: 13.5px; font-weight: 800; color: var(--pl-ink); }
.pl-zone-head .ztime { font-size: var(--pl-fs-micro); color: var(--pl-sub); font-weight: 700; }
.pl-zone-head .zcap { margin-inline-start: auto; font-size: var(--pl-fs-micro); color: var(--pl-sub); font-weight: 600; }
.pl-zone-bar { height: 4px; background: rgba(15,23,42,.08); border-radius: 4px; margin-top: 8px; overflow: hidden; }
.pl-zone-bar > i { display: block; height: 100%; border-radius: 4px; background: var(--pl-accent); }
.pl-zone-body { padding: 10px; display: flex; flex-direction: column; gap: 8px; }
.pl-add-link { background: none; border: none; color: var(--pl-accent-ink); font-size: var(--pl-fs-meta); font-weight: 700; cursor: pointer; padding: 10px 2px; text-align: start; }
.pl-empty { font-size: var(--pl-fs-meta); color: var(--pl-faint); padding: 2px 2px 4px; }

/* goal dots + chips */
.pl-dot { width: 9px; height: 9px; border-radius: 50%; display: inline-block; flex-shrink: 0; }
.pl-goalchips { display: flex; gap: 5px; margin-top: 7px; flex-wrap: wrap; }
.pl-goal { font-size: var(--pl-fs-micro); font-weight: 700; border-radius: 12px; padding: 6px 12px; cursor: pointer; background: var(--pl-surface); border: 1px solid var(--pl-border); color: var(--pl-sub); min-height: 36px; }
.pl-goal.is-on { border-color: var(--pl-accent); background: var(--pl-accent-soft); color: var(--pl-accent-ink); }

/* ── day hero (timeline) ── */
.tl-hero { background: radial-gradient(220px 160px at 100% 0%, rgba(255,255,255,.16), transparent 70%), radial-gradient(200px 150px at 0% 115%, rgba(255,255,255,.10), transparent 70%), linear-gradient(135deg, #059669 0%, #0d9488 55%, #0891b2 100%); border-radius: 18px; padding: 18px 18px 14px; margin-bottom: 14px; color: #fff; position: relative; box-shadow: 0 10px 24px rgba(5,150,105,.28); }
.tl-hero-top { display: flex; align-items: flex-start; gap: 12px; position: relative; z-index: 1; }
.tl-hero-ico { width: 46px; height: 46px; flex: none; display: grid; place-items: center; font-size: 22px; background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.28); border-radius: 14px; }
.tl-hero-txt { min-width: 0; flex: 1; }
.tl-hero-eyebrow { margin: 0; font-size: 11px; font-weight: 800; opacity: .85; }
.tl-hero-title { margin: 2px 0 0; font-size: 19px; font-weight: 800; line-height: 1.5; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
html[dir="rtl"] .tl-hero-title { line-height: 1.9; }
.tl-hero-sub { margin: 4px 0 0; font-size: 12.5px; opacity: .92; font-weight: 500; }
.tl-hero-sub b { font-variant-numeric: tabular-nums; }
.tl-hero-jalali { margin: 2px 0 0; font-size: 11.5px; opacity: .8; font-weight: 600; }
.tl-today-badge { flex: none; font-size: 10.5px; font-weight: 800; background: #fef08a; color: #713f12; border-radius: 20px; padding: 4px 12px; }
.tl-progress { position: relative; z-index: 1; height: 8px; background: rgba(255,255,255,.22); border-radius: 99px; margin-top: 12px; overflow: hidden; }
.tl-progress > i { display: block; height: 100%; border-radius: 99px; background: linear-gradient(90deg, #fef08a, #fde68a); transition: width .4s ease; }
.tl-hero-nav { position: relative; z-index: 1; display: flex; align-items: center; gap: 8px; margin-top: 12px; flex-wrap: wrap; }
.tl-nav-group { display: flex; gap: 6px; flex-wrap: wrap; }
.tl-nav-btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 13px; border-radius: 10px; font-size: 12.5px; font-weight: 700; color: #fff; text-decoration: none; background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.3); cursor: pointer; white-space: nowrap; }
.tl-nav-btn:hover { background: rgba(255,255,255,.28); color: #fff; }
.tl-nav-btn.solid { background: #fff; color: #047857; border-color: #fff; }
.tl-hero-nav .pl-menu { margin-inline-start: auto; }
.tl-hero-nav .pl-menu > summary { list-style: none; }
@media (max-width: 560px) { .tl-nav-btn span { display: none; } .tl-nav-btn { padding: 8px 12px; font-size: 15px; } }

/* ── notices + empty state ── */
.tl-notice { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; border-radius: 14px; padding: 11px 14px; margin-bottom: 12px; font-size: 12.5px; font-weight: 600; line-height: 1.8; }
.tl-notice.warn { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; }
.tl-notice.rest { background: #f0fdf4; border: 1px solid #bbf7d0; color: #065f46; }
.tl-notice-ico { flex: none; width: 28px; height: 28px; display: grid; place-items: center; border-radius: 9px; background: #fef3c7; font-size: 15px; }
.tl-notice.rest .tl-notice-ico { background: #dcfce7; }
.tl-notice a.tl-notice-btn, .tl-notice button.tl-notice-btn { margin-inline-start: auto; font-weight: 800; font-size: 12px; font-family: inherit; cursor: pointer; color: #b45309; text-decoration: none; border: 1px solid #fcd34d; border-radius: 9px; padding: 7px 14px; background: #fff; }
.tl-notice a.tl-notice-btn:hover, .tl-notice button.tl-notice-btn:hover { background: #fef3c7; }
.tl-notice.rest a.tl-notice-btn, .tl-notice.rest button.tl-notice-btn { color: #047857; border-color: #a7f3d0; }
.tl-notice.rest a.tl-notice-btn:hover, .tl-notice.rest button.tl-notice-btn:hover { background: #dcfce7; }
.tl-notice form { margin-inline-start: auto; display: inline-flex; }
.tl-notice form.tl-notice-inline { margin-inline-start: 0; }
.tl-empty { background: var(--pl-surface); border: 1.5px dashed var(--pl-border); border-radius: 18px; padding: 30px 20px; text-align: center; display: flex; flex-direction: column; align-items: center; gap: 6px; }
.tl-empty-ico { font-size: 34px; }
.tl-empty-title { margin: 6px 0 0; font-size: 13.5px; font-weight: 800; color: var(--pl-ink); }
.tl-empty-sub { margin: 0 0 10px; font-size: 12px; color: var(--pl-sub); max-width: 420px; }
html[dir="rtl"] .tl-empty-title, html[dir="rtl"] .tl-notice { line-height: 1.9; }

/* ── day context cards (goal + today): one visual family ── */
.tl-ctx { background: var(--pl-surface); border: 1px solid var(--pl-border); border-radius: 18px; margin-bottom: 12px; overflow: hidden; }
.tl-ctx-head { display: flex; align-items: center; gap: 10px; padding: 12px 14px; }
.tl-ctx-head + .tl-ctx-body { border-top: 1px solid var(--pl-border); }
.tl-ctx-ico { width: 38px; height: 38px; flex: none; display: grid; place-items: center; font-size: 19px; border-radius: 12px; background: var(--pl-accent-soft); border: 1px solid var(--pl-accent-border); }
.tl-ctx-ico.amber { background: #fef9c3; border-color: #fde68a; }
.tl-ctx-txt { min-width: 0; flex: 1; }
.tl-ctx-title { margin: 0; font-size: 13.5px; font-weight: 800; color: var(--pl-ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
html[dir="rtl"] .tl-ctx-title { line-height: 1.9; }
.tl-ctx-sub { margin: 1px 0 0; font-size: 11.5px; font-weight: 600; color: var(--pl-faint); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.tl-ctx-act { flex: none; display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 800; color: var(--pl-accent-ink); text-decoration: none; background: var(--pl-accent-soft); border: 1px solid var(--pl-accent-border); border-radius: 10px; padding: 8px 12px; }
.tl-ctx-act:hover { background: #d1fae5; color: var(--pl-accent-ink); }
.tl-ctx-body { padding: 12px 14px 14px; display: grid; gap: 12px; }
.tl-ctx-sec { display: grid; gap: 6px; }
.tl-ctx-sec + .tl-ctx-sec { border-top: 1px dashed var(--pl-border); padding-top: 12px; }
.tl-ctx-cap { margin: 0; font-size: 11.5px; font-weight: 800; color: var(--pl-sub); }
.tl-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.tl-stat { background: var(--pl-soft); border: 1px solid var(--pl-border); border-radius: 12px; padding: 8px 6px; text-align: center; min-width: 0; }
.tl-stat b { display: block; font-size: 16px; font-weight: 800; color: var(--pl-ink); font-variant-numeric: tabular-nums; line-height: 1.4; }
.tl-stat span { font-size: 11px; font-weight: 700; color: var(--pl-sub); }
.tl-mrow-top { display: flex; align-items: baseline; gap: 8px; font-size: 12.5px; flex-wrap: wrap; }
.tl-mname { font-weight: 800; color: var(--pl-ink); }
.tl-mval { font-weight: 800; color: var(--pl-ink); font-variant-numeric: tabular-nums; }
.tl-mtgt { color: var(--pl-sub); font-variant-numeric: tabular-nums; }
.tl-mmsg { margin-inline-start: auto; color: var(--pl-sub); font-weight: 700; }
.tl-mbar { position: relative; height: 8px; background: var(--pl-soft); border-radius: 99px; margin-top: 6px; }
.tl-mbar > i { position: absolute; inset-inline-start: 0; top: 0; bottom: 0; border-radius: 99px; background: var(--pl-accent); }
.tl-mbar > u { position: absolute; top: -2px; bottom: -2px; width: 2px; text-decoration: none; }
.tl-mavg { margin: 3px 0 0; font-size: 11.5px; color: var(--pl-faint); font-variant-numeric: tabular-nums; }
.tl-share { margin: 0; font-size: 12px; color: var(--pl-sub); line-height: 1.9; }
.tl-share strong { color: var(--pl-ink); font-variant-numeric: tabular-nums; }
.tl-ctx-empty { border: 1.5px dashed var(--pl-border); border-radius: 14px; padding: 16px 14px; text-align: center; display: grid; gap: 4px; justify-items: center; }
.tl-ctx-empty .e-ico { font-size: 26px; }
.tl-ctx-empty p { margin: 0; font-size: 12.5px; color: var(--pl-sub); font-weight: 600; max-width: 420px; }
details.tl-details { border: 1px solid var(--pl-border); border-radius: 12px; background: var(--pl-soft); }
details.tl-details > summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: 8px; padding: 10px 12px; font-size: 12.5px; font-weight: 800; color: var(--pl-accent-ink); }
details.tl-details > summary::-webkit-details-marker { display: none; }
details.tl-details > summary::before { content: '▸'; color: var(--pl-faint); font-size: 12px; transition: transform .15s; }
html[dir="rtl"] details.tl-details > summary::before { content: '◂'; }
details.tl-details[open] > summary::before { transform: rotate(90deg); }
html[dir="rtl"] details.tl-details[open] > summary::before { transform: rotate(-90deg); }
details.tl-details > summary:hover { background: var(--pl-accent-soft); border-radius: 12px; }
details.tl-details[open] > summary { border-bottom: 1px solid var(--pl-border); border-radius: 12px 12px 0 0; }
.tl-details-body { padding: 12px; background: var(--pl-surface); border-radius: 0 0 12px 12px; }
.tl-form-grid { display: flex; gap: 8px; flex-wrap: wrap; align-items: flex-end; }
.tl-form-grid label { font-size: 11.5px; font-weight: 700; color: var(--pl-sub); display: grid; gap: 4px; }
.tl-form-hint { margin: 6px 0 0; font-size: 11px; color: var(--pl-faint); }
table.tl-lv { width: 100%; font-size: 12.5px; border-collapse: collapse; }
table.tl-lv th { color: var(--pl-faint); font-size: 11.5px; padding: 4px 6px; text-align: start; }
table.tl-lv td { padding: 4px 6px; }
table.tl-lv input[type="number"] { width: 100%; min-width: 64px; padding: 8px; border: 1.5px solid var(--pl-border); border-radius: 9px; font-size: 13px; font-variant-numeric: tabular-nums; }
table.tl-lv input[type="number"]:focus { outline: none; border-color: var(--pl-accent); box-shadow: 0 0 0 3px rgba(5,150,105,.14); }
.tl-btn-row { display: flex; gap: 8px; margin-top: 10px; flex-wrap: wrap; }
.tl-prow { display: flex; align-items: center; gap: 8px; font-size: 12px; color: var(--pl-sub); padding: 4px 0; }
</style>
@endpush
@endonce
