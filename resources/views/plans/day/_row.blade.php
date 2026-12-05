{{-- Daily execution row. Execution state for task-linked items is derived
     from the task; standalone items use their own execution_status. --}}
@php
    $exec = $item->executionState();
    $isBundleRow = (bool) ($item->is_bundle ?? false);
    $bMembersRow = $isBundleRow ? $item->members : collect();
    $bDoneRow = $bMembersRow->where('status', 'done')->count();
    $linkedSeconds = (int) $item->timeEntries->where('status', \App\Models\TimeEntry::STATUS_STOPPED)->sum('duration_seconds');
    $linkedQty = (float) $item->dayLogs->sum('amount');
    $running = $item->timeEntries->firstWhere(fn ($e) => in_array($e->status, [\App\Models\TimeEntry::STATUS_RUNNING, \App\Models\TimeEntry::STATUS_PAUSED], true));
    $isDone = $exec['key'] === 'completed';
@endphp
<div class="px-item{{ $isDone ? ' is-done' : '' }}"
     draggable="true"
     data-item
     data-id="{{ $item->id }}"
     data-date="{{ $item->date->toDateString() }}"
     data-period="{{ $item->period ?? '' }}"
     data-task-id="{{ $item->task_id ?? '' }}"
     data-title="{{ $item->task?->title ?? $item->title ?? '' }}"
     data-standalone="{{ $item->task_id ? '0' : '1' }}"
     data-execution="{{ $item->execution_status }}">
    <span class="pw-grip"><i class="bi bi-grip-vertical"></i></span>
    <div class="pw-item-main">
        <p class="pw-item-title">{{ $isBundleRow ? ($item->title ?? __('Study bundle')) : ($item->task?->title ?? $item->title) }}</p>
        @if($isBundleRow)
            <p style="margin:0 0 4px;font-size:11px;color:#64748b;font-weight:600;">{{ app_num($bMembersRow->count()) }} {{ __('topics') }} · {{ app_num($bDoneRow) }}/{{ app_num($bMembersRow->count()) }}</p>
            <details style="margin:0 0 4px;">
                <summary style="font-size:11.5px;font-weight:800;color:#047857;cursor:pointer;min-height:44px;display:inline-flex;align-items:center;">{{ __('Members') }}</summary>
                <div style="display:flex;flex-direction:column;gap:4px;margin-top:4px;">
                    @foreach($bMembersRow as $bm)
                        <div style="display:flex;align-items:center;gap:6px;font-size:12px;">
                            <button type="button" data-bundle-check data-task="{{ $bm->task_id }}" data-checked="{{ ($bm->status ?? null) === 'done' ? '1' : '0' }}" aria-label="{{ __('Toggle member') }}" style="width:44px;height:44px;border:1px solid #e2e8f0;background:#fff;border-radius:8px;cursor:pointer;flex-shrink:0;">{{ ($bm->status ?? null) === 'done' ? '☑' : '☐' }}</button>
                            <span style="flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $bm->task?->title ?? ('#'.$bm->task_id) }}</span>
                            <a href="{{ route('tasks.show', $bm->task_id) }}" style="color:#059669;" aria-label="{{ __('Open task') }}">↗</a>
                        </div>
                    @endforeach
                </div>
            </details>
        @endif
        <div class="pw-item-meta">
            @if($item->task?->project)
                <span class="pw-chip project"><i class="bi bi-folder"></i> {{ $item->task->project->name }}</span>
            @elseif($item->task_id)
                <span class="pw-chip task"><i class="bi bi-check2-square"></i> {{ __('Task') }}</span>
            @else
                <span class="pw-chip standalone"><i class="bi bi-sticky"></i> {{ __('Personal') }}</span>
            @endif
            @if($item->expected_minutes)
                <span class="pw-chip"><i class="bi bi-stopwatch"></i> {{ app_num($item->expected_minutes) }}{{ __('min') }}</span>
            @endif
            @if($item->expected_quantity !== null)
                <span class="pw-chip"><i class="bi bi-layers"></i> {{ app_num(rtrim(rtrim(number_format((float) $item->expected_quantity, 2, '.', ''), '0'), '.')) }} {{ $item->quantity_unit ?? '' }}</span>
            @endif
            <span class="pw-chip exec-{{ $exec['key'] }}"><i class="bi bi-activity"></i> {{ $exec['label'] }}</span>
            @if($linkedSeconds > 0)
                <span class="pw-chip actual"><i class="bi bi-clock"></i> {{ \App\Models\TimeEntry::formatDuration($linkedSeconds) }}</span>
            @endif
            @if($linkedQty > 0)
                <span class="pw-chip actual"><i class="bi bi-journal-check"></i> {{ app_num(rtrim(rtrim(number_format($linkedQty, 2, '.', ''), '0'), '.')) }}</span>
            @endif
            @php
                $psRow = isset($planStats) ? ($planStats[$item->task_id] ?? null) : null;
                $partRow = null;
                if ($psRow && !empty($psRow['parts'])) {
                    foreach ($psRow['parts'] as $pt) {
                        if ((int) $pt['plan_item_id'] === (int) $item->id) { $partRow = $pt; break; }
                    }
                }
            @endphp
            @if($partRow)
                <span class="pw-chip" style="background:#f5f3ff;color:#6d28d9;">{{ __('Part :pos of :total', ['pos' => $partRow['position'], 'total' => $partRow['total']]) }}@if($partRow['percent'] !== null) · {{ $partRow['percent'] }}%@endif</span>
            @endif
            @if($running)
                <span class="pw-chip running"><i class="bi bi-record-circle"></i> {{ __('Timer running') }}</span>
            @endif
            @include('plans._share-chips', ['item' => $item])
        </div>
        @if($item->task && $item->task->status === 'completed' && $item->task->completed_at)
            <p class="pw-exec-note">{{ __('Completed :date', ['date' => app_date($item->task->completed_at)]) }}</p>
        @endif
    </div>
    <div class="pw-item-actions">
        @if($isBundleRow)
            @php $bUnrec = isset($unrecordedBundles) && isset($unrecordedBundles[(int) $item->id]); @endphp
            @if($bUnrec)
                <span class="pw-chip" style="background:#f8fafc;border:1px dashed #cbd5e1;color:#475569;">{{ __('Result not recorded') }}</span>
                <button type="button" class="pw-mini-btn" data-bundle-finish="{{ $item->id }}" title="{{ __('Record result') }}" aria-label="{{ __('Record result') }}" style="width:auto;padding:0 10px;min-height:44px;font-size:12px;font-weight:800;border-color:#059669;color:#059669;">{{ __('Record') }}</button>
            @else
                <button type="button" class="pw-mini-btn" data-bundle-timer="{{ $item->id }}" title="{{ __('Start') }}" aria-label="{{ __('Start') }}" style="border-color:#059669;color:#059669;"><i class="bi bi-play-fill"></i></button>
            @endif
        @elseif($item->task_id)
            <a class="pw-mini-btn" href="{{ route('tasks.show', $item->task_id) }}" title="{{ __('Open task') }}"><i class="bi bi-box-arrow-up-right"></i></a>
        @endif
        <button type="button" class="pw-mini-btn" data-action="timer" title="{{ __('Start timer') }}"><i class="bi bi-play-fill"></i></button>
        <button type="button" class="pw-mini-btn" data-action="log" title="{{ __('Log actual work') }}"><i class="bi bi-journal-plus"></i></button>
        <button type="button" class="pw-mini-btn danger" data-action="delete" title="{{ __('Delete') }}"><i class="bi bi-trash"></i></button>
    </div>
</div>
