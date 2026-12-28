<?php

use App\Http\Controllers\Pos\VoicePreferencesController;
use App\Http\Controllers\Pos\VoiceResolveController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Voice product entry of the Point of Sale
|--------------------------------------------------------------------------
|
| Loaded from routes/web.php so the routes inherit the `web` middleware group.
| Everything lives under /pos: the microphone is part of the Point of Sale and
| has no menu entry of its own.
|
| Gating, in this order:
|  1. the cashier must be able to use the Point of Sale (`pos.access`, the
|     existing POS permission — the dictation carries no permission of its own,
|     the same rule the scale of Smart Checkout follows),
|  2. business preference, checked inside the resolve controller on every
|     request: `smartpos_settings.voice_enabled`.
|
| The exception is `/preferences`: it *is* the on/off switch of the business, so
| it is not gated by the preference and works both to enable and to disable.
|
*/

Route::middleware(['auth', 'can:pos.access'])->prefix('pos/voice')->as('pos.voice.')->group(function () {
    // On/off switch of the module. Must keep working while the feature is off.
    Route::put('/preferences', [VoicePreferencesController::class, 'update'])
        ->name('preferences.update');

    Route::post('/resolve', VoiceResolveController::class)->name('resolve');
});
