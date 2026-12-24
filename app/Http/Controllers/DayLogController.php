<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDayLogGoalClassRequest;
use App\Models\DayLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DayLogController extends Controller
{
    /**
     * Day's entries plus the repeat catalog that powers suggestions.
     */
    public function index(Request $request)
    {
        $data = $request->validate([
            'date' => ['sometimes', 'date'],
        ]);
        $date = $data['date'] ?? today()->toDateString();

        $entries = Auth::user()->dayLogs()
            ->where('date', $date)
            ->with(['law', 'lawEvent'])
            ->orderBy('id')
            ->get()
            ->map(fn (DayLog $log) => $log->toClientArray())
            ->values();

        return response()->json([
            'ok' => true,
            'date' => $date,
            'entries' => $entries,
            'catalog' => $this->catalog(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        $data['mood_picked'] = (bool) ($data['mood_picked'] ?? false);
        $data['is_quit'] = (bool) ($data['is_quit'] ?? false);

        // Fail fast: a broken law link must never leave an orphan entry behind.
        $lawService = app(\App\Services\LawEventService::class);
        $lawService->resolveLaw(
            (int) Auth::id(),
            isset($data['law_id']) ? (int) $data['law_id'] : null,
            isset($data['law_direction']) ? (int) $data['law_direction'] : null,
        );

        $log = Auth::user()->dayLogs()->create($data);

        if (! empty($data['law_id'])) {
            $lawService->syncForDayLog(
                $log,
                (int) $data['law_id'],
                isset($data['law_direction']) ? (int) $data['law_direction'] : null,
            );
        }

        return response()->json(['ok' => true, 'entry' => $log->fresh()->loadMissing(['law', 'lawEvent'])->toClientArray()], 201);
    }

    public function update(Request $request, DayLog $dayLog)
    {
        $this->owned($dayLog);

        $rules = collect($this->rules())
            ->map(fn ($rule) => $this->sometimes($rule))
            ->all();

        $validator = validator($request->all(), $rules);
        $validator->after(function ($validator) use ($request, $dayLog) {
            $kind = $request->input('kind', $dayLog->kind);
            if ($kind !== DayLog::KIND_JOURNAL) {
                return;
            }
            foreach (['period', 'duration_seconds', 'amount', 'amount_unit', 'start_time', 'end_time'] as $field) {
                $value = $request->has($field) ? $request->input($field) : $dayLog->{$field};
                if ($value !== null && $value !== '') {
                    $validator->errors()->add($field, __('Day log sentences cannot carry time info.'));
                    break;
                }
            }
        });
        $data = $validator->validate();
        foreach (['mood_picked', 'is_quit'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = (bool) ($data[$flag] ?? false);
            }
        }

        $lawService = app(\App\Services\LawEventService::class);
        $touchesLaw = array_key_exists('law_id', $data) || array_key_exists('law_direction', $data);
        if ($touchesLaw) {
            $lawId = array_key_exists('law_id', $data)
                ? ($data['law_id'] !== null ? (int) $data['law_id'] : null)
                : $dayLog->law_id;
            $lawDirection = array_key_exists('law_direction', $data)
                ? ($data['law_direction'] !== null ? (int) $data['law_direction'] : null)
                : $dayLog->law_direction;
            $lawService->resolveLaw((int) Auth::id(), $lawId, $lawDirection);
        }

        $dayLog->fill($data);
        $dayLog->save();

        if ($touchesLaw) {
            $lawService->syncForDayLog(
                $dayLog->fresh(),
                array_key_exists('law_id', $data)
                    ? ($data['law_id'] !== null ? (int) $data['law_id'] : null)
                    : $dayLog->law_id,
                array_key_exists('law_direction', $data)
                    ? ($data['law_direction'] !== null ? (int) $data['law_direction'] : null)
                    : $dayLog->law_direction,
            );
        }

        return response()->json(['ok' => true, 'entry' => $dayLog->fresh()->loadMissing(['law', 'lawEvent'])->toClientArray()]);
    }
    public function destroy(DayLog $dayLog)
    {
        $this->owned($dayLog);

        app(\App\Services\LawEventService::class)->removeForDayLog($dayLog);
        $dayLog->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * Change where a standalone activity log sits: another date, new clock
     * times, and/or a goal or project it belongs to. Used by the Today row
     * menu (move / assign). Linked allocations and time entries stay fixed.
     */
    public function updateMeta(Request $request, DayLog $dayLog)
    {
        $this->owned($dayLog);
        abort_unless($dayLog->kind === DayLog::KIND_ACTIVITY, 422, __('Only activity logs can be changed.'));
        abort_unless($dayLog->plan_item_id === null && $dayLog->time_entry_id === null, 422, __('This log is linked to a plan item.'));

        $data = $request->validate([
            'date' => ['sometimes', 'date', 'before_or_equal:today'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'goal_id' => ['nullable', 'integer', Rule::exists('goals', 'id')->where('user_id', Auth::id())],
        ]);

        $start = array_key_exists('start_time', $data) ? $data['start_time'] : $dayLog->start_time;
        $end = array_key_exists('end_time', $data) ? $data['end_time'] : $dayLog->end_time;
        if (! empty($start) && ! empty($end) && $end <= $start) {
            throw ValidationException::withMessages(['end_time' => __('End time must be after the start time.')]);
        }

        $dayLog->fill($data);

        /* Both clocks set: the stored duration follows them. */
        if (! empty($dayLog->start_time) && ! empty($dayLog->end_time)) {
            [$sh, $sm] = array_map('intval', explode(':', substr((string) $dayLog->start_time, 0, 5)));
            [$eh, $em] = array_map('intval', explode(':', substr((string) $dayLog->end_time, 0, 5)));
            $minutes = ($eh * 60 + $em) - ($sh * 60 + $sm);
            if ($minutes > 0) {
                $dayLog->duration_seconds = $minutes * 60;
            }
        }
        $dayLog->save();

        return response()->json(['ok' => true, 'entry' => $dayLog->fresh()->loadMissing(['law', 'lawEvent'])->toClientArray()]);
    }

    /**
     * One-tap goal classification for an activity log (A3 day timeline chips).
     * Null clears the class. Only activity logs carry a class.
     */
    public function updateGoalClass(UpdateDayLogGoalClassRequest $request, DayLog $dayLog)
    {
        $this->owned($dayLog);
        abort_unless($dayLog->kind === DayLog::KIND_ACTIVITY, 422, __('Only activity logs can be classified.'));

        $dayLog->goal_class = $request->validated()['goal_class'] ?? null;
        $dayLog->save();

        return response()->json(['ok' => true, 'goal_class' => $dayLog->goal_class]);
    }

    /**
     * Merge one repeat group (same activity, all time-based) into its earliest row.
     */
    public function merge(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:2', 'max:50'],
            'ids.*' => ['integer', 'distinct'],
        ]);
        $ids = array_values(array_unique($data['ids']));

        $logs = Auth::user()->dayLogs()->whereIn('id', $ids)->get();
        abort_if($logs->count() !== count($ids), 403);
        $titles = $logs->map(fn (DayLog $log) => DayLog::normalizedTitle($log->title))->unique();
        $mergeable = $titles->count() === 1
            && $logs->every(fn (DayLog $log) => $log->kind === DayLog::KIND_ACTIVITY && (int) $log->duration_seconds > 0);
        abort_unless($mergeable, 422, __('Day log entries cannot be merged.'));

        $survivor = null;
        $mergedIds = [];
        DB::transaction(function () use ($logs, &$survivor, &$mergedIds) {
            $survivor = $logs->sortBy('id')->first();
            $seconds = 0;
            $notes = [];
            foreach ($logs as $log) {
                $seconds += (int) $log->duration_seconds;
                if ($log->note !== null && $log->note !== '' && ! in_array($log->note, $notes, true)) {
                    $notes[] = $log->note;
                }
                if ($log->id !== $survivor->id) {
                    $mergedIds[] = $log->id;
                    app(\App\Services\LawEventService::class)->removeForDayLog($log);
                    $log->delete();
                }
            }
            $survivor->forceFill([
                'duration_seconds' => $seconds,
                'note' => $notes ? implode(' · ', $notes) : null,
                'amount' => null,
                'amount_unit' => null,
                'start_time' => null,
                'end_time' => null,
            ])->save();
        });

        return response()->json([
            'ok' => true,
            'survivor' => $survivor->fresh()->loadMissing(['law', 'lawEvent'])->toClientArray(),
            'merged_ids' => $mergedIds,
        ]);
    }

    /**
     * Repeat candidates for the Insights card: habitable activities and
     * quit-tracked ones. Titles already living as routines are excluded.
     */
    public function candidates(Request $request)
    {
        $request->validate(['date' => ['sometimes', 'date']]);

        $rows = Auth::user()->dayLogs()
            ->where('kind', DayLog::KIND_ACTIVITY)
            ->where('date', '>=', today()->subDays(21)->toDateString())
            ->orderBy('id')
            ->get(['title', 'date', 'is_quit']);

        $weekAgo = today()->subDays(7)->toDateString();
        $groups = [];
        foreach ($rows as $row) {
            $key = DayLog::normalizedTitle($row->title);
            if ($key === '') {
                continue;
            }
            if (! isset($groups[$key])) {
                $groups[$key] = ['name' => trim($row->title), 'count' => 0, 'week' => 0, 'quit' => false];
            }
            $groups[$key]['name'] = trim($row->title);
            $groups[$key]['count']++;
            if ($row->date >= $weekAgo) {
                $groups[$key]['week']++;
            }
            if ($row->is_quit) {
                $groups[$key]['quit'] = true;
            }
        }

        $routineNames = Auth::user()->routines()->active()->pluck('title')
            ->map(fn ($title) => DayLog::normalizedTitle($title))
            ->filter()
            ->all();
        $routineNames = array_flip($routineNames);

        $habit = [];
        $quit = [];
        foreach ($groups as $key => $group) {
            if ($group['quit']) {
                if ($group['week'] >= 2) {
                    $quit[] = ['name' => $group['name'], 'count' => $group['week']];
                }
                continue;
            }
            if ($group['count'] >= 3 && ! isset($routineNames[$key])) {
                $habit[] = ['name' => $group['name'], 'count' => $group['count']];
            }
        }
        usort($habit, fn ($a, $b) => $b['count'] <=> $a['count']);
        usort($quit, fn ($a, $b) => $b['count'] <=> $a['count']);

        return response()->json([
            'ok' => true,
            'habit' => array_values(array_slice($habit, 0, 5)),
            'quit' => array_values(array_slice($quit, 0, 5)),
        ]);
    }

    protected function owned(DayLog $dayLog): void
    {
        abort_if($dayLog->user_id !== Auth::id(), 403);
    }

    protected function rules(): array
    {
        $periods = array_keys(config('routines.periods', []));

        return [
            'date' => ['required', 'date', 'before_or_equal:today'],
            'kind' => ['required', Rule::in([DayLog::KIND_ACTIVITY, DayLog::KIND_JOURNAL])],
            'title' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:2000'],
            'period' => ['nullable', Rule::in($periods), 'prohibited_if:kind,journal'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:86400', 'prohibited_if:kind,journal'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:100000', 'prohibited_if:kind,journal'],
            'amount_unit' => ['nullable', Rule::in(DayLog::UNITS), 'prohibited_if:kind,journal'],
            'start_time' => ['nullable', 'date_format:H:i', 'prohibited_if:kind,journal'],
            'end_time' => ['nullable', 'date_format:H:i', 'prohibited_if:kind,journal'],
            'logged_at' => ['nullable', 'date_format:H:i'],
            'mood' => ['nullable', 'integer', 'min:1', 'max:10'],
            'mood_picked' => ['nullable', 'boolean'],
            'is_quit' => ['nullable', 'boolean'],
            'time_entry_id' => ['nullable', 'integer', Rule::exists('time_entries', 'id')->where('user_id', Auth::id()), 'prohibited_if:kind,journal'],
            'plan_item_id' => ['nullable', 'integer', Rule::exists('plan_items', 'id')->where('user_id', Auth::id()), 'prohibited_if:kind,journal'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', Auth::id()), 'prohibited_if:kind,journal'],
            'goal_id' => ['nullable', 'integer', Rule::exists('goals', 'id')->where('user_id', Auth::id()), 'prohibited_if:kind,journal'],
            'law_id' => ['nullable', 'integer', 'min:1'],
            'law_direction' => ['nullable', 'integer', Rule::in([1, -1])],
            'goal_class' => ['nullable', Rule::in(DayLog::GOAL_CLASSES), 'prohibited_if:kind,journal'],
        ];
    }

    protected function sometimes(array|string $rule): array|string
    {
        if (is_string($rule)) {
            return str_starts_with($rule, 'required') ? 'sometimes' : $rule;
        }

        return collect($rule)->map(fn ($r) => is_string($r) && str_starts_with($r, 'required') ? 'sometimes' : $r)->all();
    }

    /**
     * Repeat catalog: most-used activity titles of the last 90 days.
     */
    protected function catalog(): array
    {
        $rows = Auth::user()->dayLogs()
            ->where('kind', DayLog::KIND_ACTIVITY)
            ->where('date', '>=', today()->subDays(90)->toDateString())
            ->orderBy('id')
            ->get(['title', 'amount_unit', 'is_quit']);

        $groups = [];
        foreach ($rows as $row) {
            $key = DayLog::normalizedTitle($row->title);
            if ($key === '') {
                continue;
            }
            if (! isset($groups[$key])) {
                $groups[$key] = ['name' => trim($row->title), 'uses' => 0, 'unit' => 'minute', 'quit' => false];
            }
            $groups[$key]['name'] = trim($row->title);
            $groups[$key]['uses']++;
            if ($row->amount_unit) {
                $groups[$key]['unit'] = $row->amount_unit;
            }
            if ($row->is_quit) {
                $groups[$key]['quit'] = true;
            }
        }

        return collect(array_values($groups))
            ->sortByDesc('uses')
            ->take(20)
            ->values()
            ->all();
    }
}
