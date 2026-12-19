<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| WolfDOS web console
|--------------------------------------------------------------------------
| Included from routes/web.php. Everything is scoped to the console host so
| none of it is reachable from the main site.
|
| Add to routes/web.php:
|     require __DIR__.'/console.php';
*/

use App\Http\Controllers\ConsoleController;
use Illuminate\Support\Facades\Route;

// The web middleware group is already applied, because this file is
// required from routes/web.php. Do not add it again here.
Route::domain(config('console.domain'))
    ->group(function (): void {
        Route::get('/', [ConsoleController::class, 'index'])->name('console.index');

        Route::post('/api/v1/console/exec', [ConsoleController::class, 'exec'])
            ->middleware('throttle:console')
            ->name('console.exec');
    });
