<?php

namespace App\Http\Controllers;

use App\Services\Plan\TodayBoardService;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Data endpoint of the merged «Today» board.
 *
 * Phase 1 ships the normalized payload (zones, rows of every kind, summary,
 * routine counters and the goal slice). The HTML fragment is added in
 * phase 2 on top of the same payload.
 */
class PlannerTodayController extends Controller
{
    public function fragment(Request $request, TodayBoardService $board)
    {
        $raw = $request->query('date', today()->toDateString());

        try {
            $day = Carbon::parse($raw)->startOfDay();
        } catch (\Throwable $e) {
            abort(404);
        }

        $payload = $board->forDay($request->user(), $day, $request->boolean('gaps', true));
        $payload['html'] = view('planner.today._body', $payload)->render();

        return response()->json(array_merge(['ok' => true], $payload))
            ->header('Cache-Control', 'no-store');
    }

    public function nownext(Request $request, TodayBoardService $board)
    {
        $raw = $request->query('date', today()->toDateString());

        try {
            $day = Carbon::parse($raw)->startOfDay();
        } catch (\Throwable $e) {
            abort(404);
        }

        $nowNext = $board->nowNext($request->user(), $day);
        $html = view('planner.today._nownext', ['nowNext' => $nowNext, 'date' => $day->toDateString()])->render();

        return response()->json(['ok' => true, 'date' => $day->toDateString(), 'html' => $html])
            ->header('Cache-Control', 'no-store');
    }
}
