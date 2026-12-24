<?php

use App\Http\Controllers\Admin\FeatureManagementController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\AiActionController;
use App\Http\Controllers\AiChatController;
use App\Http\Controllers\AiPlanController;
use App\Http\Controllers\AiProviderController;
use App\Http\Controllers\AiSettingsController;
use App\Http\Controllers\AiStudyBuildController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\ChecklistItemController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DayLogController;
use App\Http\Controllers\DayZoneController;
use App\Http\Controllers\ExerciseController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\JournalBookController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\JournalMoodController;
use App\Http\Controllers\JournalTagController;
use App\Http\Controllers\LawController;
use App\Http\Controllers\LawLinkController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MailController;
use App\Http\Controllers\NoteAiController;
use App\Http\Controllers\NotebookController;
use App\Http\Controllers\NoteCollectionController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\NoteExportController;
use App\Http\Controllers\NoteLabelController;
use App\Http\Controllers\NoteLinkController;
use App\Http\Controllers\NoteQuickCaptureController;

use App\Http\Controllers\PlannerController;
use App\Http\Controllers\PlannerTodayController;
use App\Http\Controllers\PlanDayController;
use App\Http\Controllers\PlanBundleController;
use App\Http\Controllers\PlanExecutionController;
use App\Http\Controllers\PlanExpectationController;
use App\Http\Controllers\PlanItemController;
use App\Http\Controllers\PlanWeekController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\RoutineController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TimeTrackingController;
use App\Http\Controllers\StudySessionController;
use App\Http\Controllers\TrackController;
use App\Http\Controllers\VocabCardController;
use App\Http\Controllers\VocabDeckController;
use App\Http\Controllers\VocabImportController;
use App\Http\Controllers\VocabReviewController;
use App\Http\Controllers\WorkoutDayController;
use App\Http\Controllers\WorkoutImportController;
use App\Http\Controllers\WorkoutPlanController;
use App\Http\Controllers\WorkoutReportController;
use App\Http\Controllers\WorkoutSessionController;
use App\Http\Middleware\BetaFeatureUnavailable;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureOwnedRouteModels;
use App\Http\Middleware\RequireAdministrator;
use Illuminate\Support\Facades\Route;

Route::get('locale/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->middleware('throttle:10,1');
    Route::get('register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('register', [RegisteredUserController::class, 'store'])->middleware('throttle:5,1')->name('register.store');
    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.update');
});

Route::post('logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');
// todo: Ahora_fix_me
Route::get('update-my-pass', [UserManagementController::class, 'updateMyPassword'])->name('update-my-pass');

Route::middleware(['auth', EnsureAccountIsActive::class, EnsureOwnedRouteModels::class, BetaFeatureUnavailable::class])->group(function () {

    // User routes
    Route::prefix('admin')->name('admin.')->middleware(RequireAdministrator::class)->group(function () {
        Route::get('features', [FeatureManagementController::class, 'index'])->name('features.index');
        Route::put('features/{feature}', [FeatureManagementController::class, 'update'])->name('features.update');

        // Administrator user management. The parameter is a plain id (not
        // an implicit User binding) because EnsureOwnedRouteModels scopes
        // every bound model to the current user.
        Route::get('users', [UserManagementController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserManagementController::class, 'create'])->name('users.create');
        Route::post('users', [UserManagementController::class, 'store'])->name('users.store');
        Route::get('users/{userId}/edit', [UserManagementController::class, 'edit'])->whereNumber('userId')->name('users.edit');
        Route::put('users/{userId}', [UserManagementController::class, 'update'])->whereNumber('userId')->name('users.update');
        Route::put('users/{userId}/role', [UserManagementController::class, 'toggleRole'])->whereNumber('userId')->name('users.role');
        Route::put('users/{userId}/status', [UserManagementController::class, 'toggleStatus'])->whereNumber('userId')->name('users.status');
        Route::delete('users/{userId}', [UserManagementController::class, 'destroy'])->whereNumber('userId')->name('users.destroy');
    });

    // Profile routes
    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::get('profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('profile/password', [ProfileController::class, 'showPasswordForm'])->name('profile.password');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::delete('profile/avatar', [ProfileController::class, 'deleteAvatar'])->name('profile.avatar.delete');

    Route::controller(MailController::class)->prefix('mail')->name('mail.')->group(function () {
        Route::get('/', 'index')->name('inbox');
    });
    Route::post('projects/reorder', [ProjectController::class, 'reorder'])->name('projects.reorder');
    Route::get('projects/{project}/structure', [ProjectController::class, 'structure'])->name('projects.structure');
    Route::get('projects/{project}/rows-html', [ProjectController::class, 'rowsHtml'])->name('projects.rows.html');
    Route::post('projects/{project}/nodes', [ProjectController::class, 'storeNode'])->name('projects.nodes.store');
    Route::patch('projects/{project}/move-nodes', [ProjectController::class, 'moveNodes'])->name('projects.nodes.move');
    Route::patch('projects/{node}/convert', [ProjectController::class, 'convertNode'])->name('projects.nodes.convert');
    Route::patch('projects/{node}/rename', [ProjectController::class, 'renameNode'])->name('projects.nodes.rename');
    Route::get('projects/{project}/bulk-tasks', [\App\Http\Controllers\ProjectBulkTaskController::class, 'create'])->name('projects.bulk-tasks.create');
    Route::post('projects/{project}/bulk-tasks/preview', [\App\Http\Controllers\ProjectBulkTaskController::class, 'preview'])->name('projects.bulk-tasks.preview');
    Route::post('projects/{project}/bulk-tasks', [\App\Http\Controllers\ProjectBulkTaskController::class, 'store'])->name('projects.bulk-tasks.store');
    Route::post('projects/{project}/rate/apply', [\App\Http\Controllers\ProjectRateController::class, 'apply'])->name('projects.rate.apply');
    Route::post('projects/{project}/rate/dismiss', [\App\Http\Controllers\ProjectRateController::class, 'dismiss'])->name('projects.rate.dismiss');
    Route::resource('projects', ProjectController::class);
    Route::get('projects/{project}/tasks', [TaskController::class, 'index'])->name('projects.tasks.index');
    Route::get('projects/{project}/tasks/views/{view}', [TaskController::class, 'viewFragment'])->name('projects.tasks.views');
    Route::post('projects/{project}/tasks', [TaskController::class, 'store'])->name('projects.tasks.store');

    Route::post('tasks/reorder', [TaskController::class, 'reorder'])->name('tasks.reorder');
    Route::patch('tasks/{task}/move', [TaskController::class, 'move'])->name('tasks.move');
    Route::post('tasks/quick-store', [TaskController::class, 'quickStore'])->name('tasks.quick-store');
    Route::post('tasks/bulk-update', [TaskController::class, 'bulkUpdate'])->name('tasks.bulk-update');
    Route::delete('tasks/bulk-destroy', [TaskController::class, 'bulkDestroy'])->name('tasks.bulk-destroy');
Route::post('tasks/bulk-set-due-date', [TaskController::class, 'bulkSetDueDate'])->name('tasks.bulk-set-due-date');
    Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::get('tasks/views/{view}', [TaskController::class, 'viewFragment'])->name('tasks.views');
Route::get('tasks/completed-tasks', [TaskController::class, 'completedTasks'])->name('tasks.completed');
    Route::get('tasks/create', [TaskController::class, 'create'])->name('tasks.create');
    Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::get('tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
    Route::get('tasks/{task}/edit', [TaskController::class, 'edit'])->name('tasks.edit');
    Route::put('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
    Route::post('tasks/{task}/update-status', [TaskController::class, 'updateStatus']);
    Route::post('tasks/{task}/add-to-day', [TaskController::class, 'addToDay'])->name('tasks.add-to-day');
    Route::post('tasks/{task}/notes', [TaskController::class, 'attachNote'])->name('tasks.notes.attach');
    Route::delete('tasks/{task}/notes/{link}', [TaskController::class, 'detachNote'])->name('tasks.notes.detach');
    Route::post('projects/{project}/notes', [ProjectController::class, 'attachNote'])->name('projects.notes.attach');
    Route::delete('projects/{project}/notes/{link}', [ProjectController::class, 'detachNote'])->name('projects.notes.detach');
    Route::post('routines/{routine}/notes', [RoutineController::class, 'attachNote'])->name('routines.notes.attach');
    Route::delete('routines/{routine}/notes/{link}', [RoutineController::class, 'detachNote'])->name('routines.notes.detach');

    Route::resource('routines', RoutineController::class)->except(['show']);
    Route::post('routines/reorder', [RoutineController::class, 'reorder'])->name('routines.reorder');
    Route::post('routines/steps/reorder', [RoutineController::class, 'reorderSteps'])->name('routines.steps.reorder');
    Route::resource('laws', LawController::class);
    Route::post('laws/{law}/pause', [LawController::class, 'pause'])->name('laws.pause');
    Route::post('laws/{law}/resume', [LawController::class, 'resume'])->name('laws.resume');
    Route::post('laws/{law}/archive', [LawController::class, 'archive'])->name('laws.archive');
    Route::post('laws/{law}/links', [LawLinkController::class, 'store'])->name('laws.links.store');
    Route::get('laws/{law}/candidates', [LawLinkController::class, 'candidates'])->name('laws.candidates');
    Route::patch('laws/{law}/links/{link}', [LawLinkController::class, 'update'])->name('laws.links.update');
    Route::delete('laws/{law}/links/{link}', [LawLinkController::class, 'destroy'])->name('laws.links.destroy');
    Route::post('laws/{law}/tasks/{task}/exclusion', [LawLinkController::class, 'toggleExclusion'])->name('laws.tasks.exclusion');
    // ── Vocabulary / Leitner box ──────────────────────────────────
    Route::prefix('vocabulary')->name('vocabulary.')->group(function () {
        Route::get('/', [VocabDeckController::class, 'index'])->name('index');
        Route::post('decks', [VocabDeckController::class, 'store'])->name('decks.store');
        Route::put('decks/{vocabDeck}', [VocabDeckController::class, 'update'])->name('decks.update');
        Route::delete('decks/{vocabDeck}', [VocabDeckController::class, 'destroy'])->name('decks.destroy');
        Route::get('cards', [VocabCardController::class, 'index'])->name('cards.index');
        Route::post('cards', [VocabCardController::class, 'store'])->name('cards.store');
  Route::post('cards/generate/preview', [VocabCardController::class, 'generatePreview'])->name('cards.generate.preview');
  Route::post('cards/generate/confirm', [VocabCardController::class, 'generateConfirm'])->name('cards.generate.confirm');
        Route::put('cards/{vocabCard}', [VocabCardController::class, 'update'])->name('cards.update');
        Route::delete('cards/{vocabCard}', [VocabCardController::class, 'destroy'])->name('cards.destroy');
        Route::get('cards/{vocabCard}/concept-map', [VocabCardController::class, 'conceptMap'])->name('cards.concept-map');
  Route::post('cards/{vocabCard}/relations', [VocabCardController::class, 'storeRelation'])->name('cards.relations.store');
  Route::delete('cards/{vocabCard}/relations/{vocabRelation}', [VocabCardController::class, 'destroyRelation'])->name('cards.relations.destroy');
  Route::post('cards/{vocabCard}/reset', [VocabCardController::class, 'reset'])->name('cards.reset');
        Route::get('review', [VocabReviewController::class, 'index'])->name('review.index');
        Route::post('cards/{vocabCard}/grade', [VocabReviewController::class, 'grade'])->name('cards.grade');
        Route::post('reviews/undo', [VocabReviewController::class, 'undo'])->name('reviews.undo');
        Route::get('imports/create', [VocabImportController::class, 'create'])->name('imports.create');
        Route::get('imports/template', [VocabImportController::class, 'template'])->name('imports.template');
        Route::post('imports/preview', [VocabImportController::class, 'preview'])->name('imports.preview');
        Route::post('imports/confirm', [VocabImportController::class, 'confirm'])->name('imports.confirm');
    });
    Route::prefix('workouts')->name('workouts.')->group(function () {
        Route::resource('exercises', ExerciseController::class)->except(['show']);
        Route::resource('plans', WorkoutPlanController::class)->except(['show'])->parameters(['plans' => 'workoutPlan']);
        // Support GET /workouts/plans/{id} by redirecting to edit UI.
        // Without this, only update/delete verbs exist and GET throws MethodNotAllowed.
        Route::get('plans/{workoutPlan}/overview', [WorkoutPlanController::class, 'show'])->name('plans.overview');
        Route::get('plans/{workoutPlan}', [WorkoutPlanController::class, 'edit'])->name('plans.show');
        // Some clients may accidentally submit POST to the update endpoint;
        // support it as an alias to PUT/PATCH to avoid MethodNotAllowed.
        Route::post('plans/{workoutPlan}', [WorkoutPlanController::class, 'update'])->name('plans.update.post');
        Route::post('plans/{workoutPlan}/new-cycle', [WorkoutPlanController::class, 'newCycle'])->name('plans.new-cycle');
        Route::post('plans/{workoutPlan}/activate', [WorkoutPlanController::class, 'activate'])->name('plans.activate');
        Route::get('days/{workoutDay}', [WorkoutDayController::class, 'show'])->name('days.show');
        Route::post('days/{workoutDay}/session', [WorkoutSessionController::class, 'start'])->name('sessions.start');
        Route::get('sessions/{workoutSession}', [WorkoutSessionController::class, 'show'])->name('sessions.show');
        Route::post('sessions/{workoutSession}/sets', [WorkoutSessionController::class, 'saveSet'])->name('sessions.sets.store');
        Route::post('sessions/{workoutSession}/bodyweight', [WorkoutSessionController::class, 'saveBodyweight'])->name('sessions.bodyweight.store');
        Route::post('sessions/{workoutSession}/exercise-note', [WorkoutSessionController::class, 'saveExerciseNote'])->name('sessions.exercise-note.store');
        Route::patch('sessions/{workoutSession}/finish', [WorkoutSessionController::class, 'finish'])->name('sessions.finish');
        Route::post('sessions/{workoutSession}/pause', [WorkoutSessionController::class, 'pause'])->name('sessions.pause');
        Route::post('sessions/{workoutSession}/resume', [WorkoutSessionController::class, 'resume'])->name('sessions.resume');
        Route::post('sessions/{workoutSession}/restart', [WorkoutSessionController::class, 'restart'])->name('sessions.restart');
        Route::delete('sessions/{workoutSession}', [WorkoutSessionController::class, 'destroy'])->name('sessions.destroy');
        Route::get('reports', [WorkoutReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [WorkoutReportController::class, 'export'])->name('reports.export');
        Route::get('reports/exercises/{exercise}', [WorkoutReportController::class, 'exercise'])->name('reports.exercise');
        Route::get('imports/create', [WorkoutImportController::class, 'create'])->name('imports.create');
        Route::post('imports', [WorkoutImportController::class, 'store'])->name('imports.store');
        Route::get('imports/{workoutImport}', [WorkoutImportController::class, 'show'])->name('imports.show');
        Route::post('imports/{workoutImport}/confirm', [WorkoutImportController::class, 'confirm'])->name('imports.confirm');
    });
    Route::post('routines/{routine}/new-cycle', [RoutineController::class, 'newCycle'])->name('routines.new-cycle');
    Route::post('routines/{routine}/toggle-active', [RoutineController::class, 'toggleActive'])->name('routines.toggle-active');
    Route::get('routines/{routine}/stats', [RoutineController::class, 'stats'])->name('routines.stats');
    Route::get('routines/showAll', [RoutineController::class, 'showAll'])->name('routines.showAll');
    Route::get('routines/daily', [RoutineController::class, 'showDaily'])->name('routines.showDaily');
    Route::get('routines/weekly', [RoutineController::class, 'showWeekly'])->name('routines.showWeekly');
    Route::get('routines/monthly', [RoutineController::class, 'showMonthly'])->name('routines.showMonthly');
    Route::get('/track', [TrackController::class, 'index'])->name('track.index');
    Route::resource('files', FileController::class);

    // ── Notes ───────────────────────────────────────────────────
    // Static segments MUST be registered before Route::resource('notes'),
    // otherwise notes/{note} swallows them.
    Route::post('notes/quick-capture', [NoteQuickCaptureController::class, 'store'])->name('notes.quick-capture');
    Route::get('notes/mentions', [NoteQuickCaptureController::class, 'mentions'])->name('notes.mentions');
    Route::post('notes/preview', [NoteController::class, 'preview'])->name('notes.preview')->middleware('throttle:120,1');
    Route::get('notes/timeline', [NoteController::class, 'index'])->defaults('view', 'timeline')->name('notes.timeline');
    Route::get('notes/export/markdown', [NoteExportController::class, 'markdown'])->name('notes.export.markdown');
    Route::get('notes/export/preview', [NoteExportController::class, 'preview'])->name('notes.export.preview');
    Route::post('notes/collections', [NoteCollectionController::class, 'store'])->name('notes.collections.store');
    Route::post('notes/send-to-ai', [NoteAiController::class, 'sendCollection'])->name('notes.ai.send');
    Route::get('notes/{note}/extract', [NoteAiController::class, 'extractPreview'])->name('notes.ai.extract');
    Route::post('notes/{note}/extract', [NoteAiController::class, 'extractApply'])->name('notes.ai.extract.apply');
    Route::post('note-subjects/{subject}/summarize', [NoteAiController::class, 'summarizeSubject'])->name('note-subjects.summarize');
    Route::get('notes/collections/{collection}/apply', [NoteCollectionController::class, 'apply'])->name('notes.collections.apply');
    Route::delete('notes/collections/{collection}', [NoteCollectionController::class, 'destroy'])->name('notes.collections.destroy');
    Route::get('notes/backlinks/{type}', [NoteLinkController::class, 'backlinks'])->name('notes.backlinks.index');
    Route::get('notes/{note}/revisions', [NoteController::class, 'revisions'])->name('notes.revisions.index');
    Route::post('notes/{note}/revisions/{revision}/restore', [NoteController::class, 'restoreRevision'])->name('notes.revisions.restore');
    Route::post('notes/{note}/toggle-pin', [NoteController::class, 'togglePin'])->name('notes.toggle-pin');
    Route::post('notes/{note}/toggle-archive', [NoteController::class, 'toggleArchive'])->name('notes.toggle-archive');
    Route::patch('notes/{note}/toggle-favorite', [NoteController::class, 'toggleFavorite'])->name('notes.toggle-favorite');
    Route::post('notes/{note}/duplicate', [NoteController::class, 'duplicate'])->name('notes.duplicate');
    Route::post('notes/{note}/links', [NoteLinkController::class, 'store'])->name('notes.links.store');
    Route::delete('notes/{note}/links/{link}', [NoteLinkController::class, 'destroy'])->name('notes.links.destroy');
    Route::resource('notes', NoteController::class);

    // ── Notebooks & curated labels ──────────────────────────────
    Route::get('notebooks', [NotebookController::class, 'index'])->name('notebooks.index');
    Route::post('notebooks/reorder', [NotebookController::class, 'reorder'])->name('notebooks.reorder');
    Route::resource('notebooks', NotebookController::class)->only(['store', 'update', 'destroy'])
        ->parameters(['notebooks' => 'notebook']);
    Route::resource('note-labels', NoteLabelController::class)->only(['store', 'update', 'destroy'])
        ->parameters(['note-labels' => 'noteLabel']);
    Route::post('note-labels/{noteLabel}/merge', [NoteLabelController::class, 'merge'])->name('note-labels.merge');
    Route::resource('reminders', ReminderController::class);
    Route::post('reminders/{reminder}/toggle-complete', [ReminderController::class, 'toggleComplete'])->name('reminders.toggle-complete');
    Route::post('reminders/{reminder}/snooze', [ReminderController::class, 'snooze'])->name('reminders.snooze');
    Route::post('reminders/{reminder}/duplicate', [ReminderController::class, 'duplicate'])->name('reminders.duplicate');
    Route::get('reminders-calendar', [ReminderController::class, 'calendar'])->name('reminders.calendar');
    Route::resource('checklist-items', ChecklistItemController::class);
    Route::get('checklist-items/{checklistItem}/update-status', [ChecklistItemController::class, 'updateStatus'])->name('checklist-items.update-status');

    // My Day / Planner
    Route::get('/planner', [PlannerController::class, 'index'])->name('planner.index');
    Route::get('/planner/today/fragment', [PlannerTodayController::class, 'fragment'])->name('planner.today.fragment');
    Route::get('/planner/today/row', [PlannerTodayController::class, 'row'])->name('planner.today.row');
    Route::get('/planner/today/nownext', [PlannerTodayController::class, 'nownext'])->name('planner.today.nownext');
    Route::get('/planner/today/review', [PlannerTodayController::class, 'review'])->name('planner.today.review');
    Route::post('/planner/today/review', [PlannerTodayController::class, 'reviewApply'])->name('planner.today.review.apply');
    Route::get('/planner/today-lab', [PlannerTodayController::class, 'lab'])->name('planner.today.lab');
    Route::post('/planner/tasks/{task}/toggle', [PlannerController::class, 'toggleTask'])->name('planner.tasks.toggle');
    Route::post('/planner/tasks/{task}/complete-study', [PlannerController::class, 'completeStudy'])->name('planner.tasks.complete-study');
    Route::post('/planner/routines/{routine}/toggle', [PlannerController::class, 'toggleRoutine'])->name('planner.routines.toggle');
    Route::post('/planner/routines/{routine}/skip', [PlannerController::class, 'skipRoutine'])->name('planner.routines.skip');

    Route::post('/planner/routines/{routine}/postpone', [PlannerController::class, 'postponeRoutine'])->name('planner.routines.postpone');
    Route::post('/planner/routines/{routine}/log', [PlannerController::class, 'logRoutine'])->name('planner.routines.log');
    Route::post('/planner/check-items/{item}/toggle', [PlannerController::class, 'toggleCheckItem'])->name('planner.check-items.toggle');
    Route::post('/planner/check-items/{item}/skip', [PlannerController::class, 'skipCheckItem'])->name('planner.check-items.skip');
    Route::post('/planner/routines/{routine}/slip', [PlannerController::class, 'logViolation'])->name('planner.routines.slip');
    Route::post('/planner/check-items/{item}/slip', [PlannerController::class, 'logStepViolation'])->name('planner.check-items.slip');
    Route::post('/planner/routines/{routine}/note', [PlannerController::class, 'logRoutineNote'])->name('planner.routines.note');
     Route::delete('/planner/violations/{violation}', [PlannerController::class, 'destroyViolation'])->name('planner.violations.destroy');
     Route::put('/planner/violations/{violation}', [PlannerController::class, 'updateViolation'])->name('planner.violations.update');
    Route::delete('/planner/notes/{note}', [PlannerController::class, 'destroyNote'])->name('planner.notes.destroy');
    Route::get('/planner/routines/{routine}/suggestions', [PlannerController::class, 'avoidSuggestions'])->name('planner.routines.suggestions');
    Route::get('/planner/routines/{routine}/history', [PlannerController::class, 'avoidHistory'])->name('planner.routines.history');
    Route::post('/planner/task-items/{item}/toggle', [PlannerController::class, 'toggleTaskCheckItem'])->name('planner.task-items.toggle');
    Route::post('/planner/quick-add/task', [PlannerController::class, 'quickAddTask'])->name('planner.quick-add.task');
    Route::post('/planner/quick-add/routine', [PlannerController::class, 'quickAddRoutine'])->name('planner.quick-add.routine');
    Route::post('/planner/tasks/{task}/postpone', [PlannerController::class, 'postponeTask'])->name('planner.tasks.postpone');
    Route::post('/planner/tasks/{task}/schedule', [PlannerController::class, 'scheduleTask'])->name('planner.tasks.schedule');
    Route::get('/planner/backlog', [PlannerController::class, 'backlog'])->name('planner.backlog');
    Route::get('/planner/day-counts', [PlannerController::class, 'dayCounts'])->name('planner.day-counts');
    Route::post('/planner/tasks/{task}/fail', [PlannerController::class, 'failTask'])->name('planner.tasks.fail');
    Route::post('/planner/tasks/{task}/unfail', [PlannerController::class, 'unfailTask'])->name('planner.tasks.unfail');
    Route::post('/planner/tasks/{task}/title', [PlannerController::class, 'renameTask'])->name('planner.tasks.title');
    Route::post('/planner/tasks/{task}/estimate', [PlannerController::class, 'updateEstimate'])->name('planner.tasks.estimate');
    Route::post('/planner/tasks/reorder', [PlannerController::class, 'reorderTasks'])->name('planner.tasks.reorder');
    Route::post('/planner/tasks/postpone-all', [PlannerController::class, 'postponeAllOverdue'])->name('planner.tasks.postpone-all');
    Route::post('/planner/ai-optimize', [PlannerController::class, 'aiOptimize'])->name('planner.ai-optimize');
    Route::get('/planner/next-up', [PlannerController::class, 'nextUp'])->name('planner.next-up');
    Route::get('/planner/day-logs', [DayLogController::class, 'index'])->name('day-logs.index');
    Route::post('/planner/day-logs', [DayLogController::class, 'store'])->name('day-logs.store');
    Route::get('/planner/day-logs/candidates', [DayLogController::class, 'candidates'])->name('day-logs.candidates');
    Route::post('/planner/day-logs/merge', [DayLogController::class, 'merge'])->name('day-logs.merge');
    Route::patch('/planner/day-logs/{dayLog}', [DayLogController::class, 'update'])->name('day-logs.update');
    Route::delete('/planner/day-logs/{dayLog}', [DayLogController::class, 'destroy'])->name('day-logs.destroy');

    // Journal (daily diary)
    Route::get('/journal', [JournalController::class, 'index'])->name('journal.index');
    Route::get('/journal/insights', [JournalController::class, 'insights'])->name('journal.insights');
    Route::get('/journal/export', [JournalController::class, 'export'])->name('journal.export');
    Route::get('/journal/create', [JournalController::class, 'create'])->name('journal.create');
    Route::post('/journal', [JournalController::class, 'store'])->name('journal.store');
    Route::get('/journal/calendar', [JournalController::class, 'calendar'])->name('journal.calendar');
    Route::get('/journal/{journalEntry}', [JournalController::class, 'show'])->name('journal.show');
    Route::get('/journal/{journalEntry}/edit', [JournalController::class, 'edit'])->name('journal.edit');
    Route::patch('/journal/{journalEntry}', [JournalController::class, 'update'])->name('journal.update');
    Route::delete('/journal/{journalEntry}', [JournalController::class, 'destroy'])->name('journal.destroy');
    Route::post('/journal/{journalEntry}/links', [JournalController::class, 'storeLink'])->name('journal.links.store');
    Route::delete('/journal/{journalEntry}/links/{link}', [JournalController::class, 'destroyLink'])->name('journal.links.destroy');
    Route::get('/journal/{journalEntry}/revisions', [JournalController::class, 'revisions'])->name('journal.revisions');
    Route::post('/journal/{journalEntry}/revisions/{revision}/restore', [JournalController::class, 'restoreRevision'])->name('journal.revisions.restore');

    Route::resource('journal-books', JournalBookController::class)->names('journal.books');
    Route::resource('journal-tags', JournalTagController::class)->names('journal.tags');
    Route::resource('journal-moods', JournalMoodController::class)->names('journal.moods');

    // Time tracking
    Route::get('/time/active', [TimeTrackingController::class, 'active'])->name('time.active');
    Route::post('/time/start', [TimeTrackingController::class, 'start'])->name('time.start');
    Route::get('/time/tasks', [TimeTrackingController::class, 'tasksForProject'])->name('time.tasks');
    Route::post('/time/entries/{entry}/pause', [TimeTrackingController::class, 'pause'])->name('time.pause');
    Route::post('/time/entries/{entry}/resume', [TimeTrackingController::class, 'resume'])->name('time.resume');
    Route::post('/time/entries/{entry}/stop', [TimeTrackingController::class, 'stop'])->name('time.stop');
    Route::patch('/time/entries/{entry}/block', [TimeTrackingController::class, 'block'])->name('time.entries.block');
Route::patch('/time/entries/{entry}/duration', [TimeTrackingController::class, 'updateDuration'])->name('time.entries.duration');
    Route::post('/time/entries/{entry}/outcome', [TimeTrackingController::class, 'outcome'])->name('time.outcome');
    Route::get('/time/reports', [TimeTrackingController::class, 'reports'])->name('time.reports');
    Route::post('/time/entries', [TimeTrackingController::class, 'store'])->name('time.entries.store');
    Route::delete('/time/entries/{entry}', [TimeTrackingController::class, 'destroy'])->name('time.entries.destroy');

    // Study sessions (foundation): stopped study entries with pages/duration.
    Route::post('/study-sessions', [StudySessionController::class, 'store'])->name('study-sessions.store');
    Route::patch('/time/entries/{entry}/study', [StudySessionController::class, 'annotate'])->name('time.entries.study');

    // AI endpoints remain registered for the administrator preview. The
    // account-aware module gate blocks them for regular users while locked.
    // AI Chat
    Route::get('/ai', [AiChatController::class, 'index'])->name('ai.index');
    Route::get('/ai/status', [AiChatController::class, 'status'])->name('ai.status');
    Route::get('/ai/version', [AiChatController::class, 'version'])->name('ai.version');
    Route::get('/ai/settings', [AiSettingsController::class, 'index'])->name('ai.settings');
    Route::put('/ai/settings', [AiSettingsController::class, 'update'])->name('ai.settings.update');
    Route::post('/ai/settings/switch', [AiSettingsController::class, 'quickSwitch'])->name('ai.settings.switch');
    // Custom (user-defined) AI providers
    Route::post('/ai/providers', [AiProviderController::class, 'store'])->name('ai.providers.store');
    Route::put('/ai/providers/{provider}', [AiProviderController::class, 'update'])->name('ai.providers.update');
    Route::delete('/ai/providers/{provider}', [AiProviderController::class, 'destroy'])->name('ai.providers.destroy');
    Route::post('/ai/providers/{provider}/test', [AiProviderController::class, 'test'])->name('ai.providers.test');
    Route::post('/ai/chat', [AiChatController::class, 'chat'])->middleware('throttle:15,1')->name('ai.chat');
    Route::post('/ai/stream', [AiChatController::class, 'stream'])->middleware('throttle:15,1')->name('ai.stream');
    Route::get('/ai/debug', [AiChatController::class, 'debug'])->name('ai.debug');
    // AI tool actions (confirm/reject with ownership + expiry checks)
    Route::post('/ai/actions/confirm-all', [AiActionController::class, 'confirmAll'])
        ->middleware('throttle:30,1')->name('ai.actions.confirm-all');
    Route::post('/ai/actions/reject-all', [AiActionController::class, 'rejectAll'])
        ->middleware('throttle:30,1')->name('ai.actions.reject-all');
    Route::post('/ai/actions/{action}/confirm', [AiActionController::class, 'confirm'])
        ->middleware('throttle:30,1')->name('ai.actions.confirm');
    Route::post('/ai/actions/{action}/reject', [AiActionController::class, 'reject'])
        ->middleware('throttle:30,1')->name('ai.actions.reject');
    // Answer a clarification (ask_user_choice) — the chosen option becomes a
    // NORMAL pending action with its own confirmation card.
    Route::post('/ai/actions/{action}/choice', [AiActionController::class, 'choice'])
        ->middleware('throttle:30,1')->name('ai.actions.choice');
    Route::post('/ai/actions/{action}/undo', [AiActionController::class, 'undo'])
        ->middleware('throttle:30,1')->name('ai.actions.undo');
    // AI structured plans (structure approval + phased execution)
    Route::post('/ai/plans/{plan}/confirm-structure', [AiPlanController::class, 'confirmStructure'])
        ->middleware('throttle:30,1')->name('ai.plans.confirm-structure');
    Route::post('/ai/plans/{plan}/confirm-phase', [AiPlanController::class, 'confirmPhase'])
        ->middleware('throttle:30,1')->name('ai.plans.confirm-phase');
    Route::post('/ai/plans/{plan}/cancel', [AiPlanController::class, 'cancel'])
        ->middleware('throttle:30,1')->name('ai.plans.cancel');
    Route::post('/ai/plans/{plan}/rollback', [AiPlanController::class, 'rollback'])
        ->middleware('throttle:30,1')->name('ai.plans.rollback');
    Route::post('/ai/plans/{plan}/revise-package', [AiPlanController::class, 'revisePackage'])
        ->middleware('throttle:30,1')->name('ai.plans.revise-package');
    Route::get('/ai/plans/{plan}/rollback-preview', [AiPlanController::class, 'rollbackPreview'])
        ->name('ai.plans.rollback-preview');
    Route::post('/ai/plans/{plan}/reissue', [AiPlanController::class, 'reissue'])
        ->middleware('throttle:30,1')->name('ai.plans.reissue');
    // AI Master Plan (versioned chain structure: show / approve / revise)
    Route::get('/ai/study-builds/{build}', [AiStudyBuildController::class, 'show'])
        ->name('ai.study-builds.show');
    Route::post('/ai/study-builds/{build}/approve-structure', [AiStudyBuildController::class, 'approve'])
        ->middleware('throttle:30,1')->name('ai.study-builds.approve');
    Route::post('/ai/study-builds/{build}/approve-packages', [AiStudyBuildController::class, 'approvePackages'])
        ->middleware('throttle:30,1')->name('ai.study-builds.approve-packages');
    Route::post('/ai/study-builds/{build}/revise-structure', [AiStudyBuildController::class, 'revise'])
        ->middleware('throttle:30,1')->name('ai.study-builds.revise');
    // AI Conversations (DB-backed)
    Route::get('/ai/conversations', [AiChatController::class, 'conversations'])->name('ai.conversations.index');
    Route::post('/ai/conversations', [AiChatController::class, 'createConversation'])->name('ai.conversations.create');
    Route::get('/ai/conversations/{conversation}', [AiChatController::class, 'getConversation'])->name('ai.conversations.show');
    Route::get('/ai/conversations/{conversation}/study-builds', [AiStudyBuildController::class, 'forConversation'])
        ->name('ai.conversations.study-builds');
    Route::patch('/ai/conversations/{conversation}/rename', [AiChatController::class, 'renameConversation'])->name('ai.conversations.rename');
    Route::delete('/ai/conversations/{conversation}', [AiChatController::class, 'deleteConversation'])->name('ai.conversations.delete');
    Route::post('/ai/conversations/{conversation}/clear', [AiChatController::class, 'clearConversation'])->name('ai.conversations.clear');
    // Unified reports (tasks · routines · avoid habits · workouts · time)
    Route::get('/reports', [ReportsController::class, 'overview'])->name('reports.overview');

    // Weekly planning — expectations (manual targets, independent of tasks)
    Route::get('/plans/expectations/{weekStart?}', [PlanExpectationController::class, 'index'])->name('plans.expectations.index');
    Route::post('/plans/weeks', [PlanExpectationController::class, 'storeWeek'])->name('plans.weeks.store');
    Route::post('/plans/expectations', [PlanExpectationController::class, 'store'])->name('plans.expectations.store');
    Route::put('/plans/expectations/{expectation}', [PlanExpectationController::class, 'update'])->name('plans.expectations.update');
    Route::delete('/plans/expectations/{expectation}', [PlanExpectationController::class, 'destroy'])->name('plans.expectations.destroy');

    // Weekly planning board — manual daily allocation (PlanItem is the source of truth)
    // NOTE: /plans/needs-attention and /plans/day/* must stay above
    // /plans/{weekStart?} — a single-segment wildcard would swallow them.
    // Day zones (A1) likewise stay above the wildcard.
    Route::get('/plans/zones', [DayZoneController::class, 'index'])->name('plans.zones.index');
    Route::post('/plans/zones', [DayZoneController::class, 'store'])->name('plans.zones.store');
    Route::post('/plans/zones/reorder', [DayZoneController::class, 'reorder'])->name('plans.zones.reorder');
    Route::put('/plans/zones/{zone}', [DayZoneController::class, 'update'])->name('plans.zones.update');
    Route::delete('/plans/zones/{zone}', [DayZoneController::class, 'destroy'])->name('plans.zones.destroy');
    Route::post('/plans/zones/{zone}/override', [DayZoneController::class, 'storeOverride'])->name('plans.zones.override.store');
    Route::delete('/plans/zones/{zone}/override', [DayZoneController::class, 'destroyOverride'])->name('plans.zones.override.destroy');
    Route::get('/plans/needs-attention', [PlanDayController::class, 'needsAttention'])->name('plans.needs.index');
    Route::get('/plans/day/{date}/fragment', [PlanDayController::class, 'fragment'])->name('plans.day.fragment');
    Route::get('/plans/day/{date}/nownext', [PlanDayController::class, 'nownext'])->name('plans.day.nownext');
    Route::post('/plans/day/{date}/close', [PlanDayController::class, 'close'])->name('plans.day.close');
    Route::post('/plans/day/{date}/merge-bundle', [PlanDayController::class, 'mergeBundle'])->name('plans.day.merge-bundle');
    Route::post('/plans/add', [PlanItemController::class, 'add'])->name('plans.add');
    Route::get('/plans/day/{date?}', [PlanDayController::class, 'day'])->name('plans.day.index');
    Route::post('/plans/needs-attention/{item}/backlog', [PlanDayController::class, 'backlog'])->name('plans.needs.backlog');
    Route::post('/plans/needs-attention/{item}/cancel', [PlanDayController::class, 'cancel'])->name('plans.needs.cancel');
    Route::post('/plans/items/{item}/execution', [PlanExecutionController::class, 'update'])->name('plans.items.execution');
    Route::post('/plans/items/{item}/timer', [PlanExecutionController::class, 'startTimer'])->name('plans.items.timer');
    Route::post('/plans/day/time', [PlanExecutionController::class, 'storeTime'])->name('plans.day.time');
    Route::post('/plans/day/daylog', [PlanExecutionController::class, 'storeDayLog'])->name('plans.day.daylog');
    // Browser for the allocation picker (roots → chapters → tasks).
    // MUST stay above /plans/{weekStart?} — the wildcard would swallow it
    // and return HTML (causes "Unexpected token '<'" JSON errors).
    Route::get('/plans/browse', [PlanItemController::class, 'browse'])->name('plans.browse');
    Route::get('/plans/pool', [PlanWeekController::class, 'pool'])->name('plans.pool');
    Route::get('/plans/{weekStart?}', [PlanWeekController::class, 'index'])->name('plans.week.index');
    Route::get('/plans-tasks/search', [PlanItemController::class, 'searchTasks'])->name('plans.tasks.search');
    Route::get('/plans-projects/search', [PlanItemController::class, 'searchProjects'])->name('plans.projects.search');
    Route::post('/plans/items/bulk', [PlanItemController::class, 'storeBulk'])->name('plans.items.bulk');
    Route::post('/plans/items', [PlanItemController::class, 'store'])->name('plans.items.store');
    Route::post('/plans/items/reorder', [PlanItemController::class, 'reorder'])->name('plans.items.reorder');
    Route::put('/plans/items/{item}', [PlanItemController::class, 'update'])->name('plans.items.update');
    Route::delete('/plans/items/{item}', [PlanItemController::class, 'destroy'])->name('plans.items.destroy');
    Route::post('/plans/items/{item}/move', [PlanItemController::class, 'move'])->name('plans.items.move');
    Route::post('/plans/items/{item}/carry', [PlanItemController::class, 'carry'])->name('plans.items.carry');
    Route::post('/plans/items/{item}/pull-forward', [PlanItemController::class, 'pullForward'])->name('plans.items.pull-forward');
    Route::post('/plans/items/{item}/cancel', [PlanDayController::class, 'cancel'])->name('plans.items.cancel');
    Route::post('/plans/bundles/preview', [PlanBundleController::class, 'preview'])->name('plans.bundles.preview');
    Route::post('/plans/bundles', [PlanBundleController::class, 'store'])->name('plans.bundles.store');
    Route::put('/plans/bundles/{item}', [PlanBundleController::class, 'update'])->name('plans.bundles.update');
    Route::patch('/plans/bundles/{item}/title', [PlanBundleController::class, 'updateTitle'])->name('plans.bundles.title');
    Route::post('/plans/bundles/{item}/members', [PlanBundleController::class, 'syncMembers'])->name('plans.bundles.members.sync');
    Route::get('/plans/bundles/{item}/candidates', [PlanBundleController::class, 'candidates'])->name('plans.bundles.candidates');
    Route::patch('/plans/bundles/{item}/members/{task}', [PlanBundleController::class, 'updateMember'])->name('plans.bundles.members.update');
    Route::post('/plans/bundles/{item}/finish', [PlanBundleController::class, 'finish'])->name('plans.bundles.finish');
    Route::post('/plans/bundles/{item}/revert', [PlanBundleController::class, 'revert'])->name('plans.bundles.revert');
    Route::get('/plans/bundles/{item}/finish-sheet', [PlanBundleController::class, 'finishSheet'])->name('plans.bundles.finish-sheet');
    Route::get('/plans/bundles/{item}', [PlanBundleController::class, 'show'])->name('plans.bundles.show');
    Route::patch('/plans/daylogs/{dayLog}/goal-class', [DayLogController::class, 'updateGoalClass'])->name('plans.daylogs.goal-class');
    Route::patch('/plans/daylogs/{dayLog}/meta', [DayLogController::class, 'updateMeta'])->name('plans.daylogs.meta');
    Route::get('/plans/items/{item}/history', [PlanItemController::class, 'history'])->name('plans.items.history');
    Route::get('/plans/tasks/{task}/estimate', [\App\Http\Controllers\TaskEstimateController::class, 'show'])->name('plans.tasks.estimate');
    Route::post('/plans/tasks/{task}/estimate-save', [\App\Http\Controllers\TaskEstimateController::class, 'save'])->name('plans.tasks.estimate.save');
    Route::get('/plans/tasks/{task}/split/preview', [\App\Http\Controllers\PlanTaskSplitController::class, 'preview'])->name('plans.tasks.split.preview');
    Route::get('/plans/tasks/{task}/split', [\App\Http\Controllers\PlanTaskSplitController::class, 'create'])->name('plans.tasks.split.create');
    Route::post('/plans/tasks/{task}/split', [\App\Http\Controllers\PlanTaskSplitController::class, 'store'])->name('plans.tasks.split.store');

    // Long-term goal (B1: base data + setup/edit only, no metrics).
    Route::get('/goals', [\App\Http\Controllers\GoalController::class, 'index'])->name('goals.index');
    Route::get('/goals/setup', [\App\Http\Controllers\GoalController::class, 'setup'])->name('goals.setup');
    Route::post('/goals', [\App\Http\Controllers\GoalController::class, 'store'])->name('goals.store');
    Route::get('/goals/edit', [\App\Http\Controllers\GoalController::class, 'edit'])->name('goals.edit');
    Route::put('/goals', [\App\Http\Controllers\GoalController::class, 'update'])->name('goals.update');
    Route::post('/goals/archive', [\App\Http\Controllers\GoalController::class, 'archive'])->name('goals.archive');
    // B3: weekly levels (upsert) + copy from previous week.
    Route::get('/goals/weeks/{weekStart}', [\App\Http\Controllers\GoalWeekTargetController::class, 'show'])->name('goals.weeks.show');
    Route::get('/goals/weeks/{weekStart}/suggest', [\App\Http\Controllers\GoalWeekTargetController::class, 'suggest'])->name('goals.weeks.suggest');
    Route::get('/goals/weeks/{weekStart}/card', [\App\Http\Controllers\GoalWeekTargetController::class, 'card'])->name('goals.weeks.card');
    Route::put('/goals/weeks/{weekStart}', [\App\Http\Controllers\GoalWeekTargetController::class, 'update'])->name('goals.weeks.update');
    Route::post('/goals/weeks/{weekStart}/copy', [\App\Http\Controllers\GoalWeekTargetController::class, 'copy'])->name('goals.weeks.copy');
    Route::post('/goals/weeks/{weekStart}/rest', [\App\Http\Controllers\GoalWeekTargetController::class, 'toggleRest'])->name('goals.weeks.rest.toggle');
    Route::post('/goals/day-targets', [\App\Http\Controllers\GoalDayTargetController::class, 'store'])->name('goals.day-targets.store');
    // B5: weekly review + routine links.
    Route::get('/goals/review/{weekStart?}', [\App\Http\Controllers\GoalReviewController::class, 'show'])->name('goals.review.show');
    Route::post('/goals/review/{weekStart}', [\App\Http\Controllers\GoalReviewController::class, 'store'])->name('goals.review.store');
    Route::post('/goals/routines', [\App\Http\Controllers\GoalRoutineLinkController::class, 'store'])->name('goals.routines.store');
    Route::delete('/goals/routines/{link}', [\App\Http\Controllers\GoalRoutineLinkController::class, 'destroy'])->name('goals.routines.destroy');

    // Dashboard routes
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/productivity-data', [DashboardController::class, 'getProductivityData'])->name('dashboard.productivity-data');
    Route::post('/morning-check-in/dismiss', [DashboardController::class, 'dismissMorningCheckin'])->name('morning-checkin.dismiss');
});
