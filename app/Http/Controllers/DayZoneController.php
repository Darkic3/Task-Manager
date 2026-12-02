<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDayZoneOverrideRequest;
use App\Http\Requests\StoreDayZoneRequest;
use App\Http\Requests\UpdateDayZoneRequest;
use App\Models\DayZone;
use App\Models\DayZoneOverride;
use App\Services\DayZoneService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DayZoneController extends Controller
{
    public function index(Request $request, DayZoneService $zones)
    {
        $user = Auth::user();
        // First visit seeds the five default bands so the page is ready to
        // customize; existing setups are never touched (idempotent).
        $zones->ensureDefaults($user);
        $list = DayZone::forUser($user->id)->orderBy('sort_order')->orderBy('id')->get();

        // Overlap warning only (never a validation error).
        $warnings = $this->overlapWarnings($list);

        return view('plans.zones.index', [
            'zones' => $list,
            'warnings' => $warnings,
            'kinds' => DayZone::KINDS,
            'date' => $request->input('date', today()->toDateString()),
            'resolved' => $zones->resolveForDate($user, Carbon::parse($request->input('date', today()->toDateString()))),
        ]);
    }

    public function store(StoreDayZoneRequest $request)
    {
        $data = $request->validated();
        $user = Auth::user();

        $zone = DayZone::create(array_merge($data, [
            'user_id' => $user->id,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'sort_order' => $data['sort_order'] ?? (int) (DayZone::forUser($user->id)->max('sort_order') ?? -1) + 1,
        ]));

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'zone' => $zone], 201);
        }

        return redirect()->route('plans.zones.index')->with('success', __('Day zone created.'));
    }

    public function update(UpdateDayZoneRequest $request, DayZone $zone)
    {
        $this->authorizeZone($zone);
        $zone->update($request->validated());

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'zone' => $zone->fresh()]);
        }

        return redirect()->route('plans.zones.index')->with('success', __('Day zone updated.'));
    }

    public function destroy(Request $request, DayZone $zone)
    {
        $this->authorizeZone($zone);
        $zone->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('plans.zones.index')->with('success', __('Day zone removed.'));
    }

    public function reorder(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.id' => 'required|integer',
            'items.*.sort_order' => 'required|integer|min:0|max:99999',
        ]);

        $zones = DayZone::forUser(Auth::id())
            ->whereIn('id', collect($data['items'])->pluck('id'))
            ->get()->keyBy('id');

        foreach ($data['items'] as $row) {
            if ($zone = $zones->get($row['id'])) {
                $zone->sort_order = $row['sort_order'];
                $zone->save();
            }
        }

        return response()->json(['ok' => true]);
    }

    public function storeOverride(StoreDayZoneOverrideRequest $request, DayZone $zone)
    {
        $this->authorizeZone($zone);
        $data = $request->validated();

        $override = DayZoneOverride::updateOrCreate(
            ['day_zone_id' => $zone->id, 'date' => Carbon::parse($data['date'])->toDateString()],
            [
                'user_id' => Auth::id(),
                'name' => $data['name'] ?? null,
                'start_time' => $data['start_time'] ?? null,
                'end_time' => $data['end_time'] ?? null,
                'is_hidden' => (bool) ($data['is_hidden'] ?? false),
            ]
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'override' => $override], 201);
        }

        return redirect()->route('plans.zones.index')->with('success', __('Override saved.'));
    }

    public function destroyOverride(Request $request, DayZone $zone)
    {
        $this->authorizeZone($zone);
        $data = $request->validate(['date' => 'required|date']);

        DayZoneOverride::where('day_zone_id', $zone->id)
            ->where('user_id', Auth::id())
            ->whereDate('date', Carbon::parse($data['date'])->toDateString())
            ->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('plans.zones.index')->with('success', __('Override removed.'));
    }

    private function authorizeZone(DayZone $zone): void
    {
        abort_if($zone->user_id !== Auth::id(), 403);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, DayZone>  $zones
     * @return string[]
     */
    private function overlapWarnings($zones): array
    {
        $warnings = [];
        $active = $zones->where('is_active', true)->values();
        foreach ($active as $i => $a) {
            foreach ($active->slice($i + 1) as $b) {
                $daysA = $a->weekdays ?? [0, 1, 2, 3, 4, 5, 6];
                $daysB = $b->weekdays ?? [0, 1, 2, 3, 4, 5, 6];
                if (empty(array_intersect(array_map('intval', (array) $daysA), array_map('intval', (array) $daysB)))) {
                    continue;
                }
                $sA = substr((string) $a->start_time, 0, 5);
                $eA = substr((string) $a->end_time, 0, 5);
                $sB = substr((string) $b->start_time, 0, 5);
                $eB = substr((string) $b->end_time, 0, 5);
                if ($sA < $eB && $sB < $eA) {
                    $warnings[] = __(':a overlaps :b on a shared day.', ['a' => $a->name, 'b' => $b->name]);
                }
            }
        }

        return $warnings;
    }
}
