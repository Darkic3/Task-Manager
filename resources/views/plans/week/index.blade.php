@extends('layouts.app')

@section('title', __('Weekly Planning'))

@include('plans._ui')

@push('styles')
<style>
.main-content { padding: 18px 20px 60px; background: #f8fafc; min-height: 100vh; max-width: 100%; overflow-x: clip; box-sizing: border-box; }
@media(max-width:720px){ .main-content{ padding: 12px 12px 96px; } }
/* Kill page-level horizontal scroll on this page (board fits, nothing should push main wider) */
main { overflow-x: clip !important; }

/* ── Hero ── */
.pe-hero {
    background: linear-gradient(135deg, #059669 0%, #0d9488 55%, #0891b2 100%);
    border-radius: 16px; padding: 20px 24px; margin-bottom: 16px;
    position: relative; overflow: hidden; color: #fff;
    box-shadow: 0 8px 20px rgba(5,150,105,.25);
}
.pe-hero::before {
    content: ''; position: absolute; top: -50px; inset-inline-end: -30px;
    width: 190px; height: 190px; background: rgba(255,255,255,.12); border-radius: 50%;
}
.pe-hero::after {
    content: ''; position: absolute; bottom: -60px; inset-inline-end: 130px;
    width: 130px; height: 130px; background: rgba(255,255,255,.08); border-radius: 50%;
}
.pe-hero-top { display: flex; align-items: center; gap: 14px; position: relative; z-index: 1; flex-wrap: wrap; }
.pe-hero-ico {
    width: 48px; height: 48px; border-radius: 14px; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center; font-size: 22px;
    background: rgba(255,255,255,.18); border: 1px solid rgba(255,255,255,.25);
}
.pe-hero-title { font-weight: 800; font-size: 20px; margin: 0; line-height: 1.4; }
.pe-hero-sub { font-size: 12.5px; opacity: .88; margin: 2px 0 0; font-weight: 500; line-height: 1.7; }
.pe-hero-week {
    display: flex; align-items: center; gap: 10px 14px; flex-wrap: wrap;
    margin-top: 14px; position: relative; z-index: 1;
    background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.2);
    border-radius: 12px; padding: 10px 14px;
}
.pe-hero-range { display: flex; align-items: center; gap: 8px; font-size: 14px; font-weight: 800; font-variant-numeric: tabular-nums; }
.pe-week-badge {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .6px;
    background: #fef08a; color: #713f12; border-radius: 20px; padding: 3px 12px;
    font-variant-numeric: tabular-nums;
}
.pe-hero-nav { display: flex; gap: 6px; margin-inline-start: auto; flex-wrap: wrap; }
.pe-glass-btn {
    padding: 8px 13px; border-radius: 8px; font-size: 12px; font-weight: 700;
    color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 5px;
    background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.3); white-space: nowrap;
    min-height: 36px;
}
.pe-glass-btn:hover { background: rgba(255,255,255,.28); color: #fff; }
.pe-glass-btn.solid { background: #fff; color: #047857; border-color: #fff; }
@media(max-width:720px){
    .pe-hero{ padding: 16px; border-radius: 14px; }
    .pe-hero-ico{ width: 42px; height: 42px; font-size: 19px; }
    .pe-hero-title{ font-size: 17px; }
    .pe-hero-week{ padding: 8px 10px; }
    .pe-hero-nav{ margin-inline-start: 0; width: 100%; }
    .pe-hero-nav .pe-glass-btn{ flex: 1 1 auto; justify-content: center; min-height: 44px; font-size: 12.5px; }
}

/* ── Expectations strip ── */
.pe-exp-strip {
    display: flex; gap: 8px; overflow-x: auto; padding-bottom: 6px; margin-bottom: 14px;
    scrollbar-width: thin;
}
.pe-exp-chip {
    flex-shrink: 0; background: white; border: 1px solid #e2e8f0; border-radius: 11px;
    padding: 7px 13px; font-size: 12px; color: #334155; display: flex; align-items: center; gap: 8px;
}
.pe-exp-chip strong { font-weight: 800; color: #0f172a; }
.pe-exp-chip .u { color: #94a3b8; font-weight: 600; }
.pe-exp-manage {
    flex-shrink: 0; display: inline-flex; align-items: center; gap: 6px;
    border: 1.5px dashed #94a3b8; border-radius: 11px; padding: 7px 13px;
    font-size: 12px; font-weight: 700; color: #059669; text-decoration: none; background: transparent;
}
.pe-exp-manage:hover { border-color: #059669; background: #ecfdf5; }

/* ── Week strip: jump to any day, load at a glance ── */
.pw-jump {
    display: flex; gap: 8px; margin-bottom: 12px;
}
.pw-jump a {
    flex: 1 1 0; min-width: 0; text-decoration: none;
    background: #fff; border: 1px solid #e2e8f0; border-radius: 14px;
    padding: 8px 6px 7px; display: flex; flex-direction: column; align-items: center; gap: 1px;
    color: #475569; transition: border-color .12s, box-shadow .12s, transform .12s;
    font-variant-numeric: tabular-nums;
}
.pw-jump a:hover { border-color: #6ee7b7; box-shadow: 0 2px 10px rgba(5,150,105,.14); transform: translateY(-1px); }
.pw-jump-dow {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: .4px;
    color: #94a3b8; white-space: nowrap; max-width: 100%; overflow: hidden; text-overflow: ellipsis;
}
.pw-jump-date { font-size: 17px; font-weight: 800; color: #0f172a; line-height: 1.25; }
.pw-jump-n {
    font-size: 10px; font-weight: 800; color: #64748b; background: #f1f5f9;
    border-radius: 12px; padding: 1px 9px; margin-top: 3px; font-variant-numeric: tabular-nums;
}
.pw-jump a.is-today {
    background: linear-gradient(135deg, #059669, #0d9488); border-color: #059669; color: #fff;
    box-shadow: 0 4px 14px rgba(5,150,105,.32);
}
.pw-jump a.is-today .pw-jump-dow, .pw-jump a.is-today .pw-jump-date { color: #fff; }
.pw-jump a.is-today .pw-jump-n { background: rgba(255,255,255,.22); color: #fff; }
.pw-jump a.is-active { border-color: #059669; box-shadow: 0 0 0 2px rgba(5,150,105,.3); }
.pw-jump a.is-today.is-active { box-shadow: 0 0 0 2px rgba(5,150,105,.55), 0 4px 14px rgba(5,150,105,.32); }
.pw-jump a:focus-visible { outline: 2px solid #059669; outline-offset: 2px; }

/* ── Board ── */
.pw-board {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 10px;
    width: 100%; max-width: 100%; overflow-x: visible; padding-bottom: 10px;
}
/* Very wide screens: classic 7-day strip, still fitting (no page scroll) */
@media (min-width: 1700px) {
    .pw-board { grid-template-columns: repeat(7, minmax(0, 1fr)); }
}
@media (max-width: 1199px) {
    .pw-day { scroll-margin-top: 8px; }
}
.pw-day {
    background: white; border: 1px solid #e2e8f0; border-radius: 14px;
    min-width: 0; max-width: 100%;
    display: flex; flex-direction: column; max-height: 70vh;
}
.pw-day.is-today { border-color: #059669; box-shadow: 0 0 0 2px rgba(5,150,105,.25); }
/* Page-level containment: flex row (.content) must be allowed to shrink,
   otherwise any wide child pushes the whole page wider, footer drifts
   to one side and a horizontal scrollbar appears. */
.content { min-width: 0 !important; }
main { overflow-x: clip !important; min-width: 0; }
footer { max-width: 100%; overflow-x: clip; }
.pw-day-head {
    padding: 10px 12px; border-bottom: 1px solid #f1f5f9;
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap; min-width: 0;
    position: sticky; top: 0; background: white; border-radius: 14px 14px 0 0; z-index: 1;
}
.pw-day.is-today .pw-day-head { background: #ecfdf5; }
.pw-day-name { font-size: 13px; font-weight: 800; color: #0f172a; }
.pw-day-date { font-size: 11px; color: #94a3b8; font-weight: 600; font-variant-numeric: tabular-nums; }
.pw-day-count {
    margin-inline-start: auto; background: #f1f5f9; color: #475569;
    font-size: 11px; font-weight: 800; border-radius: 20px; padding: 1px 9px;
    font-variant-numeric: tabular-nums;
}
.pw-day.is-today .pw-day-count { background: #059669; color: #fff; }
.pw-today-dot {
    font-size: 10px; font-weight: 800; color: #047857; background: #d1fae5;
    border-radius: 20px; padding: 2px 10px; white-space: nowrap;
}
.pw-day-body { padding: 8px; overflow-y: auto; display: flex; flex-direction: column; gap: 10px; min-width: 0; }
.pw-day-body::-webkit-scrollbar { width: 6px; }
.pw-day-foot { padding: 8px; border-top: 1px solid #f8fafc; display: flex; gap: 6px; min-width: 0; }
.pw-item, .pw-item-main { min-width: 0; }
.pw-day-body::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 3px; }
.pw-group-lbl {
    display: flex; align-items: center; gap: 6px;
    font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .5px;
    color: #94a3b8; margin: 2px 2px 5px;
}
.pw-group-lbl i { font-size: 12px; }
.pw-drop {
    display: flex; flex-direction: column; gap: 6px; min-height: 34px;
    border-radius: 9px; padding: 3px; transition: background .12s, outline .12s;
}
.pw-drop.drag-over { background: #ecfdf5; outline: 2px dashed #059669; outline-offset: -2px; }
.pw-add-btn {
    flex: 1; min-width: 0; border: 1px dashed #cbd5e1; background: transparent; border-radius: 8px;
    font-size: 11.5px; font-weight: 700; color: #64748b; padding: 6px 4px; cursor: pointer;
    display: inline-flex; align-items: center; justify-content: center; gap: 4px;
    min-height: 36px; overflow: hidden; white-space: nowrap;
}
.pw-add-btn i { flex-shrink: 0; }
.pw-add-btn:hover { border-color: #059669; color: #059669; background: #ecfdf5; }
.pw-day-add {
    margin-inline-start: auto; width: 34px; height: 34px; border-radius: 50%;
    border: none; background: linear-gradient(135deg,#059669,#0d9488); color: #fff;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 15px; cursor: pointer; flex-shrink: 0;
    box-shadow: 0 2px 8px rgba(5,150,105,.3);
}
.pw-day-add:hover { filter: brightness(1.08); }
.pw-day-add:focus-visible { outline: 2px solid #059669; outline-offset: 2px; }
@media(max-width:720px){ .pw-day-add { width: 40px; height: 40px; font-size: 17px; } }
@media(max-width:720px){
    .pw-day-foot{ padding: 10px; }
    .pw-add-btn{ min-height: 44px; font-size: 12.5px; }
}

/* ── Item card ── */
.pw-item {
    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;
    padding: 8px 9px; display: flex; gap: 7px; align-items: flex-start;
    cursor: grab; transition: box-shadow .12s, opacity .12s;
}
.pw-item:active { cursor: grabbing; }
.pw-item.dragging { opacity: .45; }
.pw-item.is-done { opacity: .62; }
.pw-item.is-done .pw-item-title { text-decoration: line-through; }
.pw-grip { color: #cbd5e1; font-size: 13px; cursor: grab; flex-shrink: 0; margin-top: 1px; padding: 2px; }
.pw-item-main { flex: 1; min-width: 0; }
.pw-item-title { font-size: 12.5px; font-weight: 700; color: #0f172a; margin: 0 0 4px; line-height: 1.5; overflow-wrap: anywhere; }
.pw-item-meta { display: flex; flex-wrap: wrap; gap: 4px; font-variant-numeric: tabular-nums; }
.pw-chip {
    font-size: 10px; font-weight: 700; color: #475569; background: #eef2f7;
    border-radius: 12px; padding: 2px 8px; display: inline-flex; align-items: center; gap: 3px;
    max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    font-variant-numeric: tabular-nums;
}
.pw-chip.project { background: #ede9fe; color: #5b21b6; }
.pw-chip.task { background: #dbeafe; color: #1d4ed8; }
.pw-chip.standalone { background: #fef3c7; color: #92400e; }
.pw-chip.done { background: #dcfce7; color: #15803d; }
.pw-item-actions { display: flex; flex-direction: column; gap: 3px; flex-shrink: 0; }
.pw-mini-btn {
    width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid #e2e8f0; border-radius: 6px; background: white; color: #94a3b8;
    font-size: 12px; cursor: pointer;
}
.pw-mini-btn:hover { border-color: #059669; color: #059669; }
.pw-mini-btn.danger:hover { border-color: #fca5a5; color: #dc2626; }
.pw-mini-btn:focus-visible, .pw-add-btn:focus-visible, .pw-day-toggle:focus-visible, .pw-jump a:focus-visible { outline: 2px solid #059669; outline-offset: 2px; }
.pw-day-toggle { display: none; margin-inline-start: auto; border: 1px solid #e2e8f0; background: #fff; border-radius: 8px; width: 40px; height: 40px; font-size: 15px; color: #475569; cursor: pointer; flex-shrink: 0; }

/* ── Mobile: single column accordion, today open ── */
@media (max-width: 720px) {
    .pw-board { display: flex; flex-direction: column; overflow-x: visible; }
    .pw-jump {
        position: sticky; top: 0; z-index: 5; background: #f8fafc;
        padding: 6px 2px 10px; margin: 0 -2px 6px; overflow-x: auto;
        scroll-snap-type: x proximity; scrollbar-width: none;
    }
    .pw-jump::-webkit-scrollbar { display: none; }
    .pw-jump a { flex: 0 0 auto; min-width: 72px; scroll-snap-align: start; padding: 8px 10px 7px; }
    .pw-day { scroll-margin-top: 96px; }
    .pw-day { min-width: 0; max-height: none; }
    .pw-day-head { padding: 12px; position: sticky; top: 0; }
    .pw-day-body { padding: 10px; }
    .pw-day-toggle { display: inline-flex; align-items: center; justify-content: center; min-width: 44px; min-height: 44px; }
    .pw-day.is-collapsed .pw-day-body, .pw-day.is-collapsed .pw-day-foot { display: none; }
    .pw-day.is-collapsed .pw-day-toggle i { transform: rotate(-90deg); }
    .pw-day-toggle i { transition: transform .15s ease; display: inline-flex; }
    .pw-item { padding: 10px 11px; }
    .pw-item-title { font-size: 13.5px; }
    .pw-grip { font-size: 16px; padding: 8px 4px; }
    .pw-mini-btn { width: 40px; height: 40px; font-size: 14px; }
    .pw-group-lbl { font-size: 11.5px; margin: 6px 2px; }
    .pw-drop { min-height: 44px; }
}

/* ── Empty plan ── */
.pe-empty {
    background: white; border: 1.5px dashed #cbd5e1; border-radius: 14px;
    padding: 34px 16px; text-align: center; color: #94a3b8; font-size: 13px; margin-bottom: 16px;
}
.pe-empty .pe-empty-ico {
    width: 56px; height: 56px; margin: 0 auto 10px; border-radius: 18px;
    background: linear-gradient(135deg, #ecfdf5, #ccfbf1);
    display: flex; align-items: center; justify-content: center;
    font-size: 26px; color: #059669;
}

/* ── Modal ── */
.pw-modal-backdrop {
    position: fixed; inset: 0; background: rgba(15,23,42,.5); z-index: 1050;
    display: flex; align-items: flex-start; justify-content: center;
    padding: 40px 14px; overflow-y: auto;
}
.pw-modal-backdrop[hidden] { display: none; }
.pw-modal {
    background: white; border-radius: 16px; width: 100%; max-width: 520px;
    box-shadow: 0 24px 60px -12px rgba(15,23,42,.4); overflow: hidden;
    animation: pwPop .16s ease;
}
@keyframes pwPop { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: none; } }
/* Mobile: bottom sheet */
@media (max-width: 720px) {
    .pw-modal-backdrop { align-items: flex-end; padding: 0; }
    .pw-modal {
        border-radius: 20px 20px 0 0; max-width: 100%;
        max-height: 92dvh; overflow-y: auto;
        animation: pwSheet .2s ease;
    }
    .pw-modal-body { padding: 16px 16px 28px; }
    .cu-input, .cu-select { font-size: 16px; padding: 10px 12px; }
    .pw-mode-tab { padding: 10px 7px; font-size: 13px; }
}
@keyframes pwSheet { from { opacity: .4; transform: translateY(24px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) {
    .pw-modal, .pw-item, .pw-drop, .pw-day-toggle i { animation: none; transition: none; }
}
.pw-modal-head {
    padding: 13px 18px; background: linear-gradient(135deg, #f0fdf4, #ecfeff);
    border-bottom: 1px solid #e2e8f0; font-size: 14px; font-weight: 800; color: #0f172a;
    display: flex; align-items: center; gap: 8px;
}
.pw-modal-head i { color: #059669; }
.pw-modal-head button { margin-inline-start: auto; border: none; background: none; font-size: 16px; color: #94a3b8; cursor: pointer; min-width: 44px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; }
.pw-modal-head { position: sticky; top: 0; z-index: 2; }
.pw-modal-foot { position: sticky; bottom: 0; background: #fff; border-top: 1px solid #e2e8f0; padding: 12px 18px calc(12px + env(safe-area-inset-bottom)); display: flex; justify-content: flex-end; gap: 8px; }
.pw-form-error { display: flex; align-items: center; gap: 8px; background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 10px; padding: 10px 12px; font-size: 12.5px; font-weight: 700; color: #334155; margin-top: 12px; }
.pw-form-error[hidden] { display: none; }
.pw-form-error button { margin-inline-start: auto; border: 1px solid #cbd5e1; background: #fff; border-radius: 8px; padding: 8px 14px; min-height: 44px; font-size: 12.5px; font-weight: 800; color: #0f172a; cursor: pointer; }
.pw-save-spinner { width: 14px; height: 14px; border: 2px solid rgba(255,255,255,.4); border-top-color: #fff; border-radius: 50%; display: inline-block; animation: pwSpin .7s linear infinite; vertical-align: -2px; }
@keyframes pwSpin { to { transform: rotate(360deg); } }
.pw-skel { border: 1px solid #e2e8f0; border-radius: 9px; padding: 8px 11px; font-size: 12px; color: #94a3b8; background: linear-gradient(90deg,#f8fafc 25%,#eef2f7 50%,#f8fafc 75%); background-size: 200% 100%; animation: pwSkel 1.2s ease infinite; }
@keyframes pwSkel { to { background-position: -200% 0; } }
#pwSave:disabled { opacity: .65; cursor: wait; }
.pw-modal:focus-visible, .pw-save-spinner { outline: none; }
.pw-modal-head button:focus-visible, #pwSave:focus-visible, .pw-form-error button:focus-visible { outline: 2px solid #059669; outline-offset: 2px; }
.pw-modal-body { padding: 18px; }
.pw-mode-tabs { display: flex; background: #f1f5f9; border-radius: 10px; padding: 3px; gap: 2px; margin-bottom: 14px; }
.pw-mode-tab {
    flex: 1; border: none; background: transparent; border-radius: 8px; padding: 7px;
    font-size: 12.5px; font-weight: 700; color: #64748b; cursor: pointer;
}
.pw-mode-tab.active { background: white; color: #0f172a; box-shadow: 0 2px 6px rgba(0,0,0,.08); }
.pw-search-results { display: flex; flex-direction: column; gap: 5px; max-height: 210px; overflow-y: auto; margin-top: 8px; }
.pw-search-item {
    display: flex; align-items: center; gap: 8px; width: 100%; text-align: start;
    border: 1px solid #e2e8f0; border-radius: 9px; background: white;
    padding: 8px 11px; cursor: pointer; font-size: 12.5px;
}
.pw-search-item:hover, .pw-search-item.selected { border-color: #059669; background: #ecfdf5; }
.pw-search-item .t { font-weight: 700; color: #0f172a; }
.pw-search-item .p { font-size: 11px; color: #94a3b8; margin-inline-start: auto; flex-shrink: 0; }
.pw-search-item.is-checked { border-color: #059669; background: #ecfdf5; }
.pw-check { width: 18px; height: 18px; accent-color: #059669; flex-shrink: 0; }
.pw-search-item .meta { display: flex; flex-direction: column; gap: 2px; min-width: 0; flex: 1; }
.pw-search-item .sub { font-size: 11px; color: #94a3b8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pw-search-item .w { font-size: 10px; font-weight: 800; color: #5b21b6; background: #ede9fe; border-radius: 10px; padding: 1px 7px; flex-shrink: 0; }
.pw-crumb { border: 1px solid #e2e8f0; background: #fff; border-radius: 16px; padding: 4px 11px; font-size: 12px; font-weight: 700; color: #334155; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pw-crumb:hover { border-color: #059669; color: #059669; }
.pw-crumb.is-current { background: linear-gradient(135deg,#059669,#0d9488); border-color: #059669; color: #fff; cursor: default; box-shadow: 0 2px 8px rgba(5,150,105,.3); }
[data-bw-prio] .pw-crumb.active { background: linear-gradient(135deg,#059669,#0d9488); border-color: #059669; color: #fff; }
.pw-crumb-sep { color: #cbd5e1; font-size: 11px; }
.pw-current { background: linear-gradient(135deg,#f0fdf4,#ecfeff); border: 1px solid #a7f3d0; border-radius: 12px; padding: 10px 12px; margin-bottom: 10px; }
.pw-current-name { font-size: 14px; font-weight: 800; color: #0f172a; margin: 0 0 2px; line-height: 1.5; overflow-wrap: anywhere; }
.pw-current-path { font-size: 11px; color: #64748b; margin: 0 0 6px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pw-current-meta { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; font-size: 11px; color: #475569; font-weight: 700; }
.pw-pb { height: 6px; background: #e2e8f0; border-radius: 4px; overflow: hidden; margin-top: 7px; }
.pw-pb > span { display: block; height: 100%; background: linear-gradient(90deg,#059669,#0d9488); border-radius: 4px; transition: width .2s; }
.pw-sec { font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .5px; color: #94a3b8; margin: 10px 2px 6px; display: flex; align-items: center; gap: 6px; }
.pw-sec .n { background: #f1f5f9; border-radius: 12px; padding: 0 8px; font-size: 10.5px; color: #475569; }
.pw-folder { display: flex; align-items: center; gap: 10px; width: 100%; text-align: start; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; padding: 10px 12px; cursor: pointer; }
.pw-folder:hover { border-color: #059669; background: #ecfdf5; box-shadow: 0 2px 10px rgba(5,150,105,.12); }
.pw-folder-ico { width: 34px; height: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; background: linear-gradient(135deg,#ede9fe,#dbeafe); color: #6d28d9; }
.pw-folder-ico.orphan { background: linear-gradient(135deg,#fef3c7,#fde68a); color: #92400e; }
.pw-folder-main { flex: 1; min-width: 0; }
.pw-folder-name { font-size: 13px; font-weight: 800; color: #0f172a; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; line-height: 1.4; }
.pw-folder-sub { display: flex; align-items: center; gap: 6px; margin-top: 3px; font-size: 11px; color: #64748b; font-weight: 600; flex-wrap: wrap; }
.pw-folder .cnt { font-size: 11px; font-weight: 800; color: #065f46; background: #d1fae5; border-radius: 12px; padding: 2px 9px; flex-shrink: 0; font-variant-numeric: tabular-nums; }
.pw-folder .typ { font-size: 10px; font-weight: 800; color: #7c3aed; background: #ede9fe; border-radius: 10px; padding: 2px 8px; flex-shrink: 0; }
.pw-folder-chev { color: #94a3b8; flex-shrink: 0; }
.pw-task { display: flex; align-items: flex-start; gap: 9px; width: 100%; text-align: start; border: 1px solid #e2e8f0; border-radius: 12px; background: white; padding: 10px 11px; cursor: pointer; position: relative; }
.pw-task:hover { border-color: #059669; box-shadow: 0 2px 10px rgba(5,150,105,.1); }
.pw-task.is-checked { border-color: #059669; background: #ecfdf5; box-shadow: 0 0 0 2px rgba(5,150,105,.18); }
.pw-task .t { font-size: 13px; font-weight: 800; color: #0f172a; margin: 0; line-height: 1.5; overflow-wrap: anywhere; }
.pw-task .badges { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 5px; }
.pw-badge { font-size: 10.5px; font-weight: 700; border-radius: 12px; padding: 2px 8px; display: inline-flex; align-items: center; gap: 4px; max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pw-badge.pri-high { background: #fee2e2; color: #b91c1c; }
.pw-badge.pri-medium { background: #fef3c7; color: #92400e; }
.pw-badge.pri-low { background: #f1f5f9; color: #475569; }
.pw-badge.due { background: #eef2f7; color: #475569; }
.pw-badge.due.overdue { background: #fee2e2; color: #b91c1c; }
.pw-badge.due.today { background: #d1fae5; color: #065f46; }
.pw-badge.spec { background: #ede9fe; color: #5b21b6; }
.pw-badge.parent { background: #f1f5f9; color: #64748b; }
.pw-badge.kids { background: #dbeafe; color: #1d4ed8; }
.cu-label { display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 5px; }
.cu-input, .cu-select {
    width: 100%; border: 1.5px solid #e2e8f0; border-radius: 9px;
    padding: 8px 12px; font-size: 13px; color: #0f172a; background: white;
    font-variant-numeric: tabular-nums;
}
.cu-input[type="time"], .cu-input[type="date"] { direction: ltr; text-align: start; }
.cu-input:focus, .cu-select:focus { outline: none; border-color: #059669; box-shadow: 0 0 0 3px rgba(5,150,105,.14); }
.cu-hint { font-size: 11px; color: #94a3b8; margin-top: 4px; }
.pw-field { margin-bottom: 13px; }
.pw-field:last-child { margin-bottom: 0; }
.pw-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
@media(max-width:500px) { .pw-row { grid-template-columns: 1fr; } }
.pw-chosen-task {
    display: flex; align-items: center; gap: 8px; background: #ecfdf5;
    border: 1px solid #a7f3d0; border-radius: 9px; padding: 8px 11px;
    font-size: 12.5px; font-weight: 700; color: #065f46; margin-bottom: 12px;
}
.pw-chosen-task button { margin-inline-start: auto; border: none; background: none; color: #059669; cursor: pointer; font-size: 13px; }
.pw-history-list { display: flex; flex-direction: column; gap: 8px; }
.pw-history-row {
    border: 1px solid #e2e8f0; border-radius: 9px; padding: 8px 11px; font-size: 12px; color: #475569;
}
.pw-history-row .mv { font-weight: 800; color: #0f172a; }
.pw-history-row .rsn { color: #94a3b8; font-size: 11px; }

/* ── U1 command bar ── */
.pw-cmd { display:flex; align-items:center; gap:8px; flex-wrap:wrap; background:#fff; border:1px solid #e2e8f0; border-radius:14px; padding:8px 10px; margin-bottom:12px; box-shadow:0 1px 2px rgba(15,23,42,.04); }
.pw-cmd-nav { display:flex; align-items:center; gap:4px; }
.pw-cmd-btn, .pw-cmd-today { min-height:44px; display:inline-flex; align-items:center; justify-content:center; gap:6px; border:1px solid #e2e8f0; background:#fff; border-radius:10px; color:#334155; font-size:12.5px; font-weight:700; cursor:pointer; text-decoration:none; padding:0 12px; }
.pw-cmd-btn { width:44px; padding:0; font-size:15px; }
.pw-cmd-today { font-variant-numeric:tabular-nums; }
.pw-cmd-btn:hover, .pw-cmd-today:hover { border-color:#059669; color:#059669; }
.pw-seg { display:flex; background:#f1f5f9; border-radius:12px; padding:3px; gap:2px; margin-inline-start:auto; }
.pw-seg-btn { border:none; background:transparent; border-radius:9px; padding:8px 14px; font-size:12.5px; font-weight:800; color:#64748b; cursor:pointer; text-decoration:none; display:inline-flex; align-items:center; gap:6px; min-height:44px; }
.pw-seg-btn.active { background:#fff; color:#0f172a; box-shadow:0 2px 6px rgba(0,0,0,.08); }
.pw-cmd-side { display:flex; align-items:center; gap:6px; }
.pw-cmd-lbl { font-size:12px; }
.pw-cmd .pw-cmd-btn { width:auto; padding:0 12px; font-size:12.5px; }
.pw-menu { position:relative; }
.pw-menu > summary { list-style:none; cursor:pointer; }
.pw-menu > summary::-webkit-details-marker { display:none; }
.pw-menu-list { position:absolute; inset-inline-end:0; top:calc(100% + 6px); z-index:60; background:#fff; border:1px solid #e2e8f0; border-radius:12px; box-shadow:0 16px 40px -12px rgba(15,23,42,.25); padding:6px; min-width:220px; display:flex; flex-direction:column; }
.pw-menu-list a, .pw-menu-list button { display:flex; align-items:center; gap:9px; padding:10px 12px; border-radius:8px; font-size:13px; font-weight:700; color:#334155; text-decoration:none; background:none; border:none; cursor:pointer; text-align:start; min-height:44px; font-family:inherit; width:100%; }
.pw-menu-list a:hover, .pw-menu-list button:hover { background:#ecfdf5; color:#047857; }
.pw-mini-count { margin-inline-start:auto; background:#059669; color:#fff; border-radius:12px; font-size:11px; padding:1px 8px; font-variant-numeric:tabular-nums; }

/* ── U1 review strip ── */
.pw-review-strip { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:12px; }
.pw-review-chip { display:inline-flex; align-items:center; gap:7px; background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:7px 13px; font-size:12px; font-weight:700; color:#334155; }
.pw-review-chip strong { font-size:14px; color:#0f172a; }
.pw-review-chip.ok { border-color:#a7f3d0; background:#f0fdf4; }
.pw-review-chip.warn { border-color:#fde68a; background:#fffbeb; }
.pw-review-chip.leak { border-color:#e2e8f0; background:#f8fafc; }

/* ── U1 collapsible goal ── */
.pw-goal-wrap { margin-bottom:14px; }
.pw-goal-toggle { display:flex; align-items:center; gap:8px; width:100%; background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:10px 14px; font-size:13px; font-weight:800; color:#0f172a; cursor:pointer; min-height:44px; }
.pw-goal-toggle .pw-goal-chev { margin-inline-start:auto; transition:transform .15s; color:#94a3b8; }
.pw-goal-toggle[aria-expanded="false"] .pw-goal-chev { transform:rotate(-90deg); }
#pwGoalBody[hidden] { display:none; }
.pw-goal-wrap .tl-ctx { margin-bottom:0; }

/* ── U1 capacity bar + rest marker ── */
.pw-cap { display:flex; align-items:center; gap:8px; padding:6px 12px 0; }
.pw-cap-bar { flex:1; height:6px; background:#eef2f7; border-radius:4px; overflow:hidden; }
.pw-cap-bar > span { display:block; height:100%; background:linear-gradient(90deg,#059669,#34d399); border-radius:4px; }
.pw-day.is-overcap .pw-cap-bar > span { background:linear-gradient(90deg,#d97706,#fbbf24); }
.pw-cap-lbl { font-size:10.5px; font-weight:800; color:#64748b; white-space:nowrap; }
.pw-cap-over { padding:2px 12px 0; font-size:10.5px; font-weight:800; color:#92400e; }
.pw-day.is-rest .pw-day-name { color:#92400e; }
.pw-rest-dot { font-size:12px; flex-shrink:0; }
.pw-unplanned-lbl { color:#94a3b8 !important; }
.pw-unplanned-list { display:flex; flex-direction:column; gap:4px; margin-bottom:6px; }
.pw-unplanned-row { display:flex; align-items:center; gap:8px; background:transparent; border:1.5px dashed #cbd5e1; border-radius:9px; padding:7px 10px; font-size:12px; color:#64748b; opacity:.85; min-height:44px; }
.pw-unplanned-title { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.pw-unplanned-mins { flex-shrink:0; font-weight:800; }

/* ── U1 compact cards ── */
.pw-item-title { display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.pw-item-meta { display:flex; flex-wrap:nowrap; gap:4px; overflow:hidden; max-height:22px; }
.pw-item-meta .pw-chip { flex-shrink:0; }
.pw-item-meta .pw-chip[data-share-week], .pw-item-meta .pw-chip[data-share-total] { display:none; }
.pw-item:hover .pw-item-meta .pw-chip[data-share-week], .pw-item:focus-within .pw-item-meta .pw-chip[data-share-week],
.pw-item:hover .pw-item-meta .pw-chip[data-share-total], .pw-item:focus-within .pw-item-meta .pw-chip[data-share-total] { display:inline-flex; }
.pw-item-meta .pw-chip { max-width:130px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.pw-item-actions { flex-direction:row; align-items:center; gap:4px; }
.pw-primary-act.is-done { border-color:#059669; color:#059669; pointer-events:none; }
.pw-item-menu { position:relative; flex-shrink:0; }
.pw-item-menu > summary { list-style:none; cursor:pointer; }
.pw-item-menu > summary::-webkit-details-marker { display:none; }
.pw-item-menu-list { position:absolute; inset-inline-end:0; top:calc(100% + 6px); z-index:70; background:#fff; border:1px solid #e2e8f0; border-radius:12px; box-shadow:0 16px 40px -12px rgba(15,23,42,.25); padding:6px; min-width:170px; display:flex; flex-direction:column; }
.pw-item-menu-list button { display:flex; align-items:center; gap:9px; width:100%; border:none; background:transparent; border-radius:8px; padding:10px; font-size:12.5px; font-weight:700; color:#334155; cursor:pointer; text-align:start; min-height:44px; font-family:inherit; }
.pw-item-menu-list button:hover { background:#ecfdf5; color:#047857; }
.pw-item-menu-list button.danger:hover { background:#fef2f2; color:#dc2626; }
.pw-quickadd-input { font-size:14px; }
.pw-board[data-mode="review"] .pw-quickadd,
.pw-board[data-mode="review"] .pw-day-foot .pw-add-btn[data-add],
.pw-board[data-mode="review"] .pw-day-add,
.pw-board[data-mode="review"] ~ #pwFab { display:none !important; }
/* compact card: one-line title + one-line meta; share chips on hover/focus only */
.pw-item-title { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.pw-item-meta { flex-wrap:nowrap; overflow:hidden; max-height:24px; }
.pw-item-meta .pw-chip { flex-shrink:0; }
.pw-skel { border:1px dashed #cbd5e1; border-radius:9px; padding:10px; font-size:12px; color:#94a3b8; text-align:center; animation:pwPulse 1.2s ease infinite; }
@keyframes pwPulse { 50% { opacity:.55; } }

/* ── U1 pool drawer + FAB ── */
.pw-fab { display:none; position:fixed; inset-inline-end:16px; bottom:calc(18px + env(safe-area-inset-bottom)); z-index:60; width:56px; height:56px; border-radius:50%; border:none; cursor:pointer; background:linear-gradient(135deg,#059669,#0d9488); color:#fff; font-size:22px; box-shadow:0 8px 24px rgba(5,150,105,.4); align-items:center; justify-content:center; }
.pw-fab:hover { filter:brightness(1.07); }
.pw-pool-backdrop[hidden] { display:none; }
.pw-pool-backdrop { position:fixed; inset:0; z-index:90; background:rgba(15,23,42,.45); }
.pw-pool { position:absolute; inset-block:0; inset-inline-end:0; width:min(420px,94vw); background:#fff; display:flex; flex-direction:column; box-shadow:-12px 0 40px rgba(15,23,42,.2); animation:pwPoolIn .2s ease; }
@keyframes pwPoolIn { from { transform:translateX(24px); opacity:.5; } to { transform:none; opacity:1; } }
.pw-pool-head { display:flex; align-items:center; gap:8px; padding:12px 14px; border-bottom:1px solid #eef0f3; }
.pw-pool-tabs { display:flex; gap:4px; padding:10px 14px 0; }
.pw-pool-tab { flex:1; border:1px solid transparent; background:transparent; border-radius:9px; padding:9px 6px; font-size:12px; font-weight:800; color:#64748b; cursor:pointer; min-height:44px; }
.pw-pool-tab.active { background:#ecfdf5; color:#065f46; border-color:#a7f3d0; }
.pw-pool-tools { display:flex; gap:6px; padding:10px 14px; }
.pw-pool-list { flex:1; overflow-y:auto; padding:0 14px 10px; display:flex; flex-direction:column; gap:6px; }
.pw-pool-row { display:flex; align-items:center; gap:8px; border:1px solid #e2e8f0; border-radius:10px; padding:8px 10px; background:#fff; cursor:grab; min-height:52px; }
.pw-pool-row:active { cursor:grabbing; }
.pw-pool-row .t { flex:1; min-width:0; font-size:12.5px; font-weight:700; color:#0f172a; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.pw-pool-row .m { font-size:10.5px; color:#94a3b8; flex-shrink:0; max-width:110px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.pw-pool-chips { display:flex; gap:4px; flex-wrap:wrap; padding:0 14px 8px; }
.pw-pool-chip { border:1px solid #e2e8f0; background:#f8fafc; color:#334155; border-radius:999px; padding:6px 12px; font-size:11.5px; font-weight:700; cursor:pointer; min-height:36px; font-family:inherit; }
.pw-pool-chip.picked { background:#059669; border-color:#059669; color:#fff; }
.pw-pool-days { display:flex; gap:4px; flex-wrap:wrap; padding:8px 14px calc(14px + env(safe-area-inset-bottom)); border-top:1px solid #eef0f3; }
.pw-pool-days button { flex:1 1 30%; border:1px solid #e2e8f0; background:#fff; border-radius:9px; padding:8px 4px; font-size:11.5px; font-weight:800; color:#334155; cursor:pointer; min-height:44px; }
.pw-pool-days button:hover { border-color:#059669; color:#059669; }

/* ── U1 mobile: tabs + single column + bottom sheet, no h-scroll ── */
.pw-mtabs { display:none; }
@media (max-width: 720px) {
    .pw-cmd { position:sticky; top:0; z-index:40; border-radius:12px; }
    .pw-cmd-lbl { display:none; }
    .pw-jump { display:none; }
    .pw-mtabs { display:flex; gap:6px; overflow-x:auto; margin-bottom:10px; padding-bottom:2px; position:sticky; top:76px; z-index:39; background:#f8fafc; padding-top:4px; }
    .pw-mtabs button { flex:1 0 auto; border:1px solid #e2e8f0; background:#fff; border-radius:10px; padding:9px 10px; font-size:12px; font-weight:800; color:#64748b; cursor:pointer; min-height:44px; min-width:48px; }
    .pw-mtabs button.active { background:linear-gradient(135deg,#059669,#0d9488); border-color:#059669; color:#fff; }
    .pw-board { display:block; overflow:visible; }
    .pw-board .pw-day { display:none; }
    .pw-board .pw-day.m-active { display:flex; }
    .pw-fab { display:inline-flex; }
    .pw-pool { inset-inline:0; inset-block:auto 0; top:auto; bottom:0; width:100%; max-height:88dvh; border-radius:20px 20px 0 0; animation:pwSheetUp .2s ease; }
    @keyframes pwSheetUp { from { transform:translateY(24px); opacity:.6; } to { transform:none; opacity:1; } }
    .pw-item-actions { flex-direction:row; }
}
</style>
@endpush

@section('content')
<div class="main-content">

    <div class="pe-hero">
        <div class="pe-hero-top">
            <div class="pe-hero-ico"><i class="bi bi-calendar-week"></i></div>
            <div>
                <h1 class="pe-hero-title">{{ __('Weekly Planning') }}</h1>
                <p class="pe-hero-sub">{{ __('Manually distribute activities across the seven days — no automatic scheduling') }}</p>
            </div>
        </div>
        <div class="pe-hero-week">
            <span class="pe-hero-range"><i class="bi bi-calendar-week"></i> {{ $weekLabel }}</span>
            @if($isCurrentWeek)
                <span class="pe-week-badge">{{ __('Current week') }}</span>
            @endif
            <div class="pe-hero-nav">
                <a class="pe-glass-btn" href="{{ route('plans.week.index', ['weekStart' => $prevWeek->toDateString()]) }}">
                    <i class="bi bi-chevron-left"></i> {{ __('Prev week') }}
                </a>
                @unless($isCurrentWeek)
                    <a class="pe-glass-btn solid" href="{{ route('plans.week.index') }}">{{ __('Current week') }}</a>
                @endunless
                <a class="pe-glass-btn" href="{{ route('plans.week.index', ['weekStart' => $nextWeek->toDateString()]) }}">
                    {{ __('Next week') }} <i class="bi bi-chevron-right"></i>
                </a>
                <a class="pe-glass-btn" href="{{ route('plans.expectations.index', ['weekStart' => $week->toDateString()]) }}">
                    <i class="bi bi-bullseye"></i> {{ __('Weekly Expectations') }}
                </a>
                <a class="pe-glass-btn" href="{{ route('planner.index', ['view' => 'day']) }}">
                    <i class="bi bi-sun"></i> {{ __('Daily Execution') }}
                </a>
                <a class="pe-glass-btn" href="{{ route('plans.needs.index') }}">
                    <i class="bi bi-exclamation-circle"></i> {{ __('Needs Attention') }}
                    @if($pendingPastCount > 0)
                        <span class="pe-week-badge">{{ app_num($pendingPastCount) }}</span>
                    @endif
                </a>
            </div>
        </div>
    </div>

    {{-- U1 command bar: week nav + mode switch + overflow menu --}}
    <div class="pw-cmd" role="toolbar" aria-label="{{ __('Weekly planning') }}">
        <div class="pw-cmd-nav">
            <a class="pw-cmd-btn" href="{{ route('plans.week.index', array_merge(['weekStart' => $prevWeek->toDateString()], ($mode ?? 'planning') === 'review' ? ['mode' => 'review'] : [])) }}" aria-label="{{ __('Prev week') }}"><i class="bi bi-chevron-left"></i></a>
            <a class="pw-cmd-today" href="{{ route('plans.week.index', ($mode ?? 'planning') === 'review' ? ['mode' => 'review'] : []) }}">{{ __('Current week') }}</a>
            <a class="pw-cmd-btn" href="{{ route('plans.week.index', array_merge(['weekStart' => $nextWeek->toDateString()], ($mode ?? 'planning') === 'review' ? ['mode' => 'review'] : [])) }}" aria-label="{{ __('Next week') }}"><i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="pw-seg" role="tablist" aria-label="{{ __('View mode') }}">
            <a href="{{ route('plans.week.index', ['weekStart' => $week->toDateString()]) }}" role="tab" aria-selected="{{ ($mode ?? 'planning') !== 'review' ? 'true' : 'false' }}" class="pw-seg-btn {{ ($mode ?? 'planning') !== 'review' ? 'active' : '' }}"><i class="bi bi-calendar-plus"></i> {{ __('Planning') }}</a>
            <a href="{{ route('plans.week.index', ['weekStart' => $week->toDateString(), 'mode' => 'review']) }}" role="tab" aria-selected="{{ ($mode ?? 'planning') === 'review' ? 'true' : 'false' }}" class="pw-seg-btn {{ ($mode ?? 'planning') === 'review' ? 'active' : '' }}"><i class="bi bi-check2-circle"></i> {{ __('Review') }}</a>
        </div>
        <div class="pw-cmd-side">
            <button type="button" class="pw-cmd-btn" id="pwPoolBtn" aria-haspopup="dialog"><i class="bi bi-inboxes"></i> <span class="pw-cmd-lbl">{{ __('Unscheduled') }}</span></button>
            <details class="pw-menu">
                <summary class="pw-cmd-btn" aria-label="{{ __('More') }}"><i class="bi bi-three-dots"></i></summary>
                <div class="pw-menu-list">
                    <a href="{{ route('plans.zones.index', ['date' => $week->toDateString()]) }}"><i class="bi bi-clock"></i> {{ __('Day zones') }}</a>
                    <a href="{{ route('plans.expectations.index', ['weekStart' => $week->toDateString()]) }}"><i class="bi bi-bullseye"></i> {{ __('Weekly Expectations') }}</a>
                    <a href="{{ route('planner.index', ['view' => 'day']) }}"><i class="bi bi-sun"></i> {{ __('Daily Execution') }}</a>
                    <a href="{{ route('plans.needs.index') }}"><i class="bi bi-exclamation-circle"></i> {{ __('Needs Attention') }}
                        @if($pendingPastCount > 0)<span class="pw-mini-count">{{ app_num($pendingPastCount) }}</span>@endif
                    </a>
                </div>
            </details>
        </div>
    </div>

    @if(($mode ?? 'planning') === 'review')
        <div class="pw-review-strip" role="status">
            <span class="pw-review-chip"><i class="bi bi-list-check"></i> {{ __('Planned') }} <strong class="pl-tnum">{{ app_num($weekSummary['planned'] ?? 0) }}</strong> {{ __('min') }}</span>
            <span class="pw-review-chip ok"><i class="bi bi-check2-circle"></i> {{ __('Done') }} <strong class="pl-tnum">{{ app_num($weekSummary['done'] ?? 0) }}</strong> {{ __('min') }}</span>
            <span class="pw-review-chip warn"><i class="bi bi-plus-circle-dotted"></i> {{ __('Unplanned') }} <strong class="pl-tnum">{{ app_num($weekSummary['unplanned'] ?? 0) }}</strong> {{ __('min') }}</span>
            <span class="pw-review-chip leak"><i class="bi bi-droplet"></i> {{ __('Leaks') }} <strong class="pl-tnum">{{ app_num($weekSummary['leak'] ?? 0) }}</strong> {{ __('min') }}</span>
        </div>
    @endif

    <div class="pw-goal-wrap" data-goal-wrap>
        <button type="button" class="pw-goal-toggle" id="pwGoalToggle" aria-expanded="true" aria-controls="pwGoalBody">
            <i class="bi bi-bullseye"></i> {{ __('Weekly goal') }} <i class="bi bi-chevron-down pw-goal-chev" aria-hidden="true"></i>
        </button>
        <div id="pwGoalBody">
    @include('plans._goal_card', ['goalCard' => $goalCard ?? null])
        </div>
    </div>

    @if(!$plan)
        <div class="pe-empty">
            <div class="pe-empty-ico"><i class="bi bi-calendar-plus"></i></div>
            <p>{{ __('No plan exists for this week yet.') }}</p>
            <form action="{{ route('plans.weeks.store') }}" method="POST">
                @csrf
                <input type="hidden" name="week_start" value="{{ $week->toDateString() }}">
                <button type="submit" class="cu-btn-save" style="padding:8px 22px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;">
                    <i class="bi bi-plus-lg"></i> {{ __('Create weekly plan') }}
                </button>
            </form>
        </div>
    @else
        {{-- Expectations strip --}}
        <div class="pe-exp-strip">
            @foreach($expectations as $exp)
                <span class="pe-exp-chip">
                    <i class="bi bi-bullseye" style="color:#059669;"></i>
                    <strong>{{ $exp->title }}</strong>
                    <span>{{ app_num(rtrim(rtrim(number_format((float) $exp->target_value, 2, '.', ''), '0'), '.')) }} <span class="u">{{ $exp->unit ?? '' }}</span></span>
                </span>
            @endforeach
            <span class="pe-exp-chip" style="border-style:dashed;">
                <i class="bi bi-stopwatch" style="color:#64748b;"></i>
                {{ __(':min min planned', ['min' => app_num($plannedMinutes)]) }}
            </span>
            <a class="pe-exp-manage" href="{{ route('plans.expectations.index', ['weekStart' => $week->toDateString()]) }}">
                <i class="bi bi-pencil-square"></i> {{ __('Manage expectations') }}
            </a>
        </div>

        {{-- Board --}}
        {{-- Week strip: jump to any day, with per-day load at a glance --}}
        <nav class="pw-jump" aria-label="{{ __('Jump to day') }}">
            @foreach($days as $day)
                <a href="#pw-day-{{ $day['date']->toDateString() }}" class="{{ $day['isToday'] ? 'is-today is-active' : '' }}" @if($day['isToday']) aria-current="date" @endif>
                    <span class="pw-jump-dow">{{ app()->getLocale() === 'fa' ? \Morilog\Jalali\Jalalian::fromCarbon($day['date'])->format('%A') : $day['date']->format('D') }}</span>
                    <span class="pw-jump-date">{{ app()->getLocale() === 'fa' ? app_num(\Morilog\Jalali\Jalalian::fromCarbon($day['date'])->format('j')) : $day['date']->format('j') }}</span>
                    <span class="pw-jump-n">{{ app_num($day['items']->count()) }}</span>
                </a>
            @endforeach
        </nav>
        <div class="pw-board" id="pwBoard" data-mode="{{ $mode ?? 'planning' }}">
            @foreach($days as $day)
                @include('plans.week._day', ['day' => $day, 'mode' => $mode ?? 'planning'])
            @endforeach
        </div>
    @endif

    {{-- U1 mobile day tabs (progressive enhancement over the jump strip) --}}
    <div class="pw-mtabs" role="tablist" aria-label="{{ __('Days') }}">
        @foreach($days as $day)
            <button type="button" role="tab" data-mtab="{{ $day['date']->toDateString() }}" aria-selected="{{ $day['isToday'] ? 'true' : 'false' }}" class="{{ $day['isToday'] ? 'active' : '' }}">{{ app()->getLocale() === 'fa' ? \Morilog\Jalali\Jalalian::fromCarbon($day['date'])->format('%A') : $day['date']->format('D') }}</button>
        @endforeach
    </div>

</div>

<div id="pwToast" hidden style="position:fixed;bottom:18px;inset-inline:0;margin:0 auto;width:max-content;max-width:90vw;background:#0f172a;color:#fff;font-size:12.5px;font-weight:700;padding:10px 16px;border-radius:10px;z-index:120;box-shadow:0 8px 24px rgba(2,6,23,.25);" role="status"></div>

{{-- U1 unscheduled pool drawer --}}
<div class="pw-pool-backdrop" id="pwPoolBackdrop" hidden>
    <div class="pw-pool" role="dialog" aria-modal="true" aria-labelledby="pwPoolTitle">
        <div class="pw-pool-head">
            <span id="pwPoolTitle" style="font-weight:800;font-size:14px;">{{ __('Unscheduled') }}</span>
            <button type="button" class="pw-mini-btn" data-pool-close aria-label="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="pw-pool-tabs" role="tablist" aria-label="{{ __('Pool') }}">
            <button type="button" class="pw-pool-tab active" data-pool-tab="goal" role="tab" aria-selected="true">{{ __('Goal tasks') }}</button>
            <button type="button" class="pw-pool-tab" data-pool-tab="overdue" role="tab" aria-selected="false">{{ __('Overdue / backlog') }}</button>
            <button type="button" class="pw-pool-tab" data-pool-tab="bundles" role="tab" aria-selected="false">{{ __('Unfinished bundles') }}</button>
        </div>
        <div class="pw-pool-tools">
            <input type="search" id="pwPoolSearch" class="cu-input" placeholder="{{ __('Search…') }}" aria-label="{{ __('Search pool') }}" style="flex:1;min-width:0;">
            <select id="pwPoolProject" class="cu-input" aria-label="{{ __('Project') }}" style="flex:0 1 130px;min-width:0;">
                <option value="">{{ __('All projects') }}</option>
                <option value="0">{{ __('No project') }}</option>
            </select>
            <button type="button" class="pw-add-btn" id="pwPoolBundle" style="flex:0 0 auto;" disabled><i class="bi bi-collection"></i> {{ __('Bundle') }} (<span id="pwPoolCount">0</span>)</button>
        </div>
        <div class="pw-pool-list" id="pwPoolList" role="list"></div>
        <p class="cu-hint" id="pwPoolHint" style="margin:8px 2px 0;">{{ __('Drag a row onto a day, or tap a day to place it.') }}</p>
        <div class="pw-pool-days" id="pwPoolDays" role="group" aria-label="{{ __('Pick a day') }}"></div>
    </div>
</div>

<button type="button" class="pw-fab" id="pwFab" aria-label="{{ __('Unscheduled') }}"><i class="bi bi-inboxes"></i></button>

{{-- ── Add / edit modal ── --}}
<div class="pw-modal-backdrop" id="pwModal" hidden>
    <div class="pw-modal" role="dialog" aria-modal="true" aria-labelledby="pwModalTitle" aria-describedby="pwFormError">
        <div class="pw-modal-head">
            <i class="bi bi-calendar-plus" aria-hidden="true"></i>
            <span id="pwModalTitle">{{ __('Allocate activity') }}</span>
            <button type="button" data-close aria-label="{{ __('Close') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="pw-modal-body">
            <div class="pw-mode-tabs" id="pwModeTabs">
                <button type="button" class="pw-mode-tab active" data-mode="task">{{ __('Existing task') }}</button>
                <button type="button" class="pw-mode-tab" data-mode="bundle">{{ __('Study bundle') }}</button>
                <button type="button" class="pw-mode-tab" data-mode="personal">{{ __('Standalone activity') }}</button>
            </div>

            <div id="pwTaskPane">
                <div class="pw-field">
                    <label class="cu-label" for="pwSearch">{{ __('Search tasks') }}</label>
                    <input type="text" id="pwSearch" class="cu-input" placeholder="{{ __('Type to search your tasks…') }}" autocomplete="off">
                    <p class="cu-hint">{{ __('Leave empty to browse projects step by step — same order as Tasks page.') }}</p>
                </div>
                <nav id="pwCrumbs" aria-label="{{ __('Project path') }}" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-bottom:8px;font-size:12.5px;"></nav>
                <div id="pwCurrent"></div>
                <div class="pw-sec" id="pwFoldersTitle" hidden><i class="bi bi-folder"></i> {{ __('Projects') }} <span class="n" id="pwFoldersCount">0</span></div>
                <div id="pwFolders" style="display:flex;flex-direction:column;gap:6px;margin-bottom:4px;"></div>
                <div class="pw-sec" id="pwTasksTitle" hidden><i class="bi bi-check2-square"></i> {{ __('Tasks') }} <span class="n" id="pwTasksCount">0</span></div>
                <div class="pw-search-results" id="pwResults"></div>
                <div class="pw-chosen-task" id="pwChosen" hidden>
                    <i class="bi bi-check2-square"></i><span id="pwChosenTitle"></span>
                    <button type="button" id="pwChosenClear" title="{{ __('Change') }}"><i class="bi bi-x-circle"></i></button>
                </div>
                <div id="pwMultiBar" style="display:none;align-items:center;gap:8px;margin:8px 0;font-size:12.5px;font-weight:700;color:#0f172a;">
                    <span id="pwMultiCount">0</span><span>{{ __('selected') }}</span>
                    <button type="button" id="pwClearSel" style="margin-inline-start:auto;border:none;background:none;color:#059669;font-weight:700;cursor:pointer;font-size:12px;">{{ __('Clear') }}</button>
                </div>
                <div id="pwGroupBox" hidden style="border:1.5px dashed #a7f3d0;background:#f0fdf4;border-radius:12px;padding:10px 12px;margin:8px 0;">
                    <p style="margin:0 0 8px;font-size:12.5px;font-weight:800;color:#065f46;" id="pwGroupHint"></p>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;font-size:12.5px;font-weight:700;color:#0f172a;">
                        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                            <input type="radio" name="pwAddMode" value="separate" checked style="accent-color:#059669;">
                            {{ __('Each task one card') }}
                        </label>
                        <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                            <input type="radio" name="pwAddMode" value="grouped" style="accent-color:#059669;">
                            {{ __('One grouped card') }}
                        </label>
                    </div>
                    <div id="pwGroupTitleWrap" hidden style="margin-top:8px;">
                        <label class="cu-label" for="pwGroupTitle">{{ __('Grouped card title') }}</label>
                        <input type="text" id="pwGroupTitle" class="cu-input" maxlength="255">
                        <p class="cu-hint" id="pwGroupSub" style="margin-top:4px;"></p>
                    </div>
                </div>
                <div id="pwTaskStats" style="font-size:12px;color:#475569;margin-top:6px;" hidden></div>
            </div>

            <div id="pwPersonalPane" hidden>
                <div class="pw-field">
                    <label class="cu-label" for="pwTitle">{{ __('Title') }}</label>
                    <input type="text" id="pwTitle" class="cu-input" maxlength="255" placeholder="{{ __('e.g. Review mathematics notes') }}">
                </div>
            </div>

            <div id="pwBundlePane" hidden>
                <div id="pwBundleStep1">
                    <p class="cu-hint">{{ __('Step 1 of 2 — pick topics') }}</p>
                    <div class="pw-sec"><i class="bi bi-check2-square"></i> {{ __('Selected topics') }} <span class="n" id="pwBundleCount">0</span></div>
                    <div id="pwBundlePickHint" class="pw-skel" style="margin-bottom:8px;">{{ __('Tick topics in the task tab or search below — they appear here.') }}</div>
                    <div class="pw-field" style="margin-bottom:8px;">
                        <label class="cu-label" for="pwBundleSearch">{{ __('Search topics') }}</label>
                        <div style="display:flex;gap:6px;">
                            <input type="search" id="pwBundleSearch" class="cu-input" autocomplete="off" placeholder="{{ __('Type to search your tasks…') }}" aria-label="{{ __('Search topics') }}" style="flex:1;">
                            <button type="button" id="pwBundleClear" class="pw-add-btn" style="flex:0;padding:0 14px;min-height:44px;" hidden aria-label="{{ __('Clear search') }}"><i class="bi bi-x-lg"></i></button>
                        </div>
                    </div>
                    <div class="pw-field" style="margin-bottom:8px;position:relative;">
                        <label class="cu-label">{{ __('Project') }}</label>
                        <input type="hidden" id="pwBundleProject" value="">
                        <button type="button" id="pwBundleProjectBtn" class="cu-input" style="width:100%;text-align:start;cursor:pointer;min-height:44px;" aria-haspopup="listbox" aria-expanded="false">{{ __('All projects') }}</button>
                        <div id="pwBundleProjectMenu" hidden style="position:absolute;z-index:60;top:calc(100% + 4px);left:0;right:0;background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 16px 40px -16px rgba(15,23,42,.35);padding:10px;">
                            <input type="search" id="pwBundleProjectSearch" class="cu-input" placeholder="{{ __('Search projects…') }}" aria-label="{{ __('Search projects') }}" style="width:100%;margin-bottom:8px;">
                            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px;">
                                <button type="button" data-bw-proj="" style="border:1px solid #c7d2fe;background:#eef2ff;color:#4338ca;border-radius:999px;padding:3px 10px;font-size:11.5px;cursor:pointer;">{{ __('All projects') }}</button>
                                <button type="button" data-bw-proj="0" style="border:1px solid #c7d2fe;background:#eef2ff;color:#4338ca;border-radius:999px;padding:3px 10px;font-size:11.5px;cursor:pointer;">{{ __('No project') }}</button>
                            </div>
                            <div id="pwBundleProjectList" role="listbox" aria-label="{{ __('Projects') }}" style="max-height:240px;overflow:auto;border-top:1px solid #f1f5f9;padding-top:6px;"></div>
                        </div>
                    </div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px;" role="group" aria-label="{{ __('Priority') }}" data-bw-prio>
                        <button type="button" data-prio="" class="pw-crumb active" style="min-height:36px;">{{ __('All') }}</button>
                        <button type="button" data-prio="high" class="pw-crumb" style="min-height:36px;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#dc2626;"></span>{{ __('High') }}</button>
                        <button type="button" data-prio="medium" class="pw-crumb" style="min-height:36px;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#d97706;"></span>{{ __('Medium') }}</button>
                        <button type="button" data-prio="low" class="pw-crumb" style="min-height:36px;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#16a34a;"></span>{{ __('Low') }}</button>
                    </div>
                    <div class="pw-search-results" id="pwBundleResults" role="listbox" aria-label="{{ __('Topics') }}" aria-multiselectable="true"></div>
                    <div style="display:flex;gap:8px;margin-top:8px;align-items:center;">
                        <button type="button" id="bwSelectAll" class="pw-add-btn" style="flex:0;padding:0 14px;min-height:44px;"><i class="bi bi-check2-square"></i> <span id="bwSelectAllLabel">{{ __('Select all') }}</span></button>
                        <button type="button" id="pwBundleNext" class="cu-btn-save" style="flex:1;padding:10px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-weight:800;min-height:44px;cursor:pointer;" disabled>{{ __('Next') }} · <span id="bwNextCount">0</span></button>
                    </div>
                </div>
                <div id="pwBundleStep2" hidden>
                    <p class="cu-hint">{{ __('Step 2 of 2 — the bundle.') }}</p>
                    <div class="pw-field">
                        <label class="cu-label" for="pwBundleTitle">{{ __('Bundle title') }}</label>
                        <input type="text" id="pwBundleTitle" class="cu-input" maxlength="255">
                    </div>
                    <div id="pwBundleMembers" style="display:flex;flex-direction:column;gap:6px;margin-bottom:8px;"></div>
                    <div id="pwBundleSummary" style="background:#f0fdf4;border:1px solid #a7f3d0;border-radius:10px;padding:10px 12px;font-size:12.5px;font-weight:800;color:#065f46;margin-bottom:8px;font-variant-numeric:tabular-nums;"></div>
                    <div class="pw-field">
                        <label class="cu-label" for="pwBundleTotal">{{ __('Total time (minutes) — editable') }}</label>
                        <div style="display:flex;gap:6px;">
                            <input type="number" id="pwBundleTotal" class="cu-input" min="1" max="10080" inputmode="numeric" style="flex:1;">
                            <button type="button" id="pwBundleReestimate" style="border:1px solid #cbd5e1;background:#fff;border-radius:8px;padding:8px 12px;min-height:44px;font-size:12px;font-weight:800;cursor:pointer;">{{ __('Back to estimate') }}</button>
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <button type="button" id="pwBundleBack" class="pw-add-btn" style="flex:1;min-height:44px;">{{ __('Back') }}</button>
                        <button type="button" id="pwBundleAdd" class="cu-btn-save" style="flex:2;padding:10px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-weight:800;min-height:44px;cursor:pointer;">{{ __('Add to plan') }}</button>
                    </div>
                </div>
            </div>

            <div class="pw-row">
                <div class="pw-field">
                    <label class="cu-label" for="{{ app()->getLocale() === 'fa' ? 'pwDate-jalali' : 'pwDate' }}">{{ __('Date') }}</label>
                    <x-jalali-date name="pwDate" id="pwDate" class="cu-input" dir="ltr" autocomplete="off" />
                </div>
                <div class="pw-field">
                    <label class="cu-label" for="pwPeriod">{{ __('Period') }}</label>
                    <select id="pwPeriod" class="cu-select">
                        <option value="">{{ __('Anytime') }}</option>
                        @foreach($periodMeta as $pkey => $pmeta)
                            @if($pkey !== '__none')
                                <option value="{{ $pkey }}">{{ $pmeta['label'] }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="pw-field">
                <label class="cu-label" for="pwZone">{{ __('Day zone') }}</label>
                <select id="pwZone" class="cu-select">
                    <option value="">{{ __('No zone') }}</option>
                </select>
                <p class="cu-hint">{{ __('Optional. Choosing a zone fills the period.') }}</p>
            </div>
            <div class="pw-row">
                <div class="pw-field">
                    <label class="cu-label" for="pwStart">{{ __('Start') }}</label>
                    <input type="time" id="pwStart" class="cu-input">
                </div>
                <div class="pw-field">
                    <label class="cu-label" for="pwEnd">{{ __('End') }}</label>
                    <input type="time" id="pwEnd" class="cu-input">
                </div>
            </div>
            <div class="pw-row">
                <div class="pw-field">
                    <label class="cu-label" for="pwMinutes">{{ __('Expected minutes') }}</label>
                    <input type="number" id="pwMinutes" class="cu-input" min="1" max="10080" placeholder="90" inputmode="numeric">
                </div>
                <div class="pw-field">
                    <label class="cu-label" for="pwQty">{{ __('Expected quantity') }}</label>
                    <div style="display:flex;gap:6px;">
                        <input type="number" id="pwQty" class="cu-input" step="0.01" min="0.01" placeholder="20" style="flex:1;" inputmode="decimal">
                        <input type="text" id="pwQtyUnit" class="cu-input" maxlength="30" placeholder="{{ __('pages') }}" style="max-width:96px;">
                    </div>
                </div>
            </div>
            <p class="cu-hint">{{ __('Saving an allocation never changes the task deadline.') }}</p>
            <p class="cu-hint" id="pwEstimateHint" style="display:none;color:#047857;font-weight:700;"></p>
            <div class="pw-form-error" id="pwFormError" role="alert" hidden>
                <i class="bi bi-info-circle" aria-hidden="true"></i><span id="pwFormErrorText"></span>
                <button type="button" id="pwRetry">{{ __('Retry') }}</button>
            </div>

            <div class="pw-modal-foot">
            <div class="cu-action-bar" style="display:flex;justify-content:flex-end;gap:8px;width:100%;">
                <button type="button" class="pw-add-btn" data-close style="flex:0;padding:8px 16px;min-height:44px;">{{ __('Cancel') }}</button>
                <button type="button" id="pwSave" class="cu-btn-save" style="padding:8px 22px;background:linear-gradient(135deg,#059669,#0d9488);border:none;color:#fff;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;min-height:44px;">
                    {{ __('Save') }}
                </button>
            </div>
            </div>
        </div>
        </div>
    </div>

{{-- ── History modal ── --}}
@include('plans._add-sheet')
<script src="{{ asset('assets/js/plans-add-sheet.js') }}" defer></script>
<div class="pw-modal-backdrop" id="pwHistoryModal" hidden>
    <div class="pw-modal" role="dialog" aria-modal="true">
        <div class="pw-modal-head">
            <i class="bi bi-clock-history"></i>
            <span>{{ __('Movement history') }}</span>
            <button type="button" data-close aria-label="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="pw-modal-body">
            <div class="pw-history-list" id="pwHistoryList"></div>
        </div>
    </div>
</div>
@include('plans._estimate')
@include('plans.bundles._finish-modal')
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var board = document.getElementById('pwBoard');
    if (!board) return;

    /* mobile accordion: today starts open, other days collapsed */
    var collapseDayMsg = @json(__('Collapse day'));
    var expandDayMsg = @json(__('Expand day'));
    board.querySelectorAll('.pw-day').forEach(function (sec) {
        var btn = sec.querySelector('[data-day-toggle]');
        if (!btn) return;
        btn.addEventListener('click', function () {
            var collapsed = sec.classList.toggle('is-collapsed');
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            btn.setAttribute('aria-label', collapsed ? expandDayMsg : collapseDayMsg);
            /* manual toggle never auto-closes others; just re-sync the ring */
            syncJumpActive();
        });
    });
    if (window.innerWidth <= 720) {
        board.querySelectorAll('.pw-day:not(.is-today)').forEach(function (sec) {
            sec.classList.add('is-collapsed');
            var btn = sec.querySelector('[data-day-toggle]');
            if (btn) { btn.setAttribute('aria-expanded', 'false'); btn.setAttribute('aria-label', expandDayMsg); }
        });
    }

    /* week strip: tapping a day opens ONLY it (others auto-close),
       then jumps to it. Manual accordion toggles stay independent. */
    document.querySelectorAll('.pw-jump a').forEach(function (a) {
        a.addEventListener('click', function () {
            var sec = document.querySelector(a.getAttribute('href'));
            if (!sec) return;
            board.querySelectorAll('.pw-day').forEach(function (s) {
                if (s !== sec && !s.classList.contains('is-collapsed')) {
                    s.classList.add('is-collapsed');
                    var b = s.querySelector('[data-day-toggle]');
                    if (b) { b.setAttribute('aria-expanded', 'false'); b.setAttribute('aria-label', expandDayMsg); }
                }
            });
            if (sec.classList.contains('is-collapsed')) {
                sec.classList.remove('is-collapsed');
                var btn = sec.querySelector('[data-day-toggle]');
                if (btn) { btn.setAttribute('aria-expanded', 'true'); btn.setAttribute('aria-label', collapseDayMsg); }
            }
            syncJumpActive();
        });
    });

    /* mobile ring rule: the ring follows the OPEN day in view —
       none open = none ringed; one open = it; many open = nearest to middle */
    function syncJumpActive() {
        if (window.innerWidth > 720) return;
        var open = [];
        board.querySelectorAll('.pw-day').forEach(function (s) {
            if (!s.classList.contains('is-collapsed')) open.push(s);
        });
        document.querySelectorAll('.pw-jump a.is-active').forEach(function (x) { x.classList.remove('is-active'); });
        if (!open.length) return;
        var pick = open[0];
        if (open.length > 1) {
            var mid = window.innerHeight / 2, best = null;
            open.forEach(function (s) {
                var r = s.getBoundingClientRect();
                var d = (r.top <= mid && r.bottom >= mid) ? 0 : Math.min(Math.abs(r.top - mid), Math.abs(r.bottom - mid));
                if (best === null || d < best) { best = d; pick = s; }
            });
        }
        var link = document.querySelector('.pw-jump a[href="#' + pick.id + '"]');
        if (link) link.classList.add('is-active');
    }

    /* week strip: highlight the day currently in view.
       Single-column (mobile) only: on wide boards every column is visible
       at once, so a last-wins observer would ring a random day. */
    if (window.innerWidth <= 720 && 'IntersectionObserver' in window) {
        var jumpObs = new IntersectionObserver(function () { syncJumpActive(); }, { rootMargin: '-35% 0px -55% 0px' });
        board.querySelectorAll('.pw-day').forEach(function (sec) { jumpObs.observe(sec); });
    }

    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var searchUrl = @json(route('plans.tasks.search'));
    var storeUrl = @json(route('plans.items.store'));
    var bulkUrl = @json(route('plans.items.bulk'));
    var weekStart = @json($week->toDateString());
    var pwDayZones = @json(collect($days)->mapWithKeys(fn ($d) => [$d['date']->toDateString() => $d['zones'] ?? []])->all());

    function post(url, data) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(data),
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    function put(url, data) {
        return fetch(url, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(data),
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    function patch(url, data) {
        return fetch(url, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(data),
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    /* Inline rename of a box: the ⋯ menu swaps the title for an input. */
    function startBundleRename(card, id) {
        var titleEl = card.querySelector('.pw-item-title');
        if (!titleEl || titleEl.dataset.editing === '1') return;
        var old = (card.dataset.title || titleEl.textContent || '').trim();
        var input = document.createElement('input');
        input.type = 'text';
        input.maxLength = 120;
        input.value = old;
        input.className = 'pw-item-title';
        input.setAttribute('aria-label', @json(__('Rename bundle')));
        input.style.cssText = 'width:100%;font:inherit;padding:2px 6px;border:1px solid #94a3b8;border-radius:6px;';
        titleEl.dataset.editing = '1';
        titleEl.replaceWith(input);
        input.focus();
        input.select();
        var settled = false;
        function restore() {
            delete titleEl.dataset.editing;
            if (input.parentNode) input.replaceWith(titleEl);
        }
        function finish(save) {
            if (settled) return;
            settled = true;
            var value = (input.value || '').trim();
            if (!save || value === '' || value === old) { restore(); return; }
            patch(@json(route('plans.bundles.title', ['item' => '__ID__'])).replace('__ID__', id), { title: value })
                .then(function (res) {
                    if (res.status >= 400 || !res.body.ok) {
                        showPwError(@json(__('Could not rename.')));
                        restore();
                        return;
                    }
                    titleEl.textContent = res.body.title;
                    card.dataset.title = res.body.title;
                    restore();
                    pwToast(@json(__('Saved.')));
                })
                .catch(function () {
                    showPwError(@json(__('Could not rename.')));
                    restore();
                });
        }
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); finish(true); }
            else if (e.key === 'Escape') { e.preventDefault(); finish(false); }
        });
        input.addEventListener('blur', function () { finish(true); });
    }

    function del(url) {
        return fetch(url, {
            method: 'DELETE',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); });
    }

    /* ── Drag & drop ── */
    var dragged = null;

    board.addEventListener('dragstart', function (e) {
        var card = e.target.closest('[data-item]');
        if (!card) return;
        dragged = card;
        card.classList.add('dragging');
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', card.dataset.id); } catch (_) {}
    });

    board.addEventListener('dragend', function () {
        if (dragged) dragged.classList.remove('dragging');
        dragged = null;
        board.querySelectorAll('.pw-drop.drag-over').forEach(function (el) { el.classList.remove('drag-over'); });
    });

    /* U1: delegated so server-replaced columns keep working. */
    board.addEventListener('dragover', function (e) {
        var zone = e.target.closest ? e.target.closest('.pw-drop') : null;
        if (!zone || !board.contains(zone)) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        zone.classList.add('drag-over');
    });
    board.addEventListener('dragleave', function (e) {
        var zone = e.target.closest ? e.target.closest('.pw-drop') : null;
        if (zone && !zone.contains(e.relatedTarget)) zone.classList.remove('drag-over');
    });
    board.addEventListener('drop', function (e) {
        var zone = e.target.closest ? e.target.closest('.pw-drop') : null;
        if (!zone || !board.contains(zone)) return;
        e.preventDefault();
        zone.classList.remove('drag-over');
        /* Pool drop: {kind:'task'|'item'|'bundle', id} from the unscheduled drawer. */
        var poolRaw = null;
        try { poolRaw = e.dataTransfer.getData('application/x-pw-pool'); } catch (_) {}
        if (poolRaw) {
            pwPoolDrop(JSON.parse(poolRaw), zone.dataset.date, zone.dataset.period || null);
            return;
        }
        if (!dragged) return;
        var card = dragged;
        var itemId = card.dataset.id;
        var fromDate = card.dataset.date;
        var fromPeriod = card.dataset.period || '';
        var toDate = zone.dataset.date;
        var toPeriod = zone.dataset.period || '';

        if (fromDate === toDate && fromPeriod === toPeriod) {
            // Same group → persist new order.
            persistOrder(zone);
            return;
        }
        post(@json(route('plans.items.move', ['item' => '__ID__'])).replace('__ID__', itemId), {
            date: toDate,
            period: toPeriod === '' ? null : toPeriod,
        }).then(function (res) {
            if (!res.body.ok) { pwToast(failMsg); return; }
            if (res.body.cross_week || toPeriod !== fromPeriod) {
                // Period change may auto-fit the clock/zone: refresh for
                // fresh values, then offer setting an exact time.
                try { localStorage.setItem('pw-settime', itemId); } catch (_) {}
            }
            refreshDayColumn(fromDate);
            if (toDate !== fromDate) refreshDayColumn(toDate);
            refreshGoalCard();
            persistOrder(zone, true);
            if (fromDate !== toDate) {
                var oldZone = board.querySelector('.pw-drop[data-date="' + fromDate + '"][data-period="' + fromPeriod + '"]');
                if (oldZone) persistOrder(oldZone, true);
            }
        });
    });

    function persistOrder(zone, silent) {
        var ids = Array.prototype.map.call(
            zone.querySelectorAll('[data-item]'),
            function (el, i) { return { id: parseInt(el.dataset.id, 10), sort_order: i }; }
        );
        if (!ids.length) return;
        post(@json(route('plans.items.reorder')), { items: ids }).then(function (res) {
            if (!res.body.ok && !silent) pwToast(failMsg);
        });
    }

    function refreshCounts() {
        var faDigits = document.documentElement.lang === 'fa';
        board.querySelectorAll('.pw-day').forEach(function (day) {
            var n = day.querySelectorAll('[data-item]').length;
            var badge = day.querySelector('[data-day-count]');
            if (badge) badge.textContent = faDigits ? Number(n).toLocaleString('fa-IR') : n;
            var jump = document.querySelector('.pw-jump a[href="#pw-day-' + day.dataset.date + '"] .pw-jump-n');
            if (jump) jump.textContent = faDigits ? Number(n).toLocaleString('fa-IR') : n;
        });
    }

    var failMsg = @json(__('Something went wrong. Please try again.'));

    function pwToast(msg) {
        var t = document.getElementById('pwToast');
        t.textContent = msg;
        t.hidden = false;
        clearTimeout(t._h);
        t._h = setTimeout(function () { t.hidden = true; }, 3200);
    }

    /* pending "set exact time" prompt after a period drop (survives reload) */
    var pwSetTimeMsg = @json(__('Moved. Set an exact time in this zone?'));
    var pwPending = null;
    try { pwPending = localStorage.getItem('pw-settime'); localStorage.removeItem('pw-settime'); } catch (_) {}
    if (pwPending) {
        var pwCard = document.querySelector('.pw-item[data-id="' + pwPending + '"]');
        var pwEdit = pwCard ? pwCard.querySelector('[data-action="edit"]') : null;
        if (pwEdit) { pwEdit.click(); pwToast(pwSetTimeMsg); }
    }

    /* today is always the selected day on load: the strip centers on its
       chip (all screens), and mobile lands on its column. */
    try { localStorage.removeItem('pw-selday'); } catch (_) {}
    var todayLink = document.querySelector('.pw-jump a.is-today');
    var landingSec = board.querySelector('.pw-day.is-today');
    if (todayLink) {
        document.querySelectorAll('.pw-jump a.is-active').forEach(function (x) { x.classList.remove('is-active'); });
        todayLink.classList.add('is-active');
        if ('scrollIntoView' in todayLink) {
            try { todayLink.scrollIntoView({ block: 'nearest', inline: 'center' }); } catch (_) {}
        }
    }
    if (!pwPending && window.innerWidth <= 720 && landingSec && 'scrollIntoView' in landingSec) {
        try { landingSec.scrollIntoView(); } catch (_) {}
    }
    syncJumpActive();

    /* ── Modal ── */
    var modal = document.getElementById('pwModal');
    var historyModal = document.getElementById('pwHistoryModal');
    var mode = 'task';
    var editingId = null;
    var chosenTaskId = null;

    var searchInput = document.getElementById('pwSearch');
    var resultsBox = document.getElementById('pwResults');
    var chosenBox = document.getElementById('pwChosen');
    var chosenTitle = document.getElementById('pwChosenTitle');
    var titleInput = document.getElementById('pwTitle');
    var dateInput = document.getElementById('pwDate');
    var periodSel = document.getElementById('pwPeriod');
    var zoneSel = document.getElementById('pwZone');
    var startInput = document.getElementById('pwStart');
    var endInput = document.getElementById('pwEnd');
    var minutesInput = document.getElementById('pwMinutes');
    var qtyInput = document.getElementById('pwQty');
    var qtyUnitInput = document.getElementById('pwQtyUnit');

    function openModal() { modal.hidden = false; hidePwError(); }
    function closeModals() {
        modal.hidden = true; historyModal.hidden = true;
        var saveBtnC = document.getElementById('pwSave');
        if (saveBtnC) { saveBtnC.disabled = false; saveBtnC.innerHTML = @json(__('Save')); }
        if (lastOpener && document.contains(lastOpener)) { try { lastOpener.focus(); } catch (_) {} }
        lastOpener = null;
    }
    var lastOpener = null;
    function hidePwError() {
        var box = document.getElementById('pwFormError');
        if (box) box.hidden = true;
    }
    function showPwError(msg) {
        var box = document.getElementById('pwFormError');
        var txt = document.getElementById('pwFormErrorText');
        if (!box || !txt) return;
        txt.textContent = msg;
        box.hidden = false;
    }
    function setPwSaving(on) {
        var saveBtn = document.getElementById('pwSave');
        if (!saveBtn) return;
        saveBtn.disabled = on;
        saveBtn.innerHTML = on
            ? '<span class="pw-save-spinner" aria-hidden="true"></span> ' + @json(__('Saving…'))
            : @json(__('Save'));
    }
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && (!modal.hidden || !historyModal.hidden)) closeModals();
        if (ev.key === 'Tab' && !modal.hidden) {
            var f = modal.querySelectorAll('button, input, select, [tabindex]:not([tabindex="-1"])');
            f = Array.prototype.filter.call(f, function (el) { return !el.disabled && el.offsetParent !== null; });
            if (!f.length) return;
            var first = f[0], last = f[f.length - 1];
            if (ev.shiftKey && document.activeElement === first) { last.focus(); ev.preventDefault(); }
            else if (!ev.shiftKey && document.activeElement === last) { first.focus(); ev.preventDefault(); }
        }
    });
    document.getElementById('pwRetry').addEventListener('click', function () {
        hidePwError();
        document.getElementById('pwSave').click();
    });

    modal.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', closeModals); });
    historyModal.querySelectorAll('[data-close]').forEach(function (b) { b.addEventListener('click', closeModals); });
    modal.addEventListener('click', function (e) { if (e.target === modal) closeModals(); });
    historyModal.addEventListener('click', function (e) { if (e.target === historyModal) closeModals(); });

    function setMode(m) {
        mode = m;
        document.querySelectorAll('#pwModeTabs .pw-mode-tab').forEach(function (t) {
            t.classList.toggle('active', t.dataset.mode === m);
        });
        document.getElementById('pwTaskPane').hidden = (m !== 'task');
        document.getElementById('pwPersonalPane').hidden = (m !== 'personal');
        document.getElementById('pwBundlePane').hidden = (m !== 'bundle');
        var foot = document.querySelector('.pw-modal-foot');
        if (foot) foot.style.display = (m === 'bundle') ? 'none' : '';
        if (m === 'bundle') { syncBundlePick(); bwLoad(document.getElementById('pwBundleSearch') ? document.getElementById('pwBundleSearch').value.trim() : ''); }
    }
    document.querySelectorAll('#pwModeTabs .pw-mode-tab').forEach(function (t) {
        t.addEventListener('click', function () { setMode(t.dataset.mode); });
    });

    function pwSetDate(greg) {
        dateInput.value = greg || '';
        try {
            if (window.jalaliSyncVisible) window.jalaliSyncVisible('pwDate');
            else {
                var vis = document.getElementById('pwDate-jalali');
                if (vis && window.gregorianToJalali) vis.value = greg ? window.gregorianToJalali(greg, false) : '';
            }
        } catch (_) {}
    }

    function resetForm() {
        editingId = null;
        hidePwError();
        var titleG = document.getElementById('pwBundleTitle');
        if (titleG) titleG.disabled = false;
        var addB = document.getElementById('pwBundleAdd');
        if (addB) { addB.disabled = false; addB.textContent = @json(__('Add to plan')); }
        var saveBtnR = document.getElementById('pwSave');
        if (saveBtnR) { saveBtnR.disabled = false; }
        chosenTaskId = null;
        if (typeof selectedTasks !== 'undefined') selectedTasks.clear();
        if (typeof pwRefreshMultiBar === 'function') pwRefreshMultiBar();
        try { pwCurrentProject = null; } catch (_) {}
        searchInput.value = '';
        resultsBox.innerHTML = '';
        try {
            var cb0 = document.getElementById('pwCrumbs');
            if (cb0) cb0.innerHTML = '';
            var fb0 = document.getElementById('pwFolders');
            if (fb0) fb0.innerHTML = '';
            var cur0 = document.getElementById('pwCurrent');
            if (cur0) cur0.innerHTML = '';
            var ft0 = document.getElementById('pwFoldersTitle');
            if (ft0) ft0.hidden = true;
            var tt0 = document.getElementById('pwTasksTitle');
            if (tt0) tt0.hidden = true;
            var gb0 = document.getElementById('pwGroupBox');
            if (gb0) gb0.hidden = true;
            var gt0 = document.getElementById('pwGroupTitle');
            if (gt0) { gt0.value = ''; gt0.dataset.touched = ''; }
            var defR = document.querySelector('input[name="pwAddMode"][value="separate"]');
            if (defR) defR.checked = true;
        } catch (_) {}
        chosenBox.hidden = true;
        titleInput.value = '';
        startInput.value = '';
        endInput.value = '';
        if (zoneSel) zoneSel.value = '';
        minutesInput.value = '';
        qtyInput.value = '';
        qtyUnitInput.value = '';
        document.getElementById('pwModalTitle').textContent = @json(__('Allocate activity'));
        var saveBtn0 = document.getElementById('pwSave');
        if (saveBtn0) saveBtn0.textContent = @json(__('Save'));
        setMode('task');
    }

    function pwFillZones(dateKey, selectedId) {
        if (!zoneSel) return;
        var zones = pwDayZones[dateKey] || [];
        zoneSel.innerHTML = '';
        var none = document.createElement('option');
        none.value = '';
        none.textContent = @json(__('No zone'));
        zoneSel.appendChild(none);
        zones.forEach(function (z) {
            var o = document.createElement('option');
            o.value = String(z.id);
            var range = (z.start_time && z.end_time)
                ? ' (' + String(z.start_time).slice(0, 5) + '–' + String(z.end_time).slice(0, 5) + ')'
                : '';
            o.textContent = z.name + range;
            o.dataset.period = z.period || '';
            zoneSel.appendChild(o);
        });
        zoneSel.value = selectedId ? String(selectedId) : '';
        if (zoneSel.value !== String(selectedId || '')) zoneSel.value = '';
    }
    if (zoneSel) {
        zoneSel.addEventListener('change', function () {
            var opt = zoneSel.options[zoneSel.selectedIndex];
            if (opt && opt.dataset.period) periodSel.value = opt.dataset.period;
        });
    }
    function pwSyncZonesForDate() { pwFillZones(dateInput.value, zoneSel ? zoneSel.value : ''); }
    dateInput.addEventListener('change', pwSyncZonesForDate);
    var jalaliDateInput = document.getElementById('pwDate-jalali');
    if (jalaliDateInput) jalaliDateInput.addEventListener('change', function () { setTimeout(pwSyncZonesForDate, 0); });

    function pwOpenAddFor(btn) {
        lastOpener = btn;
        resetForm();
        pwSetDate(btn.dataset.date);
        pwFillZones(btn.dataset.date, '');
        periodSel.value = '';
        setMode(btn.dataset.add === 'personal' ? 'personal' : 'task');
        openModal();
        if (mode === 'task') {
            searchInput.focus();
            if (typeof pwFetchBrowse === 'function') pwFetchBrowse();
        } else titleInput.focus();
    }
    /* Delegated so the + button keeps working after a column refresh. */
    board.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-day-add], [data-add]') : null;
        if (!btn || !board.contains(btn)) return;
        e.preventDefault();
        pwOpenAddFor(btn);
    });

    var searchTimer = null;
    var selectedTasks = new Map();
    var pwCurrentProject = null;
    var pwBrowseCache = {};
    var multiBar = document.getElementById('pwMultiBar');
    var multiCount = document.getElementById('pwMultiCount');
    var crumbsBox = document.getElementById('pwCrumbs');
    var foldersBox = document.getElementById('pwFolders');
    var browseUrl = @json(route('plans.browse'));

    function pwRefreshMultiBar() {
        if (!multiBar) return;
        if (selectedTasks.size > 0) {
            multiBar.style.display = 'flex';
            multiCount.textContent = String(selectedTasks.size);
        } else {
            multiBar.style.display = 'none';
        }
        var saveBtn = document.getElementById('pwSave');
        if (saveBtn && mode === 'task' && !editingId) {
            saveBtn.textContent = selectedTasks.size > 1
                ? saveBtn.dataset.bulkLabel || ('+ ' + selectedTasks.size)
                : @json(__('Save'));
        }
        if (typeof pwRefreshGroupBox === 'function') pwRefreshGroupBox();
    }

    function pwGroupInfo() {
        var arr = Array.from(selectedTasks.values());
        if (arr.length < 2) return null;
        var parentIds = {};
        var projectIds = {};
        var parentTitle = null;
        var projectName = null;
        arr.forEach(function (t) {
            if (t.parent_id) parentIds[t.parent_id] = true;
            if (t.project_id) projectIds[t.project_id] = true;
            if (t.parent_title && !parentTitle) parentTitle = t.parent_title;
            if ((t.project || t.project_path) && !projectName) projectName = t.project || t.project_path;
        });
        var pKeys = Object.keys(parentIds);
        var jKeys = Object.keys(projectIds);
        var commonParent = pKeys.length === 1 ? parseInt(pKeys[0], 10) : null;
        // Tasks without parent (parent_id null) share "no parent" only if ALL have none.
        var allNoParent = arr.every(function (t) { return !t.parent_id; });
        var commonProject = jKeys.length === 1 ? parseInt(jKeys[0], 10) : null;
        var title = null;
        var kind = null;
        if (commonParent && parentTitle) { title = parentTitle; kind = 'parent'; }
        else if (commonProject && projectName) { title = projectName; kind = 'project'; }
        else if (parentTitle) { title = parentTitle; kind = 'parent-mixed'; }
        else if (projectName) { title = projectName; kind = 'project-mixed'; }
        return { count: arr.length, commonParent: commonParent, allNoParent: allNoParent, commonProject: commonProject, title: title, kind: kind };
    }

    function pwRefreshGroupBox() {
        var box = document.getElementById('pwGroupBox');
        if (!box) return;
        var info = pwGroupInfo();
        if (!info || mode !== 'task' || editingId) { box.hidden = true; return; }
        box.hidden = false;
        var hint = document.getElementById('pwGroupHint');
        if (hint) {
            var base = @json(__('Add :n tasks as')) + ' ';
            hint.textContent = base.replace(':n', info.count) + (info.title ? ('«' + info.title + '»') : '');
        }
        var titleInputG = document.getElementById('pwGroupTitle');
        var sub = document.getElementById('pwGroupSub');
        if (titleInputG && !titleInputG.dataset.touched) {
            titleInputG.value = info.title ? (info.title + ' (' + info.count + ')') : '';
        }
        if (sub) {
            if (info.commonParent) sub.textContent = @json(__('Grouped by parent task — completing children updates the parent.'));
            else if (info.commonProject) sub.textContent = @json(__('Grouped by section — one study box for the whole section.'));
            else sub.textContent = @json(__('Mixed selection — grouped card will be standalone.'));
        }
        var wrap = document.getElementById('pwGroupTitleWrap');
        var checked = document.querySelector('input[name="pwAddMode"]:checked');
        if (wrap) wrap.hidden = !(checked && checked.value === 'grouped');
    }

    function pwMetaLine(t, browseMode) {
        var parts = [];
        if (!browseMode) {
            if (t.project_path) parts.push(t.project_path);
            else if (t.project) parts.push(t.project);
        }
        if (t.parent_title) parts.push('› ' + t.parent_title);
        var info = [];
        if (t.weight !== null && t.weight !== undefined) info.push(@json(__('Weight')) + ': ' + t.weight);
        if (t.planned_pages !== null && t.planned_pages !== undefined) info.push(t.planned_pages + ' ' + @json(__('pages')));
        else if (t.volume !== null && t.volume !== undefined) info.push(t.volume);
        if (t.due_date) info.push(t.due_date);
        var head = parts.join(' / ');
        var tail = info.join(' · ');
        return tail ? (head ? head + ' · ' + tail : tail) : head;
    }

    function pwTypeMeta(type) {
        var map = {
            project: { label: @json(__('Project')), color: '#6366f1' },
            subproject: { label: @json(__('Sub-project')), color: '#7c3aed' },
            chapter: { label: @json(__('Chapter')), color: '#d97706' },
            section: { label: @json(__('Section')), color: '#db2777' },
            lesson: { label: @json(__('Lesson')), color: '#0891b2' },
            orphan: { label: @json(__('No project')), color: '#92400e' }
        };
        return map[type] || { label: type, color: '#64748b' };
    }

    function pwDueMeta(due) {
        if (!due) return null;
        try {
            var today = new Date(); today.setHours(0, 0, 0, 0);
            var d = new Date(due + 'T00:00:00');
            var diff = Math.round((d - today) / 86400000);
            if (diff === 0) return { cls: 'today', text: @json(__('Today')) };
            if (diff === 1) return { cls: '', text: @json(__('Tomorrow')) };
            if (diff === -1) return { cls: 'overdue', text: @json(__('1d late')) };
            if (diff < -1) return { cls: 'overdue', text: @json(__(':days d late')).replace(':days', Math.abs(diff)) };
            return { cls: '', text: @json(__(':days d left')).replace(':days', diff) };
        } catch (_) { return { cls: '', text: due }; }
    }

    function pwBadge(text, cls, icon) {
        var s = document.createElement('span');
        s.className = 'pw-badge ' + (cls || '');
        if (icon) { var i = document.createElement('i'); i.className = 'bi ' + icon; s.appendChild(i); }
        var t = document.createElement('span'); t.textContent = text;
        s.appendChild(t);
        return s;
    }

    function pwRenderTasks(list, browseMode) {
        resultsBox.innerHTML = '';
        var tasksTitle = document.getElementById('pwTasksTitle');
        var tasksCount = document.getElementById('pwTasksCount');
        if (tasksTitle) tasksTitle.hidden = !(list && list.length);
        if (tasksCount) tasksCount.textContent = String((list || []).length);
        var rows = [];
        (list || []).forEach(function (t) {
            var row = document.createElement('label');
            row.className = 'pw-task pw-search-item' + (selectedTasks.has(t.id) ? ' is-checked' : '');
            row.dataset.taskId = t.id;
            row.dataset.depth = t.depth || 0;
            if (t.parent_id) row.dataset.parentId = t.parent_id;
            if (browseMode && t.depth) {
                row.style.marginInlineStart = Math.min(t.depth, 4) * 16 + 'px';
                row.style.borderInlineStart = '3px solid #c4b5fd';
            }
            if (t.has_children) {
                var tg = document.createElement('button');
                tg.type = 'button';
                tg.className = 'pw-task-toggle';
                tg.style.cssText = 'border:none;background:#eef2ff;color:#4f46e5;border-radius:8px;width:26px;height:26px;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;cursor:pointer;margin-top:1px;';
                tg.innerHTML = '<i class="bi bi-chevron-down"></i>';
                tg.title = @json(__('Expand / Collapse'));
                tg.addEventListener('click', function (ev) {
                    ev.preventDefault(); ev.stopPropagation();
                    var collapsed = row.classList.toggle('is-collapsed');
                    tg.innerHTML = collapsed ? '<i class="bi bi-chevron-left"></i>' : '<i class="bi bi-chevron-down"></i>';
                    var myDepth = parseInt(row.dataset.depth || '0', 10);
                    var nxt = row.nextElementSibling;
                    while (nxt && nxt.hasAttribute && nxt.hasAttribute('data-task-id')) {
                        var d = parseInt(nxt.dataset.depth || '0', 10);
                        if (d <= myDepth) break;
                        // Only hide direct cascade: if any ancestor collapsed, stay hidden.
                        if (collapsed) { nxt.style.display = 'none'; }
                        else {
                            // Re-show only if no collapsed ancestor above it.
                            var p = nxt.previousElementSibling;
                            var hide = false;
                            var cd = d;
                            while (p && p.hasAttribute && p.hasAttribute('data-task-id')) {
                                var pd = parseInt(p.dataset.depth || '0', 10);
                                if (pd < cd) {
                                    if (p.classList.contains('is-collapsed')) { hide = true; break; }
                                    cd = pd;
                                    if (cd <= myDepth) break;
                                }
                                p = p.previousElementSibling;
                            }
                            if (!hide) nxt.style.display = '';
                        }
                        nxt = nxt.nextElementSibling;
                    }
                });
                row.appendChild(tg);
            } else {
                var sp = document.createElement('span');
                sp.style.cssText = 'width:26px;flex-shrink:0;';
                row.appendChild(sp);
            }
            var cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.className = 'pw-check';
            cb.style.marginTop = '2px';
            cb.checked = selectedTasks.has(t.id);
            cb.addEventListener('change', function () {
                if (cb.checked) selectedTasks.set(t.id, t);
                else selectedTasks.delete(t.id);
                row.classList.toggle('is-checked', cb.checked);
                chosenTaskId = selectedTasks.size === 1 ? Array.from(selectedTasks.keys())[0] : null;
                pwRefreshMultiBar();
                if (selectedTasks.size === 1) pwLoadSingleMeta(t);
            });
            var meta = document.createElement('span');
            meta.className = 'meta';
            meta.style.flex = '1';
            var s1 = document.createElement('p'); s1.className = 't'; s1.textContent = t.title;
            meta.appendChild(s1);
            if (!browseMode && (t.project_path || t.project)) {
                var path = document.createElement('div');
                path.style.cssText = 'font-size:11px;color:#7c3aed;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;';
                path.textContent = '📁 ' + (t.project_path || t.project);
                meta.appendChild(path);
            }
            if (t.parent_title) {
                var par = document.createElement('div');
                par.style.cssText = 'font-size:11px;color:#64748b;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;';
                par.textContent = '↳ ' + t.parent_title;
                meta.appendChild(par);
            }
            var badges = document.createElement('div');
            badges.className = 'badges';
            if (t.priority) {
                var pl = String(t.priority).toLowerCase();
                badges.appendChild(pwBadge(pl, pl === 'high' ? 'pri-high' : (pl === 'medium' ? 'pri-medium' : 'pri-low'), 'bi-flag'));
            }
            var dm = pwDueMeta(t.due_date);
            if (dm) badges.appendChild(pwBadge(dm.text + (t.due_date ? ' · ' + t.due_date : ''), 'due ' + dm.cls, 'bi-calendar-event'));
            else if (t.due_date) badges.appendChild(pwBadge(t.due_date, 'due', 'bi-calendar-event'));
            if (t.planned_pages !== null && t.planned_pages !== undefined) badges.appendChild(pwBadge(t.planned_pages + ' ' + @json(__('pages')), 'spec', 'bi-book'));
            else if (t.volume !== null && t.volume !== undefined) badges.appendChild(pwBadge(String(t.volume), 'spec', 'bi-layers'));
            if (t.weight !== null && t.weight !== undefined) badges.appendChild(pwBadge(@json(__('Weight')) + ': ' + t.weight, 'spec', 'bi-speedometer2'));
            if (t.estimated_hours !== null && t.estimated_hours !== undefined) badges.appendChild(pwBadge(t.estimated_hours + 'h', 'spec', 'bi-stopwatch'));
            if (t.has_children) badges.appendChild(pwBadge((t.children_count || '') + ' ' + @json(__('Subtasks')), 'kids', 'bi-diagram-3'));
            if (badges.children.length) meta.appendChild(badges);
            row.appendChild(cb);
            row.appendChild(meta);
            resultsBox.appendChild(row);
        });
        if (!(list || []).length && !(foldersBox && foldersBox.children.length)) {
            resultsBox.innerHTML = '<p class="cu-hint">' + @json(__('No tasks found. Create one to get started.')) + '</p>';
            if (tasksTitle) tasksTitle.hidden = true;
        }
    }

    function pwRenderCurrent(current) {
        var box = document.getElementById('pwCurrent');
        if (!box) return;
        box.innerHTML = '';
        if (!current) return;
        var tm = pwTypeMeta(current.type);
        var card = document.createElement('div');
        card.className = 'pw-current';
        var name = document.createElement('p'); name.className = 'pw-current-name'; name.textContent = current.name;
        card.appendChild(name);
        if (current.path) {
            var path = document.createElement('p'); path.className = 'pw-current-path'; path.textContent = current.path;
            card.appendChild(path);
        }
        var meta = document.createElement('div'); meta.className = 'pw-current-meta';
        var typ = document.createElement('span');
        typ.style.cssText = 'font-size:10px;font-weight:800;border-radius:10px;padding:2px 8px;background:' + tm.color + '14;color:' + tm.color + ';border:1px solid ' + tm.color + '33;';
        typ.textContent = tm.label;
        meta.appendChild(typ);
        if (current.total_tasks !== undefined) {
            var st = document.createElement('span');
            st.textContent = (current.open_tasks || 0) + ' / ' + current.total_tasks + ' ' + @json(__('open'));
            meta.appendChild(st);
            var pct = document.createElement('span');
            pct.textContent = (current.progress || 0) + '%';
            meta.appendChild(pct);
        }
        card.appendChild(meta);
        if (current.total_tasks) {
            var pb = document.createElement('div'); pb.className = 'pw-pb';
            var fill = document.createElement('span'); fill.style.width = (current.progress || 0) + '%';
            pb.appendChild(fill);
            card.appendChild(pb);
        }
        box.appendChild(card);
    }

    function pwRenderCrumbs(breadcrumb, current) {
        if (!crumbsBox) return;
        crumbsBox.innerHTML = '';
        var mk = function (label, pid, isCurrent, isHome) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'pw-crumb' + (isCurrent ? ' is-current' : '');
            b.title = label;
            if (isHome) {
                var hi = document.createElement('i'); hi.className = 'bi bi-house';
                b.appendChild(hi);
            }
            var tx = document.createElement('span'); tx.textContent = label; tx.style.overflow = 'hidden'; tx.style.textOverflow = 'ellipsis';
            b.appendChild(tx);
            if (!isCurrent) b.addEventListener('click', function () { pwNavigate(pid); });
            return b;
        };
        crumbsBox.appendChild(mk(@json(__('All projects')), null, !current, true));
        (breadcrumb || []).forEach(function (c, idx, arr) {
            var sep = document.createElement('span'); sep.className = 'pw-crumb-sep'; sep.textContent = '/';
            crumbsBox.appendChild(sep);
            var isLast = idx === arr.length - 1;
            crumbsBox.appendChild(mk(c.name, c.id, isLast, false));
        });
    }

    var pwFolderPreviewCache = {};

    function pwRenderFolders(folders) {
        if (!foldersBox) return;
        foldersBox.innerHTML = '';
        var ft = document.getElementById('pwFoldersTitle');
        var fc = document.getElementById('pwFoldersCount');
        if (ft) ft.hidden = !(folders && folders.length);
        if (fc) fc.textContent = String((folders || []).length);
        (folders || []).forEach(function (f) {
            var tm = pwTypeMeta(f.type);
            var wrap = document.createElement('div');
            var btn = document.createElement('div');
            btn.className = 'pw-folder';
            btn.setAttribute('role', 'button');
            btn.tabIndex = 0;
            var ico = document.createElement('span');
            ico.className = 'pw-folder-ico' + (f.type === 'orphan' ? ' orphan' : '');
            var ii = document.createElement('i'); ii.className = (f.type === 'orphan') ? 'bi bi-inbox' : 'bi bi-folder-fill';
            ico.appendChild(ii);
            var main = document.createElement('span'); main.className = 'pw-folder-main'; main.style.minWidth = '0'; main.style.flex = '1'; main.style.cursor = 'pointer';
            var nm = document.createElement('p'); nm.className = 'pw-folder-name'; nm.textContent = f.name; nm.title = f.name + ' — ' + @json(__('Open details'));
            main.appendChild(nm);
            var sub = document.createElement('div'); sub.className = 'pw-folder-sub';
            var typ = document.createElement('span'); typ.className = 'typ'; typ.textContent = tm.label;
            typ.style.color = tm.color; typ.style.background = tm.color + '14'; typ.style.borderColor = tm.color + '33';
            sub.appendChild(typ);
            var cnt = document.createElement('span');
            cnt.textContent = (f.open_tasks || 0) + ' / ' + (f.total_tasks !== undefined ? f.total_tasks : f.open_tasks) + ' ' + @json(__('open'));
            sub.appendChild(cnt);
            if (f.progress !== undefined && f.total_tasks) {
                var pct = document.createElement('span'); pct.textContent = f.progress + '%';
                sub.appendChild(pct);
            }
            main.appendChild(sub);
            if (f.progress !== undefined && f.total_tasks) {
                var pb = document.createElement('div'); pb.className = 'pw-pb'; pb.style.marginTop = '6px';
                var fill = document.createElement('span'); fill.style.width = (f.progress || 0) + '%';
                pb.appendChild(fill);
                main.appendChild(pb);
            }
            var side = document.createElement('span');
            side.style.cssText = 'display:flex;flex-direction:column;align-items:flex-end;gap:4px;flex-shrink:0;';
            var badge = document.createElement('span'); badge.className = 'cnt'; badge.textContent = f.open_tasks;
            side.appendChild(badge);
            var actions = document.createElement('span');
            actions.style.cssText = 'display:flex;gap:4px;';
            var expBtn = document.createElement('button');
            expBtn.type = 'button';
            expBtn.className = 'pw-folder-chev';
            expBtn.style.cssText = 'border:1px solid #e2e8f0;background:#fff;border-radius:8px;width:30px;height:30px;display:inline-flex;align-items:center;justify-content:center;color:#64748b;cursor:pointer;';
            expBtn.innerHTML = '<i class="bi bi-chevron-down"></i>';
            expBtn.title = @json(__('Expand / Collapse'));
            var goBtn = document.createElement('button');
            goBtn.type = 'button';
            goBtn.style.cssText = 'border:none;background:#059669;color:#fff;border-radius:8px;width:30px;height:30px;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;';
            goBtn.innerHTML = '<i class="bi bi-chevron-left"></i>';
            goBtn.title = @json(__('Open details'));
            actions.appendChild(expBtn);
            actions.appendChild(goBtn);
            side.appendChild(actions);
            btn.appendChild(ico);
            btn.appendChild(main);
            btn.appendChild(side);
            main.addEventListener('click', function () { pwNavigate(f.id); });
            goBtn.addEventListener('click', function (e) { e.stopPropagation(); pwNavigate(f.id); });
            wrap.appendChild(btn);
            var preview = document.createElement('div');
            preview.hidden = true;
            preview.style.cssText = 'display:flex;flex-direction:column;gap:6px;margin:6px 0 6px 12px;padding-inline-start:10px;border-inline-start:2px dashed #cbd5e1;';
            wrap.appendChild(preview);
            var expanded = false;
            var loaded = false;
            expBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                expanded = !expanded;
                expBtn.innerHTML = expanded ? '<i class="bi bi-chevron-up"></i>' : '<i class="bi bi-chevron-down"></i>';
                preview.hidden = !expanded;
                if (!expanded) return;
                if (loaded) return;
                preview.innerHTML = '<p class="cu-hint">' + @json(__('Loading…')) + '</p>';
                var key = String(f.id);
                var renderPreview = function (data) {
                    preview.innerHTML = '';
                    (data.child_projects || []).forEach(function (sf) {
                        var stm = pwTypeMeta(sf.type);
                        var srow = document.createElement('button');
                        srow.type = 'button';
                        srow.style.cssText = 'display:flex;align-items:center;gap:8px;border:1px solid #e2e8f0;background:#f8fafc;border-radius:10px;padding:7px 10px;font-size:12.5px;font-weight:700;color:#0f172a;cursor:pointer;text-align:start;width:100%;';
                        srow.innerHTML = '';
                        var si = document.createElement('i'); si.className = 'bi bi-folder'; si.style.color = stm.color;
                        var snm = document.createElement('span'); snm.textContent = sf.name; snm.style.flex = '1'; snm.style.overflow = 'hidden'; snm.style.textOverflow = 'ellipsis'; snm.style.whiteSpace = 'nowrap';
                        var sc = document.createElement('span'); sc.style.cssText = 'font-size:11px;font-weight:800;color:#065f46;background:#d1fae5;border-radius:12px;padding:1px 8px;'; sc.textContent = sf.open_tasks;
                        srow.appendChild(si); srow.appendChild(snm); srow.appendChild(sc);
                        srow.addEventListener('click', function () { pwNavigate(sf.id); });
                        preview.appendChild(srow);
                    });
                    (data.tasks || []).slice(0, 30).forEach(function (t) {
                        var trow = document.createElement('label');
                        trow.style.cssText = 'display:flex;align-items:center;gap:8px;border:1px solid #e2e8f0;background:#fff;border-radius:10px;padding:7px 10px;font-size:12.5px;cursor:pointer;';
                        if (t.depth) trow.style.marginInlineStart = Math.min(t.depth, 3) * 12 + 'px';
                        var c2 = document.createElement('input'); c2.type = 'checkbox'; c2.className = 'pw-check';
                        c2.checked = selectedTasks.has(t.id);
                        c2.addEventListener('change', function () {
                            if (c2.checked) selectedTasks.set(t.id, t);
                            else selectedTasks.delete(t.id);
                            chosenTaskId = selectedTasks.size === 1 ? Array.from(selectedTasks.keys())[0] : null;
                            pwRefreshMultiBar();
                        });
                        var tt = document.createElement('span'); tt.style.cssText = 'flex:1;min-width:0;font-weight:700;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;'; tt.textContent = t.title; tt.title = t.title;
                        trow.appendChild(c2); trow.appendChild(tt);
                        preview.appendChild(trow);
                    });
                    if ((data.tasks || []).length > 30) {
                        var more = document.createElement('button');
                        more.type = 'button';
                        more.style.cssText = 'border:none;background:none;color:#059669;font-weight:800;font-size:12px;cursor:pointer;';
                        more.textContent = @json(__('Open details')) + ' (' + data.tasks.length + ')';
                        more.addEventListener('click', function () { pwNavigate(f.id); });
                        preview.appendChild(more);
                    }
                    if (!(data.child_projects || []).length && !(data.tasks || []).length) {
                        preview.innerHTML = '<p class="cu-hint">' + @json(__('No tasks found. Create one to get started.')) + '</p>';
                    }
                };
                if (pwFolderPreviewCache[key]) { renderPreview(pwFolderPreviewCache[key]); loaded = true; return; }
                fetch(browseUrl + '?project_id=' + encodeURIComponent(f.id), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) { return r.json(); }).then(function (j) {
                        if (!j || !j.ok) throw new Error('bad');
                        pwFolderPreviewCache[key] = j;
                        loaded = true;
                        if (expanded) renderPreview(j);
                    }).catch(function () { preview.innerHTML = '<p class="cu-hint">' + @json(__('Could not load projects. Please try again.')) + '</p>'; });
            });
            foldersBox.appendChild(wrap);
        });
    }

    function pwFetchBrowse() {
        var hasPid = (pwCurrentProject !== null && pwCurrentProject !== undefined);
        var url = browseUrl + (hasPid ? '?project_id=' + encodeURIComponent(pwCurrentProject) : '');
        if (foldersBox) foldersBox.innerHTML = '<p class="cu-hint">' + @json(__('Loading…')) + '</p>';
        if (resultsBox) resultsBox.innerHTML = '';
        fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                var ct = r.headers.get('content-type') || '';
                if (!r.ok || ct.indexOf('application/json') === -1) {
                    throw new Error('bad-response-' + r.status);
                }
                return r.json();
            }).then(function (j) {
                if (!j || !j.ok) throw new Error('bad-payload');
                pwRenderCrumbs(j.breadcrumb || [], j.current);
                pwRenderCurrent(j.current);
                pwRenderFolders(j.child_projects || []);
                pwRenderTasks(j.tasks || [], true);
            }).catch(function () {
                if (foldersBox) foldersBox.innerHTML = '';
                if (resultsBox) resultsBox.innerHTML = '<p class="cu-hint">' + @json(__('Could not load projects. Please try again.')) + '</p>';
            });
    }

    function pwNavigate(pid) {
        pwCurrentProject = (pid === null || pid === undefined || pid === '') ? null : pid;
        pwFetchBrowse();
    }

    function pwFetchTasks() {
        var q = (searchInput.value || '').trim();
        if (q === '') {
            pwFetchBrowse();
            return;
        }
        var url = searchUrl + '?q=' + encodeURIComponent(q);
        if (pwCurrentProject !== null && pwCurrentProject !== undefined) url += '&project_id=' + encodeURIComponent(pwCurrentProject);
        fetch(url, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then(function (r) {
            var ct = r.headers.get('content-type') || '';
            if (!r.ok || ct.indexOf('application/json') === -1) throw new Error('bad-response');
            return r.json();
        }).then(function (j) {
            var cur = document.getElementById('pwCurrent');
            if (cur) cur.innerHTML = '';
            if (crumbsBox) crumbsBox.innerHTML = '';
            if (foldersBox) { foldersBox.innerHTML = ''; var ft2 = document.getElementById('pwFoldersTitle'); if (ft2) ft2.hidden = true; }
            pwRenderTasks(j.tasks || [], false);
        }).catch(function () {
            if (resultsBox) resultsBox.innerHTML = '<p class="cu-hint">' + @json(__('Could not load projects. Please try again.')) + '</p>';
        });
    }

    function pwLoadSingleMeta(t) {
        var statsBox = document.getElementById('pwTaskStats');
        if (statsBox) {
            statsBox.hidden = false;
            statsBox.textContent = @json(__('Loading plan stats…'));
            fetch('/plans/tasks/' + t.id + '/split/preview?mode=parts_count&parts_count=2', {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }).then(function (r) { return r.json(); }).then(function (j) {
                if (!j.ok) { statsBox.hidden = true; return; }
                var s = j.stats || {};
                var fmt = function (v) { return (v === null || v === undefined) ? '–' : v; };
                statsBox.textContent = @json(__('Planned')) + ': ' + fmt(s.planned_pages) + ' · ' + @json(__('Scheduled')) + ': ' + fmt(s.scheduled_pages) + ' · ' + @json(__('Done')) + ': ' + fmt(s.done_pages) + ' · ' + @json(__('Unscheduled')) + ': ' + fmt(s.unscheduled_pages);
            }).catch(function () { statsBox.hidden = true; });
        }
        if (window.TaskEstimate) {
            window.TaskEstimate.fetch(t.id).then(function (est) {
                if (!est || !est.ok) return;
                window.TaskEstimate.fillInto({
                    minutesInput: minutesInput,
                    qtyInput: qtyInput,
                    unitInput: qtyUnitInput,
                    hintEl: document.getElementById('pwEstimateHint'),
                }, est);
                if (est.needs_input) {
                    window.TaskEstimate.askForInputs(t.id, est.unit_label).then(function (got) {
                        if (!got) return;
                        if (got.minutes) minutesInput.value = Math.round(got.minutes);
                        if (got.volume) qtyInput.value = got.volume;
                    });
                }
            }).catch(function () {});
        }
    }

    searchInput.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(pwFetchTasks, 250);
    });
    var clearSelBtn = document.getElementById('pwClearSel');
    if (clearSelBtn) {
        clearSelBtn.addEventListener('click', function () {
            selectedTasks.clear();
            chosenTaskId = null;
            var gt = document.getElementById('pwGroupTitle');
            if (gt) gt.dataset.touched = '';
            var defRadio = document.querySelector('input[name="pwAddMode"][value="separate"]');
            if (defRadio) defRadio.checked = true;
            pwFetchTasks();
            pwRefreshMultiBar();
        });
    }
    document.querySelectorAll('input[name="pwAddMode"]').forEach(function (r) {
        r.addEventListener('change', function () {
            var wrap = document.getElementById('pwGroupTitleWrap');
            if (wrap) wrap.hidden = !(document.querySelector('input[name="pwAddMode"]:checked') || {}).value || (document.querySelector('input[name="pwAddMode"]:checked').value !== 'grouped');
            pwRefreshMultiBar();
        });
    });
    var pwGroupTitleEl = document.getElementById('pwGroupTitle');
    if (pwGroupTitleEl) {
        pwGroupTitleEl.addEventListener('input', function () { pwGroupTitleEl.dataset.touched = '1'; });
    }

    document.getElementById('pwChosenClear').addEventListener('click', function () {
        chosenTaskId = null;
        chosenBox.hidden = true;
    });

    // Re-estimate minutes when the quantity changes (split parts).
    var qtyTimer = null;
    qtyInput.addEventListener('input', function () {
        if (!chosenTaskId || !window.TaskEstimate) return;
        clearTimeout(qtyTimer);
        qtyTimer = setTimeout(function () {
            var q = qtyInput.value === '' ? null : parseFloat(qtyInput.value);
            if (q === null || isNaN(q)) return;
            window.TaskEstimate.fetch(chosenTaskId, q).then(function (est) {
                if (!est || !est.ok || est.minutes === null || est.minutes === undefined) return;
                minutesInput.value = est.minutes;
                var hint = document.getElementById('pwEstimateHint');
                if (hint && est.source) { hint.textContent = est.reason || ''; hint.style.display = ''; }
            }).catch(function () {});
        }, 400);
    });

    document.getElementById('pwSave').addEventListener('click', function () {
        hidePwError();
        var saveBtn = document.getElementById('pwSave');
        var payload = {
            date: dateInput.value,
            period: periodSel.value === '' ? null : periodSel.value,
            day_zone_id: zoneSel && zoneSel.value !== '' ? parseInt(zoneSel.value, 10) : null,
            start_time: startInput.value === '' ? null : startInput.value,
            end_time: endInput.value === '' ? null : endInput.value,
            expected_minutes: minutesInput.value === '' ? null : parseInt(minutesInput.value, 10),
            expected_quantity: qtyInput.value === '' ? null : parseFloat(qtyInput.value),
            quantity_unit: qtyUnitInput.value === '' ? null : qtyUnitInput.value,
        };
        if (mode === 'task' && !editingId) {
            var ids = Array.from(selectedTasks.keys());
            if (chosenTaskId && ids.indexOf(chosenTaskId) === -1) ids.push(chosenTaskId);
            if (!ids.length) { showPwError(@json(__('Choose a task first.'))); searchInput.focus(); return; }
            payload.week_start = weekStart;
            var addModeEl = document.querySelector('input[name="pwAddMode"]:checked');
            var addMode = (ids.length > 1 && addModeEl) ? addModeEl.value : 'separate';
            var bulkReq;
            if (ids.length > 1 && addMode === 'grouped') {
                var ginfo = (typeof pwGroupInfo === 'function') ? pwGroupInfo() : null;
                var gtitleEl = document.getElementById('pwGroupTitle');
                var gtitle = gtitleEl ? gtitleEl.value.trim() : '';
                if (!gtitle) { showPwError(@json(__('Enter a title for the grouped card.'))); if (gtitleEl) gtitleEl.focus(); return; }
                // Prefer linking the shared parent task so progress/stats stay live;
                // otherwise fall back to a standalone titled card.
                if (ginfo && ginfo.commonParent) {
                    payload.task_id = ginfo.commonParent;
                    payload.title = null;
                } else {
                    payload.task_id = null;
                    payload.title = gtitle;
                }
                bulkReq = post(storeUrl, payload);
            } else if (ids.length > 1) {
                payload.task_ids = ids;
                bulkReq = post(bulkUrl, payload);
            } else {
                payload.task_id = ids[0];
                payload.title = null;
                bulkReq = post(storeUrl, payload);
            }
            setPwSaving(true);
            bulkReq.then(function (res) {
                setPwSaving(false);
                if (!res.body.ok) { showPwError(failMsg); return; }
                var day = (res.body.items && res.body.items[0] ? res.body.items[0].date : null)
                    || (res.body.item ? res.body.item.date : payload.date);
                refreshDayColumn(day);
                closeModals();
                resetForm();
                refreshGoalCard();
                pwToast(@json(__('Saved.')));
            }).catch(function () { setPwSaving(false); showPwError(failMsg); });
            return;
        }
        if (mode === 'task') {
            if (!chosenTaskId && !editingId) { showPwError(@json(__('Choose a task first.'))); searchInput.focus(); return; }
            if (chosenTaskId) payload.task_id = chosenTaskId;
            payload.title = null;
        } else {
            if (titleInput.value.trim() === '' && !editingId) { showPwError(@json(__('Enter a title first.'))); titleInput.focus(); return; }
            payload.title = titleInput.value.trim() === '' ? null : titleInput.value.trim();
            payload.task_id = null;
        }

        var req;
        var editingOldDate = null;
        if (editingId) {
            var editingCard = board.querySelector('[data-item="' + editingId + '"]');
            editingOldDate = editingCard ? editingCard.dataset.date : null;
            req = put(@json(route('plans.items.update', ['item' => '__ID__'])).replace('__ID__', editingId), payload);
        } else {
            payload.week_start = weekStart;
            req = post(storeUrl, payload);
        }
        setPwSaving(true);
        req.then(function (res) {
            setPwSaving(false);
            if (!res.body.ok) { showPwError(failMsg); return; }
            // Server re-renders the whole column (counts, capacity, rows).
            var newDay = (res.body.item && res.body.item.date) ? res.body.item.date : payload.date;
            refreshDayColumn(newDay);
            if (editingOldDate && editingOldDate !== newDay) refreshDayColumn(editingOldDate);
            closeModals();
            resetForm();
            refreshGoalCard();
            pwToast(@json(__('Saved.')));
        }).catch(function () { setPwSaving(false); showPwError(failMsg); });
    });

    function refreshGoalCard() {
        var url = @json(route('goals.weeks.card', ['weekStart' => '__WS__'])).replace('__WS__', weekStart);
        fetch(url, { headers: { 'Accept': 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j || !j.ok || !j.html) return;
            document.querySelectorAll('[data-goal-card]').forEach(function (el) {
                var tmp = document.createElement('div');
                tmp.innerHTML = j.html;
                var fresh = tmp.firstElementChild;
                if (fresh) {
                    el.replaceWith(fresh);
                    if (window.wireGoalCard) window.wireGoalCard(fresh);
                }
            });
        }).catch(function () { /* keep old goal card, no reload */ });
    }

    /* ── Card actions (delegated) ── */
    board.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-action]');
        if (!btn) return;
        var card = btn.closest('[data-item]');
        var id = card.dataset.id;

        if (btn.dataset.action === 'workout-skip') {
            (async function () {
                var ok = (typeof confirmSwal === 'function') ? await confirmSwal(@json(__('Mark this workout as not done for this day?')), { isDelete: true }) : confirm(@json(__('Mark this workout as not done for this day?')));
                if (!ok) return;
                var dayKey = card ? card.dataset.date : null;
                del(@json(route('plans.items.destroy', ['item' => '__ID__'])).replace('__ID__', id)).then(function (res) {
                    if (!res.body.ok) { pwToast(failMsg); return; }
                    if (dayKey) refreshDayColumn(dayKey);
                    refreshGoalCard();
                    pwToast(@json(__('Done.')));
                });
            })();
            return;
        }

        if (btn.dataset.action === 'delete') {
            (async function () {
                var ok = (typeof confirmSwal === 'function') ? await confirmSwal(@json(__('Remove this allocation? The task itself stays untouched.')), { isDelete: true }) : confirm(@json(__('Remove this allocation? The task itself stays untouched.')));
                if (!ok) return;
                var dayKey = card ? card.dataset.date : null;
                del(@json(route('plans.items.destroy', ['item' => '__ID__'])).replace('__ID__', id)).then(function (res) {
                    if (!res.body.ok) { pwToast(failMsg); return; }
                    if (dayKey) refreshDayColumn(dayKey);
                    refreshGoalCard();
                    pwToast(@json(__('Removed.')));
                });
            })();
            return;
        }

        if (btn.dataset.action === 'history') {
            fetch(@json(route('plans.items.history', ['item' => '__ID__'])).replace('__ID__', id), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }).then(function (r) { return r.json(); }).then(function (j) {
                var list = document.getElementById('pwHistoryList');
                list.innerHTML = '';
                if (!j.moves || !j.moves.length) {
                    list.innerHTML = '<p class="cu-hint">' + @json(__('No movements yet.')) + '</p>';
                } else {
                    j.moves.forEach(function (m) {
                        var row = document.createElement('div');
                        row.className = 'pw-history-row';
                        var mv = document.createElement('div');
                        mv.className = 'mv';
                        mv.textContent = (m.from_date || '—') + ' → ' + (m.to_date || '—') + ' · ' + m.move_type;
                        row.appendChild(mv);
                        if (m.reason) {
                            var rs = document.createElement('div');
                            rs.className = 'rsn';
                            rs.textContent = m.reason;
                            row.appendChild(rs);
                        }
                        list.appendChild(row);
                    });
                }
                historyModal.hidden = false;
            });
            return;
        }

        if (btn.dataset.action === 'rename') {
            startBundleRename(card, id);
            return;
        }

        if (btn.dataset.action === 'edit') {
            resetForm();
            lastOpener = btn;
            if (btn.dataset.bundle === '1' || card.dataset.bundle === '1') {
                editingBundleId = id;
                editingId = null;
                setMode('bundle');
                pwSetDate(card.dataset.date);
                pwFillZones(card.dataset.date, card.dataset.zoneId || '');
                periodSel.value = card.dataset.period || '';
                startInput.value = card.dataset.startTime || '';
                endInput.value = card.dataset.endTime || '';
                document.getElementById('pwModalTitle').textContent = @json(__('Edit bundle'));
                openModal();
                loadBundleForEdit(id);
                return;
            }
            editingId = id;
            document.getElementById('pwModalTitle').textContent = @json(__('Edit allocation'));
            if (card.dataset.taskId) {
                setMode('task');
                chosenTaskId = parseInt(card.dataset.taskId, 10);
                chosenTitle.textContent = card.querySelector('.pw-item-title').textContent;
                chosenBox.hidden = false;
            } else {
                setMode('personal');
                titleInput.value = card.dataset.title;
            }
            pwSetDate(card.dataset.date);
            pwFillZones(card.dataset.date, card.dataset.zoneId || '');
            periodSel.value = card.dataset.period || '';
            startInput.value = card.dataset.startTime || '';
            endInput.value = card.dataset.endTime || '';
            minutesInput.value = card.dataset.expectedMinutes || '';
            qtyInput.value = card.dataset.expectedQuantity || '';
            qtyUnitInput.value = card.dataset.quantityUnit || '';
            openModal();
            minutesInput.value = card.dataset.expectedMinutes || '';
            qtyInput.value = card.dataset.expectedQuantity || '';
            qtyUnitInput.value = card.dataset.quantityUnit || '';
            openModal();
        }
        var bt = e.target.closest('[data-bundle-timer]');
        if (bt) {
            bt.disabled = true;
            post(@json(route('plans.items.timer', ['item' => '__ID__'])).replace('__ID__', bt.dataset.bundleTimer), {}).then(function (res) {
                bt.disabled = false;
                if (!res.body.ok) { showPwError(failMsg); return; }
                pwToast(@json(__('Timer started.')));
            }).catch(function () { bt.disabled = false; showPwError(failMsg); });
            return;
        }
    });

    /* ── Bundle tab (K1): two steps inside the same modal ── */
    var editingBundleId = null;
    var bundleMembers = [];
    var bundlePreviewCache = {};
    function syncBundlePick() {
        var ids = Array.from(selectedTasks.keys());
        if (chosenTaskId && ids.indexOf(chosenTaskId) === -1) ids.push(chosenTaskId);
        document.getElementById('pwBundleCount').textContent = String(ids.length);
        var nx = document.getElementById('bwNextCount');
        if (nx) nx.textContent = String(ids.length);
        document.getElementById('pwBundleNext').disabled = ids.length === 0;
        var hint = document.getElementById('pwBundlePickHint');
        if (hint) hint.style.display = ids.length ? 'none' : '';
        bwSyncFoot();
    }
    /* ── Bundle picker (planner-parity): search + project tree + priority + multi-select ── */
    var bwTasks = [];
    var bwProjectsLoaded = false;
    var BW_PRIO_COLORS = { high: '#dc2626', medium: '#d97706', low: '#16a34a' };
    function bwProjectVal() {
        var h = document.getElementById('pwBundleProject');
        return h ? (h.value || '') : '';
    }
    function bwPrioVal() {
        var b = document.querySelector('[data-bw-prio] button.active');
        return b ? (b.dataset.prio || '') : '';
    }
    function bwParams(q) {
        var p = new URLSearchParams();
        if (q) p.set('q', q);
        var proj = bwProjectVal();
        if (proj) p.set('project_id', proj);
        var s = p.toString();
        return s ? '?' + s : '';
    }
    function bwNote(text, icon) {
        var box = document.getElementById('pwBundleResults');
        if (!box) return;
        box.replaceChildren();
        var div = document.createElement('div');
        div.className = 'pl-qadd-note';
        var i = document.createElement('i');
        i.className = 'bi ' + (icon || 'bi-inbox');
        div.appendChild(i);
        div.appendChild(document.createTextNode(text));
        box.appendChild(div);
    }
    function bwVisible() {
        var prio = bwPrioVal();
        return prio ? bwTasks.filter(function (t) { return (t.priority || '') === prio; }) : bwTasks.slice();
    }
    function bwDueText(due) {
        if (!due) return null;
        try {
            var today = new Date(); today.setHours(0, 0, 0, 0);
            var d = new Date(due + 'T00:00:00');
            var diff = Math.round((d - today) / 86400000);
            if (diff === 0) return { text: @json(__('Today')), overdue: false };
            if (diff === 1) return { text: @json(__('Tomorrow')), overdue: false };
            if (diff === -1) return { text: @json(__('1d late')), overdue: true };
            if (diff < -1) return { text: @json(__(':days d late')).replace(':days', Math.abs(diff)), overdue: true };
            return { text: @json(__(':days d left')).replace(':days', diff), overdue: false };
        } catch (_) { return { text: due, overdue: false }; }
    }
    function bwRender() {
        var box = document.getElementById('pwBundleResults');
        if (!box) return;
        var search = document.getElementById('pwBundleSearch');
        var q = search ? search.value.trim() : '';
        var tasks = bwVisible();
        var ids = new Set(tasks.map(function (t) { return t.id; }));
        [...selectedTasks.keys()].forEach(function (id) { if (!ids.has(id)) selectedTasks.delete(id); });
        if (chosenTaskId && !ids.has(chosenTaskId)) chosenTaskId = null;
        box.replaceChildren();
        if (!tasks.length) {
            bwNote(q ? @json(__('No matching task in your inbox.')) : @json(__('Your inbox is empty — every task has a date.')), q ? 'bi-search' : 'bi-check2-circle');
        } else {
            tasks.forEach(function (t) {
                var row = document.createElement('label');
                row.className = 'pw-search-item' + (selectedTasks.has(t.id) ? ' is-checked' : '');
                row.setAttribute('role', 'option');
                row.setAttribute('aria-selected', selectedTasks.has(t.id) ? 'true' : 'false');
                var check = document.createElement('input');
                check.type = 'checkbox';
                check.className = 'pw-check';
                check.checked = selectedTasks.has(t.id);
                check.setAttribute('aria-label', t.title);
                check.addEventListener('change', function () {
                    if (check.checked) selectedTasks.set(t.id, t); else selectedTasks.delete(t.id);
                    row.classList.toggle('is-checked', check.checked);
                    row.setAttribute('aria-selected', check.checked ? 'true' : 'false');
                    pwRefreshMultiBar(); syncBundlePick();
                });
                var dot = document.createElement('span');
                dot.className = 'pl-qadd-dot';
                dot.style.background = BW_PRIO_COLORS[t.priority] || '#94a3b8';
                var meta = document.createElement('span');
                meta.style.flex = '1'; meta.style.minWidth = '0';
                var s1 = document.createElement('p');
                s1.className = 't'; s1.textContent = t.title;
                meta.appendChild(s1);
                var sub = [];
                if (t.project_path || t.project) sub.push(t.project_path || t.project);
                if (t.parent_title) sub.push('↳ ' + t.parent_title);
                var due = bwDueText(t.due_date);
                if (due) sub.push(due.text + (t.due_date ? ' · ' + t.due_date : ''));
                if (t.planned_pages !== null && t.planned_pages !== undefined) sub.push(t.planned_pages + ' ' + @json(__('pages')));
                else if (t.volume !== null && t.volume !== undefined) sub.push(String(t.volume));
                if (sub.length) {
                    var s2 = document.createElement('div');
                    s2.style.cssText = 'font-size:11px;color:#8b8d98;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;';
                    if (due && due.overdue) s2.style.color = '#dc2626';
                    s2.textContent = sub.join(' · ');
                    meta.appendChild(s2);
                }
                row.appendChild(check);
                row.appendChild(dot);
                row.appendChild(meta);
                box.appendChild(row);
            });
        }
        bwSyncFoot();
    }
    function bwSyncFoot() {
        var n = selectedTasks.size + ((chosenTaskId && !selectedTasks.has(chosenTaskId)) ? 1 : 0);
        var next = document.getElementById('pwBundleNext');
        if (next) next.disabled = n === 0;
        var nx = document.getElementById('bwNextCount');
        if (nx) nx.textContent = String(n);
        var tasks = bwVisible();
        var allOn = tasks.length > 0 && tasks.every(function (t) { return selectedTasks.has(t.id); });
        var selBtn = document.getElementById('bwSelectAll');
        var selLabel = document.getElementById('bwSelectAllLabel');
        if (selLabel) selLabel.textContent = allOn ? @json(__('Deselect all')) : @json(__('Select all'));
        if (selBtn) selBtn.disabled = tasks.length === 0;
    }
    var bwSearchTimer = null;
    function bwLoad(q) {
        var clear = document.getElementById('pwBundleClear');
        if (clear) clear.hidden = !q;
        bwNote(@json(__('Loading…')), 'bi-arrow-repeat');
        fetch(searchUrl + bwParams(q), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); }).then(function (j) {
                bwTasks = (j.tasks || []).slice(0, 100);
                bwRender(); pwRefreshMultiBar(); syncBundlePick();
            }).catch(function () { bwNote(@json(__('Could not load your inbox.')), 'bi-exclamation-triangle'); });
    }
    function bwLoadProjects() {
        if (bwProjectsLoaded) return;
        bwProjectsLoaded = true;
        fetch(@json(route('plans.projects.search')), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); }).then(function (j) { bwRenderProjectTree(j.projects || [], ''); })
            .catch(function () { bwProjectsLoaded = false; });
    }
    function bwRenderProjectTree(nodes, q) {
        var list = document.getElementById('pwBundleProjectList');
        if (!list) return;
        var query = (q || '').trim().toLowerCase();
        list.innerHTML = '';
        (nodes || []).forEach(function (n) {
            if (query) {
                var hay = ((n.name || '') + ' ' + (n.path || '')).toLowerCase();
                if (!hay.includes(query)) return;
            }
            var row = document.createElement('button');
            row.type = 'button';
            row.className = 'pl-backlog-tree-btn';
            row.style.cssText = 'display:flex;width:100%;text-align:start;padding-left:' + (Math.min(n.depth || 0, 4) * 14 + 4) + 'px;';
            row.textContent = n.name + ' (' + (n.open_tasks || 0) + ')';
            row.title = n.path || n.name;
            row.addEventListener('click', function () { bwSelectProject(String(n.id), n.path || n.name); });
            list.appendChild(row);
        });
    }
    function bwSelectProject(id, label) {
        var hidden = document.getElementById('pwBundleProject');
        var btn = document.getElementById('pwBundleProjectBtn');
        if (hidden) hidden.value = (id === null || id === undefined) ? '' : String(id);
        try { localStorage.setItem('plans.bundle.project', hidden ? (hidden.value || '') : ''); } catch (e) {}
        if (btn) btn.textContent = (id === '' || id === null) ? @json(__('All projects')) : (id === '0' ? @json(__('No project')) : label);
        var menu = document.getElementById('pwBundleProjectMenu');
        if (menu) menu.hidden = true;
        var search = document.getElementById('pwBundleSearch');
        bwLoad(search ? search.value.trim() : '');
    }
    document.getElementById('pwBundleSearch').addEventListener('input', function (e) {
        clearTimeout(bwSearchTimer);
        var q = e.target.value;
        bwSearchTimer = setTimeout(function () { bwLoad(q.trim()); }, 250);
    });
    document.getElementById('pwBundleClear').addEventListener('click', function () {
        var s = document.getElementById('pwBundleSearch');
        s.value = ''; s.focus();
        bwLoad('');
    });
    document.querySelectorAll('[data-bw-prio] button').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('[data-bw-prio] button').forEach(function (x) { x.classList.toggle('active', x === b); });
            bwRender(); bwSyncFoot();
        });
    });
    document.getElementById('bwSelectAll').addEventListener('click', function () {
        var tasks = bwVisible();
        var allOn = tasks.length > 0 && tasks.every(function (t) { return selectedTasks.has(t.id); });
        tasks.forEach(function (t) { if (allOn) selectedTasks.delete(t.id); else selectedTasks.set(t.id, t); });
        var onlyChosen = chosenTaskId && !selectedTasks.has(chosenTaskId);
        if (allOn && onlyChosen) chosenTaskId = null;
        pwRefreshMultiBar(); bwRender(); syncBundlePick();
    });
    (function bwWireProjectMenu() {
        var btn = document.getElementById('pwBundleProjectBtn');
        var menu = document.getElementById('pwBundleProjectMenu');
        var search = document.getElementById('pwBundleProjectSearch');
        if (!btn || !menu) return;
        try {
            var stored = localStorage.getItem('plans.bundle.project') || '';
            var hidden = document.getElementById('pwBundleProject');
            if (hidden && stored) hidden.value = stored;
        } catch (e) {}
        btn.addEventListener('click', function () {
            var willOpen = menu.hidden;
            menu.hidden = !willOpen;
            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (willOpen) {
                bwLoadProjects();
                if (search) { search.value = ''; search.focus(); }
            }
        });
        if (search) search.addEventListener('input', function () {
            fetch(@json(route('plans.projects.search')), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); }).then(function (j) { bwRenderProjectTree(j.projects || [], search.value); })
                .catch(function () {});
        });
        document.querySelectorAll('[data-bw-proj]').forEach(function (b) {
            b.addEventListener('click', function () { bwSelectProject(b.dataset.bwProj, b.textContent.trim()); });
        });
        document.addEventListener('click', function (e) {
            var wrap = btn.parentElement;
            if (wrap && menu && !wrap.contains(e.target)) menu.hidden = true;
        });
        // Restore stored project label once names arrive.
        fetch(@json(route('plans.projects.search')), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); }).then(function (j) {
                var hidden = document.getElementById('pwBundleProject');
                var v = hidden ? hidden.value : '';
                var b = document.getElementById('pwBundleProjectBtn');
                if (!v || !b) return;
                if (v === '0') { b.textContent = @json(__('No project')); return; }
                var f = (j.projects || []).find(function (n) { return String(n.id) === String(v); });
                if (f) b.textContent = f.path || f.name;
            }).catch(function () {});
    })();
    // Initial inbox preview + stored project label, like the planner modal.
    (function bwInitTab() {
        var hidden = document.getElementById('pwBundleProject');
        try {
            var stored = localStorage.getItem('plans.bundle.project') || '';
            if (hidden && stored) hidden.value = stored;
        } catch (e) {}
        bwLoad('');
    })();
    document.getElementById('pwBundleNext').addEventListener('click', function () {
        var ids = Array.from(selectedTasks.keys());
        if (chosenTaskId && ids.indexOf(chosenTaskId) === -1) ids.push(chosenTaskId);
        if (!ids.length) { showPwError(@json(__('Choose a task first.'))); return; }
        previewBundle(ids, {});
    });
    document.getElementById('pwBundleBack').addEventListener('click', function () {
        document.getElementById('pwBundleStep2').hidden = true;
        document.getElementById('pwBundleStep1').hidden = false;
    });
    document.getElementById('pwBundleReestimate').addEventListener('click', function () {
        var ids = bundleMembers.map(function (m) { return m.task_id; });
        previewBundle(ids, {});
    });
    document.getElementById('pwBundleTotal').addEventListener('input', function (e) {
        var total = parseInt(e.target.value, 10);
        if (!total || total <= 0 || !bundleMembers.length) return;
        var weights = bundleMembers.map(function (m) { return (m.quantity !== null && m.quantity > 0) ? m.quantity : 1; });
        var sum = weights.reduce(function (a, b) { return a + b; }, 0);
        var acc = 0;
        bundleMembers.forEach(function (m, i) {
            m.minutes = (i === bundleMembers.length - 1) ? (total - acc) : Math.round(total * weights[i] / sum);
            acc += m.minutes;
        });
        renderBundleMembers(); renderBundleSummary();
    });
    function previewBundle(ids, quantities) {
        hidePwError();
        var box = document.getElementById('pwBundleMembers');
        box.innerHTML = '<div class="pw-skel">' + @json(__('Loading…')) + '</div>';
        post(@json(route('plans.bundles.preview')), { task_ids: ids, quantities: quantities }).then(function (res) {
            if (!res.body.ok) { showPwError(failMsg); return; }
            bundleMembers = (res.body.preview.members || []).map(function (m) {
                return { task_id: m.task_id, title: m.title, breadcrumb: m.breadcrumb, quantity: m.quantity, unit: m.unit_label, minutes: m.minutes, has_volume: m.has_volume, scheduled: m.scheduled_elsewhere };
            });
            bundlePreviewCache = {};
            document.getElementById('pwBundleStep1').hidden = true;
            document.getElementById('pwBundleStep2').hidden = false;
            renderBundleMembers(); renderBundleSummary();
            var first = bundleMembers[0];
            document.getElementById('pwBundleTitle').value = first && first.breadcrumb ? (first.breadcrumb + ' (' + bundleMembers.length + ')') : (bundleMembers.length + ' ' + @json(__('topics')));
            if (res.body.preview.total_minutes) document.getElementById('pwBundleTotal').value = res.body.preview.total_minutes;
            else document.getElementById('pwBundleTotal').value = '';
        }).catch(function () { showPwError(failMsg); });
    }
    function renderBundleMembers() {
        var box = document.getElementById('pwBundleMembers');
        box.innerHTML = '';
        bundleMembers.forEach(function (m, i) {
            var row = document.createElement('div');
            row.style.cssText = 'display:flex;gap:6px;align-items:center;border:1px solid #e2e8f0;border-radius:10px;padding:8px;background:#fff;';
            row.innerHTML = '<div style="flex:1;min-width:0;"><div class="t" style="font-size:12.5px;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div><div class="s" style="font-size:11px;color:#94a3b8;"></div></div><input type="number" step="0.1" min="0" inputmode="decimal" aria-label="qty" style="width:76px;border:1.5px solid #e2e8f0;border-radius:8px;padding:8px;min-height:44px;"><span class="u" style="font-size:11px;color:#94a3b8;max-width:60px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span><button type="button" aria-label="up" style="width:44px;height:44px;border:1px solid #e2e8f0;background:#fff;border-radius:8px;">▲</button><button type="button" aria-label="down" style="width:44px;height:44px;border:1px solid #e2e8f0;background:#fff;border-radius:8px;">▼</button><button type="button" aria-label="remove" style="width:44px;height:44px;border:1px solid #e2e8f0;background:#fff;border-radius:8px;color:#64748b;">✕</button>';
            row.querySelector('.t').textContent = m.title;
            row.querySelector('.s').textContent = (m.breadcrumb || '') + (m.scheduled ? ' · ' + @json(__('Scheduled:')) + ' ' + m.scheduled : '') + (!m.has_volume ? ' · ' + @json(__('Add volume for accuracy — optional.')) : '');
            var qi = row.querySelector('input');
            qi.value = (m.quantity !== null && m.quantity !== undefined) ? m.quantity : '';
            qi.placeholder = '–';
            row.querySelector('.u').textContent = m.unit || '';
            qi.addEventListener('input', function () { m.quantity = qi.value === '' ? null : parseFloat(qi.value); renderBundleSummary(); });
            var btns = row.querySelectorAll('button');
            btns[0].addEventListener('click', function () { if (i > 0) { bundleMembers.splice(i - 1, 0, bundleMembers.splice(i, 1)[0]); renderBundleMembers(); } });
            btns[1].addEventListener('click', function () { if (i < bundleMembers.length - 1) { bundleMembers.splice(i + 1, 0, bundleMembers.splice(i, 1)[0]); renderBundleMembers(); } });
            btns[2].addEventListener('click', function () { bundleMembers.splice(i, 1); renderBundleMembers(); renderBundleSummary(); });
            box.appendChild(row);
        });
    }
    function renderBundleSummary() {
        var n = bundleMembers.length;
        var qty = bundleMembers.reduce(function (a, m) { return a + (m.quantity || 0); }, 0);
        var units = {};
        bundleMembers.forEach(function (m) { if (m.quantity) units[m.unit || ''] = true; });
        var single = Object.keys(units).length === 1 ? Object.keys(units)[0] : null;
        var mins = bundleMembers.reduce(function (a, m) { return a + (m.minutes || 0); }, 0);
        document.getElementById('pwBundleSummary').textContent = n + ' · ' + (single ? (qty + ' ' + single + ' · ') : '') + mins + ' ' + @json(__('min'));
    }
    document.getElementById('pwBundleAdd').addEventListener('click', function () {
        hidePwError();
        if (!bundleMembers.length) { showPwError(@json(__('A bundle needs at least one topic.'))); return; }
        var btn = document.getElementById('pwBundleAdd');
        btn.disabled = true;
        btn.innerHTML = '<span class="pw-save-spinner" aria-hidden="true"></span> ' + @json(__('Saving…'));
        var payload = {
            week_start: weekStart,
            date: dateInput.value,
            period: periodSel.value === '' ? null : periodSel.value,
            start_time: startInput.value === '' ? null : startInput.value,
            end_time: endInput.value === '' ? null : endInput.value,
            day_zone_id: zoneSel && zoneSel.value !== '' ? parseInt(zoneSel.value, 10) : null,
            title: document.getElementById('pwBundleTitle').value.trim() || null,
            total_minutes: document.getElementById('pwBundleTotal').value === '' ? null : parseInt(document.getElementById('pwBundleTotal').value, 10),
            members: bundleMembers.map(function (m) { return { task_id: m.task_id, planned_quantity: m.quantity, quantity_unit: m.unit, planned_minutes: m.minutes }; }),
        };
        var req = editingBundleId
            ? put(@json(route('plans.bundles.update', ['item' => '__ID__'])).replace('__ID__', editingBundleId), payload)
            : post(@json(route('plans.bundles.store')), payload);
        req.then(function (res) {
            btn.disabled = false;
            btn.textContent = editingBundleId ? @json(__('Save')) : @json(__('Add to plan'));
            if (!res.body.ok) { showPwError(res.body.message || failMsg); return; }
            var day = res.body.item ? res.body.item.date : payload.date;
            var oldBundleDate = null;
            if (editingBundleId) {
                var oldBundle = board.querySelector('[data-item="' + editingBundleId + '"]');
                oldBundleDate = oldBundle ? oldBundle.dataset.date : null;
            }
            refreshDayColumn(day);
            if (oldBundleDate && oldBundleDate !== day) refreshDayColumn(oldBundleDate);
            closeModals();
            resetForm();
            bundleMembers = [];
            editingBundleId = null;
            document.getElementById('pwBundleStep2').hidden = true;
            document.getElementById('pwBundleStep1').hidden = false;
            refreshGoalCard();
            pwToast(@json(__('Bundle added.')));
        }).catch(function () { btn.disabled = false; btn.textContent = @json(__('Add to plan')); showPwError(failMsg); });
    });
    function loadBundleForEdit(id) {
        document.getElementById('pwBundleStep1').hidden = true;
        document.getElementById('pwBundleStep2').hidden = false;
        document.getElementById('pwBundleMembers').innerHTML = '<div class="pw-skel">' + @json(__('Loading…')) + '</div>';
        fetch(@json(route('plans.bundles.show', ['item' => '__ID__'])).replace('__ID__', id), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) { showPwError(failMsg); return; }
                var closed = !!j.item.session_closed_at;
                pwSetDate(j.item.date || dateInput.value);
                pwFillZones(j.item.date || dateInput.value, j.item.day_zone_id || '');
                startInput.value = j.item.start_time || '';
                endInput.value = j.item.end_time || '';
                document.getElementById('pwBundleTitle').value = j.item.title || '';
                document.getElementById('pwBundleTitle').disabled = closed;
                bundleMembers = (j.members || []).map(function (m) {
                    return { task_id: m.task_id, title: m.title, breadcrumb: null, quantity: m.planned_quantity, unit: null, minutes: m.minutes, has_volume: m.planned_quantity !== null, scheduled: null };
                });
                renderBundleMembers(); renderBundleSummary();
                var addBtn = document.getElementById('pwBundleAdd');
                addBtn.disabled = closed;
                addBtn.textContent = closed ? @json(__('Session closed — read only')) : @json(__('Save changes'));
                if (closed) showPwError(@json(__('This session is closed. The bundle is read-only.')));
            })
            .catch(function () { showPwError(failMsg); });
    }

    /* ══ U1: no-reload column refresh (same _day partial as the board) ══ */
    var pwMode = (board.dataset && board.dataset.mode) || 'planning';
    var pwWeekStart = @json($week->toDateString());
    var pwWeekDays = @json(collect($days)->map(fn ($d) => ['date' => $d['date']->toDateString(), 'label' => app()->getLocale() === 'fa' ? \Morilog\Jalali\Jalalian::fromCarbon($d['date'])->format('j D') : $d['date']->format('D j')])->values()->all());
    function refreshDayColumn(dateKey) {
        var url = @json(route('plans.week.index')) + '?partial=day&weekStart=' + encodeURIComponent(pwWeekStart) + '&date=' + encodeURIComponent(dateKey) + '&mode=' + encodeURIComponent(pwMode);
        return fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.ok || !j.html) throw new Error('bad partial');
                var sec = board.querySelector('[data-day="' + dateKey + '"]');
                if (!sec) throw new Error('no column');
                var tmp = document.createElement('div');
                tmp.innerHTML = j.html.trim();
                var fresh = tmp.firstElementChild;
                if (!fresh) throw new Error('empty partial');
                sec.replaceWith(fresh);
                pwSyncMobileActive(false);
                return j;
            })
            .catch(function () { pwToast(failMsg); });
    }
    window.refreshDayColumn = refreshDayColumn;

    /* ══ U1: collapsible goal card (persisted) ══ */
    (function pwGoalCollapse() {
        var btn = document.getElementById('pwGoalToggle');
        var body = document.getElementById('pwGoalBody');
        if (!btn || !body) return;
        var stored = null;
        try { stored = localStorage.getItem('pw.goal.collapsed'); } catch (e) {}
        if (stored === '1') {
            body.hidden = true;
            btn.setAttribute('aria-expanded', 'false');
        }
        btn.addEventListener('click', function () {
            var collapsed = !body.hidden;
            body.hidden = collapsed;
            btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            try { localStorage.setItem('pw.goal.collapsed', collapsed ? '1' : '0'); } catch (e) {}
        });
    })();

    /* ══ U1: one open ⋯ menu at a time + Esc ══ */
    document.addEventListener('toggle', function (e) {
        var d = e.target;
        if (!(d instanceof HTMLDetailsElement) || !d.classList.contains('pw-item-menu')) return;
        if (d.open) {
            document.querySelectorAll('details.pw-item-menu[open]').forEach(function (o) { if (o !== d) o.removeAttribute('open'); });
        }
    }, true);
    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('details.pw-item-menu')) return;
        document.querySelectorAll('details.pw-item-menu[open]').forEach(function (o) { o.removeAttribute('open'); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        document.querySelectorAll('details.pw-item-menu[open]').forEach(function (o) { o.removeAttribute('open'); });
        var pb = document.getElementById('pwPoolBackdrop');
        if (pb && !pb.hidden) closePool();
    });

    /* ══ U1: mobile day tabs ══ */
    function pwSetActiveDay(dateKey, scroll) {
        board.querySelectorAll('.pw-day').forEach(function (s) {
            s.classList.toggle('m-active', s.dataset.day === dateKey);
        });
        document.querySelectorAll('[data-mtab]').forEach(function (b) {
            var on = b.dataset.mtab === dateKey;
            b.classList.toggle('active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        if (scroll) {
            var sec = board.querySelector('[data-day="' + dateKey + '"]');
            if (sec && sec.scrollIntoView) { try { sec.scrollIntoView({ block: 'start' }); } catch (_) {} }
        }
    }
    function pwSyncMobileActive(scroll) {
        var mql = window.matchMedia ? window.matchMedia('(max-width: 720px)') : null;
        if (mql && !mql.matches) return;
        var active = board.querySelector('.pw-day.m-active');
        pwSetActiveDay(active ? active.dataset.day : (board.querySelector('.pw-day.is-today') || board.querySelector('.pw-day') || {}).dataset.day, scroll);
    }
    document.querySelectorAll('[data-mtab]').forEach(function (b) {
        b.addEventListener('click', function () { pwSetActiveDay(b.dataset.mtab, true); });
    });
    pwSyncMobileActive(false);

    /* ══ U1: quick-add per column (search → optional estimate → save) ══ */
    document.querySelectorAll('form.pw-quickadd').forEach(function (form) {
        var input = form.querySelector('.pw-quickadd-input');
        var taskInput = form.querySelector('input[name="task_id"]');
        var results = form.parentElement.querySelector('.pw-quickadd-results');
        var estMinutes = null;
        var searchT = null;
        function clearPick() { taskInput.value = ''; estMinutes = null; }
        input.addEventListener('input', function () {
            if (input.value.trim() !== (input.dataset.picked || '')) clearPick();
            clearTimeout(searchT);
            var q = input.value.trim();
            if (q.length < 2) { results.hidden = true; results.innerHTML = ''; return; }
            searchT = setTimeout(function () {
                fetch(searchUrl + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json(); }).then(function (j) {
                        var list = (j.tasks || []).slice(0, 6);
                        results.innerHTML = '';
                        if (!list.length) { results.hidden = true; return; }
                        list.forEach(function (t) {
                            var b = document.createElement('button');
                            b.type = 'button';
                            b.className = 'pw-search-item';
                            b.style.cssText = 'display:flex;width:100%;text-align:start;';
                            b.innerHTML = '<span class="t"></span><span class="p"></span>';
                            b.querySelector('.t').textContent = t.title;
                            b.querySelector('.p').textContent = t.project || t.project_path || '';
                            b.addEventListener('mousedown', function (ev) {
                                ev.preventDefault();
                                taskInput.value = t.id;
                                input.value = t.title;
                                input.dataset.picked = t.title;
                                results.hidden = true; results.innerHTML = '';
                                if (window.TaskEstimate && window.TaskEstimate.fetch) {
                                    window.TaskEstimate.fetch(t.id).then(function (est) {
                                        if (est && est.ok && est.minutes) { estMinutes = est.minutes; }
                                    }).catch(function () {});
                                }
                            });
                            results.appendChild(b);
                        });
                        results.hidden = false;
                    }).catch(function () { results.hidden = true; });
            }, 250);
        });
        input.addEventListener('blur', function () { setTimeout(function () { results.hidden = true; }, 150); });
        input.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { results.hidden = true; results.innerHTML = ''; } });
        var detailsBtn = form.parentElement.querySelector('.pw-quickadd-details');
        if (detailsBtn) detailsBtn.addEventListener('click', function () {
            openModalPrefill({ date: form.dataset.date, taskId: taskInput.value || null, title: taskInput.value ? input.value.trim() : input.value.trim() });
        });
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var title = input.value.trim();
            if (!title && !taskInput.value) return;
            var payload = { week_start: weekStart, date: form.dataset.date };
            if (taskInput.value) {
                payload.task_id = parseInt(taskInput.value, 10);
                payload.title = null;
                if (estMinutes) payload.expected_minutes = estMinutes;
            } else {
                payload.title = title;
            }
            var btn = form.querySelector('[type="submit"]');
            btn.disabled = true;
            post(storeUrl, payload).then(function (res) {
                btn.disabled = false;
                if (!res.body.ok) { pwToast(failMsg); return; }
                input.value = ''; delete input.dataset.picked; clearPick();
                results.hidden = true; results.innerHTML = '';
                refreshDayColumn(form.dataset.date);
                refreshGoalCard();
                pwToast(@json(__('Saved.')));
            }).catch(function () { btn.disabled = false; pwToast(failMsg); });
        });
    });
    function openModalPrefill(o) {
        resetForm();
        pwSetDate(o.date);
        pwFillZones(o.date, '');
        periodSel.value = '';
        if (o.taskId) {
            setMode('task');
            chosenTaskId = parseInt(o.taskId, 10);
            chosenTitle.textContent = o.title || '';
            chosenBox.hidden = false;
        } else {
            setMode('personal');
            titleInput.value = o.title || '';
        }
        openModal();
    }

    /* ══ U1: card primary actions (timer / standalone done) ══ */
    board.addEventListener('click', function (e) {
        var t = e.target.closest('[data-action="timer"]');
        if (t && !t.disabled) {
            var card = t.closest('[data-item]');
            t.disabled = true;
            post(@json(route('plans.items.timer', ['item' => '__ID__'])).replace('__ID__', card.dataset.id), {}).then(function (res) {
                t.disabled = false;
                if (!res.body.ok) { pwToast(failMsg); return; }
                pwToast(@json(__('Timer started.')));
            }).catch(function () { t.disabled = false; pwToast(failMsg); });
            return;
        }
        var c = e.target.closest('[data-action="complete"]');
        if (c && !c.disabled) {
            var card2 = c.closest('[data-item]');
            c.disabled = true;
            post(@json(route('plans.items.execution', ['item' => '__ID__'])).replace('__ID__', card2.dataset.id), { execution_status: 'completed' }).then(function (res) {
                c.disabled = false;
                if (!res.body.ok) { pwToast(failMsg); return; }
                refreshDayColumn(card2.dataset.date);
                refreshGoalCard();
                pwToast(@json(__('Done.')));
            }).catch(function () { c.disabled = false; pwToast(failMsg); });
        }
    });

    /* ══ U1: unscheduled pool drawer ══ */
    var poolBackdrop = document.getElementById('pwPoolBackdrop');
    var poolState = { tab: 'goal', q: '', items: { goal: [], overdue: [], bundles: [] }, project: '' };
    var poolChecked = new Set();
    function openPool() {
        if (!poolBackdrop) return;
        poolBackdrop.hidden = false;
        document.body.classList.add('pl-modal-open');
        renderPoolDays();
        loadPoolProjectOptions();
        loadPool();
        setTimeout(function () { var s = document.getElementById('pwPoolSearch'); if (s) s.focus(); }, 60);
    }
    function closePool() {
        if (!poolBackdrop) return;
        poolBackdrop.hidden = true;
        document.body.classList.remove('pl-modal-open');
    }
    var pwPoolBtn = document.getElementById('pwPoolBtn');
    if (pwPoolBtn) pwPoolBtn.addEventListener('click', openPool);
    var pwFab = document.getElementById('pwFab');
    if (pwFab) {
        if (pwMode === 'review') pwFab.style.display = 'none';
        pwFab.addEventListener('click', openPool);
    }
    document.querySelectorAll('[data-pool-close]').forEach(function (b) { b.addEventListener('click', closePool); });
    if (poolBackdrop) poolBackdrop.addEventListener('click', function (e) { if (e.target === poolBackdrop) closePool(); });
    document.querySelectorAll('[data-pool-tab]').forEach(function (b) {
        b.addEventListener('click', function () {
            poolState.tab = b.dataset.poolTab;
            document.querySelectorAll('[data-pool-tab]').forEach(function (x) {
                var on = x === b;
                x.classList.toggle('active', on);
                x.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            renderPoolList();
        });
    });
    var poolSearchT = null;
    var poolSearch = document.getElementById('pwPoolSearch');
    if (poolSearch) poolSearch.addEventListener('input', function () {
        clearTimeout(poolSearchT);
        poolSearchT = setTimeout(function () { poolState.q = poolSearch.value.trim(); loadPool(); }, 300);
    });
    function poolUrl() {
        var p = new URLSearchParams();
        p.set('week', pwWeekStart);
        if (poolState.q) p.set('q', poolState.q);
        if (poolState.project) p.set('project_id', poolState.project);
        return @json(route('plans.pool')) + '?' + p.toString();
    }
    function loadPool() {
        var list = document.getElementById('pwPoolList');
        if (list) list.innerHTML = '<div class="pw-skel">' + @json(__('Loading…')) + '</div>';
        fetch(poolUrl(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); }).then(function (j) {
                if (!j || !j.ok) throw new Error('bad pool');
                poolState.items.goal = j.goal_tasks || [];
                poolState.items.overdue = j.overdue || [];
                poolState.items.bundles = j.bundles || [];
                renderPoolList();
            }).catch(function () {
                if (list) list.innerHTML = '<p class="cu-hint">' + @json(__('Could not load. Please try again.')) + '</p>';
            });
    }
    function poolTaskMeta(t) {
        var parts = [];
        if (t.project && t.project.name) parts.push(t.project.name);
        else if (t.project) parts.push(t.project);
        if (t.due_date) parts.push(t.due_date);
        if (t.estimated_hours) parts.push(t.estimated_hours + 'h');
        return parts.join(' · ');
    }
    function renderPoolList() {
        var box = document.getElementById('pwPoolList');
        if (!box) return;
        box.replaceChildren();
        var tab = poolState.tab;
        var rows = poolState.items[tab] || [];
        if (!rows.length) {
            var d = document.createElement('div');
            d.className = 'pw-skel';
            d.textContent = @json(__('Nothing here.'));
            box.appendChild(d);
        }
        rows.forEach(function (r) { box.appendChild(poolRow(r, tab)); });
        var bundleBtn = document.getElementById('pwPoolBundle');
        var cnt = document.getElementById('pwPoolCount');
        var n = poolChecked.size;
        if (cnt) cnt.textContent = String(n);
        if (bundleBtn) bundleBtn.disabled = n < 2;
    }
    function poolRow(r, tab) {
        var row = document.createElement('div');
        row.className = 'pw-pool-row';
        row.setAttribute('role', 'listitem');
        var title = '', meta = '', drag = null, checkable = false, taskId = null;
        if (tab === 'goal') {
            title = r.title; meta = (r.project ? r.project.name : '') + (r.due_date ? ' · ' + r.due_date : '');
            taskId = r.id;
            drag = { kind: 'task', id: r.id };
            checkable = true;
        } else if (tab === 'overdue') {
            title = (r.task && r.task.title) || r.title || ('#' + r.id);
            meta = (r.date || '').toString().slice(5) + (r.expected_minutes ? ' · ' + r.expected_minutes + @json(__('min')) : '');
            taskId = r.task_id || null;
            drag = { kind: 'item', id: r.id };
        } else {
            title = r.title || @json(__('Study bundle'));
            var done = r.members_done || 0, total = r.members_total || 0;
            meta = done + '/' + total;
            drag = { kind: 'item', id: r.id };
        }
        if (drag) {
            row.draggable = true;
            row.addEventListener('dragstart', function (ev) {
                try { ev.dataTransfer.setData('application/x-pw-pool', JSON.stringify(drag)); } catch (_) {}
                try { ev.dataTransfer.effectAllowed = 'move'; } catch (_) {}
            });
        }
        if (checkable && taskId) {
            var cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.checked = selectedTasks.has(taskId) || poolChecked.has(taskId);
            cb.setAttribute('aria-label', title);
            cb.addEventListener('change', function () {
                if (cb.checked) { poolChecked.add(taskId); selectedTasks.set(taskId, { id: taskId, title: title }); }
                else { poolChecked.delete(taskId); selectedTasks.delete(taskId); }
                pwRefreshMultiBar(); syncBundlePick(); renderPoolCount();
            });
            row.appendChild(cb);
        }
        var t = document.createElement('span');
        t.className = 't'; t.textContent = title; t.title = title;
        var m = document.createElement('span');
        m.className = 'm'; m.textContent = meta; m.title = meta;
        var add = document.createElement('button');
        add.type = 'button';
        add.className = 'pw-mini-btn';
        add.style.minWidth = '44px';
        add.innerHTML = '<i class="bi bi-plus-lg" aria-hidden="true"></i>';
        add.setAttribute('aria-label', @json(__('Place on a day')));
        add.addEventListener('click', function () { poolPickDay(row, drag, title); });
        row.appendChild(t); row.appendChild(m); row.appendChild(add);
        return row;
    }
    function renderPoolCount() {
        var cnt = document.getElementById('pwPoolCount');
        if (cnt) cnt.textContent = String(poolChecked.size);
        var bundleBtn = document.getElementById('pwPoolBundle');
        if (bundleBtn) bundleBtn.disabled = poolChecked.size < 2;
        var selBtn = document.getElementById('bwSelectAll');
        if (selBtn && poolState.tab === 'goal') { /* keep modal select-all in sync lazily */ }
    }
    function poolPickDay(row, drag, title) {
        if (!drag) return;
        var box = document.getElementById('pwPoolDays');
        box.innerHTML = '';
        var hint = document.createElement('div');
        hint.style.cssText = 'width:100%;font-size:11.5px;color:#64748b;font-weight:700;margin-bottom:2px;';
        hint.textContent = title;
        box.appendChild(hint);
        pwWeekDays.forEach(function (d) {
            var b = document.createElement('button');
            b.type = 'button';
            b.textContent = d.label;
            b.addEventListener('click', function () { poolPlace(drag, d.date); });
            box.appendChild(b);
        });
        box.scrollIntoView({ block: 'nearest' });
    }
    function poolPlace(drag, dateKey) {
        if (drag.kind === 'task') {
            post(storeUrl, { week_start: weekStart, date: dateKey, task_id: drag.id }).then(function (res) {
                if (!res.body.ok) { pwToast(failMsg); return; }
                poolChecked.delete(drag.id); selectedTasks.delete(drag.id);
                renderPoolCount(); loadPool(); refreshDayColumn(dateKey); refreshGoalCard();
                pwToast(@json(__('Saved.')));
            }).catch(function () { pwToast(failMsg); });
        } else {
            post(@json(route('plans.items.move', ['item' => '__ID__'])).replace('__ID__', drag.id), { date: dateKey }).then(function (res) {
                if (!res.body.ok) { pwToast(failMsg); return; }
                loadPool(); refreshDayColumn(dateKey); refreshGoalCard();
                pwToast(@json(__('Moved.')));
            }).catch(function () { pwToast(failMsg); });
        }
    }
    function pwPoolDrop(payload, dateKey, periodKey) {
        poolPickPlace(payload, dateKey);
    }
    function poolPickPlace(drag, dateKey) {
        poolPlace(drag, dateKey);
    }
    var pwPoolProjectsLoaded = false;
    function loadPoolProjectOptions() {
        if (pwPoolProjectsLoaded) return;
        pwPoolProjectsLoaded = true;
        var sel = document.getElementById('pwPoolProject');
        fetch(@json(route('plans.projects.search')), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); }).then(function (j) {
                if (!sel) return;
                (j.projects || []).forEach(function (p) {
                    var o = document.createElement('option');
                    o.value = String(p.id);
                    o.textContent = (p.path || p.name) + ' (' + (p.open_tasks || 0) + ')';
                    sel.appendChild(o);
                });
            }).catch(function () { pwPoolProjectsLoaded = false; });
    }
    function renderPoolDays() {
        var box = document.getElementById('pwPoolDays');
        if (!box) return;
        box.innerHTML = '';
        pwWeekDays.forEach(function (d) {
            var b = document.createElement('button');
            b.type = 'button';
            b.textContent = d.label;
            b.title = d.date;
            b.addEventListener('click', function () {
                pwToast(@json(__('Pick a row first, then a day.')));
            });
            box.appendChild(b);
        });
    }
    var poolProjectSel = document.getElementById('pwPoolProject');
    if (poolProjectSel) poolProjectSel.addEventListener('change', function () {
        poolState.project = poolProjectSel.value;
        loadPool();
    });
    var pwPoolBundleBtn = document.getElementById('pwPoolBundle');
    if (pwPoolBundleBtn) pwPoolBundleBtn.addEventListener('click', function () {
        if (poolChecked.size < 2) return;
        if (typeof setMode === 'function') setMode('bundle');
        if (typeof syncBundlePick === 'function') syncBundlePick();
        if (typeof openModal === 'function') openModal();
        closePool();
    });
});
</script>
@endpush
