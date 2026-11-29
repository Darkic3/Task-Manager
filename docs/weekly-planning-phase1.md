# Weekly Planning — Phase 1 Schema

Foundation tables for Weekly Planning. Independent from the existing Planner:
allocation never touches `tasks.due_date`, `tasks.time_period` or `tasks.due_time`.

Week convention: weeks start on **Saturday**
(`PlannerController@weekView` and time reports both use `startOfWeek(SATURDAY)`).
See `WeeklyPlan::WEEK_START_DAY` / `WeeklyPlan::weekStartFor()`.

## Tables

### weekly_plans
One plan per user per week. Unique `(user_id, week_start)`.
- `status`: `draft` (default) / `active` / `completed`
- Helpers: `weekEnd()` (Friday), `contains(date)`, `unresolvedItems()`

### weekly_expectations
Independent measurable targets of a plan. Multiple rows may share a title;
`duration` and `quantity` are separate rows, never merged.
- `metric_type`: `duration` / `quantity` / `frequency` / `completion`
- `target_value`: `decimal(10,2)`, `unit` nullable (e.g. `minutes`, `pages`, `sessions`)

### plan_items
One manually allocated activity for one date in a plan.
- `user_id`: denormalized owner (DayLog/TimeEntry convention) for per-user queries.
- `task_id`: nullable, `nullOnDelete` — deleting a task never deletes the item.
- Identity rule (model-level, `PlanItem::booted`): requires a task **or** a
  non-empty title; a task must belong to the item owner.
- `period`: optional `config('routines.periods')` key, flexible label only.
- `decision_status`: `pending` (default) / `carried` / `backlog` / `cancelled`.
  Pending items stay stored past their date; `scopeUnresolved()` retrieves
  pending items with `date < today` for the future Needs Attention UI.
- A task may be referenced by many items (no unique constraint on `task_id`).

### plan_moves
Append-only history of item changes (`from_date/to_date`, `from_period/to_period`,
`move_type`: `move` / `carry` / `backlog` / `cancel`, optional `reason`).
No workflow writes to it yet — Phase 1 only stores and reads.

## Delete behavior
Deleting a weekly plan removes its expectations, items and moves
(`cascadeOnDelete`), but never tasks. Deleting an item removes its moves only.
