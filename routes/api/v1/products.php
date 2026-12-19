<?php

use App\Http\Controllers\Api\V1\Products\BaseCatalogController;
use App\Http\Controllers\Api\V1\Products\ProductController;
use App\Http\Controllers\Api\V1\Products\ProductInventoryCountController;
use App\Http\Controllers\Api\V1\Products\ProductLayawayStockController;
use App\Http\Controllers\Api\V1\Products\ProductStockController;
use App\Http\Controllers\Api\V1\Products\ProductTransferController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mobile API v1 — Products inventory
|--------------------------------------------------------------------------
|
| Management listing of the branch (not the POS catalog): search, stock
| pills, reserved filter, sorting, product detail and the write side of the
| module (CRUD, visibility, stock adjustments and inventory count). It also
| hosts the base catalog of global products and the import/export of products.
|
*/

// Static routes live before /products/{productId} so none is captured as an id.
Route::get('/products/base-catalog', [BaseCatalogController::class, 'index'])
    ->name('products.base-catalog.index');

Route::post('/products/base-catalog/import', [BaseCatalogController::class, 'import'])
    ->name('products.base-catalog.import');

Route::post('/products/base-catalog/unlink', [BaseCatalogController::class, 'unlink'])
    ->name('products.base-catalog.unlink');

Route::get('/products/export-info', [ProductTransferController::class, 'exportInfo'])
    ->name('products.export-info');

Route::get('/products/export', [ProductTransferController::class, 'export'])
    ->name('products.export');

Route::post('/products/import', [ProductTransferController::class, 'import'])
    ->name('products.import');

Route::get('/products/form-options', [ProductController::class, 'formOptions'])
    ->name('products.form-options');

Route::get('/products/inventory-count/search', [ProductInventoryCountController::class, 'search'])
    ->name('products.inventory-count.search');

Route::post('/products/inventory-count', [ProductInventoryCountController::class, 'store'])
    ->name('products.inventory-count.store');

Route::post('/products/batch-destroy', [ProductController::class, 'batchDestroy'])
    ->name('products.batch-destroy');

Route::post('/products/stock/batch', [ProductStockController::class, 'batchStore'])
    ->name('products.stock.batch');

Route::get('/products', [ProductController::class, 'index'])
    ->name('products.index');

Route::post('/products', [ProductController::class, 'store'])
    ->name('products.store');

Route::get('/products/{productId}', [ProductController::class, 'show'])
    ->whereNumber('productId')
    ->name('products.show');

Route::put('/products/{productId}', [ProductController::class, 'update'])
    ->whereNumber('productId')
    ->name('products.update');

Route::delete('/products/{productId}', [ProductController::class, 'destroy'])
    ->whereNumber('productId')
    ->name('products.destroy');

Route::put('/products/{productId}/toggle-pos', [ProductController::class, 'togglePos'])
    ->whereNumber('productId')
    ->name('products.toggle-pos');

Route::put('/products/{productId}/toggle-online', [ProductController::class, 'toggleOnline'])
    ->whereNumber('productId')
    ->name('products.toggle-online');

Route::put('/products/{productId}/toggle-featured', [ProductController::class, 'toggleFeatured'])
    ->whereNumber('productId')
    ->name('products.toggle-featured');

Route::post('/products/{productId}/stock', [ProductStockController::class, 'store'])
    ->whereNumber('productId')
    ->name('products.stock.store');

Route::put('/products/{productId}/layaway-stock', [ProductLayawayStockController::class, 'update'])
    ->whereNumber('productId')
    ->name('products.layaway-stock.update');
