# صفحهٔ «امروز» پلنر — داکیومنت کامل (برای بازبینی و بهبود با AI)

> **دامنه:** فقط فیلتر «امروز» در پلنر روزانه:
> `GET /planner?view=day&date=2026-12-14&today_view=today`
> فیلترهای «Timeline» و «Tasks» و بقیهٔ صفحهٔ پلنر بیرون از این دامنه‌اند.
>
> **هدف سند:** یک AI یا توسعه‌دهندهٔ تازه بتواند بدون خواندن کل پروژه، این صفحه را بفهمد، تغییر دهد و بهتر کند.
>
> **تاریخ:** ۲۰۲۶-۱۲-۱۴ · **فریم‌ورک:** Laravel + Blade + JS دستی (بدون Vue در این بخش) · **زبان UI:** فارسی/RTL با کلیدهای ترجمه.

---

## فهرست

1. [یک نگاه کلی](#1-یک-نگاه-کلی)
2. [نقطهٔ ورود و مسیر درخواست](#2-نقطهٔ-ورود-و-مسیر-درخواست)
3. [لایهٔ دادهٔ سرور](#3-لایهٔ-دادهٔ-سرور)
4. [قرارداد ردیف تایم‌لاین](#4-قرارداد-ردیف-تایم‌لاین)
5. [قرارداد زون](#5-قرارداد-زون)
6. [مدل ردیف «امروز» و قواعد هویت](#6-مدل-ردیف-امروز-و-قواعد-هویت)
7. [Now/Next و صف تصمیم](#7-nownext-و-صف-تصمیم)
8. [قرارداد endpointها](#8-قرارداد-endpointها)
9. [ساختار view و DOM](#9-ساختار-view-و-dom)
10. [CSS و زبان طراحی](#10-css-و-زبان-طراحی)
11. [جاوااسکریپت: چرخهٔ عمر و رفتارها](#11-جاوااسکریپت-چرخهٔ-عمر-و-رفتارها)
12. [اکشن‌ها و endpointهایشان](#12-اکشن‌ها-و-endpointهایشان)
13. [مرور روز و بستن روز](#13-مرور-روز-و-بستن-روز)
14. [مدل‌های دادهٔ درگیر](#14-مدل‌های-دادهٔ-درگیر)
15. [کارایی و ریسک‌های شناخته‌شده](#15-کارایی-و-ریسک‌های-شناخته‌شده)
16. [شکاف‌ها و باگ‌های محتمل](#16-شکاف‌ها-و-باگ‌های-محتمل)
17. [نقشهٔ فایل‌ها](#17-نقشهٔ-فایل‌ها)
18. [تست و بررسی](#18-تست-و-بررسی)
19. [بریف آماده برای AI + چک‌لیست بهبود](#19-بریف-آماده-برای-ai--چک‌لیست-بهبود)

---

## 1. یک نگاه کلی

«امروز» یک **داشبورد اجرای روز** است. صفحه یک اسکلت کوچک می‌فرستد و بدنهٔ اصلی را با fetch از سرور می‌گیرد.

چهار بلوک اصلی از بالا به پایین:

| بلوک | نقش | فایل |
|---|---|---|
| Now / Next | چه چیزی الان در جریان است، بعدی چیست، تایمر و اکشن سریع | `_nownext.blade.php` |
| Shape of the day | ریل افقی کل روز، عقربهٔ «الان»، آمار و حلقهٔ درصد | `_daypath.blade.php` |
| تصمیم / هدف | صف «نیاز به تصمیم» و کارت هدف | `_body.blade.php` + `_goal.blade.php` |
| زون‌ها | ردیف‌های روز داخل زون‌های زمانی + بدون‌ساعت + روتین‌ها | `_zone.blade.php` + `_row.blade.php` |

قاعدهٔ اصلی محصول: **هر چیز روز فقط یک ردیف**. تسک، PlanItem، باکس (Bundle)، ورزش، TimeEntry، DayLog، روتین و تسک بدون PlanItem همه در یک لیست‌اند و تکراری نمی‌شوند.

```text
مرورگر
  GET /planner?view=day&date=...&today_view=today
    └─ PlannerController@index → dayView()  (کل پلنر)
         └─ planner/index.blade.php
              └─ planner.today._section   (اسکلت + استایل + مودال‌ها)
                   └─ JS: GET /planner/today/fragment?date=...
                        └─ PlannerTodayController@fragment
                             └─ TodayBoardService::forDay()
                                  ├─ PlanDayViewService::timeline()
                                  │    └─ DayTimelineService::day()
                                  ├─ PlanDayViewService::dayData()   (هدف)
                                  ├─ RoutinePlannerService::getDayRoutinesData()
                                  ├─ TodayRowFactory
                                  ├─ NowNextService::forDay()
                                  └─ decisionQueue()
                        ← JSON { ok, html, zones, counts, now_next, ... }
                   ← innerHTML در #plTodayBody
```

---

## 2. نقطهٔ ورود و مسیر درخواست

### 2.1 روت صفحه

`routes/web.php`

```php
Route::get('/planner', [PlannerController::class, 'index'])->name('planner.index');
Route::get('/planner/today/fragment', [PlannerTodayController::class, 'fragment'])->name('planner.today.fragment');
Route::get('/planner/today/nownext', [PlannerTodayController::class, 'nownext'])->name('planner.today.nownext');
Route::get('/planner/today/review', [PlannerTodayController::class, 'review'])->name('planner.today.review');
Route::post('/planner/today/review', [PlannerTodayController::class, 'reviewApply'])->name('planner.today.review.apply');
```

### 2.2 سوییچ سه‌حالته

در `resources/views/planner/index.blade.php` (حدود خط ۳۰۵۰) سه لینک وجود دارد: `today_view=today|timeline|tasks`.

```blade
@if($view === 'day' && ($todayView ?? 'timeline') === 'today')
    @include('planner.today._section', ['date' => $date])
@endif
```

`PlannerController@dayView` مقدار `today_view` را اعتبارسنجی می‌کند و اگر نامعتبر بود به `timeline` برمی‌گردد.

### 2.3 بهینه‌سازی مخصوص همین فیلتر

در `dayView()` دو چیز برای `today_view=today` خاموش می‌شود، چون بخش امروز خودش داده را می‌آورد:

```php
$pendingApp = $todayView === 'today' ? [] : $pending->map(...); // رندر تک‌تک ردیف‌های تسک
$nextUp    = $todayView === 'today' ? null : $this->buildNextUp(...);
```

هزینهٔ `$pendingApp` با صدها تسک باز سنگین است؛ برای همین در «امروز» حذف شده.

---

## 3. لایهٔ دادهٔ سرور

### 3.1 `PlanDayViewService` — دروازهٔ مشترک

`timeline()` سه کار می‌کند:

1. `DayZoneService::ensureDefaults($user)` — اگر کاربر زون پیش‌فرض ندارد، بسازد.
2. `WorkoutBlockService::ensureBlocks($user, $day, $day)` — بلوک ورزشی روز را تضمین کند.
3. `DayTimelineService::day($user, $day, ['gaps' => ...])` و سپس غنی‌سازی با `study_part` از `TaskPlanStatsService`.

`dayData()` هدف و دوره‌ها را می‌آورد: `GoalWeekCardService::data`, `GoalDayTarget`, `GoalMetricsService::today`, `GoalShareService`, `goalRestFor`, `periodMeta`.

`closePayload()` دادهٔ پنل مرور/بستن روز را می‌سازد: کارهای ناتمام، گپ‌ها، خواب، بازتاب، خلاصه، فردا.

### 3.2 `DayTimelineService` — منبع واحد روز

**تعداد کوئری ثابت است، نه وابسته به تعداد ردیف.** `fetchRange()` این‌ها را یک‌جا می‌گیرد:

- `PlanItem` با eager load: task, task.parent, task.project, timeEntries, dayLogs, zone, workoutDay, members.task, members.task.project
- `TimeEntry` روز
- `DayLog` با `kind=activity`
- `WorkoutSession` + شمارش ست‌ها با یک کوئری گروهی
- روتین‌ها + تکمیل‌ها (batch)
- `DayZone` فعال + `DayZoneOverride` بازه
- شمارش `PlanItem` حل‌نشده (برای نشان «کارهای گذشته»)
- تسک‌های سررسید همان روز که PlanItem ندارند

**`buildDay()` این ردیف‌ها را می‌سازد:**

| سازنده | منبع | نکته |
|---|---|---|
| `planRow` | PlanItem | TimeEntry/DayLog متصل در همین ردیف جمع می‌شوند |
| `timeRow` | TimeEntry بدون PlanItem | origin = `unplanned` |
| `dayLogRow` | DayLog بدون PlanItem/TimeEntry | origin = `unplanned` |
| `standaloneWorkoutRow` | WorkoutSession بدون بلوک | |
| `taskDueRow` | Task سررسید بدون PlanItem | اگر داخل باکس باشد حذف می‌شود |
| `timedRoutineRows` | روتین با ساعت دقیق | روتین بی‌ساعت اینجا نمی‌آید |

**`assemble()`** زون‌ها را از `resolved` می‌سازد، ردیف‌ها را با `zone_id` سطل‌بندی می‌کند، گپ‌ها و خلاصه را حساب می‌کند.

> نکتهٔ مهم: هر زون در خروجی هم کلیدهای مسطح دارد و هم `zone` تودرتو. دلیل: خواننده‌های قدیمی `$z['zone']['id']` می‌خواستند و بقیه کلید مسطح. این کار عمدی است؛ حذفش زون‌ها را بی‌شناسه و بی‌ساعت می‌کند.

### 3.3 گپ‌ها (زمان آزاد)

`gaps()` بازه‌های آزاد ≥ ۲۰ دقیقه را برمی‌گرداند:

- فقط برای روز امروز یا گذشته (`gapsAllowed`).
- امروز تا «الان» بریده می‌شود.
- زون‌های `kind=fixed` گپ نمی‌گیرند.
- ردیف‌ها با بازهٔ برنامه‌ریزی‌شده و بازهٔ واقعی هر دو به‌عنوان اشغال حساب می‌شوند.

---

## 4. قرارداد ردیف تایم‌لاین

خروجی `planRow()` (کلیدهای اصلی؛ همهٔ خواننده‌ها به این شکل تکیه دارند):

```php
[
  'key' => 'plan:123',            // هویت یکتا: plan: | te: | dl: | ws: | task: | rt:
  'source' => 'plan',             // plan | time | daylog | workout | task | routine
  'origin' => 'planned',          // planned | unplanned
  'state' => 'pending',           // pending | in_progress | partial | completed | cancelled | backlog | carried | skipped | violated
  'title' => '...',
  'subtitle' => 'نام پروژه',
  'is_bundle' => false,
  'members' => [],                // اعضای باکس
  'members_done' => 0,
  'members_total' => 0,
  'has_unrecorded' => false,
  'start' => '09:00', 'end' => '10:30',      // ساعت برنامه
  'planned_minutes' => 90,
  'is_assumed' => false,
  'actual_minutes' => 75,
  'actual_start' => '09:05', 'actual_end' => '10:20',
  'pages' => 0.0,
  'quantity' => null, 'quantity_unit' => null,
  'zone_id' => 2,
  'goal_class' => null,           // aligned | neutral | leak
  'plan_item_id' => 123,
  'ids' => ['task_id','workout_day_id','session_id','time_entry_id','daylog_id'],
  'time_entry_ids' => [1,2],
  'single_entry' => ['id'=>1,'override'=>'auto'],  // فقط اگر دقیقاً یک ورودی stopped باشد
  'moves_count' => 0,
  'is_ghost' => false,            // واقعی با برنامه هم‌پوشانی ندارد یا >۳۰ دقیقه جابه‌جا شده
  'workout' => ['exercises'=>6,'sets'=>18],
  'is_failed' => false, 'fail_note' => null,       // فقط task
]
```

قواعد قابل توجه:

- `state` از `decision_status` و `executionState()` می‌آید؛ ورزش از وضعیت `WorkoutSession`.
- `actual_minutes` = ثانیهٔ TimeEntry (stopped از `duration_seconds`، باز از `elapsedSeconds`) + DayLog؛ DayLog متصل به TimeEntry دوباره شمرده نمی‌شود.
- `is_ghost` یعنی «در برنامه بود ولی جای دیگری انجام شد»؛ در UI چیپ «Slot» می‌گیرد.
- `pages` و `quantity` جدا هستند تا چیپ تکراری ساخته نشود.

---

## 5. قرارداد زون

```php
[
  'id' => 1,
  'name' => 'Morning',
  'kind' => 'focus',              // focus | fixed | ...
  'start_time' => '06:00',
  'end_time' => '12:00',
  'capacity_minutes' => 360,
  'zone' => [ /* همان آرایه، برای خواننده‌های قدیمی */ ],
  'rows' => [ /* ردیف‌های تایم‌لاین */ ],
  'planned_minutes' => 210,
  'actual_minutes' => 160,
  'item_count' => 4,
  'unplanned_minutes' => 30,
  'gaps' => [['start'=>'10:30','end'=>'11:15','minutes'=>45]],
]
```

- `DayZoneOverride` می‌تواند نام/ساعت زون را برای یک تاریخ عوض کند یا زون را مخفی کند.
- ترتیب زون‌ها با `start_time` است، نه `sort_order`.
- `capacity_minutes` اگر ستون خالی باشد از طول بازه پر می‌شود.

---

## 6. مدل ردیف «امروز» و قواعد هویت

### 6.1 `TodayRow`

شیء ساده با `key`, `kind`, `title`, `subtitle`, `group`, `zoneId`, `period`, `start`, `end`, `sort`, `state`, `chips`, `actions`, `payload`, `meta`.

`isSettled()` = `completed | skipped | cancelled`.

انواع `kind`:

| kind | معنی |
|---|---|
| `task` | تسک سررسید بدون PlanItem |
| `plan` | PlanItem با تسک |
| `bundle` | باکس اجرا (PlanItem با `is_bundle`) |
| `workout` | بلوک یا سشن ورزش |
| `standalone` | PlanItem بدون تسک (مثلاً ورزش دستی) |
| `time` | TimeEntry بدون PlanItem |
| `daylog` | DayLog مستقل |
| `routine` | روتین |

### 6.2 `TodayRowFactory`

- `fromTimeline()`: نگاشت خام → `TodayRow`، ساخت `chips` و `actions`.
- `actionsFor()`: فهرست توانایی‌ها بر اساس `kind` و `state`.
- `fromRoutine()`: ردیف کامل روتین با استریک، مراحل، حالت avoid.
- `mergeRoutine()`: روتین تایم‌لاین و روتین بخش روتین‌ها را یکی می‌کند؛ هویت و ساعت با ردیف تایم‌لاین می‌ماند.

### 6.3 Dedupe در `TodayBoardService`

```php
$key = $byTask ? 'task:'.$taskId
      : ($itemId > 0 ? 'item:'.$itemId : $row->key);
// ردیف مرده (cancelled/skipped):
$key = 'dead:'.$kind.'|'.trim($title);
```

قواعد کامل:

1. تسک با PlanItem فعال → فقط ردیف PlanItem.
2. TimeEntry/DayLog متصل → داخل همان ردیف.
3. WorkoutSession با بلوک ورزشی همان روز → یک ردیف.
4. روتین تایم‌لاین + روتین لیست روتین‌ها → یک ردیف (`routine:{id}`).
5. اعضای باکس از لیست حذف می‌شوند (`members` داخل باکس نمایش داده می‌شوند).
6. دو ردیف مردهٔ هم‌نام (کنسل/رد) → یکی.

### 6.4 خروجی نهایی `forDay()`

```php
[
  'date' => '2026-12-14',
  'zones' => [...],
  'unzoned' => [...],
  'routines' => [...],
  'summary' => ['planned_minutes'=>..., 'done_minutes'=>..., 'unplanned_minutes'=>..., 'by_goal_class'=>[...]],
  'pending_past_count' => 0,
  'counts' => ['items'=>0,'open'=>0,'done'=>0,'routines_done'=>0,'routines_total'=>0],
  'goal' => ['card'=>..., 'day_targets'=>..., 'day_projects'=>..., 'rest'=>...],
  'now_next' => ['now'=>..., 'next'=>..., 'zone'=>..., 'timer'=>...],
  'decision_queue' => ['unresolved_items'=>0,'overdue_tasks'=>0,'total'=>0],
  'periods' => [...],
]
```

`counts.open` = ردیف‌های `! isSettled()`. `counts.done` فقط `completed`.

---

## 7. Now/Next و صف تصمیم

### 7.1 `NowNextService::forDay()`

- **تایمر:** آخرین TimeEntry با وضعیت `running` یا `paused`.
- **now:**
  1. اگر تایمر running باشد و `plan_item_id` داشته باشد → همان ردیف.
  2. وگرنه ردیف تایمر مستقل (`source=time`).
  3. اگر تایمر نبود و روز «امروز» است → اولین ردیف pending که ساعتش `start <= now < end`.
- **next:** نزدیک‌ترین ردیف pending با `start > now`؛ اگر نبود، اولین ردیف pending بعد از now.
- **zone:** زون جاری + `remaining_minutes` + `free_minutes` (ظرفیت − برنامه‌ریزی‌شده).
- در روز گذشته/آینده `clock = null` است؛ پس «الان» بر اساس ساعت واقعی فقط برای امروز معنا دارد.

خروجی `now`: `key, source, state, title, start, end, plan_item_id, ids` (و برای تایمر مستقل `te:{id}`).

### 7.2 صف تصمیم

`decisionQueue()` دو چیز را جمع می‌زند:

- PlanItemهای حل‌نشده (`unresolved`) بدون بلوک ورزشی،
- تسک‌های overdue که پروژهٔ فعال دارند و از قبل PlanItem ندارند.

این ادغام یک تصمیم محصولی است: «Overdue» و «Needs Attention» یک صف واحد شدند. در سند `docs/today-merged.md` نوشته شده بعد از پیاده‌سازی بازبینی شود.

---

## 8. قرارداد endpointها

### 8.1 `GET /planner/today/fragment?date=YYYY-MM-DD&gaps=1`

پاسخ JSON:

```json
{
  "ok": true,
  "date": "2026-12-14",
  "html": "<div id=\"plTodayRoot\" ...>...</div>",
  "zones": [ ... ],
  "unzoned": [ ... ],
  "routines": [ ... ],
  "summary": { "planned_minutes": 0, "done_minutes": 0, "unplanned_minutes": 0, "by_goal_class": {} },
  "counts": { "items": 0, "open": 0, "done": 0, "routines_done": 0, "routines_total": 0 },
  "goal": { ... },
  "now_next": { ... },
  "decision_queue": { ... },
  "pending_past_count": 0,
  "periods": { ... }
}
```

- هدر `Cache-Control: no-store`.
- `html` همان `planner.today._body` است؛ کلاینت فقط `innerHTML` می‌کند.
- `zones` و بقیهٔ کلیدها برای مصرف‌کننده‌های دیگر (تست، افزونه) هم برگردانده می‌شوند.

### 8.2 `GET /planner/today/nownext?date=...`

`{ ok, date, html }` که `html` فقط `_nownext` است. هر ۶۰ ثانیه صدا زده می‌شود.

### 8.3 `GET /planner/today/review?date=...`

`{ ok, date, html }` برای شیت مرور روز.

### 8.4 `POST /planner/today/review`

ورودی اعتبارسنجی‌شده:

```php
[
  'date' => 'nullable|date',
  'items' => 'nullable|array|max:200',
  'items.*.kind' => 'in:plan,bundle,workout_plan,task,routine,workout_session',
  'items.*.id' => 'integer',
  'items.*.action' => 'string|max:20',
  'items.*.date' => 'nullable|date',
  'items.*.session_id' => 'nullable|integer',
  'reflection' => 'nullable|string|max:2000',
  'reflection_id' => 'nullable|integer',
  'sleep_time' => 'nullable|date_format:H:i',
  'sleep_routine_id' => 'nullable|integer',
]
```

خروجی `{ ok, applied, skipped }`. نوشتن **تراکنشی و idempotent** است: هر تصمیم قبل از نوشتن وضعیت فعلی را دوباره می‌خواند، پس ارسال دوبارهٔ همان دسته رکورد تکراری نمی‌سازد.

---

## 9. ساختار view و DOM

### 9.1 `_section.blade.php` — پوسته

```html
<section id="plTodayHost" class="pl-today-host"
         data-url="...fragment" data-nownext-url="..."
         data-add-url="...plans.add" data-reorder-url="..."
         data-move-url-template="...plans/items/__ID__/move"
         data-review-url="..." data-review-apply-url="..." data-date="YYYY-MM-DD">
  <div class="pl-today-shell">
    <div class="pl-today-head">… عنوان، تعداد، دکمهٔ مرور، + </div>
    <div id="plTodayBody">… اسکلت…</div>
  </div>
  <script type="application/json" id="plTodayI18n">…</script>
  <div id="plTodayToast">…</div>
  <div id="plTodayEntryEdit">…فرم ویرایش سریع ورودی زمان…</div>
  <div id="plTodayReview" hidden></div>
  <div id="plTodayCloseBar" hidden>…</div>
  @include('planner.today._add-modal')
  @include('plans._add-sheet')
  @include('plans.bundles._picker-modal')
</section>
```

`_styles` در ابتدای همین فایل include می‌شود.

### 9.2 `_body.blade.php` — ترتیب بلوک‌ها

```blade
<div id="plTodayRoot" class="pl-today" data-date="{{ $date }}">
    @include('_nownext')
    @include('_daypath')
    {{-- legend، فقط اگر ردیفی هست --}}
    {{-- صف تصمیم، فقط اگر total > 0 --}}
    @include('_goal')
    {{-- zones --}}
    @include('_zone', variant: 'zone')
    {{-- unzoned: variant="unzoned" --}}
    {{-- routines: variant="routines" --}}
    {{-- یا _empty --}}
</div>
```

`$hasRows` از مجموع `item_count` زون‌ها + `unzoned` + `routines` می‌آید.

### 9.3 `_nownext.blade.php`

سه حالت:

- ردیف «الان»: نقطه، برچسب، عنوان، «نام زون · n دقیقه مانده»، ساعت elapsed (اگر تایمر) یا بازه، اکشن‌ها.
- ردیف «بعدی»: عنوان، ساعت شروع، پخش تایمر، پرش به کارت.
- خالی: «Nothing planned right now» + دو دکمهٔ Plan / Log.

اکشن‌های «الان» بر اساس نوع: ورزش (لینک)، در جریان (پایان)، در انتظار (شروع). منوی سه‌نقطه: Details، Edit time/quantity، Tomorrow/Postpone.

### 9.4 `_daypath.blade.php`

- `$dayStart` = کمترین `start_time` زون، `$dayEnd` = بیشترین `end_time`. اگر زون بی‌ساعت باشد، ۶:۰۰ تا ۲۴:۰۰.
- هر زون یک قطعهٔ `button` با `inset-inline-start` و `width` نسبتی و رنگ `id % 6`.
- قطعهٔ خالی `is-empty` با شفافیت کم.
- `data-plt-goto-zone="ID"` → کلیک = اسکرول به همان زون.
- لایهٔ گذشته (`data-plt-daypath-past`) و عقربه (`pl-today-track-head`) با متغیر `--now`.
- تیک‌های ساعت شروع هر زون + پایان روز.
- چهار آمار: Planned، Done، Unplanned، Routines (x/y) + حلقهٔ درصد `done/planned`.
- `data-start` / `data-end` روی ریشه برای محاسبهٔ مجدد در JS.

### 9.5 `_zone.blade.php`

هدر زون:

- بلوک ساعت: شروع بزرگ، فلش، پایان (`pl-today-zone-clock`).
- نقطهٔ رنگی، سوییچ جمع/باز (`data-today-zone-toggle`)، نام، «n tasks»، `hint`.
- دکمهٔ `+` با `data-pltoday-add="existing"` و `data-zone-id`.

نوار ظرفیت: مدت زون، `planned / capacity`، درصد، `left`. نوار پیشرفت با دو لایه (`i` = برنامه، `b` = واقعی).

بدنه (`pl-today-group-body`): کلاس `has-clock` اگر ساعت دارد، `data-start/end`، برچسب ساعت شروع، هشدار تداخل، ردیف‌ها، گپ‌ها، برچسب ساعت پایان. در پایان زون یک مارکر «Ends HH:MM».

رنگ‌ها با CSS variable روی `section`:

```html
style="--zone-c:#6366f1;--zone-soft:#f5f6ff;--zone-line:#e0e4ff"
```

پالت: `['#6366f1','#0ea5e9','#10b981','#d97706','#db2777','#7c3aed']` با ایندکس `id % 6`.

### 9.6 `_row.blade.php` — قرارداد DOM هر ردیف

```html
<div class="pl-today-row is-task is-pending"
     data-row-key="plan:123"
     data-row-kind="task"
     data-time="09:00"
     data-plt-task="55"
     data-plt-item="123"
     data-actions="toggle,timer,..."
     draggable="true">
  <span class="pl-today-rail"></span>
  <span class="pl-today-state">…آیکون وضعیت…</span>
  <div class="pl-today-main">
    <div class="pl-today-title-line">عنوان، بج روتین، بج Done، زیرعنوان</div>
    <!-- باکس: اعضا + نوار + دکمه‌های ثبت نتیجه / ویرایش موضوع‌ها -->
    <div class="pl-today-chips">…چیپ‌ها…</div>
  </div>
  <div class="pl-today-actions">@include('_actions')</div>
  <a class="pl-today-open">…</a>
  <!-- نوار «Day plan»: حذف از امروز / انجام نشد / فردا / حذف تسک -->
  <div class="pl-today-forms">@include('_forms')</div>
</div>
```

**این ساختار قرارداد JS است. تغییر نام کلاس‌ها یا `data-*` بدون به‌روزرسانی JS، اکشن‌ها، درگ‌ودراپ و جمع‌شدن زون را می‌شکند.**

`_actions.blade.php` اکشن‌های اصلی را می‌سازد و بقیه را در منوی `details.pl-today-menu` گروه‌بندی می‌کند: Run، Time & effort، Move، Close، Category.

`_forms.blade.php` فرم‌های inline را می‌سازد: Done with time، ویرایش اجرا، تنظیم ساعت، «چه کاری کردی به‌جایش؟»، ثبت نتیجهٔ باکس، ویرایش اعضای باکس، تاریخ تسک، لاگ روتین، ثبت slip.

### 9.7 `_goal.blade.php`

- عنوان هدف یا «No active goal yet».
- بج روز استراحت.
- لینک تنظیمات هدف.
- نوار پیشرفت `todayMinutes / levels.target`.
- خط پایین: دقیقهٔ امروز + `actual / floor · target · stretch`.

### 9.8 `_review` و `_review-row`

شیت مرور: صف تصمیم، «Not done today»، خواب، بازتاب یک‌جمله‌ای، گپ‌های خالی، خلاصه و فردا. هر ردیف یک `select` با `data-review-action` دارد؛ برای `date` یک input تاریخ باز می‌شود.

---

## 10. CSS و زبان طراحی

همهٔ استایل‌ها در `_styles.blade.php` و **داخل `#plTodayHost` scope** شده‌اند تا فیلترهای دیگر پلنر را تغییر ندهند. این یک قید محصولی است: «روی فیلترها و حالات تایم‌لاین و تسک‌ها نباید این ادیت‌ها اثر بگذارد».

نکات:

- پالت بنفش/نیلی برای سربرگ‌ها، سبز فقط برای «الان» و موفقیت.
- `--zone-c`, `--zone-soft`, `--zone-line` از Blade تزریق می‌شوند.
- `--now` روی `[data-plt-daypath]` توسط JS به‌روز می‌شود.
- `@media (prefers-reduced-motion: reduce)` همهٔ انیمیشن‌ها و ترنزیشن‌ها را خاموش می‌کند.
- `@media (pointer: coarse)` هدف لمسی بزرگ‌تر.
- `@media (max-width: 480px)` و `640px` چیدمان موبایل.
- انیمیشن‌ها: `plTodayJump` برای پرش به زون، `is-flash` برای هایلایت ردیف.

---

## 11. جاوااسکریپت: چرخهٔ عمر و رفتارها

فایل: `public/assets/js/planner-today.js` — یک IIFE، ۹۵۲ خط، scope: `#plTodayHost`. اگر هاست نبود، کد اجرا نمی‌شود.

### 11.1 راه‌اندازی

1. خواندن `data-*` از هاست و `#plTodayI18n`.
2. `refresh()`: خالی کردن `#plTodayBody`، نمایش skeleton، fetch fragment، `innerHTML`، سپس:
   - `applyZoneStates(body)` — جمع‌شدن ذخیره‌شده در localStorage
   - `paintNow()` — علامت زون جاری
   - `paintDayPath()` — ساعت زنده و درصد ریل
   - `focusNowZone()` — اسکرول خودکار به زون جاری (یک‌بار در هر تاریخ)
   - `paintCloseBar()` — نوار بستن روز بعد از ۲۰:۰۰
   - رویداد `pltoday:loaded`

### 11.2 توابع کلیدی

| تابع | کار |
|---|---|
| `send(url, method, data)` | fetch JSON + هدر CSRF + پرتاب خطا با پیام سرور |
| `after(json)` | `TM.sync()`، `refresh()`، توست پیام |
| `refresh()` | بارگذاری کامل بدنه |
| `refreshNowNext()` | فقط جایگزینی `#plTodayNowNext` |
| `paintNow()` | افزودن `is-now` و بج `● HH:MM` قبل از chevron داخل `.pl-today-group-toggle` |
| `paintDayPath()` | `--now`، عرض لایهٔ گذشته، ساعت هدر |
| `focusNowZone()` | باز کردن زون بسته و `scrollIntoView({block:'center'})`؛ یک‌بار برای هر تاریخ |
| `jumpToZone(id)` | پرش از قطعهٔ ریل به زون + کلاس `is-jump` |
| `setCollapsed()` / `applyZoneStates()` | ذخیره در `pltoday.zone.<groupKey>` |
| `revealRow()` | باز کردن زون، اسکرول، هایلایت |
| `runAction()` | سوییچ مرکزی همهٔ `data-plt-action`ها |
| `openAddBox()` | پل به `window.PlannerTodayAdd` یا شیت مشترک |
| `loadBoxCandidates()` | پر کردن لیست موضوع‌های قابل افزودن به باکس |
| `paintCloseBar()` | نمایش نوار بستن روز؛ ذخیرهٔ رد شدن در `pltoday.closebar.<date>` |

### 11.3 زمان‌بندها

- هر ۶۰ ثانیه: `refreshNowNext`, `paintCloseBar`, `paintDayPath`.
- هر ۱ ثانیه: به‌روزرسانی `[data-plt-elapsed]` از پایهٔ سرور.
- `visibilitychange`: وقتی تب برگشت، هر سه تابع دوباره اجرا می‌شوند.
- توجه: `paintNow()` در این تایمرها نیست؛ فقط بعد از `refresh()` اجرا می‌شود. (بخش ۱۶)

### 11.4 درگ‌ودراپ

- `dragstart` روی `.pl-today-row[draggable="true"]`، ذخیرهٔ `data-row-key`.
- `dragover` روی `.pl-today-group` → کلاس `is-drop`.
- `drop`:
  - اگر `data-plt-item` دارد و زون عوض نشده → `POST /plans/items/reorder` با لیست `{id, sort_order}`.
  - اگر زون عوض شده → `POST /plans/items/{item}/move` با `{date, to_zone_id}`.
  - اگر فقط تسک است (`data-plt-task`) → `POST /plans/add` با `{task_ids, date, day_zone_id}`.
  - در غیر این صورت فقط `refresh()` (بازگشت بصری).

### 11.5 API عمومی

```js
window.PlannerToday = {
  refresh(),
  payload(),   // آخرین JSON
  get date()
}
```

---

## 12. اکشن‌ها و endpointهایشان

| `data-plt-action` | متد و مسیر | توضیح |
|---|---|---|
| `task-toggle` | `POST /planner/tasks/{task}/toggle` | تکمیل/برگشت تسک |
| `plan-complete` | `POST /plans/items/{item}/execution` با `execution_status=completed` | تکمیل PlanItem |
| `task-timer` | `window.plStartTaskTimer` | تایمر تسک |
| `plan-timer` | `window.TM.start({plan_item_id, task_id})` | تایمر PlanItem |
| `timer-stop` | `window.TM.stop()` یا `POST /time/stop` | پایان تایمر |
| `goto-card` | — | پرش به ردیف |
| `now-edit` | — | باز کردن فرم ویرایش زمان/مقدار |
| `task-focus` | `window.openFocusWorkstation` | حالت تمرکز |
| `task-study` | `POST /planner/tasks/{task}/complete-study` | ثبت جلسهٔ مطالعه |
| `task-postpone` | `POST /planner/tasks/{task}/postpone` با `action=clear|tomorrow` | جابه‌جایی |
| `task-fail` | `POST /planner/tasks/{task}/fail` | انجام نشد + دلیل |
| `task-unfail` | `POST /planner/tasks/{task}/unfail` | برگشت |
| `task-rename` | `POST /planner/tasks/{task}/title` | تغییر عنوان |
| `task-estimate` | `POST /planner/tasks/{task}/estimate` | تخمین ساعت |
| `task-destroy` | `DELETE /tasks/{task}` | حذف با تأیید |
| `assign-zone` | `POST /plans/add` | افزودن تسک به زون |
| `plan-carry` | `POST /plans/items/{item}/carry` | فردا |
| `plan-cancel` | `POST /plans/items/{item}/cancel` | انجام نشد |
| `plan-remove` | `DELETE /plans/items/{item}` | حذف از امروز |
| `block` | `PATCH /time/entries/{entry}/block` با `state=auto|block|skip` | شمارش به‌عنوان بلوک |
| `goal-class` | `PATCH /plans/daylogs/{dayLog}/goal-class` | دسته‌بندی نتیجه |
| `routine-toggle` | `POST /planner/routines/{routine}/toggle?date=` | تیک روتین |
| `routine-skip` | `POST /planner/routines/{routine}/skip?date=` | انجام نشد |
| `routine-postpone` | `POST /planner/routines/{routine}/postpone?date=` | فردا |
| `bundle-member` | `PATCH /plans/bundles/{item}/members/{task}` با `status=done|pending` | تیک موضوع باکس |

فرم‌ها (بدون `data-plt-action`، با `form[data-plt-form]`):

| فرم | مسیر |
|---|---|
| Done with time | `POST /plans/items/{item}/execution` (+ در صورت وجود تسک، toggle) |
| ویرایش اجرا | `POST /plans/items/{item}/execution` |
| تنظیم ساعت | `POST /plans/items/{item}/move` |
| چه کاری کردی به‌جایش | `POST /planner/day-logs` |
| ثبت نتیجهٔ باکس | `POST /plans/bundles/{item}/finish` |
| ویرایش اعضای باکس | `POST /plans/bundles/{item}/members` |
| تاریخ تسک | `POST /planner/tasks/{task}/schedule` |
| لاگ روتین | `POST /planner/routines/{routine}/log` |
| ثبت slip | `POST /planner/routines/{routine}/slip` |
| ویرایش سریع ورودی زمان | `PATCH /time/entries/{entry}/duration` |

همهٔ درخواست‌ها `Content-Type: application/json`, `X-CSRF-TOKEN`, `X-Requested-With` دارند و پاسخ غیر `2xx` یا `ok:false` به توست خطا تبدیل می‌شود.

---

## 13. مرور روز و بستن روز

- دکمهٔ ماه در هدر و دکمهٔ Review در صف تصمیم → `openReview()` → `GET /planner/today/review`.
- `TodayReviewService::review()` سه دسته می‌سازد: `queue` (گذشتهٔ حل‌نشده + overdue)، `today` (PlanItem، تسک، روتین، سشن باز)، و بلوک شب/خلاصه/فردا.
- هر ردیف `kind` و `options` دارد؛ `workout_plan` فقط `keep|skip` دارد، روتین avoid فقط `keep|slip`.
- ثبت: `submitReview()` فقط ردیف‌هایی را می‌فرستد که `action !== 'keep'` است، بعد `{date, items, reflection?, sleep_time?}`.
- سرور در `apply()` هر تصمیم را داخل تراکنش و با بازخوانی وضعیت اجرا می‌کند:

| action | اثر |
|---|---|
| `tomorrow` / `date` | جابه‌جایی PlanItem یا `due_date` تسک |
| `backlog` | `decision_status=backlog` |
| `cancel` / `skip` | کنسل یا رد |
| `today` | آوردن به امروز |
| `slip` | ثبت slip روتین |

`applied` و `skipped` برگردانده می‌شود؛ `skipped` یعنی همان تصمیم قبلاً اعمال شده بود.

---

## 14. مدل‌های دادهٔ درگیر

| مدل | نقش در «امروز» |
|---|---|
| `PlanItem` | واحد برنامه‌ریزی روز؛ `date`, `start_time`, `end_time`, `day_zone_id`, `decision_status`, `is_bundle`, `expected_minutes`, `workout_day_id`, `members` |
| `Task` | تسک؛ `due_date`, `due_time`, `status`, `estimated_hours`, `failed_at` |
| `TimeEntry` | زمان واقعی؛ `status` (running/paused/stopped), `elapsedSeconds()`, `plan_item_id`, `block_override` |
| `DayLog` | فعالیت/ژورنال؛ `kind`, `duration_seconds`, `amount`, `goal_class` |
| `DayZone` / `DayZoneOverride` | زون‌های روز و بازنویسی یک تاریخ |
| `Routine` + `RoutineCompletion` / `RoutineLog` | روتین، تکمیل و مقدار |
| `WorkoutSession` / `WorkoutDay` | ورزش |
| `Goal`, `GoalWeekTarget`, `GoalDayTarget` | کارت هدف و روز استراحت |
| `WeeklyPlan` | شروع هفته |
| `PlanMove` | لاگ جابه‌جایی (برای `moves_count`) |

---

## 15. کارایی و ریسک‌های شناخته‌شده

اعداد واقعی اندازه‌گیری‌شده روی همین پروژه (کاربر با ۸۴۹ تسک باز):

| سنجه | مقدار |
|---|---|
| اندازهٔ HTML صفحه | ~۹۸۵ KB |
| اسکریپت inline صفحه | ~۳۷۹ KB |
| استایل inline صفحه | ~۲۷۷ KB |
| درخواست اول (کش سرد) | ~۳ ثانیه |
| درخواست گرم | ~۰٫۵ ثانیه |
| فرگمنت تایم‌لاین | ~۰٫۳۵ ثانیه |

نتیجه‌ها:

- بدنهٔ «امروز» با fetch جدا می‌آید، اما **پوستهٔ صفحهٔ پلنر** هنوز سنگین است. بیشتر حجم از CSS/JS inline خود `index.blade.php` می‌آید، نه از پاتریال‌های امروز.
- `DayTimelineService` تعداد کوئری ثابت دارد و N+1 ندارد؛ گلوگاه اصلی رندر و حجم HTML است.
- `$pendingApp` در این فیلتر خاموش شده؛ این بزرگ‌ترین برد ممکن بود.
- رفرش کامل بدنه بعد از هر اکشن انجام می‌شود؛ اگر تعداد ردیف‌ها زیاد شود، می‌تواند کند شود.

پیشنهادهای کارایی (خارج از دامنهٔ این سند، برای قدم بعد):

1. انتقال CSS/JS inline صفحهٔ پلنر به فایل‌های کش‌شونده.
2. رفرش جزئی: بعد از اکشن فقط همان زون یا همان ردیف را عوض کن، نه کل بدنه.
3. `ETag`/نسخه‌بندی برای فرگمنت با `no-store` فعلی ممکن نیست؛ می‌شود هش محتوا داد.
4. حذف `now_next` از پاسخ فرگمنت (کلاینت آن را جدا می‌گیرد) اگر مصرف‌کنندهٔ دیگری ندارد.

---

## 16. شکاف‌ها و باگ‌های محتمل

این‌ها از خواندن کد پیدا شده‌اند، نه از اجرای مرورگر. برای هرکدام باید رفتار واقعی دیده شود.

1. **بج «الان» فقط بعد از refresh جابه‌جا می‌شود.** `paintNow()` در `setInterval` نیست. اگر صفحه باز بماند و ساعت از مرز زون بگذرد، `is-now` روی زون قبلی می‌ماند. راه حل: افزودن `paintNow()` به تایمر ۶۰ ثانیه (با پاک کردن `is-now` و بج قبلی).
2. **`_daypath` با رفرش کامل به‌روز می‌شود، نه با nownext.** آمار و ریل تا اکشن بعدی ثابت می‌مانند؛ فقط عقربه و ساعت زنده‌اند. اگر روتین یا تسک از جای دیگری عوض شود، ممکن است قدیمی بماند.
3. **درصد کارت هدف.** نوار `todayMinutes / levels.target` است. اگر `target` هدف هفتگی باشد، درصد همیشه کوچک می‌ماند. باید تأیید شود که مخرج هدف روز است یا هفته.
4. **زون‌های بی‌ساعت** نه بج «الان» می‌گیرند نه گپ دارند، چون `data-start/end` ندارند.
5. **`end < start` در `paintNow` نادیده گرفته می‌شود** (زون‌های شبانه که از نیمه‌شب می‌گذرند پشتیبانی نمی‌شوند). `DayTimelineService::minutes()` هم بازهٔ عبور از نیمه‌شب را منفی می‌بیند.
6. **هشدار تداخل فقط داخل یک زون** بررسی می‌شود؛ تداخل بین دو زون دیده نمی‌شود.
7. **`is-now` در `paintNow` فقط اضافه می‌شود و پاک نمی‌شود**؛ روی رفرش کامل مهم نیست چون DOM نو است، اما اگر تابع به تایمر اضافه شود، باید پاک‌سازی هم اضافه شود.
8. **درگ روی ردیف‌های بدون `data-plt-item` و `data-plt-task`** فقط `refresh()` می‌کند (بازگشت بی‌صدا)؛ باید بازخورد بدهد.
9. **دسترس‌پذیری ریل روز:** `role="img"` روی کانتینری که داخلش `button` دارد؛ این ترکیب برای صفحه‌خوان گنگ است. بهتر است `role="group"` با `aria-label` باشد و قطعه‌ها `aria-label` بگیرند.
10. **`_actions` وقتی `$zones` خالی است** گزینهٔ «Add to zone» را نشان نمی‌دهد؛ در حالت عادی مشکلی نیست، اما در تست‌های سبک می‌تواند باعث تفاوت شود.
11. **`refresh()` قبل از fetch بدنه را خالی می‌کند** → پرش ارتفاع و از دست رفتن جای اسکرول. برای صفحه‌ای که کاربر روی آن کار می‌کند، بهتر است بدنهٔ قبلی تا آمدن داده بماند و فقط `aria-busy` بخورد.
12. **`nownext` هر ۶۰ ثانیه DOM را کامل عوض می‌کند**؛ اگر منوی `details` باز باشد بسته می‌شود و فوکوس از دست می‌رود.

---

## 17. نقشهٔ فایل‌ها

### سرور

| فایل | نقش |
|---|---|
| `app/Http/Controllers/PlannerController.php` | صفحهٔ پلنر، `today_view`، اکشن‌های تسک/روتین |
| `app/Http/Controllers/PlannerTodayController.php` | چهار endpoint امروز |
| `app/Services/Plan/PlanDayViewService.php` | دادهٔ مشترک روز/تایم‌لاین/هدف/مرور |
| `app/Services/Plan/TodayBoardService.php` | مدل خواندن امروز، dedupe، counts |
| `app/Services/Plan/TodayRow.php` | شیء ردیف و انواع `kind` |
| `app/Services/Plan/TodayRowFactory.php` | نگاشت، چیپ‌ها، توانایی‌ها |
| `app/Services/Plan/NowNextService.php` | الان/بعدی/زون جاری |
| `app/Services/Plan/TodayReviewService.php` | مرور روز و نوشتن دسته‌ای |
| `app/Services/DayTimelineService.php` | ساخت تایم‌لاین روز با کوئری ثابت |
| `app/Services/DayZoneService.php` | زون‌ها، پیش‌فرض‌ها، انتخاب زون |
| `app/Services/RoutinePlannerService.php` | روتین‌های روز و تکمیل‌ها |
| `app/Services/WorkoutBlockService.php` | بلوک ورزشی روز |
| `app/Services/Goals/*` | کارت هدف، متریک، سهم |

### View

`resources/views/planner/index.blade.php` → `_section` → `_body` → `_nownext`, `_daypath`, `_goal`, `_zone` → `_row` → `_actions`, `_forms`.
همراه: `_styles`, `_add-modal`, `_review`, `_review-row`, `_empty`, و مودال‌های مشترک `plans._add-sheet`, `plans.bundles._picker-modal`.

### کلاینت

`public/assets/js/planner-today.js` تنها اسکریپت این بخش است.

---

## 18. تست و بررسی

تست‌های مرتبط:

```bash
php artisan test --filter='Today|DayTimeline|PlanWeek|NowNext|Ramp'
php artisan test --filter='Today|DayItemMove|PlanWeek'
```

فایل‌ها:

- `tests/Feature/TodayBoardFragmentTest.php` — فرگمنت و شکل پاسخ
- `tests/Feature/TodayActionsTest.php` — اکشن‌های ردیف
- `tests/Feature/TodayReviewTest.php` — مرور روز، idempotency، صف پر
- `tests/Unit/TodayRowFactoryTest.php` — هویت و توانایی‌ها
- `tests/Feature/DayTimelineTest.php` — ساخت تایم‌لاین
- `tests/Feature/NowNextServiceTest.php`
- `tests/Feature/BundleBoxMembersTest.php`

بررسی دستی سریع:

```bash
php artisan view:cache
node --check public/assets/js/planner-today.js
```

> یادآوری: همهٔ این تست‌ها فقط قرارداد داده را می‌سنجند. ظاهر و رفتار مرورگر (ریل، اسکرول خودکار، درگ) در تست پوشش ندارد.

---

## 19. بریف آماده برای AI + چک‌لیست بهبود

متن زیر را همراه این سند به AI بده:

> این صفحهٔ «امروز» یک داشبورد اجرای روز در Laravel/Blade است. داده از `GET /planner/today/fragment` می‌آید و به‌صورت HTML آماده در `#plTodayBody` تزریق می‌شود. قرارداد DOM با `data-row-key`, `data-plt-item`, `data-plt-task`, `data-plt-action`, `data-today-zone-toggle`, `data-group-key`, `data-plt-goto-zone` و کلاس‌های `pl-today-*` ثابت است. لایهٔ داده در `TodayBoardService` و `DayTimelineService` است؛ JS در `planner-today.js` و استایل scope‌شده در `_styles.blade.php`.
>
> هدف: صفحهٔ «امروز» را از نظر وضوح، نظم بصری، دسترس‌پذیری و سرعت بهتر کن، **بدون تغییر فیلترهای Timeline و Tasks** و بدون شکستن قرارداد DOM یا endpointها.

### چک‌لیست بهبود (به ترتیب اثر)

**الف) درست‌بودن رفتار**

- [ ] `paintNow()` را به تایمر ۶۰ ثانیه اضافه کن و قبلش `is-now` و بج قبلی را پاک کن.
- [ ] `refresh()` را بدون پاک‌کردن بدنه انجام بده (نگه‌داشتن ارتفاع و اسکرول).
- [ ] رفرش `nownext` را به‌صورت patch کن، نه `replaceWith` کامل، تا منوی باز بسته نشود.
- [ ] `role` ریل روز را از `img` به `group` عوض کن و برای هر قطعه `aria-label` بگذار.
- [ ] مخرج درصد کارت هدف را تأیید کن (روز یا هفته).

**ب) وضوح و نظم بصری**

- [ ] سلسله‌مراتب سربرگ: عنوان روز و تاریخ، بعد «الان»، بعد ریل، بعد آمار.
- [ ] فاصلهٔ عمودی یکنواخت بین بلوک‌ها (یک متغیر `--gap`).
- [ ] در ریل، برچسب کوتاه نام زون روی قطعه‌های بزرگ‌تر از ۱۵٪.
- [ ] حالت خالی هر بلوک پیام روشن و یک دکمه داشته باشد، نه دو بلوک خالی پشت‌سرهم.
- [ ] در موبایل، آمار به دو ردیف و ریل با اسکرول افقی اختیاری.

**ج) سرعت**

- [ ] CSS/JS inline صفحهٔ پلنر را به فایل منتقل کن.
- [ ] بعد از اکشن، فقط زون تأثیرگرفته را دوباره رندر کن.
- [ ] `now_next` را از پاسخ فرگمنت حذف کن اگر جای دیگری استفاده نمی‌شود.

**د) نگه‌داشت‌پذیری**

- [ ] قرارداد `data-*` را در یک کامنت بالای `planner-today.js` فهرست کن.
- [ ] برای `paintNow`, `focusNowZone`, `paintDayPath` تست مرورگری اضافه کن.
- [ ] تصمیم ادغام صف «Overdue» و «Needs Attention» را نهایی یا تفکیک کن.
- [ ] مستند `docs/today-merged.md` را با وضعیت واقعی فاز ۷ هم‌تراز کن.

### چیزهایی که نباید بشکنی

- `data-*`های `_section`, `_zone`, `_row`.
- ساختار `.pl-today-group-toggle` → `.pl-today-group-chev` (بج «الان» قبل از آن درج می‌شود).
- `#plTodayNowNext` به‌عنوان ریشهٔ فرگمنت nownext.
- `#plTodayBody` به‌عنوان مقصد تزریق HTML.
- کلیدهای localStorage: `pltoday.zone.*`, `pltoday.closebar.*`.
- قاعدهٔ «یک ردیف برای هر چیز» و حذف اعضای باکس از لیست.
- scope بودن همهٔ CSS زیر `#plTodayHost`.
