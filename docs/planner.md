# مستندات صفحه برنامه روز من — `/planner`

> **نسخه:** 1.0 — ۷ دسامبر ۲۰۲۶  
> **مسیر:** `http://task-manager.test/planner`  
> **کنترلر:** `App\Http\Controllers\PlannerController` — متد `index()` → `dayView() / weekView() / monthView()`  
> **ویو:** `resources/views/planner/index.blade.php` (~۸۷۰۰ خط)  
> **دسترسی:** `auth` + `EnsureAccountIsActive` + `EnsureOwnedRouteModels` — تمام داده‌ها `where user_id = Auth::id()` فیلتر می‌شود

---

## ۱. خلاصه و جایگاه محصول

صفحه‌ی `Planner` مرکز فرمان روزانه‌ی کاربر است — تنها جایی که **تسک‌های روز، روتین‌ها، تایم‌لاین زمان‌بندی‌شده (PlanItem)، وضعیت روز و ابزارهای شروع/پایان روز** در یک نگاه جمع می‌شوند.

اهداف کلیدی:
- تصمیم در ۳ ثانیه: «الان چه کاری را انجام دهم؟» با کارت **Next Up (جلسه اول)**
- اجرای بدون اصطکاک: چک، لاگ مقدار/زمان، تعویق، شکست، ثبت مطالعه
- جلوگیری از گم‌شدن کار: نوار **Overdue** و یادآوری تسک‌های عقب‌افتاده
- اتصال به سیستم برنامه‌ریزی هفتگی (`plans/*`) و لاگ روزانه (`day-logs/*`)

این صفحه **read + mutate** است؛ هیچ کار سنگینی در لود اولیه انجام نمی‌دهد، تغییرات با `fetch(JSON)` و `tlx.js` همگام می‌شود.

---

## ۲. نمای کلی و انواع نمایش (View Modes)

| حالت | پارامتر | کنترلر | محتوا |
|------|---------|--------|-------|
| **روز** (پیش‌فرض) | `?view=day&date=YYYY-MM-DD` | `dayView()` | هدر + تولبار + آمار + نوار پیشرفت + کارت Next Up + تایم‌لاین Today plan + دو ستون تسک/روتین + Done |
| **هفته** | `?view=week` | `weekView()` | گرید ۷ ستونه شنبه تا جمعه، هر ستون: تسک‌ها به تفکیک `time_period` + روتین‌های همان روز + چیپ‌های PlanItem |
| **ماه** | `?view=month` | `monthView()` | تقویم گرید ۴–۶ ردیفه، هر سلول: `tasksOpen/tasksDone` + `routinesTotal/routinesDone` + ۲ عنوان + لینک به `?view=day` |

تغییر نمایش از طریق سه تب **روز / هفته / ماه** در تولبار انجام می‌شود. حالت فعال با کلاس `active` و سایه مشخص است.

---

## ۳. آناتومی لایه‌به‌لایه (از بالا به پایین)

### ۳.۱ TopNav سراسری (Layout `layouts/app`)
- راست: عنوان `برنامه روز من` + خورشید (دارک‌مود) + برچسب `اصلی`
- وسط-چپ: `افزودن سریع +` (quick capture سراسری)، سوئیچ زبان `فارسی ▼`، چیپ تاریخ شمسی `یکشنبه ۱۵ آذر ۲۳:۵۴` با آیکون تقویم و نقطه سبز آنلاین
- رفتار: `position: sticky`, `backdrop-filter: blur(14px)`

### ۳.۲ هدر گرادینت بنفش (`.pl-header`)
```html
برنامه روز من
یکشنبه، ۱۵ آذر ۱۴۰۵ - امروز
```
- گرادینت `135deg #6366f1 → #4338ca`، دو دایره‌ی نیمه‌شفاف تزئینی، `border-radius:16px`, `box-shadow`
- در `day` مقدار `My Day`، در `week` مقدار `My Week` و در `month` مقدار `My Month`

### ۳.۳ تولبار چسبان (`.pl-toolbar` — `sticky top:0, z-index:60`)
چیدمان `flex justify-between` — در موبایل به `static` تبدیل می‌شود.

| ناحیه | المان | توضیح |
|-------|-------|-------|
| راست | سگمنت `روز / هفته / ماه` + `آغاز روز ☀️` + `تمرکز ◎` + `پایان روز 🌙` | `آغاز روز` = Kickoff، `تمرکز` = Focus Workstation فول‌اسکرین، `پایان روز` = Shutdown |
| مرکز | `‹ امروز ›` + فلش‌های قبل/بعد | فلش‌ها در RTL برعکس می‌شوند (`bi-chevron-right/left`) |
| چپ | `+ افزودن` + `دستیار هوشمند لینا ✨` | `افزودن` → مودال ساخت تسک/روتین، `لینا` → `POST /planner/ai-optimize` |

### ۳.۴ نوار آمار (`.pl-stats`) — ۴ چیپ سفید
- `روتین‌ها ۷/۶` (آیکون `arrow-repeat`)
- `در انتظار ۰` (`list-check`)
- `تکمیل شده ۰` (`check-circle`)
- `قوانین ۱` (`shield-check` + `XP` اگر قانون فعال باشد — لینک به `laws.index`)
- حالت `overdue` قرمز (`fee2e2`) و آیکون `exclamation-triangle`

### ۳.۵ نوار پیشرفت روز (`.pl-daybar`)
- ترک `height:6px` خاکستری + پرش `fill` بنفش + `penalty` قرمز (در صورت جریمه)
- لیبل `۳۳٪` در سمت راست (یا چپ در RTL)

### ۳.۶ کارت قهرمان — Next Up (`.pl-hero .pl-next-card`)
مهم‌ترین کارت صفحه — تمام عرض، `border:2px #c4b5fd`, `box-shadow`, نوار عمودی ۵px بنفش در لبه.

ساختار داخلی (`planner/_next-up.blade.php`):
- **Top badge:** `⚡ مورد بعدی` (گرادینت بنفش) + `✓ 0/ total` اگر تسک چندمرحله‌ای است
- **Body:** آیکون مربع ۳۸px (`is-task` آبی / `is-routine` بنفش)، عنوان بولد ۱۶–۱۸px، متا:
  - برای تسک: `اولویت` (pill رنگی)، `پروژه`، `ساعت سررسید`، `تخمین`
  - برای روتین: `بازه زمانی` (pill رنگی + آیکون `period_icon`)
- **Prompt pill:** در صورت نیاز به لاگ مقدار (`value / sets / avoid`)
- **Actions:** `تمرکز ◎` + `شروع ▶` + `تکمیل ✓` (بنفش پررنگ)
- کلیک روی کارت → `handleNextUpCardClick` (باز کردن مودال جزئیات یا تکمیل مستقیم). دیتا در `data-*` روی کارت ذخیره می‌شود.

### ۳.۷ بلوک Today plan / تایم‌لاین (`.tlx-host` `#tlxHost`)
> این بخش یک **فرگمنت جداگانه** است که با `fetch` از `GET /plans/day/{date}/fragment` لود می‌شود (`public/assets/css/tlx.css` + `tlx.js`). استایل‌هایش در `resources/views/plans/day/_inline_styles.blade.php` به صورت scope شده با `#tlxHost` تزریق می‌شود تا با استایل‌های خود planner تداخل نکند.

**هدر داخلی:** `برنامه امروز — تایم‌لاین` + دکمه‌ی `−` جمع‌کردن ( `#tlxToggle` )

**محتوای فرگمنت (`plans/day/_fragment.blade.php`):**

1. **Now & Next** (`plans/day/_nownext.blade.php`) — کارت سبز `فعالیت جاری / بعدی` با badge، تایمر و اکشن `شروع / تکمیل`
2. **Summary:** `برنامه‌ریزی‌شده ۵:۰۴ · انجام شد ۱:۰۳ · خارج از برنامه ۰:۰۰`
3. **Goal Card** (`plans/_goal_card.blade.php` + `goals/_today.blade.php`) — هدف روزانه (صفحه/دقیقه/بلوک) + میانگین هفته
4. **Zones:** هر بازه (`plans/day/_zone.blade.php`) — هدر با نام، ساعت، ظرفیت، نوار درصد + بادی شامل:
   - کارت‌ها (`plans/day/_card.blade.php`) — عنوان، زمان، وضعیت (انجام‌شده/خارج برنامه)، اکشن `+ ثبت کن` / `+ افزودن`
   - گپ‌ها (`gap` chips) — `free 06:00–06:00` + دکمه `+ ثبت کن`
   - دکمه `+ افزودن` که شیت `ثبت کار انجام‌شده / برنامه‌ریزی` را باز می‌کند
   - خالی: `هنوز چیزی اینجا نیست — با + یک قدم کوچک برنامه‌ریزی کنید.`
5. **Unzoned** — آیتم‌های بدون بازه
6. **یادداشت تایم‌لاین:** `روتین‌های زمان‌دار اینجا فقط نمایش داده می‌شوند. در بخش روتین‌ها انجامش بده`

**رفتار Dedupe (P2):** تسک‌هایی که قبلاً در `PlanItem` زمان‌بندی شده‌اند (`task_id` در `plan_items`) پس از لود موفق فرگمنت از لیست تسک‌های روز مخفی می‌شوند تا تکرار نباشد. شمارش در `GET /planner/day-counts?date=&dedupe=1` به‌روزرسانی می‌شود.

### ۳.۸ گرید اصلی — دو ستون (Desktop ≥1200px)

#### ستون راست — تسک‌های امروز (`.pl-section-primary`)
- هدر: `تسک‌های امروز / Tasks` + زیرعنوان `انجام کار` + دو آیکون `+` (ساخت جدید / افزودن موجود) + کانتر
- بادی (`#plPendingBody`):
  - گروه‌بندی بر اساس `time_period` (`config/routines.periods` + `anytime`) — هر گروه هدر `PERIOD` uppercase
  - خالی: مولفه‌ی `pl-qadd` — دکمه‌ی dashed با آیکون ۴۰px گرادینت:
    ```
    افزودن تسک به روز
    از بین تسک‌های بدون تاریخ انتخاب کن — چیزی ساخته نمی‌شود
    ```
    با باز شدن: پنل جستجو + لیست ۵۰ تسک قابل افزودن (`GET /planner/backlog?q=&project_id=`)
  - هر ردیف تسک (`.pl-task` — `planner/_task-row.blade.php`):
    - گرید `check | body | actions`
    - چک‌باکس مربع ۲۰px، عنوان `clamp(12.5px, 2.6vw, 13.5px)`، متا: `اولویت` (pill)، `پروژه`، `سررسید`
    - اکشن‌های hover: `انتقال` `بازکردن` `خطر (حذف)` + وضعیت‌های `is-done` (خط‌خورده سبز)، `is-failed` (قرمز با `fail_note`)، `is-skipped`
    - درگ‌ان‌دراپ بین بازه‌ها: `draggable="true"`, کلاس `dragging`, `drop-before/after`
    - قابلیت ویرایش عنوان با دوبار کلیک → `POST /planner/tasks/{task}/title`

#### ستون چپ — روتین‌های امروز (`.pl-section-habit`)
- هدر: `روتین‌های امروز` + `عادت‌ها و تکرارها` + کانتر `۶`
- خالی: `هیچ روتینی برای امروز زمان‌بندی نشده.`
- هر روتین (`planner/_routine-row.blade.php`):
  - چک حلقه‌ای (habit ring) یا چک‌باکس ساده، عنوان، چیپ بازه زمانی، استرِیک `🔥۲۸`
  - کلیک → مودال جزئیات (`pl-modal`) با تب‌های `Steps / Sets / Log / Avoid`
  - دکمه‌های `✗ انجام ندادم` (skip) و `↔ فردا` (postpone)
  - حالت‌ها: `is-skipped` (حلقه قرمز)، `is-settled` (سبز `انجام شد`)

### ۳.۹ بنر برنامه هفتگی (Weekly plan for this day)
- در صورت `planDayCount > 0`: کارت سبز کم‌رنگ `برنامه هفتگی این روز` + کانتر + لینک `باز کردن اجرای روزانه → #tlxHost`

### ۳.۱۰ گرید پایینی (`.pl-lower-grid` — `1.55fr / 0.85fr`)

- **کارت دفتر روز** (Day Log) — در ویوی فعلی به صورت تایم‌لاین بالا ادغام شده؛ در صورت فعال بودن ماژول جداگانه، بخش `lg-section` با کامپوزر تک‌خطی، پیشنهادها و فیلترها نمایش داده می‌شود
- **ستون کناری (Side rail):**
  - کارت **تمرین ورزشی** (`pl-workout-mini`) — فقط اگر `workoutPlan.status = active`:
    - `امروز: Cobra Pose` یا `روز استراحت`، دکمه `شروع جلسه` / `ادامه`
  - استک سایر کارت‌ها (در صورت وجود: یادداشت‌های روز، قوانین)

### ۳.۱۱ آرشیو انجام‌شده (`<details class="pl-done">`)
- `summary`: `تکمیل شده ✓ ۰` + شورون
- `hidden` تا زمانی که `done.length > 0`، در صورت باز شدن لیست تسک‌های `status=completed` نمایش داده می‌شود

### ۳.۱۲ نوار شناور بستن روز (`.tlx-closebar` — `position: fixed`)
```
روز تقریباً تمام شده — ببندیمش؟   [ بستن روز ]  ✕
```
- گرادینت تیره `312e81 → 6d28d9`، `z-index:70`, `inset-inline-end: calc(274px + 24px)` در دسکتاپ
- نمایش شرطی: فقط در ساعات پایانی روز و در صورت وجود آیتم ناتمام/گپ. دکمه `✕` آن را `hidden` می‌کند.
- کلیک `بستن روز` → شیت `tlxClosePanel` و سپس `POST /plans/day/{date}/close`

### ۳.۱۳ لایه‌های شناور سراسری
- **FAB تایمر** (پایین چپ): دکمه‌ی دایره‌ای بنفش `◷` — باز کردن `Focus Workstation` یا `Floating Focus Bar`
- **Floating Focus Bar** (`planner/_floating-focus-bar.blade.php` — `#plFloatingFocusBar` `display:none` پیش‌فرض): نوار باریک با وضعیت لایو، ساعت دیجیتال `00:00:00`، `توقف / ازسرگیری / ۵ دقیقه استراحت / تمام‌صفحه / بستن`
- **فوتر:** `© 2026 TaskManager | Crafted with ♥ by Ahora`

---

## ۴. تعاملات و مودال‌ها

| تریگر | مقصد | مسیر |
|-------|------|------|
| `+ افزودن` (تولبار/هدر تسک) | مودال ساخت تسک/روتین | `planner/_task-row` + `POST /tasks` یا `POST /planner/quick-add/*` |
| `افزودن تسک به روز` | پنل `pl-qadd` + `GET /planner/backlog` → `POST /planner/tasks/{task}/schedule` | جستجو زنده، فیلتر پروژه |
| چک تسک | toggle | `POST /planner/tasks/{task}/toggle` (422 اگر زیروظیفه ناتمام دارد) |
| `تکمیل جلسه مطالعه` | مطالعه + تایمر | `POST /planner/tasks/{task}/complete-study` `{pages, duration_minutes, activity_type}` |
| دوبار کلیک عنوان | ویرایش inline | `POST /planner/tasks/{task}/title` |
| `انجام ندادم ✗` / `لغزش` | ثبت تخلف | `POST /planner/routines/{routine}/slip` یا `POST /planner/check-items/{item}/slip` |
| `یادداشت` روی روتین | ثبت یادداشت | `POST /planner/routines/{routine}/note` |
| `آغاز روز / پایان روز` | شیت Kickoff / Shutdown | `planner/_kickoff-modal.blade.php` / مودال shutdown |
| `تمرکز` | فول‌اسکرین Workstation | `planner/_focus-modal.blade.php` |
| `دستیار هوشمند لینا ✨` | بهینه‌سازی زمان‌بندی | `POST /planner/ai-optimize` → بازچینش Morning/Afternoon/Evening |
| `+ ثبت کن` در تایم‌لاین | لاگ اجرای واقعی | `POST /plans/items/{item}/execution` یا `POST /plans/day/daylog` |
| `بستن روز` | شیت بستن روز | `POST /plans/day/{date}/close` با انتخاب `فردا / بازه دیگر / بک‌لاگ / رد شدن` |

تمام مودال‌ها `position: fixed`, `backdrop: rgba(15,23,42,.42) + blur(6px)`, انیمیشن `plModalIn`, و در موبایل به `bottom-sheet` تبدیل می‌شوند.

---

## ۵. مدل داده و منطق سرور

**تسک (`Task`):**
- فیلتر روز: `whereDate(due_date, selected)` + `project` فعال
- الحاق `PlanItem` از طریق `mergePlanItems()` — تسک حامل `planItem` می‌شود (ساعت شروع/پایان/zone)
- مرتب‌سازی: `sortByPriority()` — `high → medium → low` سپس `due_date` در overdue

**روتین (`Routine`):**
- یک بار `fetchRoutines()` سپس `preloadRoutineCompletions / Logs / Violations / Notes` به صورت bulk (بدون N+1)
- `splitRoutines()` → `{today, week, month, done, total}`، سپس `decorateHabitMetricsBulk()` و `sortBy(sortKey)`

**PlanItem (منبع حقیقت برنامه‌ریزی):**
- `task_id`, `workout_day_id`, `is_bundle`, `decision_status` (`pending / cancelled / backlog`), `date`, `sort_order`
- تمام حرکت‌های تاریخ از طریق `TaskSchedulingService::schedule / reschedule / clear / move` انجام می‌شود (S1′)

**ظرفیت روز:**
```php
$capacityPercentage = min(round(totalEstimatedHours / 6.0 * 100), 150)
```

---

## ۶. API و روت‌های مرتبط

### روت اصلی
```
GET  /planner  → PlannerController@index
```

### تسک
```
POST /planner/tasks/{task}/toggle          → toggleTask
POST /planner/tasks/{task}/complete-study  → completeStudy
POST /planner/tasks/{task}/postpone        → postponeTask {tomorrow|today|clear|restore}
POST /planner/tasks/{task}/schedule        → scheduleTask {due_date, time_period?}
POST /planner/tasks/{task}/fail            → failTask {note?, reschedule_date?}
POST /planner/tasks/{task}/unfail          → unfailTask
POST /planner/tasks/{task}/title           → renameTask {title}
POST /planner/tasks/{task}/estimate        → updateEstimate {estimated_hours}
POST /planner/tasks/reorder                → reorderTasks
POST /planner/tasks/postpone-all           → postponeAllOverdue
GET  /planner/backlog?q=&project_id=&date= → backlog (50 ردیف)
GET  /planner/day-counts?date=&dedupe=     → dayCounts {pending, done, overdue, scheduled}
POST /planner/ai-optimize                  → aiOptimize (Lina)
GET  /planner/next-up                      → nextUp
```

### روتین
```
POST /planner/routines/{routine}/toggle     → toggleRoutine
POST /planner/routines/{routine}/skip       → skipRoutine
POST /planner/routines/{routine}/postpone   → postponeRoutine
POST /planner/routines/{routine}/log        → logRoutine
POST /planner/check-items/{item}/toggle     → toggleCheckItem
POST /planner/check-items/{item}/skip       → skipCheckItem
POST /planner/routines/{routine}/slip       → logViolation
POST /planner/check-items/{item}/slip       → logStepViolation
POST /planner/routines/{routine}/note       → logRoutineNote
GET  /planner/routines/{routine}/suggestions
GET  /planner/routines/{routine}/history
```

### تایم‌لاین و برنامه‌ریزی
```
GET  /plans/day/{date}/fragment            → PlanDayController@fragment (Today plan)
GET  /plans/day/{date}/nownext             → nownext
POST /plans/day/{date}/close               → close
GET  /plans/zones, POST /plans/zones/*     → مدیریت بازه‌ها
GET  /plans/day/{date?}, /plans/{weekStart?}
```

### DayLog & Time
```
GET  /planner/day-logs  POST /planner/day-logs  PATCH/DELETE /planner/day-logs/{id}
GET  /time/active  POST /time/start|pause|resume|stop
```

---

## ۷. وضعیت‌های تهی، خطا و لودینگ

| حالت | نمایش |
|------|-------|
| تسک خالی | `pl-qadd` CTA + پیام `هیچ برنامه‌ای برای این روز تنظیم نشده! واقعا میخوای امروز هیچ کاری نکنی؟!` |
| روتین خالی | `هیچ روتینی برای امروز زمان‌بندی نشده.` |
| تایم‌لاین در حال لود | `در حال بارگذاری برنامه امروز…` (`.tlx-skel` dashed) |
| تایم‌لاین خالی | `هنوز چیزی برنامه‌ریزی نشده.` + `پایین+ته + میان‌ته ✓` |
| خطای فرگمنت | `خطا در بارگذاری` + دکمه `تلاش مجدد` |
| Overdue خالی | بخش کلاً رندر نمی‌شود (`@if($overdue->count())`) |
| هفته/ماه خالی | سلول‌های خاکستری با `۰` |

---

## ۸. واکنش‌گرایی (Responsive)

- **≥1200px:** دو گرید `pl-main-grid (1.12fr / 0.88fr)` و `pl-lower-grid (1.55fr / 0.85fr)` کنار هم
- **991px–1199px:** تولبار `static`، کارت Hero ستونی، گریدها به ستون واحد
- **640px:** `pl-period-body` فاصله بیشتر، مودال‌ها به `bottom-sheet`، تولبار wrap
- **480px:** تایپوگرافی کوچک‌تر (`12.4px`), اکشن‌ها به ردیف دوم با `border-top`, متن دکمه‌ها مخفی
- **کانتینر کوئری 460px:** کارت تسک به دو ردیف (`check+body` / `actions` فول‌عرض)

---

## ۹. دسترسی‌پذیری و i18n

- تمام دکمه‌ها `min-height: 44px` (tap target)
- `focus-visible: outline 2px solid #7c3aed`
- `dir="rtl"` — تمام `margin-inline-start/end`, `inset-inline-*` و فلش‌ها سازگار
- ترجمه‌ها از طریق `__('Key')` + `lang/fa.json` (۳۶ کلید اخیر اضافه شد: `Today plan → برنامه امروز`, `Close day → بستن روز`, …)
- `lang="fa"` و فونت Vazirmatn، `text-wrap: pretty`, `overflow-wrap: anywhere`

---

## ۱۰. نقشه فایل‌ها

```
app/Http/Controllers/PlannerController.php  # day/week/month + تمام اکشن‌های تسک/روتین
app/Http/Controllers/PlanDayController.php  # fragment / nownext / close
app/Services/Plan/TaskSchedulingService.php # تنها نقطه‌ی نوشتن تاریخ تسک‌ها
resources/views/planner/index.blade.php     # صفحه‌ی اصلی (۸۷۳۸ خط)
resources/views/planner/_task-row.blade.php
resources/views/planner/_routine-row.blade.php
resources/views/planner/_next-up.blade.php
resources/views/planner/_floating-focus-bar.blade.php
resources/views/planner/_kickoff-modal.blade.php
resources/views/planner/_focus-modal.blade.php
resources/views/plans/day/_fragment.blade.php        # فرگمنت Today plan
resources/views/plans/day/_inline_styles.blade.php    # استایل scope شده #tlxHost (جدید)
resources/views/plans/day/_zone.blade.php
resources/views/plans/day/_card.blade.php
resources/views/plans/_goal_card.blade.php
resources/views/goals/_today.blade.php
public/assets/css/tlx.css                   # استایل تایم‌لاین (light-only)
public/assets/js/tlx.js                     # لود فرگمنت + dedupe + sync
public/assets/js/planner-day-app.js         # Vue island + empty-state sync
lang/fa.json / lang/en.json
config/routines.php                         # periods (صبح/ظهر/عصر/شب)
tests/Feature/PlanDayFragmentTest.php
tests/Feature/PlannerTlxDedupeTest.php
```

---

## ۱۱. نکات پیاده‌سازی مهم

- **S1′ Union Read:** تسک‌ها + `PlanItem`‌های روز در یک کوئری الحاق می‌شوند اما `PlanItem` هرگز جایگزین تسک نمی‌شود — فقط به عنوان `planItem` الحاقی نمایش داده می‌شود.
- **P2 Dedupe:** سرور گرید قدیمی را دست‌نخورده نگه می‌دارد؛ کلاینت پس از `tlx:loaded` تسک‌های تکراری را مخفی و شمارش را از `day-counts` پچ می‌کند.
- **Vue Island:** `pendingApp` به صورت JSON به JS داده می‌شود تا لیست تسک‌ها بدون رفرش به‌روز شود؛ تمپلیت `plEmptyTpl` از پاک‌شدن پیام خالی جلوگیری می‌کند.
- **Performance:** تمام preloadهای روتین به صورت bulk، یک کوئری `PlanItem` برای کل هفته/ماه.

---

*این سند بر اساس سورس واقعی `PlannerController`, `routes/web.php`, `planner/index.blade.php`, `_fragment.blade.php` و اسکرین‌شات‌های زنده‌ی `/planner` در ۱۴۰۴/۰۹/۱۵ تهیه شده است.*
