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

/* zone bands — one minimal band per time zone, with a clear clock range */
#plTodayHost .pl-today-group{position:relative;margin-top:8px;padding:0;}
#plTodayHost .pl-today-group.is-zone{margin-top:20px;border:1px solid color-mix(in srgb,var(--zone-c,#a78bfa) 16%,#f4f1fb);border-radius:14px;background:#fff;overflow:visible;box-shadow:0 1px 2px rgba(24,20,50,.03);}
#plTodayHost .pl-today-group.is-zone > .pl-today-group-head{border-radius:12px 12px 0 0;}
#plTodayHost .pl-today-group.is-zone > .pl-today-group-body:last-child{border-radius:0 0 12px 12px;}
#plTodayHost .pl-today-group.is-zone:first-child{margin-top:6px;}
#plTodayHost .pl-today-group.is-zone::before{content:'';position:absolute;inset-inline-start:0;top:0;bottom:0;width:3px;background:var(--zone-c,#a78bfa);opacity:.55;}
#plTodayHost .pl-today-group.is-zone.is-now{border-color:#d1fae5;box-shadow:0 6px 16px -16px rgba(4,120,87,.55);}
#plTodayHost .pl-today-group.is-unzoned,#plTodayHost .pl-today-group.is-routines{border-top:1px dashed #f0ecfa;padding-top:4px;}
#plTodayHost .pl-today-group-head{display:flex;align-items:center;gap:8px;min-height:32px;padding:5px 8px;border-radius:12px;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head{padding:8px 10px 6px 12px;background:var(--zone-soft,#faf8ff);border-bottom:1px solid #f7f4fd;}
#plTodayHost .pl-today-group-toggle{display:flex;align-items:center;gap:8px;flex:1;min-width:0;min-height:26px;border:0;background:none;padding:0;font:inherit;color:inherit;cursor:pointer;text-align:start;user-select:none;}
#plTodayHost .pl-today-group-toggle:focus-visible{outline:2px solid #7c3aed;outline-offset:2px;border-radius:6px;}
#plTodayHost .pl-today-group-dot{width:7px;height:7px;border-radius:50%;background:var(--zone-c,#a78bfa);flex:none;}
#plTodayHost .pl-today-group.is-unzoned .pl-today-group-dot{background:#cbd5e1;}
#plTodayHost .pl-today-group.is-routines .pl-today-group-dot{background:#a78bfa;}
#plTodayHost .pl-today-group.is-now .pl-today-group-dot{background:#22c55e;box-shadow:0 0 0 3px #dcfce7;}
#plTodayHost .pl-today-group.is-now .pl-today-group-name{color:#047857;}
#plTodayHost .pl-today-zone-now{font-size:9.2px;font-weight:800;color:#047857;background:#ecfdf5;border:1px solid #bbf7d0;border-radius:999px;padding:0 6px;line-height:1.8;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-group-names{display:flex;align-items:center;gap:6px;flex-wrap:wrap;min-width:0;}
#plTodayHost .pl-today-group-name{font-size:12.4px;font-weight:800;color:#2b2450;letter-spacing:-.01em;}
#plTodayHost .pl-today-group-count{font-size:9.4px;font-weight:700;color:#a9a2c4;white-space:nowrap;}
#plTodayHost .pl-today-group-time{display:inline-flex;align-items:center;gap:1px;font-size:10.6px;font-weight:800;color:var(--zone-c,#6d28d9);background:#fff;border:1px solid var(--zone-line,#ece7fb);border-radius:999px;padding:0 8px;line-height:1.85;font-variant-numeric:tabular-nums;letter-spacing:.01em;}
#plTodayHost .pl-today-group-time i{font-size:12px;line-height:1;opacity:.7;}
#plTodayHost .pl-today-group-chev{margin-inline-start:auto;font-size:9px;color:#c3bdd8;transition:transform .18s ease;flex:none;}
#plTodayHost .pl-today-group.is-collapsed .pl-today-group-chev{transform:rotate(-90deg);}
#plTodayHost .pl-today-group-add{width:24px;height:24px;border-radius:7px;border:1px solid var(--zone-line,#ece7fb);background:#fff;color:var(--zone-c,#7c3aed);display:inline-flex;align-items:center;justify-content:center;padding:0;font-size:11px;cursor:pointer;flex:none;}
#plTodayHost .pl-today-group-add:hover{background:var(--zone-soft,#f5f3ff);}
#plTodayHost .pl-today-zone-span{display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding:5px 12px 0;font-size:9.4px;font-weight:700;color:#a9a2c4;}
#plTodayHost .pl-today-zone-span-time{color:var(--zone-c,#6d28d9);font-weight:800;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-zone-span-dur{color:#b8b1d1;}
#plTodayHost .pl-today-zone-span-cap{font-variant-numeric:tabular-nums;color:#8b84a8;font-weight:800;}
#plTodayHost .pl-today-zone-span-pct{font-variant-numeric:tabular-nums;color:var(--zone-c,#6d28d9);font-weight:800;}
#plTodayHost .pl-today-zone-span-left{margin-inline-start:auto;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-group.is-full .pl-today-zone-span-left{color:#047857;}
#plTodayHost .pl-today-group-meter{padding:5px 12px 0;}
#plTodayHost .pl-today-group-bar{position:relative;height:4px;border-radius:999px;background:#f3f0fa;overflow:hidden;}
#plTodayHost .pl-today-group-bar i,#plTodayHost .pl-today-group-bar b{position:absolute;inset-inline-start:0;top:0;bottom:0;border-radius:999px;transition:width .3s ease;}
#plTodayHost .pl-today-group-bar i{background:var(--zone-c,#a78bfa);opacity:.25;}
#plTodayHost .pl-today-group-bar b{background:var(--zone-c,#818cf8);opacity:.85;}
#plTodayHost .pl-today-group-body{padding:3px 2px 2px;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-body{padding:3px 8px 2px 10px;}
#plTodayHost .pl-today-group-body[hidden]{display:none;}
#plTodayHost .pl-today-group-empty{padding:6px 8px;color:#b8b1d1;font-size:10.8px;font-weight:700;}
#plTodayHost .pl-today-zone-end{display:flex;align-items:center;gap:6px;padding:2px 12px 7px;}
#plTodayHost .pl-today-zone-end-line{flex:1;border-top:1px dashed #f0ecfa;}
#plTodayHost .pl-today-zone-end-label{font-size:9.4px;font-weight:800;color:#a9a2c4;font-variant-numeric:tabular-nums;background:#fff;border:1px solid #f2eefb;border-radius:999px;padding:0 8px;line-height:1.9;}

/* zone identity — the clock is the anchor of every section */
#plTodayHost .pl-today-group.is-zone{border-top:2px solid color-mix(in srgb,var(--zone-c,#a78bfa) 30%,#fff);}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head{flex-wrap:wrap;}
#plTodayHost .pl-today-group.is-zone.is-empty .pl-today-zone-clock{opacity:.72;}
#plTodayHost .pl-today-group.is-now .pl-today-group-head{background:linear-gradient(135deg,#ecfdf5,#f7fffb);}
#plTodayHost .pl-today-group.is-now .pl-today-zone-clock{border-color:#bbf7d0;background:#f0fdf4;}
#plTodayHost .pl-today-group.is-now .pl-today-zone-clock b{color:#047857;}
#plTodayHost .pl-today-zone-clock{display:inline-flex;flex-direction:column;align-items:center;justify-content:center;min-width:46px;padding:3px 6px;border-radius:9px;background:#fff;border:1px solid var(--zone-line,#ece7fb);line-height:1.15;flex:none;}
#plTodayHost .pl-today-zone-clock b{font-size:13px;font-weight:900;color:var(--zone-c,#6d28d9);font-variant-numeric:tabular-nums;letter-spacing:-.01em;}
#plTodayHost .pl-today-zone-clock i{font-size:10px;line-height:1;color:var(--zone-line,#c4b5fd);}
#plTodayHost .pl-today-zone-clock span{font-size:9.4px;font-weight:800;color:#a9a2c4;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-group-hint{flex-basis:100%;font-size:9.6px;font-weight:700;color:#b0a9c9;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-names{flex:1;}

/* colour legend of the day timeline */
#plTodayHost .pl-today-legend{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin:0 0 9px;font-size:9.6px;font-weight:700;color:#8b84a8;}
#plTodayHost .pl-today-legend-item{display:inline-flex;align-items:center;gap:4px;}
#plTodayHost .pl-today-legend-item i{width:7px;height:7px;border-radius:50%;background:#cbd5e1;flex:none;}
#plTodayHost .pl-today-legend-item.is-task i{background:#93c5fd;}
#plTodayHost .pl-today-legend-item.is-bundle i{background:#f0abfc;}
#plTodayHost .pl-today-legend-item.is-workout i{background:#fb7185;}
#plTodayHost .pl-today-legend-item.is-routine i{background:#a78bfa;}
#plTodayHost .pl-today-legend-time{margin-inline-start:auto;color:#b0a9c9;}
@media (max-width:640px){#plTodayHost .pl-today-legend-time{display:none;}}

/* real clock rail — the zone body becomes a time line: one continuous rail
   in the inline-start gutter, a node per row and the clock of each row. */
#plTodayHost .pl-today-group.is-zone .pl-today-group-body.has-clock{position:relative;padding:6px 8px 8px;padding-inline-start:56px;}
#plTodayHost .pl-today-group-body.has-clock::before{content:'';position:absolute;inset-inline-start:45px;top:8px;bottom:8px;width:2px;border-radius:2px;background:color-mix(in srgb,var(--zone-c,#a78bfa) 28%,#fff);}
#plTodayHost .pl-today-tl-cap{position:absolute;inset-inline-start:0;width:40px;text-align:end;font-size:9.4px;font-weight:800;color:var(--zone-c,#8b84a8);font-variant-numeric:tabular-nums;letter-spacing:.01em;opacity:.85;}
#plTodayHost .pl-today-tl-cap.is-start{top:2px;}
#plTodayHost .pl-today-tl-cap.is-end{bottom:2px;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row{position:relative;padding:6px 4px;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row+.pl-today-row{border-top:0;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row:hover{background:#fbfaff;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row::after{content:'';position:absolute;inset-inline-start:-14px;top:14px;width:8px;height:8px;border-radius:50%;background:var(--tl-dot,#c4b5fd);box-shadow:0 0 0 3px #fff;z-index:1;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row[data-time]:not([data-time=""])::before{content:attr(data-time);position:absolute;inset-inline-start:-52px;top:10px;width:36px;text-align:end;font-size:10px;font-weight:800;color:#8b84a8;font-variant-numeric:tabular-nums;letter-spacing:.01em;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row.is-completed::after{background:#34d399;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row.is-skipped::after,#plTodayHost .pl-today-group-body.has-clock>.pl-today-row.is-cancelled::after,#plTodayHost .pl-today-group-body.has-clock>.pl-today-row.is-violated::after{background:#fca5a5;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row.is-in_progress::after{background:#6366f1;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row.is-routine::after{border-radius:3px;background:#a78bfa;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row.is-workout::after{background:#fb7185;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row.is-time::after{background:#fbbf24;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row.is-daylog::after{background:#34d399;}
#plTodayHost .pl-today-group-body.has-clock .pl-today-rail{display:none;}
#plTodayHost .pl-today-group.is-zone .pl-today-gap{padding-inline-start:2px;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-gap{position:relative;padding-inline-start:4px;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-gap::after{content:'';position:absolute;inset-inline-start:-11px;top:50%;width:3px;height:3px;border-radius:50%;background:#ddd6fe;transform:translateY(-50%);}

/* routines keep a clear, calm identity inside the day timeline */
#plTodayHost .pl-today-kind-badge{display:inline-flex;align-items:center;gap:3px;font-size:9.2px;font-weight:800;border-radius:999px;padding:0 7px;line-height:1.75;}
#plTodayHost .pl-today-kind-badge.is-routine{background:#f6f2ff;color:#7c3aed;border:1px dashed #ddd6fe;}
#plTodayHost .pl-today-row.is-routine{background:linear-gradient(90deg,#fbf9ff,#fff 60%);}
#plTodayHost .pl-today-row.is-routine .pl-today-state{background:#f4efff;color:#8b5cf6;}
#plTodayHost .pl-today-row.is-routine .pl-today-title{color:#4c3575;}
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
#plTodayHost .pl-today-gap-free{color:#c9c2e4;}
#plTodayHost .pl-today-gap-btn{margin-inline-start:2px;min-height:22px;border-radius:999px;border:1px dashed #ddd6fe;background:#fff;color:#6d28d9;font:inherit;font-size:9.4px;font-weight:800;padding:0 8px;cursor:pointer;}
#plTodayHost .pl-today-gap-btn:hover{background:#f5f3ff;border-style:solid;}

/* loading / error / empty */
#plTodayHost .pl-today-skel{min-height:120px;display:grid;place-items:center;border:1.5px dashed #e7e1fb;border-radius:12px;color:#a9a2c4;font-size:12px;font-weight:700;}
#plTodayHost .pl-today-error{min-height:100px;display:grid;place-items:center;gap:8px;text-align:center;color:#9b94b8;font-size:12px;font-weight:700;}
#plTodayHost .pl-today-error button{border:1px solid #ddd6fe;background:#f5f3ff;color:#6d28d9;border-radius:9px;padding:6px 14px;font-weight:800;cursor:pointer;font-family:inherit;}
#plTodayHost .pl-today-empty{display:grid;justify-items:center;gap:4px;padding:22px 14px;border:1.5px dashed #e7e1fb;border-radius:12px;color:#a9a2c4;text-align:center;}
#plTodayHost .pl-today-empty i{font-size:22px;color:#c9c2e4;}
#plTodayHost .pl-today-empty p{margin:0;font-size:12px;font-weight:700;}

/* actions, menus and inline forms */
#plTodayHost .pl-today-row{flex-wrap:wrap;}
#plTodayHost .pl-today-actions{display:flex;align-items:center;gap:4px;flex:none;margin-top:1px;}
#plTodayHost .pl-today-act{min-width:27px;height:28px;border-radius:8px;border:1px solid transparent;background:transparent;color:#a79ccb;display:inline-flex;align-items:center;justify-content:center;font-size:11.5px;cursor:pointer;padding:0 4px;font-family:inherit;text-decoration:none;}
#plTodayHost .pl-today-act:hover{background:#f5f3ff;border-color:#ede9fe;color:#6d28d9;}
#plTodayHost .pl-today-act.is-primary{color:#6d28d9;background:#f5f3ff;}
#plTodayHost .pl-today-act-label{font-size:10.6px;font-weight:800;white-space:nowrap;}
#plTodayHost .pl-today-act.is-done{gap:4px;padding:0 9px;background:#ecfdf5;border-color:#bbf7d0;color:#047857;}
#plTodayHost .pl-today-act.is-done:hover{background:#d1fae5;border-color:#6ee7b7;color:#065f46;}
#plTodayHost .pl-today-act.is-done i{font-size:12.5px;}
#plTodayHost .pl-today-act.is-menu{gap:4px;padding:0 8px;border-color:#efeafd;background:#fbfaff;color:#7b749b;}
#plTodayHost .pl-today-act.is-menu:hover{color:#4c1d95;}
#plTodayHost .pl-today-row.is-completed{background:linear-gradient(90deg,#f4fdf8,#ffffff 72%);}
#plTodayHost .pl-today-row.is-completed .pl-today-rail{background:#34d399;}
#plTodayHost .pl-today-row.is-completed .pl-today-state{color:#047857;background:#d1fae5;}
#plTodayHost .pl-today-done-badge{display:inline-flex;align-items:center;gap:3px;font-size:9.6px;font-weight:800;color:#047857;background:#ecfdf5;border:1px solid #a7f3d0;border-radius:999px;padding:0 7px;line-height:1.7;}
#plTodayHost .pl-today-row.is-skipped .pl-today-title,#plTodayHost .pl-today-row.is-cancelled .pl-today-title{color:#9ca3af;text-decoration:line-through;text-decoration-color:#fecaca;}
#plTodayHost .pl-today-menu{position:relative;}
#plTodayHost .pl-today-menu>summary{list-style:none;}
#plTodayHost .pl-today-menu>summary::-webkit-details-marker{display:none;}
#plTodayHost .pl-today-menu-list{position:absolute;z-index:25;inset-inline-end:0;top:calc(100% + 4px);min-width:212px;max-width:min(300px,90vw);max-height:min(60vh,420px);overflow:auto;background:#fff;border:1px solid #e7e1fb;border-radius:12px;box-shadow:0 16px 34px -16px rgba(30,27,58,.4);padding:6px;display:flex;flex-direction:column;gap:1px;}
#plTodayHost .pl-today-menu-list button{display:flex;align-items:center;gap:7px;width:100%;min-height:33px;border:0;background:none;border-radius:8px;padding:5px 8px;font:inherit;font-size:11.2px;font-weight:700;color:#4b4470;cursor:pointer;text-align:start;}
#plTodayHost .pl-today-menu-list button i{font-size:11.5px;color:#a79ccb;flex:none;}
#plTodayHost .pl-today-menu-list button:hover i{color:#6d28d9;}
#plTodayHost .pl-today-menu-list button.danger{color:#b91c1c;}
#plTodayHost .pl-today-menu-list button.danger i{color:#f87171;}
#plTodayHost .pl-today-menu-list button:hover{background:#faf8ff;color:#4c1d95;}
#plTodayHost .pl-today-menu-list button.danger:hover{background:#fef2f2;color:#b91c1c;}
#plTodayHost .pl-today-menu-list button.is-on{background:#f5f3ff;color:#4c1d95;}
#plTodayHost .pl-today-menu-list button small{margin-inline-start:auto;color:#a9a2c4;font-size:9.5px;}
#plTodayHost .pl-today-menu-cap{font-size:9.2px;font-weight:800;color:#a9a2c4;padding:7px 8px 2px;border-top:1px solid #f4f1fb;}
#plTodayHost .pl-today-menu-list>.pl-today-menu-cap:first-child{border-top:0;padding-top:3px;}
#plTodayHost .pl-today-daybar{flex-basis:100%;width:100%;display:flex;align-items:center;gap:4px;flex-wrap:wrap;margin:4px 0 0;padding:4px 0 0;padding-inline-start:29px;border-top:1px dashed #f2eefb;}
#plTodayHost .pl-today-daybar-label{display:inline-flex;align-items:center;gap:4px;font-size:9.2px;font-weight:800;color:#b8b1d1;margin-inline-end:2px;}
#plTodayHost .pl-today-daybar-btn{display:inline-flex;align-items:center;gap:4px;min-height:24px;border-radius:999px;border:1px solid #f0ecfa;background:#fff;color:#6b6390;font:inherit;font-size:9.8px;font-weight:800;padding:0 9px;cursor:pointer;}
#plTodayHost .pl-today-daybar-btn i{font-size:10.5px;color:#a79ccb;}
#plTodayHost .pl-today-daybar-btn:hover{background:#faf8ff;border-color:#e7e1fb;color:#4c1d95;}
#plTodayHost .pl-today-daybar-btn:hover i{color:#6d28d9;}
#plTodayHost .pl-today-daybar-btn.is-danger{color:#b91c1c;border-color:#fde8e8;}
#plTodayHost .pl-today-daybar-btn.is-danger i{color:#f87171;}
#plTodayHost .pl-today-daybar-btn.is-danger:hover{background:#fef2f2;color:#b91c1c;}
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
#plTodayHost .pl-today-row.is-bundle.is-completed{background:#f7fef9;border-color:#bbf7d0;}
#plTodayHost .pl-today-box{margin-top:6px;border:1px solid #ede9fe;background:#fff;border-radius:12px;padding:7px 9px;}
#plTodayHost .pl-today-box.is-done{border-color:#a7f3d0;background:#f7fef9;}
#plTodayHost .pl-today-box-top{display:flex;align-items:center;gap:7px;}
#plTodayHost .pl-today-box-icon{width:23px;height:23px;border-radius:8px;display:grid;place-items:center;background:#f3e8ff;color:#7c3aed;font-size:11px;flex:none;}
#plTodayHost .pl-today-box.is-done .pl-today-box-icon{background:#d1fae5;color:#047857;}
#plTodayHost .pl-today-box-head{display:flex;flex-direction:column;gap:1px;min-width:0;flex:1;}
#plTodayHost .pl-today-box-label{display:inline-flex;align-items:center;gap:4px;font-size:10.4px;font-weight:800;color:#7c3aed;line-height:1.5;}
#plTodayHost .pl-today-box-sub{font-size:9.4px;font-weight:700;color:#a79ccb;line-height:1.5;}
#plTodayHost .pl-today-box.is-done .pl-today-box-label{color:#047857;}
#plTodayHost .pl-today-box.is-done .pl-today-box-sub{color:#5da98c;}
#plTodayHost .pl-today-box-count{margin-inline-start:auto;font-size:10px;font-weight:800;color:#6d28d9;background:#f5f3ff;border-radius:999px;padding:0 8px;line-height:1.9;font-variant-numeric:tabular-nums;flex:none;}
#plTodayHost .pl-today-box.is-done .pl-today-box-count{background:#ecfdf5;color:#047857;}
#plTodayHost .pl-today-box-bar{height:5px;border-radius:999px;background:#f1edfa;margin:6px 0 7px;overflow:hidden;}
#plTodayHost .pl-today-box-bar i{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#c084fc,#818cf8);transition:width .25s ease;}
#plTodayHost .pl-today-box.is-done .pl-today-box-bar i{background:linear-gradient(90deg,#34d399,#10b981);}
#plTodayHost .pl-today-box-list{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:1px;max-height:148px;overflow:auto;}
#plTodayHost .pl-today-box-list li{display:flex;}
#plTodayHost .pl-today-box-item{display:flex;align-items:center;gap:7px;width:100%;border:0;background:none;border-radius:7px;padding:3px 5px;font:inherit;font-size:10.8px;font-weight:700;color:#4b4470;line-height:1.6;cursor:pointer;text-align:start;}
#plTodayHost .pl-today-box-item:hover{background:#f6f3ff;color:#4c1d95;}
#plTodayHost .pl-today-box-item i{font-size:11px;color:#c4b5fd;flex:none;}
#plTodayHost .pl-today-box-item .pl-today-box-item-title{overflow-wrap:anywhere;flex:1;min-width:0;}
#plTodayHost .pl-today-box-item .pl-today-box-item-meta{flex:none;font-size:9.2px;font-weight:800;color:#a9a2c4;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-box-item.is-done .pl-today-box-item-meta{color:#86bfa9;}
#plTodayHost .pl-today-box-item.is-done{color:#94a3b8;}
#plTodayHost .pl-today-box-item.is-done i{color:#10b981;}
#plTodayHost .pl-today-box-item.is-done span{text-decoration:line-through;text-decoration-color:#bbf7d0;}
#plTodayHost .pl-today-box-item:disabled{cursor:default;opacity:.7;}
#plTodayHost .pl-today-box-foot{display:flex;gap:6px;flex-wrap:wrap;margin-top:7px;padding-top:7px;border-top:1px dashed #ede9fe;}
#plTodayHost .pl-today-box.is-done .pl-today-box-foot{border-top-color:#d1fae5;}
#plTodayHost .pl-today-box-btn{display:inline-flex;align-items:center;gap:5px;min-height:28px;border-radius:8px;border:1px solid #e7e1fb;background:#fff;color:#6b6390;font:inherit;font-size:10.6px;font-weight:800;padding:0 10px;cursor:pointer;}
#plTodayHost .pl-today-box-btn:hover{border-color:#c4b5fd;color:#6d28d9;background:#faf8ff;}
#plTodayHost .pl-today-box-btn.is-primary{background:#6d28d9;border-color:#6d28d9;color:#fff;}
#plTodayHost .pl-today-box-btn.is-primary:hover{background:#5b21b6;color:#fff;}

/* box editor */
#plTodayHost .pl-today-box-edit{display:flex;flex-direction:column;gap:1px;max-height:190px;overflow:auto;margin-top:4px;}
#plTodayHost .pl-today-box-edit-row{display:flex;align-items:center;gap:7px;font-size:11px;font-weight:700;color:#4b4470;padding:4px 3px;border-radius:6px;cursor:pointer;}
#plTodayHost .pl-today-box-edit-row:hover{background:#f7f5ff;}
#plTodayHost .pl-today-box-edit-row input{width:15px;height:15px;accent-color:#6d28d9;flex:none;}
#plTodayHost .pl-today-box-add{margin-top:7px;border-top:1px dashed #ede9fe;padding-top:6px;}
#plTodayHost .pl-today-box-add-title{display:block;font-size:9.8px;font-weight:800;color:#8b84a8;margin-bottom:3px;}
#plTodayHost .pl-today-form-wide{flex-basis:100%;}
#plTodayHost .pl-today-form textarea{min-height:54px;resize:vertical;width:100%;}
#plTodayAdd .pl-qa-select{min-height:40px;font-weight:700;color:#312e81;}
#plTodayHost .pl-today-group-add-label{font-size:10px;font-weight:800;}
#plTodayHost .pl-today-group-count{white-space:nowrap;}

/* accessibility */
#plTodayHost button:focus-visible,#plTodayHost a:focus-visible,#plTodayHost select:focus-visible,#plTodayHost input:focus-visible,#plTodayHost textarea:focus-visible,#plTodayHost summary:focus-visible{outline:2px solid #7c3aed;outline-offset:2px;}
@media (prefers-reduced-motion: reduce){#plTodayHost *{animation:none!important;transition:none!important;}}
@media (pointer: coarse){
  #plTodayHost .pl-today-act{height:32px;font-size:12.5px;}
  #plTodayHost .pl-today-act.is-icon{width:34px;}
  #plTodayHost .pl-today-actions{gap:6px;}
  #plTodayHost .pl-today-box-item{min-height:34px;}
  #plTodayHost .pl-today-box-btn{min-height:32px;}
}
@media (max-width:480px){
  #plTodayHost .pl-today-act.is-menu .pl-today-act-label{display:none;}
}

/* ── day brief: now / next as two calm action cards ───────────── */
#plTodayHost .pl-today-nownext{gap:6px;padding:0;background:none;border:0;margin-bottom:8px;}
#plTodayHost .pl-today-nn-row{position:relative;display:flex;align-items:center;gap:7px;padding:8px 10px;border-radius:12px;background:#f8fdfa;border:1px solid #d9f7e6;box-shadow:0 1px 2px rgba(4,120,87,.04);}
#plTodayHost .pl-today-nn-row::before{content:'';position:absolute;inset-inline-start:0;top:9px;bottom:9px;width:3px;border-radius:3px;background:#22c55e;}
#plTodayHost .pl-today-nn-row.is-next{background:#fbfaff;border-color:#ede9fe;border-top:1px solid #ede9fe;padding-top:8px;margin-top:0;}
#plTodayHost .pl-today-nn-row.is-next::before{background:#c4b5fd;}
#plTodayHost .pl-today-nn-label{font-size:9.2px;font-weight:900;letter-spacing:.03em;color:#047857;background:#dcfce7;border-radius:999px;padding:1px 7px;white-space:nowrap;}
#plTodayHost .pl-today-nn-row.is-next .pl-today-nn-label{color:#6d28d9;background:#ede9fe;}
#plTodayHost .pl-today-nn-title{font-size:12.6px;font-weight:800;color:#1f1a3d;max-width:52ch;}
#plTodayHost .pl-today-nn-time{background:#fff;border:1px solid #e6e1f5;border-radius:7px;padding:0 6px;line-height:1.8;font-size:10.8px;font-weight:800;color:#4c1d95;}

/* ── day path: one rail for the whole day + live clock ───────── */
#plTodayHost .pl-today-daypath{margin-bottom:8px;padding:9px 11px 10px;border:1px solid #ece7fb;border-radius:14px;background:linear-gradient(180deg,#fdfcff,#fff);}
#plTodayHost .pl-today-daypath-head{display:flex;align-items:center;gap:8px;margin-bottom:9px;}
#plTodayHost .pl-today-daypath-title{display:inline-flex;align-items:center;gap:5px;font-size:11.4px;font-weight:800;color:#3b3363;}
#plTodayHost .pl-today-daypath-title i{color:#7c3aed;}
#plTodayHost .pl-today-daypath-now{display:inline-flex;align-items:center;gap:4px;background:#ecfdf5;border:1px solid #bbf7d0;color:#047857;border-radius:999px;padding:1px 8px;font-size:10px;font-weight:800;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-daypath-now i{width:6px;height:6px;border-radius:50%;background:#22c55e;}
#plTodayHost .pl-today-daypath-open{margin-inline-start:auto;background:#f3f0ff;color:#5b21b6;border-radius:999px;padding:1px 9px;font-size:9.8px;font-weight:800;}
#plTodayHost .pl-today-track{position:relative;height:14px;border-radius:999px;background:#f4f1fb;overflow:hidden;box-shadow:inset 0 1px 2px rgba(24,20,50,.05);}
#plTodayHost .pl-today-track-seg{position:absolute;top:0;bottom:0;border:0;padding:0;margin:0;background:var(--seg,#c4b5fd);opacity:.9;cursor:pointer;box-shadow:inset -2px 0 0 #fff;}
#plTodayHost .pl-today-track-seg.is-empty{opacity:.3;}
#plTodayHost .pl-today-track-seg:hover,#plTodayHost .pl-today-track-seg:focus-visible{opacity:1;filter:brightness(1.06);}
#plTodayHost .pl-today-track-seg.is-plain{background:#e9e4f9;cursor:default;}
#plTodayHost .pl-today-track-past{position:absolute;top:0;bottom:0;inset-inline-start:0;width:0;background:rgba(255,255,255,.55);pointer-events:none;}
#plTodayHost .pl-today-track-head{position:absolute;top:-1px;bottom:-1px;width:2px;margin-inline-start:-1px;border-radius:2px;background:#0f766e;box-shadow:0 0 0 2px #fff;inset-inline-start:var(--now,0%);}
#plTodayHost .pl-today-track-ticks{position:relative;height:13px;margin-top:4px;}
#plTodayHost .pl-today-track-ticks span{position:absolute;top:0;font-size:8.8px;font-weight:800;color:#a9a2c4;font-variant-numeric:tabular-nums;white-space:nowrap;}
#plTodayHost .pl-today-track-ticks span.is-end{color:#c3bdd8;}
#plTodayHost .pl-today-stats{display:flex;align-items:center;gap:6px;margin-top:9px;flex-wrap:wrap;}
#plTodayHost .pl-today-stat{flex:1 1 66px;min-width:66px;border:1px solid #f0ecfa;background:#fff;border-radius:10px;padding:5px 8px;display:flex;flex-direction:column;gap:1px;}
#plTodayHost .pl-today-stat .k{font-size:9.2px;font-weight:800;color:#a9a2c4;}
#plTodayHost .pl-today-stat .v{font-size:12.4px;font-weight:900;color:#2b2450;font-variant-numeric:tabular-nums;line-height:1.2;}
#plTodayHost .pl-today-stat.is-done .v{color:#047857;}
#plTodayHost .pl-today-stat.is-out .v{color:#b45309;}
#plTodayHost .pl-today-stat.is-routines .v{color:#6d28d9;}
#plTodayHost .pl-today-ring{width:46px;height:46px;border-radius:50%;flex:none;display:grid;place-items:center;background:conic-gradient(#6d28d9 calc(var(--pct,0)*1%),#ede9fe 0);position:relative;}
#plTodayHost .pl-today-ring::after{content:'';position:absolute;inset:4px;border-radius:50%;background:#fff;}
#plTodayHost .pl-today-ring span{position:relative;font-size:10.4px;font-weight:900;color:#4c1d95;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-ring i{font-style:normal;font-size:8px;}

/* goal card */
#plTodayHost .pl-today-goal{padding:9px 11px;border-radius:12px;border:1px solid #f0ecfa;background:#fcfbff;}
#plTodayHost .pl-today-goal-bar{height:6px;border-radius:999px;background:#efeafd;margin:8px 0 6px;overflow:hidden;}
#plTodayHost .pl-today-goal-bar i{display:block;height:100%;border-radius:999px;background:linear-gradient(90deg,#8b5cf6,#6d28d9);transition:width .3s ease;}
#plTodayHost .pl-today-goal-foot{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:10.2px;font-weight:700;color:#8b84a8;}
#plTodayHost .pl-today-goal-foot .pl-today-goal-metrics{margin-inline-start:auto;color:#7c3aed;font-size:10px;}

/* jump flash from the day path to a zone */
#plTodayHost .pl-today-group.is-jump{animation:plTodayJump 1.1s ease;}
@keyframes plTodayJump{0%{box-shadow:0 0 0 3px rgba(124,58,237,.35);}100%{box-shadow:0 0 0 0 rgba(124,58,237,0);}}

@media (max-width:640px){
  #plTodayHost .pl-today-stats{gap:5px;}
  #plTodayHost .pl-today-stat{flex:1 1 44%;}
  #plTodayHost .pl-today-legend{margin-inline:0;}
  #plTodayHost .pl-today-body{padding:10px 10px 12px;}
  #plTodayHost .pl-today-group{padding-inline-start:10px;}
  #plTodayHost .pl-today-chip{font-size:9.5px;}
  #plTodayHost .pl-today-head-sub{display:none;}
  #plTodayHost .pl-today-nn-title{max-width:24ch;}
  #plTodayHost .pl-today-closebar{inset-inline:12px;bottom:12px;}
  #plTodayHost .pl-today-group-add-label{display:none;}
}

/* ═══ V1 time rail ══════════════════════════════════════════════
   One continuous vertical rail on the inline-start edge. Zones are
   pieces of that line: a 28px header, a 10px node and a 3px row bar.
   No card borders, no gradient fills. */
#plTodayHost .pl-today-body{padding:10px 12px 14px;}
#plTodayHost .pl-today{gap:0;}
#plTodayHost .pl-today-railcol{position:relative;padding-inline-start:24px;}
#plTodayHost .pl-today-railcol::before{content:'';position:absolute;inset-inline-start:9px;top:14px;bottom:14px;width:2px;border-radius:2px;background:#e9e4f7;}
#plTodayHost .pl-today-railcol::after{content:'';position:absolute;inset-inline-start:9px;top:14px;width:2px;height:var(--plt-now-line,0);background:#0f766e;opacity:.28;border-radius:2px;}

/* zone as a piece of the rail */
#plTodayHost .pl-today-group.is-zone,
#plTodayHost .pl-today-group.is-zone:first-child{margin-top:2px;border:0;border-radius:0;background:none;box-shadow:none;overflow:visible;}
#plTodayHost .pl-today-group.is-zone::before{display:none;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head{position:relative;min-height:28px;padding:0 2px;background:none;border:0;gap:6px;flex-wrap:nowrap;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head::before{content:'';position:absolute;inset-inline-start:-20px;top:50%;width:10px;height:10px;margin-top:-5px;border-radius:50%;background:var(--zone-c,#a78bfa);box-shadow:0 0 0 3px #fff;z-index:2;}
#plTodayHost .pl-today-group.is-zone.is-now .pl-today-group-head::before{background:#059669;box-shadow:0 0 0 3px #d1fae5;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-dot{display:none;}
#plTodayHost .pl-today-zone-clock{flex-direction:row;align-items:center;gap:2px;min-width:0;padding:0;border:0;background:none;}
#plTodayHost .pl-today-zone-clock b{font-size:11.6px;font-weight:900;}
#plTodayHost .pl-today-zone-clock i{transform:rotate(-90deg);font-size:12px;opacity:.5;}
#plTodayHost .pl-today-zone-clock span{font-size:10.6px;font-weight:800;color:#b0a9c9;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-name{font-size:12.6px;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head .pl-today-group-count{font-size:9.6px;}
#plTodayHost .pl-today-group-cap{font-size:9.6px;font-weight:800;color:#a9a2c4;font-variant-numeric:tabular-nums;background:none;border:0;padding:0;white-space:nowrap;}
#plTodayHost .pl-today-group.is-full .pl-today-group-cap{color:#047857;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-chev{font-size:9px;}
#plTodayHost .pl-today-zone-now{font-size:9px;padding:0 5px;line-height:1.7;}
#plTodayHost .pl-today-group-hint{flex-basis:auto;font-size:9.4px;}
#plTodayHost .pl-today-zone-span,#plTodayHost .pl-today-zone-end{display:none;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-meter{padding:0 2px;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-bar{height:2px;border-radius:0;background:#f1edfa;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-bar b{opacity:.9;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-body{padding:2px 2px 4px 0;padding-inline-end:2px;}
#plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone{margin-top:2px;}
#plTodayHost .pl-today-group.is-unzoned,#plTodayHost .pl-today-group.is-routines{margin-top:10px;padding-top:6px;border-top:1px dashed #eee9fa;}

/* rows on the rail */
#plTodayHost .pl-today-group.is-zone .pl-today-group-body.has-clock{padding:2px 2px 4px;padding-inline-start:2px;}
#plTodayHost .pl-today-group-body.has-clock::before{display:none;}
#plTodayHost .pl-today-tl-cap{display:none;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row{min-height:46px;padding:7px 4px;border-radius:8px;background:#fff;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row::after{inset-inline-start:-21px;top:50%;margin-top:-5px;width:8px;height:8px;box-shadow:0 0 0 3px #fff;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row[data-time]:not([data-time=""])::before{inset-inline-start:-64px;top:50%;margin-top:-8px;width:38px;font-size:9.6px;}
#plTodayHost .pl-today-row{display:flex;align-items:center;gap:8px;padding:7px 6px;border-radius:8px;min-height:44px;background:#fff;}
#plTodayHost .pl-today-row:hover{background:#fbfaff;}
#plTodayHost .pl-today-group-body>.pl-today-row+.pl-today-row{border-top:0;}
#plTodayHost .pl-today-rail{flex:none;width:3px;align-self:stretch;min-height:26px;border-radius:2px;background:#e2e8f0;margin:0;}
#plTodayHost .pl-today-row.is-task .pl-today-rail{background:#94a3b8;}
#plTodayHost .pl-today-row.is-bundle .pl-today-rail{background:#c084fc;}
#plTodayHost .pl-today-row.is-workout .pl-today-rail{background:#34d399;}
#plTodayHost .pl-today-row.is-routine .pl-today-rail{background:#a78bfa;}
#plTodayHost .pl-today-row.is-time .pl-today-rail,#plTodayHost .pl-today-row.is-daylog .pl-today-rail{border-inline-start:1px dashed #cbd5e1;background:none;}
#plTodayHost .pl-today-state{width:20px;height:20px;border-radius:6px;background:none;margin-top:0;}
#plTodayHost .pl-today-row.is-task .pl-today-state{border:1.5px solid #cbd5e1;background:#fff;color:transparent;font-size:0;}
#plTodayHost .pl-today-row.is-task.is-completed .pl-today-state{border-color:#10b981;background:#ecfdf5;color:#059669;font-size:10.5px;}
#plTodayHost .pl-today-row.is-routine .pl-today-state{border-radius:50%;border:1.5px solid #c4b5fd;background:#fff;color:transparent;font-size:0;}
#plTodayHost .pl-today-row.is-routine.is-completed .pl-today-state{background:#ede9fe;color:#7c3aed;font-size:10px;}
#plTodayHost .pl-today-kindmark{flex:none;font-size:13px;line-height:1;width:18px;text-align:center;}
#plTodayHost .pl-today-row.is-bundle .pl-today-kindmark{font-size:17px;}
#plTodayHost .pl-today-title{font-size:12.8px;}
#plTodayHost .pl-today-row.is-completed{background:#fcfdfc;}
#plTodayHost .pl-today-row.is-completed .pl-today-title{text-decoration:none;color:#8a939e;}
#plTodayHost .pl-today-row.is-time,#plTodayHost .pl-today-row.is-daylog{border:1px dashed #e6e1f5;background:#fcfbff;}
#plTodayHost .pl-today-row.is-routine{background:#fbf9ff;}
#plTodayHost .pl-today-row.is-bundle{background:#fbf8ff;border:0;border-radius:10px;padding:8px 6px;margin:2px 0;}
#plTodayHost .pl-today-row.is-bundle.is-completed{background:#f8fdfa;}
#plTodayHost .pl-today-rowsub{font-size:10px;font-weight:700;color:#a29bbb;white-space:nowrap;}
#plTodayHost .pl-today-segbar{display:flex;gap:2px;margin-top:4px;width:100%;max-width:220px;}
#plTodayHost .pl-today-segbar i{flex:1;height:4px;border-radius:2px;background:#efeafd;border:1px solid #e7e1f5;}
#plTodayHost .pl-today-segbar i.is-done{background:#34d399;border-color:#34d399;}
#plTodayHost .pl-today-segbar i.is-partial{background:linear-gradient(90deg,#34d399 50%,#efeafd 50%);border-color:#a7f3d0;}

/* settled past zones collapse to one line */
#plTodayHost .pl-today-group.is-settled>.pl-today-group-head{opacity:.72;}
#plTodayHost .pl-today-group.is-settled .pl-today-group-body{display:none;}
#plTodayHost .pl-today-group.is-settled.is-open .pl-today-group-body{display:block;}
#plTodayHost .pl-today-settled{display:inline-flex;align-items:center;gap:4px;min-height:22px;border:1px solid #d1fae5;background:#f0fdf4;color:#047857;border-radius:999px;font:inherit;font-size:9.4px;font-weight:800;padding:0 8px;cursor:pointer;}

/* now / next as one status line */
#plTodayHost .pl-today-nownext{display:flex;flex-direction:row;align-items:center;gap:6px;flex-wrap:wrap;padding:6px 9px;border:1px solid #ece7fb;border-radius:10px;background:#fdfcff;margin-bottom:7px;}
#plTodayHost .pl-today-nn-row{display:flex;align-items:center;gap:6px;flex:0 1 auto;width:auto;padding:0;border:0;background:none;box-shadow:none;min-width:0;}
#plTodayHost .pl-today-nn-row::before{display:none;}
#plTodayHost .pl-today-nn-row.is-next{border:0;padding:0;margin:0;}
#plTodayHost .pl-today-nn-label{font-size:9.4px;padding:0 6px;line-height:1.8;}
#plTodayHost .pl-today-nn-title{font-size:12px;max-width:34ch;}
#plTodayHost .pl-today-nn-time{background:none;border:0;padding:0;}
#plTodayHost .pl-today-nn-zone{background:none;border:0;padding:0;}
#plTodayHost .pl-today-nn-row.is-next .pl-today-nn-actions::before{content:'·';color:#ddd6fe;margin-inline-end:2px;}
#plTodayHost .pl-today-nn-actions{margin-inline-start:0;}
#plTodayHost .pl-today-nn-empty{min-height:24px;}

/* day path: one thin rail, stats become one caption line */
#plTodayHost .pl-today-daypath{padding:7px 9px 6px;border:1px solid #f1edfa;border-radius:10px;background:#fdfcff;margin-bottom:7px;}
#plTodayHost .pl-today-daypath-head{margin-bottom:5px;gap:6px;}
#plTodayHost .pl-today-daypath-title{font-size:10.6px;font-weight:800;color:#6b6390;}
#plTodayHost .pl-today-daypath-title i{font-size:10px;}
#plTodayHost .pl-today-track{height:24px;border-radius:6px;background:#f6f3fc;}
#plTodayHost .pl-today-track-seg{border-radius:0;box-shadow:inset -1px 0 0 #fff;}
#plTodayHost .pl-today-track-head{width:2px;top:0;bottom:0;}
#plTodayHost .pl-today-track-ticks{height:11px;margin-top:2px;}
#plTodayHost .pl-today-track-ticks span{font-size:8.2px;}
#plTodayHost .pl-today-stats{display:flex;align-items:center;gap:9px;margin-top:5px;flex-wrap:nowrap;overflow:hidden;}
#plTodayHost .pl-today-stat{flex:0 1 auto;min-width:0;border:0;background:none;border-radius:0;padding:0;display:inline-flex;align-items:baseline;gap:3px;}
#plTodayHost .pl-today-stat .k{font-size:8.8px;font-weight:800;color:#b0a9c9;}
#plTodayHost .pl-today-stat .v{font-size:10.2px;font-weight:800;color:#4b4470;}
#plTodayHost .pl-today-ring{width:auto;height:auto;border-radius:0;background:none;display:inline-flex;margin-inline-start:auto;}
#plTodayHost .pl-today-ring::after{display:none;}
#plTodayHost .pl-today-ring span{font-size:9.6px;font-weight:800;color:#5b21b6;}

/* goal + queue, collapsible */
#plTodayHost .pl-today-goal{padding:8px 10px;border:1px solid #f1edfa;background:#fdfcff;border-radius:10px;margin-bottom:8px;}
#plTodayHost .pl-today-goal>summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:10.8px;font-weight:800;color:#4c1d95;}
#plTodayHost .pl-today-goal>summary::-webkit-details-marker{display:none;}
#plTodayHost .pl-today-goal-chev{margin-inline-start:0;font-size:9px;color:#c3bdd8;transition:transform .18s ease;}
#plTodayHost .pl-today-goal[open] .pl-today-goal-chev{transform:rotate(180deg);}
#plTodayHost .pl-today-goal-body{padding-top:2px;}
#plTodayHost .pl-today-goal-head{margin-top:4px;}
#plTodayHost .pl-today-queue{display:block;padding:0;background:#fffcf7;border:1px solid #fde9d3;border-radius:10px;margin-bottom:8px;}
#plTodayHost .pl-today-queue>summary{list-style:none;display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding:6px 10px;cursor:pointer;font-size:10.8px;font-weight:700;color:#9a3412;}
#plTodayHost .pl-today-queue>summary::-webkit-details-marker{display:none;}
#plTodayHost .pl-today-queue-body{display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding:0 10px 8px;}
#plTodayHost .pl-today-queue-body button{margin-inline-start:auto;min-height:26px;border-radius:8px;border:1px solid #fdba74;background:#fff;color:#c2410c;font:inherit;font-size:10.5px;font-weight:800;padding:2px 10px;cursor:pointer;}

/* gaps: a thin rail mark only */
#plTodayHost .pl-today-group-body.has-clock>.pl-today-gap{min-height:22px;padding-inline-start:2px;color:#a9a2c4;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-gap::after{inset-inline-start:-18px;width:4px;height:4px;background:#ddd6fe;}
#plTodayHost .pl-today-gap-line{display:none;}
#plTodayHost .pl-today-gap[hidden]{display:none!important;}
#plTodayHost .pl-today-gap-free{color:#c9c2e4;}
#plTodayHost .pl-today-gap-btn{min-height:20px;font-size:9.2px;border-style:solid;border-color:#ede9fe;}

/* drag: the whole zone piece is the drop target */
#plTodayHost .pl-today-group.is-zone.is-drop{background:#f7f5ff;border-radius:10px;box-shadow:inset 0 0 0 2px #ddd6fe;}

/* floating go-to-now + mobile add */
#plTodayHost .pl-today-goto-now{position:fixed;inset-inline-end:18px;bottom:74px;z-index:1150;display:inline-flex;align-items:center;gap:5px;min-height:34px;padding:0 12px;border-radius:999px;border:1px solid #bbf7d0;background:#f0fdf4;color:#047857;font:inherit;font-size:11px;font-weight:800;box-shadow:0 8px 20px -10px rgba(4,120,87,.45);cursor:pointer;}
#plTodayHost .pl-today-goto-now[hidden]{display:none;}
#plTodayHost .pl-today-fab{display:none;}
#plTodayHost .pl-today-body.is-busy{opacity:.55;transition:opacity .15s ease;pointer-events:none;}
#plTodayHost .pl-today-daybar-slot{flex-basis:100%;width:100%;}
#plTodayHost .pl-today-daybar-slot:empty{display:none;}

@media (max-width:640px){
  #plTodayHost .pl-today-railcol{padding-inline-start:20px;}
  #plTodayHost .pl-today-railcol::before{inset-inline-start:7px;}
  #plTodayHost .pl-today-railcol::after{inset-inline-start:7px;}
  #plTodayHost .pl-today-group.is-zone .pl-today-group-head::before{inset-inline-start:-17px;}
  #plTodayHost .pl-today-group-body.has-clock>.pl-today-row::after{inset-inline-start:-18px;}
  #plTodayHost .pl-today-group-body.has-clock>.pl-today-row[data-time]:not([data-time=""])::before{display:none;}
  #plTodayHost .pl-today-row{width:100%;min-height:48px;}
  #plTodayHost .pl-today-actions{gap:2px;}
  #plTodayHost .pl-today-act{min-width:34px;height:36px;}
  #plTodayHost .pl-today-group.is-zone .pl-today-group-head{flex-wrap:nowrap;overflow:hidden;}
  #plTodayHost .pl-today-group-cap{display:none;}
  #plTodayHost .pl-today-nn-title{max-width:20ch;}
  #plTodayHost .pl-today-goto-now{inset-inline-end:12px;bottom:64px;}
  #plTodayHost .pl-today-fab{position:fixed;inset-inline-end:14px;bottom:14px;z-index:1150;display:grid;place-items:center;width:48px;height:48px;border-radius:50%;border:0;background:#6d28d9;color:#fff;font-size:20px;box-shadow:0 12px 26px -10px rgba(109,40,217,.6);cursor:pointer;}
  #plTodayHost .pl-today-closebar{bottom:70px;}
}
/* ═══ T1: hairlines, staged parts, routine panel, mobile sheet ══ */
#plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone{margin-top:14px;padding-top:12px;border-top:1px solid color-mix(in srgb,var(--zone-c,#a78bfa) 18%,#f1edfa);}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head{padding-block:4px;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-body{padding-top:4px;}
#plTodayHost .pl-today-part-skel{display:grid;gap:6px;padding:4px 0;}
#plTodayHost .pl-today-part-skel i{display:block;height:12px;border-radius:6px;background:linear-gradient(90deg,#f4f1fb 0%,#ece7fa 50%,#f4f1fb 100%);background-size:200% 100%;animation:pltSkel 1.2s linear infinite;}
#plTodayHost .pl-today-part-skel i:first-child{width:62%;}
#plTodayHost .pl-today-part-skel i:last-child{width:84%;}
@keyframes pltSkel{0%{background-position:200% 0;}100%{background-position:-200% 0;}}
#plTodayHost .pl-today-part-err{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:6px 9px;border:1px dashed #f1d9c4;border-radius:10px;background:#fffaf5;color:#9a5b2a;font-size:10.8px;font-weight:700;}
#plTodayHost .pl-today-part-err button{margin-inline-start:auto;min-height:26px;border-radius:8px;border:1px solid #f1d9c4;background:#fff;color:#9a5b2a;font:inherit;font-size:10.4px;font-weight:800;padding:0 9px;cursor:pointer;}
#plTodayHost .pl-queue-slot:empty,#plTodayHost .pl-empty-slot:empty{display:none;}

/* routine inline panel: same capabilities as the routine section */
#plTodayHost .pl-today-routine-slot{flex-basis:100%;width:100%;}
#plTodayHost .pl-today-routine-panel{margin:4px 0 2px;padding-inline-start:29px;}
#plTodayHost .pl-today-routine-panel>summary{list-style:none;display:inline-flex;align-items:center;gap:4px;font-size:9.8px;font-weight:800;color:#7c3aed;cursor:pointer;}
#plTodayHost .pl-today-routine-panel>summary::-webkit-details-marker{display:none;}
#plTodayHost .pl-today-routine-panel>summary i{font-size:9px;transition:transform .16s ease;}
#plTodayHost .pl-today-routine-panel[open]>summary i{transform:rotate(180deg);}
#plTodayHost .pl-today-routine-acts{display:flex;gap:5px;flex-wrap:wrap;margin:5px 0;}
#plTodayHost .pl-today-routine-btn{display:inline-flex;align-items:center;gap:4px;min-height:26px;border-radius:999px;border:1px solid #e7e1fb;background:#fff;color:#5b5480;font:inherit;font-size:10px;font-weight:800;padding:0 9px;cursor:pointer;}
#plTodayHost .pl-today-routine-btn:hover{border-color:#c4b5fd;color:#6d28d9;background:#faf8ff;}
#plTodayHost .pl-today-routine-btn.is-on{background:#f5f3ff;border-color:#c4b5fd;color:#5b21b6;}
#plTodayHost .pl-today-routine-steps{list-style:none;margin:4px 0;padding:0;display:flex;flex-direction:column;gap:2px;}
#plTodayHost .pl-today-routine-steps li{display:flex;align-items:center;gap:4px;}
#plTodayHost .pl-today-routine-step{flex:1;min-width:0;display:flex;align-items:center;gap:6px;min-height:26px;border:0;background:none;border-radius:7px;padding:2px 4px;font:inherit;font-size:10.8px;font-weight:700;color:#4b4470;text-align:start;cursor:pointer;}
#plTodayHost .pl-today-routine-step:hover{background:#f7f5ff;}
#plTodayHost .pl-today-routine-step i{color:#c4b5fd;font-size:11px;flex:none;}
#plTodayHost .pl-today-routine-steps li.is-done .pl-today-routine-step{color:#8a8f98;text-decoration:line-through;text-decoration-color:#bbf7d0;}
#plTodayHost .pl-today-routine-steps li.is-done .pl-today-routine-step i{color:#10b981;}
#plTodayHost .pl-today-routine-steps li.is-skipped .pl-today-routine-step{color:#9ca3af;}
#plTodayHost .pl-today-routine-step-skip{width:24px;height:24px;border:0;background:none;border-radius:7px;color:#b0a9c9;cursor:pointer;flex:none;font-size:10px;}
#plTodayHost .pl-today-routine-step-skip:hover{background:#fdf2f4;color:#9f5260;}
#plTodayHost .pl-today-routine-form{display:flex;flex-wrap:wrap;align-items:center;gap:5px;margin:4px 0;padding:5px 6px;border:1px solid #f0ecfa;border-radius:9px;background:#fcfbff;}
#plTodayHost .pl-today-routine-form input,.plTodayHost .pl-today-routine-form select{min-height:28px;border:1px solid #e7e1fb;border-radius:7px;padding:3px 7px;font:inherit;font-size:10.8px;color:#312e81;background:#fff;max-width:100%;}
#plTodayHost .pl-today-routine-form input[type="number"]{width:72px;}
#plTodayHost .pl-today-routine-form-name{font-size:10.2px;font-weight:800;color:#6b6390;}

/* calmer danger tones (no harsh red) */
#plTodayHost .pl-today-row.is-skipped .pl-today-state,#plTodayHost .pl-today-row.is-cancelled .pl-today-state,#plTodayHost .pl-today-row.is-violated .pl-today-state{color:#9f5260;background:#fdf2f4;}
#plTodayHost .pl-today-daybar-btn.is-danger,#plTodayHost .pl-today-menu-list button.danger{color:#9f5260;}
#plTodayHost .pl-today-chip.is-danger{background:#fdf2f4;color:#9f5260;}
#plTodayHost .pl-today-queue{background:#fffaf5;border-color:#f1d9c4;color:#9a5b2a;}

/* mobile: secondary action menus become a bottom sheet */
@media (max-width:640px){
  #plTodayHost .pl-today-menu-list{position:fixed;inset-inline:0;inset-block-end:0;top:auto;min-width:0;max-width:none;max-height:70vh;border-radius:16px 16px 0 0;padding:10px 12px calc(12px + env(safe-area-inset-bottom,0px));z-index:1400;box-shadow:0 -14px 40px -18px rgba(30,27,58,.45);}
  #plTodayHost .pl-today-menu-list button{min-height:44px;font-size:12.4px;}
  #plTodayHost .pl-today-routine-panel{padding-inline-start:0;}
  #plTodayHost .pl-today-routine-btn{min-height:34px;}
  #plTodayHost .pl-today-routine-step{min-height:36px;}
  #plTodayHost .pl-today-routine-step-skip{width:34px;height:34px;}
}
/* ═══ T2: command bar, calmer hierarchy, 48px rows ══════════════ */
#plTodayHost .pl-today-cmdbar{display:flex;flex-direction:column;gap:6px;margin-bottom:6px;}
#plTodayHost .pl-today-cmdchips{display:flex;align-items:center;gap:6px;flex-wrap:wrap;}
#plTodayHost .pl-today-cmd-chip{display:inline-flex;align-items:center;gap:5px;min-height:26px;border-radius:999px;border:1px solid #ece7fb;background:#fbfaff;color:#4b4470;font:inherit;font-size:12px;font-weight:700;padding:0 10px;cursor:default;white-space:nowrap;}
#plTodayHost button.pl-today-cmd-chip{cursor:pointer;}
#plTodayHost button.pl-today-cmd-chip:hover,#plTodayHost .pl-today-cmd-chip.is-on{background:#f3f0ff;border-color:#d8cffa;color:#4c1d95;}
#plTodayHost .pl-today-cmd-chip b{font-weight:800;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-cmd-chip.is-goal{gap:4px;}
#plTodayHost .pl-today-cmd-chip.is-pct{color:#5b21b6;font-weight:800;}
#plTodayHost .pl-today-cmd-chip.is-decision{border-color:#f1d9c4;background:#fffaf5;color:#9a5b2a;}
#plTodayHost .pl-today-cmd-goalbar{display:inline-block;width:56px;height:4px;border-radius:999px;background:#ede9fe;overflow:hidden;}
#plTodayHost .pl-today-cmd-goalbar b{display:block;height:100%;border-radius:999px;background:#7c3aed;}
#plTodayHost .pl-today-dayline{position:relative;height:4px;border-radius:999px;background:#f1edfa;overflow:visible;}
#plTodayHost .pl-today-dayline>i{display:block;height:4px;border-radius:999px;background:linear-gradient(90deg,#a78bfa,#6d28d9);transition:width .3s ease;}
#plTodayHost .pl-today-dayline>b{position:absolute;top:-2px;width:2px;height:8px;border-radius:2px;background:#0f766e;box-shadow:0 0 0 2px #fff;}
#plTodayHost .pl-today-panel{margin:0 0 8px;padding:8px 10px;border:1px solid #ece7fb;border-radius:12px;background:#fdfcff;}
#plTodayHost .pl-today-panel[hidden]{display:none;}
#plTodayHost .pl-today-panel-head{display:flex;align-items:center;gap:6px;margin-bottom:4px;font-size:12px;font-weight:800;color:#4c1d95;}
#plTodayHost .pl-today-panel-head button{margin-inline-start:auto;border:0;background:none;color:#8b84a8;font-size:12px;cursor:pointer;min-width:28px;min-height:28px;}
#plTodayHost .pl-today-panel .pl-today-goal{margin:0;padding:0;border:0;background:none;}
#plTodayHost .pl-today-panel .pl-today-queue{margin:0;}
#plTodayHost .pl-today-queue-head{display:flex;align-items:center;gap:6px;flex-wrap:wrap;padding:2px 0 6px;font-size:12px;font-weight:700;color:#9a5b2a;}

/* command bar now/next line: title 14px bold, meta >=12px */
#plTodayHost .pl-today-nownext{display:flex;flex-direction:row;align-items:center;gap:4px 10px;flex-wrap:wrap;padding:0;border:0;background:none;margin:0;min-height:30px;}
#plTodayHost .pl-today-nn-row{gap:6px;min-height:28px;}
#plTodayHost .pl-today-nn-label{font-size:11px;padding:0 7px;line-height:1.9;}
#plTodayHost .pl-today-nn-title{font-size:14px;font-weight:800;color:#1f1a3d;max-width:44ch;line-height:1.5;}
#plTodayHost .pl-today-nn-time,#plTodayHost .pl-today-nn-zone{font-size:12px;font-weight:700;color:#5b5480;}
#plTodayHost .pl-today-nn-actions{margin-inline-start:0;}
#plTodayHost .pl-today-nn-empty{font-size:12px;min-height:28px;}
#plTodayHost .pl-today-nn-empty button{font-size:12px;min-height:28px;}

/* zone header hierarchy: start clock 13px, name 14px, meta 12px */
#plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone{margin-top:8px;padding-top:7px;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head{min-height:28px;padding:2px 2px;gap:8px;align-items:center;}
#plTodayHost .pl-today-zone-clock{flex:none;}
#plTodayHost .pl-today-zone-clock b{font-size:13px;font-weight:800;font-variant-numeric:tabular-nums;color:#2b2450;}
#plTodayHost .pl-today-zone-clock span{font-size:11px;font-weight:700;color:#a9a2c4;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-name{font-size:14px;font-weight:800;color:#221b45;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head .pl-today-group-count{font-size:12px;font-weight:600;color:#7b749b;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-meter{max-width:120px;padding:0 2px;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-bar{height:3px;border-radius:999px;}
#plTodayHost .pl-today-group.is-empty .pl-today-group-body{display:none;}
#plTodayHost .pl-today-group.is-zone.is-empty{min-height:0;margin-top:4px;}
#plTodayHost .pl-today-group.is-zone.is-empty .pl-today-group-head{min-height:28px;padding-block:0;}
#plTodayHost .pl-today-open-pending{display:inline-flex;align-items:center;min-height:22px;border:1px solid #e7e1fb;background:#fff;color:#5b21b6;border-radius:999px;font:inherit;font-size:12px;font-weight:700;padding:0 8px;cursor:pointer;white-space:nowrap;}

/* row: 48px, title 14px, subtitle 12px, clock 12px in the rail column */
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row{min-height:48px;padding:6px 4px;gap:8px;}
#plTodayHost .pl-today-row{min-height:48px;align-items:center;gap:8px;padding:6px 6px;}
#plTodayHost .pl-today-row .pl-today-title{font-size:14px;font-weight:700;line-height:1.5;color:#221b45;}
#plTodayHost .pl-today-row .pl-today-sub{display:block;font-size:12px;font-weight:600;color:#8b84a8;line-height:1.4;}
#plTodayHost .pl-today-row .pl-today-chips{margin-top:2px;gap:3px;}
#plTodayHost .pl-today-row .pl-today-chip{font-size:11px;line-height:1.6;padding:0 6px;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row[data-time]:not([data-time=""])::before{font-size:12px;font-weight:700;color:#a9a2c4;}
#plTodayHost .pl-today-row .pl-today-kindmark{font-size:13px;}
#plTodayHost .pl-today-act{min-width:30px;height:30px;}
@media (max-width:640px){
  #plTodayHost .pl-today-cmdbar{gap:5px;}
  #plTodayHost .pl-today-cmdchips{flex-wrap:wrap;}
  #plTodayHost .pl-today-cmd-chip{min-height:28px;font-size:11.5px;padding:0 8px;}
  #plTodayHost .pl-today-nn-title{font-size:14px;max-width:22ch;}
  #plTodayHost .pl-today-nn-time,#plTodayHost .pl-today-nn-zone{font-size:12px;}
  #plTodayHost .pl-today-group.is-zone .pl-today-group-head{overflow:visible;flex-wrap:nowrap;}
  #plTodayHost .pl-today-row .pl-today-title{font-size:14px;}
}
/* ═══ T3: no accordion, thin rail with zone labels, 44px flat rows ═ */
#plTodayHost .pl-today-group.is-collapsed .pl-today-group-body,
#plTodayHost .pl-today-group.is-settled .pl-today-group-body{display:block;}
#plTodayHost .pl-today-group-chev,#plTodayHost .pl-today-settled,#plTodayHost .pl-today-open-pending{display:none;}
#plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone{margin-top:8px;padding-top:0;border-top:0;}
#plTodayHost .pl-today-railcol{padding-inline-start:22px;}
#plTodayHost .pl-today-railcol::before{inset-inline-start:9px;width:2px;background:#e9e4f7;}
#plTodayHost .pl-today-railcol::after{inset-inline-start:9px;width:2px;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head{min-height:24px;padding:0 2px;gap:6px;align-items:center;flex-wrap:nowrap;background:none;border:0;overflow:visible;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head::before{inset-inline-start:-18px;top:50%;width:8px;height:8px;margin-top:-4px;box-shadow:0 0 0 2px #fff;}
#plTodayHost .pl-today-group-toggle{pointer-events:none;cursor:default;min-height:24px;gap:6px;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-name{font-size:13px;font-weight:700;color:#3b3363;}
#plTodayHost .pl-today-group-range{font-size:12px;font-weight:700;color:#8b84a8;font-variant-numeric:tabular-nums;}
#plTodayHost .pl-today-group-left{margin-inline-start:auto;font-size:12px;font-weight:600;color:#a9a2c4;font-variant-numeric:tabular-nums;white-space:nowrap;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head .pl-today-group-count,
#plTodayHost .pl-today-group-cap,#plTodayHost .pl-today-group-meter{display:none;}
#plTodayHost .pl-today-group-add{width:22px;height:22px;border:0;background:none;color:#8b84a8;font-size:11px;}
#plTodayHost .pl-today-group-add:hover{background:#f5f3ff;}
#plTodayHost .pl-today-group.is-zone .pl-today-group-body,
#plTodayHost .pl-today-group-body.has-clock{padding:2px 0 0;display:flex;flex-direction:column;gap:4px;}
#plTodayHost .pl-today-group.is-zone.is-empty .pl-today-group-body{display:none;}

/* flat rows: one 44px line, hairline separator, no card, no shadow */
#plTodayHost .pl-today-row,
#plTodayHost .pl-today-row.is-bundle,
#plTodayHost .pl-today-row.is-routine,
#plTodayHost .pl-today-row.is-time,
#plTodayHost .pl-today-row.is-daylog,
#plTodayHost .pl-today-row.is-completed{min-height:44px;padding:4px 2px;margin:0;gap:8px;border:0;border-radius:0;background:none;box-shadow:none;border-bottom:1px solid #f1edfa;}
#plTodayHost .pl-today-row:last-child{border-bottom:0;}
#plTodayHost .pl-today-row:hover{background:#fbfaff;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row{min-height:44px;padding:4px 2px;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row::after{inset-inline-start:-17px;width:6px;height:6px;top:50%;margin-top:-3px;box-shadow:0 0 0 2px #fff;}
#plTodayHost .pl-today-group-body.has-clock>.pl-today-row[data-time]:not([data-time=""])::before{inset-inline-start:-56px;top:50%;margin-top:-9px;width:34px;font-size:12px;font-weight:700;color:#a9a2c4;}
#plTodayHost .pl-today-rail{display:none;}
#plTodayHost .pl-today-row .pl-today-title{font-size:14px;font-weight:700;line-height:1.45;}
#plTodayHost .pl-today-row .pl-today-sub{font-size:12px;display:inline;font-weight:600;color:#8b84a8;}
#plTodayHost .pl-today-row .pl-today-chip{font-size:11px;}
#plTodayHost .pl-today-row.is-completed .pl-today-title{text-decoration:line-through;text-decoration-color:#bbf7d0;color:#9ca3af;}
#plTodayHost .pl-today-row .pl-today-box{background:none;border:0;padding:0;margin-top:4px;}
#plTodayHost .pl-today-open{display:none;}
#plTodayHost .pl-today-row .pl-today-daybar{padding-inline-start:0;}
#plTodayHost .pl-today-done-badge{display:none;}
#plTodayHost .pl-today-row.is-routine .pl-today-state{border:1.5px solid #c4b5fd;border-radius:50%;background:none;}
#plTodayHost .pl-today-cmd-chip.is-timer{border-color:#d8cffa;background:#f5f3ff;color:#4c1d95;}
#plTodayHost .pl-today-cmd-timer{font-variant-numeric:tabular-nums;font-weight:800;font-size:12px;}
#plTodayHost .pl-today-cmd-stop{width:22px;height:22px;border:0;border-radius:50%;background:#6d28d9;color:#fff;display:inline-grid;place-items:center;font-size:9px;cursor:pointer;padding:0;}
@media (max-width:640px){
  #plTodayHost .pl-today-railcol{padding-inline-start:16px;}
  #plTodayHost .pl-today-railcol::before,#plTodayHost .pl-today-railcol::after{inset-inline-start:6px;}
  #plTodayHost .pl-today-group.is-zone .pl-today-group-head::before{inset-inline-start:-13px;}
  #plTodayHost .pl-today-group-body.has-clock>.pl-today-row::after{inset-inline-start:-13px;}
  #plTodayHost .pl-today-group-body.has-clock>.pl-today-row[data-time]:not([data-time=""])::before{display:none;}
  #plTodayHost .pl-today-row{width:100%;}
}
/* ═══ U2: one token set, one palette, one row geometry ═══════════
   The whole board reads from these tokens. Green is reserved for the
   tick; routines stay neutral; every other accent is the same indigo. */
#plTodayHost {
    --pt-surface: #fff;
    --pt-surface-2: #fafafb;
    --pt-line: #ececf1;
    --pt-line-strong: #e2e2e9;
    --pt-ink: #1f2430;
    --pt-ink-2: #5c6270;
    --pt-ink-3: #9aa0ab;
    --pt-accent: #4f5bd5;
    --pt-accent-soft: #eef0ff;
    --pt-ok: #15803d;
    --pt-ok-soft: #effaf2;
    --pt-danger: #a85463;
    --pt-danger-soft: #fbf1f3;
    --pt-routine: #f4f4f6;
    --pt-sp-1: 4px;
    --pt-sp-2: 8px;
    --pt-sp-3: 12px;
    --pt-sp-4: 16px;
    --pt-radius: 10px;
    --pt-row-h: 48px;
    --pt-row-h-sm: 52px;
    --pt-bundle-h: 60px;
    --pt-member-h: 36px;
    --pt-zone-gap: 16px;
    --pt-rail: 56px;
    --pt-rail-sm: 16px;
    font-family: inherit;
    color: var(--pt-ink);
    font-variant-numeric: tabular-nums;
    margin-bottom: 18px;
}
#plTodayHost *,
#plTodayHost *::before,
#plTodayHost *::after { box-sizing: border-box; }
#plTodayHost button,
#plTodayHost summary { font-family: inherit; }

/* shell + header */
#plTodayHost .pl-today-shell {
    border: 1px solid var(--pt-line);
    border-radius: var(--pt-radius);
    background: var(--pt-surface);
    box-shadow: none;
}
#plTodayHost .pl-today-head {
    display: flex; align-items: center; gap: var(--pt-sp-2);
    padding: var(--pt-sp-2) 0;
    background: none; border: 0; border-bottom: 1px solid var(--pt-line);
    border-radius: 0;
}
#plTodayHost .pl-today-head > i { color: var(--pt-accent); font-size: 14px; }
#plTodayHost .pl-today-head-title { font-size: 13px; font-weight: 700; color: var(--pt-ink); }
#plTodayHost .pl-today-head-sub { font-size: 12px; font-weight: 500; color: var(--pt-ink-3); }
#plTodayHost .pl-today-count {
    margin-inline-start: auto; min-width: 24px; height: 22px;
    border-radius: 999px; background: var(--pt-surface-2);
    border: 1px solid var(--pt-line); color: var(--pt-ink-2);
    font-size: 12px; font-weight: 600; padding: 0 8px;
}
#plTodayHost .pl-today-add {
    width: 30px; height: 30px; border-radius: 8px;
    border: 1px solid var(--pt-line); background: var(--pt-surface);
    color: var(--pt-ink-2); display: grid; place-items: center;
    cursor: pointer; font-size: 13px; transition: background-color .15s ease, color .15s ease;
}
#plTodayHost .pl-today-add:hover { background: var(--pt-surface-2); color: var(--pt-accent); transform: none; }
#plTodayHost .pl-today-body { padding: var(--pt-sp-2) var(--pt-sp-3) var(--pt-sp-3); }

/* command bar: one compact line of counters */
#plTodayHost .pl-today-cmdbar { display: block; margin: 0 0 var(--pt-sp-2); }
#plTodayHost .pl-today-cmdchips {
    display: flex; align-items: center; gap: 6px;
    flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none;
    font-size: 12.5px; line-height: 1.6;
}
#plTodayHost .pl-today-cmdchips::-webkit-scrollbar { display: none; }
#plTodayHost .pl-today-cmd-chip {
    display: inline-flex; align-items: center; gap: 5px;
    min-height: 28px; padding: 0 10px; border-radius: 999px;
    border: 1px solid var(--pt-line); background: var(--pt-surface-2);
    color: var(--pt-ink-2); font-size: 12.5px; font-weight: 500;
    white-space: nowrap; cursor: default;
}
#plTodayHost .pl-today-cmd-chip b { font-weight: 700; color: var(--pt-ink); }
#plTodayHost button.pl-today-cmd-chip { cursor: pointer; }
#plTodayHost button.pl-today-cmd-chip:hover,
#plTodayHost .pl-today-cmd-chip.is-on { background: var(--pt-accent-soft); border-color: transparent; color: var(--pt-accent); }
#plTodayHost .pl-today-cmd-chip.is-goal { color: var(--pt-ink); }
#plTodayHost .pl-today-cmd-chip.is-pct { color: var(--pt-accent); background: var(--pt-accent-soft); border-color: transparent; }
#plTodayHost .pl-today-cmd-chip.is-decision { color: var(--pt-ink-2); }
#plTodayHost .pl-today-cmd-chip.is-decision i { color: var(--pt-accent); }
#plTodayHost .pl-today-cmd-goalbar,
#plTodayHost .pl-today-dayline { display: none; }
#plTodayHost .pl-today-cmd-timer { font-variant-numeric: tabular-nums; }

/* the rail: one hairline, a 56px clock gutter, 16px on phones */
#plTodayHost .pl-today-railcol { position: relative; padding-inline-start: 0; }
#plTodayHost .pl-today-railcol::before {
    content: ''; position: absolute; inset-inline-start: 8px;
    top: 16px; bottom: 16px; width: 1px; border-radius: 1px;
    background: var(--pt-line-strong);
}
#plTodayHost .pl-today-railcol::after {
    content: ''; position: absolute; inset-inline-start: 8px; top: 16px;
    width: 1px; height: var(--plt-now-line, 0); background: var(--pt-accent);
    opacity: .35; border-radius: 1px;
}

/* zones: a 13/700 header, 16px between zones, hairline in between */
#plTodayHost .pl-today-group { position: relative; margin: 0; padding: 0; }
#plTodayHost .pl-today-group.is-zone,
#plTodayHost .pl-today-group.is-zone:first-child {
    margin-top: 0; padding-top: 0; border: 0; border-radius: 0;
    background: none; box-shadow: none; overflow: visible;
}
#plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone { margin-top: var(--pt-zone-gap); padding-top: 0; }
#plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone::before {
    content: ''; position: absolute; top: calc(-1 * var(--pt-zone-gap) / 2);
    inset-inline-start: var(--pt-rail); inset-inline-end: 0; height: 1px;
    background: var(--pt-line);
}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head {
    position: relative; display: flex; align-items: center; gap: var(--pt-sp-2);
    min-height: 32px; padding-block: var(--pt-sp-1);
    padding-inline-start: var(--pt-rail); padding-inline-end: 0;
    background: none; border: 0; flex-wrap: nowrap; overflow: visible;
}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head::before {
    content: ''; position: absolute; inset-inline-start: 5px; top: 50%;
    width: 6px; height: 6px; margin-top: -3px; border-radius: 50%;
    background: var(--pt-accent); box-shadow: 0 0 0 2px var(--pt-surface); z-index: 2;
}
#plTodayHost .pl-today-group.is-zone.is-now .pl-today-group-head::before { background: var(--pt-accent); box-shadow: 0 0 0 2px var(--pt-accent-soft); }
#plTodayHost .pl-today-group.is-zone.is-now .pl-today-group-head { background: none; }
#plTodayHost .pl-today-group-toggle {
    display: flex; align-items: center; gap: var(--pt-sp-2);
    flex: 1; min-width: 0; min-height: 24px;
    border: 0; background: none; padding: 0;
    font: inherit; color: inherit; text-align: start;
    cursor: default; pointer-events: none;
}
#plTodayHost .pl-today-group-names { display: flex; align-items: center; gap: var(--pt-sp-2); min-width: 0; flex-wrap: nowrap; overflow: hidden; }
#plTodayHost .pl-today-group-name {
    font-size: 13px; font-weight: 700; color: var(--pt-ink);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
#plTodayHost .pl-today-group-range,
#plTodayHost .pl-today-group-done {
    font-size: 12px; font-weight: 500; color: var(--pt-ink-3);
    white-space: nowrap; font-variant-numeric: tabular-nums;
}
#plTodayHost .pl-today-group-done { overflow: hidden; text-overflow: ellipsis; }
#plTodayHost .pl-today-group-add {
    width: 24px; height: 24px; min-width: 24px; border-radius: 6px;
    border: 1px solid var(--pt-line); background: none;
    color: var(--pt-ink-3); display: inline-grid; place-items: center;
    padding: 0; font-size: 11px; cursor: pointer; flex: none;
}
#plTodayHost .pl-today-group-add:hover { background: var(--pt-surface-2); color: var(--pt-accent); }
#plTodayHost .pl-today-group.is-empty .pl-today-group-head { min-height: 28px; padding-block: 0; }
#plTodayHost .pl-today-group.is-empty .pl-today-group-body { display: none; }
#plTodayHost .pl-today-group-dot,
#plTodayHost .pl-today-group-left,
#plTodayHost .pl-today-group-hint,
#plTodayHost .pl-today-group-count,
#plTodayHost .pl-today-group-cap,
#plTodayHost .pl-today-group-meter,
#plTodayHost .pl-today-group-chev,
#plTodayHost .pl-today-zone-now,
#plTodayHost .pl-today-zone-clock,
#plTodayHost .pl-today-zone-span,
#plTodayHost .pl-today-zone-end,
#plTodayHost .pl-today-tl-cap { display: none; }
#plTodayHost .pl-today-group.is-zone .pl-today-group-body,
#plTodayHost .pl-today-group-body.has-clock {
    display: flex; flex-direction: column; gap: 0;
    padding: 0; position: static;
}
#plTodayHost .pl-today-group-body.has-clock::before { display: none; }

/* base row: one line, a hairline, no card and no shadow */
#plTodayHost .pl-today-row,
#plTodayHost .pl-today-row.is-bundle,
#plTodayHost .pl-today-row.is-routine,
#plTodayHost .pl-today-row.is-time,
#plTodayHost .pl-today-row.is-daylog,
#plTodayHost .pl-today-row.is-completed {
    position: relative; display: flex; flex-wrap: wrap; align-items: center;
    gap: 0 var(--pt-sp-2);
    min-height: var(--pt-row-h);
    margin: 0; padding-block: var(--pt-sp-1); padding-inline-end: 0;
    padding-inline-start: var(--pt-rail);
    border: 0; border-bottom: 1px solid var(--pt-line);
    border-radius: 0; background: transparent; box-shadow: none;
}
#plTodayHost .pl-today-row.is-bundle { padding-block: 0; }
#plTodayHost .pl-today-row:last-child { border-bottom: 0; }
#plTodayHost .pl-today-row:hover { background: var(--pt-surface-2); }
#plTodayHost .pl-today-row.is-routine { background: var(--pt-routine); }
#plTodayHost .pl-today-row.is-routine:hover { background: #efeff2; }
#plTodayHost .pl-today-row.is-time,
#plTodayHost .pl-today-row.is-daylog {
    margin-block: var(--pt-sp-1); border: 1px dashed var(--pt-line-strong);
    border-radius: var(--pt-radius); padding-inline-end: var(--pt-sp-2);
    background: var(--pt-surface);
}
#plTodayHost .pl-today-row.is-settled { background: transparent; }
#plTodayHost .pl-today-row.is-settled .pl-today-title { color: var(--pt-ink-3); text-decoration: none; }
#plTodayHost .pl-today-row.is-skipped .pl-today-title,
#plTodayHost .pl-today-row.is-cancelled .pl-today-title,
#plTodayHost .pl-today-row.is-completed .pl-today-title { color: var(--pt-ink-3); text-decoration: none; }

/* the clock lives on the rail once; no clock chips */
#plTodayHost .pl-today-clock {
    position: absolute; inset-inline-start: 16px; top: 50%;
    transform: translateY(-50%); width: 34px; text-align: end;
    font-size: 12px; font-weight: 500; color: var(--pt-ink-3);
    font-variant-numeric: tabular-nums; pointer-events: none;
}
#plTodayHost .pl-today-row[data-time]::before,
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row[data-time]:not([data-time=""])::before { content: none; display: none; }
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row::after {
    content: ''; position: absolute; inset-inline-start: 5px; top: 50%;
    width: 6px; height: 6px; margin-top: -3px; border-radius: 50%;
    background: var(--pt-line-strong); box-shadow: 0 0 0 2px var(--pt-surface); z-index: 1;
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-completed::after { background: var(--pt-ok); }
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-in_progress::after,
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-partial::after { background: var(--pt-accent); }
#plTodayHost .pl-today-row.is-routine::after { border-radius: 50%; background: var(--pt-line-strong); }
#plTodayHost .pl-today-chip.is-time { display: none; }
#plTodayHost .pl-today-rail { display: none; }

/* lead icon (only when the row has no tick action) */
#plTodayHost .pl-today-lead {
    order: -1; flex: none; width: 28px; height: 28px;
    display: grid; place-items: center;
    color: var(--pt-ink-3); font-size: 14px; line-height: 1;
}
#plTodayHost .pl-today-lead.is-time,
#plTodayHost .pl-today-lead.is-daylog {
    border: 1.5px dashed var(--pt-line-strong); border-radius: 8px;
}
#plTodayHost .pl-today-lead-dash { width: 12px; height: 2px; border-radius: 2px; background: currentColor; }
#plTodayHost .pl-today-kindmark { flex: none; font-size: 16px; line-height: 1; }

/* title + one meta line, single-line ellipsis */
#plTodayHost .pl-today-main { order: 0; flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; gap: 1px; }
#plTodayHost .pl-today-title-line { display: block; min-width: 0; }
#plTodayHost .pl-today-title {
    display: block; min-width: 0; max-width: 100%;
    font-size: 14px; font-weight: 600; line-height: 1.5;
    color: var(--pt-ink);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
#plTodayHost a.pl-today-title.pl-today-open { color: inherit; text-decoration: none; }
#plTodayHost a.pl-today-title.pl-today-open:hover { color: var(--pt-accent); }
#plTodayHost .pl-today-subline { display: flex; align-items: center; gap: 6px; min-width: 0; overflow: hidden; }
#plTodayHost .pl-today-sub {
    display: block; min-width: 0; font-size: 12px; font-weight: 500;
    color: var(--pt-ink-3); line-height: 1.4;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
#plTodayHost .pl-today-chips { display: inline-flex; align-items: center; gap: 4px; margin: 0; min-width: 0; overflow: hidden; flex: none; }
#plTodayHost .pl-today-chip {
    display: inline-flex; align-items: center; gap: 3px;
    padding: 0 6px; border-radius: 6px; line-height: 1.8;
    border: 1px solid var(--pt-line); background: var(--pt-surface-2);
    color: var(--pt-ink-2); font-size: 11px; font-weight: 500;
    white-space: nowrap; font-variant-numeric: tabular-nums;
}
#plTodayHost .pl-today-chip i { font-size: 10px; opacity: .75; }
#plTodayHost .pl-today-chip.is-plan,
#plTodayHost .pl-today-chip.is-actual,
#plTodayHost .pl-today-chip.is-info,
#plTodayHost .pl-today-chip.is-bundle,
#plTodayHost .pl-today-chip.is-streak,
#plTodayHost .pl-today-chip.is-steps,
#plTodayHost .pl-today-chip.is-period,
#plTodayHost .pl-today-chip.is-goal-aligned,
#plTodayHost .pl-today-chip.is-goal-neutral,
#plTodayHost .pl-today-chip.is-goal-leak,
#plTodayHost .pl-today-chip.is-warn,
#plTodayHost .pl-today-chip.is-unplanned,
#plTodayHost .pl-today-chip.is-muted {
    background: var(--pt-surface-2); color: var(--pt-ink-2); border-color: var(--pt-line);
}
#plTodayHost .pl-today-chip.is-danger { background: var(--pt-danger-soft); color: var(--pt-danger); border-color: transparent; }
#plTodayHost .pl-today-chip.is-success { background: var(--pt-ok-soft); color: var(--pt-ok); border-color: transparent; }

/* actions: the tick is the primary action, ⋯ is the only text-action door */
#plTodayHost .pl-today-actions { display: contents; }
#plTodayHost .pl-today-actions-rest { order: 1; display: flex; align-items: center; gap: 2px; flex: none; }
#plTodayHost .pl-today-act {
    min-width: 30px; height: 30px; padding: 0 4px;
    border: 1px solid transparent; border-radius: 8px;
    background: none; color: var(--pt-ink-3);
    display: inline-flex; align-items: center; justify-content: center; gap: 4px;
    font: inherit; font-size: 12px; cursor: pointer; text-decoration: none;
    transition: background-color .15s ease, color .15s ease, border-color .15s ease;
}
#plTodayHost .pl-today-act:hover { background: var(--pt-surface-2); color: var(--pt-accent); }
#plTodayHost .pl-today-act-label { font-size: 12px; font-weight: 600; white-space: nowrap; }
#plTodayHost .pl-today-act.is-tick {
    order: -1; flex: none; width: 28px; height: 28px;
    min-width: 28px; padding: 0; position: relative;
    display: grid; place-items: center;
}
#plTodayHost .pl-today-act.is-tick i { font-size: 13px; line-height: 1; }
#plTodayHost .pl-today-act.is-box {
    border: 1.5px solid var(--pt-line-strong); border-radius: 7px;
    background: var(--pt-surface); color: var(--pt-ok);
}
#plTodayHost .pl-today-act.is-box i { opacity: 0; }
#plTodayHost .pl-today-act.is-box.is-on { border-color: var(--pt-ok); background: var(--pt-ok-soft); }
#plTodayHost .pl-today-act.is-box.is-on i { opacity: 1; }
#plTodayHost .pl-today-act.is-ring {
    border: 0; border-radius: 50%;
    background: conic-gradient(var(--pt-accent) var(--pt-ring, 0%), var(--pt-line) 0);
}
#plTodayHost .pl-today-act.is-ring::before {
    content: ''; position: absolute; inset: 3px; border-radius: 50%;
    background: var(--pt-surface);
}
#plTodayHost .pl-today-act.is-ring i { position: relative; z-index: 1; opacity: 0; color: var(--pt-ok); }
#plTodayHost .pl-today-act.is-ring.is-on { background: conic-gradient(var(--pt-ok) 100%, var(--pt-ok) 0); }
#plTodayHost .pl-today-act.is-ring.is-on::before { background: var(--pt-ok-soft); }
#plTodayHost .pl-today-act.is-ring.is-on i { opacity: 1; }
#plTodayHost .pl-today-act.is-start {
    order: -1;
    border: 1px solid var(--pt-line); border-radius: 999px;
    background: var(--pt-surface); color: var(--pt-accent);
    height: 26px; min-height: 26px; padding: 0 9px;
}
#plTodayHost .pl-today-act.is-start:hover { background: var(--pt-accent-soft); }
#plTodayHost .pl-today-act.is-start .pl-today-act-label { font-size: 11px; }

/* ⋯ menu */
#plTodayHost .pl-today-menu { position: relative; order: 1; }
#plTodayHost .pl-today-menu > summary { list-style: none; }
#plTodayHost .pl-today-menu > summary::-webkit-details-marker { display: none; }
#plTodayHost .pl-today-act.is-menu { width: 30px; min-width: 30px; padding: 0; }
#plTodayHost .pl-today-menu[open] > summary { background: var(--pt-accent-soft); color: var(--pt-accent); }
#plTodayHost .pl-today-menu-list {
    position: absolute; z-index: 25; inset-inline-end: 0; top: calc(100% + 4px);
    min-width: 224px; max-width: min(300px, 90vw); max-height: min(62vh, 460px);
    overflow: auto; background: var(--pt-surface);
    border: 1px solid var(--pt-line); border-radius: var(--pt-radius);
    box-shadow: 0 14px 34px -20px rgba(31, 36, 48, .45);
    padding: var(--pt-sp-1); display: flex; flex-direction: column; gap: 1px;
}
#plTodayHost .pl-today-menu-list button {
    display: flex; align-items: center; gap: var(--pt-sp-2);
    width: 100%; min-height: 36px; border: 0; background: none;
    border-radius: 7px; padding: 0 var(--pt-sp-2);
    font: inherit; font-size: 12.5px; font-weight: 500;
    color: var(--pt-ink-2); cursor: pointer; text-align: start;
}
#plTodayHost .pl-today-menu-list button i { font-size: 12px; color: var(--pt-ink-3); flex: none; }
#plTodayHost .pl-today-menu-list button:hover { background: var(--pt-surface-2); color: var(--pt-ink); }
#plTodayHost .pl-today-menu-list button:hover i { color: var(--pt-accent); }
#plTodayHost .pl-today-menu-list button.danger { color: var(--pt-danger); }
#plTodayHost .pl-today-menu-list button.danger i { color: var(--pt-danger); }
#plTodayHost .pl-today-menu-list button.danger:hover { background: var(--pt-danger-soft); }
#plTodayHost .pl-today-menu-list button.is-on { background: var(--pt-accent-soft); color: var(--pt-accent); }
#plTodayHost .pl-today-menu-list button small { margin-inline-start: auto; color: var(--pt-ink-3); font-size: 11px; font-variant-numeric: tabular-nums; }
#plTodayHost .pl-today-menu-cap {
    font-size: 11px; font-weight: 600; color: var(--pt-ink-3);
    padding: var(--pt-sp-2) var(--pt-sp-2) 2px;
    border-top: 1px solid var(--pt-line);
}
#plTodayHost .pl-today-menu-list > .pl-today-menu-cap:first-child { border-top: 0; padding-top: 2px; }

/* the old «day plan» strip now lives inside ⋯ */
#plTodayHost .pl-today-daybar {
    flex-basis: auto; width: 100%; display: flex; flex-direction: column;
    align-items: stretch; gap: 1px; flex-wrap: nowrap;
    margin: var(--pt-sp-1) 0 0; padding: var(--pt-sp-1) 0 0;
    padding-inline-start: 0; border-top: 1px solid var(--pt-line);
}
#plTodayHost .pl-today-daybar-label { display: none; }
#plTodayHost .pl-today-daybar-btn {
    justify-content: flex-start; width: 100%; min-height: 36px;
    border: 0; background: none; border-radius: 7px;
    color: var(--pt-ink-2); font: inherit; font-size: 12.5px;
    font-weight: 500; padding: 0 var(--pt-sp-2); cursor: pointer;
}
#plTodayHost .pl-today-daybar-btn i { color: var(--pt-ink-3); }
#plTodayHost .pl-today-daybar-btn:hover { background: var(--pt-surface-2); color: var(--pt-ink); }
#plTodayHost .pl-today-daybar-btn.is-danger { color: var(--pt-danger); }
#plTodayHost .pl-today-daybar-btn.is-danger i { color: var(--pt-danger); }
#plTodayHost .pl-today-daybar-btn.is-danger:hover { background: var(--pt-danger-soft); }

/* forms and routine panel stay full width under the row */
#plTodayHost .pl-today-forms { order: 2; flex: 0 0 100%; width: 100%; }
#plTodayHost .pl-today-routine-slot { order: 2; flex: 0 0 100%; width: 100%; }
#plTodayHost .pl-today-form {
    margin: var(--pt-sp-1) 0 var(--pt-sp-2); padding: var(--pt-sp-2);
    border: 1px solid var(--pt-line); border-radius: var(--pt-radius);
    background: var(--pt-surface-2);
}
#plTodayHost .pl-today-form[hidden] { display: none; }
#plTodayHost .pl-today-form-grid { display: flex; flex-wrap: wrap; gap: var(--pt-sp-2); }
#plTodayHost .pl-today-form label { display: flex; flex-direction: column; gap: 3px; font-size: 11px; font-weight: 600; color: var(--pt-ink-3); }
#plTodayHost .pl-today-form input,
#plTodayHost .pl-today-form select,
#plTodayHost .pl-today-form textarea {
    min-height: 32px; border: 1px solid var(--pt-line-strong);
    border-radius: 8px; padding: 4px var(--pt-sp-2);
    font: inherit; font-size: 12.5px; font-weight: 500;
    color: var(--pt-ink); background: var(--pt-surface);
}
#plTodayHost .pl-today-form-foot { display: flex; justify-content: flex-end; gap: 6px; margin-top: var(--pt-sp-2); }
#plTodayHost .pl-today-form-foot button {
    min-height: 32px; border-radius: 8px; padding: 0 var(--pt-sp-3);
    border: 1px solid var(--pt-line); background: var(--pt-surface);
    color: var(--pt-ink-2); font: inherit; font-size: 12px; font-weight: 600; cursor: pointer;
}
#plTodayHost .pl-today-form-foot button[type="submit"] { background: var(--pt-accent); border-color: var(--pt-accent); color: #fff; }
#plTodayHost .pl-today-form-hint { margin: var(--pt-sp-1) 0 0; font-size: 11px; color: var(--pt-ink-3); font-weight: 500; }
#plTodayHost .pl-today-bundle-member { font-size: 12px; font-weight: 500; color: var(--pt-ink-2); }
#plTodayHost .pl-today-bundle-member select { min-height: 30px; border: 1px solid var(--pt-line-strong); border-radius: 7px; background: var(--pt-surface); font: inherit; font-size: 12px; }

/* routine detail panel: one at a time, opened from the ring's row */
#plTodayHost .pl-today-routine-panel { margin: var(--pt-sp-1) 0 var(--pt-sp-2); padding-inline-start: var(--pt-rail); }
#plTodayHost .pl-today-routine-panel-head {
    display: flex; align-items: center; gap: 6px; margin-bottom: var(--pt-sp-1);
    font-size: 12px; font-weight: 600; color: var(--pt-ink-2);
}
#plTodayHost .pl-today-routine-panel > summary {
    list-style: none; display: inline-flex; align-items: center; gap: var(--pt-sp-1);
    min-height: 28px; font-size: 12px; font-weight: 600; color: var(--pt-ink-3); cursor: pointer;
}
#plTodayHost .pl-today-routine-panel > summary::-webkit-details-marker { display: none; }
#plTodayHost .pl-today-routine-panel > summary i { font-size: 10px; transition: transform .15s ease; }
#plTodayHost .pl-today-routine-panel[open] > summary i { transform: rotate(180deg); }
#plTodayHost .pl-today-routine-steps { list-style: none; margin: var(--pt-sp-1) 0; padding: 0; display: flex; flex-direction: column; gap: 1px; }
#plTodayHost .pl-today-routine-step {
    flex: 1; min-width: 0; display: flex; align-items: center; gap: var(--pt-sp-2);
    min-height: 32px; border: 0; background: none; border-radius: 7px;
    padding: 0 var(--pt-sp-1); font: inherit; font-size: 12.5px;
    font-weight: 500; color: var(--pt-ink-2); text-align: start; cursor: pointer;
}
#plTodayHost .pl-today-routine-step:hover { background: var(--pt-surface-2); }
#plTodayHost .pl-today-routine-step i { color: var(--pt-ink-3); font-size: 12px; flex: none; }
#plTodayHost .pl-today-routine-steps li.is-done .pl-today-routine-step { color: var(--pt-ink-3); text-decoration: none; }
#plTodayHost .pl-today-routine-steps li.is-done .pl-today-routine-step i { color: var(--pt-ok); }
#plTodayHost .pl-today-routine-step-skip {
    width: 28px; height: 28px; border: 0; background: none;
    border-radius: 7px; color: var(--pt-ink-3); cursor: pointer; flex: none; font-size: 11px;
}
#plTodayHost .pl-today-routine-step-skip:hover { background: var(--pt-danger-soft); color: var(--pt-danger); }
#plTodayHost .pl-today-routine-form {
    display: flex; flex-wrap: wrap; align-items: center; gap: 6px;
    margin: var(--pt-sp-1) 0; padding: var(--pt-sp-1) var(--pt-sp-2);
    border: 1px solid var(--pt-line); border-radius: 8px; background: var(--pt-surface-2);
}
#plTodayHost .pl-today-routine-form input,
#plTodayHost .pl-today-routine-form select {
    min-height: 30px; border: 1px solid var(--pt-line-strong);
    border-radius: 7px; padding: 3px var(--pt-sp-2);
    font: inherit; font-size: 12px; color: var(--pt-ink); background: var(--pt-surface);
}
#plTodayHost .pl-today-routine-btn {
    display: inline-flex; align-items: center; gap: var(--pt-sp-1);
    min-height: 30px; border-radius: 999px; border: 1px solid var(--pt-line-strong);
    background: var(--pt-surface); color: var(--pt-ink-2);
    font: inherit; font-size: 12px; font-weight: 600; padding: 0 var(--pt-sp-2); cursor: pointer;
}
#plTodayHost .pl-today-routine-btn:hover { border-color: var(--pt-accent); color: var(--pt-accent); }

/* routines: neutral row, ring tick, one compact group per zone */
#plTodayHost .pl-today-routine-group { margin: 0; border: 0; }
#plTodayHost .pl-today-routine-group-sum {
    position: relative; display: flex; align-items: center; gap: var(--pt-sp-2);
    min-height: 40px; padding-inline-start: var(--pt-rail);
    list-style: none; cursor: pointer; border-bottom: 1px solid var(--pt-line);
    font-size: 13px; font-weight: 600; color: var(--pt-ink-2);
}
#plTodayHost .pl-today-routine-group-sum::-webkit-details-marker { display: none; }
#plTodayHost .pl-today-routine-group-ring {
    width: 16px; height: 16px; flex: none; border-radius: 50%;
    border: 2px solid var(--pt-accent); background: var(--pt-surface);
}
#plTodayHost .pl-today-routine-group-name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#plTodayHost .pl-today-routine-group-count { font-size: 12px; font-weight: 600; color: var(--pt-ink-3); font-variant-numeric: tabular-nums; }
#plTodayHost .pl-today-routine-group-sum > i { margin-inline-start: auto; font-size: 10px; color: var(--pt-ink-3); transition: transform .15s ease; }
#plTodayHost .pl-today-routine-group[open] > summary > i { transform: rotate(180deg); }
#plTodayHost .pl-today-routine-grid {
    display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: var(--pt-sp-3); padding-inline-start: var(--pt-rail);
}
#plTodayHost .pl-today-routine-grid .pl-today-row {
    padding-inline-start: 0; min-height: 40px; border-bottom: 1px solid var(--pt-line);
}
#plTodayHost .pl-today-routine-grid .pl-today-clock,
#plTodayHost .pl-today-routine-grid .pl-today-row::after { display: none; }
#plTodayHost .pl-today-routine-grid .pl-today-row:has(details[open]) { grid-column: 1 / -1; }
#plTodayHost .pl-today-routine-grid .pl-today-routine-panel { padding-inline-start: 0; }

/* bundles: one 60px closed row, members only when open, calm green when done */
#plTodayHost .pl-today-bundle { flex: 1 1 0; min-width: 0; order: 0; }
#plTodayHost .pl-today-bundle-sum {
    list-style: none; display: flex; align-items: center; gap: var(--pt-sp-2);
    min-height: var(--pt-bundle-h); cursor: pointer; padding: 0;
}
#plTodayHost .pl-today-bundle-sum::-webkit-details-marker { display: none; }
#plTodayHost .pl-today-bundle-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1px; }
#plTodayHost .pl-today-bundle-title {
    font-size: 14px; font-weight: 600; line-height: 1.5; color: var(--pt-ink);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
#plTodayHost .pl-today-bundle-meta {
    display: flex; align-items: center; gap: var(--pt-sp-1);
    font-size: 12px; font-weight: 500; color: var(--pt-ink-3); font-variant-numeric: tabular-nums;
}
#plTodayHost .pl-today-bundle-meta b { font-weight: 600; color: var(--pt-ink-2); }
#plTodayHost .pl-today-bundle-steps { display: flex; gap: 2px; width: 120px; height: 4px; flex: none; }
#plTodayHost .pl-today-bundle-steps i { flex: 1; border-radius: 2px; background: var(--pt-line-strong); }
#plTodayHost .pl-today-bundle-steps i.is-done { background: var(--pt-accent); }
#plTodayHost .pl-today-bundle-steps i.is-partial { background: color-mix(in srgb, var(--pt-accent) 45%, #fff); }
#plTodayHost .pl-today-bundle-chev { flex: none; font-size: 10px; color: var(--pt-ink-3); transition: transform .15s ease; }
#plTodayHost .pl-today-bundle[open] .pl-today-bundle-chev { transform: rotate(180deg); }
#plTodayHost .pl-today-bundle-body { padding: 0 0 var(--pt-sp-2); }
#plTodayHost .pl-today-member-list { list-style: none; margin: 0; padding: 0; }
#plTodayHost .pl-today-member {
    display: flex; align-items: center; gap: var(--pt-sp-2);
    width: 100%; min-height: var(--pt-member-h);
    border: 0; border-top: 1px solid var(--pt-line); background: none;
    padding: 0 var(--pt-sp-1); font: inherit; font-size: 13px; font-weight: 500;
    color: var(--pt-ink-2); text-align: start; cursor: pointer;
}
#plTodayHost .pl-today-member:hover { background: var(--pt-surface-2); }
#plTodayHost .pl-today-member-tick { flex: none; width: 20px; color: var(--pt-ink-3); display: grid; place-items: center; }
#plTodayHost .pl-today-member.is-done .pl-today-member-tick { color: var(--pt-ok); }
#plTodayHost .pl-today-member-title { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#plTodayHost .pl-today-member.is-done .pl-today-member-title { color: var(--pt-ink-3); }
#plTodayHost .pl-today-member-val { flex: none; font-size: 12px; font-weight: 500; color: var(--pt-ink-3); font-variant-numeric: tabular-nums; }
#plTodayHost .pl-today-member:disabled { cursor: default; opacity: .7; }
#plTodayHost .pl-today-bundle-foot { display: flex; gap: var(--pt-sp-2); flex-wrap: wrap; padding-top: var(--pt-sp-2); }
#plTodayHost .pl-today-bundle-btn {
    display: inline-flex; align-items: center; gap: 6px;
    min-height: 32px; border-radius: 8px; border: 1px solid var(--pt-line);
    background: var(--pt-surface); color: var(--pt-ink-2);
    font: inherit; font-size: 12px; font-weight: 600; padding: 0 var(--pt-sp-2); cursor: pointer;
}
#plTodayHost .pl-today-bundle-btn:hover { border-color: var(--pt-accent); color: var(--pt-accent); }
#plTodayHost .pl-today-bundle-btn.is-primary { background: var(--pt-accent); border-color: var(--pt-accent); color: #fff; }
#plTodayHost .pl-today-bundle.is-complete { background: var(--pt-ok-soft); border-radius: var(--pt-radius); }
#plTodayHost .pl-today-bundle.is-complete .pl-today-bundle-title { color: var(--pt-ok); }
#plTodayHost .pl-today-bundle.is-complete .pl-today-bundle-meta b { color: var(--pt-ok); }
#plTodayHost .pl-today-bundle.is-complete .pl-today-bundle-steps i.is-done { background: var(--pt-ok); }
#plTodayHost .pl-today-bundle-meta { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
#plTodayHost .pl-today-bundle-session {
    display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px;
    padding: 6px 0 8px; border-bottom: 1px solid var(--pt-line);
    font-size: 12px; font-weight: 500; color: var(--pt-ink-2);
}
#plTodayHost .pl-today-bundle-session span { display: inline-flex; align-items: center; gap: 4px; }
#plTodayHost .pl-today-bundle-session i { color: var(--pt-ink-3); }
#plTodayHost .pl-today-bundle-session p {
    flex-basis: 100%; margin: 2px 0 0; font-size: 12px; line-height: 1.6; color: var(--pt-ink-3);
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
#plTodayHost .pl-today-member.is-readonly { cursor: default; }
#plTodayHost .pl-today-member.is-readonly:hover { background: none; }
#plTodayHost .pl-today-member-val { max-width: 45%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

/* a closed native disclosure always hides its body, even when a class sets display */
#plTodayHost details:not([open]) > :not(summary) { display: none; }

/* one open thing at a time: the rest of the board steps back */
#plTodayHost .pl-today-row,
#plTodayHost .pl-today-routine-group-sum { transition: opacity .15s ease; }
#plTodayHost .pl-today:has(details[open]) .pl-today-row:not(:has(details[open])) { opacity: .55; }
#plTodayHost .pl-today-row.is-flash { animation: none; }

/* gaps: a quiet line, no card */
#plTodayHost .pl-today-gap {
    display: flex; align-items: center; gap: 6px;
    min-height: 26px; padding-inline-start: var(--pt-rail);
    color: var(--pt-ink-3); font-size: 11px; font-weight: 500;
}
#plTodayHost .pl-today-gap-line { flex: 1; border-top: 1px solid var(--pt-line); }
#plTodayHost .pl-today-gap-time,
#plTodayHost .pl-today-gap-min { font-variant-numeric: tabular-nums; }
#plTodayHost .pl-today-gap-btn {
    min-height: 24px; border-radius: 6px; border: 1px solid var(--pt-line);
    background: none; color: var(--pt-ink-2); font: inherit; font-size: 11px;
    font-weight: 500; padding: 0 var(--pt-sp-2); cursor: pointer;
}
#plTodayHost .pl-today-gap-btn:hover { border-color: var(--pt-accent); color: var(--pt-accent); }

/* unzoned group has no rail gutter */
#plTodayHost .pl-today-group.is-unzoned .pl-today-group-head,
#plTodayHost .pl-today-routines .pl-today-group-head { padding-inline-start: 0; }
#plTodayHost .pl-today-group.is-unzoned .pl-today-row,
#plTodayHost .pl-today-group.is-routines .pl-today-row { padding-inline-start: 0; }
#plTodayHost .pl-today-group.is-unzoned .pl-today-clock,
#plTodayHost .pl-today-group.is-routines .pl-today-clock { position: static; transform: none; width: auto; }
#plTodayHost .pl-today-group.is-unzoned .pl-today-row::after,
#plTodayHost .pl-today-group.is-routines .pl-today-row::after { display: none; }
#plTodayHost .pl-today-group.is-unzoned + .pl-today-group { margin-top: var(--pt-zone-gap); }
#plTodayHost .pl-today-group.is-unzoned .pl-today-group-head { border-top: 1px solid var(--pt-line); padding-top: var(--pt-sp-2); }

/* panels, queue and goal: one accent, no competing gradients */
#plTodayHost .pl-today-panel {
    margin: 0 0 var(--pt-sp-2); padding: var(--pt-sp-2) var(--pt-sp-3);
    border: 1px solid var(--pt-line); border-radius: var(--pt-radius);
    background: var(--pt-surface-2);
}
#plTodayHost .pl-today-panel-head { display: flex; align-items: center; gap: var(--pt-sp-2); margin-bottom: var(--pt-sp-1); font-size: 13px; font-weight: 700; color: var(--pt-ink); }
#plTodayHost .pl-today-panel-head button { margin-inline-start: auto; border: 0; background: none; color: var(--pt-ink-3); min-width: 28px; min-height: 28px; cursor: pointer; }
#plTodayHost .pl-today-goal { margin: 0; padding: 0; border: 0; background: none; }
#plTodayHost .pl-today-goal-head { font-size: 13px; font-weight: 600; color: var(--pt-ink); }
#plTodayHost .pl-today-goal-title { font-weight: 600; color: var(--pt-ink); }
#plTodayHost .pl-today-goal-bar { height: 4px; border-radius: 999px; background: var(--pt-line); margin: var(--pt-sp-2) 0; overflow: hidden; }
#plTodayHost .pl-today-goal-bar i { display: block; height: 100%; border-radius: 999px; background: var(--pt-accent); }
#plTodayHost .pl-today-goal-link { color: var(--pt-accent); background: none; border: 0; padding: 0; font-size: 12px; font-weight: 600; }
#plTodayHost .pl-today-goal-metrics { color: var(--pt-ink-2); font-size: 12px; }
#plTodayHost .pl-today-rest { background: var(--pt-surface-2); border: 1px solid var(--pt-line); color: var(--pt-ink-2); border-radius: 999px; padding: 0 var(--pt-sp-2); font-size: 11px; font-weight: 500; }
#plTodayHost .pl-today-queue { margin: 0; padding: 0; border: 0; background: none; color: var(--pt-ink-2); }
#plTodayHost .pl-today-queue-head { font-size: 13px; font-weight: 600; color: var(--pt-ink); padding: 0 0 var(--pt-sp-1); }
#plTodayHost .pl-today-queue-chip { background: var(--pt-surface); border: 1px solid var(--pt-line); color: var(--pt-ink-2); border-radius: 999px; font-size: 11px; font-weight: 500; padding: 0 var(--pt-sp-2); }
#plTodayHost .pl-today-queue-body button { border: 1px solid var(--pt-line); background: var(--pt-surface); color: var(--pt-accent); border-radius: 8px; min-height: 30px; font: inherit; font-size: 12px; font-weight: 600; padding: 0 var(--pt-sp-3); cursor: pointer; }
#plTodayHost .pl-today-queue-body button:hover { background: var(--pt-accent-soft); }

/* loading / error / empty */
#plTodayHost .pl-today-skel { min-height: 120px; border: 1px dashed var(--pt-line-strong); border-radius: var(--pt-radius); color: var(--pt-ink-3); font-size: 12px; font-weight: 500; }
#plTodayHost .pl-today-error { color: var(--pt-ink-3); font-size: 12px; font-weight: 500; }
#plTodayHost .pl-today-error button { border: 1px solid var(--pt-line); background: var(--pt-surface); color: var(--pt-accent); border-radius: 8px; font-weight: 600; }
#plTodayHost .pl-today-empty { border: 1px dashed var(--pt-line-strong); border-radius: var(--pt-radius); color: var(--pt-ink-3); }
#plTodayHost .pl-today-empty i { color: var(--pt-ink-3); }
#plTodayHost .pl-today-empty p { font-size: 12px; font-weight: 500; }
#plTodayHost .pl-today-empty-acts button { border: 1px solid var(--pt-line); background: var(--pt-surface); color: var(--pt-accent); border-radius: 8px; font-weight: 600; }

/* review sheet and toast share the same neutral surface */
#plTodayHost .pl-today-review-head { background: var(--pt-surface-2); border-bottom: 1px solid var(--pt-line); }
#plTodayHost .pl-today-review-head h2 { font-size: 14px; font-weight: 700; color: var(--pt-ink); }
#plTodayHost .pl-today-review-head > i { color: var(--pt-accent); }
#plTodayHost .pl-today-review-date { background: var(--pt-surface); border: 1px solid var(--pt-line); color: var(--pt-ink-3); }
#plTodayHost .pl-today-review-sheet { border-radius: var(--pt-radius); }
#plTodayHost .pl-today-review-sec { border: 1px solid var(--pt-line); border-radius: var(--pt-radius); background: var(--pt-surface-2); }
#plTodayHost .pl-today-review-sec h3 { font-size: 13px; font-weight: 700; color: var(--pt-ink); }
#plTodayHost .pl-today-review-sec h3 .n { background: var(--pt-surface); color: var(--pt-ink-2); border: 1px solid var(--pt-line); }
#plTodayHost .pl-today-review-foot .pl-today-review-save { background: var(--pt-accent); border-color: var(--pt-accent); }
#plTodayHost .pl-today-toast-in { background: var(--pt-ink); border-radius: var(--pt-radius); }

/* specificity repairs for the older layered rules */
#plTodayHost .pl-today-group.is-zone .pl-today-group-body.has-clock {
    display: flex; flex-direction: column; gap: 0; padding: 0;
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row {
    min-height: var(--pt-row-h); padding: var(--pt-sp-1) 0;
    padding-inline-start: var(--pt-rail); padding-inline-end: 0;
    border-radius: 0; background: transparent; gap: 0 var(--pt-sp-2);
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine { background: var(--pt-routine); }
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-bundle { padding-block: 0; }
#plTodayHost .pl-today-row.is-bundle.is-completed { background: transparent; }
#plTodayHost .pl-today-row .pl-today-title { font-size: 14px; font-weight: 600; line-height: 1.5; color: var(--pt-ink); }
#plTodayHost .pl-today-row .pl-today-sub { font-size: 12px; font-weight: 500; color: var(--pt-ink-3); }
#plTodayHost .pl-today-row .pl-today-chip { font-size: 11px; line-height: 17px; }
#plTodayHost .pl-today-row .pl-today-chips { margin: 0; gap: 4px; }
#plTodayHost .pl-today-group.is-unzoned .pl-today-group-body {
    display: flex; flex-direction: column; gap: 0; padding: 0;
}
#plTodayHost .pl-today-row.is-fallback .pl-today-state { color: var(--pt-ink-3); background: none; }
#plTodayHost .pl-today-act.is-icon { display: none; }
#plTodayHost .pl-today-fallback-bar {
    display: flex; align-items: center; gap: 6px;
    margin: 0 0 var(--pt-sp-2); padding: 4px var(--pt-sp-2);
    border: 1px solid var(--pt-line); border-radius: 8px;
    background: var(--pt-surface-2); color: var(--pt-ink-2);
    font-size: 11px; font-weight: 500;
}

#plTodayHost b,
#plTodayHost .pl-today-cmd-chip,
#plTodayHost .pl-today-group-range,
#plTodayHost .pl-today-group-done,
#plTodayHost .pl-today-clock,
#plTodayHost .pl-today-bundle-meta { font-variant-numeric: tabular-nums; }

/* phones: 16px rail, full-width rows, 44px touch targets, ⋯ is a sheet */
@media (max-width: 640px) {
    #plTodayHost .pl-today-body { padding: var(--pt-sp-2) var(--pt-sp-3) 20px; }
    #plTodayHost .pl-today-group.is-zone .pl-today-group-head,
    #plTodayHost .pl-today-row,
    #plTodayHost .pl-today-row.is-bundle,
    #plTodayHost .pl-today-row.is-routine,
    #plTodayHost .pl-today-row.is-time,
    #plTodayHost .pl-today-row.is-daylog,
    #plTodayHost .pl-today-row.is-completed,
    #plTodayHost .pl-today-routine-group-sum,
    #plTodayHost .pl-today-gap { padding-inline-start: var(--pt-rail-sm); }
    #plTodayHost .pl-today-group.is-zone .pl-today-group-head::before { inset-inline-start: 2px; }
    #plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone::before { inset-inline-start: var(--pt-rail-sm); }
    #plTodayHost .pl-today-railcol::before,
    #plTodayHost .pl-today-railcol::after { inset-inline-start: 5px; }
    #plTodayHost .pl-today-group-body.has-clock > .pl-today-row::after { inset-inline-start: 2px; }
    #plTodayHost .pl-today-clock { display: none; }
    #plTodayHost .pl-today-row { width: 100%; min-height: var(--pt-row-h-sm); padding-block: 4px; }
    #plTodayHost .pl-today-group-body.has-clock > .pl-today-row {
        min-height: var(--pt-row-h-sm); padding-inline-start: var(--pt-rail-sm);
    }
    #plTodayHost .pl-today-group-body.has-clock .pl-today-routine-grid .pl-today-row { padding-inline-start: 0; }
    #plTodayHost .pl-today-act.is-tick,
    #plTodayHost .pl-today-act.is-menu { width: 44px; height: 44px; min-width: 44px; }
    #plTodayHost .pl-today-act.is-start { height: 44px; min-height: 44px; }
    #plTodayHost .pl-today-member,
    #plTodayHost .pl-today-bundle-btn,
    #plTodayHost .pl-today-routine-btn,
    #plTodayHost .pl-today-routine-step,
    #plTodayHost .pl-today-routine-step-skip,
    #plTodayHost .pl-today-gap-btn { min-height: 44px; }
    #plTodayHost .pl-today-group-add {
        width: 44px; height: 44px; min-width: 44px;
        margin-block: -8px; margin-inline-end: -10px;
    }
    #plTodayHost .pl-today-routine-grid { grid-template-columns: 1fr; padding-inline-start: var(--pt-rail-sm); }
    #plTodayHost .pl-today-routine-panel { padding-inline-start: var(--pt-rail-sm); }
    #plTodayHost .pl-today-bundle-steps { width: 72px; }
    #plTodayHost .pl-today-bundle-sum { min-height: var(--pt-bundle-h); }
    #plTodayHost .pl-today-menu-list {
        position: fixed; inset-inline: 0; inset-block-end: 0; top: auto;
        min-width: 0; max-width: none; max-height: 70vh;
        border-radius: 16px 16px 0 0; border-bottom: 0;
        padding: var(--pt-sp-3) var(--pt-sp-3) calc(var(--pt-sp-3) + env(safe-area-inset-bottom, 0px));
        z-index: 1400; box-shadow: 0 -14px 40px -18px rgba(31, 36, 48, .45);
    }
    #plTodayHost .pl-today-menu-list button,
    #plTodayHost .pl-today-daybar-btn { min-height: 44px; font-size: 13px; }
    #plTodayHost .pl-today-menu > summary { position: relative; }
    #plTodayHost .pl-today-menu[open]::before {
        content: ''; position: fixed; inset: 0; z-index: 1399;
        background: rgba(31, 36, 48, .28);
    }
    #plTodayHost .pl-today-cmdchips { font-size: 12px; }
    #plTodayHost .pl-today-cmd-chip { min-height: 28px; font-size: 12px; padding: 0 var(--pt-sp-2); }
    #plTodayHost .pl-today-shell { border-inline: 0; border-radius: 0; }
    #plTodayHost .pl-today-head { padding-inline: 0; }
    #plTodayHost .pl-today-head-sub { display: none; }
    #plTodayHost .pl-today-closebar { inset-inline: 12px; bottom: 12px; }
}

/* ═══ V2: calmer timeline, one add button, soft free slots, routine cards ═ */
#plTodayHost {
    --pt-rail: 68px;
    --pt-rail-sm: 20px;
    --pt-routine-soft: color-mix(in srgb, var(--pt-accent) 4%, var(--pt-surface));
}

/* rail: a firmer hairline and a wider clock gutter */
#plTodayHost .pl-today-railcol::before {
    inset-inline-start: 9px; width: 2px; top: 18px; bottom: 18px; background: #e6e1f3;
}
#plTodayHost .pl-today-railcol::after { inset-inline-start: 9px; width: 2px; opacity: .4; }

/* zone header: ring node on the rail, time range in the gutter */
#plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone::before { inset-inline-start: var(--pt-rail); }
#plTodayHost .pl-today-group.is-zone .pl-today-group-head {
    position: relative; min-height: 34px; padding-block: 8px;
    padding-inline-start: var(--pt-rail); padding-inline-end: 0;
    gap: 8px; align-items: center; flex-wrap: nowrap; overflow: visible;
}
#plTodayHost .pl-today-group.is-zone .pl-today-group-head::before {
    inset-inline-start: 5px; top: 50%; width: 10px; height: 10px; margin-top: -5px;
    border-radius: 50%; background: var(--pt-surface);
    border: 2px solid color-mix(in srgb, var(--pt-accent) 70%, #fff);
    box-shadow: 0 0 0 3px var(--pt-surface); z-index: 2;
}
#plTodayHost .pl-today-group.is-zone.is-now .pl-today-group-head::before {
    background: var(--pt-ok); border-color: var(--pt-ok); box-shadow: 0 0 0 3px var(--pt-ok-soft);
}
#plTodayHost .pl-today-group.is-zone .pl-today-group-range {
    position: absolute; inset-inline-start: 0; top: 50%; transform: translateY(-50%);
    width: 58px; text-align: end; font-size: 10.5px; font-weight: 600;
    color: var(--pt-ink-3); letter-spacing: 0;
}
#plTodayHost .pl-today-group-range bdi { direction: ltr; unicode-bidi: isolate; }
#plTodayHost .pl-today-group.is-zone .pl-today-group-done::before { content: '·'; margin-inline-end: 6px; color: var(--pt-ink-3); }
#plTodayHost .pl-today-group.is-zone .pl-today-group-name { font-size: 13.5px; font-weight: 700; color: var(--pt-ink); }
#plTodayHost .pl-today-group.is-zone.is-now .pl-today-group-name { color: var(--pt-ok); }

/* empty zone: a quiet line with its free time */
#plTodayHost .pl-today-group.is-zone.is-empty .pl-today-group-head { min-height: 30px; padding-block: 5px; }
#plTodayHost .pl-today-group.is-zone.is-empty .pl-today-group-head::before {
    border-color: var(--pt-line-strong); background: var(--pt-surface);
}
#plTodayHost .pl-today-group.is-zone.is-empty .pl-today-group-name { font-weight: 600; color: var(--pt-ink-2); }
#plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone.is-empty::before { opacity: .7; }
#plTodayHost .pl-today-group-free { font-size: 11px; font-weight: 500; color: var(--pt-ink-3); white-space: nowrap; }

/* rows: clock on the rail column, small node on the rail */
#plTodayHost .pl-today-clock {
    inset-inline-start: 18px; width: 40px; font-size: 11.5px; font-weight: 600; color: var(--pt-ink-2);
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row::after {
    inset-inline-start: 7px; width: 6px; height: 6px; margin-top: -3px;
    background: var(--pt-line-strong); box-shadow: 0 0 0 2px var(--pt-surface);
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-in_progress::after,
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-partial::after { background: var(--pt-accent); }
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-time::after,
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-daylog::after { background: #d9b24c; }

/* free gaps: no button — one calm slot, click to log work with the hours prefilled */
#plTodayHost .pl-today-gap,
#plTodayHost .pl-today-group-body.has-clock > .pl-today-gap {
    position: relative; display: flex; align-items: center; gap: 8px;
    width: 100%; min-height: 38px; margin: 2px 0;
    padding-block: 6px; padding-inline-end: 10px; padding-inline-start: var(--pt-rail);
    border: 1px dashed var(--pt-line-strong); border-radius: 10px;
    background: var(--pt-surface-2); color: var(--pt-ink-3);
    font: inherit; font-size: 12px; font-weight: 500; text-align: start;
    cursor: pointer; transition: background-color .15s ease, border-color .15s ease, color .15s ease;
}
#plTodayHost .pl-today-gap:hover {
    background: var(--pt-accent-soft);
    border-color: color-mix(in srgb, var(--pt-accent) 35%, #fff);
    color: var(--pt-ink-2);
}
#plTodayHost .pl-today-gap:focus-visible { outline: 2px solid var(--pt-accent); outline-offset: 2px; }
#plTodayHost .pl-today-gap[hidden] { display: none !important; }
#plTodayHost .pl-today-gap-time {
    position: absolute; inset-inline-start: 0; top: 50%; transform: translateY(-50%);
    width: 58px; text-align: end; font-size: 10.5px; font-weight: 600;
    color: var(--pt-ink-3); font-variant-numeric: tabular-nums; direction: ltr;
}
#plTodayHost .pl-today-gap-free { font-weight: 600; color: var(--pt-ink-2); }
#plTodayHost .pl-today-gap-min { font-variant-numeric: tabular-nums; }
#plTodayHost .pl-today-gap-min::before { content: '·'; margin-inline-end: 6px; color: var(--pt-line-strong); }
#plTodayHost .pl-today-gap-cta {
    margin-inline-start: auto; display: inline-flex; align-items: center; gap: 4px;
    font-size: 11px; font-weight: 600; color: var(--pt-accent);
    opacity: 0; transition: opacity .15s ease;
}
#plTodayHost .pl-today-gap-cta i { font-size: 10.5px; }
#plTodayHost .pl-today-gap:hover .pl-today-gap-cta,
#plTodayHost .pl-today-gap:focus-visible .pl-today-gap-cta { opacity: 1; }
@media (hover: none) { #plTodayHost .pl-today-gap-cta { opacity: .85; } }
#plTodayHost .pl-today-group-body.has-clock > .pl-today-gap::after {
    content: ''; position: absolute; inset-inline-start: 8px; top: 50%; width: 4px; height: 4px;
    margin-top: -2px; border-radius: 50%; border: 1.5px dashed var(--pt-line-strong);
    background: var(--pt-surface); transform: none;
}

/* routines: always visible cards with their own identity (ideas from pl-routine-row) */
#plTodayHost .pl-today-routine-strip {
    display: flex; flex-direction: column; gap: 8px;
    padding: 2px 0 10px; padding-inline-start: var(--pt-rail);
}
#plTodayHost .pl-today-group.is-unzoned .pl-today-routine-strip { padding-inline-start: 0; }
#plTodayHost .pl-today-routine-strip .pl-today-row.is-routine {
    position: relative; margin: 0; min-height: 46px; align-items: center; gap: 6px;
    padding-block: 7px; padding-inline-end: 8px; padding-inline-start: 12px;
    border: 1px solid color-mix(in srgb, var(--pt-accent) 16%, var(--pt-line));
    border-inline-start: 3px solid color-mix(in srgb, var(--pt-accent) 70%, #fff);
    border-radius: 12px; background: var(--pt-routine-soft);
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine {
    position: relative; margin-inline-start: var(--pt-rail); margin-block: 2px;
    min-height: 46px; align-items: center; gap: 6px;
    padding-block: 8px; padding-inline-end: 8px; padding-inline-start: 12px;
    border: 1px solid color-mix(in srgb, var(--pt-accent) 16%, var(--pt-line));
    border-inline-start: 3px solid color-mix(in srgb, var(--pt-accent) 70%, #fff);
    border-radius: 12px; background: var(--pt-routine-soft);
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine .pl-today-clock {
    inset-inline-start: calc(18px - var(--pt-rail));
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine::after {
    inset-inline-start: calc(7px - var(--pt-rail)); border-radius: 50%;
    background: color-mix(in srgb, var(--pt-accent) 70%, #fff);
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine.is-completed::after { background: var(--pt-ok); }
#plTodayHost .pl-today-row.is-routine:hover { background: color-mix(in srgb, var(--pt-accent) 7%, var(--pt-surface)); }
#plTodayHost .pl-today-row.is-routine .pl-today-title { font-weight: 600; }
#plTodayHost .pl-today-routine-strip .pl-today-routine-slot { flex-basis: 100%; width: 100%; }

/* routines in the timeline reuse the full routine card of the routines box */
#plTodayHost .pl-today-row.is-routine-card {
    display: block; padding: 0; min-height: 0; margin-block: 2px;
    background: none; border: 0; border-radius: 0;
}
#plTodayHost .pl-today-row.is-routine-card:hover,
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine-card:hover { background: none; }
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine-card {
    margin-inline-start: var(--pt-rail); padding: 0; gap: 0; align-items: stretch;
    border: 0; border-radius: 0; background: none;
}
#plTodayHost .pl-today-routine-strip .pl-today-row.is-routine-card {
    margin: 0; padding: 0; min-height: 0; border: 0; border-radius: 0; background: none;
}
#plTodayHost .pl-today-row.is-routine-card .pl-task.pl-routine {
    margin: 0; width: 100%; box-sizing: border-box;
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine-card::after { top: 18px; }
@media (max-width: 640px) {
    #plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine-card { margin-inline-start: var(--pt-rail-sm); }
}

/* routine actions: ring tick, round ✗, tomorrow pill, details chevron */
#plTodayHost .pl-today-act.is-routine-skip {
    order: 0; width: 24px; min-width: 24px; height: 24px; padding: 0;
    border: 1px solid var(--pt-line-strong); border-radius: 50%;
    background: var(--pt-surface); color: var(--pt-ink-3); font-size: 10px;
}
#plTodayHost .pl-today-act.is-routine-skip:hover {
    border-color: #e3b7bf; background: var(--pt-danger-soft); color: var(--pt-danger);
}
#plTodayHost .pl-today-act.is-routine-skip.is-on { background: var(--pt-danger-soft); border-color: var(--pt-danger); color: var(--pt-danger); }
#plTodayHost .pl-today-act.is-routine-postpone {
    order: 0; height: 24px; min-height: 24px; padding: 0 8px; gap: 2px;
    border: 1px solid color-mix(in srgb, var(--pt-accent) 22%, #fff);
    border-radius: 999px; background: var(--pt-accent-soft); color: var(--pt-accent);
}
#plTodayHost .pl-today-act.is-routine-postpone .pl-today-act-label { font-size: 11px; font-weight: 600; }
#plTodayHost .pl-today-act.is-routine-postpone i { font-size: 13px; }
#plTodayHost .pl-today-act.is-expand {
    order: 0; width: 26px; min-width: 26px; height: 26px; padding: 0; color: var(--pt-ink-3);
}
#plTodayHost .pl-today-act.is-expand:hover { background: var(--pt-accent-soft); color: var(--pt-accent); }

/* desktop: the ⋯ door appears on row hover or focus */
@media (hover: hover) and (pointer: fine) {
    #plTodayHost .pl-today-row:not(.is-routine) .pl-today-act.is-menu {
        opacity: 0; transition: opacity .15s ease, background-color .15s ease, color .15s ease;
    }
    #plTodayHost .pl-today-row:not(.is-routine):hover .pl-today-act.is-menu,
    #plTodayHost .pl-today-row:not(.is-routine):focus-within .pl-today-act.is-menu,
    #plTodayHost .pl-today-row:not(.is-routine) .pl-today-menu[open] > .pl-today-act.is-menu { opacity: 1; }
}

@media (max-width: 640px) {
    #plTodayHost .pl-today-group.is-zone .pl-today-group-head {
        padding-inline-start: var(--pt-rail-sm); min-height: 32px; padding-block: 6px;
    }
    #plTodayHost .pl-today-group.is-zone .pl-today-group-head::before {
        inset-inline-start: 2px; width: 9px; height: 9px; margin-top: -4.5px;
    }
    #plTodayHost .pl-today-group.is-zone .pl-today-group-range {
        position: static; transform: none; width: auto; text-align: start;
        font-size: 11px; color: var(--pt-ink-3);
    }
    #plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone::before { inset-inline-start: var(--pt-rail-sm); }
    #plTodayHost .pl-today-railcol::before, #plTodayHost .pl-today-railcol::after { inset-inline-start: 5px; }
    #plTodayHost .pl-today-gap,
    #plTodayHost .pl-today-group-body.has-clock > .pl-today-gap {
        min-height: 44px; padding-inline-start: var(--pt-rail-sm);
    }
    #plTodayHost .pl-today-gap-time { display: none; }
    #plTodayHost .pl-today-group-body.has-clock > .pl-today-gap::after { inset-inline-start: 2px; }
    #plTodayHost .pl-today-routine-strip { padding-inline-start: var(--pt-rail-sm); gap: 6px; }
    #plTodayHost .pl-today-group.is-unzoned .pl-today-routine-strip { padding-inline-start: 0; }
    #plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine {
        margin-inline-start: var(--pt-rail-sm); padding-inline-start: 10px;
    }
    #plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine::after {
        inset-inline-start: calc(2px - var(--pt-rail-sm));
    }
    #plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-routine .pl-today-clock { display: none; }
    #plTodayHost .pl-today-routine-strip .pl-today-row.is-routine { padding-inline-start: 10px; }
}

/* ═══ V3: zone meter, row overlap marks, 2-line titles ═══════════ */
/* the old floating clock over rows is gone; the now zone keeps its green header */
#plTodayHost .pl-today-nowmark { display: none !important; }

/* zone capacity meter in the header */
#plTodayHost .pl-today-group.is-zone .pl-today-group-meter {
    display: block; flex: 0 1 88px; width: 88px; max-width: 88px; min-width: 36px; padding: 0;
    margin-inline-start: auto;
}
#plTodayHost .pl-today-group.is-zone .pl-today-group-bar {
    display: block; position: relative; height: 4px; border-radius: 999px;
    background: var(--pt-line); overflow: hidden;
}
#plTodayHost .pl-today-group.is-zone .pl-today-group-bar i {
    position: static; display: block; height: 100%; border-radius: 999px;
    background: var(--pt-accent); opacity: .7;
}
#plTodayHost .pl-today-group.is-now .pl-today-group-bar i { background: var(--pt-ok); opacity: .8; }
#plTodayHost .pl-today-group.is-full .pl-today-group-bar i { background: var(--pt-ok); opacity: .85; }

/* overlap: mark the two rows, no banner */
#plTodayHost .pl-today-row.is-overlap { background: color-mix(in srgb, #f59e0b 5%, var(--pt-surface)); }
#plTodayHost .pl-today-row.is-overlap:hover { background: color-mix(in srgb, #f59e0b 9%, var(--pt-surface)); }
#plTodayHost .pl-today-row.is-overlap .pl-today-title::after {
    content: ' ⚠'; color: #b45309; font-size: 11px; font-weight: 700;
}

/* long titles: two calm lines, full text in the tooltip */
#plTodayHost .pl-today-row .pl-today-title {
    white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
    overflow: hidden; line-height: 1.45;
}

/* short gaps: a thin quiet notch, no text and no button */
#plTodayHost .pl-today-gap-notch { display: block; position: relative; height: 10px; }
#plTodayHost .pl-today-gap-notch::before {
    content: ''; position: absolute; inset-inline-start: var(--pt-rail); inset-inline-end: 0;
    top: 50%; height: 1px; opacity: .65;
    background: repeating-linear-gradient(90deg, var(--pt-line-strong) 0 4px, transparent 4px 8px);
}
#plTodayHost .pl-today-gap-notch::after {
    content: ''; position: absolute; inset-inline-start: 8px; top: 50%; width: 4px; height: 4px;
    margin-top: -2px; border-radius: 50%; background: var(--pt-line-strong);
}

/* drag: a clear insert line between rows */
#plTodayHost .pl-today-row.is-drop-before { box-shadow: 0 -2px 0 0 var(--pt-accent); }
#plTodayHost .pl-today-row.is-drop-after { box-shadow: 0 2px 0 0 var(--pt-accent); }

/* small feedback: the tick pops when a row becomes done */
@keyframes pltTickPop {
    0% { transform: scale(.55); opacity: .4; }
    60% { transform: scale(1.18); opacity: 1; }
    100% { transform: scale(1); opacity: 1; }
}
#plTodayHost .pl-today-act.is-tick.is-on i { animation: pltTickPop .22s ease-out; }
#plTodayHost .pl-today-row { transition: background-color .15s ease; }

@media (max-width: 640px) {
    #plTodayHost .pl-today-group.is-zone .pl-today-group-meter { display: none; }
    #plTodayHost .pl-today-gap-notch::before { inset-inline-start: var(--pt-rail-sm); }
    #plTodayHost .pl-today-gap-notch::after { inset-inline-start: 2px; }
}

/* ═══ V4: calm surfaces, clear hierarchy, tidy cards ═══════════ */
#plTodayHost {
    --pt-line: #eae8f2;
    --pt-line-strong: #dcd9e8;
    --pt-surface-2: #f8f8fb;
    --pt-ink: #232838;
    --pt-ink-2: #5b6170;
    --pt-ink-3: #989eac;
    --pt-accent: #4f5bd5;
    --pt-accent-soft: #eef0ff;
    --pt-radius: 14px;
}
#plTodayHost button:focus-visible,
#plTodayHost a:focus-visible,
#plTodayHost summary:focus-visible { outline: 2px solid var(--pt-accent); outline-offset: 2px; border-radius: 8px; }

/* shell + header */
#plTodayHost .pl-today-shell {
    border: 1px solid #e6e3f0; border-radius: 16px; background: #fff;
    box-shadow: 0 18px 40px -34px rgba(31, 36, 48, .45);
}
#plTodayHost .pl-today-head {
    gap: 10px; padding: 12px 16px;
    background: linear-gradient(180deg, #fcfbff 0%, #f7f6fc 100%);
    border-bottom: 1px solid #eeecf5; border-radius: 16px 16px 0 0;
}
#plTodayHost .pl-today-head > i { color: var(--pt-accent); font-size: 15px; }
#plTodayHost .pl-today-head-title { font-size: 14.5px; font-weight: 800; color: #1f2430; letter-spacing: -.01em; }
#plTodayHost .pl-today-head-sub { font-size: 11.5px; font-weight: 600; color: var(--pt-ink-3); }
#plTodayHost .pl-today-count {
    min-width: 26px; height: 24px; padding: 0 9px; border-radius: 999px;
    border: 1px solid #e0e3ff; background: #eef0ff; color: var(--pt-accent);
    font-size: 12px; font-weight: 700;
}
#plTodayHost .pl-today-add {
    width: 32px; height: 32px; border-radius: 9px;
    border: 1px solid #e6e3f0; background: #fff; color: var(--pt-ink-2);
    font-size: 13px;
}
#plTodayHost .pl-today-add:hover { background: var(--pt-accent-soft); border-color: #d3d7fa; color: var(--pt-accent); }
#plTodayHost .pl-today-body { padding: 12px 16px 16px; }

/* command chips: one row of quiet pills */
#plTodayHost .pl-today-cmdbar { margin-bottom: 12px; }
#plTodayHost .pl-today-cmdchips { gap: 6px; overflow-x: auto; }
#plTodayHost .pl-today-cmd-chip {
    min-height: 26px; padding: 0 10px; border-radius: 999px;
    border: 1px solid var(--pt-line); background: var(--pt-surface-2);
    color: var(--pt-ink-2); font-size: 12px; font-weight: 500;
}
#plTodayHost .pl-today-cmd-chip b { font-weight: 700; color: var(--pt-ink); }
#plTodayHost .pl-today-cmd-chip.is-pct {
    margin-inline-start: auto; border-color: transparent;
    background: var(--pt-accent-soft); color: var(--pt-accent); font-weight: 700;
}
#plTodayHost .pl-today-cmd-chip.is-decision { border-color: #f1e4e7; background: #fdf6f7; color: #a15968; }
#plTodayHost button.pl-today-cmd-chip:hover {
    background: var(--pt-accent-soft); border-color: #d8dcf8; color: var(--pt-accent);
}

/* zone header: name, time, done, thin meter */
#plTodayHost .pl-today-group.is-zone + .pl-today-group.is-zone { margin-top: 18px; }
#plTodayHost .pl-today-group.is-zone .pl-today-group-head { min-height: 32px; padding-block: 2px; gap: 8px; }
#plTodayHost .pl-today-group.is-zone .pl-today-group-name { font-size: 13.5px; font-weight: 700; color: #252a38; }
#plTodayHost .pl-today-group.is-zone .pl-today-group-done { font-size: 11.5px; font-weight: 600; color: var(--pt-ink-3); }
#plTodayHost .pl-today-group.is-zone .pl-today-group-done::before { color: #d5d3e0; margin-inline-end: 5px; }
#plTodayHost .pl-today-group.is-zone .pl-today-group-range {
    position: static; transform: none; inset: auto; width: auto; max-width: none;
    text-align: start; flex: none; white-space: nowrap;
    font-size: 11.5px; font-weight: 600; color: #8e93a2;
}
#plTodayHost .pl-today-group-names { gap: 6px; overflow: visible; }
#plTodayHost .pl-today-group-range + .pl-today-group-done::before { margin-inline-start: 0; }
#plTodayHost .pl-today-group.is-zone .pl-today-group-meter {
    flex: 0 0 96px; width: 96px; max-width: 96px; min-width: 36px; padding: 0;
}
#plTodayHost .pl-today-group.is-zone .pl-today-group-bar { height: 4px; border-radius: 999px; background: #eceaf4; }
#plTodayHost .pl-today-group.is-zone .pl-today-group-bar i {
    border-radius: 999px; background: linear-gradient(90deg, #8f97e8, var(--pt-accent)); opacity: .9;
}
#plTodayHost .pl-today-group.is-now .pl-today-group-bar i { background: linear-gradient(90deg, #6ed3a1, #15803d); opacity: .85; }
#plTodayHost .pl-today-group.is-full .pl-today-group-bar i { background: linear-gradient(90deg, #6ed3a1, #15803d); opacity: .9; }

/* rows: even rhythm, softer type, rounded bits */
#plTodayHost .pl-today-row,
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row {
    min-height: 50px; padding-block: 6px; gap: 0 8px;
    border-bottom: 1px solid #eeecf5;
}
#plTodayHost .pl-today-row:hover { background: #fafafd; }
#plTodayHost .pl-today-row .pl-today-title { font-size: 13.5px; font-weight: 600; color: #252a38; line-height: 1.5; }
#plTodayHost .pl-today-row .pl-today-sub { font-size: 11.5px; font-weight: 500; color: var(--pt-ink-3); }
#plTodayHost .pl-today-row .pl-today-chip {
    padding: 0 8px; border-radius: 999px; border-color: #eceaf4;
    background: #f6f6fa; color: var(--pt-ink-2); font-size: 11px; line-height: 18px;
}
#plTodayHost .pl-today-row.is-completed .pl-today-title { color: var(--pt-ink-3); text-decoration: none; }
#plTodayHost .pl-today-clock { font-size: 11.5px; font-weight: 600; color: var(--pt-ink-3); }
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row::after {
    width: 7px; height: 7px; margin-top: -3.5px;
    background: #dcd9e8; box-shadow: 0 0 0 3px #fff;
}
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.is-completed::after { background: var(--pt-ok); }
#plTodayHost .pl-today-group.is-unzoned .pl-today-group-head {
    border-top: 1px dashed var(--pt-line); padding-top: 10px;
}
#plTodayHost .pl-today-group.is-unzoned .pl-today-group-name { font-size: 13px; font-weight: 700; color: var(--pt-ink-2); }

/* actions: one round tick, one quiet dots button */
#plTodayHost .pl-today-act.is-tick { width: 30px; height: 30px; min-width: 30px; }
#plTodayHost .pl-today-act.is-box {
    border: 1.5px solid #d8d6e4; border-radius: 9px; background: #fff; color: var(--pt-ok);
}
#plTodayHost .pl-today-act.is-box:hover { border-color: var(--pt-accent); background: #f5f6ff; }
#plTodayHost .pl-today-act.is-box.is-on { border-color: var(--pt-ok); background: var(--pt-ok-soft); }
#plTodayHost .pl-today-act.is-menu {
    width: 30px; min-width: 30px; border: 1px solid transparent; border-radius: 9px;
    background: transparent; color: #a6abb8;
}
#plTodayHost .pl-today-act.is-menu:hover { background: #f1f2f8; color: var(--pt-accent); }
#plTodayHost .pl-today-menu[open] > summary { background: var(--pt-accent-soft); color: var(--pt-accent); }

/* bundle box: icon tile, clear title, grouped members, one primary button */
#plTodayHost .pl-today-row.is-bundle { padding-block: 2px; }
#plTodayHost .pl-today-bundle-sum { min-height: 60px; gap: 10px; }
#plTodayHost .pl-today-row.is-bundle .pl-today-kindmark {
    width: 28px; height: 28px; flex: none; display: grid; place-items: center;
    border-radius: 9px; background: #f0f1ff; font-size: 15px; line-height: 1;
}
#plTodayHost .pl-today-bundle-title { font-size: 13.5px; font-weight: 700; color: #252a38; }
#plTodayHost .pl-today-bundle-meta { font-size: 11.5px; font-weight: 500; color: var(--pt-ink-3); }
#plTodayHost .pl-today-bundle-meta b { font-weight: 600; color: var(--pt-ink-2); }
#plTodayHost .pl-today-bundle-steps { width: 96px; height: 4px; gap: 3px; }
#plTodayHost .pl-today-bundle-steps i { border-radius: 999px; background: #e6e4f0; }
#plTodayHost .pl-today-bundle-steps i.is-done { background: var(--pt-accent); }
#plTodayHost .pl-today-bundle-steps i.is-partial { background: #b3b9f0; }
#plTodayHost .pl-today-bundle-chev {
    width: 24px; height: 24px; display: grid; place-items: center; flex: none;
    border-radius: 7px; color: #a6abb8; font-size: 11px; transition: transform .15s ease, background-color .15s ease, color .15s ease;
}
#plTodayHost .pl-today-bundle[open] .pl-today-bundle-chev { background: var(--pt-accent-soft); color: var(--pt-accent); }
#plTodayHost .pl-today-bundle-body { margin-inline-start: 38px; padding: 4px 0 10px; }
#plTodayHost .pl-today-member-list {
    border: 1px solid #eeecf5; border-radius: 10px; overflow: hidden; background: #fbfbfe;
}
#plTodayHost .pl-today-member { min-height: 40px; padding: 0 10px; border-top: 1px solid #eeecf5; font-size: 12.5px; }
#plTodayHost .pl-today-member:first-child { border-top: 0; }
#plTodayHost .pl-today-member:hover { background: #f3f4ff; }
#plTodayHost .pl-today-member-tick { width: 18px; color: #b1b6c4; }
#plTodayHost .pl-today-member.is-done .pl-today-member-tick { color: var(--pt-ok); }
#plTodayHost .pl-today-member.is-done .pl-today-member-title { color: var(--pt-ink-3); text-decoration: line-through; text-decoration-color: #c7e7d1; }
#plTodayHost .pl-today-member-val { font-size: 11.5px; font-weight: 500; color: var(--pt-ink-3); }
#plTodayHost .pl-today-bundle-foot { padding-top: 8px; }
#plTodayHost .pl-today-bundle-btn {
    min-height: 36px; padding: 0 14px; border-radius: 9px;
    border: 1px solid #e2e0ec; background: #fff; color: var(--pt-ink-2);
    font-size: 12.5px; font-weight: 600;
}
#plTodayHost .pl-today-bundle-btn:hover { border-color: #bfc4ea; background: #f6f7ff; color: var(--pt-accent); }
#plTodayHost .pl-today-bundle-btn.is-primary {
    background: var(--pt-accent); border-color: var(--pt-accent); color: #fff;
    box-shadow: 0 8px 18px -12px rgba(79, 91, 213, .85);
}
#plTodayHost .pl-today-bundle-btn.is-primary:hover { background: #424dbf; border-color: #424dbf; color: #fff; }
#plTodayHost .pl-today-bundle-session {
    padding: 8px 10px; margin-bottom: 8px; border: 1px solid #eeecf5; border-radius: 10px;
    background: #fbfbfe; border-bottom: 1px solid #eeecf5; font-size: 11.5px; color: var(--pt-ink-2);
}
#plTodayHost .pl-today-bundle.is-complete { background: #f3fbf6; border-radius: 12px; }
#plTodayHost .pl-today-bundle.is-complete .pl-today-bundle-title { color: var(--pt-ok); }
#plTodayHost .pl-today-bundle.is-complete .pl-today-bundle-meta b { color: var(--pt-ok); }
#plTodayHost .pl-today-bundle.is-complete .pl-today-bundle-steps i.is-done { background: var(--pt-ok); }
#plTodayHost .pl-today-bundle.is-complete .pl-today-kindmark { background: var(--pt-ok-soft); }

/* free slot */
#plTodayHost .pl-today-gap,
#plTodayHost .pl-today-group-body.has-clock > .pl-today-gap {
    min-height: 40px; margin: 2px 0 4px; border-style: dashed;
    border-color: #dcd9e8; border-radius: 10px; background: #fafafd; color: var(--pt-ink-3);
}
#plTodayHost .pl-today-gap:hover { background: #f5f6ff; border-color: #c3c8ee; color: var(--pt-ink-2); }
#plTodayHost .pl-today-gap-time { font-size: 11px; font-weight: 600; color: var(--pt-ink-3); }
#plTodayHost .pl-today-gap-free { font-weight: 600; color: var(--pt-ink-2); }
#plTodayHost .pl-today-gap-min { font-size: 11.5px; }
#plTodayHost .pl-today-gap-min::before { color: #d9d7e6; }
#plTodayHost .pl-today-gap-cta { color: var(--pt-accent); font-weight: 600; }

/* phones: same rhythm, tighter insets */
@media (max-width: 640px) {
    #plTodayHost .pl-today-head,
    #plTodayHost .pl-today-body { padding-inline: 12px; }
    #plTodayHost .pl-today-railcol { padding-inline-start: var(--pt-rail-sm); }
    #plTodayHost .pl-today-group.is-zone .pl-today-group-head,
    #plTodayHost .pl-today-row,
    #plTodayHost .pl-today-group-body.has-clock > .pl-today-row,
    #plTodayHost .pl-today-gap,
    #plTodayHost .pl-today-group-body.has-clock > .pl-today-gap {
        padding-inline-start: var(--pt-rail-sm);
    }
    #plTodayHost .pl-today-bundle-body { margin-inline-start: 0; }
    #plTodayHost .pl-today-bundle-steps { width: 56px; }
    #plTodayHost .pl-today-bundle-sum { gap: 8px; }
    #plTodayHost .pl-today-row.is-bundle .pl-today-kindmark { width: 24px; height: 24px; font-size: 13px; }
    #plTodayHost .pl-today-bundle-btn { min-height: 40px; }
    #plTodayHost .pl-today-group.is-zone .pl-today-group-range { font-size: 11px; }
    #plTodayHost .pl-today-cmdbar { margin-bottom: 10px; }
}

/* ═══ V5: instant board skeleton + staged zone reveal ══════════ */
#plTodayHost .pl-today-sr {
    position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
    overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0;
}
#plTodayHost .pl-today-skelboard { display: flex; flex-direction: column; gap: 14px; padding: 2px 0 4px; min-height: 220px; }
#plTodayHost .pl-skel-chips { display: flex; gap: 6px; align-items: center; }
#plTodayHost .pl-skel-chips i {
    display: block; height: 26px; border-radius: 999px;
    background: linear-gradient(90deg, #f3f1fa 0%, #e9e6f4 50%, #f3f1fa 100%);
    background-size: 200% 100%; animation: pltSkel 1.3s linear infinite;
}
#plTodayHost .pl-skel-chips i.is-pct { margin-inline-start: auto; }
#plTodayHost .pl-skel-zone { display: flex; flex-direction: column; padding-inline-start: var(--pt-rail); }
#plTodayHost .pl-skel-head { display: flex; align-items: center; gap: 8px; min-height: 32px; margin-bottom: 2px; }
#plTodayHost .pl-skel-head i,
#plTodayHost .pl-skel-row i {
    display: block; flex: none; border-radius: 999px;
    background: linear-gradient(90deg, #f3f1fa 0%, #e9e6f4 50%, #f3f1fa 100%);
    background-size: 200% 100%; animation: pltSkel 1.3s linear infinite;
}
#plTodayHost .pl-skel-head i.is-dot {
    width: 9px; height: 9px; border-radius: 50%; background: #e4e1f0; animation: none;
}
#plTodayHost .pl-skel-head i.is-name { height: 13px; }
#plTodayHost .pl-skel-head i.is-time { height: 10px; opacity: .75; }
#plTodayHost .pl-skel-head i.is-meter {
    margin-inline-start: auto; width: 96px; height: 4px; background: #eeecf5; animation: none;
}
#plTodayHost .pl-skel-row {
    display: flex; align-items: center; gap: 10px; min-height: 46px;
    border-bottom: 1px solid #f2f1f7;
}
#plTodayHost .pl-skel-row:last-child { border-bottom: 0; }
#plTodayHost .pl-skel-row i.is-tick { width: 28px; height: 28px; border-radius: 9px; }
#plTodayHost .pl-skel-row i.is-line { height: 12px; }

@keyframes pltZoneIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
#plTodayHost .pl-today-part > .pl-today-railcol > .pl-today-group.is-zone,
#plTodayHost .pl-today-part > .pl-today-group.is-unzoned {
    /* No fill-mode: a lasting transform/opacity effect creates a stacking
       context that traps open menus and modals under later boxes. */
    animation: pltZoneIn .26s ease; animation-delay: calc(var(--zi, 0) * 45ms);
}

@media (max-width: 640px) {
    #plTodayHost .pl-skel-zone { padding-inline-start: var(--pt-rail-sm); }
    #plTodayHost .pl-skel-head i.is-meter { display: none; }
    #plTodayHost .pl-today-skelboard { gap: 12px; }
}

/* ═══ V6: modal forms + safe menu layering ═════════════════════ */
#plTodayHost .pl-today-row:has(.pl-today-menu[open]) { z-index: 50; }
#plTodayHost .pl-today-menu[open] { z-index: 1451; }
#plTodayHost .pl-today-menu-list { z-index: 1450; }
#plTodayHost .pl-today-modal-backdrop {
    position: fixed; inset: 0; z-index: 1490;
    background: rgba(15, 23, 42, .42); backdrop-filter: blur(2px);
}
#plTodayHost .pl-today-modal-backdrop[hidden] { display: none; }
#plTodayHost .pl-today-form:not([hidden]) {
    position: fixed; z-index: 1500; inset: 0; margin: auto;
    width: min(440px, calc(100vw - 24px)); height: max-content; max-height: min(82vh, 600px);
    overflow: auto; padding: 14px;
    border: 1px solid var(--pt-line, #eae8f2); border-radius: 16px;
    background: #fff; box-shadow: 0 24px 60px -20px rgba(15, 23, 42, .5);
}
#plTodayHost .pl-today-form-head {
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
    margin-bottom: 10px; font-size: 13px; font-weight: 700; color: var(--pt-ink, #232838);
}
#plTodayHost .pl-today-form-head button {
    width: 28px; height: 28px; border: 0; background: none; border-radius: 8px;
    color: var(--pt-ink-3, #989eac); font-size: 13px; cursor: pointer;
}
#plTodayHost .pl-today-form-head button:hover { background: var(--pt-surface-2, #f8f8fb); color: var(--pt-ink, #232838); }
#plTodayHost .pl-today-form:not([hidden]) .pl-today-form-grid { flex-direction: column; gap: 10px; }
#plTodayHost .pl-today-form:not([hidden]) label { font-size: 11.5px; }
#plTodayHost .pl-today-form:not([hidden]) input,
#plTodayHost .pl-today-form:not([hidden]) select { min-height: 40px; font-size: 13px; }
#plTodayHost .pl-today-form:not([hidden]) .pl-today-form-foot { margin-top: 14px; }
#plTodayHost .pl-today-form:not([hidden]) .pl-today-form-foot button { min-height: 38px; }
@media (max-width: 640px) {
    #plTodayHost .pl-today-form:not([hidden]) {
        top: auto; bottom: 0; left: 0; right: 0; margin: 0; height: auto;
        width: 100%; max-width: 100%; max-height: 86vh;
        border-radius: 16px 16px 0 0;
        padding: 14px 14px calc(14px + env(safe-area-inset-bottom, 0px));
    }
}

/* ═══ V7: project identity on task rows ═════════════════════════ */
#plTodayHost .pl-today-proj {
    display: inline-flex; align-items: center; gap: 4px; max-width: 100%;
    padding: 1px 8px 1px 7px; border-radius: 999px;
    font-size: 10.8px; font-weight: 700; line-height: 1.75;
    color: #3d4256;
    color: color-mix(in srgb, var(--pj-c, #6366f1) 62%, #1f2937);
    background: #f4f5fb;
    background: color-mix(in srgb, var(--pj-c, #6366f1) 10%, #fff);
    border: 1px solid #e6e8f2;
    border-color: color-mix(in srgb, var(--pj-c, #6366f1) 24%, #fff);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
#plTodayHost .pl-today-proj i { font-size: 10px; line-height: 1; opacity: .82; }
#plTodayHost .pl-today-row.has-project {
    background: linear-gradient(90deg, color-mix(in srgb, var(--pj-c, #6366f1) 5%, #fff), transparent 48%);
}
#plTodayHost .pl-today-row.has-project:hover {
    background: linear-gradient(90deg, color-mix(in srgb, var(--pj-c, #6366f1) 9%, #fff), #fbfbfe 62%);
}
#plTodayHost .pl-today-row.has-project.is-settled {
    background: linear-gradient(90deg, color-mix(in srgb, var(--pj-c, #6366f1) 3%, #fff), transparent 48%);
}
#plTodayHost .pl-today-row.has-project .pl-today-open:hover { color: var(--pj-c, #6366f1); }
#plTodayHost .pl-today-row.has-project .pl-today-act.is-box:hover { border-color: var(--pj-c, #6366f1); }
#plTodayHost .pl-today-row.has-project .pl-today-act.is-box.is-on { border-color: var(--pt-ok); }
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.has-project::after { background: var(--pj-c, #6366f1); }
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.has-project.is-completed::after { background: var(--pt-ok); }
#plTodayHost .pl-today-group-body.has-clock > .pl-today-row.has-project.is-in_progress::after { background: var(--pt-accent); }

/* ═══ V8: routines visibility toggle ════════════════════════════ */
#plTodayHost .pl-today-routines-toggle {
    display: inline-flex; align-items: center; gap: 6px; flex: none;
    height: 30px; padding: 0 7px 0 10px; border-radius: 999px;
    border: 1px solid var(--pt-line, #e6e3f2); background: var(--pt-surface, #fff);
    color: var(--pt-ink-2, #4c1d95); font: inherit; font-size: 11.5px; font-weight: 700;
    cursor: pointer; white-space: nowrap;
    transition: background-color .16s ease, border-color .16s ease, color .16s ease, box-shadow .16s ease;
}
#plTodayHost .pl-today-routines-toggle > i {
    font-size: 12px; line-height: 1; color: var(--pt-accent, #6d28d9);
    transition: color .16s ease, transform .18s ease;
}
#plTodayHost .pl-today-routines-toggle:hover {
    background: #f4f2ff;
    background: color-mix(in srgb, var(--pt-accent, #6d28d9) 7%, #fff);
    border-color: #c4b5fd;
    border-color: color-mix(in srgb, var(--pt-accent, #6d28d9) 30%, var(--pt-line, #e6e3f2));
}
#plTodayHost .pl-today-routines-toggle:focus-visible {
    outline: 2px solid var(--pt-accent, #6d28d9); outline-offset: 2px;
}
#plTodayHost .pl-today-routines-toggle-switch {
    position: relative; width: 28px; height: 16px; border-radius: 999px; flex: none;
    background: #7c5ce6;
    background: color-mix(in srgb, var(--pt-accent, #6d28d9) 78%, #fff);
    transition: background-color .18s ease;
}
#plTodayHost .pl-today-routines-toggle-knob {
    position: absolute; top: 2px; inset-inline-start: 2px;
    width: 12px; height: 12px; border-radius: 50%; background: #fff;
    box-shadow: 0 1px 3px rgba(30, 27, 58, .28);
    transition: transform .18s cubic-bezier(.2, .9, .2, 1);
}
#plTodayHost .pl-today-routines-toggle.is-off {
    background: var(--pt-surface-2, #f6f6fa); color: var(--pt-ink-3, #8b84a8);
    border-color: var(--pt-line, #e6e3f2);
}
#plTodayHost .pl-today-routines-toggle.is-off > i { color: var(--pt-ink-3, #8b84a8); }
#plTodayHost .pl-today-routines-toggle.is-off .pl-today-routines-toggle-switch { background: #d8d5e6; }
#plTodayHost .pl-today-routines-toggle.is-off .pl-today-routines-toggle-knob { transform: translateX(12px); }
html[dir="rtl"] #plTodayHost .pl-today-routines-toggle.is-off .pl-today-routines-toggle-knob { transform: translateX(-12px); }
#plTodayHost.pl-routines-hidden .pl-today-row[data-row-kind="routine"],
#plTodayHost.pl-routines-hidden .pl-today-routine-strip,
#plTodayHost.pl-routines-hidden .pl-today-routine-slot { display: none !important; }
#plTodayHost.pl-routines-hidden .pl-today-group.is-unzoned:not(:has(.pl-today-row:not([data-row-kind="routine"]))) { display: none; }
@media (max-width: 640px) {
    #plTodayHost .pl-today-routines-toggle { padding: 0 6px; gap: 5px; height: 30px; }
    #plTodayHost .pl-today-routines-toggle-text { display: none; }
}

/* ═══ V9: refined action menu + schedule / move modals ══════════ */
#plTodayHost .pl-today-row:has(.pl-today-menu[open]) { z-index: 50; }
#plTodayHost .pl-today-menu[open] { z-index: 1451; }
#plTodayHost .pl-today-menu[open] > summary.is-menu {
    background: #ece6ff; border-color: #d9cdfb; color: #5b21b6;
    box-shadow: 0 4px 12px -5px rgba(91, 33, 182, .45);
}
#plTodayHost .pl-today-menu-list {
    position: absolute; z-index: 1450; inset-inline-end: 0; top: calc(100% + 6px);
    min-width: 242px; max-width: min(324px, 92vw); max-height: min(68vh, 460px);
    overflow: auto; padding: 8px; display: flex; flex-direction: column; gap: 2px;
    border: 1px solid #e8e3f6; border-radius: 16px;
    background: linear-gradient(180deg, #ffffff 0%, #fcfbff 100%);
    box-shadow: 0 22px 50px -20px rgba(31, 24, 72, .42), 0 2px 6px rgba(31, 24, 72, .06);
    scrollbar-width: thin; scrollbar-color: #ddd6fe transparent;
}
#plTodayHost .pl-today-menu[open] > .pl-today-menu-list {
    animation: pltMenuIn .16s ease-out;
}
@keyframes pltMenuIn {
    from { opacity: 0; transform: translateY(-4px) scale(.985); }
    to { opacity: 1; transform: none; }
}
#plTodayHost .pl-today-menu-head {
    display: flex; flex-direction: column; gap: 1px;
    padding: 4px 7px 8px; margin-bottom: 4px; border-bottom: 1px solid #f0edf8;
}
#plTodayHost .pl-today-menu-head-title {
    font-size: 12.5px; font-weight: 800; color: #2b2450; line-height: 1.5;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
#plTodayHost .pl-today-menu-head-sub {
    font-size: 9.6px; font-weight: 800; color: #a9a2c4; letter-spacing: .03em;
}
#plTodayHost .pl-today-menu-list button {
    display: flex; align-items: center; gap: 10px; width: 100%; min-height: 40px;
    border: 0; border-radius: 11px; padding: 5px 8px; background: transparent;
    font: inherit; font-size: 12.2px; font-weight: 700; color: #40395f;
    cursor: pointer; text-align: start;
    transition: background-color .14s ease, color .14s ease;
}
#plTodayHost .pl-today-menu-list button > i {
    width: 28px; height: 28px; flex: none; display: grid; place-items: center;
    border-radius: 9px; background: #f4f1ff; border: 1px solid #ebe5fb;
    color: #7c5ce6; font-size: 12.5px; line-height: 1;
    transition: background-color .14s ease, color .14s ease, border-color .14s ease;
}
#plTodayHost .pl-today-menu-list button:hover { background: #f7f5ff; color: #3d1d8a; }
#plTodayHost .pl-today-menu-list button:hover > i {
    background: #6d28d9; border-color: #6d28d9; color: #fff;
}
#plTodayHost .pl-today-menu-list button:focus-visible {
    outline: 2px solid #7c5ce6; outline-offset: -2px;
}
#plTodayHost .pl-today-menu-list button.is-on { background: #f3efff; color: #4c1d95; }
#plTodayHost .pl-today-menu-list button.is-featured {
    background: linear-gradient(135deg, #f6f2ff 0%, #fbfaff 100%);
    border: 1px solid #ebe3ff;
}
#plTodayHost .pl-today-menu-list button.is-featured > i {
    background: #ebe4ff; border-color: #ddd0fb; color: #6d28d9;
}
#plTodayHost .pl-today-menu-list button.danger { color: #b42318; }
#plTodayHost .pl-today-menu-list button.danger > i {
    background: #fff1f0; border-color: #ffe1de; color: #e5484d;
}
#plTodayHost .pl-today-menu-list button.danger:hover { background: #fff5f4; color: #b42318; }
#plTodayHost .pl-today-menu-list button.danger:hover > i {
    background: #e5484d; border-color: #e5484d; color: #fff;
}
#plTodayHost .pl-today-menu-list button small {
    margin-inline-start: auto; color: #a29bbb; font-size: 10px; font-weight: 700;
}
#plTodayHost .pl-today-menu-list button .pl-today-menu-label {
    flex: 1; min-width: 0; line-height: 1.6;
}
#plTodayHost .pl-today-menu-cap {
    display: flex; align-items: center; gap: 7px;
    margin: 4px 0 2px; padding: 9px 8px 3px; border-top: 1px solid #f1edf9;
    font-size: 9.4px; font-weight: 800; color: #a9a2c4; letter-spacing: .03em;
}
#plTodayHost .pl-today-menu-cap::after {
    content: ''; flex: 1; height: 1px;
    background: linear-gradient(90deg, #f1edf9, transparent);
}
#plTodayHost .pl-today-menu-list > .pl-today-menu-cap:first-child { border-top: 0; padding-top: 3px; }

/* schedule + move modal shells */
#plTodayHost .pl-today-schedule:not([hidden]),
#plTodayHost .pl-today-move:not([hidden]) {
    width: min(480px, calc(100vw - 24px)); max-height: min(88vh, 720px); padding: 16px;
    border-radius: 18px; border-color: #ece7f8;
}
#plTodayHost .pl-today-form-head {
    align-items: flex-start; padding-bottom: 10px; margin-bottom: 12px;
    border-bottom: 1px solid #f1eef9;
}
#plTodayHost .pl-today-form-heading { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
#plTodayHost .pl-today-form-title { font-size: 14.5px; font-weight: 800; color: #2b2450; line-height: 1.5; }
#plTodayHost .pl-today-form-sub {
    font-size: 11.5px; font-weight: 600; color: #8b84a8;
    max-width: 100%; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
#plTodayHost .pl-today-form-head button {
    flex: none; width: 30px; height: 30px; display: grid; place-items: center;
    border-radius: 9px; background: #f7f5fc; color: #8b84a8; font-size: 12px;
}
#plTodayHost .pl-today-form-head button:hover { background: #ece7fb; color: #4c1d95; }
#plTodayHost .pl-today-form-pair { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; align-items: start; }
#plTodayHost .pl-today-field { display: flex; flex-direction: column; gap: 5px; min-width: 0; }
#plTodayHost .pl-today-field-label {
    font-size: 11px; font-weight: 800; color: #7c7496; line-height: 1.5;
}
#plTodayHost .pl-today-form:not([hidden]) .pl-today-input {
    width: 100%; min-height: 42px; border-radius: 11px; border: 1px solid #e4dff3;
    background: #fcfbff; padding: 7px 11px; font-size: 13.5px; font-weight: 600;
    color: #2b2450; transition: border-color .14s ease, box-shadow .14s ease, background-color .14s ease;
}
#plTodayHost .pl-today-form:not([hidden]) .pl-today-input::placeholder { color: #b7b0cc; font-weight: 600; }
#plTodayHost .pl-today-form:not([hidden]) .pl-today-input:focus,
#plTodayHost .pl-today-form:not([hidden]) select:focus {
    outline: none; border-color: #8b5cf6; background: #fff;
    box-shadow: 0 0 0 3px rgba(124, 58, 237, .14);
}
#plTodayHost .pl-today-schedule:not([hidden]) select,
#plTodayHost .pl-today-move:not([hidden]) select {
    min-height: 42px; border-radius: 11px; border: 1px solid #e4dff3;
    background-color: #fcfbff; padding: 7px 10px; color: #2b2450; font-weight: 600;
}

/* optional duration field */
#plTodayHost .pl-today-duration { display: flex; align-items: stretch; gap: 8px; }
#plTodayHost .pl-today-form:not([hidden]) .pl-today-duration input[type="number"] {
    flex: 1; width: auto; min-width: 0; min-height: 42px; text-align: center;
    border-radius: 11px; border: 1px solid #e4dff3; background: #fcfbff;
    font-size: 14px; font-weight: 800; color: #2b2450; font-variant-numeric: tabular-nums;
}
#plTodayHost .pl-today-duration-unit {
    flex: none; min-width: 54px; display: grid; place-items: center; padding: 0 10px;
    border-radius: 11px; border: 1px solid #ebe5fb; background: #f5f2ff;
    color: #5b21b6; font-size: 11.5px; font-weight: 800;
}
#plTodayHost .pl-today-duration-presets { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 2px; }
#plTodayHost .pl-today-duration-presets button {
    border: 1px solid #e8e3f7; background: #fff; color: #5f5880; border-radius: 999px;
    min-height: 28px; padding: 2px 10px; font: inherit; font-size: 10.8px; font-weight: 700;
    cursor: pointer; transition: background-color .14s ease, border-color .14s ease, color .14s ease;
}
#plTodayHost .pl-today-duration-presets button:hover { border-color: #c4b5fd; background: #f7f4ff; color: #5b21b6; }
#plTodayHost .pl-today-duration-presets button.is-on {
    background: #6d28d9; border-color: #6d28d9; color: #fff;
    box-shadow: 0 4px 10px -4px rgba(109, 40, 217, .5);
}

/* time picker inside the modal */
#plTodayHost .pl-today-schedule .tp-display {
    border-radius: 14px; border: 1px solid #e4dff3;
    background: linear-gradient(180deg, #faf8ff 0%, #f4f0ff 100%);
    padding: 14px 12px 12px;
}
#plTodayHost .pl-today-schedule .tp-digits { font-size: 2rem; color: #2b2450; }
#plTodayHost .pl-today-schedule .tp-col { min-width: 56px; gap: 3px; }
#plTodayHost .pl-today-schedule .tp-sep { font-size: 1.5rem; color: #b9a7f5; margin-top: 2px; }
#plTodayHost .pl-today-schedule .tp-step { width: 32px; height: 32px; font-size: 1.05rem; }
#plTodayHost .pl-today-schedule .tp-period {
    font-size: .72rem; padding: 3px 10px; color: #6d28d9; border-color: #e4d9fb;
}
#plTodayHost .pl-today-schedule .tp-presets { margin-top: 8px; gap: 6px; }
#plTodayHost .pl-today-schedule .tp-chip { padding: 6px 11px; font-size: .76rem; }
#plTodayHost .pl-today-move .tp-compact .tp-display {
    min-height: 42px; border-radius: 12px; padding: 7px 9px; gap: 5px;
    background: #faf8ff; border: 1px solid #e4dff3;
}
#plTodayHost .pl-today-move .tp-digits { font-size: 1.15rem; font-weight: 800; color: #2b2450; }
#plTodayHost .pl-today-move .tp-step-sm { width: 27px; height: 27px; }

/* move modal quick chips + hints */
#plTodayHost .pl-today-move-quick { display: flex; flex-wrap: wrap; gap: 6px; }
#plTodayHost .pl-today-move-quick button {
    display: inline-flex; align-items: center; gap: 5px; min-height: 32px;
    border-radius: 999px; border: 1px solid #e6e1f6; background: #fff;
    color: #5f5880; font: inherit; font-size: 11px; font-weight: 800;
    padding: 0 11px; cursor: pointer;
    transition: background-color .14s ease, border-color .14s ease, color .14s ease;
}
#plTodayHost .pl-today-move-quick button:hover,
#plTodayHost .pl-today-move-quick button.is-on {
    background: #f3efff; border-color: #c4b5fd; color: #5b21b6;
}
#plTodayHost .pl-today-form-hint {
    display: flex; align-items: flex-start; gap: 5px; margin-top: 8px; line-height: 1.7;
}
#plTodayHost .pl-today-form-hint > i { flex: none; margin-top: 3px; font-size: 10.5px; color: #b3aad0; }
#plTodayHost .pl-today-schedule:not([hidden]) .pl-today-form-foot,
#plTodayHost .pl-today-move:not([hidden]) .pl-today-form-foot { margin-top: 14px; gap: 8px; }
#plTodayHost .pl-today-schedule:not([hidden]) .pl-today-form-foot button,
#plTodayHost .pl-today-move:not([hidden]) .pl-today-form-foot button {
    border-radius: 10px; padding: 0 16px; font-size: 12px;
}
#plTodayHost .pl-today-schedule:not([hidden]) .pl-today-form-foot button[type="submit"],
#plTodayHost .pl-today-move:not([hidden]) .pl-today-form-foot button[type="submit"] {
    background: linear-gradient(135deg, #7c3aed 0%, #6d28d9 100%);
    border-color: #6d28d9; color: #fff;
    box-shadow: 0 8px 18px -10px rgba(109, 40, 217, .8);
}
#plTodayHost .pl-today-schedule:not([hidden]) .pl-today-form-foot button[type="submit"]:hover,
#plTodayHost .pl-today-move:not([hidden]) .pl-today-form-foot button[type="submit"]:hover {
    filter: brightness(1.04);
}
@media (max-width: 640px) {
    #plTodayHost .pl-today-schedule:not([hidden]),
    #plTodayHost .pl-today-move:not([hidden]) {
        width: 100%; max-width: 100%; max-height: 88vh;
        border-radius: 18px 18px 0 0;
    }
}
@media (max-width: 420px) {
    #plTodayHost .pl-today-form-pair { grid-template-columns: 1fr; }
}

</style>
