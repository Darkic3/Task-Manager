@extends('layouts.app')

@section('title', __('Bulk add tasks') . ' — ' . $project->name)

@section('content')
<div class="main-content" style="padding:20px 24px 48px;background:#fafafa;min-height:100vh;">
<div class="pe-wrap" style="max-width:760px;margin:0 auto;">
    <a href="{{ route('projects.show', $project) }}" class="pe-back" style="display:inline-flex;align-items:center;gap:6px;font-size:13px;color:#8b8d98;text-decoration:none;margin-bottom:14px;">
        <i class="bi bi-arrow-left"></i> {{ $project->name }}
    </a>

    <h1 style="font-size:18px;font-weight:800;color:#1f2328;margin:0 0 4px;">{{ __('Bulk add tasks') }}</h1>
    <p style="font-size:13px;color:#6b6f78;margin:0 0 6px;">
        {{ __('One task per line: title | volume | minutes (optional). Indent with 2 spaces, tab, or a leading dash for subtasks. Max :max lines.', ['max' => 300]) }}
    </p>
    @if($profile)
        <p style="font-size:12.5px;color:#6b6f78;margin:0 0 12px;">
            {{ __('Inherited from parent') }}: {{ $profile['kind'] }} / {{ $profile['unit_label'] }}
            @if(in_array($profile['kind'], ['reading', 'practice', 'items'], true) && ($profile['rate_per_hour'] ?? null) === null)
                · <span style="color:#ad6800;">{{ __('Speed not defined') }}</span>
            @endif
        </p>
    @endif

    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;">
        <label for="bulkContent" class="cu-label" style="display:block;font-size:11px;font-weight:700;color:#8a8f98;text-transform:uppercase;letter-spacing:.7px;margin-bottom:5px;">{{ __('Tasks list') }}</label>
        <textarea id="bulkContent" rows="14" style="width:100%;border:1px solid #e5e7eb;border-radius:6px;padding:10px 12px;font-size:13px;font-family:monospace;direction:ltr;text-align:left;" placeholder="Chapter 1 | 20&#10;  Lesson 1.1 | 8 | 30&#10;  Lesson 1.2 | 12&#10;- Lesson 1.3"></textarea>
        <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap;">
            <button type="button" id="bulkPreview" class="cu-btn-save" style="padding:7px 18px;background:#7c3aed;border:1px solid #7c3aed;color:#fff;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;">{{ __('Preview') }}</button>
            <button type="button" id="bulkConfirm" class="cu-btn-save" style="padding:7px 18px;background:#16a34a;border:1px solid #16a34a;color:#fff;border-radius:6px;font-size:13px;font-weight:600;cursor:pointer;display:none;">{{ __('Confirm and create') }}</button>
        </div>
        <div id="bulkResult" style="margin-top:14px;font-size:13px;"></div>
    </div>
</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var content = document.getElementById('bulkContent');
    var btnP = document.getElementById('bulkPreview');
    var btnC = document.getElementById('bulkConfirm');
    var box = document.getElementById('bulkResult');
    var key = (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()));
    var lastNodes = null;

    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
    function renderNodes(nodes, depth) {
        var html = '<ul style="margin:4px 0;padding-left:20px;">';
        nodes.forEach(function (n) {
            html += '<li>' + esc(n.title)
                + (n.volume !== null && n.volume !== undefined ? ' <span style="color:#7c3aed;">[' + esc(n.volume) + ']</span>' : ' <span style="color:#aeb2ba;">[—]</span>')
                + (n.minutes ? ' <span style="color:#6b6f78;">(' + esc(n.minutes) + 'm)</span>' : '')
                + ' <span style="color:#c1c4cc;font-size:11px;">L' + n.line + '</span>';
            if (n.children && n.children.length) html += renderNodes(n.children, depth + 1);
            html += '</li>';
        });
        return html + '</ul>';
    }

    btnP.addEventListener('click', function () {
        box.innerHTML = '…';
        btnC.style.display = 'none';
        fetch(@json(route('projects.bulk-tasks.preview', $project)), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '', 'Accept': 'application/json' },
            body: JSON.stringify({ content: content.value })
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); }).then(function (res) {
            var j = res.body;
            if (!j || j.ok !== true && !j.nodes) { box.innerHTML = '<span style="color:#e5484d;">' + esc(JSON.stringify(j)) + '</span>'; return; }
            var html = '';
            if (j.errors && j.errors.length) {
                html += '<div style="color:#e5484d;margin-bottom:8px;">' + j.errors.map(function (e) { return '<div>' + esc(e.line ? ('L' + e.line + ': ') : '') + esc(e.message) + '</div>'; }).join('') + '</div>';
            }
            html += '<div style="margin-bottom:8px;"><strong>' + j.total + '</strong> tasks · volume <strong>' + j.total_volume + '</strong> · without volume <strong>' + j.without_volume + '</strong>';
            if (j.rate_warning) html += ' · <span style="color:#ad6800;">' + esc(@json(__('Speed not defined'))) + '</span>';
            html += '</div>';
            html += renderNodes(j.nodes || [], 0);
            box.innerHTML = html;
            if ((!j.errors || !j.errors.length) && (j.nodes || []).length) btnC.style.display = '';
        }).catch(function (e) { box.innerHTML = '<span style="color:#e5484d;">' + esc(e.message) + '</span>'; });
    });

    btnC.addEventListener('click', function () {
        btnC.disabled = true;
        fetch(@json(route('projects.bulk-tasks.store', $project)), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '', 'Accept': 'application/json' },
            body: JSON.stringify({ content: content.value, idempotency_key: key })
        }).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); }).then(function (res) {
            if (res.status === 201 || res.status === 200) {
                window.location.href = @json(route('projects.show', $project));
            } else {
                btnC.disabled = false;
                box.innerHTML = '<div style="color:#e5484d;">' + esc(JSON.stringify(res.body)) + '</div>';
            }
        }).catch(function (e) { btnC.disabled = false; box.innerHTML = '<span style="color:#e5484d;">' + esc(e.message) + '</span>'; });
    });
})();
</script>
@endpush
