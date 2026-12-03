<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGoalWeekTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $num = ['nullable', 'numeric', 'min:0', 'max:999999'];
        $rules = [
            'note' => 'nullable|string|max:2000',
            'origin' => ['nullable', \Illuminate\Validation\Rule::in(['manual', 'suggestion', 'edited_suggestion'])],
            'suggested_levels' => 'nullable|array',
        ];
        foreach (['minutes', 'blocks', 'pages', 'tasks'] as $m) {
            foreach (['floor', 'target', 'stretch'] as $k) {
                $rules["levels.{$m}.{$k}"] = $num;
            }
        }

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            foreach (['minutes', 'blocks', 'pages', 'tasks'] as $m) {
                $lv = $this->input("levels.{$m}", []);
                if (! is_array($lv)) {
                    continue;
                }
                $f = $this->num($lv['floor'] ?? null);
                $t = $this->num($lv['target'] ?? null);
                $s = $this->num($lv['stretch'] ?? null);
                if ($f !== null && $t !== null && $f > $t) {
                    $v->errors()->add("levels.{$m}.target", __('Target must be greater than or equal to floor.'));
                }
                if ($t !== null && $s !== null && $t > $s) {
                    $v->errors()->add("levels.{$m}.stretch", __('Stretch must be greater than or equal to target.'));
                }
                if ($f !== null && $s !== null && $t === null && $f > $s) {
                    $v->errors()->add("levels.{$m}.stretch", __('Stretch must be greater than or equal to floor.'));
                }
            }
        });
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
        $out = [];
        foreach (['minutes', 'blocks', 'pages', 'tasks'] as $m) {
            $lv = $this->input("levels.{$m}", []);
            if (! is_array($lv)) {
                continue;
            }
            $row = [];
            foreach (['floor', 'target', 'stretch'] as $k) {
                $n = $this->num($lv[$k] ?? null);
                $row[$k] = $n === null ? null : ($m === 'pages' ? round($n, 1) : (int) round($n));
            }
            if ($row['floor'] === null && $row['target'] === null && $row['stretch'] === null) {
                continue;
            }
            $out[$m] = $row;
        }

        return $out;
    }
}
