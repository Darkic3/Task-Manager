<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGoalWeekTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public const GLOBAL_METRICS = ['minutes', 'blocks', 'pages', 'tasks', 'active_days'];

    public const PROJECT_METRICS = ['minutes', 'blocks', 'pages', 'tasks', 'volume'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $num = ['nullable', 'numeric', 'min:0', 'max:999999'];
        $rules = [
            'note' => 'nullable|string|max:2000',
            'origin' => ['nullable', \Illuminate\Validation\Rule::in(['manual', 'suggestion', 'edited_suggestion'])],
            'suggested_levels' => 'nullable|array',
            // B7.1: input mode for the main levels table (totals stored).
            'input_mode' => ['nullable', \Illuminate\Validation\Rule::in(['total', 'daily'])],
            // Volume lives only at project level.
            'levels.volume' => 'prohibited',
            // B7.2: per-project levels, keyed by project id.
            'project_levels' => 'nullable|array|max:50',
            'project_levels.*' => 'nullable|array',
        ];
        foreach (self::GLOBAL_METRICS as $m) {
            foreach (['floor', 'target', 'stretch'] as $k) {
                $rules["levels.{$m}.{$k}"] = $num;
            }
        }
        foreach (self::PROJECT_METRICS as $m) {
            foreach (['floor', 'target', 'stretch'] as $k) {
                $rules["project_levels.*.{$m}.{$k}"] = $num;
            }
        }

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $this->checkOrdering($v, 'levels');
            foreach ((array) $this->input('project_levels', []) as $pid => $metrics) {
                if (! is_array($metrics)) {
                    continue;
                }
                if (! ctype_digit((string) $pid)) {
                    $v->errors()->add('project_levels', __('Invalid project.'));
                    continue;
                }
                $owned = \App\Models\Project::where('id', (int) $pid)
                    ->where('user_id', $this->user()?->id)->exists();
                if (! $owned) {
                    $v->errors()->add('project_levels', __('Invalid project.'));
                    continue;
                }
                foreach (self::PROJECT_METRICS as $m) {
                    $lv = $metrics[$m] ?? [];
                    if (! is_array($lv)) {
                        continue;
                    }
                    $this->checkRow($v, "project_levels.{$pid}.{$m}", $lv);
                }
            }
        });
    }

    private function checkOrdering($v, string $prefix): void
    {
        foreach (self::GLOBAL_METRICS as $m) {
            $lv = $this->input("{$prefix}.{$m}", []);
            if (! is_array($lv)) {
                continue;
            }
            $this->checkRow($v, "{$prefix}.{$m}", $lv);
        }
    }

    private function checkRow($v, string $key, array $lv): void
    {
        $f = $this->num($lv['floor'] ?? null);
        $t = $this->num($lv['target'] ?? null);
        $s = $this->num($lv['stretch'] ?? null);
        if ($f !== null && $t !== null && $f > $t) {
            $v->errors()->add("{$key}.target", __('Target must be greater than or equal to floor.'));
        }
        if ($t !== null && $s !== null && $t > $s) {
            $v->errors()->add("{$key}.stretch", __('Stretch must be greater than or equal to target.'));
        }
        if ($f !== null && $s !== null && $t === null && $f > $s) {
            $v->errors()->add("{$key}.stretch", __('Stretch must be greater than or equal to floor.'));
        }
    }

    private function num(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }

        return is_numeric($v) ? (float) $v : null;
    }

    /** Normalized levels: drop empty metrics, cast numbers. */
    public function levels(): array
    {
        return self::normalizeMetrics($this->input('levels', []), self::GLOBAL_METRICS);
    }

    /** Normalized per-project levels: [projectId => metrics]. */
    public function projectLevels(): array
    {
        $out = [];
        foreach ((array) $this->input('project_levels', []) as $pid => $metrics) {
            if (! ctype_digit((string) $pid) || ! is_array($metrics)) {
                continue;
            }
            $out[(int) $pid] = self::normalizeMetrics($metrics, self::PROJECT_METRICS);
        }

        return $out;
    }

    /** @return array<string, array{floor:?float,target:?float,stretch:?float}> */
    public static function normalizeMetrics(mixed $input, ?array $allowed = null): array
    {
        $allowed ??= self::GLOBAL_METRICS;
        $out = [];
        foreach ($allowed as $m) {
            $lv = is_array($input) ? ($input[$m] ?? []) : [];
            if (! is_array($lv)) {
                continue;
            }
            $row = [];
            foreach (['floor', 'target', 'stretch'] as $k) {
                $n = self::staticNum($lv[$k] ?? null);
                if ($n === null) {
                    $row[$k] = null;
                    continue;
                }
                $row[$k] = ($m === 'pages' || $m === 'volume') ? round($n, 1) : (int) round($n);
            }
            if ($row['floor'] === null && $row['target'] === null && $row['stretch'] === null) {
                continue;
            }
            $out[$m] = $row;
        }

        return $out;
    }

    private static function staticNum(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }

        return is_numeric($v) ? (float) $v : null;
    }
}
