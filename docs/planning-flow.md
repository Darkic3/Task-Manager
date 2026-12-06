# Planning flow (one page)

Goal → Project/Task → Week → Day → Log → Review.

## Source of truth

| Data | Truth | Notes |
|---|---|---|
| Task execution day | `tasks.due_date` (+ `time_period`/`due_time`) | Single write point: `TaskSchedulingService` (loop guard `::$syncing`) |
| Day allocation | `plan_items` (one active single-task row per task+date) | Mirrors the task; bundles/workouts never move `due_date` |
| Allocation history | `plan_moves` (`move/carry/backlog/cancel`, `reason`) | Day-close uses `reason=day_close` (no locks) |
| Actuals | `time_entries` (timer) + `day_logs` (manual) | Journal/mood never enter the timeline totals |
| Day classification | `day_logs.goal_class` (`aligned/neutral/leak`) | Review reads leaks only |
| Law score | `law_events` via `LawEventService` | Synced from tasks/routines/DayLog |

## Pages

- `/planner?view=day` — today: tasks grid (unscheduled only) + **Today plan** block (timeline fragment: Now/Next, zones, goal, close-day).
- `/planner?view=week` — 7 columns: due tasks + plan chips (standalone/bundle/workout, clock, ✓) + "Arrange week" → `/plans/{weekStart}`.
- `/planner?view=month` — counters include PlanItems (no double count).
- `/plans/{weekStart?}` — weekly planning board (source of PlanItems).
- `/plans/needs-attention` — unresolved allocations queue.
- `/plans/day/*` — old standalone day page redirects (302) to the planner; action endpoints (`time/daylog/close/fragment/nownext`) stay for the fragment.

## Rules

- One card per thing: a scheduled task lives in the Today block, not the old grid (`?legacy_grid=1` restores the old list for comparison).
- Closing a day only records decisions (tomorrow/backlog/skip/zone move); nothing locks.
- Retired: `plans.day.index` / `plans.day.timeline` views (deprecated, kept for reference).
