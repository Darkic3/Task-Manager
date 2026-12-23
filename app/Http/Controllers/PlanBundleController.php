<?php

namespace App\Http\Controllers;

use App\Http\Requests\FinishBundleRequest;
use App\Http\Requests\PreviewBundleRequest;
use App\Http\Requests\StoreBundleRequest;
use App\Http\Requests\UpdateBundleMemberRequest;
use App\Http\Requests\UpdateBundleRequest;
use App\Models\PlanItem;
use App\Services\Plan\BundleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PlanBundleController extends Controller
{
    public function preview(PreviewBundleRequest $request)    {
        $data = $request->validated();
        $q = [];
        foreach ((array) ($data['quantities'] ?? []) as $k => $v) {
            $q[(int) $k] = $v === null ? null : (float) $v;
        }

        return response()->json(['ok' => true, 'preview' => BundleService::preview($request->user(), $data['task_ids'], $q)]);
    }

    public function store(StoreBundleRequest $request)
    {
        $data = $request->validated();
        $user = $request->user();
        $weekStart = $data['week_start'] ?? \App\Models\WeeklyPlan::weekStartFor($data['date'])->toDateString();
        $members = collect($data['members'])->map(fn ($m) => [
            'task_id' => (int) $m['task_id'],
            'planned_quantity' => isset($m['planned_quantity']) && $m['planned_quantity'] !== null ? (float) $m['planned_quantity'] : null,
            'quantity_unit' => $m['quantity_unit'] ?? null,
            'planned_minutes' => $m['planned_minutes'] ?? null,
        ])->values()->all();

        $item = BundleService::create(
            $user,
            $data['date'],
            $data['period'] ?? null,
            $data['start_time'] ?? null,
            $data['end_time'] ?? null,
            $data['day_zone_id'] ?? null,
            isset($data['title']) ? trim((string) $data['title']) ?: null : null,
            $members,
            $data['total_minutes'] ?? null,
            $weekStart
        );
        $item->load(['members.task:id,title,project_id,status', 'members.task.project:id,name']);
        $this->forgetGoal($user, $weekStart);

        return response()->json([
            'ok' => true,
            'item' => $this->serialize($item),
            'html' => view('plans.week._item', ['item' => $item])->render(),
        ], 201);
    }

    public function update(UpdateBundleRequest $request, PlanItem $item)
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if(! $item->is_bundle, 422, __('Not a bundle.'));
        abort_if($item->session_closed_at !== null, 422, __('Bundle session is closed.'));
        $data = $request->validated();

        DB::transaction(function () use ($item, $data) {
            $item->fill([
                'title' => array_key_exists('title', $data) && $data['title'] !== null ? trim((string) $data['title']) : $item->title,
                'date' => $data['date'],
                'period' => $data['period'] ?? null,
                'start_time' => $data['start_time'] ?? null,
                'end_time' => $data['end_time'] ?? null,
                'day_zone_id' => $data['day_zone_id'] ?? null,
            ]);
            $item->save();
            if (array_key_exists('members', $data)) {
                $order = $data['order'] ?? null;
                $rows = collect($data['members']);
                if ($order !== null) {
                    $rows = $rows->sortBy(fn ($m) => array_search((int) $m['task_id'], array_map('intval', $order)))->values();
                }
                $userId = $item->user_id;
                $previous = $item->members()->get()->keyBy('task_id');
                $taskIds = $rows->pluck('task_id')->map(fn ($v) => (int) $v)->all();
                abort_if(count($taskIds) !== count(array_unique($taskIds)), 422, __('Duplicate topics.'));
                $tasks = \App\Models\Task::where('user_id', $userId)->whereIn('id', $taskIds)->get()->keyBy('id');
                foreach ($taskIds as $tid) {
                    abort_if(! $tasks->has($tid), 403);
                    abort_if(\App\Models\Task::where('parent_id', $tid)->exists(), 422, __('Only leaf topics can join a bundle.'));
                }
                $prepared = $rows->map(fn ($m) => [
                    'task_id' => (int) $m['task_id'],
                    'planned_quantity' => isset($m['planned_quantity']) && $m['planned_quantity'] !== null ? (float) $m['planned_quantity'] : null,
                    'quantity_unit' => $m['quantity_unit'] ?? null,
                    'planned_minutes' => $m['planned_minutes'] ?? null,
                ])->values()->all();
                $prepared = BundleService::distributeMinutes($prepared, $data['total_minutes'] ?? null);
                $item->members()->delete();
                foreach ($prepared as $i => $row) {
                    $old = $previous->get((int) $row['task_id']);
                    $item->members()->create($row + [
                        'user_id' => $userId,
                        'status' => $old->status ?? 'pending',
                        'done_quantity' => $old->done_quantity ?? null,
                        'sort_order' => $i,
                    ]);
                }
                $units = collect($prepared)->filter(fn ($r) => ($r['planned_quantity'] ?? null) !== null)->pluck('quantity_unit')->unique()->values();
                $single = $units->count() === 1 ? $units->first() : null;
                $item->update([
                    'expected_minutes' => array_sum(array_map(fn ($r) => (int) ($r['planned_minutes'] ?? 0), $prepared)) ?: null,
                    'expected_quantity' => $single !== null ? round(array_sum(array_map(fn ($r) => (float) ($r['planned_quantity'] ?? 0), $prepared)), 1) : null,
                    'quantity_unit' => $single ?: null,
                ]);
            } elseif (array_key_exists('total_minutes', $data) && $data['total_minutes'] !== null) {
                $rows = $item->members()->orderBy('sort_order')->orderBy('id')->get()
                    ->map(fn ($m) => ['task_id' => (int) $m->task_id, 'planned_quantity' => $m->planned_quantity !== null ? (float) $m->planned_quantity : null, 'quantity_unit' => $m->quantity_unit, 'planned_minutes' => $m->planned_minutes])->all();
                $rows = BundleService::distributeMinutes($rows, (int) $data['total_minutes']);
                foreach ($rows as $row) {
                    $item->members()->where('task_id', $row['task_id'])->update(['planned_minutes' => $row['planned_minutes']]);
                }
                $item->update(['expected_minutes' => (int) $data['total_minutes']]);
            }
        });

        $item->refresh()->load(['members.task:id,title,project_id,status', 'members.task.project:id,name']);
        $this->forgetGoal($request->user(), $item->date);

        return response()->json([
            'ok' => true,
            'item' => $this->serialize($item),
            'html' => view('plans.week._item', ['item' => $item])->render(),
        ]);
    }

    /** Inline rename from the card's ⋯ menu. Closed boxes may still be renamed. */
    public function updateTitle(Request $request, PlanItem $item)
    {
        abort_if((int) $item->user_id !== (int) Auth::id(), 403);
        abort_if(! $item->is_bundle, 422, __('Not a bundle.'));
        $data = $request->validate(['title' => 'required|string|max:120']);

        $item->update(['title' => trim($data['title'])]);
        $this->forgetGoal($request->user(), $item->date);

        return response()->json(['ok' => true, 'id' => (int) $item->id, 'title' => $item->title]);
    }

    public function show(PlanItem $item)
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if(! $item->is_bundle, 422, __('Not a bundle.'));
        $item->load(['members.task:id,title,project_id', 'members.task.project:id,name']);
        $entries = \App\Models\TimeEntry::where('user_id', Auth::id())
            ->where('plan_item_id', $item->id)->get();
        $logs = \App\Models\DayLog::where('user_id', Auth::id())
            ->where('plan_item_id', $item->id)->get();
        $seconds = (int) $entries->where('status', \App\Models\TimeEntry::STATUS_STOPPED)->sum('duration_seconds');
        $pages = (float) $entries->sum('pages_read');
        if ($pages <= 0) {
            $pages = (float) $logs->where('amount_unit', 'page')->sum('amount');
        }
        $noteLog = $logs->filter(fn ($l) => trim((string) $l->note) !== '')
            ->sortByDesc(fn ($l) => (string) ($l->updated_at ?? ''))->first();
        $lastEntry = $entries->sortByDesc(fn ($e) => (string) ($e->started_at ?? ''))->first();
        $logMinutes = (int) round(((int) $logs->sum('duration_seconds')) / 60);
        $session = [
            'closed_at' => $item->session_closed_at
                ? \Illuminate\Support\Carbon::parse($item->session_closed_at)->toIso8601String()
                : null,
            'execution_status' => $item->execution_status,
            'duration_minutes' => $seconds > 0 ? (int) round($seconds / 60) : $logMinutes,
            'pages' => $pages > 0 ? round($pages, 1) : null,
            'note' => $noteLog?->note,
            'activity_type' => $lastEntry?->activity_type,
            'time_entry_id' => $lastEntry?->id,
            'day_log_id' => $noteLog?->id,
        ];

        return response()->json(['ok' => true,
            'item' => [
                'id' => $item->id,
                'title' => $item->title,
                'date' => $item->date->toDateString(),
                'period' => $item->period,
                'start_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
                'end_time' => $item->end_time ? substr((string) $item->end_time, 0, 5) : null,
                'day_zone_id' => $item->day_zone_id,
                'session_closed_at' => $item->session_closed_at,
            ],
            'members' => $item->members->map(fn ($m) => [
                'task_id' => (int) $m->task_id,
                'title' => $m->task?->title ?? ('#'.$m->task_id),
                'project' => $m->task?->project?->name,
                'planned_quantity' => $m->planned_quantity !== null ? (float) $m->planned_quantity : null,
                'unit' => $m->quantity_unit,
                'minutes' => $m->planned_minutes !== null ? (int) $m->planned_minutes : null,
                'status' => $m->status,
                'done_quantity' => $m->done_quantity !== null ? (float) $m->done_quantity : null,
            ])->values(),
            'session' => $session,
            'stopped_seconds' => $seconds,
        ]);
    }

    /**
     * P1: tiny sheet endpoint for pages without the tlx fragment.
     * Returns the same finish-modal markup so the floating timer can open
     * the identical sheet anywhere. No layout, user-scoped (403 otherwise).
     */
    public function finishSheet(PlanItem $item)
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if(! $item->is_bundle, 422, __('Not a bundle.'));

        $html = view('plans.bundles._finish-modal')->render();

        return response()->json(['ok' => true, 'id' => $item->id, 'html' => $html])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Replace the topic list of an open box (add/remove topics).
     * Enforces one project (and one section when it has one) per box.
     */
    public function syncMembers(Request $request, PlanItem $item)
    {
        abort_if($item->user_id !== Auth::id(), 403);
        $data = $request->validate([
            'task_ids' => 'required|array|min:1|max:40',
            'task_ids.*' => 'integer',
        ]);

        $item = \App\Services\Plan\BundleService::syncMembers($request->user(), $item, $data['task_ids']);
        $this->forgetGoal($request->user(), $item->date);

        return response()->json([
            'ok' => true,
            'members' => $item->members->map(fn ($m) => [
                'task_id' => (int) $m->task_id,
                'title' => $m->task?->title ?? ('#'.$m->task_id),
                'status' => $m->status,
            ])->values(),
        ]);
    }

    /** Open topics that may still join this box. */
    public function candidates(PlanItem $item)
    {
        abort_if($item->user_id !== Auth::id(), 403);

        return response()->json([
            'ok' => true,
            'candidates' => \App\Services\Plan\BundleService::candidates(request()->user(), $item),
        ])->header('Cache-Control', 'no-store');
    }

    public function updateMember(UpdateBundleMemberRequest $request, PlanItem $item, int $task)
    {
        abort_if($item->user_id !== Auth::id(), 403);
        abort_if(! $item->is_bundle, 422, __('Not a bundle.'));
        abort_if($item->session_closed_at !== null, 422, __('Bundle session is closed.'));
        $data = $request->validated();
        $member = $item->members()->where('task_id', $task)->firstOrFail();
        abort_if((int) $member->user_id !== Auth::id(), 403);
        $member->update(['status' => $data['status']]);

        return response()->json(['ok' => true, 'task_id' => $task, 'status' => $member->status]);
    }

    /** Undo a recorded result and return the box to not done. */
    public function revert(Request $request, PlanItem $item)
    {
        abort_if((int) $item->user_id !== (int) Auth::id(), 403);
        abort_if(! $item->is_bundle, 422, __('Not a bundle.'));
        \App\Services\Plan\BundleSessionService::revert($request->user(), $item);

        return response()->json(['ok' => true]);
    }

    public function finish(FinishBundleRequest $request, PlanItem $item)
    {
        abort_if($item->user_id !== Auth::id(), 403);
        $data = $request->validated();
        $result = \App\Services\Plan\BundleSessionService::finish($request->user(), $item->fresh(), [
            'members' => collect($data['members'])->map(fn ($m) => [
                'task_id' => (int) $m['task_id'],
                'state' => $m['state'],
                'quantity' => isset($m['quantity']) && $m['quantity'] !== null ? (float) $m['quantity'] : null,
            ])->values()->all(),
            'total_pages' => isset($data['total_pages']) && $data['total_pages'] !== null ? (float) $data['total_pages'] : null,
            'duration_minutes' => $data['duration_minutes'] ?? null,
            'activity_type' => $data['activity_type'] ?? null,
            'remainder' => $data['remainder'] ?? null,
            'note' => $data['note'] ?? null,
            'idempotency_key' => $data['idempotency_key'] ?? null,
        ]);
        $item = $item->fresh()->load(['members.task:id,title,project_id,status', 'members.task.project:id,name']);
        $html = view('plans.week._item', ['item' => $item])->render();
        $remainderHtml = null;
        if (! empty($result['remainder_item_id'])) {
            $ri = PlanItem::where('id', $result['remainder_item_id'])->with(['members.task:id,title,project_id,status', 'members.task.project:id,name'])->first();
            if ($ri) {
                $remainderHtml = view('plans.week._item', ['item' => $ri])->render();
            }
        }

        return response()->json([
            'ok' => true,
            'summary' => $result['summary'],
            'entry' => $result['entry'] ?? null,
            'item_html' => $html,
            'remainder_item_html' => $remainderHtml,
            'remainder_item_id' => $result['remainder_item_id'],
        ]);
    }

    private function serialize(PlanItem $item): array
    {        $item->loadMissing(['members.task:id,title,project_id,status']);
        $total = $item->members->count();
        $done = $item->members->where('status', 'done')->count();

        return [
            'id' => $item->id,
            'is_bundle' => true,
            'title' => $item->title,
            'date' => $item->date->toDateString(),
            'period' => $item->period,
            'start_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
            'end_time' => $item->end_time ? substr((string) $item->end_time, 0, 5) : null,
            'day_zone_id' => $item->day_zone_id,
            'expected_minutes' => $item->expected_minutes,
            'expected_quantity' => $item->expected_quantity !== null ? (float) $item->expected_quantity : null,
            'quantity_unit' => $item->quantity_unit,
            'members_total' => $total,
            'members_done' => $done,
            'decision_status' => $item->decision_status,
        ];
    }

    private function forgetGoal($user, $weekish): void
    {
        try {
            $goal = \App\Models\Goal::forUser($user->id)->active()->first();
            if (! $goal) {
                return;
            }
            $week = \App\Models\WeeklyPlan::weekStartFor((string) $weekish);
            \App\Services\Goals\GoalWeekCardService::forget($user, $goal, $week);
        } catch (\Throwable $e) {
        }
    }
}
