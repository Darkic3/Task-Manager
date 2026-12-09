<?php

namespace App\Http\Controllers;

use App\Services\Plan\TodayBoardService;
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
    public function fragment(Request $request, TodayBoardService $board)
    {
        $day = $this->dayFrom($request);
        $payload = $board->forDay($request->user(), $day, $request->boolean('gaps', true));
        $payload['html'] = view('planner.today._body', $payload)->render();

        return response()->json(array_merge(['ok' => true], $payload))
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
