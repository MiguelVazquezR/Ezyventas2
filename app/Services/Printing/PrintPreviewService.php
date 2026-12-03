<?php

namespace App\Services\Printing;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Builds the data-only summary of a document for the print modal.
 *
 * The modal draws the summary as a ticket coming out of a printer, so this
 * service returns plain numbers and labels instead of formatted strings: the
 * Spanish copy and the currency formatting belong to the frontend.
 *
 * The record is resolved through PrintDataSourceResolver, which scopes every
 * source to the subscription of the user.
 */
class PrintPreviewService
{
    public function __construct(
        private readonly PrintDataSourceResolver $dataSources,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(string $type, int $id, User $user): array
    {
        return $this->toPreview($this->dataSources->resolve($type, $id, $user));
    }

    /**
     * @return array<string, mixed>
     */
    private function toPreview(Model $source): array
    {
        return match (true) {
            $source instanceof Transaction => $this->fromTransaction($source),
            $source instanceof ServiceOrder => $this->fromServiceOrder($source),
            $source instanceof Product => $this->fromProduct($source),
            $source instanceof Customer => $this->fromCustomer($source),
            default => $this->emptyPreview($source),
        };
    }

    /**
     * Sales, layaways and counter orders (they share the transactions table).
     *
     * @return array<string, mixed>
     */
    private function fromTransaction(Transaction $transaction): array
    {
        $transaction->loadMissing(['customer', 'items', 'payments', 'branch.subscription']);

        $total = round((float) $transaction->total, 2);
        $paid = round((float) $transaction->payments->sum('amount'), 2);

        return [
            'kind' => $transaction->isOrder() ? 'order' : 'sale',
            'folio' => $transaction->folio,
            'title' => $transaction->isOrder() ? 'Pedido' : 'Ticket de venta',
            'business_name' => $this->businessName($transaction->branch),
            'customer' => $this->customerData($transaction->customer),
            'occurred_at' => $this->isoDate($transaction->created_at),
            'items' => $this->itemsData($transaction->items),
            'amounts' => $this->amounts(
                total: $total,
                paid: $paid,
                subtotal: (float) $transaction->subtotal,
                discount: (float) $transaction->total_discount,
                tax: (float) $transaction->total_tax,
            ),
            'payments' => $this->paymentsData($transaction->payments),
            'extra' => [
                'status_label' => $transaction->status->label(),
                'expiration_date' => $transaction->layaway_expiration_date?->toDateString(),
            ],
        ];
    }

    /**
     * Service orders print their equipment, the technical status and the
     * balance of the linked sale.
     *
     * @return array<string, mixed>
     */
    private function fromServiceOrder(ServiceOrder $serviceOrder): array
    {
        $serviceOrder->loadMissing(['customer', 'branch.subscription', 'items', 'transaction.payments']);

        $total = round((float) $serviceOrder->final_total, 2);
        $paid = round((float) $serviceOrder->transaction?->payments->sum('amount'), 2);

        return [
            'kind' => 'service_order',
            'folio' => $serviceOrder->folio,
            'title' => 'Orden de servicio',
            'business_name' => $this->businessName($serviceOrder->branch),
            'customer' => [
                'id' => $serviceOrder->customer?->id,
                'name' => $serviceOrder->customer?->name
                    ?: ($serviceOrder->customer_name ?: 'Público en general'),
                'phone' => $serviceOrder->customer?->phone ?: $serviceOrder->customer_phone,
            ],
            'occurred_at' => $this->isoDate($serviceOrder->received_at),
            'items' => $this->itemsData($serviceOrder->items),
            'amounts' => $this->amounts(
                total: $total,
                paid: $paid,
                subtotal: (float) $serviceOrder->subtotal,
                discount: (float) $serviceOrder->discount_amount,
            ),
            'payments' => [],
            'extra' => [
                'status_label' => $serviceOrder->status->label(),
                'equipment' => $serviceOrder->item_description,
                'promised_at' => $serviceOrder->promised_at?->toDateString(),
            ],
        ];
    }

    /**
     * Products are printed as labels, so the summary is the product itself.
     *
     * @return array<string, mixed>
     */
    private function fromProduct(Product $product): array
    {
        $product->loadMissing('branch.subscription');

        $price = (float) ($product->is_on_sale && $product->sale_price
            ? $product->sale_price
            : $product->selling_price);

        return [
            'kind' => 'label',
            'folio' => $product->sku,
            'title' => $product->name,
            'business_name' => $this->businessName($product->branch),
            'customer' => null,
            'occurred_at' => null,
            'items' => [[
                'quantity' => 1.0,
                'description' => $product->name,
                'line_total' => round($price, 2),
            ]],
            'amounts' => $this->amounts(total: $price),
            'payments' => [],
            'extra' => ['sku' => $product->sku],
        ];
    }

    /**
     * The customer card: the balance is the only amount it carries.
     *
     * @return array<string, mixed>
     */
    private function fromCustomer(Customer $customer): array
    {
        return [
            'kind' => 'customer',
            'folio' => null,
            'title' => 'Estado de cuenta',
            'business_name' => $this->businessName($customer->branch),
            'customer' => $this->customerData($customer),
            'occurred_at' => null,
            'items' => [],
            'amounts' => $this->amounts(total: (float) $customer->balance),
            'payments' => [],
            'extra' => [],
        ];
    }

    /**
     * Any other source (e.g. a register shift) keeps the modal usable with the
     * business name only.
     *
     * @return array<string, mixed>
     */
    private function emptyPreview(Model $source): array
    {
        return [
            'kind' => 'generic',
            'folio' => $source->getAttribute('folio'),
            'title' => null,
            'business_name' => $this->businessName($source->getAttribute('branch')),
            'customer' => null,
            'occurred_at' => null,
            'items' => [],
            'amounts' => $this->amounts(),
            'payments' => [],
            'extra' => [],
        ];
    }

    /**
     * @return array<string, float>
     */
    private function amounts(
        float $total = 0.0,
        float $paid = 0.0,
        float $subtotal = 0.0,
        float $discount = 0.0,
        float $tax = 0.0,
    ): array {
        $total = round($total, 2);
        $paid = round($paid, 2);

        return [
            'subtotal' => round($subtotal, 2),
            'discount' => round($discount, 2),
            'tax' => round($tax, 2),
            'total' => $total,
            'paid' => $paid,
            'change' => max(0.0, round($paid - $total, 2)),
            'remaining' => max(0.0, round($total - $paid, 2)),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $items
     * @return array<int, array<string, mixed>>
     */
    private function itemsData(Collection $items): array
    {
        return $items
            ->map(fn ($item) => [
                'quantity' => (float) $item->quantity,
                'description' => (string) $item->description,
                'line_total' => round((float) $item->line_total, 2),
            ])
            ->values()
            ->all();
    }

    /**
     * Payments grouped by method, so a mixed payment prints one row per method.
     *
     * @param  Collection<int, mixed>  $payments
     * @return array<int, array<string, mixed>>
     */
    private function paymentsData(Collection $payments): array
    {
        return $payments
            ->groupBy(fn ($payment) => $payment->payment_method->value)
            ->map(fn (Collection $group, string $method) => [
                'method' => $method,
                'label' => $group->first()->payment_method->label(),
                'amount' => round((float) $group->sum('amount'), 2),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function customerData(?Customer $customer): ?array
    {
        if (!$customer) {
            return null;
        }

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'phone' => $customer->phone,
        ];
    }

    private function businessName(?Branch $branch): string
    {
        return $branch?->subscription?->commercial_name
            ?: ($branch?->name ?: 'Mi negocio');
    }

    private function isoDate(?CarbonInterface $date): ?string
    {
        return $date?->toIso8601String();
    }
}
