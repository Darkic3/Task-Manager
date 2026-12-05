@php
    $kinds = config('measures.kinds', []);
    $curKind = old('measure_kind', $project->measure_kind ?? '');
    $modes = [];
    foreach ($kinds as $k => $m) { $modes[$k] = $m['rate_mode'] ?? 'none'; }
    $inherited = null;
    try {
        $anchor = ($project?->parent_id ?? null)
            ? \App\Models\Project::where('user_id', auth()->id())->find($project->parent_id)
            : ($parent ?? null);
        $inherited = $anchor ? \App\Services\Measure\ProjectMeasureResolver::forProject($anchor) : null;
    } catch (\Throwable $e) { $inherited = null; }
    $unitNow = old('measure_unit_label', $project->measure_unit_label ?? '');
@endphp
<div class="cu-section" data-measure-section>
    <div class="cu-section-header">
        <span class="cu-section-icon purple"><i class="bi bi-speedometer2"></i></span>
        <span class="cu-section-title">{{ __('Scale and speed') }}</span>
    </div>
    <div class="cu-section-body">
        @if($inherited && empty($curKind))
            <div class="alert alert-info py-2" style="font-size:12px;">
                {{ __('Inherited from parent') }}: {{ $inherited['kind'] }} / {{ $inherited['unit_label'] }}
            </div>
        @endif
        <div class="cu-field-row cu-field">
            <div class="cu-field" style="margin-bottom:0;">
                <label for="measure_kind" class="cu-label">{{ __('Measure type') }}</label>
                <div class="cu-input-wrap">
                    <i class="bi bi-rulers"></i>
                    <select name="measure_kind" id="measure_kind"
                            class="cu-input no-icon {{ $errors->has('measure_kind') ? 'is-invalid' : '' }}"
                            style="padding-left:34px;" data-measure-kind data-modes='@json($modes)'>
                        <option value="">{{ __('No scale (inherit)') }}</option>
                        @foreach($kinds as $k => $m)
                            <option value="{{ $k }}" {{ (string) $curKind === (string) $k ? 'selected' : '' }}>{{ $m['label_fa'] ?? $k }} ({{ $k }})</option>
                        @endforeach
                    </select>
                </div>
                @error('measure_kind')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="cu-field" style="margin-bottom:0;">
                <label for="measure_unit_label" class="cu-label">{{ __('Unit label override (optional)') }}</label>
                <div class="cu-input-wrap">
                    <i class="bi bi-tag"></i>
                    <input type="text" name="measure_unit_label" id="measure_unit_label"
                           class="cu-input {{ $errors->has('measure_unit_label') ? 'is-invalid' : '' }}"
                           value="{{ $unitNow }}" maxlength="30">
                </div>
                @error('measure_unit_label')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="cu-field" style="margin-top:12px;" data-rate-uph>
            <label for="rate_per_hour" class="cu-label">{{ __('Rate (units per hour)') }}</label>
            <div class="cu-input-wrap">
                <i class="bi bi-lightning-charge"></i>
                <input type="number" name="rate_per_hour" id="rate_per_hour"
                       class="cu-input {{ $errors->has('rate_per_hour') ? 'is-invalid' : '' }}"
                       value="{{ old('rate_per_hour', $project->rate_per_hour ?? '') }}"
                       step="0.01" min="0.01" max="100000"
                       placeholder="{{ __('How many :unit do you do per hour?', ['unit' => $kinds[$curKind]['unit_label_fa'] ?? 'واحد']) }}">
            </div>
            <div class="form-check mt-1">
                <input type="checkbox" class="form-check-input" id="rate_unknown" data-rate-unknown
                    {{ old('rate_per_hour', $project->rate_per_hour ?? null) === null && !empty($curKind) ? 'checked' : '' }}>
                <label class="form-check-label" for="rate_unknown" style="font-size:12px;">{{ __("I don't know yet") }}
                    <span class="badge bg-warning text-dark">{{ __('Incomplete') }}</span></label>
            </div>
            @error('rate_per_hour')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="cu-field" style="margin-top:12px;" data-rate-mpu>
            <label for="minutes_per_unit" class="cu-label">{{ __('Minutes per occurrence') }}</label>
            <div class="cu-input-wrap">
                <i class="bi bi-clock"></i>
                <input type="number" name="minutes_per_unit" id="minutes_per_unit"
                       class="cu-input {{ $errors->has('minutes_per_unit') ? 'is-invalid' : '' }}"
                       value="{{ old('minutes_per_unit', $project->minutes_per_unit ?? '') }}"
                       step="0.01" min="0.01" max="100000"
                       placeholder="{{ __('How many minutes per occurrence?') }}">
            </div>
            @error('minutes_per_unit')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="cu-field" style="margin-top:12px;">
            <label for="total_volume" class="cu-label">{{ __('Total volume (optional)') }}</label>
            <div class="cu-input-wrap">
                <i class="bi bi-box"></i>
                <input type="number" name="total_volume" id="total_volume"
                       class="cu-input {{ $errors->has('total_volume') ? 'is-invalid' : '' }}"
                       value="{{ old('total_volume', $project->total_volume ?? '') }}"
                       step="0.01" min="0" max="10000000">
            </div>
            @error('total_volume')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div>
</div>
<script>
(function () {
    var sel = document.querySelector('[data-measure-kind]');
    if (!sel || sel.dataset.measureWired) return;
    sel.dataset.measureWired = '1';
    var modes = {};
    try { modes = JSON.parse(sel.dataset.modes || '{}'); } catch (e) { modes = {}; }
    var uph = document.querySelector('[data-rate-uph]');
    var mpu = document.querySelector('[data-rate-mpu]');
    var unknown = document.querySelector('[data-rate-unknown]');
    var rateInput = document.getElementById('rate_per_hour');
    function sync() {
        var mode = modes[sel.value] || 'none';
        if (uph) uph.style.display = (mode === 'units_per_hour') ? '' : 'none';
        if (mpu) mpu.style.display = (mode === 'minutes_per_unit') ? '' : 'none';
        if (unknown && rateInput) {
            if (unknown.checked) { rateInput.value = ''; rateInput.disabled = true; }
            else { rateInput.disabled = false; }
        }
    }
    sel.addEventListener('change', sync);
    if (unknown) unknown.addEventListener('change', sync);
    sync();
})();
</script>
