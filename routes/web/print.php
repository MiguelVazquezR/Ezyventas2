<?php

use App\Http\Controllers\PrintController;
use App\Http\Controllers\Printing\MonochromeImageController;
use App\Services\Printing\MonochromeImage;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::post('/print/preview', [PrintController::class, 'preview'])->name('print.preview');
    Route::post('/print/payload', [PrintController::class, 'generatePayload'])->name('print.payload');
    Route::post('/print/bluetooth-payload', [PrintController::class, 'bluetoothPayload'])->name('print.bluetooth-payload');
    Route::post('/print/ticket-html', [PrintController::class, 'ticketHtml'])->name('print.ticket-html');
    Route::post('/print/ticket-preview', [PrintController::class, 'ticketPreview'])->name('print.ticket-preview');
    Route::post('/print/whatsapp-ticket', [PrintController::class, 'whatsappTicket'])->name('print.whatsapp-ticket');
});

// The image of a template in black and white. It is not behind `auth` because a
// print client (the desktop plugin) has no session: it proves it may read the
// image with the signature of the link. The preview in the browser is logged in
// and asks for it directly.
Route::get('/print/images/monochrome', MonochromeImageController::class)->name(MonochromeImage::ROUTE);

