<?php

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
|     the same rule the scale of Smart Checkout follows).
|
| The dictation has no business preference: it is one more tool of the terminal
| and every POS user can use it at any time.
|
*/

Route::middleware(['auth', 'can:pos.access'])->prefix('pos/voice')->as('pos.voice.')->group(function () {
    Route::post('/resolve', VoiceResolveController::class)->name('resolve');
});
