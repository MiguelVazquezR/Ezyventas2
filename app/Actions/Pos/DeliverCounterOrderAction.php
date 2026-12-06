<?php

namespace App\Actions\Pos;

use App\Enums\TransactionStatus;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes a paid counter order: the order leaves the delivery flow, the stock it
 * was holding as a reservation leaves the branch for good and the sale is
 * settled as completed.
 */
class DeliverCounterOrderAction
{
    public function execute(Transaction $transaction, User $user): Transaction
    {
        if (! $transaction->isAwaitingDelivery()) {
            throw ValidationException::withMessages([
                'status' => 'Este pedido ya no está pendiente de entrega.',
            ]);
        }

        if (! $transaction->isFullyPaid()) {
            throw ValidationException::withMessages([
                'status' => 'Cobra el saldo pendiente antes de marcar el pedido como entregado.',
            ]);
        }

        DB::transaction(function () use ($transaction, $user) {
            $transaction->loadMissing('items.itemable');

            foreach ($transaction->items as $item) {
                if (! $itemable = $item->itemable) {
                    continue;
                }

                // The order held the stock as a reservation: delivering it takes
                // the goods out of the branch for good.
                $itemable->finalizeLayawayStock(
                    $transaction->branch_id,
                    $item->quantity,
                    $user,
                    "Pedido entregado #{$transaction->folio} — salida de inventario",
                    ['transaction_id' => $transaction->id],
                );
            }

            $transaction->update([
                'status' => TransactionStatus::COMPLETED,
                'delivery_status' => 'delivered',
                'status_changed_at' => now(),
            ]);
        });

        return $transaction->refresh();
    }
}
