<?php

use App\Http\Controllers\Auth\EntraOidcController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\School\MyTasksController;
use App\Http\Controllers\School\SchoolStatusController;
use App\Http\Controllers\School\SchoolTaskController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/login', fn () => redirect()->route('auth.entra.redirect'))->name('login');

Route::prefix('auth/entra')->name('auth.')->group(function () {
    Route::get('/redirect', [EntraOidcController::class, 'redirect'])->name('entra.redirect');
    Route::get('/callback', [EntraOidcController::class, 'callback'])->name('entra.callback');
});

Route::post('/logout', [EntraOidcController::class, 'logout'])
    ->middleware('auth')
    ->name('auth.logout');

Route::middleware('auth')->prefix('school')->name('school.')->group(function () {
    Route::get('/my-tasks', [MyTasksController::class, 'index'])->name('my-tasks');
    Route::post('/tasks/{taskInstance}/complete', [MyTasksController::class, 'complete'])
        ->name('tasks.complete');

    Route::get('/status', SchoolStatusController::class)->name('status');

    Route::get('/tasks/create', [SchoolTaskController::class, 'create'])->name('tasks.create');
    Route::post('/tasks', [SchoolTaskController::class, 'store'])->name('tasks.store');
});
