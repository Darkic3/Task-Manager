@extends('layouts.app')

@section('title', $mode === 'setup' ? __('Set up your goal') : __('Edit goal'))

@push('styles')
<style>
    .gs-wrap{max-width:900px;margin:0 auto;padding:24px 16px 56px;
        font-family:'Vazirmatn',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;
        font-feature-settings:"ss01","tnum";letter-spacing:0;color:#1e293b}
    .gs-wrap input,.gs-wrap select,.gs-wrap button{font-family:inherit}
    .gs-hero{position:relative;overflow:hidden;border-radius:24px;padding:28px 28px 24px;color:#fff;
        background:linear-gradient(135deg,#312e81 0%,#4f46e5 38%,#7c3aed 68%,#059669 135%);
        box-shadow:0 24px 50px -22px rgba(79,70,229,.6);margin-bottom:18px;isolation:isolate}
    .gs-hero::before{content:'';position:absolute;inset:0;pointer-events:none;
        background:radial-gradient(420px 200px at 85% -10%,rgba(255,255,255,.22),transparent 60%),
        radial-gradient(300px 200px at 10% 110%,rgba(16,185,129,.35),transparent 60%)}
    .gs-hero-ring{position:absolute;inset-inline-end:-30px;top:-30px;width:170px;height:170px;border-radius:50%;
        border:28px solid rgba(255,255,255,.12);pointer-events:none}
    .gs-eyebrow{display:inline-flex;align-items:center;gap:7px;font-size:12px;font-weight:800;
        background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.28);padding:6px 13px;border-radius:999px;margin-bottom:12px;backdrop-filter:blur(6px)}
    .gs-title{font-size:clamp(21px,3.4vw,27px);font-weight:900;margin:0 0 6px;line-height:1.6}
    .gs-sub{font-size:13.8px;font-weight:500;opacity:.93;margin:0;max-width:60ch;line-height:2}
    .gs-meta{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}
    .gs-chip{display:inline-flex;align-items:center;gap:7px;font-size:12.5px;font-weight:800;
        background:rgba(255,255,255,.96);color:#312e81;padding:7px 14px;border-radius:999px}
    .gs-chip i{color:#059669}
    .gs-chip b{font-variant-numeric:tabular-nums}

    .gs-sec{background:#fff;border:1px solid #e6e9f2;border-radius:20px;padding:20px 20px 18px;margin-bottom:14px;
        box-shadow:0 10px 30px -20px rgba(15,23,42,.25);position:relative;overflow:hidden}
    .gs-sec::before{content:'';position:absolute;inset-inline-start:0;top:0;bottom:0;width:4px;background:var(--gs-accent,#6366f1);opacity:.9}
    .gs-sec.s1{--gs-accent:#6366f1}.gs-sec.s2{--gs-accent:#059669}.gs-sec.s3{--gs-accent:#f59e0b}.gs-sec.s4{--gs-accent:#8b5cf6}
    .gs-sec-head{display:flex;align-items:center;gap:12px;margin-bottom:16px}
    .gs-num{width:30px;height:30px;flex:none;border-radius:10px;display:grid;place-items:center;font-size:13px;font-weight:900;
        color:#fff;background:var(--gs-accent);box-shadow:0 6px 14px -6px var(--gs-accent)}
    .gs-sec-ico{width:42px;height:42px;flex:none;border-radius:14px;display:grid;place-items:center;font-size:19px;color:#fff;
        background:linear-gradient(135deg,var(--gs-accent),color-mix(in srgb,var(--gs-accent) 60%,#fff 0%));box-shadow:0 10px 20px -10px var(--gs-accent)}
    .gs-sec-title{font-size:15.5px;font-weight:900;color:#0f172a;margin:0;line-height:1.6}
    .gs-sec-desc{font-size:12.5px;font-weight:500;color:#8a94a8;margin:1px 0 0}
    .gs-grid-2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    .gs-grid-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}

    .kind-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
    .kind-card input{position:absolute;opacity:0;width:1px;height:1px}
    .kind-card span{display:flex;gap:11px;align-items:flex-start;padding:14px;border-radius:16px;cursor:pointer;
        border:1.8px solid #e3e8f2;background:#f8fafd;transition:all .16s;height:100%}
    .kind-card span i{width:40px;height:40px;flex:none;border-radius:12px;display:grid;place-items:center;font-size:19px;
        background:#eef2ff;color:#6366f1;transition:all .16s}
    .kind-card b{display:block;font-size:13.5px;font-weight:900;color:#0f172a}
    .kind-card small{display:block;font-size:11.5px;font-weight:500;color:#8a94a8;line-height:1.7;margin-top:2px}
    .kind-card input:checked+span{border-color:#4f46e5;background:#eef2ff;box-shadow:0 10px 22px -12px rgba(79,70,229,.55)}
    .kind-card input:checked+span i{background:linear-gradient(135deg,#4f46e5,#8b5cf6);color:#fff}
    .kind-card:nth-child(2) input:checked+span{border-color:#059669;background:#ecfdf5;box-shadow:0 10px 22px -12px rgba(5,150,105,.5)}
    .kind-card:nth-child(2) input:checked+span i{background:linear-gradient(135deg,#059669,#10b981);color:#fff}
    .kind-card:nth-child(3) input:checked+span{border-color:#d97706;background:#fffbeb;box-shadow:0 10px 22px -12px rgba(217,119,6,.45)}
    .kind-card:nth-child(3) input:checked+span i{background:linear-gradient(135deg,#d97706,#f59e0b);color:#fff}

    .gs-field{display:grid;gap:8px;font-size:13.5px;font-weight:800;color:#0f172a;min-width:0}
    .gs-field>span.lbl{display:flex;align-items:center;gap:7px}
    .gs-field>span.lbl i{color:var(--gs-accent,#6366f1);font-size:15px}
    .gs-hint{font-size:12px;font-weight:500;color:#8a94a8;line-height:1.9;display:flex;gap:6px;align-items:flex-start}
    .gs-hint i{font-size:13px;margin-top:4px;flex:none}
    .gs-control{position:relative}
    .gs-control>i{position:absolute;inset-inline-start:13px;top:50%;transform:translateY(-50%);color:#a3aec4;font-size:16px;pointer-events:none;transition:color .15s}
    .gs-control:focus-within>i{color:var(--gs-accent,#6366f1)}
    .gs-input,.gs-select{width:100%;height:50px;padding:0 14px;padding-inline-start:42px;border:1.8px solid #e3e8f2;border-radius:14px;
        font-weight:700;font-size:14.5px;color:#0f172a;background:#f8fafd;transition:border-color .16s,box-shadow .16s,background .16s;
        font-variant-numeric:tabular-nums}
    .gs-input:hover,.gs-select:hover{border-color:#c9d2e8;background:#fff}
    .gs-input:focus,.gs-select:focus{outline:none;border-color:var(--gs-accent,#6366f1);background:#fff;
        box-shadow:0 0 0 4px color-mix(in srgb,var(--gs-accent,#6366f1) 16%,transparent)}
    .gs-input::placeholder{color:#b3bdd1;font-weight:500}
    .gs-control.no-ico .gs-input,.gs-control.no-ico .gs-select{padding-inline-start:14px}
    select.gs-select{cursor:pointer;appearance:none;-webkit-appearance:none;
        background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' fill='%2394a3b8' viewBox='0 0 16 16'%3E%3Cpath d='M8 11L2 5h12z'/%3E%3C/svg%3E");
        background-repeat:no-repeat;background-position:left 14px center;padding-inline-end:14px}
    [dir="ltr"] select.gs-select{background-position:right 14px center}
    input[type=number].gs-input::-webkit-outer-spin-button,input[type=number].gs-input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
    input[type=number].gs-input{-moz-appearance:textfield}
    .gs-input.is-invalid,.gs-select.is-invalid{border-color:#ef4444;background:#fff7f7;box-shadow:0 0 0 4px rgba(239,68,68,.1)}
    .gs-err{font-size:12px;font-weight:700;color:#dc2626;display:flex;align-items:center;gap:5px}

    .gs-input-wrap{position:relative;display:flex;align-items:stretch;gap:8px}
    .gs-input-wrap .gs-control{flex:1;min-width:0}
    .gs-amount{display:flex;align-items:center;gap:6px;background:#f8fafd;border:1.8px solid #e3e8f2;border-radius:14px;
        padding-inline-start:6px;padding-inline-end:6px;height:54px;transition:border-color .16s,box-shadow .16s,background .16s;flex:1;min-width:0}
    .gs-amount:hover{border-color:#c9d2e8;background:#fff}
    .gs-amount:focus-within{border-color:var(--gs-accent,#059669);background:#fff;
        box-shadow:0 0 0 4px color-mix(in srgb,var(--gs-accent,#059669) 16%,transparent)}
    .gs-amount .gs-input{flex:1;min-width:0;height:100%;border:0;background:transparent;padding:0 10px;
        font-weight:800;font-size:17px;color:#0f172a;font-variant-numeric:tabular-nums;direction:ltr;text-align:center}
    .gs-amount .gs-input:focus{outline:none;box-shadow:none;border:0;background:transparent}
    .gs-amount .gs-step{display:flex;flex-direction:column;gap:3px;flex:none}
    .gs-amount .gs-step button{width:24px;height:19px;border:1px solid #e2e8f0;background:#fff;border-radius:7px;font-size:10px;line-height:1;
        color:#64748b;cursor:pointer;display:grid;place-items:center;padding:0;transition:all .12s}
    .gs-amount .gs-step button:hover{border-color:var(--gs-accent,#059669);color:var(--gs-accent,#059669);background:#f0fdf4}
    .gs-unit{flex:none;display:inline-flex;align-items:center;gap:5px;align-self:center;white-space:nowrap;
        font-size:12px;font-weight:800;color:#065f46;background:#ecfdf5;border:1px solid #a7f3d0;
        padding:8px 13px;border-radius:999px;pointer-events:none;justify-content:center;position:static;transform:none}
    .gs-unit i{font-size:13px}

    .gs-days{display:flex;gap:8px;flex-wrap:wrap}
    .pick-pills{display:flex;gap:8px;flex-wrap:wrap}
    .pick-pill input{position:absolute;opacity:0;width:1px;height:1px}
    .pick-pill span{display:inline-flex;align-items:center;gap:7px;padding:9px 15px;border-radius:999px;font-size:13px;font-weight:800;
        border:1.8px solid #e3e8f2;background:#f8fafd;color:#5b6579;cursor:pointer;transition:all .15s;user-select:none;max-width:100%}
    .pick-pill span i{font-size:13px;color:#a3aec4}
    .pick-pill input:checked+span{border-color:#4f46e5;background:#eef2ff;color:#3730a3;box-shadow:0 6px 14px -8px rgba(79,70,229,.5)}
    .pick-pill input:checked+span i{color:#4f46e5}
    .pick-pill input:focus-visible+span{box-shadow:0 0 0 4px rgba(79,70,229,.18)}
    .day-pill input{position:absolute;opacity:0;width:1px;height:1px}
    .day-pill span{display:inline-flex;align-items:center;gap:7px;padding:10px 16px;border-radius:999px;font-size:13px;font-weight:800;
        border:1.8px solid #e3e8f2;background:#f8fafd;color:#5b6579;cursor:pointer;transition:all .16s;user-select:none}
    .day-pill span i{font-size:13px;opacity:.6}
    .day-pill input:checked+span{background:#ecfdf5;border-color:#059669;color:#065f46;box-shadow:0 6px 14px -8px rgba(5,150,105,.6)}
    .day-pill input:checked+span i{opacity:1}
    .day-pill input:focus-visible+span{box-shadow:0 0 0 4px rgba(5,150,105,.2)}
    .curve-options{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
    .curve-opt{position:relative;min-width:0}
    .curve-opt input{position:absolute;opacity:0;width:1px;height:1px}
    .curve-opt span{display:flex;flex-direction:column;align-items:center;justify-content:flex-start;gap:7px;
        min-height:176px;height:100%;padding:14px 10px 12px;border-radius:18px;text-align:center;
        border:1.8px solid #e3e8f2;background:#f8fafd;cursor:pointer;transition:all .16s;font-size:13px;font-weight:900;color:#5b6579}
    .curve-opt .c-ico{width:62px;height:78px;flex:none;border-radius:20px;display:grid;place-items:center;
        font-size:27px;background:#eef2ff;color:#6366f1;transition:all .16s}
    .curve-opt span small{font-size:11px;font-weight:600;color:#9aa3b7;line-height:1.9;min-height:58px;display:flex;align-items:flex-start;justify-content:center}
    .curve-opt:hover span{border-color:#c9d2e8;background:#fff}
    .curve-opt input:checked+span{background:#eef2ff;border-color:#4f46e5;color:#3730a3;box-shadow:0 8px 18px -10px rgba(79,70,229,.55)}
    .curve-opt input:checked+span .c-ico{background:linear-gradient(160deg,#4f46e5,#8b5cf6);color:#fff;
        box-shadow:0 8px 16px -8px rgba(79,70,229,.6)}
    .curve-opt input:checked+span small{color:#6366f1}
    .curve-opt span b{line-height:1.7;display:block}
    .curve-opt input:focus-visible+span{box-shadow:0 0 0 4px rgba(79,70,229,.2)}

    .gs-preview{border-radius:18px;padding:18px;background:linear-gradient(180deg,#f8faff,#eef4ff);
        border:1.5px dashed #a5b4fc;overflow:hidden;position:relative}
    .gs-preview-top{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;flex-wrap:wrap}
    .gs-preview-title{font-size:13.5px;font-weight:900;color:#3730a3;display:flex;align-items:center;gap:8px}
    .gs-preview-title i{width:28px;height:28px;border-radius:9px;display:grid;place-items:center;background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;font-size:14px}
    .gs-preview-days{font-size:12px;font-weight:900;color:#065f46;background:#ecfdf5;border:1px solid #6ee7b7;padding:5px 13px;border-radius:999px}
    .gs-story{display:grid;grid-template-columns:1fr auto 1fr auto 1fr;gap:6px;align-items:stretch;margin-top:4px}
    .gs-story-card{background:#fff;border:1.5px solid #e3e8f2;border-radius:14px;padding:10px 12px;text-align:center;min-width:0;
        display:flex;flex-direction:column;gap:2px;justify-content:center}
    .gs-story-card b{font-size:17px;font-weight:900;color:#0f172a;font-variant-numeric:tabular-nums;direction:ltr}
    .gs-story-card span{font-size:11px;font-weight:700;color:#7c86a0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .gs-story-card.hl{border-color:#4f46e5;background:#eef2ff;box-shadow:0 8px 18px -12px rgba(79,70,229,.5)}
    .gs-story-card.hl b{color:#3730a3}
    .gs-story-arrow{align-self:center;color:#a5b4fc;font-size:18px;flex:none}
    .gs-story-sent{margin-top:12px;font-size:13px;font-weight:700;color:#334155;line-height:2;
        background:#fff;border:1px solid #e3e8f2;border-radius:12px;padding:10px 14px}
    .gs-story-sent b{color:#0f172a;font-variant-numeric:tabular-nums}
    .gs-ramp-line{position:relative;height:8px;background:#e0e7ff;border-radius:999px;margin:14px 4px 2px;overflow:hidden}
    .gs-ramp-fill{position:absolute;inset:0;border-radius:999px;background:linear-gradient(90deg,#4f46e5,#8b5cf6,#10b981);transition:width .35s}
    .gs-alert-err{background:#fef2f2;border:1.5px solid #fecaca;border-radius:15px;padding:12px 15px;margin-bottom:14px;font-size:13px;font-weight:600;color:#b91c1c}
    .gs-alert-ok{background:#ecfdf5;border:1.5px solid #6ee7b7;border-radius:15px;padding:12px 15px;margin-bottom:14px;font-size:13px;color:#047857;font-weight:800}
    .gs-check{display:flex;gap:10px;align-items:flex-start;font-size:13px;font-weight:700;color:#92400e;
        background:#fffbeb;border:1.5px solid #fcd34d;border-radius:14px;padding:12px 15px;cursor:pointer;line-height:1.9}
    .gs-check input{width:19px;height:19px;accent-color:#d97706;margin-top:4px;flex:none}
    .gs-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:6px;flex-wrap:wrap}
    .btn-gs-primary{display:inline-flex;align-items:center;gap:8px;padding:13px 32px;border-radius:14px;border:none;
        background:linear-gradient(135deg,#059669,#10b981);color:#fff;font-weight:900;font-size:15px;cursor:pointer;
        box-shadow:0 14px 26px -10px rgba(5,150,105,.65);transition:transform .15s,box-shadow .15s,filter .15s}
    .btn-gs-primary:hover{transform:translateY(-2px);filter:brightness(1.05)}
    .btn-gs-danger{display:inline-flex;align-items:center;gap:7px;padding:13px 22px;border-radius:14px;border:1.8px solid #fecaca;background:#fff;color:#b91c1c;font-weight:800;font-size:14px;cursor:pointer}
    .btn-gs-danger:hover{background:#fef2f2}
    .gs-habits{margin-top:14px}
    .habit-row{display:flex;gap:10px;align-items:center;font-size:13px;padding:12px 4px;border-top:1px solid #f1f5f9;flex-wrap:wrap}
    .habit-ico{width:38px;height:38px;flex:none;border-radius:13px;display:grid;place-items:center;background:linear-gradient(135deg,#eef2ff,#e0f2fe);font-size:17px;color:#4f46e5}
    .habit-stats{display:inline-flex;gap:6px;flex-wrap:wrap;font-size:11.5px;color:#64748b;font-weight:800}
    .habit-stats i{font-style:normal;background:#f1f5f9;padding:3px 10px;border-radius:999px}
    .habit-add{display:grid;grid-template-columns:1.4fr 1fr 1fr auto;gap:10px;margin-top:14px;align-items:end}
    .gs-count{flex:none;font-size:12px;font-weight:900;color:#7c3aed;background:#f5f3ff;border:1.5px solid #ddd6fe;
        padding:4px 13px;border-radius:999px;font-variant-numeric:tabular-nums;white-space:nowrap}
    .hab-list{display:grid;gap:10px;grid-template-columns:1fr 1fr}
    .hab-card{display:block;border:1.8px solid #e3e8f2;background:#f8fafd;border-radius:16px;padding:12px 14px;transition:all .16s;cursor:pointer}
    .hab-card:hover{border-color:#c9d2e8;background:#fff}
    .hab-card.on{border-color:#4f46e5;background:#f5f6ff;box-shadow:0 8px 20px -12px rgba(79,70,229,.5)}
    .hab-card input[type=checkbox].hab-on{position:absolute;opacity:0;width:1px;height:1px}
    .hab-top{display:flex;align-items:center;gap:10px}
    .hab-box{width:22px;height:22px;flex:none;border-radius:8px;border:2px solid #cbd5e1;background:#fff;display:grid;place-items:center;
        font-size:13px;color:transparent;transition:all .15s}
    .hab-card.on .hab-box{background:linear-gradient(135deg,#4f46e5,#8b5cf6);border-color:#4f46e5;color:#fff}
    .hab-title{flex:1;min-width:0;font-size:13.5px;font-weight:900;color:#0f172a;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .hab-title .hab-stats{display:block;font-size:11px;font-weight:700;color:#8a94a8;margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .hab-badges{display:flex;gap:5px;flex:none;flex-wrap:wrap}
    .hab-badges i{font-style:normal;font-size:10.5px;font-weight:800;background:#eef2ff;color:#4f46e5;padding:2px 9px;border-radius:999px;white-space:nowrap}
    .hab-badges i.avoid{background:#fef2f2;color:#b91c1c}
    .hab-badges i.time{background:#f0f9ff;color:#075985}
    .hab-stats{font-size:11.5px;font-weight:700;color:#8a94a8;margin-top:2px}
    .hab-body{display:none;margin-top:12px;padding-top:12px;border-top:1px dashed #dbe1ee;cursor:default}
    .hab-card.on .hab-body{display:block}
    .hab-rel{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}
    .rel-opt{position:relative}
    .rel-opt input{position:absolute;opacity:0;width:1px;height:1px}
    .rel-opt span{display:flex;align-items:center;justify-content:center;gap:6px;padding:9px 6px;border-radius:12px;font-size:12px;font-weight:800;
        border:1.6px solid #e3e8f2;background:#fff;color:#5b6579;cursor:pointer;transition:all .14s;text-align:center}
    .rel-opt input:checked+span{border-color:#059669;background:#ecfdf5;color:#065f46}
    .rel-opt.neg input:checked+span{border-color:#dc2626;background:#fef2f2;color:#991b1b}
    .rel-opt.wake input:checked+span{border-color:#0284c7;background:#f0f9ff;color:#075985}
    .rel-opt.sleep input:checked+span{border-color:#7c3aed;background:#f5f3ff;color:#5b21b6}
    .rel-opt input:focus-visible+span{box-shadow:0 0 0 4px rgba(79,70,229,.18)}
    .hab-target{margin-top:10px;display:grid;gap:7px}
    .hab-target input{height:46px}
    @media (max-width:680px){
        .gs-wrap{padding:14px 10px 40px}
        .gs-hero{padding:22px 18px;border-radius:20px}
        .gs-hero-ring{display:none}
        .gs-sec{padding:16px 14px}
        .gs-grid-2,.gs-grid-3{grid-template-columns:1fr}
        .kind-grid{grid-template-columns:1fr}
        .curve-options{grid-template-columns:1fr;gap:8px}
        .curve-opt span{min-height:0;flex-direction:row;justify-content:flex-start;text-align:start;padding:12px 14px}
        .curve-opt .c-ico{width:38px;height:38px;font-size:18px}
        .hab-rel.trio{grid-template-columns:1fr 1fr}
        .hab-list{grid-template-columns:1fr}
        .gs-story{grid-template-columns:1fr;gap:4px}
        .gs-story-arrow{transform:rotate(-90deg);justify-self:center}
        .gs-actions{position:sticky;bottom:10px;background:rgba(255,255,255,.94);backdrop-filter:blur(12px);
            border:1.5px solid #e2e8f0;border-radius:16px;padding:10px;box-shadow:0 14px 32px -12px rgba(15,23,42,.4)}
        .btn-gs-primary{flex:1;justify-content:center}
        .habit-add{grid-template-columns:1fr 1fr}
        .habit-add .btn-gs-primary{grid-column:1/-1}
    }
    @media (max-width:400px){.habit-add{grid-template-columns:1fr}}
</style>
@endpush

@section('content')
@php $kind = old('kind', $goal?->kind ?? 'general'); @endphp
<div class="gs-wrap">
    <div class="gs-hero">
        <div class="gs-hero-ring"></div>
        <span class="gs-eyebrow"><i class="bi bi-bullseye"></i> {{ $mode === 'setup' ? __('Set up your goal') : __('Edit goal') }}</span>
        <h1 class="gs-title">{{ $mode === 'setup' ? __('Where do you want to go?') : __('Edit goal') }}</h1>
        <p class="gs-sub">{{ __('One active goal. Weekly levels and reviews come in later steps.') }}</p>
        <div class="gs-meta">
            <span class="gs-chip" data-gs-chip-days><i class="bi bi-calendar-event-fill"></i> <b data-gs-days-num>–</b>&nbsp;{{ __('days to target') }}</span>
            <span class="gs-chip"><i class="bi bi-graph-up-arrow"></i> <b data-gs-growth>–</b></span>
        </div>
    </div>

    @if($errors->any())
        <div class="gs-alert-err">
            <div style="font-weight:900;margin-bottom:6px;"><i class="bi bi-exclamation-octagon-fill"></i> {{ __('Please check the fields below and try again.') }}</div>
            <ul style="margin:0;padding-inline-start:18px;">
                @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $mode === 'setup' ? route('goals.store') : route('goals.update') }}">
        @csrf
        @if($mode !== 'setup') @method('PUT') @endif

        {{-- 00 kind --}}
        <div class="gs-sec s1">
            <div class="gs-sec-head">
                <span class="gs-num">۰۱</span>
                <span class="gs-sec-ico"><i class="bi bi-signpost-2-fill"></i></span>
                <div>
                    <p class="gs-sec-title">{{ __('Goal type') }}</p>
                    <p class="gs-sec-desc">{{ __('What kind of journey is this?') }}</p>
                </div>
            </div>
            <label class="gs-field"><span class="lbl"><i class="bi bi-signpost-2-fill"></i>{{ __('Goal type') }}</span>
                <span class="gs-control no-ico">
                    <select name="kind" class="gs-select @error('kind') is-invalid @enderror">
                        <option value="general" @selected($kind === 'general')>{{ __('General goal') }}</option>
                        <option value="exam" @selected($kind === 'exam')>{{ __('Dated goal') }}</option>
                        <option value="skill" @selected($kind === 'skill')>{{ __('Skill') }}</option>
                        <option value="habit" @selected($kind === 'habit')>{{ __('Steady path') }}</option>
                        <option value="project" @selected($kind === 'project')>{{ __('Project with deadline') }}</option>
                    </select>
                </span>
                @error('kind')<span class="gs-err"><i class="bi bi-exclamation-circle"></i>{{ $message }}</span>@enderror
                <span class="gs-hint"><i class="bi bi-info-circle"></i> {{ __('What kind of journey is this?') }}</span>
            </label>
            <div style="display:grid;gap:14px;margin-top:14px;">
                <label class="gs-field"><span class="lbl"><i class="bi bi-bullseye"></i>{{ __('Title') }}</span>
                    <span class="gs-control">
                        <i class="bi bi-type"></i>
                        <input type="text" name="title" required maxlength="120" value="{{ old('title', $goal?->title) }}" placeholder="{{ __('Goal title') }}" class="gs-input @error('title') is-invalid @enderror">
                    </span>
                    @error('title')<span class="gs-err"><i class="bi bi-exclamation-circle"></i>{{ $message }}</span>@enderror
                </label>
                <div class="gs-field"><span class="lbl"><i class="bi bi-folder-fill"></i>{{ __('Linked projects') }}</span>
                    @php
                        $selProjects = old('project_ids', $selectedProjectIds ?? ($goal ? $goal->allProjectIds() : []));
                        if (!is_array($selProjects)) $selProjects = [];
                        $selProjects = array_map('intval', $selProjects);
                    @endphp
                    @if($projects->isEmpty())
                        <span class="gs-hint"><i class="bi bi-inbox"></i> {{ __('No projects yet — create one first') }}</span>
                    @else
                        <div class="pick-pills">
                            @foreach($projects as $p)
                                <label class="pick-pill">
                                    <input type="checkbox" name="project_ids[]" value="{{ $p->id }}" @checked(in_array((int) $p->id, $selProjects, true))>
                                    <span><i class="bi bi-folder-fill"></i>{{ $p->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                    <span class="gs-hint"><i class="bi bi-info-circle"></i> {{ __('Choose one or more projects — time there counts as study') }}</span>
                    @error('project_ids')<span class="gs-err"><i class="bi bi-exclamation-circle"></i>{{ $message }}</span>@enderror
                </div>
            </div>
        </div>

        {{-- 02 Timeline --}}
        <div class="gs-sec s2">
            <div class="gs-sec-head">
                <span class="gs-num">۰۲</span>
                <span class="gs-sec-ico"><i class="bi bi-calendar-range-fill"></i></span>
                <div>
                    <p class="gs-sec-title">{{ __('Timeline & pace') }}</p>
                    <p class="gs-sec-desc">{{ __('Start strong, finish stronger') }}</p>
                </div>
            </div>
            <div class="gs-grid-2">
                <label class="gs-field"><span class="lbl"><i class="bi bi-calendar-check-fill"></i>{{ __('Start date') }}</span>
                    <span class="gs-control">
                        <i class="bi bi-calendar3"></i>
                        <x-jalali-date name="start_date" :value="old('start_date', $goal?->start_date?->toDateString())" required class="gs-input @error('start_date') is-invalid @enderror" />
                    </span>
                    @error('start_date')<span class="gs-err"><i class="bi bi-exclamation-circle"></i>{{ $message }}</span>@enderror
                    <span class="gs-hint"><i class="bi bi-heart"></i> {{ __('Countdown starts from this day') }}</span>
                </label>
                <div class="gs-field" data-gs-target-wrap>
                    <span class="lbl"><i class="bi bi-flag-fill"></i><span data-gs-target-label>{{ __('Target date') }}</span></span>
                    <span class="gs-control">
                        <i class="bi bi-calendar-event"></i>
                        <x-jalali-date name="target_date" :value="old('target_date', $goal?->target_date?->toDateString())" class="gs-input @error('target_date') is-invalid @enderror" />
                    </span>
                    @error('target_date')<span class="gs-err"><i class="bi bi-exclamation-circle"></i>{{ $message }}</span>@enderror
                    <span class="gs-hint"><i class="bi bi-heart"></i> <span data-gs-target-hint>{{ $kind === 'habit' ? __('No end date, just a kind rhythm') : __('With a fixed date and countdown') }}</span></span>
                </div>
            </div>
            <div class="gs-grid-2" style="margin-top:14px;">
                <label class="gs-field"><span class="lbl"><i class="bi bi-cloud-sun"></i>{{ __('Gentle start') }}</span>
                    <span class="gs-amount">
                        <span class="gs-step"><button type="button" data-gs-plus="baseline_daily_minutes">▲</button><button type="button" data-gs-minus="baseline_daily_minutes">▼</button></span>
                        <input type="number" data-gs-num name="baseline_daily_minutes" required min="0" max="1440" step="1" inputmode="numeric" value="{{ old('baseline_daily_minutes', $goal?->baseline_daily_minutes ?? 30) }}" class="gs-input @error('baseline_daily_minutes') is-invalid @enderror">
                        <span class="gs-unit"><i class="bi bi-clock"></i>{{ __('minutes a day') }}</span>
                    </span>
                    <span class="gs-hint"><i class="bi bi-emoji-smile"></i> {{ __('How many minutes feels easy to begin with?') }}</span>
                </label>
                <label class="gs-field"><span class="lbl"><i class="bi bi-stars"></i>{{ __('Dream pace') }}</span>
                    <span class="gs-amount">
                        <span class="gs-step"><button type="button" data-gs-plus="ideal_daily_minutes">▲</button><button type="button" data-gs-minus="ideal_daily_minutes">▼</button></span>
                        <input type="number" data-gs-num name="ideal_daily_minutes" required min="0" max="1440" step="1" inputmode="numeric" value="{{ old('ideal_daily_minutes', $goal?->ideal_daily_minutes ?? 180) }}" class="gs-input @error('ideal_daily_minutes') is-invalid @enderror">
                        <span class="gs-unit"><i class="bi bi-clock"></i>{{ __('minutes a day') }}</span>
                    </span>
                    <span class="gs-hint"><i class="bi bi-heart"></i> {{ __('Where would you love to arrive, with no pressure?') }}</span>
                </label>
            </div>
        </div>

        {{-- 03 System --}}
        <div class="gs-sec s3">
            <div class="gs-sec-head">
                <span class="gs-num">۰۳</span>
                <span class="gs-sec-ico"><i class="bi bi-sliders"></i></span>
                <div>
                    <p class="gs-sec-title">{{ __('Study system') }}</p>
                    <p class="gs-sec-desc">{{ __('Growth rhythm') }}</p>
                </div>
            </div>
            <div class="gs-grid-3">
                <label class="gs-field"><span class="lbl"><i class="bi bi-stopwatch-fill"></i>{{ __('Calm focus block') }}</span>
                    <span class="gs-amount">
                        <span class="gs-step"><button type="button" data-gs-plus="block_min_minutes">▲</button><button type="button" data-gs-minus="block_min_minutes">▼</button></span>
                        <input type="number" data-gs-num name="block_min_minutes" min="1" max="255" step="1" inputmode="numeric" value="{{ old('block_min_minutes', $goal?->block_min_minutes ?? 25) }}" class="gs-input">
                        <span class="gs-unit"><i class="bi bi-clock"></i>{{ __('min') }}</span>
                    </span>
                    <span class="gs-hint"><i class="bi bi-cup-hot"></i> {{ __('How long is one easy session? e.g. 25') }}</span>
                </label>
                <label class="gs-field"><span class="lbl"><i class="bi bi-lightning-charge-fill"></i>{{ __('Minimum for a day to count') }}</span>
                    <span class="gs-amount">
                        <span class="gs-step"><button type="button" data-gs-plus="active_day_min_minutes">▲</button><button type="button" data-gs-minus="active_day_min_minutes">▼</button></span>
                        <input type="number" data-gs-num name="active_day_min_minutes" min="1" max="255" step="1" inputmode="numeric" value="{{ old('active_day_min_minutes', $goal?->active_day_min_minutes ?? 20) }}" class="gs-input">
                        <span class="gs-unit"><i class="bi bi-clock"></i>{{ __('min') }}</span>
                    </span>
                    <span class="gs-hint"><i class="bi bi-emoji-smile"></i> {{ __('Below this we gently count the day as rest') }}</span>
                </label>
                <div class="gs-field"><span class="lbl"><i class="bi bi-bezier2"></i>{{ __('Growth rhythm') }}</span>
                    @php $curve = old('ramp_curve', $goal?->ramp_curve ?? 'linear'); @endphp
                    <div class="curve-options" role="radiogroup">
                        <label class="curve-opt">
                            <input type="radio" name="ramp_curve" value="linear" @checked($curve === 'linear')>
                            <span><span class="c-ico"><i class="bi bi-graph-up-arrow"></i></span><b>{{ __('Steady') }}</b><small>{{ __('Same pace every week') }}</small></span>
                        </label>
                        <label class="curve-opt">
                            <input type="radio" name="ramp_curve" value="ease_in" @checked($curve === 'ease_in')>
                            <span><span class="c-ico"><i class="bi bi-sunrise-fill"></i></span><b>{{ __('Gentle beginning') }}</b><small>{{ __('Start easy, grow later') }}</small></span>
                        </label>
                        <label class="curve-opt">
                            <input type="radio" name="ramp_curve" value="ease_out" @checked($curve === 'ease_out')>
                            <span><span class="c-ico"><i class="bi bi-rocket-takeoff-fill"></i></span><b>{{ __('Strong finish') }}</b><small>{{ __('Push harder at the end') }}</small></span>
                        </label>
                    </div>
                </div>
            </div>

            <fieldset style="border:0;padding:0;margin:16px 0 0;">
                <legend class="gs-field" style="margin-bottom:9px;"><span class="lbl"><i class="bi bi-cup-hot-fill"></i>{{ __('Rest days') }}</span></legend>
                <span class="gs-hint" style="margin-bottom:9px;"><i class="bi bi-heart"></i> {{ __('Choose days to fully rest, no guilt') }}</span>
                @php $rest = old('rest_weekdays', $goal?->rest_weekdays ?? [6]); if (!is_array($rest)) $rest = []; @endphp
                <div class="gs-days">
                    @foreach([0 => __('Sat'), 1 => __('Sun'), 2 => __('Mon'), 3 => __('Tue'), 4 => __('Wed'), 5 => __('Thu'), 6 => __('Fri')] as $d => $lbl)
                        <label class="day-pill"><input type="checkbox" name="rest_weekdays[]" value="{{ $d }}" @checked(in_array($d, array_map('intval', $rest), true))><span><i class="bi bi-moon-stars"></i>{{ $lbl }}</span></label>
                    @endforeach
                </div>
            </fieldset>
        </div>

        @if($mode === 'setup' && \App\Models\Goal::forUser(auth()->id())->active()->exists())
            <label class="gs-check"><input type="checkbox" name="archive_others" value="1"><span><i class="bi bi-archive-fill"></i> {{ __('Archive my current active goal and replace it') }}</span></label>
        @endif

        <div class="gs-preview" style="margin-top:14px;">
            <div class="gs-preview-top">
                <span class="gs-preview-title"><i class="bi bi-stars"></i> {{ __('Your ramp at a glance') }}</span>
                <span class="gs-preview-days" data-gs-days-badge>–</span>
            </div>
            <div class="gs-story">
                <div class="gs-story-card"><b data-gs-b>–</b><span data-gs-s>–</span><span>{{ __('Gentle start') }}</span></div>
                <span class="gs-story-arrow">←</span>
                <div class="gs-story-card hl"><b data-gs-m>–</b><span data-gs-m-date>–</span><span data-gs-m-label>≈</span></div>
                <span class="gs-story-arrow">←</span>
                <div class="gs-story-card"><b data-gs-e>–</b><span data-gs-r>–</span><span data-gs-e-label>{{ __('Dream pace') }}</span></div>
            </div>
            <div class="gs-story-sent" data-gs-sent>–</div>
            <div class="gs-ramp-line"><div class="gs-ramp-fill" data-gs-fill style="width:0%"></div></div>
            <div data-ramp-preview style="display:none;"></div>
        </div>

        {{-- 04 Habits (bottom, compact) --}}
        <div class="gs-sec s4" style="margin-top:14px;">
            <div class="gs-sec-head">
                <span class="gs-num">۰۴</span>
                <span class="gs-sec-ico"><i class="bi bi-heart-pulse-fill"></i></span>
                <div style="flex:1;min-width:0;">
                    <p class="gs-sec-title">{{ __('Linked habits') }}</p>
                    <p class="gs-sec-desc">{{ __('One list for everything — pick a habit, then its relation') }}</p>
                </div>
                <span class="gs-count" data-hab-count></span>
            </div>
            @php
                $habLinkMap = $linkMap ?? [];
                $habStats = $routineStats ?? [];
            @endphp
            @if(($routines ?? collect())->isEmpty())
                <span class="gs-hint"><i class="bi bi-inbox"></i> {{ __('No routines yet — create one first') }}</span>
            @else
                <div class="hab-list">
                    @foreach(($routines ?? []) as $r)
                        @php
                            $hbId = (int) $r->id;
                            $hbLink = $habLinkMap[$hbId] ?? null;
                            $hbOn = (bool) old("routine_links.$hbId.on", $hbLink ? 1 : 0);
                            $hbDirDefault = ($r->behavior_type ?? null) === 'avoid' ? 'against' : 'for';
                            if ($hbLink && ($hbLink->direction ?? null)) $hbDirDefault = $hbLink->direction;
                            $hbDir = old("routine_links.$hbId.direction", $hbDirDefault);
                            $hbTime = old("routine_links.$hbId.target_time", $hbLink?->target_time ?? '');
                            $hbVal = old("routine_links.$hbId.target_value", $hbLink?->target_value ?? '');
                            $hbIsTime = (($r->tracking_mode ?? null) === 'value' && ($r->value_kind ?? null) === 'time');
                            $hbIsNum = !$hbIsTime;
                            $hbUnit = $r->value_unit ?: ((($r->tracking_mode ?? null) === 'sets') ? __('Sets') : __('Value'));
                            $hbStat = $hbLink ? ($habStats[$hbLink->id] ?? null) : null;
                        @endphp
                        <div class="hab-card{{ $hbOn ? ' on' : '' }}" data-hab>
                            <label class="hab-top">
                                <input type="checkbox" class="hab-on" name="routine_links[{{ $hbId }}][on]" value="1" @checked($hbOn)>
                                <span class="hab-box"><i class="bi bi-check-lg"></i></span>
                                <span class="hab-title">{{ $r->title }}
                                    @if($hbStat && !($hbStat['trashed'] ?? false))
                                        <span class="hab-stats">7d: {{ $hbStat['adherence7'] ?? 0 }}% · 30d: {{ $hbStat['adherence30'] ?? 0 }}% · 🔥{{ $hbStat['streak'] ?? 0 }}</span>
                                    @endif
                                </span>
                                <span class="hab-badges">
                                    @if($r->trashed())<i class="avoid">{{ __('Removed') }} · {{ __('Removed routine') }}</i>
                                    @else
                                    @if(($r->behavior_type ?? null) === 'avoid')<i class="avoid">{{ __('Avoid') }}</i>@endif
                                    @if($hbIsTime)<i class="time">⏰</i>@else<i>{{ $hbUnit }}</i>@endif
                                    @endif
                                </span>
                            </label>
                            <div class="hab-body" data-hab-body>
                                <span class="gs-hint"><i class="bi bi-signpost-2"></i> {{ __('How this habit relates to your goal') }}</span>
                                <span class="hab-rel{{ $hbIsTime ? ' trio' : '' }}">
                                    <label class="rel-opt"><input type="radio" name="routine_links[{{ $hbId }}][direction]" value="for" @checked($hbDir === 'for')><span><i class="bi bi-arrow-up-circle-fill"></i>{{ __('Same direction — helps the goal') }}</span></label>
                                    <label class="rel-opt neg"><input type="radio" name="routine_links[{{ $hbId }}][direction]" value="against" @checked($hbDir === 'against')><span><i class="bi bi-arrow-down-circle-fill"></i>{{ __('Opposite — avoid it for this goal') }}</span></label>
                                    @if($hbIsTime)
                                        <label class="rel-opt wake"><input type="radio" name="routine_links[{{ $hbId }}][direction]" value="wake" @checked($hbDir === 'wake')><span><i class="bi bi-alarm-fill"></i>{{ __('Wake-up target') }}</span></label>
                                        <label class="rel-opt sleep"><input type="radio" name="routine_links[{{ $hbId }}][direction]" value="sleep" @checked($hbDir === 'sleep')><span><i class="bi bi-moon-stars-fill"></i>{{ __('Sleep target') }}</span></label>
                                    @endif
                                </span>
                                @if($hbIsTime)
                                    <span class="hab-target" data-hab-target="time">
                                        <span class="gs-hint"><i class="bi bi-clock"></i> {{ __('Target time') }}</span>
                                        <input type="time" name="routine_links[{{ $hbId }}][target_time]" value="{{ $hbTime }}" class="gs-input" style="padding-inline-start:14px;direction:ltr;text-align:center;">
                                    </span>
                                @else
                                    <span class="hab-target" data-hab-target="value">
                                        <span class="gs-hint"><i class="bi bi-123"></i> {{ __('Target value') }} ({{ $hbUnit }})</span>
                                        <span class="gs-amount">
                                            <span class="gs-step"><button type="button" data-step="1" data-hab-step="1">▲</button><button type="button" data-step="1" data-hab-step="-1">▼</button></span>
                                            <input type="number" data-gs-num name="routine_links[{{ $hbId }}][target_value]" min="0" max="100000" step="any" inputmode="decimal" value="{{ $hbVal }}" class="gs-input">
                                            <span class="gs-unit"><i class="bi bi-bullseye"></i>{{ $hbUnit }}</span>
                                        </span>
                                    </span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="gs-actions">
            @if($mode !== 'setup')
                <button type="submit" form="goalArchiveForm" class="btn-gs-danger"><i class="bi bi-archive"></i>{{ __('Archive') }}</button>
            @endif
            <button type="submit" class="btn-gs-primary"><i class="bi bi-check2-circle"></i>{{ $mode === 'setup' ? __('Create goal') : __('Save') }}</button>
        </div>
    </form>

    @if($mode !== 'setup')
    <form id="goalArchiveForm" method="POST" action="{{ route('goals.archive') }}" style="display:none;">@csrf</form>
    @endif

    @if($mode !== 'setup' && isset($goal))
    <div class="gs-sec" style="margin-top:14px;">
        <div style="display:flex;gap:10px;align-items:center;justify-content:space-between;flex-wrap:wrap;">
            <div class="gs-sec-head" style="margin:0;">
                <span class="gs-sec-ico"><i class="bi bi-journal-check"></i></span>
                <div>
                    <p class="gs-sec-title">{{ __('Weekly review') }}</p>
                    <p class="gs-sec-desc">{{ __('Supporting habits') }}</p>
                </div>
            </div>
            <a href="{{ route('goals.review.show') }}" class="btn-gs-primary" style="text-decoration:none;padding:10px 20px;font-size:13px;"><i class="bi bi-journal-check"></i>{{ __('Weekly review') }}</a>
        </div>
    </div>
    @endif
</div>

<script>
(function () {
    const kindSelect = document.querySelector('select[name="kind"]');
    const kindInputs = document.querySelectorAll('input[name="kind"]');
    const startInput = document.querySelector('[name="start_date"]');
    const targetInput = document.querySelector('[name="target_date"]');
    const baseInput = document.querySelector('[name="baseline_daily_minutes"]');
    const idealInput = document.querySelector('[name="ideal_daily_minutes"]');
    const numInputs = document.querySelectorAll('[data-gs-num]');
    const box = document.querySelector('[data-ramp-preview]');
    const unit = @json(__('min'));
    const unitDay = @json(__('minutes a day'));
    const dayWord = @json(__('Day'));
    const daysNum = document.querySelector('[data-gs-days-num]');
    const daysBadge = document.querySelector('[data-gs-days-badge]');
    const chipDays = document.querySelector('[data-gs-chip-days]');
    const growthEl = document.querySelector('[data-gs-growth]');
    const fill = document.querySelector('[data-gs-fill]');
    const bEl = document.querySelector('[data-gs-b]');
    const mEl = document.querySelector('[data-gs-m]');
    const mDate = document.querySelector('[data-gs-m-date]');
    const mLabel = document.querySelector('[data-gs-m-label]');
    const eEl = document.querySelector('[data-gs-e]');
    const sEl = document.querySelector('[data-gs-s]');
    const rEl = document.querySelector('[data-gs-r]');
    const sent = document.querySelector('[data-gs-sent]');
    const targetWrap = document.querySelector('[data-gs-target-wrap]');
    const targetLabel = document.querySelector('[data-gs-target-label]');
    const targetHint = document.querySelector('[data-gs-target-hint]');
    const txtTarget = @json(__('Target date'));
    const txtWithDate = @json(__('With a fixed date and countdown'));
    const txtSteady = @json(__('No end date, just a kind rhythm'));
    const txtDaysLeft = @json(__('days left'));
    const txtNoDeadline = @json(__('no deadline — steady pace'));

    /* ── numeric-only, same convention as planner/workouts: fa/ar digits → en, strip the rest ── */
    const FA = '۰۱۲۳۴۵۶۷۸۹', AR = '٠١٢٣٤٥٦٧٨٩';
    function isDecimalInput(el) {
        return el && (el.getAttribute('step') === 'any' || el.inputMode === 'decimal');
    }
    function normNum(str, allowDot) {
        let s = String(str ?? '')
            .replace(/[۰-۹]/g, d => FA.indexOf(d))
            .replace(/[٠-٩]/g, d => AR.indexOf(d))
            .replace(/[^0-9.]/g, '');
        if (!allowDot) return s.replace(/\./g, '');
        const parts = s.split('.');
        return parts.length > 1 ? parts[0] + '.' + parts.slice(1).join('').slice(0, 2) : s;
    }
    numInputs.forEach(el => {
        const dec = isDecimalInput(el);
        el.addEventListener('beforeinput', (ev) => {
            if (ev.data == null) return;
            if (dec ? /[^0-9۰-۹٠-٩.]/.test(ev.data) : /[^0-9۰-۹٠-٩]/.test(ev.data)) ev.preventDefault();
        });
        el.addEventListener('input', () => {
            const clean = normNum(el.value, dec).slice(0, dec ? 8 : 4);
            if (el.value !== clean) el.value = clean;
            clamp(el);
            tick();
        });
        el.addEventListener('blur', () => {
            const clean = normNum(el.value, dec).slice(0, dec ? 8 : 4);
            el.value = clean;
            clamp(el);
            tick();
        });
        el.addEventListener('wheel', () => el.blur(), { passive: true });
    });
    function clamp(el) {
        if (el.value === '') return;
        const dec = isDecimalInput(el);
        const min = parseFloat(el.min || '0'), max = parseFloat(el.max || '100000');
        let v = parseFloat(el.value);
        if (isNaN(v)) { el.value = ''; return; }
        if (!dec) v = Math.round(v);
        if (v < min) el.value = dec ? String(min) : String(Math.round(min));
        if (v > max) el.value = dec ? String(max) : String(Math.round(max));
    }
    document.querySelectorAll('[data-gs-plus],[data-gs-minus],[data-hab-step]').forEach(btn => {
        btn.addEventListener('click', () => {
            let input = btn.closest('.gs-amount')?.querySelector('input');
            let delta;
            if (btn.hasAttribute('data-hab-step')) {
                delta = parseInt(btn.getAttribute('data-hab-step'), 10) || 1;
            } else {
                const name = btn.getAttribute('data-gs-plus') || btn.getAttribute('data-gs-minus');
                input = input || document.querySelector('[name="' + name + '"]');
                delta = btn.hasAttribute('data-gs-plus') ? 5 : -5;
            }
            if (!input) return;
            const decStep = isDecimalInput(input);
            let v = parseFloat(normNum(input.value, decStep) || '0');
            v += delta;
            const min = parseFloat(input.min || '0'), max = parseFloat(input.max || '100000');
            v = Math.min(max, Math.max(min, v));
            input.value = decStep ? String(Math.round(v * 100) / 100) : String(Math.round(v));
            tick();
        });
    });

    function kind() {
        if (kindSelect) return kindSelect.value || 'general';
        const c = document.querySelector('input[name="kind"]:checked');
        return c ? c.value : 'general';
    }
    function syncKind() {
        const k = kind();
        const isHabit = k === 'habit';
        if (targetWrap) targetWrap.style.display = isHabit ? 'none' : '';
        if (targetLabel) targetLabel.textContent = txtTarget;
        if (targetHint) targetHint.textContent = isHabit ? txtSteady : txtWithDate;
        if (targetInput) {
            if (isHabit) { targetInput.removeAttribute('required'); targetInput.disabled = true; }
            else { targetInput.disabled = false; }
        }
    }
    function fmt(d) { return d || '–'; }
    function tick() {
        syncKind();
        const k = kind();
        const s = startInput?.value, e = targetInput?.value;
        const b = parseInt(normNum(baseInput?.value) || '0', 10), i = parseInt(normNum(idealInput?.value) || '0', 10);
        if (k === 'habit' || !s || (k !== 'habit' && !e)) {
            if (k === 'habit') {
                if (daysNum) daysNum.textContent = '∞';
                if (daysBadge) daysBadge.textContent = txtNoDeadline;
                if (chipDays) chipDays.style.display = '';
                if (growthEl) growthEl.textContent = b + ' → ' + i + ' ' + unit;
                if (bEl) bEl.textContent = b;
                if (mEl) mEl.textContent = '≈ ' + Math.round((b + i) / 2);
                if (mDate) mDate.textContent = '–';
                if (eEl) eEl.textContent = i;
                if (sEl) sEl.textContent = fmt(s);
                if (rEl) rEl.textContent = txtSteady;
                if (mLabel) mLabel.textContent = @json(__('Dream pace'));
                if (sent) sent.innerHTML = '';
                if (sent) sent.textContent = b + ' ' + unitDay + ' → ' + i + ' ' + unitDay + ' · ' + txtSteady;
                if (fill) fill.style.width = '55%';
                if (box) box.textContent = '';
                return;
            }
            if (box) box.textContent = '';
            if (daysNum) daysNum.textContent = '–';
            if (daysBadge) daysBadge.textContent = '–';
            if (fill) fill.style.width = '0%';
            return;
        }
        const sd = new Date(s), ed = new Date(e);
        if (isNaN(sd) || isNaN(ed) || ed <= sd) {
            if (daysBadge) daysBadge.textContent = '–';
            if (fill) fill.style.width = '0%';
            return;
        }
        const days = Math.round((ed - sd) / 864e5);
        const midVal = Math.round((b + i) / 2);
        const midDate = new Date((sd.getTime() + ed.getTime()) / 2).toISOString().slice(0, 10);
        const growth = days > 0 ? ((i - b) / days) : 0;
        if (box) box.textContent = fmt(s) + ' → ' + b + unit + ' · ≈ ' + midVal + unit + ' · → ' + fmt(e);
        if (daysNum) daysNum.textContent = days;
        if (daysBadge) daysBadge.textContent = days + ' ' + txtDaysLeft;
        if (growthEl) growthEl.textContent = (growth >= 0 ? '+' : '') + growth.toFixed(1) + ' ' + unit + '/' + dayWord;
        if (bEl) bEl.textContent = b;
        if (mEl) mEl.textContent = '≈ ' + midVal;
        if (mDate) mDate.textContent = fmt(midDate);
        if (eEl) eEl.textContent = i;
        if (sEl) sEl.textContent = fmt(s);
        if (rEl) rEl.textContent = fmt(e);
        if (mLabel) mLabel.textContent = @json(__('Dream pace'));
        if (sent) sent.innerHTML = '';
        if (sent) {
            const parts = [];
            parts.push('<b>' + days + '</b> ' + txtDaysLeft);
            parts.push('：<b>' + b + '</b> → <b>' + midVal + '</b> → <b>' + i + '</b> ' + unitDay);
            parts.push(' · ' + (growth >= 0 ? '+' : '') + growth.toFixed(1) + ' ' + unit + '/' + dayWord);
            sent.innerHTML = parts.join(' ');
        }
        if (fill) {
            const pct = Math.min(100, Math.max(8, (b / Math.max(1, i)) * 100));
            fill.style.width = (100 - pct * 0.3) + '%';
        }
    }
    kindInputs.forEach(el => el.addEventListener('change', tick));
    if (kindSelect) kindSelect.addEventListener('change', tick);
    const habCount = document.querySelector('[data-hab-count]');
    const txtSelected = @json(__(':count selected'));
    function syncHabCount() {
        if (!habCount) return;
        const n = document.querySelectorAll('[data-hab] .hab-on:checked').length;
        habCount.textContent = txtSelected.replace(':count', n);
    }
    document.querySelectorAll('[data-hab]').forEach(card => {
        const box = card.querySelector('.hab-on');
        if (!box) return;
        box.addEventListener('change', () => {
            card.classList.toggle('on', box.checked);
            syncHabCount();
        });
    });
    syncHabCount();
    [startInput, targetInput, baseInput, idealInput].forEach(el => {
        if (!el) return;
        el.addEventListener('input', tick);
        el.addEventListener('change', tick);
    });
    document.addEventListener('change', (ev) => {
        if (ev.target && ev.target.matches('[name="start_date"],[name="target_date"]')) tick();
    });
    tick();
    setTimeout(tick, 400);
})();
</script>
@endsection
