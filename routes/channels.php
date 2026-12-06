<?php

use App\Models\CashRegisterSession;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all of the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

/**
 * NUEVO: Autoriza a un usuario a escuchar el canal de una sesión de caja.
 * Solo los usuarios que están actualmente en la sesión pueden escuchar.
 */
Broadcast::channel('cash-register-session.{session}', function ($user, CashRegisterSession $session) {
    // Comprueba si el ID del usuario existe en la tabla pivote de la sesión
    return $session->users()->where('user_id', $user->id)->exists();
});

/**
 * Pedidos de la tienda en línea del negocio.
 *
 * Cada terminal del punto de venta escucha este canal para anunciar, en tiempo
 * real, los pedidos que los clientes acaban de registrar desde la tienda. Solo
 * se autoriza a los usuarios de la misma suscripción dueña de esa tienda.
 */
Broadcast::channel('online-orders.{subscriptionId}', function ($user, $subscriptionId) {
    return (int) $user->branch?->subscription_id === (int) $subscriptionId;
});
