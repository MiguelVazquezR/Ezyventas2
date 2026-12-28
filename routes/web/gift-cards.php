<?php

use App\Http\Controllers\GiftCards\PublicGiftCardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Gift Card Routes
|--------------------------------------------------------------------------
|
| The gift card the end customer receives: a public link that opens without a
| session. The code of the card is the only key, so it is long and random, and
| the route is rate limited so nobody can guess it by brute force.
|
*/

Route::middleware(['web', 'throttle:60,1'])->prefix('gift-cards')->name('gift-cards.')->group(function () {
    Route::get('/{code}', [PublicGiftCardController::class, 'show'])->name('public.show');
});
