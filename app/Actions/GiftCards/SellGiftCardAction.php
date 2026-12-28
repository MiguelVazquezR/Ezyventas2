<?php

namespace App\Actions\GiftCards;

use App\Enums\TransactionChannel;
use App\Enums\TransactionStatus;
use App\Models\GiftCard;
use App\Models\Transaction;
use App\Models\User;
use App\Services\GiftCards\GiftCardService;
use App\Services\TransactionPaymentService;
use Exception;
use Illuminate\Support\Facades\DB;

/**
 * Sells a gift card as its own sale: the customer pays the amount in cash and
 * the card is issued with that balance.
 *
 * The sale has its own folio (V-###), enters the open cash register session and
 * shows up in the sales history like any other sale. The card itself is a free
 * concept: it carries no itemable, so the stock of the branch is never touched.
 */
class SellGiftCardAction
{
    public function __construct(
        private readonly TransactionPaymentService $transactionPaymentService,
        private readonly GiftCardService $giftCardService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, array $data): GiftCard
    {
        return DB::transaction(function () use ($user, $data) {
            $amount = round((float) $data['amount'], 2);
            $sessionId = (int) $data['cash_register_session_id'];

            $transaction = Transaction::create([
                'cash_register_session_id' => $sessionId,
                'folio' => Transaction::generateFolio($user->branch_id),
                'branch_id' => $user->branch_id,
                'user_id' => $user->id,
                'status' => TransactionStatus::COMPLETED,
                'channel' => TransactionChannel::POS,
                'subtotal' => $amount,
                'total_discount' => 0,
                'total_tax' => 0,
                'currency' => 'MXN',
                'notes' => 'Venta de tarjeta de regalo',
                'status_changed_at' => now(),
            ]);

            $giftCard = $this->giftCardService->issue($user, $data, $transaction);

            $transaction->items()->create([
                'itemable_id' => null,
                'itemable_type' => null,
                'description' => "Tarjeta de regalo {$giftCard->folio}",
                'quantity' => 1,
                'unit_price' => $amount,
                'discount_amount' => 0,
                'line_total' => $amount,
            ]);

            // Same rule as any sale: cash may exceed the amount (the extra money
            // is the change) but the line that settles the sale is what is stored.
            $payment = $this->transactionPaymentService->paymentsWithinBalance(
                $data['payments'] ?? [],
                $amount,
            );

            if (empty($payment['payments'])) {
                throw new Exception('El pago no cubre el monto de la tarjeta de regalo.');
            }

            $this->transactionPaymentService->applyDirectPayments($transaction, $payment['payments'], $sessionId);

            if (!$transaction->fresh()->isFullyPaid()) {
                throw new Exception('El pago no cubre el monto de la tarjeta de regalo.');
            }

            return $giftCard;
        });
    }
}
