{{-- Scoped styles of the merged «Today» board. Everything lives under #plTodayHost so the two legacy sections keep their own look. --}}
<style>
#plTodayHost{--pt-accent:#6d28d9;--pt-accent-2:#4f46e5;--pt-soft:#f7f5ff;--pt-line:#eee9fa;--pt-ink:#221b45;--pt-sub:#7b749b;--pt-faint:#a9a2c4;margin-bottom:18px;}
#plTodayHost .pl-today-shell{border:1px solid #c7d2fe;border-radius:16px;background:#fff;box-shadow:0 4px 16px -8px rgba(79,70,229,.25);}
#plTodayHost .pl-today-head{display:flex;align-items:center;gap:8px;padding:11px 14px;background:linear-gradient(135deg,#eef2ff 0%,#f5f3ff 100%);border-bottom:1px solid #e0e7ff;border-radius:15px 15px 0 0;}
#plTodayHost .pl-today-head>i{color:#4f46e5;font-size:15px;}
#plTodayHost .pl-today-head-title{font-size:14px;font-weight:800;color:#241d4b;letter-spacing:-.01em;}
#plTodayHost .pl-today-head-sub{font-size:11px;font-weight:700;color:#8b84a8;}
#plTodayHost .pl-today-count{margin-inline-start:auto;min-width:26px;height:24px;display:inline-grid;place-items:center;border-radius:999px;background:#e7edff;color:#4338ca;font-size:11.5px;font-weight:800;padding:0 9px;}
#plTodayHost .pl-today-add{width:32px;height:32px;border-radius:10px;border:1px solid #ddd6fe;background:#fff;color:#6d28d9;display:grid;place-items:center;cursor:pointer;font-size:14px;transition:all .16s ease;}
#plTodayHost .pl-today-add:hover{background:#f5f3ff;border-color:#c4b5fd;transform:translateY(-1px);}
#plTodayHost .pl-today-body{padding:12px 14px 14px;}
#plTodayHost .pl-today{display:flex;flex-direction:column;gap:2px;}

/* now / next strip */
#plTodayHost .pl-today-nownext{display:flex;flex-direction:column;gap:4px;padding:7px 10px;border-radius:10px;background:linear-gradient(135deg,#f5f3ff,#eef2ff);border:1px solid #ede9fe;font-size:11.5px;font-weight:700;color:#4c1d95;margin-bottom:9px;}
#plTodayHost .pl-today-nn-row{display:flex;align-items:center;gap:6px;flex-wrap:wrap;min-width:0;width:100%;}
#plTodayHost .pl-today-nn-row.is-next{border-top:1px dashed #ede9fe;padding-top:5px;margin-top:3px;}
#plTodayHost .pl-today-nn-dot{width:7px;height:7px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 3px #dcfce7;flex:none;}
#plTodayHost .pl-today-nn-label{color:#8b84a8;font-weight:800;}
#plTodayHost .pl-today-nn-title{color:#312e81;font-weight:800;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:46ch;}
#plTodayHost .pl-today-nn-time{color:#6d28d9;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-nn-zone{color:#7c3aed;background:#fff;border:1px solid #ede9fe;border-radius:999px;padding:1px 7px;font-size:9.8px;font-weight:800;}
#plTodayHost .pl-today-nn-actions{display:flex;align-items:center;gap:2px;margin-inline-start:auto;}
#plTodayHost .pl-today-nn-empty{display:flex;align-items:center;gap:6px;flex-wrap:wrap;width:100%;}
#plTodayHost .pl-today-nn-empty button{min-height:26px;border-radius:8px;border:1px solid #ddd6fe;background:#fff;color:#6d28d9;font:inherit;font-size:10.5px;font-weight:800;padding:2px 9px;cursor:pointer;}
#plTodayHost .pl-today-nn-empty button:hover{background:#f5f3ff;}

/* summary */
#plTodayHost .pl-today-summary{display:flex;flex-wrap:wrap;align-items:center;gap:2px 8px;font-size:10.8px;font-weight:700;color:#8b84a8;margin-bottom:9px;}
#plTodayHost .pl-today-summary b{color:#312e81;font-weight:800;}
#plTodayHost .pl-today-dot{color:#d6d0e8;}

/* goal strip */
#plTodayHost .pl-today-goal{margin-bottom:10px;border:1px solid #f0ecfa;background:#fcfbff;border-radius:12px;padding:8px 10px;}
#plTodayHost .pl-today-goal-head{display:flex;align-items:center;gap:7px;flex-wrap:wrap;font-size:11.5px;font-weight:700;color:#4c1d95;}
#plTodayHost .pl-today-goal-ico{font-size:13px;}
#plTodayHost .pl-today-goal-title{font-weight:800;color:#312e81;max-width:36ch;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
#plTodayHost .pl-today-goal-metrics{color:#6d28d9;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-goal-today{color:#7b749b;}
#plTodayHost .pl-today-goal-link{margin-inline-start:auto;color:#6d28d9;font-weight:800;text-decoration:none;background:#f5f3ff;border:1px solid #ede9fe;border-radius:8px;padding:3px 9px;font-size:10.5px;}
#plTodayHost .pl-today-goal-link:hover{background:#ede9fe;}
#plTodayHost .pl-today-rest{margin-bottom:10px;display:inline-flex;align-items:center;gap:6px;background:#fef9c3;border:1px solid #fde68a;color:#8a6d1a;border-radius:999px;padding:3px 11px;font-size:10.8px;font-weight:800;}

/* zone bands */
#plTodayHost .pl-today-group{position:relative;padding-inline-start:14px;margin-top:6px;}
#plTodayHost .pl-today-group::before{content:'';position:absolute;inset-inline-start:3px;top:10px;bottom:10px;width:1px;background:linear-gradient(180deg,#ddd6fe,#f1eef9 70%,transparent);}
#plTodayHost .pl-today-group-head{display:flex;align-items:center;gap:6px;min-height:30px;padding:2px 6px;border-radius:8px;}
#plTodayHost .pl-today-group-head:hover{background:#faf8ff;}
#plTodayHost .pl-today-group-toggle{display:flex;align-items:center;gap:6px;flex:1;min-width:0;min-height:28px;border:0;background:none;padding:0;font:inherit;color:inherit;cursor:pointer;text-align:start;user-select:none;}
#plTodayHost .pl-today-group-toggle:focus-visible{outline:2px solid #7c3aed;outline-offset:2px;border-radius:6px;}
#plTodayHost .pl-today-group-dot{width:7px;height:7px;border-radius:50%;background:#a78bfa;box-shadow:0 0 0 3px #f3e8ff;flex:none;}
#plTodayHost .pl-today-group.is-unzoned .pl-today-group-dot{background:#94a3b8;box-shadow:0 0 0 3px #f1f5f9;}
#plTodayHost .pl-today-group.is-routines .pl-today-group-dot{background:#8b5cf6;box-shadow:0 0 0 3px #ede9fe;}
#plTodayHost .pl-today-group.is-now .pl-today-group-dot{background:#22c55e;box-shadow:0 0 0 3px #dcfce7;}
#plTodayHost .pl-today-group.is-now .pl-today-group-name{color:#047857;}
#plTodayHost .pl-today-zone-now{font-size:9.5px;font-weight:800;color:#047857;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:999px;padding:1px 7px;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-group-name{font-size:11.5px;font-weight:800;color:#4c1d95;}
#plTodayHost .pl-today-group-time{font-size:10px;font-weight:800;color:#8b84a8;background:#f7f5ff;border-radius:999px;padding:1px 7px;}
#plTodayHost .pl-today-group-cap{font-size:9.8px;font-weight:700;color:#a9a2c4;}
#plTodayHost .pl-today-group-count{margin-inline-start:auto;font-size:10px;font-weight:800;color:#8b84a8;background:#f4f2fb;border-radius:999px;padding:1px 7px;}
#plTodayHost .pl-today-group-add{width:24px;height:24px;border-radius:7px;border:1px dashed #ddd6fe;background:#fff;color:#7c3aed;display:grid;place-items:center;font-size:12px;cursor:pointer;flex:none;}
#plTodayHost .pl-today-group-add:hover{background:#f5f3ff;border-style:solid;}
#plTodayHost .pl-today-group-chev{font-size:9px;color:#b8b1d1;transition:transform .18s ease;}
#plTodayHost .pl-today-group.is-collapsed .pl-today-group-chev{transform:rotate(-90deg);}
#plTodayHost .pl-today-group-bar{height:3px;border-radius:2px;background:#f1edfa;margin:2px 6px 4px;overflow:hidden;}
#plTodayHost .pl-today-group-bar i{display:block;height:100%;border-radius:2px;background:linear-gradient(90deg,#a78bfa,#818cf8);}
#plTodayHost .pl-today-group-body{padding:0 2px 2px;}
#plTodayHost .pl-today-group-body[hidden]{display:none;}
#plTodayHost .pl-today-group-empty{padding:6px 8px;color:#b8b1d1;font-size:10.8px;font-weight:700;}
#plTodayHost .pl-today-overlap{display:flex;align-items:center;gap:5px;margin:2px 6px 4px;padding:3px 8px;border-radius:8px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:10px;font-weight:800;}

/* rows */
#plTodayHost .pl-today-row{display:flex;align-items:flex-start;gap:8px;padding:7px 6px;border-radius:9px;min-height:36px;}
#plTodayHost .pl-today-row:hover{background:#fbfaff;}
#plTodayHost .pl-today-group-body>.pl-today-row+.pl-today-row{border-top:1px dashed #f2eefb;}
#plTodayHost .pl-today-rail{flex:none;width:3px;align-self:stretch;border-radius:2px;background:#ddd6fe;margin:2px 0;}
#plTodayHost .pl-today-row.is-task .pl-today-rail{background:#93c5fd;}
#plTodayHost .pl-today-row.is-bundle .pl-today-rail{background:#f0abfc;}
#plTodayHost .pl-today-row.is-workout .pl-today-rail{background:#fda4af;}
#plTodayHost .pl-today-row.is-time .pl-today-rail{background:#fcd34d;}
#plTodayHost .pl-today-row.is-daylog .pl-today-rail{background:#6ee7b7;}
#plTodayHost .pl-today-row.is-routine .pl-today-rail{background:#c4b5fd;}
#plTodayHost .pl-today-state{flex:none;width:20px;height:20px;border-radius:7px;display:grid;place-items:center;color:#a79ccb;font-size:10.5px;margin-top:1px;background:#f8f6ff;}
#plTodayHost .pl-today-row.is-completed .pl-today-state{color:#059669;background:#ecfdf5;}
#plTodayHost .pl-today-row.is-skipped .pl-today-state,#plTodayHost .pl-today-row.is-cancelled .pl-today-state,#plTodayHost .pl-today-row.is-violated .pl-today-state{color:#b91c1c;background:#fef2f2;}
#plTodayHost .pl-today-row.is-in_progress .pl-today-state{color:#4f46e5;background:#eef2ff;}
#plTodayHost .pl-today-main{flex:1;min-width:0;}
#plTodayHost .pl-today-title-line{display:flex;align-items:baseline;gap:6px;flex-wrap:wrap;}
#plTodayHost .pl-today-title{font-size:12.8px;font-weight:800;color:#2b2450;line-height:1.6;overflow-wrap:anywhere;}
#plTodayHost .pl-today-row.is-completed .pl-today-title{color:#8a8f98;text-decoration:line-through;text-decoration-color:#bbf7d0;}
#plTodayHost .pl-today-sub{font-size:10.5px;font-weight:700;color:#a29bbb;}
#plTodayHost .pl-today-open{flex:none;color:#c4b5fd;font-size:11px;text-decoration:none;margin-top:3px;}
#plTodayHost .pl-today-open:hover{color:#6d28d9;}
#plTodayHost .pl-today-chips{display:flex;flex-wrap:wrap;gap:4px;margin-top:3px;}
#plTodayHost .pl-today-chip{display:inline-flex;align-items:center;gap:3px;padding:1px 7px;border-radius:999px;font-size:10px;font-weight:700;line-height:1.7;background:#f4f2fb;color:#6b6390;white-space:nowrap;}
#plTodayHost .pl-today-chip[dir="ltr"]{font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-chip.is-time{background:#eef2ff;color:#4338ca;}
#plTodayHost .pl-today-chip.is-plan{background:#f5f3ff;color:#6d28d9;}
#plTodayHost .pl-today-chip.is-actual{background:#ecfdf5;color:#047857;}
#plTodayHost .pl-today-chip.is-info{background:#f0f9ff;color:#0369a1;}
#plTodayHost .pl-today-chip.is-warn{background:#fffbeb;color:#b45309;}
#plTodayHost .pl-today-chip.is-danger{background:#fef2f2;color:#b91c1c;}
#plTodayHost .pl-today-chip.is-success{background:#f0fdf4;color:#15803d;}
#plTodayHost .pl-today-chip.is-bundle{background:#fdf4ff;color:#a21caf;}
#plTodayHost .pl-today-chip.is-unplanned{background:#f5f3ff;color:#7c3aed;border:1px dashed #ddd6fe;}
#plTodayHost .pl-today-chip.is-streak{background:#fff7ed;color:#c2410c;}
#plTodayHost .pl-today-chip.is-steps{background:#f5f3ff;color:#7c3aed;}
#plTodayHost .pl-today-chip.is-period{background:#f8fafc;color:#475569;}
#plTodayHost .pl-today-chip.is-muted{background:#f8fafc;color:#94a3b8;}
#plTodayHost .pl-today-chip.is-goal-aligned{background:#f0fdf4;color:#15803d;}
#plTodayHost .pl-today-chip.is-goal-neutral{background:#f8fafc;color:#64748b;}
#plTodayHost .pl-today-chip.is-goal-leak{background:#fffbeb;color:#b45309;}

/* gaps */
#plTodayHost .pl-today-gap{display:flex;align-items:center;gap:7px;padding:3px 8px;color:#b8b1d1;font-size:9.8px;font-weight:700;}
#plTodayHost .pl-today-gap-line{flex:1;border-top:1px dashed #eee9fa;}
#plTodayHost .pl-today-gap-time,#plTodayHost .pl-today-gap-min{font-variant-numeric:tabular-nums;}

/* loading / error / empty */
#plTodayHost .pl-today-skel{min-height:120px;display:grid;place-items:center;border:1.5px dashed #e7e1fb;border-radius:12px;color:#a9a2c4;font-size:12px;font-weight:700;}
#plTodayHost .pl-today-error{min-height:100px;display:grid;place-items:center;gap:8px;text-align:center;color:#9b94b8;font-size:12px;font-weight:700;}
#plTodayHost .pl-today-error button{border:1px solid #ddd6fe;background:#f5f3ff;color:#6d28d9;border-radius:9px;padding:6px 14px;font-weight:800;cursor:pointer;font-family:inherit;}
#plTodayHost .pl-today-empty{display:grid;justify-items:center;gap:4px;padding:22px 14px;border:1.5px dashed #e7e1fb;border-radius:12px;color:#a9a2c4;text-align:center;}
#plTodayHost .pl-today-empty i{font-size:22px;color:#c9c2e4;}
#plTodayHost .pl-today-empty p{margin:0;font-size:12px;font-weight:700;}

/* actions, menus and inline forms */
#plTodayHost .pl-today-row{flex-wrap:wrap;}
#plTodayHost .pl-today-actions{display:flex;align-items:center;gap:2px;flex:none;margin-top:1px;}
#plTodayHost .pl-today-act{width:26px;height:26px;border-radius:8px;border:1px solid transparent;background:transparent;color:#a79ccb;display:grid;place-items:center;font-size:11.5px;cursor:pointer;padding:0;font-family:inherit;text-decoration:none;}
#plTodayHost .pl-today-act:hover{background:#f5f3ff;border-color:#ede9fe;color:#6d28d9;}
#plTodayHost .pl-today-act.is-primary{color:#6d28d9;background:#f5f3ff;}
#plTodayHost .pl-today-menu{position:relative;}
#plTodayHost .pl-today-menu>summary{list-style:none;}
#plTodayHost .pl-today-menu>summary::-webkit-details-marker{display:none;}
#plTodayHost .pl-today-menu-list{position:absolute;z-index:25;inset-inline-end:0;top:calc(100% + 4px);min-width:200px;max-width:min(280px,90vw);background:#fff;border:1px solid #e7e1fb;border-radius:11px;box-shadow:0 12px 28px -12px rgba(30,27,58,.35);padding:5px;display:flex;flex-direction:column;gap:2px;}
#plTodayHost .pl-today-menu-list button{display:flex;align-items:center;gap:6px;width:100%;min-height:32px;border:0;background:none;border-radius:7px;padding:5px 8px;font:inherit;font-size:11px;font-weight:700;color:#4b4470;cursor:pointer;text-align:start;}
#plTodayHost .pl-today-menu-list button:hover{background:#faf8ff;color:#4c1d95;}
#plTodayHost .pl-today-menu-list button.danger:hover{background:#fef2f2;color:#b91c1c;}
#plTodayHost .pl-today-menu-list button.is-on{background:#f5f3ff;color:#4c1d95;}
#plTodayHost .pl-today-menu-list button small{margin-inline-start:auto;color:#a9a2c4;font-size:9.5px;}
#plTodayHost .pl-today-menu-cap{font-size:9px;font-weight:800;letter-spacing:.04em;text-transform:uppercase;color:#b8b1d1;padding:5px 8px 2px;}
#plTodayHost .pl-today-forms{flex-basis:100%;width:100%;}
#plTodayHost .pl-today-form{margin:5px 0 3px;padding:8px;border:1px solid #f0ecfa;border-radius:10px;background:#fcfbff;}
#plTodayHost .pl-today-form[hidden]{display:none;}
#plTodayHost .pl-today-form-grid{display:flex;flex-wrap:wrap;gap:7px;}
#plTodayHost .pl-today-form label{display:flex;flex-direction:column;gap:3px;font-size:9.8px;font-weight:800;color:#8b84a8;}
#plTodayHost .pl-today-form input,#plTodayHost .pl-today-form select,#plTodayHost .pl-today-form textarea{min-height:30px;border:1px solid #e7e1fb;border-radius:7px;padding:4px 8px;font:inherit;font-size:11.5px;font-weight:600;color:#312e81;background:#fff;max-width:100%;}
#plTodayHost .pl-today-form input[type="number"]{width:84px;}
#plTodayHost .pl-today-form-foot{display:flex;justify-content:flex-end;gap:6px;margin-top:6px;}
#plTodayHost .pl-today-form-foot button{min-height:30px;border-radius:8px;padding:4px 12px;font:inherit;font-size:11px;font-weight:800;cursor:pointer;border:1px solid #e7e1fb;background:#fff;color:#6b6390;}
#plTodayHost .pl-today-form-foot button[type="submit"]{background:#6d28d9;border-color:#6d28d9;color:#fff;}
#plTodayHost .pl-today-form-hint{margin:4px 0 0;font-size:9.8px;color:#a9a2c4;font-weight:700;}
#plTodayHost .pl-today-bundle-members{display:flex;flex-direction:column;gap:4px;margin-bottom:6px;}
#plTodayHost .pl-today-bundle-member{display:flex;align-items:center;gap:8px;font-size:11px;font-weight:700;color:#4b4470;}
#plTodayHost .pl-today-bundle-member span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
#plTodayHost .pl-today-bundle-member select{min-height:28px;border:1px solid #e7e1fb;border-radius:7px;font:inherit;font-size:10.5px;font-weight:700;color:#4b4470;background:#fff;padding:2px 6px;}

/* toast + entry edit */
#plTodayHost .pl-today-toast{position:fixed;bottom:18px;inset-inline:12px;z-index:1300;display:flex;justify-content:center;pointer-events:none;}
#plTodayHost .pl-today-toast[hidden]{display:none;}
#plTodayHost .pl-today-toast-in{pointer-events:auto;display:flex;align-items:center;gap:9px;background:#0f172a;color:#fff;border-radius:12px;padding:9px 13px;font-size:11.5px;font-weight:700;box-shadow:0 10px 28px rgba(2,6,23,.35);max-width:min(560px,94vw);}
#plTodayHost .pl-today-toast-in button{border:1px solid rgba(255,255,255,.4);background:none;color:#fff;border-radius:7px;min-height:28px;padding:0 10px;font:inherit;font-weight:800;cursor:pointer;}
#plTodayHost .pl-today-toast-in button[hidden]{display:none;}
#plTodayHost .pl-today-entry-edit{position:fixed;bottom:64px;inset-inline:12px;z-index:1300;display:flex;justify-content:center;pointer-events:none;}
#plTodayHost .pl-today-entry-edit[hidden]{display:none;}
#plTodayHost .pl-today-entry-edit form{pointer-events:auto;background:#fff;border:1px solid #e7e1fb;border-radius:14px;padding:12px;box-shadow:0 18px 40px -18px rgba(30,27,58,.4);display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap;}
#plTodayHost .pl-today-entry-edit label{display:flex;flex-direction:column;gap:3px;font-size:9.8px;font-weight:800;color:#8b84a8;}
#plTodayHost .pl-today-entry-edit input{min-height:30px;border:1px solid #e7e1fb;border-radius:7px;padding:4px 8px;font:inherit;font-size:11.5px;font-weight:600;color:#312e81;width:90px;}
#plTodayHost .pl-today-entry-foot{display:flex;gap:6px;}
#plTodayHost .pl-today-entry-foot button{min-height:30px;border-radius:8px;padding:4px 12px;font:inherit;font-size:11px;font-weight:800;cursor:pointer;border:1px solid #e7e1fb;background:#fff;color:#6b6390;}
#plTodayHost .pl-today-entry-foot button[type="submit"]{background:#6d28d9;border-color:#6d28d9;color:#fff;}

/* drag & drop, empty shortcuts, flash */
#plTodayHost .pl-today-row[draggable="true"]{cursor:grab;}
#plTodayHost .pl-today-row[draggable="true"]:active{cursor:grabbing;}
#plTodayHost .pl-today-row.is-dragging{opacity:.45;}
#plTodayHost .pl-today-group.is-drop{background:#faf8ff;border-radius:12px;box-shadow:inset 0 0 0 1px #ddd6fe;}
#plTodayHost .pl-today-row.is-flash{animation:pltFlash 1.6s ease;}
@keyframes pltFlash{0%,100%{background:transparent;}20%{background:#ede9fe;}}
#plTodayHost .pl-today-empty-acts{display:flex;gap:6px;flex-wrap:wrap;justify-content:center;margin-top:4px;}
#plTodayHost .pl-today-empty-acts button{min-height:30px;border-radius:9px;border:1px solid #ddd6fe;background:#fff;color:#6d28d9;font:inherit;font-size:11px;font-weight:800;padding:3px 11px;cursor:pointer;}
#plTodayHost .pl-today-empty-acts button:hover{background:#f5f3ff;}

/* shared bundle picker (included by the Today section) */
#plTodayHost .pw-modal-backdrop{position:fixed;inset:0;z-index:1250;background:rgba(15,23,42,.45);backdrop-filter:blur(4px);display:flex;align-items:center;justify-content:center;padding:16px;}
#plTodayHost .pw-modal-backdrop[hidden]{display:none;}
#plTodayHost .pw-modal{background:#fff;border-radius:16px;max-height:90vh;overflow:auto;width:100%;box-shadow:0 20px 60px -20px rgba(15,23,42,.5);}
#plTodayHost .pw-modal-head{display:flex;align-items:center;gap:8px;padding:12px 14px;border-bottom:1px solid #eef0f6;font-weight:800;color:#1e293b;}
#plTodayHost .pw-modal-head button{margin-inline-start:auto;border:0;background:none;font-size:14px;cursor:pointer;color:#64748b;}
#plTodayHost .pw-modal-body{padding:14px;display:grid;gap:10px;}
#plTodayHost .pw-field{display:grid;gap:4px;}
#plTodayHost .cu-label{font-size:10.5px;font-weight:800;color:#64748b;}
#plTodayHost .cu-input{min-height:36px;border:1.5px solid #e2e8f0;border-radius:9px;padding:6px 9px;font:inherit;font-size:12px;font-weight:600;color:#1e293b;background:#fff;width:100%;}
#plTodayHost .cu-hint{font-size:10.8px;color:#94a3b8;font-weight:700;margin:0;}
#plTodayHost .pw-row{display:flex;gap:8px;flex-wrap:wrap;}
#plTodayHost .pw-row .pw-field{flex:1;min-width:120px;}
#plTodayHost .pw-search-results{display:flex;flex-direction:column;gap:3px;max-height:220px;overflow:auto;}
#plTodayHost .pw-search-item{display:flex;align-items:center;gap:8px;min-height:36px;border:1px solid #eef0f6;border-radius:8px;background:#fff;padding:5px 9px;font:inherit;font-size:11.5px;font-weight:700;color:#334155;cursor:pointer;text-align:start;}
#plTodayHost .pw-search-item.is-checked{border-color:#a7f3d0;background:#ecfdf5;}
#plTodayHost .pw-search-item .p{margin-inline-start:auto;font-size:10px;color:#94a3b8;}
#plTodayHost .pw-sec{display:flex;align-items:center;gap:5px;font-size:11px;font-weight:800;color:#475569;}
#plTodayHost .pw-sec .n{color:#0d9488;}
#plTodayHost .pw-chip{display:inline-flex;align-items:center;border-radius:999px;padding:2px 8px;font-size:10px;font-weight:800;background:#f1f5f9;color:#475569;}
#plTodayHost .pw-chip.project{background:#ecfdf5;color:#047857;}
#plTodayHost .pw-add-btn{min-height:44px;border:1.5px solid #e2e8f0;border-radius:9px;background:#fff;font:inherit;font-weight:800;font-size:12px;color:#475569;cursor:pointer;}
#plTodayHost .pw-form-error{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:9px;padding:8px 10px;font-size:11px;font-weight:700;display:flex;align-items:center;gap:6px;}
#plTodayHost .pw-form-error[hidden]{display:none;}
#plTodayHost .pw-form-error button{margin-inline-start:auto;border:1px solid #fecaca;background:#fff;border-radius:7px;min-height:26px;padding:0 8px;font:inherit;font-size:10px;font-weight:800;color:#b91c1c;cursor:pointer;}
#plTodayHost .pw-skel{padding:18px;text-align:center;color:#94a3b8;font-size:11.5px;font-weight:700;}

/* decision queue strip */
#plTodayHost .pl-today-queue{display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding:6px 10px;border-radius:10px;background:linear-gradient(135deg,#fff7ed,#fef2f2);border:1px solid #fed7aa;color:#9a3412;font-size:11px;font-weight:700;margin-bottom:9px;}
#plTodayHost .pl-today-queue>i{color:#ea580c;}
#plTodayHost .pl-today-queue-title{font-weight:800;}
#plTodayHost .pl-today-queue-chip{background:#fff;border:1px solid #fed7aa;border-radius:999px;padding:1px 8px;font-size:9.8px;font-weight:800;}
#plTodayHost .pl-today-queue button{margin-inline-start:auto;min-height:26px;border-radius:8px;border:1px solid #fdba74;background:#fff;color:#c2410c;font:inherit;font-size:10.5px;font-weight:800;padding:2px 10px;cursor:pointer;}
#plTodayHost .pl-today-queue button:hover{background:#ffedd5;}

/* day review */
#plTodayHost .pl-today-review{position:fixed;inset:0;z-index:1260;}
#plTodayHost .pl-today-review[hidden]{display:none;}
#plTodayHost .pl-today-review-backdrop{position:absolute;inset:0;background:rgba(15,23,42,.45);backdrop-filter:blur(4px);display:flex;align-items:center;justify-content:center;padding:16px;}
#plTodayHost .pl-today-review-sheet{width:min(720px,100%);max-height:90vh;display:flex;flex-direction:column;background:#fff;border-radius:16px;box-shadow:0 24px 70px -24px rgba(15,23,42,.55);overflow:hidden;}
#plTodayHost .pl-today-review-head{display:flex;align-items:center;gap:8px;padding:12px 14px;border-bottom:1px solid #f1eef9;background:linear-gradient(135deg,#f5f3ff,#eef2ff);}
#plTodayHost .pl-today-review-head h2{margin:0;font-size:14px;font-weight:800;color:#312e81;}
#plTodayHost .pl-today-review-head>i{color:#6d28d9;}
#plTodayHost .pl-today-review-date{margin-inline-start:auto;font-size:10.5px;font-weight:800;color:#8b84a8;background:#fff;border:1px solid #ede9fe;border-radius:999px;padding:2px 9px;}
#plTodayHost .pl-today-review-close{border:0;background:none;color:#8b84a8;font-size:13px;cursor:pointer;}
#plTodayHost .pl-today-review form{display:flex;flex-direction:column;min-height:0;flex:1;}
#plTodayHost .pl-today-review-scroll{overflow:auto;padding:12px 14px;display:flex;flex-direction:column;gap:12px;}
#plTodayHost .pl-today-review-sec{border:1px solid #f1eef9;border-radius:12px;padding:9px 10px;background:#fcfbff;}
#plTodayHost .pl-today-review-sec h3{display:flex;align-items:center;gap:6px;margin:0 0 6px;font-size:11.5px;font-weight:800;color:#4c1d95;}
#plTodayHost .pl-today-review-sec h3 .n{margin-inline-start:auto;background:#ede9fe;color:#5b21b6;border-radius:999px;padding:1px 8px;font-size:9.8px;}
#plTodayHost .pl-today-review-row{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:6px 2px;border-top:1px dashed #f1eef9;}
#plTodayHost .pl-today-review-row:first-of-type{border-top:0;}
#plTodayHost .pl-today-review-main{flex:1;min-width:150px;}
#plTodayHost .pl-today-review-title{margin:0;font-size:12px;font-weight:800;color:#2b2450;}
#plTodayHost .pl-today-review-sub{font-size:10px;font-weight:700;color:#a29bbb;}
#plTodayHost .pl-today-review-action,#plTodayHost .pl-today-review-date{min-height:30px;border:1px solid #e7e1fb;border-radius:8px;padding:3px 7px;font:inherit;font-size:10.8px;font-weight:700;color:#4b4470;background:#fff;}
#plTodayHost .pl-today-review-date{max-width:150px;}
#plTodayHost .pl-today-review-grid{display:flex;gap:8px;flex-wrap:wrap;}
#plTodayHost .pl-today-review-block{display:flex;flex-direction:column;gap:3px;margin-top:6px;font-size:10px;font-weight:800;color:#8b84a8;}
#plTodayHost .pl-today-review-block textarea,#plTodayHost .pl-today-review-grid input{min-height:32px;border:1px solid #e7e1fb;border-radius:8px;padding:5px 8px;font:inherit;font-size:11.5px;font-weight:600;color:#312e81;background:#fff;}
#plTodayHost .pl-today-review-block textarea{width:100%;resize:vertical;}
#plTodayHost .pl-today-review-gap{display:flex;align-items:center;gap:8px;font-size:10.8px;font-weight:700;color:#7b749b;padding:3px 0;}
#plTodayHost .pl-today-review-gap button{margin-inline-start:auto;min-height:26px;border-radius:7px;border:1px solid #ddd6fe;background:#fff;color:#6d28d9;font:inherit;font-size:10px;font-weight:800;padding:2px 8px;cursor:pointer;}
#plTodayHost .pl-today-review-summary{margin:0;font-size:11px;font-weight:700;color:#6b6390;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-review-tomorrow{margin:4px 0 0;font-size:10.8px;color:#8b84a8;font-weight:700;}
#plTodayHost .pl-today-review-empty{display:flex;align-items:center;gap:6px;margin:0;padding:6px 2px;font-size:11px;font-weight:700;color:#94a3b8;}
#plTodayHost .pl-today-review-foot{display:flex;justify-content:flex-end;gap:8px;padding:10px 14px;border-top:1px solid #f1eef9;background:#fff;}
#plTodayHost .pl-today-review-foot button{min-height:34px;border-radius:9px;padding:5px 16px;font:inherit;font-size:11.5px;font-weight:800;cursor:pointer;border:1px solid #e7e1fb;background:#fff;color:#6b6390;}
#plTodayHost .pl-today-review-foot .pl-today-review-save{background:#6d28d9;border-color:#6d28d9;color:#fff;}
#plTodayHost .pl-today-review-loading{display:grid;place-items:center;min-height:160px;color:#a9a2c4;font-size:12px;font-weight:700;}

/* evening close bar */
#plTodayHost .pl-today-closebar{position:fixed;bottom:18px;inset-inline-end:calc(274px + 24px);inset-inline-start:auto;z-index:1200;display:flex;align-items:center;gap:9px;background:linear-gradient(135deg,#312e81,#6d28d9);color:#fff;border-radius:13px;padding:9px 12px;font-size:11.5px;font-weight:700;box-shadow:0 14px 34px -14px rgba(49,46,129,.7);}
#plTodayHost .pl-today-closebar[hidden]{display:none;}
#plTodayHost .pl-today-closebar button{min-height:28px;border-radius:8px;border:1px solid rgba(255,255,255,.4);background:none;color:#fff;font:inherit;font-size:10.8px;font-weight:800;padding:0 10px;cursor:pointer;}
#plTodayHost .pl-today-closebar button:first-of-type{background:#fff;color:#4c1d95;border-color:#fff;}

/* day progress bar */
#plTodayHost .pl-today-progress{position:relative;height:18px;border-radius:999px;background:#f1edfa;margin:0 0 10px;overflow:hidden;}
#plTodayHost .pl-today-progress i{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#a78bfa,#6366f1);transition:width .3s ease;}
#plTodayHost .pl-today-progress span{position:absolute;inset-inline-end:8px;top:0;bottom:0;display:flex;align-items:center;font-size:9.6px;font-weight:800;color:#4c1d95;font-variant-numeric:tabular-nums;}

/* execution box */
#plTodayHost .pl-today-row.is-bundle{background:#fdfbff;border:1px solid #f3e8ff;border-radius:12px;padding:8px;margin:3px 0;}
#plTodayHost .pl-today-box{margin-top:5px;border:1px solid #ede9fe;background:#fff;border-radius:10px;padding:6px 8px;}
#plTodayHost .pl-today-box-top{display:flex;align-items:center;gap:6px;font-size:9.8px;font-weight:800;color:#7c3aed;}
#plTodayHost .pl-today-box-count{margin-inline-start:auto;color:#6d28d9;background:#f5f3ff;border-radius:999px;padding:0 7px;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-box-bar{height:4px;border-radius:999px;background:#f1edfa;margin:4px 0 5px;overflow:hidden;}
#plTodayHost .pl-today-box-bar i{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#c084fc,#818cf8);}
#plTodayHost .pl-today-box-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:1px;}
#plTodayHost .pl-today-box-list li{display:flex;align-items:flex-start;gap:5px;font-size:10.6px;font-weight:700;color:#4b4470;line-height:1.6;}
#plTodayHost .pl-today-box-list li i{font-size:9px;color:#c4b5fd;margin-top:3px;flex:none;}
#plTodayHost .pl-today-box-list li.is-done{color:#94a3b8;}
#plTodayHost .pl-today-box-list li.is-done i{color:#10b981;}
#plTodayHost .pl-today-box-list li.is-done span{text-decoration:line-through;text-decoration-color:#d1fae5;}
#plTodayHost .pl-today-box-more{color:#a29bbb;font-weight:800;}

/* box editor */
#plTodayHost .pl-today-box-edit{display:flex;flex-direction:column;gap:1px;max-height:190px;overflow:auto;margin-top:4px;}
#plTodayHost .pl-today-box-edit-row{display:flex;align-items:center;gap:7px;font-size:11px;font-weight:700;color:#4b4470;padding:4px 3px;border-radius:6px;cursor:pointer;}
#plTodayHost .pl-today-box-edit-row:hover{background:#f7f5ff;}
#plTodayHost .pl-today-box-edit-row input{width:15px;height:15px;accent-color:#6d28d9;flex:none;}
#plTodayHost .pl-today-box-add{margin-top:7px;border-top:1px dashed #ede9fe;padding-top:6px;}
#plTodayHost .pl-today-box-add-title{display:block;font-size:9.8px;font-weight:800;color:#8b84a8;margin-bottom:3px;}
#plTodayHost .pl-today-form-wide{flex-basis:100%;}
#plTodayHost .pl-today-form textarea{min-height:54px;resize:vertical;width:100%;}
#plTodayHost .pl-today-group-add{width:auto;height:24px;display:inline-flex;align-items:center;justify-content:center;padding:0 8px;gap:4px;}
#plTodayAdd .pl-qa-select{min-height:40px;font-weight:700;color:#312e81;}
#plTodayHost .pl-today-group-add-label{font-size:10px;font-weight:800;}
#plTodayHost .pl-today-group-count{white-space:nowrap;}

/* accessibility */
#plTodayHost button:focus-visible,#plTodayHost a:focus-visible,#plTodayHost select:focus-visible,#plTodayHost input:focus-visible,#plTodayHost textarea:focus-visible,#plTodayHost summary:focus-visible{outline:2px solid #7c3aed;outline-offset:2px;}
@media (prefers-reduced-motion: reduce){#plTodayHost *{animation:none!important;transition:none!important;}}
@media (pointer: coarse){
  #plTodayHost .pl-today-act{width:32px;height:34px;font-size:12.5px;}
  #plTodayHost .pl-today-actions{gap:4px;}
}

@media (max-width:640px){
  #plTodayHost .pl-today-body{padding:10px 10px 12px;}
  #plTodayHost .pl-today-group{padding-inline-start:10px;}
  #plTodayHost .pl-today-chip{font-size:9.5px;}
  #plTodayHost .pl-today-head-sub{display:none;}
  #plTodayHost .pl-today-nn-title{max-width:24ch;}
  #plTodayHost .pl-today-closebar{inset-inline:12px;bottom:12px;}
  #plTodayHost .pl-today-group-add-label{display:none;}
}
</style>
