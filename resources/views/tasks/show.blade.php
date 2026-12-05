@extends('layouts.app')

@section('title', $task->title . ' - Task Details')

@push('styles')
<style>
/* ── Task Show – minimal ─────────────────────────────────── */
.ts-wrap { padding:20px 24px 48px; max-width:860px; margin:0 auto; }

.ts-topbar { display:flex; align-items:center; gap:10px; margin-bottom:16px; }
.ts-back {
    display:inline-flex; align-items:center; gap:6px; font-size:13px; font-weight:500;
    color:#8b8d98; text-decoration:none;
}
.ts-back:hover { color:#7c3aed; }
.ts-id { font-size:11px; font-weight:600; letter-spacing:.06em; color:#c1c4cc; text-transform:uppercase; }
.ts-top-actions { margin-left:auto; display:flex; gap:6px; }
.ts-icon-btn {
    display:inline-flex; align-items:center; gap:6px; padding:6px 12px; border-radius:6px;
    border:1px solid #e5e7eb; background:white; color:#6b6f78; font-size:12px; font-weight:600;
    text-decoration:none; cursor:pointer; transition:all .12s;
}
.ts-icon-btn:hover { border-color:#7c3aed; color:#7c3aed; background:#f7f5ff; }
.ts-icon-btn.danger:hover { border-color:#e5484d; color:#e5484d; background:#fef2f2; }

.ts-title {
    font-size:22px; font-weight:700; color:#1f2328; line-height:1.35;
    margin:0 0 10px; word-break:break-word;
}
.ts-title.is-done { color:#9ca0aa; text-decoration:line-through; text-decoration-color:#c7cad1; }

.ts-attr-line { display:flex; align-items:center; flex-wrap:wrap; gap:8px; margin-bottom:6px; }
.ts-chip {
    display:inline-flex; align-items:center; gap:6px; padding:3px 10px; border-radius:20px;
    font-size:11px; font-weight:600; cursor:pointer; border:none;
}
.ts-chip.to_do       { background:#eef0f2; color:#6b6f78; }
.ts-chip.in_progress { background:#ece9fd; color:#7c3aed; }
.ts-chip.on_hold     { background:#fdf4de; color:#ad6800; }
.ts-chip.in_review   { background:#e2f0fd; color:#0b6bcb; }
.ts-chip.completed   { background:#e3f5ec; color:#29774b; }
.ts-chip:hover { filter:brightness(.96); }
.ts-dot { width:7px; height:7px; border-radius:50%; background:currentColor; }
.ts-prio { font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.4px; }
.ts-prio.high { color:#e5484d; } .ts-prio.medium { color:#ad6800; } .ts-prio.low { color:#29774b; }
.ts-attr-sep { color:#dfe1e6; }
.ts-attr { font-size:12.5px; color:#6b6f78; display:inline-flex; align-items:center; gap:5px; }
.ts-attr a { color:#7c3aed; text-decoration:none; }
.ts-attr a:hover { text-decoration:underline; }
.ts-attr.overdue { color:#e5484d; font-weight:600; }

.ts-progress { display:flex; align-items:center; gap:10px; margin:14px 0 4px; }
.ts-progress-bar { flex:1; height:5px; background:#eef0f2; border-radius:4px; overflow:hidden; }
.ts-progress-fill { height:100%; background:#30a46c; border-radius:4px; }
.ts-progress-lbl { font-size:11.5px; font-weight:600; color:#6b6f78; white-space:nowrap; }

.ts-divider { border:none; border-top:1px solid #eef0f2; margin:20px 0; }

.ts-h {
    font-size:12px; font-weight:700; color:#8b8d98; text-transform:uppercase;
    letter-spacing:.5px; margin:0 0 10px;
}
.ts-description { font-size:14px; line-height:1.8; color:#3d4149; }
.ts-description p { margin:0 0 10px; }
.ts-empty { color:#c1c4cc; font-size:13px; font-style:italic; }
.ts-details { display:grid; grid-template-columns:repeat(auto-fill,minmax(180px,1fr)); gap:8px 20px; }
.ts-detail-lbl { font-size:10.5px; font-weight:600; color:#aeb2ba; text-transform:uppercase; letter-spacing:.4px; }
.ts-detail-val { font-size:13px; color:#1f2328; margin-top:1px; }

.ts-sub-row {
    display:flex; align-items:center; gap:9px; padding:8px 10px; border-radius:6px;
    text-decoration:none;
}
.ts-sub-row:hover { background:#f7f8fa; }
.ts-sub-check {
    width:16px; height:16px; border-radius:50%; flex-shrink:0;
    display:flex; align-items:center; justify-content:center; font-size:13px;
    color:#c1c4cc;
}
.ts-sub-check.done { color:#30a46c; }
.ts-sub-title { flex:1; font-size:13.5px; color:#1f2328; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; text-decoration:none; }
.ts-sub-row.is-done .ts-sub-title { color:#9ca0aa; text-decoration:line-through; }
a.ts-sub-title:hover { color:#7c3aed; }
/* ── Subtask drag & drop sorting ── */
.ts-sub-row.dragging { opacity:.45; background:#f7f5ff; }
.ts-sub-row.drop-before { box-shadow:inset 0 2px 0 0 #7c3aed; }
.ts-sub-row.drop-after { box-shadow:inset 0 -2px 0 0 #7c3aed; }
.ts-sub-drag {
    flex-shrink:0; cursor:grab; color:#c1c4cc; font-size:13px; padding:4px 2px;
    display:inline-flex; align-items:center; border-radius:4px; touch-action:none;
}
.ts-sub-drag:hover { color:#7c3aed; background:#eef0f2; }
.ts-sub-row.dragging .ts-sub-drag { cursor:grabbing; }
.ts-sub-move {
    flex-shrink:0; display:none; align-items:center; gap:2px;
}
.ts-sub-row:hover .ts-sub-move { display:inline-flex; }
.ts-sub-move button {
    background:none; border:1px solid transparent; cursor:pointer; color:#aeb2ba;
    width:22px; height:22px; border-radius:5px; display:inline-flex;
    align-items:center; justify-content:center; font-size:11px; padding:0;
}
.ts-sub-move button:hover { color:#7c3aed; background:#eef0f2; border-color:#e5e7eb; }
.ts-sub-move button:disabled { opacity:.3; cursor:default; background:none; }
@media (pointer:coarse) {
    .ts-sub-move { display:inline-flex; }
    .ts-sub-drag { display:none; }
}
.ts-sub-hint { font-size:11px; color:#c1c4cc; margin-top:6px; }
@media (pointer:coarse) { .ts-sub-hint-drag { display:none; } }
@media (pointer:fine) { .ts-sub-hint-touch { display:none; } }

.ts-cl-item {
    display:flex; align-items:center; gap:10px; padding:8px 10px; border-radius:6px;
}
.ts-cl-item:hover { background:#f7f8fa; }
.ts-cl-item.completed .ts-cl-text { text-decoration:line-through; color:#9ca0aa; }
.ts-cl-check {
    width:17px; height:17px; border-radius:5px; border:1.5px solid #d3d7de; cursor:pointer;
    display:flex; align-items:center; justify-content:center; flex-shrink:0;
    transition:all .12s; color:#fff; font-size:11px; background:white; padding:0;
}
.ts-cl-check.checked { background:#7c3aed; border-color:#7c3aed; }
.ts-cl-text {
    flex:1; font-size:13.5px; color:#3d4149; cursor:text; padding:2px 6px;
    border-radius:4px; white-space:pre-wrap; word-break:break-word; outline:none;
}
.ts-cl-text:hover { background:#eef0f2; }
.ts-cl-text.editing { background:#fff; box-shadow:0 0 0 2px #7c3aed; }
.ts-cl-del {
    opacity:0; background:none; border:none; cursor:pointer; color:#c1c4cc;
    padding:4px; border-radius:4px; font-size:12px;
}
.ts-cl-item:hover .ts-cl-del { opacity:1; }
.ts-cl-del:hover { color:#e5484d; }
.ts-cl-add { display:flex; gap:8px; margin-top:10px; }
.ts-cl-input {
    flex:1; border:1px solid #e5e7eb; border-radius:6px; padding:7px 10px;
    font-size:13px; outline:none; color:#1f2328;
}
.ts-cl-input:focus { border-color:#7c3aed; }
.ts-cl-input::placeholder { color:#aeb2ba; }
.ts-cl-btn {
    display:inline-flex; align-items:center; gap:5px; padding:7px 14px; border-radius:6px;
    background:#7c3aed; color:#fff; font-size:12.5px; font-weight:600; border:none;
    cursor:pointer; white-space:nowrap;
}
.ts-cl-btn:hover { background:#6d28d9; }

/* ── Study progress card ── */
.ts-study-card { margin-top:14px; border:1px solid #e9e4fb; border-radius:14px; overflow:hidden; background:#fff; box-shadow:0 2px 12px rgba(124,58,237,.06); }
.ts-study-head { display:flex; align-items:center; gap:10px; padding:12px 16px; background:linear-gradient(135deg,#f5f3ff,#eef2ff); border-bottom:1px solid #ece9fd; }
.ts-study-ico { width:34px; height:34px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:16px; background:linear-gradient(135deg,#7c3aed,#6d28d9); color:#fff; flex-shrink:0; }
.ts-study-title { font-size:14px; font-weight:800; color:#1f2328; margin:0; }
.ts-study-sub { font-size:11.5px; color:#8b8d98; margin:2px 0 0; font-weight:500; }
.ts-study-body { padding:14px 16px; }
.ts-stat-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(110px,1fr)); gap:8px; }
.ts-stat { background:#f8fafc; border:1px solid #eef0f2; border-radius:10px; padding:8px 10px; }
.ts-stat-lbl { font-size:10.5px; font-weight:700; color:#8b8d98; text-transform:uppercase; letter-spacing:.4px; }
.ts-stat-val { font-size:15px; font-weight:800; color:#1f2328; margin-top:2px; font-variant-numeric:tabular-nums; }
.ts-stat-val small { font-size:11px; font-weight:600; color:#8b8d98; }
.ts-study-pb { height:8px; background:#eef0f2; border-radius:6px; overflow:hidden; margin-top:12px; }
.ts-study-pb > span { display:block; height:100%; background:linear-gradient(90deg,#7c3aed,#06b6d4); border-radius:6px; transition:width .3s; }
.ts-speed-line { display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-top:10px; padding-top:10px; border-top:1px dashed #e5e7eb; font-size:12.5px; color:#3d4149; }
.ts-speed-badge { display:inline-flex; align-items:center; gap:5px; background:#eef2ff; color:#4f46e5; border-radius:12px; padding:3px 10px; font-size:11.5px; font-weight:800; font-variant-numeric:tabular-nums; }
.ts-speed-meta { font-size:11px; color:#8b8d98; }
.ts-study-actions { display:flex; gap:8px; flex-wrap:wrap; margin-top:12px; }
.ts-split-btn { display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border-radius:8px; background:linear-gradient(135deg,#7c3aed,#6d28d9); color:#fff; font-size:12.5px; font-weight:700; text-decoration:none; box-shadow:0 2px 8px rgba(124,58,237,.3); }
.ts-split-btn:hover { color:#fff; filter:brightness(1.05); }
.ts-study-hint { font-size:11.5px; color:#8b8d98; align-self:center; }
.ts-legacy-note { font-size:11.5px; color:#ad6800; background:#fdf4de; border-radius:8px; padding:6px 10px; margin-top:8px; }
.ts-record-form { display:flex; flex-wrap:wrap; gap:8px; margin-top:12px; padding-top:12px; border-top:1px solid #eef0f2; align-items:flex-end; }
.ts-field { display:flex; flex-direction:column; gap:4px; }
.ts-field > span { font-size:11px; font-weight:700; color:#8b8d98; }
.ts-study-input { border:1.5px solid #e5e7eb; border-radius:8px; padding:8px 10px; font-size:13px; color:#1f2328; background:#fff; outline:none; min-width:0; font-variant-numeric:tabular-nums; }
.ts-study-input:focus { border-color:#7c3aed; box-shadow:0 0 0 3px rgba(124,58,237,.1); }
.ts-study-input[type="date"] { direction:ltr; }
.ts-session { display:flex; align-items:center; gap:8px; flex-wrap:wrap; font-size:12.5px; color:#3d4149; background:#f8fafc; border:1px solid #eef0f2; border-radius:8px; padding:7px 10px; }
.ts-session-date { font-size:11.5px; font-weight:700; color:#7c3aed; background:#ede9fe; border-radius:10px; padding:2px 8px; white-space:nowrap; }
.ts-session-act { font-size:11px; font-weight:700; color:#0891b2; background:#cffafe; border-radius:10px; padding:2px 8px; white-space:nowrap; }
@media(max-width:640px){ .ts-record-form { flex-direction:column; align-items:stretch; } .ts-field { width:100%; } .ts-study-input { width:100% !important; } }

/* Status modal — minimal */
.ts-modal-overlay {
    position:fixed; inset:0; background:rgba(20,22,28,.45); z-index:9000;
    display:flex; align-items:center; justify-content:center;
}
.ts-modal-box { background:#fff; border-radius:10px; width:400px; max-width:94vw; overflow:hidden; }
.ts-modal-head {
    padding:14px 18px; border-bottom:1px solid #eef0f2;
    display:flex; align-items:center; justify-content:space-between;
}
.ts-modal-head h5 { margin:0; font-size:14px; font-weight:700; color:#1f2328; }
.ts-modal-x {
    background:none; border:none; color:#8b8d98; cursor:pointer; font-size:15px;
    width:28px; height:28px; border-radius:6px; display:flex; align-items:center; justify-content:center;
}
.ts-modal-x:hover { background:#f0f1f3; color:#1f2328; }
.ts-modal-body { padding:14px 18px; }
.ts-status-opt {
    display:flex; align-items:center; gap:10px; padding:9px 12px;
    border:1px solid #e5e7eb; border-radius:8px; cursor:pointer; margin-bottom:6px;
}
.ts-status-opt:last-child { margin-bottom:0; }
.ts-status-opt:hover { border-color:#c4b5fd; }
.ts-status-opt.selected { border-color:#7c3aed; background:#f7f5ff; }
.ts-status-opt input { display:none; }
.ts-modal-foot { padding:12px 18px; border-top:1px solid #eef0f2; display:flex; justify-content:flex-end; gap:8px; }
.ts-modal-cancel {
    padding:7px 16px; border-radius:6px; border:1px solid #e5e7eb; background:#fff;
    font-size:12.5px; font-weight:600; color:#3d4149; cursor:pointer;
}
.ts-modal-save {
    padding:7px 16px; border-radius:6px; border:none; background:#7c3aed; color:#fff;
    font-size:12.5px; font-weight:600; cursor:pointer;
}
.ts-modal-save:hover { background:#6d28d9; }

@media(max-width:640px) {
    .ts-wrap { padding:14px 14px 40px; }
    .ts-title { font-size:18px; }
}
</style>
@endpush

@section('content')
@php
    $statusLabel = ucwords(str_replace('_', ' ', $task->status));

    $checklistTotal = $task->checklistItems->count();
    $checklistDone  = $task->checklistItems->where('completed', true)->count();

    $overdue = $task->due_date
        && \Carbon\Carbon::parse($task->due_date)->startOfDay()->lt(now()->startOfDay())
        && $task->status !== 'completed';

    $progressPct = $task->status === 'completed' ? 100
        : (int) round($task->progressPercent());

    $wEff = $task->effectiveWeight();
    $wManual = max(0, (float) ($task->weight ?? 1));
    $wFmt = fn ($v) => rtrim(rtrim(number_format($v, 2), '0'), '.');
@endphp

<div class="ts-wrap">

    <div class="ts-topbar">
        @if($task->project)
            <a href="{{ route('projects.tasks.index', $task->project) }}" class="ts-back">
                <i class="bi bi-arrow-left"></i> {{ $task->project->name }}
            </a>
        @else
            <a href="{{ route('tasks.index') }}" class="ts-back">
                <i class="bi bi-arrow-left"></i> {{ __('Tasks') }}
            </a>
        @endif
        <span class="ts-id">TASK-{{ str_pad($task->id, 4, '0', STR_PAD_LEFT) }}</span>
        <div class="ts-top-actions">
            <a href="{{ route('tasks.edit', $task->id) }}?return_to={{ urlencode(request()->fullUrl()) }}" class="ts-icon-btn">
                <i class="bi bi-pencil"></i> {{ __('Edit') }}
            </a>
            <button class="ts-icon-btn danger" onclick="confirmDelete()">
                <i class="bi bi-trash"></i>
            </button>
        </div>
    </div>

    <h1 class="ts-title {{ $task->status === 'completed' ? 'is-done' : '' }}">{{ $task->title }}</h1>

    <div class="ts-attr-line">
        <button class="ts-chip {{ $task->status }}" onclick="openStatusModal()" title="{{ __('Change status') }}">
            <span class="ts-dot"></span>{{ __($statusLabel) }}
        </button>
        <span class="ts-prio {{ $task->priority }}">{{ __(ucfirst($task->priority)) }}</span>
        @if($task->due_date)
            <span class="ts-attr-sep">·</span>
            <span class="ts-attr {{ $overdue ? 'overdue' : '' }}" title="{{ app_date(\Carbon\Carbon::parse($task->due_date)) }}">
                <i class="bi bi-calendar-event"></i>
                {{ app_date(\Carbon\Carbon::parse($task->due_date)) }}
                @if($overdue)
                    · {{ __('Overdue') }}
                @endif
            </span>
        @endif
        @if($task->user)
            <span class="ts-attr-sep">·</span>
            <span class="ts-attr"><i class="bi bi-person"></i>{{ $task->user->name }}</span>
        @endif
        @if($task->parent)
            <span class="ts-attr-sep">·</span>
            <span class="ts-attr">{{ __('Subtask of') }} <a href="{{ route('tasks.show', $task->parent) }}">{{ $task->parent->title }}</a></span>
        @endif
    </div>

    <div class="ts-progress">
        <div class="ts-progress-bar"><div class="ts-progress-fill" style="width:{{ $progressPct }}%;"></div></div>
        <span class="ts-progress-lbl">{{ $progressPct }}%</span>
    </div>

    @php
        $studyPlanned = $task->subtreePlannedPages();
        $studyActual = $task->actualStudyPages();
        $studyRemaining = $task->remainingStudyPages();
        $studyProgress = $task->studyProgressPercent();
        $studyMinutes = (int) floor($task->actualStudySeconds() / 60);
        $studySessions = $task->studySessions()->limit(20)->get();
        $ps = $planStats ?? null;
        $spd = $studySpeed ?? null;
        $fmt1 = fn ($v) => $v === null ? '–' : rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    @endphp
    <div class="ts-study-card">
        <div class="ts-study-head">
            <span class="ts-study-ico"><i class="bi bi-book"></i></span>
            <div style="min-width:0;">
                <h2 class="ts-study-title">{{ __('Study progress') }}</h2>
                <p class="ts-study-sub">{{ $task->project ? $task->project->name : __('No project') }} · {{ $task->title }}</p>
            </div>
            @if(($studyProgress ?? null) !== null)
                <span style="margin-inline-start:auto;font-size:13px;font-weight:800;color:#7c3aed;white-space:nowrap;">{{ app_num($studyProgress) }}٪</span>
            @endif
        </div>
        <div class="ts-study-body">
        @if($studyPlanned !== null)
            <div class="ts-stat-grid">
                <div class="ts-stat"><div class="ts-stat-lbl">{{ __('Planned') }}</div><div class="ts-stat-val">{{ app_num(rtrim(rtrim(number_format($studyPlanned, 1), '0'), '.')) }} <small>{{ __('pages') }}</small></div></div>
                <div class="ts-stat"><div class="ts-stat-lbl">{{ __('Actual') }}</div><div class="ts-stat-val">{{ app_num(rtrim(rtrim(number_format($studyActual, 1), '0'), '.')) }} <small>{{ __('pages') }}</small></div></div>
                <div class="ts-stat"><div class="ts-stat-lbl">{{ __('Remaining') }}</div><div class="ts-stat-val">{{ $studyRemaining !== null ? app_num(rtrim(rtrim(number_format($studyRemaining, 1), '0'), '.')) : '–' }} <small>{{ __('pages') }}</small></div></div>
                <div class="ts-stat"><div class="ts-stat-lbl">{{ __('Time') }}</div><div class="ts-stat-val">{{ app_num($studyMinutes) }} <small>{{ __('Minutes') }}</small></div></div>
            </div>
            @if(($studyProgress ?? null) !== null)
                <div class="ts-study-pb"><span style="width:{{ max(0, min(100, (int) $studyProgress)) }}%;"></span></div>
            @endif
            @if($ps)
            <div class="ts-speed-line">
                <span style="font-weight:800;color:#1f2328;">{{ __('Scheduled') }}: {{ app_num($fmt1($ps['scheduled_pages'])) }} {{ __('pages') }}</span>
                <span style="color:#c1c4cc;">·</span>
                <span>{{ __('Unscheduled') }}: {{ app_num($fmt1($ps['unscheduled_pages'])) }} {{ __('pages') }}</span>
                @if($spd && $spd['pages_per_hour'])
                    <span class="ts-speed-badge"><i class="bi bi-lightning-charge"></i>{{ app_num($fmt1($spd['pages_per_hour'])) }} {{ __('p/h') }}</span>
                    <span class="ts-speed-meta">({{ $spd['source'] }} · {{ $spd['confidence'] }} · {{ app_num($spd['sample_count']) }} {{ __('samples') }})</span>
                @else
                    <span class="ts-speed-meta">{{ __('No reliable speed yet') }}</span>
                @endif
            </div>
            @endif
            <div class="ts-study-actions">
                <a href="{{ route('plans.tasks.split.create', $task) }}" data-split-link class="ts-split-btn"><i class="bi bi-scissors"></i>{{ __('Split into parts') }}</a>
                <span class="ts-study-hint">{{ __('Divide this task into daily parts based on your speed.') }}</span>
            </div>
            @if($task->hasLegacyParentDirectSessions() && $task->children->isNotEmpty())
                <div class="ts-legacy-note">{{ __('Includes sessions recorded directly on this parent before it had subtasks.') }}</div>
            @endif
        @else
            <div style="font-size:13px;color:#6b6f78;">{{ __('No study target set.') }} — {{ __('Actual') }}: <strong>{{ app_num(rtrim(rtrim(number_format($studyActual, 1), '0'), '.')) }}</strong> · {{ app_num($studyMinutes) }} {{ __('Minutes') }}</div>
        @endif
        <form method="POST" action="{{ route('study-sessions.store') }}" class="ts-record-form">
            @csrf
            <input type="hidden" name="task_id" value="{{ $task->id }}">
            <label class="ts-field"><span>{{ __('Pages') }}</span><input type="number" name="pages_read" min="0" max="9999" step="0.5" class="ts-study-input" style="width:90px;" placeholder="۰"></label>
            <label class="ts-field"><span>{{ __('Minutes') }}</span><input type="number" name="duration_minutes" min="0" max="100000" step="1" class="ts-study-input" style="width:90px;" placeholder="۰"></label>
            <label class="ts-field"><span>{{ __('Date') }}</span><x-jalali-date name="studied_at" class="ts-study-input" style="width:150px;" /></label>
            <label class="ts-field"><span>{{ __('Activity') }}</span>
                <select name="activity_type" class="ts-study-input" style="width:140px;">
                    <option value="">—</option>
                    <option value="reading">{{ __('Reading') }}</option>
                    <option value="review">{{ __('Review') }}</option>
                    <option value="test_analysis">{{ __('Test analysis') }}</option>
                    <option value="memorization">{{ __('Memorization') }}</option>
                </select>
            </label>
            <button type="submit" class="ts-cl-btn"><i class="bi bi-plus"></i> {{ __('Record session') }}</button>
        </form>
        @if($studySessions->isNotEmpty())
            <div style="margin-top:10px;display:grid;gap:6px;">
                @foreach($studySessions as $s)
                    <div class="ts-session">
                        <span class="ts-session-date">{{ app_date($s->started_at ?? $s->created_at) }}</span>
                        <span>{{ __('Pages') }}: <strong>{{ $s->pages_read !== null ? app_num(rtrim(rtrim(number_format((float) $s->pages_read, 1), '0'), '.')) : '–' }}</strong></span>
                        <span>{{ app_num((int) floor((($s->duration_seconds ?? 0) / 60))) }} {{ __('Minutes') }}</span>
                        @if($s->activity_type)<span class="ts-session-act">{{ __($s->activity_type === 'test_analysis' ? 'Test analysis' : ucfirst($s->activity_type)) }}</span>@endif
                        @if($s->description)<span style="color:#6b6f78;">{{ \Illuminate\Support\Str::limit($s->description, 80) }}</span>@endif
                    </div>
                @endforeach
            </div>
        @else
            <div class="ts-empty" style="margin-top:8px;">{{ __('No study sessions yet.') }}</div>
        @endif
        </div>
    </div>

    @if($task->description)
        <hr class="ts-divider">
        <div class="ts-description">{!! $task->description !!}</div>
    @endif

    {{-- K4: scheduling (read-only; PlanItem.start/end is the truth) --}}
    @php
        $schedList = $taskSchedule['schedules'] ?? [];
        $schedNext = $taskSchedule['next'] ?? null;
        $openKids = $task->children->where('status', '!=', 'completed');
        $kidSchedCount = 0;
        foreach ($openKids as $k) { if (!empty(($schedules[$k->id]['count'] ?? 0))) $kidSchedCount++; }
    @endphp
    <hr class="ts-divider">
    <div style="display:flex;align-items:center;gap:8px;margin-bottom:10px;">
        <h2 class="ts-h" style="margin:0;">{{ __('Scheduling') }}</h2>
        <span style="margin-inline-start:auto;"></span>
        <button type="button" class="ts-cl-btn" onclick="openSchedModal()" style="min-height:44px;"><i class="bi bi-calendar-plus"></i> {{ $task->children->isNotEmpty() ? __('Schedule open subtasks') : __('Schedule') }}</button>
    </div>
    @if($task->children->isNotEmpty())
        <p style="font-size:12.5px;color:#6b6f78;margin:0 0 8px;">{{ __(':done of :total open subtasks scheduled', ['done' => app_num($kidSchedCount), 'total' => app_num($openKids->count())]) }}</p>
    @endif
    @forelse($schedList as $s)
        <div style="display:flex;align-items:center;gap:8px;font-size:12.5px;color:#3d4149;background:#f8fafc;border:1px solid #eef0f2;border-radius:8px;padding:8px 10px;margin-bottom:6px;max-width:100%;">
            <span style="width:8px;height:8px;border-radius:50%;flex-shrink:0;background:{{ ($s['state'] ?? '') === 'completed' ? '#30a46c' : '#7c3aed' }};" aria-hidden="true"></span>
            <span style="flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ app_date(\Carbon\Carbon::parse($s['date'])) }}@if($s['zone_name']) · {{ $s['zone_name'] }}@endif @if($s['start_time']) · <span style="font-variant-numeric:tabular-nums;">{{ $s['start_time'] }}{{ $s['end_time'] ? '–'.$s['end_time'] : '' }}</span>@endif @if($s['quantity'] !== null) · {{ app_num(rtrim(rtrim(number_format((float) $s['quantity'], 1, '.', ''), '0'), '.')) }} {{ $s['unit'] ?? '' }}@endif @if($s['is_bundle']) · {{ __('in bundle') }} ‹{{ \Illuminate\Support\Str::limit($s['bundle_title'] ?? '', 40) }}›@endif</span>
            <a href="{{ route('planner.index', ['date' => $s['date']]) }}" style="color:#7c3aed;font-size:11.5px;font-weight:700;white-space:nowrap;">{{ __('Open in day plan') }}</a>
        </div>
    @empty
        <div class="ts-empty">{{ __('No schedule yet.') }}</div>
    @endforelse

    {{-- Schedule modal (additive; posts to existing plan endpoints) --}}
    <div id="schedModal" class="ts-modal-overlay" style="display:none;" onclick="if(event.target===this)closeSchedModal()">
        <div class="ts-modal-box" role="dialog" aria-modal="true" aria-labelledby="schedModalTitle">
            <div class="ts-modal-head">
                <h5 id="schedModalTitle">{{ $task->children->isNotEmpty() ? __('Schedule open subtasks') : __('Schedule this task') }}</h5>
                <button class="ts-modal-x" onclick="closeSchedModal()" aria-label="{{ __('Close') }}"><i class="bi bi-x"></i></button>
            </div>
            <div class="ts-modal-body">
                @if($task->children->isNotEmpty())
                    <div style="display:flex;flex-direction:column;gap:6px;max-height:220px;overflow-y:auto;margin-bottom:10px;" id="schedKids">
                        @foreach($openKids as $k)
                            <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer;min-height:44px;">
                                <input type="checkbox" data-sched-kid="{{ $k->id }}" {{ !empty(($schedules[$k->id]['count'] ?? 0)) ? '' : 'checked' }} style="width:20px;height:20px;accent-color:#7c3aed;">
                                <span style="flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $k->title }}</span>
                                @if(!empty(($schedules[$k->id]['count'] ?? 0)))<span style="font-size:11px;color:#8b8d98;">📅</span>@endif
                            </label>
                        @endforeach
                    </div>
                    <label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">{{ __('Bundle title (optional)') }}</label>
                    <input type="text" id="schedBundleTitle" class="ts-study-input" style="width:100%;margin-bottom:10px;" maxlength="255">
                @endif
                <label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">{{ __('Date') }}</label>
                <input type="date" id="schedDate" class="ts-study-input" style="width:100%;margin-bottom:10px;" value="{{ today()->toDateString() }}">
                <div id="schedErr" role="alert" style="display:none;color:#991b1b;font-size:12px;margin-bottom:8px;"></div>
            </div>
            <div class="ts-modal-foot">
                <button class="ts-modal-cancel" onclick="closeSchedModal()">{{ __('Close') }}</button>
                <button class="ts-modal-save" id="schedSave" onclick="saveSched()">{{ __('Save') }}</button>
            </div>
        </div>
    </div>
    <script>
    function openSchedModal() { document.getElementById('schedModal').style.display = 'flex'; setTimeout(() => document.getElementById('schedDate').focus(), 50); }
    function closeSchedModal() { document.getElementById('schedModal').style.display = 'none'; }
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && document.getElementById('schedModal').style.display === 'flex') closeSchedModal(); });
    function saveSched() {
        const err = document.getElementById('schedErr');
        err.style.display = 'none';
        const btn = document.getElementById('schedSave');
        btn.disabled = true;
        const date = document.getElementById('schedDate').value;
        const hasKids = {{ $task->children->isNotEmpty() ? 'true' : 'false' }};
        const done = () => { btn.disabled = false; };
        if (!hasKids) {
            fetch(@json(route('plans.items.store')), { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: JSON.stringify({ task_id: TASK_ID, date }) })
                .then(r => r.json().then(j => ({ s: r.status, j }))).then(({ s, j }) => { done(); if (!j.ok) throw new Error(j.message || 'err'); location.reload(); })
                .catch(e => { done(); err.textContent = e.message || @json(__('Failed')); err.style.display = 'block'; });
            return;
        }
        const ids = [...document.querySelectorAll('[data-sched-kid]:checked')].map(c => parseInt(c.dataset.schedKid, 10));
        if (!ids.length) { done(); err.textContent = @json(__('Pick at least one subtask.')); err.style.display = 'block'; return; }
        const title = document.getElementById('schedBundleTitle').value.trim() || null;
        fetch(@json(route('plans.bundles.preview')), { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: JSON.stringify({ task_ids: ids }) })
            .then(r => r.json()).then(p => {
                if (!p.ok) throw new Error('err');
                const members = (p.preview.members || []).map(m => ({ task_id: m.task_id, planned_quantity: m.quantity, quantity_unit: m.unit, planned_minutes: m.minutes }));
                return fetch(@json(route('plans.bundles.store')), { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF }, body: JSON.stringify({ date, title, members }) }).then(r => r.json());
            })
            .then(j => { done(); if (!j.ok) throw new Error(j.message || 'err'); location.reload(); })
            .catch(e => { done(); err.textContent = e.message || @json(__('Failed')); err.style.display = 'block'; });
    }
    </script>

    <hr class="ts-divider">
    <h2 class="ts-h">{{ __('Subtasks') }} ({{ $task->children->where('status', 'completed')->count() }}/{{ $task->children->count() }})</h2>
    <div id="ts-sub-list" data-parent-id="{{ $task->id }}">
        @forelse($task->children as $child)
            <div class="ts-sub-row {{ $child->status === 'completed' ? 'is-done' : '' }}" data-id="{{ $child->id }}">
                <span class="ts-sub-drag" title="{{ __('Drag to reorder') }}" draggable="true"><i class="bi bi-grip-vertical"></i></span>
                <span class="ts-sub-check {{ $child->status === 'completed' ? 'done' : '' }}">
                    <i class="bi {{ $child->status === 'completed' ? 'bi-check-circle-fill' : 'bi-circle' }}"></i>
                </span>
                <a href="{{ route('tasks.show', $child) }}" class="ts-sub-title">{{ $child->title }}</a>
                @php $csNext = \App\Services\Plan\TaskScheduleService::nextLabel($schedules[$child->id]['next'] ?? null); @endphp
                @if($csNext)<span style="font-size:10.5px;color:#7c3aed;background:#f3effe;border-radius:10px;padding:2px 8px;white-space:nowrap;flex-shrink:0;" title="{{ __('Scheduled') }}">📅 {{ $csNext }}</span>@endif
                <span class="ts-sub-move">
                    <button type="button" data-move="up" title="{{ __('Move up') }}" aria-label="{{ __('Move up') }}"><i class="bi bi-chevron-up"></i></button>
                    <button type="button" data-move="down" title="{{ __('Move down') }}" aria-label="{{ __('Move down') }}"><i class="bi bi-chevron-down"></i></button>
                </span>
            </div>
        @empty
            <div class="ts-empty">{{ __('No subtasks yet.') }}</div>
        @endforelse
    </div>
    @if($task->children->count() > 1)
        <div class="ts-sub-hint ts-sub-hint-drag">{{ __('Tip: drag the handle to reorder subtasks.') }}</div>
        <div class="ts-sub-hint ts-sub-hint-touch">{{ __('Tip: use the arrows to reorder subtasks.') }}</div>
    @endif
    <form class="ts-cl-add" method="POST" action="{{ route('tasks.store') }}">
        @csrf
        <input type="hidden" name="parent_id" value="{{ $task->id }}">
        <input type="hidden" name="project_id" value="{{ $task->project_id }}">
        <input type="hidden" name="priority" value="medium">
        <input type="hidden" name="redirect_to" value="parent">
        <input type="text" name="title" class="ts-cl-input" placeholder="{{ __('Add subtask…') }}"
               value="{{ old('parent_id') == $task->id ? old('title') : '' }}" required maxlength="255">
        <button type="submit" class="ts-cl-btn"><i class="bi bi-plus"></i> {{ __('Add') }}</button>
    </form>
    @if(old('parent_id') == $task->id)
        @error('title')<div class="invalid-feedback" style="display:block;margin-top:6px;">{{ $message }}</div>@enderror
        @error('parent_id')<div class="invalid-feedback" style="display:block;margin-top:6px;">{{ $message }}</div>@enderror
    @endif

    <hr class="ts-divider">
    <h2 class="ts-h">
        {{ __('Checklist') }}
        @if($checklistTotal > 0)
            <span style="font-weight:400; text-transform:none; letter-spacing:0;">· {{ $checklistDone }}/{{ $checklistTotal }}</span>
        @endif
    </h2>
    <div id="cl-items">
        @forelse($task->checklistItems as $item)
            <div class="ts-cl-item {{ $item->completed ? 'completed' : '' }}" data-id="{{ $item->id }}">
                <button class="ts-cl-check {{ $item->completed ? 'checked' : '' }}"
                     onclick="toggleChecklistItem({{ $item->id }})">
                    @if($item->completed)
                        <i class="bi bi-check" style="font-size:11px;"></i>
                    @endif
                </button>
                <div class="ts-cl-text" onclick="editChecklistItem(this)" title="{{ __('Click to edit') }}">{{ $item->name }}</div>
                <button class="ts-cl-del" onclick="deleteChecklistItem({{ $item->id }})" title="{{ __('Delete') }}">
                    <i class="bi bi-trash"></i>
                </button>
            </div>
        @empty
            <div id="cl-empty" class="ts-empty">{{ __('No checklist items yet.') }}</div>
        @endforelse
    </div>
    <form class="ts-cl-add" onsubmit="addChecklistItem(event)">
        <input type="text" class="ts-cl-input" id="cl-input" placeholder="{{ __('Add checklist item…') }}" required>
        <button type="submit" class="ts-cl-btn"><i class="bi bi-plus"></i> {{ __('Add') }}</button>
    </form>

    @include('notes.partials._entity_notes', [
        'entityKind' => 'task',
        'attachUrl' => route('tasks.notes.attach', $task),
        'detachBase' => route('tasks.notes.detach', [$task, '__ID__']),
        'createUrl' => route('notes.create', ['linked_type' => 'task', 'linked_id' => $task->id]),
        'indexUrl' => route('notes.index', ['linked_type' => \App\Models\Task::class, 'linked_id' => $task->id]),
        'linkedNotes' => $linkedNotes ?? collect(),
        'noteLinks' => $noteLinks ?? collect(),
        'recentNotes' => $recentNotes ?? collect(),
    ])

    <hr class="ts-divider">
    <h2 class="ts-h">{{ __('Details') }}</h2>    <div class="ts-details">
        @if($task->project)
            <div>
                <div class="ts-detail-lbl">{{ __('Project') }}</div>
                <div class="ts-detail-val"><a href="{{ route('projects.show', $task->project) }}" style="color:#7c3aed;text-decoration:none;">{{ $task->project->name }}</a></div>
            </div>
        @endif
        @if($task->estimated_hours)
            <div>
                <div class="ts-detail-lbl">{{ __('Estimated') }}</div>
                <div class="ts-detail-val">{{ $task->estimatedLabel() }}</div>
            </div>
        @endif
        @if(((float) ($task->weight ?? 1)) !== 1.0 || $task->auto_weight)
            <div>
                <div class="ts-detail-lbl">{{ __('Weight') }}</div>
                <div class="ts-detail-val">×{{ $wFmt($wEff) }} <span style="color:#8b8d98;font-size:11.5px;">({{ $task->auto_weight ? __('auto') : __('manual') }})</span></div>
            </div>
        @endif
        @php $spent = $task->totalTimeSeconds(); @endphp
        @if($spent > 0)
            <div>
                <div class="ts-detail-lbl">{{ __('Time spent') }}</div>
                <div class="ts-detail-val">{{ \App\Models\TimeEntry::formatDuration($spent) }}</div>
            </div>
        @endif
        <div>
            <div class="ts-detail-lbl">{{ __('Created') }}</div>
            <div class="ts-detail-val">{{ app_date($task->created_at) }}</div>
        </div>
        @if($task->updated_at->ne($task->created_at))
            <div>
                <div class="ts-detail-lbl">{{ __('Updated') }}</div>
                <div class="ts-detail-val">{{ app_date($task->updated_at) }}</div>
            </div>
        @endif
    </div>

</div>

{{-- Delete form --}}
<form id="deleteForm" action="{{ route('tasks.destroy', $task->id) }}" method="POST" style="display:none;">
    @csrf @method('DELETE')
</form>

{{-- Status Modal --}}
<div id="statusModal" class="ts-modal-overlay" style="display:none;" onclick="if(event.target===this)closeStatusModal()">
    <div class="ts-modal-box">
        <div class="ts-modal-head">
            <h5>{{ __('Change status') }}</h5>
            <button class="ts-modal-x" onclick="closeStatusModal()"><i class="bi bi-x"></i></button>
        </div>
        <div class="ts-modal-body">
            @foreach([
                'to_do'       => __('To Do'),
                'in_progress' => __('In Progress'),
                'on_hold'     => __('On Hold'),
                'in_review'   => __('In Review'),
                'completed'   => __('Completed'),
            ] as $val => $label)
            <div class="ts-status-opt {{ $task->status === $val ? 'selected' : '' }}" onclick="selectStatus('{{ $val }}', this)">
                <span class="ts-chip {{ $val }}"><span class="ts-dot"></span>{{ $label }}</span>
            </div>
            @endforeach
        </div>
        <div class="ts-modal-foot">
            <button class="ts-modal-cancel" onclick="closeStatusModal()">{{ __('Cancel') }}</button>
            <button class="ts-modal-save" onclick="saveStatus()">{{ __('Update') }}</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const TASK_ID = '{{ $task->id }}';
const CSRF    = '{{ csrf_token() }}';
let selectedStatus = '{{ $task->status }}';

/* ── Status modal ── */
function openStatusModal() {
    document.getElementById('statusModal').style.display = 'flex';
}
function closeStatusModal() {
    document.getElementById('statusModal').style.display = 'none';
}
function selectStatus(val, el) {
    selectedStatus = val;
    document.querySelectorAll('.ts-status-opt').forEach(o => o.classList.remove('selected'));
    el.classList.add('selected');
}
function saveStatus() {
    const current = '{{ $task->status }}';
    if (selectedStatus === current) { closeStatusModal(); return; }
    fetch(`/tasks/${TASK_ID}/update-status`, {
        method: 'POST',
        headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({ status: selectedStatus })
    })
    .then(r => r.json())
    .then(() => { location.reload(); })
    .catch(() => showToast(@json(__('Failed to update status')), false));
}

/* ── Delete ── */
function confirmDelete() {
    confirmSwal(document.getElementById('deleteForm'), '{{ __('Delete this task? This action cannot be undone.') }}', { isDelete: true });
}

/* ── Toast ── */
function showToast(msg, ok = true) {
    const d = document.createElement('div');
    d.style.cssText = `position:fixed;bottom:22px;left:50%;transform:translateX(-50%);z-index:9999;
        padding:9px 18px;border-radius:8px;font-size:13px;color:#fff;
        background:${ok?'#1f2328':'#e5484d'};box-shadow:0 4px 16px rgba(0,0,0,.2);`;
    d.textContent = msg;
    document.body.appendChild(d);
    setTimeout(() => d.remove(), 3000);
}

/* ── Checklist ── */
function updateChecklistUI() {
    const items = document.querySelectorAll('#cl-items .ts-cl-item');
    const done  = document.querySelectorAll('#cl-items .ts-cl-item.completed');
    const empty = document.getElementById('cl-empty');
    if (empty) empty.style.display = items.length === 0 ? 'block' : 'none';
}

function toggleChecklistItem(id) {
    const row = document.querySelector(`#cl-items [data-id="${id}"]`);
    const box = row.querySelector('.ts-cl-check');
    fetch(`/checklist-items/${id}/update-status`, {
        headers: { 'X-Requested-With':'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF }
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            row.classList.toggle('completed');
            box.classList.toggle('checked');
            box.innerHTML = row.classList.contains('completed')
                ? '<i class="bi bi-check" style="font-size:11px;"></i>' : '';
        }
    })
    .catch(() => showToast(@json(__('Failed to update item')), false));
}

function addChecklistItem(e) {
    e.preventDefault();
    const input = document.getElementById('cl-input');
    const name  = input.value.trim();
    if (!name) return;

    fetch('/checklist-items', {
        method: 'POST',
        headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({ task_id: TASK_ID, name })
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            const empty = document.getElementById('cl-empty');
            if (empty) empty.remove();
            const container = document.getElementById('cl-items');
            const div = document.createElement('div');
            div.className = 'ts-cl-item';
            div.setAttribute('data-id', d.data.id);
            div.innerHTML = `
                <button class="ts-cl-check" onclick="toggleChecklistItem(${d.data.id})"></button>
                <div class="ts-cl-text" onclick="editChecklistItem(this)" title="Click to edit"></div>
                <button class="ts-cl-del" onclick="deleteChecklistItem(${d.data.id})" title="Delete">
                    <i class="bi bi-trash"></i>
                </button>`;
            div.querySelector('.ts-cl-text').textContent = d.data.name;
            container.appendChild(div);
            input.value = '';
            updateChecklistUI();
            showToast(@json(__('Item added')));
        }
    })
    .catch(() => showToast(@json(__('Failed to add item')), false));
}

async function deleteChecklistItem(id) {
    if (!await confirmSwal('{{ __('Delete this checklist item?') }}', { isDelete: true })) return;
    fetch(`/checklist-items/${id}`, {
        method: 'DELETE',
        headers: { 'X-CSRF-TOKEN': CSRF }
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            document.querySelector(`#cl-items [data-id="${id}"]`).remove();
            updateChecklistUI();
            showToast(@json(__('Item removed')));
        }
    })
    .catch(() => showToast(@json(__('Failed to delete item')), false));
}

/* Inline edit — click the text to rename */
function editChecklistItem(el) {
    if (el.isContentEditable) return;
    const row = el.closest('.ts-cl-item');
    const id  = row.getAttribute('data-id');
    const original = el.textContent.trim();

    el.contentEditable = 'true';
    el.classList.add('editing');
    el.focus();

    const range = document.createRange();
    range.selectNodeContents(el);
    const sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);

    const onKey = (e) => {
        if (e.key === 'Enter') { e.preventDefault(); el.blur(); }
        else if (e.key === 'Escape') { e.preventDefault(); el.textContent = original; el.blur(); }
    };
    const onBlur = () => {
        el.removeEventListener('keydown', onKey);
        el.removeEventListener('blur', onBlur);
        el.contentEditable = 'false';
        el.classList.remove('editing');
        const name = el.textContent.replace(/\s+/g, ' ').trim();
        if (name === '' || name === original) { el.textContent = original; return; }
        saveChecklistItem(id, name, original, el);
    };
    el.addEventListener('keydown', onKey);
    el.addEventListener('blur', onBlur);
}

function saveChecklistItem(id, name, original, el) {
    fetch(`/checklist-items/${id}`, {
        method: 'PUT',
        headers: {
            'Content-Type':'application/json',
            'Accept':'application/json',
            'X-Requested-With':'XMLHttpRequest',
            'X-CSRF-TOKEN': CSRF
        },
        body: JSON.stringify({ name })
    })
    .then(r => r.json())
    .then(d => {
        if (d.success) {
            el.textContent = d.data.name;
            showToast(@json(__('Item updated')));
        } else {
            el.textContent = original;
            showToast(@json(__('Failed to update item')), false);
        }
    })
    .catch(() => { el.textContent = original; showToast(@json(__('Failed to update item')), false); });
}

/* ── Subtask drag & drop sorting ── */
(function initSubtaskSorting() {
    const list = document.getElementById('ts-sub-list');
    if (!list) return;
    const parentId = parseInt(list.dataset.parentId, 10) || null;
    const rows = () => [...list.querySelectorAll('.ts-sub-row[data-id]')];
    if (rows().length < 2) return;

    let dropTarget = null;
    const clearIndicators = () => {
        list.querySelectorAll('.drop-before,.drop-after')
            .forEach(r => r.classList.remove('drop-before', 'drop-after'));
        dropTarget = null;
    };

    function persistOrder() {
        const items = rows().map((r, i) => ({
            id: parseInt(r.dataset.id, 10),
            parent_id: parentId,
            sort_order: i
        }));
        fetch(@json(route('tasks.reorder')), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ items })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) showToast(@json(__('Subtask order saved')));
            else showToast(@json(__('Order not saved')), false);
        })
        .catch(() => showToast(@json(__('Order not saved')), false));
    }

    /* Desktop: HTML5 drag & drop, handle-only so title links stay clickable */
    list.addEventListener('dragstart', e => {
        const row = e.target.closest && e.target.closest('.ts-sub-row');
        if (!row || !list.contains(row)) return;
        if (!e.target.closest('.ts-sub-drag')) { e.preventDefault(); return; }
        row.classList.add('dragging');
        e.dataTransfer.setData('text/plain', row.dataset.id);
        e.dataTransfer.effectAllowed = 'move';
    });
    list.addEventListener('dragend', () => {
        list.querySelectorAll('.dragging').forEach(r => r.classList.remove('dragging'));
        clearIndicators();
    });
    list.addEventListener('dragover', e => {
        const dragging = list.querySelector('.dragging');
        if (!dragging) return;
        e.preventDefault();
        clearIndicators();
        const over = e.target.closest ? e.target.closest('.ts-sub-row:not(.dragging)') : null;
        if (over && list.contains(over)) {
            const mid = over.getBoundingClientRect().top + over.offsetHeight / 2;
            const pos = e.clientY < mid ? 'before' : 'after';
            over.classList.add(pos === 'before' ? 'drop-before' : 'drop-after');
            dropTarget = { row: over, pos };
        }
    });
    list.addEventListener('drop', e => {
        const dragging = list.querySelector('.dragging');
        if (!dragging) return;
        e.preventDefault();
        const id = e.dataTransfer.getData('text/plain');
        const card = list.querySelector(`.ts-sub-row[data-id="${id}"]`);
        const target = dropTarget;
        clearIndicators();
        if (!card) return;
        if (target && target.row.isConnected && target.row !== card) {
            list.insertBefore(card, target.pos === 'before' ? target.row : target.row.nextSibling);
            persistOrder();
        }
    });

    /* Touch / keyboard-friendly: up-down arrows (also handy with a mouse) */
    function refreshMoveButtons() {
        const all = rows();
        all.forEach((r, i) => {
            const up = r.querySelector('[data-move="up"]');
            const down = r.querySelector('[data-move="down"]');
            if (up) up.disabled = (i === 0);
            if (down) down.disabled = (i === all.length - 1);
        });
    }
    list.addEventListener('click', e => {
        const btn = e.target.closest && e.target.closest('[data-move]');
        if (!btn || btn.disabled) return;
        e.preventDefault();
        const row = btn.closest('.ts-sub-row');
        if (!row) return;
        if (btn.dataset.move === 'up' && row.previousElementSibling) {
            list.insertBefore(row, row.previousElementSibling);
            persistOrder();
        } else if (btn.dataset.move === 'down' && row.nextElementSibling) {
            list.insertBefore(row.nextElementSibling, row);
            persistOrder();
        }
        refreshMoveButtons();
    });
    refreshMoveButtons();
})();

document.addEventListener('DOMContentLoaded', updateChecklistUI);
</script>
@endpush
