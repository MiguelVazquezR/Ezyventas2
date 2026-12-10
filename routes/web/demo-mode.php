<?php

use App\Http\Controllers\DemoModeController;
use Illuminate\Support\Facades\Route;

// Trial mode ("modo prueba"): the owner deactivates it from the topbar chip.
Route::middleware(['auth', 'verified'])->prefix('demo-mode')->name('demo-mode.')->group(function () {
    Route::delete('/', [DemoModeController::class, 'destroy'])->name('destroy');
});
