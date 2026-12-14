<?php

use App\Http\Controllers\FinancialReportController;
use App\Http\Controllers\InventoryReportController;
use App\Http\Controllers\TopProductsReportController;
use Illuminate\Support\Facades\Route;

Route::get('/financial-control', [FinancialReportController::class, 'index'])
    ->middleware('auth')->name('financial-control.index');

Route::get('/financial-control/inventory', [InventoryReportController::class, 'index'])
    ->middleware('auth')->name('financial-control.inventory');

Route::get('/financial-control/inventory/print', [InventoryReportController::class, 'print'])
    ->middleware('auth')->name('financial-control.inventory.print');

Route::get('/financial-control/top-products', [TopProductsReportController::class, 'index'])
    ->middleware('auth')->name('financial-control.top-products');

Route::get('/financial-control/top-products/export', [TopProductsReportController::class, 'export'])
    ->middleware('auth')->name('financial-control.top-products.export');
