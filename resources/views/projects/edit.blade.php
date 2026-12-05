@extends('layouts.app')

@section('title', __('Edit') . ' ' . $project->name)

@push('styles')
<style>
/* ── Project Edit – minimal ──────────────────────────────── */
.main-content { padding:20px 24px 48px; background:#fafafa; min-height:100vh; }
.pe-wrap { max-width:720px; margin:0 auto; }

.pe-topbar { display:flex; align-items:center; gap:10px; margin-bottom:14px; }
.pe-back {
    display:inline-flex; align-items:center; gap:6px; font-size:13px; font-weight:500;
    color:#8b8d98; text-decoration:none; min-width:0;
}
.pe-back:hover { color:#7c3aed; }
.pe-back span { color:#1f2328; font-weight:600; max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }

.pe-form {
    background:white; border:1px solid #e5e7eb; border-radius:8px; padding:22px;
}
.pe-title-input {
    width:100%; font-size:18px; font-weight:700; color:#1f2328; line-height:1.4;
    padding:8px 10px; margin:4px 0 12px; border:none; border-radius:6px; outline:none;
    background:transparent; word-break:break-word;
}
.pe-title-input:focus { background:#f7f8fa; box-shadow:inset 0 0 0 1.5px #7c3aed; }
.pe-inline-lbl { font-size:10.5px; font-weight:700; color:#aeb2ba; text-transform:uppercase; letter-spacing:.4px; }

.pe-chip-row { display:flex; align-items:center; flex-wrap:wrap; gap:6px; margin-bottom:12px; }
.pe-sep { color:#dfe1e6; }

.pe-chip-opt { position:relative; }
.pe-chip-opt input { position:absolute; opacity:0; width:0; height:0; }
.pe-chip {
    display:inline-flex; align-items:center; gap:6px; padding:4px 11px; border-radius:20px;
    border:1px solid #e5e7eb; font-size:11.5px; font-weight:600; color:#6b6f78;
    cursor:pointer; user-select:none; transition:all .12s; background:white;
}
.pe-chip:hover { border-color:#c4b5fd; color:#7c3aed; }
.pe-dot { width:7px; height:7px; border-radius:50%; background:currentColor; flex-shrink:0; }
.chip-not-started .pe-dot { background:#9ca3af; }
.chip-in-progress .pe-dot { background:#7c3aed; }
.chip-completed   .pe-dot { background:#29774b; }
.chip-closed      .pe-dot { background:#aeb2ba; }
.chip-not-started input:checked + .pe-chip { color:#6b6f78; border-color:#9ca3af; background:#eef0f2; }
.chip-in-progress input:checked + .pe-chip { color:#7c3aed; border-color:#7c3aed; background:#ece9fd; }
.chip-completed   input:checked + .pe-chip { color:#29774b; border-color:#29774b; background:#e3f5ec; }
.chip-closed      input:checked + .pe-chip { color:#aeb2ba; border-color:#aeb2ba; background:#f2f3f5; }

.pe-grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-top:14px; }
.pe-field label {
    display:block; font-size:11px; font-weight:600; color:#8b8d98; margin-bottom:5px;
}
.pe-input {
    width:100%; border:1px solid #e5e7eb; border-radius:6px; padding:8px 10px;
    font-size:13px; color:#1f2328; background:white; outline:none; box-sizing:border-box;
}
.pe-input:focus { border-color:#7c3aed; box-shadow:0 0 0 3px rgba(124,58,237,.08); }
.pe-input.is-invalid { border-color:#e5484d; }
.invalid-feedback { display:block; margin-top:4px; font-size:11px; color:#e5484d; font-weight:500; }

.pe-editor-wrap {
    border:1px solid #e5e7eb; border-radius:6px; overflow:hidden; margin-bottom:12px; transition:border-color .12s;
}
.pe-editor-wrap:focus-within { border-color:#7c3aed; }
.pe-editor-wrap .ql-toolbar { border:none; border-bottom:1px solid #eef0f2; background:#fafbfc; padding:6px 10px; }
.pe-editor-wrap .ql-container { border:none; font-family:inherit; font-size:13.5px; }
.pe-editor-wrap .ql-editor { min-height:120px; padding:10px 12px; color:#3d4149; line-height:1.7; }
.pe-editor-wrap .ql-editor.ql-blank::before { color:#aeb2ba; font-style:normal; left:12px; }

.pe-actions-bar {
    display:flex; align-items:center; justify-content:flex-end; gap:8px;
    margin-top:18px; padding-top:14px; border-top:1px solid #eef0f2;
}
.pe-cancel {
    padding:7px 16px; border-radius:6px; border:1px solid #e5e7eb; background:white;
    color:#3d4149; font-size:13px; font-weight:600; text-decoration:none;
}
.pe-cancel:hover { border-color:#c4b5fd; color:#7c3aed; }
.pe-save {
    padding:7px 20px; border-radius:6px; border:none; background:#7c3aed; color:white;
    font-size:13px; font-weight:600; cursor:pointer; display:inline-flex; align-items:center; gap:6px;
}
.pe-save:hover { background:#6d28d9; }

.pe-danger {
    margin-top:14px; display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap;
    border:1px solid #fdebec; border-radius:6px; padding:12px 16px; background:white;
}
.pe-danger-text h6 { font-size:13px; font-weight:600; color:#1f2328; margin:0 0 2px; }
.pe-danger-text p  { font-size:12px; color:#8b8d98; margin:0; }
.pe-btn-danger {
    padding:6px 16px; border-radius:6px; border:1px solid #fca5a5; background:white;
    color:#e5484d; font-size:12.5px; font-weight:600; cursor:pointer; white-space:nowrap;
    display:inline-flex; align-items:center; gap:6px;
}
.pe-btn-danger:hover { background:#e5484d; border-color:#e5484d; color:white; }

@media(max-width:640px) {
    .main-content { padding:14px 14px 40px; }
    .pe-form { padding:16px; }
    .pe-grid { grid-template-columns:1fr; }
    .pe-back span { max-width:120px; }
}
</style>
@endpush

@section('content')
<div class="main-content">
<div class="pe-wrap">

    <div class="pe-topbar">
        <a href="{{ $backUrl ?? route('projects.show', $project) }}" class="pe-back">
            <i class="bi bi-arrow-left"></i> {{ __('Back') }}
        </a>
    </div>

    <form action="{{ route('projects.update', $project) }}" method="POST" id="editProjectForm" class="pe-form">
        @csrf
        @method('PUT')
        <input type="hidden" name="return_to" value="{{ $backUrl ?? route('projects.show', $project) }}">

        @php
            $statusMap = [
                'not_started' => ['label'=>'Not Started', 'class'=>'not-started'],
                'in_progress' => ['label'=>'In Progress', 'class'=>'in-progress'],
                'completed'   => ['label'=>'Completed',   'class'=>'completed'],
                'closed'      => ['label'=>'Closed',      'class'=>'closed'],
            ];
        @endphp

        {{-- Name --}}
        <label for="name" class="pe-inline-lbl">{{ __('Project name') }}</label>
        <input type="text" name="name" id="name"
               class="pe-title-input {{ $errors->has('name') ? 'is-invalid' : '' }}"
               value="{{ old('name', $project->name) }}" placeholder="{{ __('Project name') }}" required>
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror

        {{-- Status chips --}}
        <div class="pe-chip-row">
            <span class="pe-inline-lbl" style="margin-right:2px;">{{ __('Status') }}</span>
            @foreach($statusMap as $key => $info)
                <span class="pe-chip-opt chip-{{ $info['class'] }}">
                    <input type="radio" name="status" id="status_{{ $key }}" value="{{ $key }}"
                        {{ old('status', $project->status) == $key ? 'checked' : '' }}>
                    <label for="status_{{ $key }}" class="pe-chip">
                        <span class="pe-dot"></span> {{ __($info['label']) }}
                    </label>
                </span>
            @endforeach
            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        {{-- Description --}}
        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="pe-editor-wrap">
            <div id="quill-editor"></div>
            <textarea name="description" id="description" style="display:none;">{{ old('description', $project->description) }}</textarea>
        </div>

        {{-- Parent / Type --}}
        <div class="pe-grid">
            <div class="pe-field">
                <label for="parent_id">{{ __('Parent project') }}</label>
                <select name="parent_id" id="parent_id"
                        class="pe-input {{ $errors->has('parent_id') ? 'is-invalid' : '' }}">
                    <option value="">{{ __('None (top-level)') }}</option>
                    @foreach($parentOptions as $opt)
                        <option value="{{ $opt->id }}"
                            {{ (string) old('parent_id', $project->parent_id ?? '') === (string) $opt->id ? 'selected' : '' }}>
                            {{ $opt->name }}
                        </option>
                    @endforeach
                </select>
                @error('parent_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="pe-field">
                <label for="type">{{ __('Type') }}</label>
                <select name="type" id="type"
                        class="pe-input {{ $errors->has('type') ? 'is-invalid' : '' }}">
                    @foreach(['project' => 'Project', 'subproject' => 'Sub-project', 'lesson' => 'Lesson', 'chapter' => 'Chapter', 'section' => 'Section'] as $val => $label)
                        <option value="{{ $val }}" {{ old('type', $project->type ?? 'project') === $val ? 'selected' : '' }}>{{ __($label) }}</option>
                    @endforeach
                </select>
                @error('type')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="pe-field">
                <label for="start_date">{{ __('Start date') }}</label>
                <x-jalali-date name="start_date" id="start_date"
                       :value="old('start_date', $project->start_date ? \Carbon\Carbon::parse($project->start_date)->format('Y-m-d') : '')"
                       class="pe-input {{ $errors->has('start_date') ? 'is-invalid' : '' }}" />
                @error('start_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="pe-field">
                <label for="end_date">{{ __('End date') }}</label>
                <x-jalali-date name="end_date" id="end_date"
                       :value="old('end_date', $project->end_date ? \Carbon\Carbon::parse($project->end_date)->format('Y-m-d') : '')"
                       class="pe-input {{ $errors->has('end_date') ? 'is-invalid' : '' }}" />
                @error('end_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="pe-field">
                <label for="budget">{{ __('Budget (USD)') }}</label>
                <input type="number" name="budget" id="budget"
                       class="pe-input {{ $errors->has('budget') ? 'is-invalid' : '' }}"
                       value="{{ old('budget', $project->budget) }}" step="0.01" min="0" placeholder="0.00">
                @error('budget')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="pe-field">
                <label for="daily_goal_value">{{ __('Daily goal (min steps / day)') }}</label>
                <input type="number" name="daily_goal_value" id="daily_goal_value"
                       class="pe-input {{ $errors->has('daily_goal_value') ? 'is-invalid' : '' }}"
                       value="{{ old('daily_goal_value', $project->daily_goal_value) }}" min="1" max="10000" step="1"
                       placeholder="{{ __('e.g. 3 — empty disables') }}">
                @error('daily_goal_value')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="pe-field">
                <label for="daily_goal_unit">{{ __('Daily goal metric') }}</label>
                <select name="daily_goal_unit" id="daily_goal_unit"
                        class="pe-input {{ $errors->has('daily_goal_unit') ? 'is-invalid' : '' }}">
                    @foreach(['tasks' => 'Tasks (steps)', 'pages' => 'Pages (weight)', 'minutes' => 'Minutes (focus)'] as $val => $label)
                        <option value="{{ $val }}" {{ old('daily_goal_unit', $project->daily_goal_unit ?? 'tasks') === $val ? 'selected' : '' }}>{{ __($label) }}</option>
                    @endforeach
                </select>
                @error('daily_goal_unit')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>

        @php
            $mkKinds = config('measures.kinds', []);
            $mkCur = old('measure_kind', $project->measure_kind ?? '');
            $mkInherited = null;
            try {
                if ($project->parent_id) {
                    $mkAnchor = \App\Models\Project::where('user_id', auth()->id())->find($project->parent_id);
                    $mkInherited = $mkAnchor ? \App\Services\Measure\ProjectMeasureResolver::forProject($mkAnchor) : null;
                }
            } catch (\Throwable $e) { $mkInherited = null; }
        @endphp
        <div class="pe-grid" style="margin-top:14px;">
            <div class="pe-field">
                <label for="measure_kind">{{ __('Measure type') }}</label>
                <select name="measure_kind" id="measure_kind" class="pe-input {{ $errors->has('measure_kind') ? 'is-invalid' : '' }}">
                    <option value="">{{ __('No scale (inherit)') }}</option>
                    @foreach($mkKinds as $k => $m)
                        <option value="{{ $k }}" {{ (string) $mkCur === (string) $k ? 'selected' : '' }}>{{ $m['label_fa'] ?? $k }} ({{ $k }})</option>
                    @endforeach
                </select>
                @error('measure_kind')<div class="invalid-feedback">{{ $message }}</div>@enderror
                @if($mkInherited && empty($mkCur))
                    <div class="te-hint">{{ __('Inherited from parent') }}: {{ $mkInherited['kind'] }} / {{ $mkInherited['unit_label'] }}</div>
                @endif
            </div>
            <div class="pe-field">
                <label for="measure_unit_label">{{ __('Unit label override (optional)') }}</label>
                <input type="text" name="measure_unit_label" id="measure_unit_label" class="pe-input {{ $errors->has('measure_unit_label') ? 'is-invalid' : '' }}" value="{{ old('measure_unit_label', $project->measure_unit_label) }}" maxlength="30">
                @error('measure_unit_label')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="pe-field">
                <label for="rate_per_hour">{{ __('Rate (units per hour)') }}</label>
                <input type="number" name="rate_per_hour" id="rate_per_hour" class="pe-input {{ $errors->has('rate_per_hour') ? 'is-invalid' : '' }}" value="{{ old('rate_per_hour', $project->rate_per_hour) }}" step="0.01" min="0.01" max="100000" placeholder="{{ __('How many :unit do you do per hour?', ['unit' => 'واحد']) }}">
                <div class="te-hint"><label style="font-weight:400;"><input type="checkbox" id="rate_unknown" {{ old('rate_per_hour', $project->rate_per_hour ?? null) === null && !empty($mkCur) ? 'checked' : '' }}> {{ __("I don't know yet") }} ({{ __('Incomplete') }})</label></div>
                @error('rate_per_hour')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="pe-field">
                <label for="minutes_per_unit">{{ __('Minutes per occurrence') }}</label>
                <input type="number" name="minutes_per_unit" id="minutes_per_unit" class="pe-input {{ $errors->has('minutes_per_unit') ? 'is-invalid' : '' }}" value="{{ old('minutes_per_unit', $project->minutes_per_unit) }}" step="0.01" min="0.01" max="100000" placeholder="{{ __('How many minutes per occurrence?') }}">
                @error('minutes_per_unit')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="pe-field">
                <label for="total_volume">{{ __('Total volume (optional)') }}</label>
                <input type="number" name="total_volume" id="total_volume" class="pe-input {{ $errors->has('total_volume') ? 'is-invalid' : '' }}" value="{{ old('total_volume', $project->total_volume) }}" step="0.01" min="0" max="10000000">
                @error('total_volume')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <script>
        (function () {
            var sel = document.getElementById('measure_kind');
            var rate = document.getElementById('rate_per_hour');
            var unk = document.getElementById('rate_unknown');
            if (!sel) return;
            function sync() { if (unk && rate) { if (unk.checked) { rate.value = ''; rate.disabled = true; } else { rate.disabled = false; } } }
            sel.addEventListener('change', sync);
            if (unk) unk.addEventListener('change', sync);
            sync();
        })();
        </script>

        {{-- Action bar --}}
        @include('projects._quality-bar', ['project' => $project])
        <div class="pe-actions-bar">
            <a href="{{ $backUrl ?? route('projects.show', $project) }}" class="pe-cancel">{{ __('Cancel') }}</a>
            <button type="submit" class="pe-save">
                <i class="bi bi-check-lg"></i>{{ __('Save changes') }}
            </button>
        </div>
    </form>

    {{-- Danger Zone — minimal red row (kept per user choice) --}}
    <div class="pe-danger">
        <div class="pe-danger-text">
            <h6>{{ __('Delete this project') }}</h6>
            <p>{{ __('Permanently removes all tasks, files, and associated data. This cannot be undone.') }}</p>
        </div>
        <form action="{{ route('projects.destroy', $project) }}" method="POST" id="deleteForm">
            @csrf
            @method('DELETE')
            <button type="button" class="pe-btn-danger" onclick="confirmDelete()">
                <i class="bi bi-trash"></i>{{ __('Delete project') }}
            </button>
        </form>
    </div>

</div>
</div>
@endsection

@push('scripts')
<link href="{{ asset('assets/vendor/quill/quill.snow.css') }}" rel="stylesheet">
<script src="{{ asset('assets/vendor/quill/quill.min.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('editProjectForm');
    const startDateInput = document.getElementById('start_date');
    const endDateInput = document.getElementById('end_date');

    // Auto-set minimum end date based on start date
    startDateInput.addEventListener('change', function() {
        if (this.value) {
            endDateInput.min = this.value;
            if (endDateInput.value && endDateInput.value < this.value) {
                endDateInput.value = '';
            }
        }
    });

    // Form validation
    form.addEventListener('submit', function(e) {
        const name = document.getElementById('name').value.trim();

        if (!name) {
            e.preventDefault();
            alertSwal(@json(__('Please enter a project name.')), null, 'warning');
            return;
        }

        if (startDateInput.value && endDateInput.value) {
            if (new Date(endDateInput.value) < new Date(startDateInput.value)) {
                e.preventDefault();
                alertSwal(@json(__('End date cannot be before start date.')), null, 'warning');
                return;
            }
        }
    });

    // Initialize Quill editor
    var quill = new Quill('#quill-editor', {
        theme: 'snow',
        placeholder: @json(__('Describe your project goals, objectives, and key deliverables…')),
        modules: {
            toolbar: [
                ['bold', 'italic', 'underline', 'strike'],
                ['blockquote', 'code-block'],
                [{ 'header': 1 }, { 'header': 2 }],
                [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                ['link'],
                ['clean']
            ]
        }
    });

    var initialContent = document.getElementById('description').value;
    if (initialContent) {
        quill.root.innerHTML = initialContent;
    }

    quill.on('text-change', function() {
        document.getElementById('description').value = quill.root.innerHTML;
    });

    form.addEventListener('submit', function() {
        document.getElementById('description').value = quill.root.innerHTML;
    });
});

function confirmDelete() {
    const msg1 = @json(__('Are you sure you want to delete this project? This action cannot be undone and will remove all associated tasks, files, and data.'));
    const msg2 = @json(__('This is your final warning. Are you absolutely sure you want to permanently delete this project?'));
    
    confirmSwal(msg1, { isDelete: true }).then(ok1 => {
        if (ok1) {
            confirmSwal(document.getElementById('deleteForm'), msg2, { isDelete: true });
        }
    });
}
</script>
@endpush
