<?php

use App\Http\Controllers\Api\MeTasksController;
use App\Http\Middleware\ValidateEntraJwt;
use Illuminate\Support\Facades\Route;

/*
| SharePoint Option B — SPFx web part calls these endpoints with
| Authorization: Bearer <Entra access token>.
*/

Route::middleware([ValidateEntraJwt::class])->group(function () {
    Route::get('/me/tasks', MeTasksController::class)->name('api.me.tasks');
});
