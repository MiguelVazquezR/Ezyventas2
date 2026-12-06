<?php

namespace App\Actions\Store;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\TransactionChannel;
use App\Enums\TransactionStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Product;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Creates a Transaction record linked to an online store Order
 * so the sale appears in sales history, reports, and analytics.
 */
class CreateStoreTransactionAction
{
    /**
     * Execute the action inside the same DB transaction as the Order creation.
     */
    public function execute(Order $order): Transaction
    {
        $branch = Branch::where('subscription_id', $order->subscription_id)
            ->first();

        if (! $branch) {
            throw new \RuntimeException('No branch found for subscription #' . $order->subscription_id);
        }

        $isMercadoPago = $order->payment_method === 'mercadopago';

        // Both channels start unpaid: Mercado Pago waits for the gateway to
        // confirm the charge and cash is collected by the cashier from the POS
        // (cash on delivery or at pickup). Until then the sale stays pending, so
        // the orders board can show the balance and collect it.
        $transactionStatus = TransactionStatus::PENDING;

        $transaction = Transaction::create([
            'branch_id'              => $branch->id,
            'folio'                  => Transaction::generateFolio($branch->id),
            'transactionable_id'     => $order->id,
            'transactionable_type'   => Order::class,
            'customer_id'            => null,
            'contact_info'           => [
                'name'  => $order->customer_name,
                'phone' => $order->customer_phone,
                'email' => $order->customer_email,
            ],
            'user_id'                => null,
            'cash_register_session_id' => null,
            'status'                 => $transactionStatus,
            'channel'                => TransactionChannel::ONLINE_STORE,
            'subtotal'               => $order->subtotal,
            'shipping_cost'          => $order->delivery_fee ?? 0,
            'total_discount'         => 0,
            'total_tax'              => 0,
            'currency'               => 'MXN',
            'shipping_address'       => $order->delivery_address,
            'notes'                  => "Pedido en línea #{$order->formatted_order_number}. " . ($order->customer_notes ?? ''),
            'status_changed_at'      => now(),
        ]);

        foreach ($order->items as $orderItem) {
            $transaction->items()->create([
                'itemable_id'    => $orderItem->product_id,
                'itemable_type'  => Product::class,
                'description'    => $orderItem->product_name,
                'quantity'       => $orderItem->quantity,
                'unit_price'     => $orderItem->unit_price,
                'discount_amount'=> 0,
                'line_total'     => $orderItem->subtotal,
            ]);

            // Deduct stock from the branch for this online store sale.
            // For MercadoPago orders, stock is deducted only when payment is confirmed.
            // For cash orders the stock leaves the branch right away: the customer
            // already committed to the order and pays when it is handed over.
            if (! $isMercadoPago) {
                $product = Product::find($orderItem->product_id);
                if ($product) {
                    $product->deductStock(
                        $branch->id,
                        $orderItem->quantity,
                        null,
                        "Venta por tienda en línea — pedido #{$order->formatted_order_number}"
                    );
                }
            }
        }

        // Payment record — only Mercado Pago writes one upfront. A cash order has
        // no payment yet: it is registered by the cashier when the money arrives,
        // which is what turns the sale into a completed one.
        if ($isMercadoPago) {
            $transaction->payments()->create([
                'amount'          => $order->total,
                'payment_method'  => PaymentMethod::CARD->value,
                'status'          => PaymentStatus::PROCESSING->value,
                'payment_date'    => now(),
                'notes'           => "Pago con Mercado Pago (pendiente) — pedido en línea #{$order->formatted_order_number}",
            ]);
        }

        $order->update(['transaction_id' => $transaction->id]);

        return $transaction;
    }
}
