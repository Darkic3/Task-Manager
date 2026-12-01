# Task-Manager — خلاصه کلی پروژه (بدون بخش AI)

> هدف این داک: فهم سریع کلیت پروژه برای ایجنت ویرایشگر. استک: Laravel 12 + PHP 8.3 + Blade + Vite + MySQL/SQLite + `morilog/jalali` (شمسی). همه روت‌ها پشت `auth` هستند به‌جز login/register. زبان: فارسی/انگلیسی (`locale/{locale}`).

## ۱. اصول سراسری (نشکن!)
- **مالکیت:** تقریباً هر رکورد `user_id` دارد. هر خواندن/نوشتن باید اسکوپ کاربر + `abort 403` باشد. `EnsureOwnedRouteModels` مدل‌های بایندشده را چک می‌کند.
- **Project با `slug` بایند می‌شود** (`getRouteKeyName=slug`). در `with('project...')` حتماً `slug` سلکت شود.
- **ضد N+1:** محاسبات (پیشرفت، streak، adherence) روی کالکشن ایگرلودشده، نه کوئری در حلقه. گروه‌بندی با group-by.
- **سافت‌دیلیت:** `Routine` و `WorkoutPlan` سافت‌دیلیت‌اند (تاریخچه می‌ماند).
- **امنیت ادمین:** `/admin/*` فقط با `RequireAdministrator`. حداقل یک ادمین باید بماند. کاربر ban/shadow-delete نمی‌تواند لاگین کند و سشنش قطع می‌شود.

## ۲. ماژول‌ها و فیچرها

### داشبورد `/`
ویجت روتین امروز (done/total)، تسک‌های اخیر + پروژه، نوت‌های اخیر، ریمایندرهای آینده، آمار تجمیعی، چارت `GET /dashboard/productivity-data?period=week|month|year`.

### پلنر روزانه `/planner?view=day|week&date=`
قلب عملیات روزانه: تسک‌های روز + overdue، تاگل سریع تسک/روتین/چک‌آیتم (JSON)، تقسیم روتین به امروز/هفته/ماه، حلقه عادت (adherence ۳۰روزه + streak + ۷ مربع آخر)، `occursOn()` برای recurrence، postpone/skip/fail/unfail تسک، لاگ مقدار روتین، ثبت تخلف (slip) + نوت روتین، quick-add، دکمه 🎓 اتمام جلسه مطالعه (`complete-study`: ثبت pages روی weight + تکمیل تسک + توقف تایمر).

### پروژه/تسک `/projects` ، `/tasks`
- **Project:** درخت نامحدود (`parent_id`, `childrenRecursive`)، `type/status/budget/start/end_date`، `daily_goal_value/unit` (tasks/pages/minutes)، تیم via `project_teams`، reorder/drag، `breadcrumb()`، `assertNoCycle`.
- **Task:** درخت نامحدود (`project_id?`, `parent_id?`)، `priority/due_date+due_time/time_period/status(to_do/in_progress/on_hold/in_review/completed)/weight/planned_pages/auto_weight/sort_order/estimated_hours/completed_at/failed_at`، چک‌لیست (`checklist_items`)، پیشرفت والد = میانگین وزنی فرزندان، وزن خودکار = دستی × (۱ + زمان واقعی/تخمینی)، bulk update/delete (سقف ۲۰۰)، ضدچرخه تا ۱۰۰ سطح.
- **قرارداد مطالعه:** `۱ weight = ۱ صفحه` (`Task::WEIGHT_UNIT_PAGES`). گزارش‌ها weight را صفحه حساب می‌کنند.

### روتین/عادت `/routines` + `/track`
- فیلدها: `title/frequency(daily/weekly/monthly/every_n_days)/days/month_days/every_n_days(2-60)/time_period یا start/end_time/is_active/sort_order/behavior(build/avoid)` + سافت‌دیلیت.
- **رهگیری:** `tracking_mode(none/value/sets)` + `value_kind(number/weight/time/reps/percent)+unit/label`، حرکات (`RoutineChecklistItem` با `target_sets/unit`)، مقادیر در `routine_logs` (یونیک routine/item/date/set).
- تکمیل روزانه (`routine_completions` یونیک routine+date)، استپ‌ها (`routine_checkitem_completions`)، تخلف (`routine_violations`) + نوت (`routine_notes`)، stats هر روتین (هیت‌مپ ۱۶ هفته، streak، adherence، توزیع ساعت، نمودار ۹۰روزه + PR)، `new-cycle` (کپی + cycle_no+۱ + آرشیو قبلی)، `/track` هاب رهگیری (آخرین مقدار، ▲▼، اسپارک‌لاین ۱۴روزه).

### برنامه‌ریزی هفتگی `/plans/*`
- `WeeklyPlan (week_start)` + `WeeklyExpectation` (تارگت دستی مستقل از تسک) + `PlanItem` (تخصیص روزانه دستی = source of truth: task_id/day_date/status/execution/timer) + `PlanMove` (لاگ جابه‌جایی) + `needs-attention/day` ویوها.

### تایم‌ترکر `/time/*` + ویجت شناور
ماشین‌حالت `running→paused⇄running→stopped` در `TimeEntry (project_id?/task_id?/started_at/ended_at/duration/paused_seconds/status/category/description)`، شروع جدید قبلی را stop می‌کند، گزارش تفکیک پروژه + نمودار روزانه. `StudySession` = انوتیت pages/duration روی تایم‌انتری متوقف‌شده.

### یادآور `/reminders`
`title/date/time/priority(۴سطح+urgent)/category/tags/recurrence(daily/weekly/monthly/yearly)/is_completed/snooze_until`، ساخت occurrence بعدی هنگام تکمیل، snooze دقیقه‌ای، تقویم fullCalendar، duplicate، اسکوپ active/completed/overdue/dueToday.

### نوت/نوت‌بوک `/notes` ، `/notebooks`
- **Note:** `title/content/category/tags(array)/kind(general/daily/event/person/topic/meeting/decision/reference/idea/log)/status/priority/is_favorite/is_pinned/is_archived/notebook_id/subject_id`، جستجو، duplicate، excerpt/wordCount، revision (`note_revisions`) + restore، لینک دوسویه (`note_links` به project/task/note)، اتچمنت (`note_attachments`)، اشتراک (`note_shares`)، quick-capture + mentions، export markdown، کالکشن موقت.
- **Notebook:** درخت (`parent_id`) + reorder. **NoteLabel/NoteSubject:** لیبل‌های curated + سابجکت.

### ژورنال `/journal`
`JournalEntry (date/mood/content)` + `JournalBook` (دفتر) + `JournalTag` + `JournalMood` (many-to-many)، لینک (`journal_entry_links`)، revision، insights/تقویم/export.

### لغت/لایتنر `/vocabulary`
`VocabDeck` → `VocabCard (front/back/lang/level/box/next_review)` → `VocabReview` (grade/undo) + `VocabRelation` (concept-map)، import CSV (preview/confirm/template)، صفحه review.

### بدنسازی `/workouts`
`Exercise` (کتابخانه حرکات) → `WorkoutPlan (title/week_number/cycle/goal/start_date/status)` → `WorkoutDay (weekday/title/type)` → `WorkoutExercise (sets/reps/weight)` + `WorkoutRule`؛ اجرا: `WorkoutSession (day/started/finished/bodyweight/duration/pause)` → `WorkoutExerciseLog` → `WorkoutSetLog (weight/reps/is_pr/side)`، new-cycle/activate/pause/resume/restart، reports + export + نمودار هر حرکت، import متنی (preview/confirm).

### قوانین (Law) `/laws`
`Law (title/description/status/active/paused/archived)` + `LawLink (به task/project/routine/note با exclusion)` + `LawEvent` (لاگ)، candidates، pause/resume/archive.

### گزارش یکپارچه `/reports`
`overview` (تسک/روتین/عادت اجتنابی/ورک‌اوت/تایم) با کش ۱۲۰ثانیه به‌کلید user+range. `StudyReportService`: صفحه/دقیقه فصل‌به‌فصل با کلید id+مسیر breadcrumb (ضد قاطی‌شدن هم‌نام‌ها).

### فایل/پروفایل/میل/ادمین/DayLog
- `File (name/path/type)` CRUD.
- پروفایل: ویرایش + آواتار + رمز. میل: فقط ویو اینباکس (استاب).
- ادمین `/admin/users`: جستجو، فیلتر نقش/وضعیت، ساخت/ویرایش، ارتقا/تنزل، ban/unban، سافت‌دیلیت.
- `DayLog (date/content)` در پلنر: ثبت/مرج/candidates.

## ۳. مدل‌ها و روابط (خلاصه)
| مدل | رابطه کلیدی |
|---|---|
| `User` | hasMany همه‌چیز (projects/tasks/routines/notes/reminders/files/timeEntries/vocab/workout/journal/laws) |
| `Project` | belongsTo user/parent, hasMany children/tasks, belongsToMany members via `project_teams`, hasMany timeEntries |
| `Task` | belongsTo user/project/parent, hasMany childrenRecursive/checklistItems/timeEntries |
| `ChecklistItem` | belongsTo task |
| `Routine` | hasMany completions/checklistItems(logs)/violations/notes, belongsTo parent (cycle) |
| `RoutineCompletion` | یونیک (routine_id+date)، belongsTo routine/user |
| `RoutineChecklistItem` + `RoutineCheckitemCompletion` | استپ + تیک روزانه (یونیک item+date) |
| `RoutineLog/Violation/Note` | belongsTo routine+user (+item برای log) |
| `Reminder` | belongsTo user |
| `Note` | belongsTo user/notebook/subject، hasMany revisions/attachments/links/shares |
| `Notebook` | درخت parent/children، hasMany notes |
| `JournalEntry` | belongsTo user/book، belongsToMany tags/moods، hasMany revisions/links |
| `VocabDeck` | hasMany cards/reviews |
| `VocabCard/Review/Relation` | card→deck، review→card/deck، relation→card |
| `WorkoutPlan→Day→Exercise→Session→ExerciseLog→SetLog` | زنجیره hasMany، همه اسکوپ user |
| `Law→LawLink/LawEvent` | link به target پلی‌مورفیک‌مانند (task/project/...) |
| `TimeEntry` | belongsTo user/project?/task? |
| `WeeklyPlan→WeeklyExpectation/PlanItem` | plan→items/expectations، item→task |
| `DayLog/File` | belongsTo user |

## ۴. نکات فنی برای ایجنت
- تغییر اسکیما = مایگریشن جدید. تست با `php artisan test` (MySQL `127.0.0.1:3306` دیتابیس `task_test`).
- موقع افزودن CRUD: مدل + کنترلر با اسکوپ `user_id` + Blade + روت `auth` + تست Feature.
- محاسبات را روی رلیشن ایگرلودشده انجام بده، نه کوئری جدید. `with('project:id,slug,...')` را فراموش نکن.
- تاریخ شمسی با `morilog/jalali`؛ ورودی تاریخ فارسی را با `FaDateParser` نرمال کن (جایی که لازم است).
