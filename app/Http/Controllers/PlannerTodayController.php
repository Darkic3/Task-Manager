<?php

namespace App\Http\Controllers;

use App\Services\Plan\TodayBoardService;
use App\Services\Plan\TodayContractService;
use App\Services\Plan\TodayReviewService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Endpoints of the merged «Today» board: the board fragment, the live
 * now/next strip and the day review (read + one transactional batch write).
 */
class PlannerTodayController extends Controller
{
    /**
     * The day board. Returns the stable JSON contract plus its rendered HTML.
     * ?render=html keeps the legacy board payload shape for the HTML client.
     */
    public function fragment(Request $request, TodayBoardService $board, TodayContractService $contract)
    {
        $day = $this->dayFrom($request);
        $gaps = $request->boolean('gaps', true);
        $part = (string) $request->query('part', '');
        if (in_array($part, ['rail', 'nownext', 'goal', 'queue'], true)) {
            return $this->part($request, $board, $contract, $day, $part);
        }

        $payload = $board->forDay($request->user(), $day, $gaps);
        $payload['html'] = view('planner.today._body', $payload)->render();

        if ($request->query('render') === 'html') {
            return response()->json(array_merge(['ok' => true], $payload))
                ->header('Cache-Control', 'no-store');
        }

        $data = $contract->contract($payload);
        $data['html'] = $payload['html'];

        return response()->json(array_merge(['ok' => true], $data))
            ->header('Cache-Control', 'no-store');
    }

    /** One small slice of the day (?part=rail|nownext|goal|queue) so each
     *  section of the Vue island can load, fail and retry on its own.
     *  Only the rail needs the full board build; the side parts read just
     *  their own data so they stay cheap and can load in parallel with it. */
    private function part(Request $request, TodayBoardService $board, TodayContractService $contract, Carbon $day, string $part)
    {
        $user = $request->user();
        $dateStr = $day->toDateString();
        $out = ['ok' => true, 'date' => $dateStr, 'part' => $part];

        if ($part === 'rail') {
            $payload = $board->forDay($user, $day, true);
            $data = $contract->contract($payload, ['daypath', 'legend', 'empty']);
            foreach (['zones', 'unzoned', 'routines', 'periods', 'labels', 'counts', 'summary', 'now_next'] as $field) {
                $out[$field] = $data[$field] ?? null;
            }
            $out['html_parts'] = $data['html_parts'] ?? [];

            return response()->json($out)->header('Cache-Control', 'no-store');
        }

        $out['labels'] = $contract->labels();
        if ($part === 'goal') {
            $goal = $board->goalForDay($user, $day);
            $out['goal'] = $goal;
            $out['html_parts'] = ['goal' => view('planner.today._goal', ['goalData' => $goal])->render()];
        } elseif ($part === 'queue') {
            $queue = $board->decisionQueue($user);
            $out['decision_queue'] = $queue;
            $out['html_parts'] = ['queue' => view('planner.today._queue', ['decisionQueue' => $queue, 'date' => $dateStr])->render()];
        } else {
            $nowNext = $board->nowNext($user, $day);
            $out['now_next'] = $nowNext;
            $out['html_parts'] = ['nownext' => view('planner.today._nownext', ['nowNext' => $nowNext, 'date' => $dateStr])->render()];
        }

        return response()->json($out)->header('Cache-Control', 'no-store');
    }

    /** One row (?key=) or one zone (?zone=) of the day for a partial refresh. */
    public function row(Request $request, TodayContractService $contract)
    {
        $day = $this->dayFrom($request);
        $key = (string) $request->query('key', '');
        $zoneId = $request->query('zone');

        if ($zoneId !== null && $zoneId !== '') {
            if (! is_numeric($zoneId)) {
                abort(404);
            }
            $zone = $contract->zoneFor($request->user(), $day, (int) $zoneId);
            if ($zone === null) {
                abort(404);
            }

            return response()->json(array_merge(['ok' => true, 'date' => $day->toDateString(), 'zone_id' => (int) $zoneId], $zone))
                ->header('Cache-Control', 'no-store');
        }

        if ($key === '' || strlen($key) > 255) {
            abort(404);
        }
        $row = $contract->rowFor($request->user(), $day, $key);
        if ($row === null) {
            abort(404);
        }

        return response()->json(array_merge(['ok' => true, 'date' => $day->toDateString(), 'key' => $key], $row))
            ->header('Cache-Control', 'no-store');
    }

    public function nownext(Request $request, TodayBoardService $board)
    {
        $day = $this->dayFrom($request);
        $nowNext = $board->nowNext($request->user(), $day);
        $html = view('planner.today._nownext', ['nowNext' => $nowNext, 'date' => $day->toDateString()])->render();

        return response()->json(['ok' => true, 'date' => $day->toDateString(), 'html' => $html])
            ->header('Cache-Control', 'no-store');
    }

    public function review(Request $request, TodayReviewService $review)
    {
        $day = $this->dayFrom($request);
        $payload = $review->review($request->user(), $day);
        $html = view('planner.today._review', $payload)->render();

        return response()->json(['ok' => true, 'date' => $day->toDateString(), 'html' => $html])
            ->header('Cache-Control', 'no-store');
    }

    public function reviewApply(Request $request, TodayReviewService $review)
    {
        $data = $request->validate([
            'date' => ['nullable', 'date'],
            'items' => ['nullable', 'array', 'max:200'],
            'items.*.kind' => ['required', Rule::in(['plan', 'bundle', 'workout_plan', 'task', 'routine', 'workout_session'])],
            'items.*.id' => ['required', 'integer'],
            'items.*.action' => ['required', 'string', 'max:20'],
            'items.*.date' => ['nullable', 'date'],
            'items.*.session_id' => ['nullable', 'integer'],
            'reflection' => ['nullable', 'string', 'max:2000'],
            'reflection_id' => ['nullable', 'integer'],
            'sleep_time' => ['nullable', 'date_format:H:i'],
            'sleep_routine_id' => ['nullable', 'integer'],
        ]);

        $day = $this->dayFrom($request);
        $result = $review->apply(
            $request->user(),
            $day,
            $data['items'] ?? [],
            $data['reflection'] ?? null,
            isset($data['reflection_id']) ? (int) $data['reflection_id'] : null,
            $data['sleep_time'] ?? null,
            isset($data['sleep_routine_id']) ? (int) $data['sleep_routine_id'] : null,
        );

        return response()->json(array_merge(['ok' => true], $result));
    }

    /** Standalone page that renders only the Today shell (#plTodayHost) for testing. */
    public function lab(Request $request)
    {
        return view('planner.today_lab', ['date' => $this->dayFrom($request)]);
    }

    private function dayFrom(Request $request): Carbon
    {
        $raw = $request->input('date', today()->toDateString());
        try {
            return Carbon::parse($raw)->startOfDay();
        } catch (\Throwable $e) {
            abort(404);
        }
    }
}
