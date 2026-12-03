<?php

namespace App\Services\Customers;

use App\Enums\TransactionStatus;
use App\Models\Customer;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Read model of the customers of a branch: search, list payload and the
 * profile shown in the app (active layaways and balance movements).
 */
class CustomerReadService
{
    /**
     * Customers of the branch, optionally filtered by name, company, email or phone.
     */
    public function queryForBranch(int $branchId, ?string $search = null): Builder
    {
        $query = Customer::query()->where('branch_id', $branchId);

        if ($search !== null && trim($search) !== '') {
            $search = trim($search);

            $query->where(function (Builder $q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        return $query->orderBy('name');
    }

    /**
     * Finds a customer of the branch, or null when it belongs to another one.
     */
    public function findForBranch(int $customerId, int $branchId): ?Customer
    {
        return $this->queryForBranch($branchId)->find($customerId);
    }

    /**
     * Compact payload for lists and selectors.
     *
     * @return array<string, mixed>
     */
    public function payload(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'company_name' => $customer->company_name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'balance' => (string) $customer->balance,
            'credit_limit' => (string) $customer->credit_limit,
            'available_credit' => (float) $customer->available_credit,
        ];
    }

    /**
     * Full profile: contact data, active layaways and the last 50 balance movements.
     *
     * @return array<string, mixed>
     */
    public function detailPayload(Customer $customer): array
    {
        return array_merge($this->payload($customer), [
            'tax_id' => $customer->tax_id,
            'tax_regime' => $customer->tax_regime,
            'address' => $customer->address,
            'fiscal_address' => $customer->fiscal_address,
            'layaway_transactions' => $this->activeLayaways($customer),
            'balance_movements' => $this->balanceMovements($customer),
        ]);
    }

    /**
     * Snapshot for the POS customer popover: current balance, available credit
     * and what the customer still has open in the store (layaways and counter
     * orders). Amounts are the money still owed, not the sale total.
     *
     * @return array<string, mixed>
     */
    public function posSummary(Customer $customer): array
    {
        $layaways = $customer->layawayTransactions()
            ->withSum('payments as paid_sum', 'amount')
            ->get(['id', 'subtotal', 'total_discount', 'total_tax', 'shipping_cost', 'layaway_expiration_date']);

        $counterOrders = $customer->transactions()
            ->whereIn('status', TransactionStatus::deliveryFlow())
            ->withSum('payments as paid_sum', 'amount')
            ->get(['id', 'subtotal', 'total_discount', 'total_tax', 'shipping_cost', 'delivery_date']);

        return [
            'id' => $customer->id,
            'balance' => (float) $customer->balance,
            'available_credit' => (float) $customer->available_credit,
            'layaways' => [
                'count' => $layaways->count(),
                'pending_amount' => $this->sumPendingAmount($layaways),
                'next_expiration_date' => $layaways->pluck('layaway_expiration_date')->filter()->min()?->toDateString(),
            ],
            'counter_orders' => [
                'count' => $counterOrders->count(),
                'pending_amount' => $this->sumPendingAmount($counterOrders),
            ],
        ];
    }

    /**
     * Money still owed on the given sales: total minus what was already paid.
     * `paid_sum` is the aggregate loaded with `withSum('payments', 'amount')`,
     * so no extra query runs per row.
     *
     * @param  Collection<int, Transaction>  $transactions
     */
    private function sumPendingAmount(Collection $transactions): float
    {
        return round($transactions->sum(
            fn (Transaction $transaction) => max(0, (float) $transaction->total - (float) $transaction->paid_sum),
        ), 2);
    }

    /**
     * Layaways (apartados) still pending payment.
     *
     * @return array<int, array<string, mixed>>
     */
    private function activeLayaways(Customer $customer): array
    {
        return $customer->layawayTransactions()
            ->with(['items.itemable', 'payments'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'folio' => $transaction->folio,
                'created_at' => $transaction->created_at?->toIso8601String(),
                'expires_at' => $transaction->layaway_expiration_date?->toDateString(),
                'total' => (string) $transaction->total,
                'total_paid' => (string) $transaction->total_paid,
                'pending_amount' => (string) $transaction->remaining_due,
                'items_count' => (float) $transaction->items->sum('quantity'),
                'items' => $transaction->items->map(fn ($item) => [
                    'id' => $item->id,
                    'name' => $item->itemable?->name ?? $item->description,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (string) $item->unit_price,
                    'line_total' => (string) $item->line_total,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Last 50 balance movements of the customer, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function balanceMovements(Customer $customer): array
    {
        return $customer->balanceMovements()
            ->with('transaction:id,folio')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn ($movement) => [
                'date' => $movement->created_at?->toIso8601String(),
                'type' => $movement->type instanceof \BackedEnum ? $movement->type->value : $movement->type,
                'description' => $movement->notes ?? 'Abono a venta #' . $movement->transaction?->folio,
                'amount' => (string) $movement->amount,
                'resulting_balance' => (string) $movement->balance_after,
                'transaction_id' => $movement->transaction_id,
            ])
            ->values()
            ->all();
    }
}
