<?php

use App\Http\Controllers\PrintTemplateController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    // Ruta para la subida de imágenes
    Route::post('/print-templates/media', [PrintTemplateController::class, 'storeMedia'])->name('print-templates.media.store');
    // Ruta para quitar una imagen de la galería
    Route::delete('/print-templates/media/{media}', [PrintTemplateController::class, 'destroyMedia'])->name('print-templates.media.destroy');
    Route::patch('/print-templates/{printTemplate}/toggle-default', [PrintTemplateController::class, 'toggleDefault'])->name('print-templates.toggle-default');
    
    // Rutas del recurso para el CRUD de plantillas
    Route::resource('print-templates', PrintTemplateController::class);
});