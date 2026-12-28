<?php

namespace App\Services;

use App\Enums\CustomerBalanceMovementType;
use App\Enums\PaymentMethod;
use App\Enums\TransactionChannel;
use App\Enums\TransactionStatus;
use App\Exceptions\GiftCards\GiftCardNotUsableException;
use App\Exceptions\Pos\PaymentExceedsPendingBalanceException;
use App\Services\GiftCards\GiftCardService;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity;

/**
 * Servicio para orquestar operaciones de pago complejas que
 * involucran transacciones, clientes y movimientos de saldo.
 */
class TransactionPaymentService
{
    public function __construct(
        protected PaymentService $paymentService,
        protected GiftCardService $giftCardService,
    ) {}

    public function handleNewSale(
        array $validatedData,
        User $user,
        ?Customer $customer,
        TransactionStatus $initialStatus,
        ?CustomerBalanceMovementType $debtType
    ): Transaction {
        return DB::transaction(function () use ($validatedData, $user, $customer, $initialStatus, $debtType) {
            $now = now();
            $paymentsFromRequest = $validatedData['payments'] ?? [];
            $sessionId = $validatedData['cash_register_session_id'];

            // Totals are always recalculated from the cart: neither the web nor
            // the phone can under-charge a discounted line by sending a
            // different subtotal, and the three buttons book the same numbers.
            $totals = $this->cartTotals(
                $validatedData['cartItems'],
                (float) ($validatedData['total_discount'] ?? 0),
            );

            $totalSale = $totals['total'];

            // 1. Crear la Transacción (Folio generado desde el modelo)
            $transaction = Transaction::create([
                'cash_register_session_id' => $sessionId,
                'folio' => Transaction::generateFolio($user->branch_id),
                'customer_id' => $customer?->id,
                'contact_info' => !empty($validatedData['guest_name']) ? ['name' => $validatedData['guest_name']] : null,
                'branch_id' => $user->branch_id,
                'user_id' => $user->id,
                'status' => $initialStatus,
                'channel' => TransactionChannel::POS,
                'subtotal' => $totals['subtotal'],
                'total_discount' => $totals['total_discount'],
                'total_tax' => 0,
                'currency' => 'MXN',
                'status_changed_at' => $now,
                'layaway_expiration_date' => $validatedData['layaway_expiration_date'] ?? null,
            ]);

            // 2. Crear Items y manejar Stock delegando a los Modelos
            $this->createTransactionItems($transaction, $validatedData['cartItems'], $initialStatus);

            // 2.1. Gift card: it pays first, because it is money the business
            // already collected, and it only discounts what is still pending.
            if (!empty($validatedData['gift_card_code'])) {
                $totalSale = $this->applyGiftCard(
                    $transaction,
                    (string) $validatedData['gift_card_code'],
                    $totals,
                    $totalSale,
                    $user,
                );
            }

            $balanceToUse = 0;

            // 3. Aplicar Saldo a Favor (si el usuario explícitamente marcó usar saldo)
            if (!empty($validatedData['use_balance']) && $customer && $customer->balance > 0) {
                $balanceToUse = min($totalSale, (float) $customer->balance);
                if ($balanceToUse > 0) {
                    $this->applyBalanceAsPayment($transaction, $customer, $balanceToUse, $sessionId, "Uso de saldo en venta POS #{$transaction->folio}", clone $now);
                }
            }

            // 4. Aplicar Pagos Directos
            $totalDue = $totalSale - $balanceToUse;
            $paymentsToProcess = $this->paymentsWithinBalance($paymentsFromRequest, $totalDue)['payments'];

            if (!empty($paymentsToProcess)) {
                $this->applyDirectPayments($transaction, $paymentsToProcess, $sessionId);
            }

            // 5. Calcular estado final y gestionar deuda
            $transaction->refresh();
            $remainingDue = $transaction->remaining_due;

            if ($remainingDue > 0.01) {
                if (!$customer) {
                    throw new Exception("Pago insuficiente y el cliente no tiene crédito disponible.");
                }

                if ($debtType === CustomerBalanceMovementType::CREDIT_SALE && $remainingDue > $customer->available_credit) {
                    throw new Exception("Pago insuficiente y el cliente no tiene crédito disponible.");
                }

                // The customer balance is only spent when the request asked for
                // it (`use_balance`, step 3): charging it on its own would take
                // money the cashier never decided to use and would settle the
                // sale without a trace in the ticket.
                $customer->addDebt($remainingDue, $debtType, $transaction->id, "Cargo a saldo por venta #{$transaction->folio}", $now->copy()->addSecond());
            }
            
            // 6. Evaluación final: ¿Se pagó completa? (Con pagos, saldo, etc.)
            if ($transaction->fresh()->isFullyPaid()) {
                $transaction->update(['status' => TransactionStatus::COMPLETED]);
                if ($initialStatus === TransactionStatus::ON_LAYAWAY) {
                    $this->finalizeTransactionStock($transaction, clone $now);
                }
            }

            // 7. En el historial del producto, distinguir si la venta quedó de contado o a crédito.
            $this->annotateSaleKindOnStockMovements($transaction);

            return $transaction;
        });
    }

    /**
     * Cart totals of a sale, a layaway or an order: one single rule, shared by
     * the web POS (`ShoppingCart.vue`) and the phone.
     *
     * - `subtotal` = Σ(list price × quantity), where the list price of a line is
     *   `unit_price + discount` (the contract sends the discount per unit).
     * - `total_discount` = what the caller sends (item discounts plus any
     *   discount applied to the whole cart).
     * - `total` = `subtotal - total_discount` (+ `shipping_cost` on an order).
     *
     * @param  array<int, array<string, mixed>>  $cartItems
     * @return array{subtotal: float, total_discount: float, total: float}
     */
    public function cartTotals(array $cartItems, float $totalDiscount = 0.0, float $shippingCost = 0.0): array
    {
        $subtotal = 0.0;

        foreach ($cartItems as $item) {
            $unitPrice = (float) ($item['unit_price'] ?? 0);
            $unitDiscount = (float) ($item['discount'] ?? 0);
            $quantity = (float) ($item['quantity'] ?? 0);

            // "Aumento manual" sends a negative discount: the list price stays
            // the base and the total grows by that amount (same as the web).
            $subtotal += ($unitPrice + $unitDiscount) * $quantity;
        }

        $subtotal = round($subtotal, 2);
        $totalDiscount = round($totalDiscount, 2);

        return [
            'subtotal' => $subtotal,
            'total_discount' => $totalDiscount,
            'total' => round($subtotal - $totalDiscount + $shippingCost, 2),
        ];
    }

    public function handleNewOrder(User $user, array $data): Transaction
    {
        return DB::transaction(function () use ($user, $data) {
            $now = now();
            $sessionId = $data['cash_register_session_id'];
            $shippingCost = (float) ($data['shipping_cost'] ?? 0);

            // Same rule as the sale: the subtotal comes from the list prices of
            // the cart, not from what the client sends.
            $totals = $this->cartTotals(
                $data['cartItems'],
                (float) ($data['total_discount'] ?? 0),
                $shippingCost,
            );

            $transaction = Transaction::create([
                'cash_register_session_id' => $sessionId,
                'folio' => Transaction::generateFolio($user->branch_id),
                'customer_id' => $data['customer_id'] ?? null,
                'contact_info' => $data['contact_info'] ?? null,
                'branch_id' => $user->branch_id,
                'user_id' => $user->id,
                'status' => TransactionStatus::TO_DELIVER,
                'delivery_status' => 'pending',
                'channel' => TransactionChannel::POS,
                'subtotal' => $totals['subtotal'],
                'shipping_cost' => $shippingCost,
                'total_discount' => $totals['total_discount'],
                'total_tax' => 0,
                'currency' => 'MXN',
                'notes' => $data['notes'] ?? null,
                'delivery_date' => $data['delivery_date'] ?? null,
                'shipping_address' => $data['shipping_address'] ?? null,
                'status_changed_at' => $now,
            ]);

            $this->createTransactionItems($transaction, $data['cartItems'], TransactionStatus::TO_DELIVER);

            // A "pago inmediato" order collects its money at the counter, so the
            // payments travel with the request and are booked inside this same
            // transaction. The delivery status stays pending: paying in advance
            // does not deliver the order, it only settles what it owes.
            $paymentsToProcess = $this->paymentsWithinBalance(
                $data['payments'] ?? [],
                (float) $transaction->remaining_due,
            )['payments'];

            if (!empty($paymentsToProcess)) {
                $this->applyDirectPayments($transaction, $paymentsToProcess, $sessionId);
            }

            return $transaction;
        });
    }

    /**
     * Registers an abono and returns the cash change to give back.
     *
     * @param  array<string, mixed>  $validatedData
     * @return float  money offered by the client that the sale did not keep
     */
    public function applyPaymentToTransaction(Transaction $transaction, array $validatedData, int $sessionId): float
    {
        return DB::transaction(function () use ($transaction, $validatedData, $sessionId) {
            $customer = $transaction->customer;
            $now = now();
            $remainingDue = $transaction->remaining_due;

            $originalStatus = $transaction->status;

            if ($remainingDue <= 0.01) throw new Exception('Esta transacción ya está completamente pagada.');

            $balanceToUse = (!empty($validatedData['use_balance']) && $customer) ? min($customer->balance, $remainingDue) : 0;

            // The same rule as a sale: cash may exceed the pending balance (the
            // extra money is the change handed back) and any other method that
            // exceeds it is rejected with `payment_exceeds_pending`.
            $payment = $this->paymentsWithinBalance(
                $validatedData['payments'] ?? [],
                round($remainingDue - $balanceToUse, 2),
            );

            $paymentsToProcess = $payment['payments'];

            if ($balanceToUse > 0) {
                $this->applyBalanceAsPayment($transaction, $customer, $balanceToUse, $sessionId, "Uso de saldo a favor en abono #{$transaction->folio}", clone $now);
            }

            if (!empty($paymentsToProcess)) {
                $this->applyDirectPayments($transaction, $paymentsToProcess, $sessionId);

                if ($customer) {
                    // Only the money that was really collected settles the debt.
                    $collected = (float) array_sum(array_column($paymentsToProcess, 'amount'));
                    $customer->payDebt($collected, $transaction->id, "Abono a O.S. / Apartado #{$transaction->folio}", $now->copy()->addSecond());
                }
            }

            if ($transaction->fresh()->isFullyPaid()) {
                $transaction->update(['status' => TransactionStatus::COMPLETED]);

                if ($originalStatus === TransactionStatus::ON_LAYAWAY) {
                    $this->finalizeTransactionStock($transaction, clone $now);
                }
            }

            return $payment['change'];
        });
    }

    public function applyPaymentToCustomerBalance(Customer $customer, array $validatedData, int $sessionId, User $user): array
    {
        return DB::transaction(function () use ($customer, $validatedData, $sessionId, $user) {
            $now = now();
            $pendingTransactions = $customer->transactions()->whereIn('status', [TransactionStatus::PENDING, TransactionStatus::ON_LAYAWAY])->orderBy('created_at', 'asc')->get();

            $baseTimestamp = $now->copy();
            $delayCounter = 0;

            // Seguimiento para el ticket de abono general.
            $appliedByTransaction = [];
            $affectedIds = [];
            $totalAbonado = 0.0;
            $balanceCredit = 0.0;

            foreach ($validatedData['payments'] as $paymentData) {
                $amountToApply = (float) $paymentData['amount'];

                foreach ($pendingTransactions as $transaction) {
                    if ($amountToApply <= 0.001) break;

                    $originalStatus = $transaction->status;
                    $pendingAmount = $transaction->remaining_due;
                    if ($pendingAmount <= 0.001) continue;

                    $amountForThisTransaction = min($amountToApply, $pendingAmount);

                    $this->paymentService->processPayments($transaction, [[
                        'amount' => $amountForThisTransaction,
                        'method' => $paymentData['method'],
                        'notes' => 'Abono a deuda. ' . ($validatedData['notes'] ?? ''),
                        'bank_account_id' => $paymentData['bank_account_id'] ?? null,
                    ]], $sessionId);

                    if ($transaction->fresh()->isFullyPaid()) {
                        $transaction->update(['status' => TransactionStatus::COMPLETED]);
                        if ($originalStatus === TransactionStatus::ON_LAYAWAY) $this->finalizeTransactionStock($transaction, clone $now);
                    }

                    $customer->payDebt($amountForThisTransaction, $transaction->id, "Abono a la venta #{$transaction->folio} (" . $paymentData['method'] . "). " . ($validatedData['notes'] ?? ''), $baseTimestamp->copy()->addSeconds($delayCounter++));

                    $totalAbonado += $amountForThisTransaction;
                    $appliedByTransaction[$transaction->id] = ($appliedByTransaction[$transaction->id] ?? 0) + $amountForThisTransaction;
                    $affectedIds[$transaction->id] = $transaction->id;

                    $amountToApply -= $amountForThisTransaction;
                }

                if ($amountToApply > 0.001) {
                    $balanceTransaction = $customer->transactions()->create([
                        'folio' => Transaction::generateBalancePaymentFolio($user->branch_id),
                        'branch_id' => $user->branch_id,
                        'user_id' => $user->id,
                        'cash_register_session_id' => $sessionId,
                        'subtotal' => $amountToApply,
                        'channel' => TransactionChannel::BALANCE_PAYMENT,
                        'status' => TransactionStatus::COMPLETED,
                        'notes' => 'Transacción generada para registrar abono a saldo a favor.',
                        'created_at' => clone $now,
                    ]);

                    $this->paymentService->processPayments($balanceTransaction, [[
                        'amount' => $amountToApply,
                        'method' => $paymentData['method'],
                        'notes' => 'Abono directo a saldo. ' . ($validatedData['notes'] ?? ''),
                        'bank_account_id' => $paymentData['bank_account_id'] ?? null,
                    ]], $sessionId);

                    $customer->addRefund($amountToApply, $balanceTransaction->id, "Abono a saldo a favor. " . ($validatedData['notes'] ?? ''), $baseTimestamp->copy()->addSeconds($delayCounter++));
                    $balanceCredit += $amountToApply;
                }
            }

            // --- Resumen para el ticket de abono general ---
            $affectedTransactions = Transaction::whereIn('id', array_values($affectedIds))->get();

            $breakdown = $affectedTransactions->map(function (Transaction $transaction) use ($appliedByTransaction) {
                $remaining = (float) $transaction->remaining_due;

                return [
                    'folio' => $transaction->folio,
                    'abonado' => round($appliedByTransaction[$transaction->id] ?? 0, 2),
                    'restante' => max(0, round($remaining, 2)),
                    'liquidada' => $remaining <= 0.01,
                ];
            })->values()->all();

            // Restante total y próximo vencimiento de las ventas aún pendientes.
            $stillPending = $customer->transactions()
                ->whereIn('status', [TransactionStatus::PENDING, TransactionStatus::ON_LAYAWAY])
                ->get();

            $totalRemaining = round($stillPending->sum(fn (Transaction $t) => (float) $t->remaining_due), 2);
            $nextExpiration = $stillPending
                ->pluck('layaway_expiration_date')
                ->filter()
                ->min();
            $nextExpiration = $nextExpiration ? Carbon::parse($nextExpiration)->format('d/m/Y') : null;

            return [
                'total_abonado' => round($totalAbonado, 2),
                'balance_credit' => round($balanceCredit, 2),
                'breakdown' => $breakdown,
                'total_remaining' => $totalRemaining,
                'next_expiration' => $nextExpiration,
            ];
        });
    }

    // --- MÉTODOS PRIVADOS DE AYUDA EXTREMADAMENTE REDUCIDOS ---

    public function applyBalanceAsPayment(Transaction $transaction, Customer $customer, float $amountToUse, int $sessionId, string $notes, Carbon $timestamp): void
    {
        $this->paymentService->processPayments($transaction, [[
            'amount' => $amountToUse,
            'method' => PaymentMethod::BALANCE->value,
            'notes' => $notes,
            'bank_account_id' => null,
        ]], $sessionId);
        $customer->useBalance($amountToUse, $transaction->id, $notes, $timestamp);
    }

    public function applyDirectPayments(Transaction $transaction, array $payments, int $sessionId): void
    {
        if (!empty($payments)) $this->paymentService->processPayments($transaction, $payments, $sessionId);
    }

    public function createTransactionItems(Transaction $transaction, array $cartItems, TransactionStatus $status): void {
        $branchId = $transaction->branch_id;
        $user = Auth::user() ?? $transaction->user;

        foreach ($cartItems as $item) {
            $itemableId = $item['product_attribute_id'] ?? $item['id'];
            $itemableType = !empty($item['product_attribute_id']) ? ProductAttribute::class : Product::class;
            $itemModel = $itemableType::find($itemableId);

            $itemDescription = $item['description'] ?? 'Artículo'; 
            if ($itemModel) {
                if ($itemModel instanceof ProductAttribute) {
                    $parentName = $itemModel->product ? $itemModel->product->name : 'Producto';
                    $itemDescription = $parentName . ' - ' . implode(' ', array_values($itemModel->attributes ?? []));
                } elseif ($itemModel instanceof Product) {
                    $itemDescription = $itemModel->name;
                }
            }

            $transaction->items()->create([
                'itemable_id' => $itemableId,
                'itemable_type' => $itemableType,
                'description' => $itemDescription,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'discount_amount' => $item['discount'] ?? 0,
                'discount_reason' => $item['discount_reason'] ?? null,
                'line_total' => $item['quantity'] * $item['unit_price'],
            ]);

            if ($itemModel) {
                $isReservation = in_array($status, [TransactionStatus::ON_LAYAWAY, TransactionStatus::TO_DELIVER]);

                $description = match (true) {
                    $status === TransactionStatus::ON_LAYAWAY => "Apartado — reserva de stock #{$transaction->folio}",
                    $status === TransactionStatus::TO_DELIVER => "Pedido por entregar — reserva de stock #{$transaction->folio}",
                    default => "Venta y baja de stock #{$transaction->folio}",
                };

                if ($isReservation) {
                    $itemModel->reserveStock($branchId, $item['quantity'], $user, $description, ['transaction_id' => $transaction->id]);
                } else {
                    $itemModel->deductStock($branchId, $item['quantity'], $user, $description, ['transaction_id' => $transaction->id]);
                }
            }
        }
    }

    private function finalizeTransactionStock(Transaction $transaction, Carbon $timestamp): void
    {
        $branchId = $transaction->branch_id;
        $user = Auth::user() ?? $transaction->user;

        foreach ($transaction->items as $txnItem) {
            if ($itemModel = $txnItem->itemable) {
                $itemModel->finalizeLayawayStock($branchId, $txnItem->quantity, $user, "Apartado liquidado #{$transaction->folio} — baja de stock", ['transaction_id' => $transaction->id]);
            }
        }
    }

    /**
     * Etiqueta en el historial de stock del producto si la venta se liquidó
     * de contado o quedó como crédito (pendiente). Se ejecuta al final, cuando
     * ya se conoce el estatus definitivo de la transacción.
     */
    private function annotateSaleKindOnStockMovements(Transaction $transaction): void
    {
        $finalStatus = $transaction->fresh()->status;

        $kindLabel = match ($finalStatus) {
            TransactionStatus::PENDING   => 'Venta a crédito',
            TransactionStatus::COMPLETED => 'Venta de contado',
            default                      => null,
        };

        if ($kindLabel === null) {
            return;
        }

        $folio = $transaction->folio;
        $legacyText = "Venta y baja de stock #{$folio}";

        Activity::query()
            ->where('event', 'stock_update')
            ->where('description', 'like', "{$legacyText}%")
            ->get()
            ->each(function (Activity $activity) use ($legacyText, $kindLabel, $folio) {
                $activity->update([
                    'description' => str_replace(
                        $legacyText,
                        "{$kindLabel} #{$folio} — baja de stock",
                        $activity->description
                    ),
                ]);
            });
    }

    /**
     * Spends a gift card on a sale: the discount is booked on the transaction and
     * the card loses the money it paid. Never discounts more than the sale owes.
     *
     * @param  array{subtotal: float, total_discount: float, total: float}  $totals
     * @return float the total of the sale after the gift card
     */
    private function applyGiftCard(
        Transaction $transaction,
        string $code,
        array $totals,
        float $totalSale,
        User $user,
    ): float {
        $giftCard = $this->giftCardService->findForSubscription(
            $code,
            (int) $user->branch->subscription_id,
        );

        if (!$giftCard) {
            throw GiftCardNotUsableException::notFound();
        }

        $this->giftCardService->assertUsable($giftCard);

        $discount = round(min((float) $giftCard->balance, $totalSale), 2);

        if ($discount <= 0) {
            return $totalSale;
        }

        $this->giftCardService->redeem($giftCard, $discount, $transaction, $user);

        $transaction->update([
            'total_discount' => round($totals['total_discount'] + $discount, 2),
        ]);

        return round(max($totalSale - $discount, 0), 2);
    }

    /**
     * Payments of a sale that fit in the pending balance.
     *
     * One single rule for a sale (checkout / layaway) and for an abono: cash may
     * exceed the balance, because the extra money is the change handed back to
     * the customer, so only the amount that settles the sale is stored. Card,
     * transfer or balance that exceed it are rejected with the same answer in
     * both endpoints (`payment_exceeds_pending`).
     *
     * @param  array<int, array<string, mixed>>  $payments
     * @return array{payments: array<int, array<string, mixed>>, change: float}
     */
    public function paymentsWithinBalance(array $payments, float $pendingBalance): array
    {
        if (empty($payments)) {
            return ['payments' => [], 'change' => 0.0];
        }

        $offered = round((float) collect($payments)->sum('amount'), 2);

        if ($offered <= $pendingBalance + 0.01) {
            return ['payments' => $payments, 'change' => 0.0];
        }

        $cashOnly = collect($payments)->every(
            fn (array $payment) => ($payment['method'] ?? null) === PaymentMethod::CASH->value
        );

        if (!$cashOnly) {
            throw PaymentExceedsPendingBalanceException::make();
        }

        // Change: store only the money that settles the sale, line by line.
        $capped = [];
        $runningTotal = 0.0;

        foreach ($payments as $payment) {
            $amountToRecord = round(min((float) $payment['amount'], $pendingBalance - $runningTotal), 2);

            if ($amountToRecord <= 0.01) {
                break;
            }

            $capped[] = array_merge($payment, ['amount' => $amountToRecord]);
            $runningTotal += $amountToRecord;
        }

        return ['payments' => $capped, 'change' => round($offered - $pendingBalance, 2)];
    }
}