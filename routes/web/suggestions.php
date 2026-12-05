<?php

use App\Http\Controllers\SuggestionController;
use Illuminate\Support\Facades\Route;

// Feedback sent by any authenticated user from the sidebar dialog.
Route::middleware('auth')->post('suggestions', [SuggestionController::class, 'store'])->name('suggestions.store');
