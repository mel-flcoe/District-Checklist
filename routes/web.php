<?php

use App\Http\Controllers\Admin\ArticleController as AdminArticleController;
use App\Http\Controllers\Admin\ArticleImageController;
use App\Http\Controllers\Admin\ArticleReadLogController;
use App\Http\Controllers\Admin\CsvImportController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmailLogController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SchoolController;
use App\Http\Controllers\Admin\SchoolReportController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\TaskDefinitionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserDailyNotificationController;
use App\Http\Controllers\Admin\UserRoleAssignmentController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\Auth\EntraOidcController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PublicBrandingLogoController;
use App\Http\Controllers\School\MyTasksController;
use App\Http\Controllers\School\SchoolStatusController;
use App\Http\Controllers\School\SchoolTaskController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Public disk files live under storage/app/public (below DocumentRoot).
// Serve branding logos here so /storage/branding/… works when storage:link is missing.
Route::get('/storage/{path}', PublicBrandingLogoController::class)
    ->where('path', '.*')
    ->name('branding.logo');

Route::get('/login', fn () => redirect()->route('auth.entra.redirect'))->name('login');

Route::prefix('auth/entra')->name('auth.')->group(function () {
    Route::get('/redirect', [EntraOidcController::class, 'redirect'])->name('entra.redirect');
    Route::get('/callback', [EntraOidcController::class, 'callback'])->name('entra.callback');
});

Route::post('/logout', [EntraOidcController::class, 'logout'])
    ->middleware('auth')
    ->name('auth.logout');

Route::middleware('auth')->group(function () {
    Route::get('/help', [HelpController::class, 'index'])->name('help.index');
    Route::get('/help/school-staff', [HelpController::class, 'schoolStaff'])->name('help.school-staff');
    Route::get('/help/school-managers', [HelpController::class, 'schoolManagers'])->name('help.school-managers');
    Route::get('/help/district', [HelpController::class, 'district'])->name('help.district');

    Route::get('/articles', [ArticleController::class, 'index'])->name('articles.index');
    Route::get('/articles/{article}', [ArticleController::class, 'show'])->name('articles.show');
    Route::post('/articles/{article}/unread', [ArticleController::class, 'markUnread'])->name('articles.unread');
});

Route::middleware('auth')->prefix('school')->name('school.')->group(function () {
    Route::get('/my-tasks', [MyTasksController::class, 'index'])->name('my-tasks');

    Route::get('/status', SchoolStatusController::class)->name('status');

    Route::get('/tasks/create', [SchoolTaskController::class, 'create'])->name('tasks.create');
    Route::post('/tasks', [SchoolTaskController::class, 'store'])->name('tasks.store');
    Route::get('/tasks/{taskInstance}', [MyTasksController::class, 'show'])->name('tasks.show');
    Route::post('/tasks/{taskInstance}/complete', [MyTasksController::class, 'complete'])
        ->name('tasks.complete');
    Route::post('/tasks/{taskInstance}/reopen', [MyTasksController::class, 'reopen'])
        ->name('tasks.reopen');
});

Route::middleware(['auth', 'district.admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::resource('schools', SchoolController::class);
    Route::get('/schools/{school}/print', SchoolReportController::class)->name('schools.print');

    Route::resource('tasks', TaskDefinitionController::class)
        ->except(['show'])
        ->parameters(['tasks' => 'task']);
    Route::post('/tasks/{task}/instances/clear', [TaskDefinitionController::class, 'clearInstances'])
        ->name('tasks.instances.clear');

    Route::resource('articles', AdminArticleController::class)
        ->except(['show'])
        ->parameters(['articles' => 'article']);
    Route::post('/articles/images', [ArticleImageController::class, 'store'])->name('articles.images.store');

    Route::resource('users', UserController::class);
    Route::resource('roles', RoleController::class)->except(['show']);
    Route::resource('assignments', UserRoleAssignmentController::class)
        ->except(['show'])
        ->parameters(['assignments' => 'assignment']);

    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/settings/digest-preview', [SettingsController::class, 'digestPreview'])->name('settings.digest-preview');

    Route::get('/branding', fn () => redirect()->route('admin.settings.edit'))->name('branding.edit');
    Route::put('/branding', [SettingsController::class, 'update'])->name('branding.update');
});

Route::middleware(['auth', 'district.elevated-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/users/{user}/notification', [UserDailyNotificationController::class, 'confirm'])->name('users.notification.confirm');
    Route::post('/users/{user}/notification', [UserDailyNotificationController::class, 'send'])->name('users.notification.send');
});

Route::middleware(['auth', 'district.admin.only'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/import', [CsvImportController::class, 'index'])->name('import.index');
    Route::post('/import', [CsvImportController::class, 'store'])->name('import.store');
    Route::get('/import/template/{kind}', [CsvImportController::class, 'template'])->name('import.template');
    Route::get('/import/export', [CsvImportController::class, 'export'])->name('import.export');
});

Route::middleware(['auth', 'district.elevated-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/email-log', [EmailLogController::class, 'index'])->name('email-log.index');
    Route::get('/email-log/export', [EmailLogController::class, 'export'])->name('email-log.export');
    Route::get('/article-reads', [ArticleReadLogController::class, 'index'])->name('article-reads.index');
    Route::get('/article-reads/export', [ArticleReadLogController::class, 'export'])->name('article-reads.export');
});
