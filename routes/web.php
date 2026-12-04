<?php

use App\Http\Controllers\Auth\EntraOidcController;
use App\Http\Controllers\HomeController;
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
