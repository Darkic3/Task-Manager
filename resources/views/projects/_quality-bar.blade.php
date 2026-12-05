@php
    use App\Services\Measure\ProjectMeasureResolver;
    $qbIds = $project->descendantProjectIds();
    $qbTasks = \App\Models\Task::where('user_id', $project->user_id)->whereIn('project_id', $qbIds)->get(['id', 'parent_id', 'project_id', 'user_id', 'volume', 'planned_pages']);
    $qbParentIds = $qbTasks->pluck('parent_id')->filter()->map(fn ($v) => (int) $v)->unique()->flip();
    $qbLeaves = $qbTasks->filter(fn ($t) => ! isset($qbParentIds[(int) $t->id]))->values();
    $qbResolved = ProjectMeasureResolver::forTasks($qbLeaves);
    $qbWith = 0;
    foreach ($qbLeaves as $t) {
        $k = $qbResolved[(int) $t->id]['kind'] ?? null;
        $has = $k === 'reading' ? $t->planned_pages !== null : $t->volume !== null;
        if ($has) $qbWith++;
    }
    $qbTotal = $qbLeaves->count();
    $qbPct = $qbTotal > 0 ? (int) round($qbWith / $qbTotal * 100) : 100;
    $qbProfile = null;
    try { $qbProfile = ProjectMeasureResolver::forProject($project); } catch (\Throwable $e) { $qbProfile = null; }
    $qbRateMissing = $qbProfile && in_array($qbProfile['kind'] ?? null, ['reading', 'practice', 'items'], true) && ($qbProfile['rate_per_hour'] ?? null) === null;
@endphp
<div class="pj-quality" data-quality-bar style="margin-top:12px;border:1px solid #e5e7eb;background:#fff;border-radius:8px;padding:10px 12px;">
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
        <span style="font-size:12px;font-weight:700;color:#1f2328;">{{ __('Tasks with volume') }}: {{ $qbWith }}/{{ $qbTotal }} ({{ $qbPct }}%)</span>
        <div style="flex:1;min-width:120px;height:6px;background:#eef0f2;border-radius:4px;overflow:hidden;">
            <span style="display:block;height:100%;width:{{ $qbPct }}%;background:{{ $qbPct >= 70 ? '#30a46c' : '#f59e0b' }};"></span>
        </div>
        @if($qbTotal > 0 && $qbPct < 70)
            <span style="font-size:11.5px;font-weight:600;color:#ad6800;">{{ __('Less than 70% of tasks have volume') }}</span>
        @endif
        @if($qbRateMissing)
            <span style="font-size:11.5px;font-weight:600;color:#6b6f78;">{{ __('Speed not defined') }}</span>
        @endif
        @if($qbTotal > $qbWith)
            <a href="{{ route('projects.tasks.index', $project) }}?without_volume=1" style="font-size:12px;font-weight:600;">{{ __('Tasks without volume') }}</a>
        @endif
    </div>
</div>
