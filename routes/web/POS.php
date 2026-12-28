<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PointOfSaleController;
use App\Http\Controllers\Pos\GiftCardController;

/*
|--------------------------------------------------------------------------
| Point of Sale (POS) Routes
|--------------------------------------------------------------------------
|
| Aquí se registran todas las rutas para el módulo de punto de venta.
| Este archivo es incluido por routes/web.php, por lo que todas las rutas
| aquí definidas ya cuentan con el middleware de autenticación.
|
*/

Route::middleware('auth')->prefix('pos')->as('pos.')->group(function () {
    Route::get('/', [PointOfSaleController::class, 'index'])->name('index');
    Route::post('/checkout', [PointOfSaleController::class, 'checkout'])->name('checkout');
    // para Apartado
    Route::post('/layaway', [PointOfSaleController::class, 'createLayaway'])->name('layaway');
    Route::get('/pos/customers/search', [PointOfSaleController::class, 'searchCustomers'])->name('customers.search');
    // Snapshot of one customer for the cart popover (balance, layaways, orders).
    Route::get('/customers/{customer}/summary', [PointOfSaleController::class, 'customerSummary'])->name('customers.summary');
    Route::get('/check-entity', [PointOfSaleController::class, 'checkEntity'])->name('check-entity');

    // Online store orders (modal from POS)
    Route::get('/online-orders', [PointOfSaleController::class, 'getOnlineOrders'])->name('online-orders');
    Route::put('/online-orders/{order}/status', [PointOfSaleController::class, 'updateOnlineOrderStatus'])->name('online-orders.update-status');

    // Counter orders (pedidos created in the POS that are still on their way)
    Route::get('/counter-orders', [PointOfSaleController::class, 'getCounterOrders'])->name('counter-orders');
    Route::put('/counter-orders/{transaction}/deliver', [PointOfSaleController::class, 'deliverCounterOrder'])->name('counter-orders.deliver');

    // Money still owed: apartados and credit sales, collected from the POS.
    Route::get('/layaway-orders', [PointOfSaleController::class, 'getLayawayOrders'])->name('layaway-orders');
    Route::get('/credit-orders', [PointOfSaleController::class, 'getCreditOrders'])->name('credit-orders');

    // Gift cards: sold as their own sale and redeemed as a discount in the cart.
    Route::post('/gift-cards', [GiftCardController::class, 'store'])->name('gift-cards.store');
    Route::post('/gift-cards/validate', [GiftCardController::class, 'validateCode'])->name('gift-cards.validate');
});
