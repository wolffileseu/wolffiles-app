<?php

use App\Http\Controllers\Frontend\TestserverController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Testserver Routes
|--------------------------------------------------------------------------
| Public testing server system - users can spawn a configured ET server
| with a chosen map+mod for X minutes via the web UI.
|
| Feature-Toggle: testserver_settings.feature_enabled
*/

Route::prefix('testserver')->name('testserver.')->group(function () {
    // Übersicht
    Route::get('/', [TestserverController::class, 'index'])
        ->name('index');

    // Launch-Wizard (Map + Mod auswählen)
    Route::get('/launch', [TestserverController::class, 'launch'])
        ->name('launch');

    // Reservation (POST mit JSON-Response)
    Route::post('/reserve', [TestserverController::class, 'reserve'])
        ->name('reserve');

    // Connect-Page für eine konkrete Session
    Route::get('/s/{token}', [TestserverController::class, 'show'])
        ->name('show')
        ->where('token', '[a-f0-9-]{36}');

    // AJAX-Status-Polling
    Route::get('/s/{token}/status', [TestserverController::class, 'status'])
        ->name('status')
        ->where('token', '[a-f0-9-]{36}');

    // Session abbrechen (POST)
    Route::post('/s/{token}/cancel', [TestserverController::class, 'cancel'])
        ->name('cancel')
        ->where('token', '[a-f0-9-]{36}');
});

/*
| Basis-Pakete für den Egg-Installer (nicht öffentlich: nur mit TESTSERVER_ASSETS_KEY).
| RtCW-Spieldaten sind nicht frei, daher kein FastDL/öffentlicher Download.
*/
Route::get('/testserver-assets/rtcw/{file}', function (\Illuminate\Http\Request $request, string $file) {
    $key = (string) config('services.pterodactyl.assets_key');
    abort_if($key === '' || ! hash_equals($key, (string) $request->query('key')), 404);
    abort_unless(preg_match('/^mp_(bin|pak[0-5]|pakmaps[0-6])\.pk3$/', $file), 404);
    $path = storage_path('app/rtcw-paks/' . $file);
    abort_unless(is_file($path), 404);

    return response()->download($path, $file, ['Content-Type' => 'application/octet-stream']);
})->middleware('throttle:60,1')->name('testserver.assets.rtcw');

