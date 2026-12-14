<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Legacy inventory report redirects
|--------------------------------------------------------------------------
|
| Inventory reports now live inside the financial reports module
| (`financial-control.inventory`). These redirects keep old links working.
|
*/

Route::middleware('auth')->group(function () {
    Route::get('/productos/reportes', function (Request $request) {
        return redirect()->route('financial-control.inventory', $request->query(), 301);
    })->name('products.reports');

    Route::get('/productos/reportes/imprimir', function (Request $request) {
        return redirect()->route('financial-control.inventory.print', $request->query(), 301);
    })->name('products.reports.print');
});
