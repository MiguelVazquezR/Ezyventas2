<?php

use App\Http\Controllers\SmartCheckout\ScaleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Bulk scale routes of the Point of Sale
|--------------------------------------------------------------------------
|
| Loaded from routes/web.php so the routes inherit the `web` middleware group.
| Everything lives under /pos: the scale is part of the Point of Sale and has
| no menu entry of its own.
|
| Gating, in this order:
|  1. the user must be able to use the Point of Sale (`pos.access`, the existing
|     POS permission — no new permissions were created on purpose: the scale is
|     available to every POS user),
|  2. business preference, checked inside the controller on every request:
|     `smartpos_settings.scale_enabled`.
|
| The exception is `/preferences`: it *is* the on/off switch of the business, so
| it is not gated by the preference and works both to enable and to disable.
|
*/

Route::middleware(['auth', 'can:pos.access'])->prefix('pos/smart-checkout')->as('pos.smart-checkout.')->group(function () {
    // On/off switches of the module. Must keep working while everything is off.
    Route::put('/preferences', [ScaleController::class, 'updatePreferences'])
        ->name('preferences.update');

    Route::get('/scale/settings', [ScaleController::class, 'settings'])
        ->name('scale.settings');

    Route::put('/scale/settings', [ScaleController::class, 'updateSettings'])
        ->name('scale.settings.update');

    Route::get('/scale/weighable-products', [ScaleController::class, 'weighableProducts'])
        ->name('scale.products');
});
