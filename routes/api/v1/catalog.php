<?php

use App\Http\Controllers\Api\V1\Catalog\BrandController;
use App\Http\Controllers\Api\V1\Catalog\CategoryController;
use App\Http\Controllers\Api\V1\Catalog\ProductController;
use App\Http\Controllers\Api\V1\Catalog\ProviderController;
use App\Http\Controllers\Api\V1\Catalog\ServiceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mobile API v1 — Catalog
|--------------------------------------------------------------------------
|
| Products of the POS (branch aware prices, promotions, variants and stock)
| plus the categories, brands and providers of the subscription used by the
| product management screens and the services used by service orders.
|
*/

Route::get('/catalog/products', [ProductController::class, 'index'])
    ->name('catalog.products.index');

Route::get('/catalog/products/{productId}', [ProductController::class, 'show'])
    ->whereNumber('productId')
    ->name('catalog.products.show');

Route::get('/catalog/categories', [CategoryController::class, 'index'])
    ->name('catalog.categories.index');

Route::post('/catalog/categories', [CategoryController::class, 'store'])
    ->name('catalog.categories.store');

Route::put('/catalog/categories/{categoryId}', [CategoryController::class, 'update'])
    ->whereNumber('categoryId')
    ->name('catalog.categories.update');

Route::delete('/catalog/categories/{categoryId}', [CategoryController::class, 'destroy'])
    ->whereNumber('categoryId')
    ->name('catalog.categories.destroy');

Route::get('/catalog/brands', [BrandController::class, 'index'])
    ->name('catalog.brands.index');

Route::post('/catalog/brands', [BrandController::class, 'store'])
    ->name('catalog.brands.store');

Route::put('/catalog/brands/{brandId}', [BrandController::class, 'update'])
    ->whereNumber('brandId')
    ->name('catalog.brands.update');

Route::delete('/catalog/brands/{brandId}', [BrandController::class, 'destroy'])
    ->whereNumber('brandId')
    ->name('catalog.brands.destroy');

Route::get('/catalog/providers', [ProviderController::class, 'index'])
    ->name('catalog.providers.index');

Route::post('/catalog/providers', [ProviderController::class, 'store'])
    ->name('catalog.providers.store');

Route::put('/catalog/providers/{providerId}', [ProviderController::class, 'update'])
    ->whereNumber('providerId')
    ->name('catalog.providers.update');

Route::delete('/catalog/providers/{providerId}', [ProviderController::class, 'destroy'])
    ->whereNumber('providerId')
    ->name('catalog.providers.destroy');

Route::get('/catalog/services', [ServiceController::class, 'index'])
    ->name('catalog.services.index');
