@extends('layouts.app')

@section('title', $plan ? __('Edit Workout Plan') : __('Build Workout Plan'))

@push('styles')
<style>
    .wb-shell{padding:18px 22px 100px;background:#f7f9fc;min-height:100vh}.wb-wrap{max-width:1250px;margin:auto}.wb-head{display:flex;align-items:flex-start;gap:12px;margin-bottom:15px}.wb-head-main{flex:1}.wb-back{font-size:12px;color:#64748b;text-decoration:none}.wb-head h1{font-size:22px;font-weight:800;color:#0f172a;margin:10px 0 3px}.wb-head p{font-size:12px;color:#64748b;margin:0}.wb-btn{display:inline-flex;align-items:center;gap:6px;border:1px solid #dbe3ee;border-radius:9px;padding:8px 12px;font-size:12px;font-weight:700;text-decoration:none;color:#475569;background:#fff;cursor:pointer}.wb-btn:hover{color:#4338ca;border-color:#a5b4fc;background:#f8faff}.wb-btn.primary{background:#4f46e5;border-color:#4f46e5;color:#fff}.wb-btn.primary:hover{background:#4338ca;color:#fff}.wb-layout{display:grid;grid-template-columns:280px minmax(0,1fr);gap:14px;align-items:start}.wb-panel,.wb-day-panel{background:#fff;border:1px solid #e2e8f0;border-radius:14px;box-shadow:0 5px 18px rgba(15,23,42,.04)}.wb-panel{padding:16px;position:sticky;top:14px}.wb-label{display:block;font-size:10px;font-weight:800;letter-spacing:.07em;text-transform:uppercase;color:#64748b;margin:0 0 6px}.wb-field{margin-bottom:13px}.wb-input,.wb-select,.wb-textarea{width:100%;border:1px solid #dbe3ee;border-radius:8px;padding:8px 10px;font-size:12px;outline:0;color:#1e293b;background:#fff}.wb-textarea{min-height:90px;resize:vertical}.wb-input:focus,.wb-select:focus,.wb-textarea:focus{border-color:#6366f1;box-shadow:0 0 0 3px #eef2ff}.wb-week-nav{display:flex;flex-direction:column;gap:5px;margin-top:18px}.wb-day-tab{border:1px solid #eef2f7;background:#fafbfc;border-radius:9px;padding:9px 10px;text-align:left;cursor:pointer;color:#475569;display:flex;align-items:center;gap:8px}.wb-day-tab span:first-child{width:28px;height:28px;border-radius:8px;background:#eef2ff;color:#4338ca;display:grid;place-items:center;font-size:10px;font-weight:800}.wb-day-tab strong{font-size:12px;flex:1}.wb-day-tab small{font-size:10px;color:#94a3b8}.wb-day-tab.active{border-color:#a5b4fc;background:#f5f3ff;box-shadow:0 0 0 2px #eef2ff}.wb-day-tab.rest span:first-child{background:#f1f5f9;color:#94a3b8}.wb-day-tab.recovery span:first-child{background:#ecfeff;color:#0e7490}.wb-day-content{display:none}.wb-day-content.active{display:block}.wb-day-head{padding:16px;border-bottom:1px solid #eef2f7;display:flex;align-items:flex-start;gap:10px}.wb-day-head-main{flex:1}.wb-day-title{font-size:16px;font-weight:800;color:#1e293b}.wb-day-sub{font-size:11px;color:#64748b;margin-top:3px}.wb-day-body{padding:16px}.wb-type-row{display:flex;gap:6px;margin-bottom:14px;flex-wrap:wrap}.wb-type{position:relative}.wb-type input{position:absolute;opacity:0}.wb-type label{display:inline-flex;padding:6px 10px;border:1px solid #dbe3ee;border-radius:20px;font-size:11px;font-weight:700;color:#64748b;cursor:pointer}.wb-type input:checked+label{background:#eef2ff;border-color:#a5b4fc;color:#4338ca}.wb-type.recovery input:checked+label{background:#ecfeff;border-color:#67e8f9;color:#0e7490}.wb-type.rest input:checked+label{background:#f1f5f9;border-color:#cbd5e1;color:#475569}.wb-exercises{display:flex;flex-direction:column;gap:8px}.wb-ex{border:1px solid #e5eaf1;border-radius:10px;padding:10px;background:#fff}.wb-ex-top{display:flex;align-items:center;gap:7px}.wb-drag{color:#cbd5e1;cursor:grab}.wb-ex-top .wb-select{flex:1}.wb-remove{border:0;background:#fff;color:#94a3b8;padding:5px;cursor:pointer}.wb-remove:hover{color:#dc2626}.wb-ex-fields{display:grid;grid-template-columns:repeat(6,minmax(65px,1fr));gap:7px;margin:8px 0 0 25px}.wb-ex-field label{display:block;font-size:9px;color:#94a3b8;margin-bottom:3px}.wb-ex-field input,.wb-ex-field select{width:100%;border:1px solid #e5eaf1;border-radius:6px;padding:6px 5px;font-size:11px;min-width:0}.wb-ex-note{margin:8px 0 0 25px;width:calc(100% - 25px);border:1px solid #e5eaf1;border-radius:6px;padding:6px 8px;font-size:11px}.wb-add{margin-top:10px;border:1px dashed #a5b4fc;background:#f8faff;color:#4338ca;border-radius:8px;padding:8px 12px;font-size:11px;font-weight:800;cursor:pointer}.wb-rest-note{padding:20px 5px;text-align:center;color:#94a3b8;font-size:12px;background:#fafbfc;border-radius:9px}.wb-rules{margin-top:12px}.wb-rule-row{display:flex;gap:6px;margin-bottom:6px}.wb-rule-row input{flex:1}.wb-rule-remove{border:0;background:transparent;color:#94a3b8}.wb-savebar{position:fixed;bottom:0;left:240px;right:0;background:rgba(255,255,255,.96);border-top:1px solid #e2e8f0;padding:12px 22px;display:flex;justify-content:flex-end;gap:8px;z-index:10}.wb-error{font-size:12px}.wb-help{font-size:10px;color:#94a3b8;line-height:1.5}@media(max-width:900px){.wb-layout{grid-template-columns:1fr}.wb-panel{position:static}.wb-week-nav{display:grid;grid-template-columns:repeat(4,1fr)}.wb-day-tab{padding:7px}.wb-day-tab small{display:none}.wb-ex-fields{grid-template-columns:repeat(3,1fr)}}@media(max-width:600px){.wb-shell{padding:14px 10px 100px}.wb-head h1{font-size:18px}.wb-head .wb-btn{padding:7px}.wb-head .wb-btn span{display:none}.wb-week-nav{grid-template-columns:repeat(2,1fr)}.wb-day-body,.wb-day-head,.wb-panel{padding:12px}.wb-ex-fields{margin-left:0;grid-template-columns:repeat(2,1fr)}.wb-ex-note{margin-left:0;width:100%}.wb-savebar{left:0;padding:10px}.wb-savebar .wb-btn{flex:1;justify-content:center}}
</style>
@endpush

@php
    $defaultDays = collect($weekdays)->map(fn ($weekday, $index) => ['weekday' => $weekday, 'title' => __('Rest'), 'type' => 'rest', 'notes' => '', 'exercises' => []])->all();
    // Program order (DAY 1 first): the start date pins DAY 1, so the stored
    // sort order is the truth — never the start-rotated display order.
    $storedDays = $plan ? $plan->days->sortBy('sort_order')->values()->map(fn ($day) => ['weekday' => $day->weekday, 'title' => $day->title, 'type' => $day->type, 'notes' => $day->notes, 'exercises' => $day->exercises->map(fn ($item) => $item->only(['exercise_id','section','target_sets','rep_min','rep_max','duration_seconds','target_weight','target_rir','rest_seconds','tempo','side_mode','is_amrap','is_circuit','circuit_rounds','circuit_rest_seconds','alternatives','notes']))->values()->all()])->values()->all() : $defaultDays;
    $initialDays = old('days', $storedDays);
    $initialRules = old('rules', $plan?->rules->pluck('rule_text')->all() ?? []);
    $exerciseOptions = $exercises->map(fn ($exercise) => ['id' => $exercise->id, 'name' => $exercise->name, 'category' => $exercise->category])->values()->all();
@endphp

@section('content')
<div class="wb-shell"><div class="wb-wrap">
    <div class="wb-head"><div class="wb-head-main"><a class="wb-back" href="{{ route('workouts.plans.index') }}"><i class="bi bi-arrow-left"></i> {{ __('Workout plans') }}</a><h1>{{ $plan ? __('Edit workout plan') : __('Build a workout plan') }}</h1><p>{{ __('One structured week, seven days, reusable movements.') }}</p></div><a class="wb-btn" href="{{ route('workouts.exercises.index') }}"><i class="bi bi-heart-pulse"></i><span>{{ __('Exercise library') }}</span></a></div>
    @if($errors->any())<div class="alert alert-danger wb-error"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ $plan ? route('workouts.plans.update', $plan, false) : route('workouts.plans.store', [], false) }}" id="workoutBuilder">
        @csrf @if($plan) @method('PUT') @endif
        <div class="wb-layout">
            <aside class="wb-panel">
                <div class="wb-field"><label class="wb-label">{{ __('Plan name *') }}</label><input class="wb-input" name="title" required maxlength="160" value="{{ old('title', $plan?->title) }}" placeholder="{{ __('Week 13 — Training Plan') }}"></div>
                <div class="wb-field"><label class="wb-label">{{ __('Goal') }}</label><input class="wb-input" name="goal" value="{{ old('goal', $plan?->goal) }}" placeholder="{{ __('Strength + Muscle Gain') }}"></div>
                <div class="wb-field"><label class="wb-label">{{ __('Week number') }}</label><input class="wb-input" type="number" min="1" name="week_number" value="{{ old('week_number', $plan?->week_number) }}" placeholder="13"></div>
                <div class="wb-field"><label class="wb-label">{{ __('Start date') }}</label><x-jalali-date name="start_date" :value="old('start_date', $plan?->start_date?->format('Y-m-d'))" class="wb-input" /><p class="wb-help mt-1">{{ __('Day 1 of the plan lands on this date — today’s workout follows from it.') }}</p></div>
                <div class="wb-field"><label class="wb-label">{{ __('Status') }}</label><select class="wb-select" name="status"><option value="draft" @selected(old('status', $plan?->status ?? 'draft') === 'draft')>{{ __('Draft') }}</option><option value="active" @selected(old('status', $plan?->status) === 'active')>{{ __('Active') }}</option></select></div>
                <div class="wb-field">
                    <label class="wb-label">{{ __('Default workout time (optional)') }}</label>
                    <div style="display:grid;gap:10px;">
                        <div>
                            <div class="wb-help" style="margin:0 0 4px;font-weight:700;">{{ __('Start') }}</div>
                            <x-time-picker id="wPlanStart" name="default_start_time" :value="old('default_start_time', $plan?->default_start_time ? substr((string) $plan->default_start_time, 0, 5) : null)" :presets="['06:00', '07:00', '08:00', '12:00', '17:00', '18:00']" :show-now="false" :allow-empty="true" />
                        </div>
                        <div>
                            <div class="wb-help" style="margin:0 0 4px;font-weight:700;">{{ __('End') }}</div>
                            <x-time-picker id="wPlanEnd" name="default_end_time" :value="old('default_end_time', $plan?->default_end_time ? substr((string) $plan->default_end_time, 0, 5) : null)" :presets="['07:00', '08:00', '09:00', '13:00', '19:00', '20:00', '22:00']" :show-now="false" :allow-empty="true" />
                        </div>
                    </div>
                    <p class="wb-help mt-1">{{ __('Used by the daily timeline only; end must be after start.') }}</p>
                </div>
                <div class="wb-field"><label class="wb-label">{{ __('Plan notes') }}</label><textarea class="wb-textarea" name="description" placeholder="{{ __('Goal, context, general guidance...') }}">{{ old('description', $plan?->description) }}</textarea></div>
                <div class="wb-rules"><label class="wb-label">{{ __('Rules') }}</label><div id="rulesList"></div><button type="button" class="wb-add" onclick="addRule()"><i class="bi bi-plus"></i> {{ __('Add rule') }}</button><p class="wb-help mt-2">{{ __('Example: Main exercises → RIR 1–2') }}</p></div>
                <div class="wb-week-nav">@foreach($initialDays as $index => $day)<button type="button" class="wb-day-tab {{ $day['type'] }} {{ $index === 0 ? 'active' : '' }}" data-day-tab="{{ $index }}"><span>{{ __(strtoupper(substr($day['weekday'],0,2))) }}</span><strong data-day-label="{{ $index }}">{{ $day['title'] }}</strong><small data-day-count="{{ $index }}">{{ count($day['exercises'] ?? []) }}</small></button>@endforeach</div>
            </aside>
            <main>
                @foreach($initialDays as $index => $day)
                    <section class="wb-day-content {{ $index === 0 ? 'active' : '' }}" data-day-content="{{ $index }}">
                        <div class="wb-day-panel"><div class="wb-day-head"><div class="wb-day-head-main"><div class="wb-day-title" data-day-heading="{{ $index }}">{{ $day['title'] }}</div><div class="wb-day-sub">{{ __(ucfirst($day['weekday'])) }} · {{ __('Configure this day') }}</div></div><input type="hidden" name="days[{{ $index }}][weekday]" value="{{ $day['weekday'] }}"></div>
                            <div class="wb-day-body"><div class="wb-field"><label class="wb-label">{{ __('Day title *') }}</label><input class="wb-input day-title-input" data-index="{{ $index }}" name="days[{{ $index }}][title]" required maxlength="120" value="{{ $day['title'] }}"></div>
                                <div class="wb-type-row"><div class="wb-type"><input type="radio" id="day-{{ $index }}-training" name="days[{{ $index }}][type]" value="training" @checked($day['type'] === 'training')><label for="day-{{ $index }}-training"><i class="bi bi-lightning-charge"></i> {{ __('Training') }}</label></div><div class="wb-type recovery"><input type="radio" id="day-{{ $index }}-recovery" name="days[{{ $index }}][type]" value="recovery" @checked($day['type'] === 'recovery')><label for="day-{{ $index }}-recovery"><i class="bi bi-heart-pulse"></i> {{ __('Recovery') }}</label></div><div class="wb-type rest"><input type="radio" id="day-{{ $index }}-rest" name="days[{{ $index }}][type]" value="rest" @checked($day['type'] === 'rest')><label for="day-{{ $index }}-rest"><i class="bi bi-moon"></i> {{ __('Rest') }}</label></div></div>
                                <div class="wb-field"><label class="wb-label">{{ __('Day notes') }}</label><textarea class="wb-textarea" name="days[{{ $index }}][notes]" placeholder="{{ __('Optional instructions or recovery notes...') }}">{{ $day['notes'] ?? '' }}</textarea></div>
                                <div class="wb-exercises" id="exercises-{{ $index }}"></div><button type="button" class="wb-add" onclick="addExercise({{ $index }})"><i class="bi bi-plus-lg"></i> {{ __('Add movement') }}</button><div class="wb-rest-note" data-rest-note="{{ $index }}" style="display:{{ $day['type'] === 'rest' && !count($day['exercises'] ?? []) ? 'block' : 'none' }};margin-top:10px;"><i class="bi bi-moon-stars"></i> {{ __('A rest day has no planned movements.') }}</div>
                            </div></div>
                    </section>
                @endforeach
            </main>
        </div>
        <div class="wb-savebar"><a class="wb-btn" href="{{ route('workouts.plans.index') }}">{{ __('Cancel') }}</a><button class="wb-btn primary" type="submit"><i class="bi bi-check-lg"></i> {{ $plan ? __('Save changes') : __('Create plan') }}</button></div>
    </form>
</div></div>
@endsection

@push('scripts')
<script>
const exerciseOptions = @json($exerciseOptions);
const initialDays = @json($initialDays);
const initialRules = @json($initialRules);
const I18N_FORM = {
    chooseMovement: @json(__('Choose movement...')),
    remove: @json(__('Remove')),
    section: @json(__('Section')),
    warmup: @json(__('Warm-up')),
    main: @json(__('Main')),
    accessory: @json(__('Accessory')),
    cooldown: @json(__('Cooldown')),
    sets: @json(__('Sets')),
    minReps: @json(__('Min reps')),
    maxReps: @json(__('Max reps')),
    rirTarget: @json(__('RIR target')),
    restSec: @json(__('Rest (sec)')),
    durationSec: @json(__('Duration (sec)')),
    weight: @json(__('Weight')),
    tempo: @json(__('Tempo')),
    side: @json(__('Side')),
    both: @json(__('Both')),
    perSide: @json(__('Per side')),
    alternating: @json(__('Alternating')),
    amrap: @json(__('AMRAP')),
    no: @json(__('No')),
    yes: @json(__('Yes')),
    circuit: @json(__('Circuit')),
    circuitRounds: @json(__('Circuit rounds')),
    roundRestSec: @json(__('Round rest (sec)')),
    altMovements: @json(__('Optional alternative movements')),
    movementNotes: @json(__('Movement notes, tempo cue, safety instruction...')),
    rulePlaceholder: @json(__('e.g. Form over reps')),
    untitledDay: @json(__('Untitled day'))
};
const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
const optionMarkup = selected => '<option value="">' + I18N_FORM.chooseMovement + '</option>' + exerciseOptions.map(e => `<option value="${e.id}" ${String(e.id) === String(selected) ? 'selected' : ''}>${esc(e.name)}${e.category ? ' · ' + esc(e.category) : ''}</option>`).join('');
const alternativeMarkup = selected => exerciseOptions.map(e => `<option value="${e.id}" ${(selected || []).map(String).includes(String(e.id)) ? 'selected' : ''}>${esc(e.name)}</option>`).join('');
const rowState = {};
function addExercise(dayIndex, values = {}) {
    const container = document.getElementById('exercises-' + dayIndex);
    const index = rowState[dayIndex] ?? container.children.length;
    rowState[dayIndex] = index + 1;
    const prefix = `days[${dayIndex}][exercises][${index}]`;
    const row = document.createElement('div'); row.className = 'wb-ex';
    row.innerHTML = `<div class="wb-ex-top"><i class="bi bi-grip-vertical wb-drag"></i><select class="wb-select" name="${prefix}[exercise_id]" required>${optionMarkup(values.exercise_id)}</select><button class="wb-remove" type="button" title="${I18N_FORM.remove}"><i class="bi bi-x-lg"></i></button></div>
        <div class="wb-ex-fields"><div class="wb-ex-field"><label>${I18N_FORM.section}</label><select name="${prefix}[section]"><option value="warmup" ${values.section === 'warmup' ? 'selected' : ''}>${I18N_FORM.warmup}</option><option value="main" ${!values.section || values.section === 'main' ? 'selected' : ''}>${I18N_FORM.main}</option><option value="accessory" ${values.section === 'accessory' ? 'selected' : ''}>${I18N_FORM.accessory}</option><option value="cooldown" ${values.section === 'cooldown' ? 'selected' : ''}>${I18N_FORM.cooldown}</option></select></div><div class="wb-ex-field"><label>${I18N_FORM.sets}</label><input type="number" min="1" max="99" name="${prefix}[target_sets]" value="${esc(values.target_sets)}"></div><div class="wb-ex-field"><label>${I18N_FORM.minReps}</label><input type="number" min="1" name="${prefix}[rep_min]" value="${esc(values.rep_min)}"></div><div class="wb-ex-field"><label>${I18N_FORM.maxReps}</label><input type="number" min="1" name="${prefix}[rep_max]" value="${esc(values.rep_max)}"></div><div class="wb-ex-field"><label>${I18N_FORM.rirTarget}</label><input type="number" min="0" max="10" step="0.5" name="${prefix}[target_rir]" value="${esc(values.target_rir)}"></div><div class="wb-ex-field"><label>${I18N_FORM.restSec}</label><input type="number" min="0" name="${prefix}[rest_seconds]" value="${esc(values.rest_seconds)}"></div><div class="wb-ex-field"><label>${I18N_FORM.durationSec}</label><input type="number" min="1" name="${prefix}[duration_seconds]" value="${esc(values.duration_seconds)}"></div><div class="wb-ex-field"><label>${I18N_FORM.weight}</label><input type="number" min="0" step="0.01" name="${prefix}[target_weight]" value="${esc(values.target_weight)}"></div><div class="wb-ex-field"><label>${I18N_FORM.tempo}</label><input type="text" maxlength="40" name="${prefix}[tempo]" value="${esc(values.tempo)}" placeholder="3-1-1"></div><div class="wb-ex-field"><label>${I18N_FORM.side}</label><select name="${prefix}[side_mode]"><option value="">${I18N_FORM.both}</option><option value="per_side" ${values.side_mode === 'per_side' ? 'selected' : ''}>${I18N_FORM.perSide}</option><option value="alternating" ${values.side_mode === 'alternating' ? 'selected' : ''}>${I18N_FORM.alternating}</option></select></div><div class="wb-ex-field"><label>${I18N_FORM.amrap}</label><select name="${prefix}[is_amrap]"><option value="0">${I18N_FORM.no}</option><option value="1" ${values.is_amrap ? 'selected' : ''}>${I18N_FORM.yes}</option></select></div><div class="wb-ex-field"><label>${I18N_FORM.circuit}</label><select name="${prefix}[is_circuit]"><option value="0">${I18N_FORM.no}</option><option value="1" ${values.is_circuit ? 'selected' : ''}>${I18N_FORM.yes}</option></select></div></div>
        <div class="wb-ex-fields"><div class="wb-ex-field"><label>${I18N_FORM.circuitRounds}</label><input type="number" min="1" max="30" name="${prefix}[circuit_rounds]" value="${esc(values.circuit_rounds)}"></div><div class="wb-ex-field"><label>${I18N_FORM.roundRestSec}</label><input type="number" min="0" name="${prefix}[circuit_rest_seconds]" value="${esc(values.circuit_rest_seconds)}"></div></div><select class="wb-select mt-2" name="${prefix}[alternatives][]" multiple title="${I18N_FORM.altMovements}">${alternativeMarkup(values.alternatives)}</select><input class="wb-ex-note" maxlength="2000" name="${prefix}[notes]" value="${esc(values.notes)}" placeholder="${I18N_FORM.movementNotes}">`;
    row.querySelector('.wb-remove').addEventListener('click', () => { row.remove(); updateDayCount(dayIndex); });
    container.appendChild(row); updateDayCount(dayIndex);
}
function updateDayCount(dayIndex) { const count = document.querySelectorAll(`#exercises-${dayIndex} .wb-ex`).length; document.querySelector(`[data-day-count="${dayIndex}"]`).textContent = count; const type = document.querySelector(`input[name="days[${dayIndex}][type]"]:checked`)?.value; document.querySelector(`[data-rest-note="${dayIndex}"]`).style.display = type === 'rest' && count === 0 ? 'block' : 'none'; }
function addRule(value = '') { const list = document.getElementById('rulesList'), index = list.children.length; const row = document.createElement('div'); row.className = 'wb-rule-row'; row.innerHTML = `<input class="wb-input" name="rules[${index}]" maxlength="500" value="${esc(value)}" placeholder="${I18N_FORM.rulePlaceholder}"><button type="button" class="wb-rule-remove"><i class="bi bi-x-lg"></i></button>`; row.querySelector('button').onclick = () => row.remove(); list.appendChild(row); }
document.querySelectorAll('[data-day-tab]').forEach(tab => tab.addEventListener('click', () => { const index = tab.dataset.dayTab; document.querySelectorAll('[data-day-tab], [data-day-content]').forEach(el => el.classList.remove('active')); tab.classList.add('active'); document.querySelector(`[data-day-content="${index}"]`).classList.add('active'); }));
document.querySelectorAll('.day-title-input').forEach(input => input.addEventListener('input', () => { document.querySelector(`[data-day-label="${input.dataset.index}"]`).textContent = input.value || I18N_FORM.untitledDay; document.querySelector(`[data-day-heading="${input.dataset.index}"]`).textContent = input.value || I18N_FORM.untitledDay; }));
document.querySelectorAll('input[type="radio"][name*="[type]"]').forEach(input => input.addEventListener('change', () => updateDayCount(input.name.match(/days\[(\d+)\]/)[1])));
initialDays.forEach((day, dayIndex) => (day.exercises || []).forEach(exercise => addExercise(dayIndex, exercise))); initialRules.forEach(rule => addRule(rule));
// Submit the builder as JSON instead of urlencoded form data.
// Some Windows php-cgi stacks (Apache + mod_fcgid) silently deliver an
// EMPTY $_POST for urlencoded bodies larger than ~16KB (the raw body is
// intact in php://input, so the CSRF token check fails with a 419 that
// has nothing to do with the session). A JSON body is decoded by Laravel
// from php://input and parses fine at any size. CSRF is still enforced
// via the X-CSRF-TOKEN header (plus _token in the payload) — unlike a
// CSRF exemption, this keeps the protection intact.
(function () {
    const form = document.getElementById('workoutBuilder');
    if (!form || form.dataset.jsonSubmit === '1') return;
    form.dataset.jsonSubmit = '1';
    const saveBtn = form.querySelector('button[type="submit"]');
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const parseName = name => {
        const parts = [];
        const re = /([^\[\]]+)|\[(.*?)\]/g;
        let m;
        while ((m = re.exec(name)) !== null) parts.push(m[1] !== undefined ? m[1] : m[2]);
        return parts;
    };
    const assignDeep = (root, parts, value) => {
        let node = root;
        for (let i = 0; i < parts.length; i++) {
            const key = parts[i];
            const last = i === parts.length - 1;
            const next = parts[i + 1];
            const nextIsArray = next === '' || /^\d+$/.test(next || '');
            if (key === '') {
                if (last) { node.push(value); return; }
                const holder = nextIsArray ? [] : {};
                node.push(holder);
                node = holder;
                continue;
            }
            if (last) {
                if (key in node) {
                    if (!Array.isArray(node[key])) node[key] = [node[key]];
                    node[key].push(value);
                } else node[key] = value;
                return;
            }
            if (!(key in node) || typeof node[key] !== 'object' || node[key] === null) node[key] = nextIsArray ? [] : {};
            node = node[key];
        }
    };
    const compact = node => {
        if (Array.isArray(node)) return node.filter(v => v !== null && v !== undefined).map(compact);
        if (node && typeof node === 'object') {
            const out = {};
            Object.keys(node).forEach(k => { out[k] = compact(node[k]); });
            return out;
        }
        return node;
    };
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (form.dataset.sending === '1') return;
        const data = {};
        new FormData(form).forEach((value, name) => assignDeep(data, parseName(name), value));
        const payload = compact(data);
        form.dataset.sending = '1';
        const originalLabel = saveBtn ? saveBtn.innerHTML : '';
        if (saveBtn) { saveBtn.disabled = true; saveBtn.innerHTML = '...'; }
        try {
            const res = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'text/html,application/xhtml+xml', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify(payload),
            });
            // Laravel answers with a redirect (success → edit page, errors
            // → back with messages). fetch follows it; loading the final
            // URL renders the page together with the flashed messages.
            window.location.assign(res.url);
        } catch (err) {
            form.dataset.sending = '';
            if (saveBtn) { saveBtn.disabled = false; saveBtn.innerHTML = originalLabel; }
            form.submit();
        }
    });
})();
</script>
@endpush
