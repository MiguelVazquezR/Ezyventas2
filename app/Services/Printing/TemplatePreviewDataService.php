<?php

namespace App\Services\Printing;

use App\Enums\TemplateType;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quote;
use App\Models\ServiceOrder;
use App\Models\Transaction;
use App\Services\PrintEncoderService;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Data the previews of the template editor print.
 *
 * A template stores placeholders (`{{v.folio}}`), never values, so the editor
 * resolves them with the records of the branch: the latest sale, the latest
 * product, the latest quote, the latest service order and the customer of the
 * sale. The merchant reads his own data instead of an invented ticket.
 *
 * The formats are the ones of the document that prints the template:
 *
 *  - a ticket and a label are printed by the thermal encoder, so their values
 *    are the ones of `PrintEncoderService::buildReplacements()`;
 *  - a quote and a service receipt are printed by the HTML view
 *    (`useTemplateRenderer`), which writes money as `$1,234.00` and dates as
 *    `8 de diciembre de 2026`.
 *
 * When the branch has no record for a variable —or the record has the field
 * empty— the key is absent from the map and the preview falls back to its
 * sample data, painted as an example. Keys are the placeholders without braces,
 * the same key the frontend uses.
 */
class TemplatePreviewDataService
{
    /** Most rows the products table of the preview shows. */
    private const MAX_ITEMS = 3;

    /**
     * @return array{
     *     values: array<string, string>,
     *     items: array<int, array{quantity: int|float, description: string, lineTotal: float}>
     * }
     */
    public function forBranch(?Branch $branch, string $templateType = TemplateType::SALE_TICKET->value): array
    {
        if (! $branch) {
            return ['values' => [], 'items' => []];
        }

        return match ($templateType) {
            TemplateType::QUOTE->value => $this->quoteDocument($branch),
            TemplateType::SERVICE_RECEIPT->value => $this->serviceReceiptDocument($branch),
            default => $this->ticket($branch),
        };
    }

    /*
    |--------------------------------------------------------------------------
    | TICKET AND LABEL
    |--------------------------------------------------------------------------
    */

    /**
     * Ticket and label: the thermal encoder prints them, so every variable is
     * read from the map of the encoder, one record per group.
     *
     * @return array{values: array<string, string>, items: array<int, array{quantity: int|float, description: string, lineTotal: float}>}
     */
    private function ticket(Branch $branch): array
    {
        $values = $this->businessValues($branch);
        $sale = $this->latestSale($branch);

        if ($sale) {
            $values += $this->encoderValues($sale, ['v.', 'vendedor.']);
        }

        if ($product = $this->latestProduct($branch)) {
            $values += $this->encoderValues($product, ['p.']);
        }

        if ($order = $this->latestServiceOrder($branch)) {
            $values += $this->encoderValues($order, ['os.']);
        }

        // The customer of the sale is the one of the account: the name printed
        // on the ticket and the balance printed below are the same person.
        $customer = $sale?->customer ?? $this->latestCustomer($branch);

        if ($customer) {
            $values += $this->encoderValues($customer, ['cliente.', 'c.']);
        }

        return [
            'values' => $values,
            'items' => $this->documentItems($sale?->items, $branch),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | QUOTE AND SERVICE RECEIPT
    |--------------------------------------------------------------------------
    */

    /**
     * Quote: the HTML view that prints it (`useTemplateRenderer`) formats the
     * money and the dates of the quote, not the thermal encoder.
     *
     * @return array{values: array<string, string>, items: array<int, array{quantity: int|float, description: string, lineTotal: float}>}
     */
    private function quoteDocument(Branch $branch): array
    {
        $values = $this->businessValues($branch);
        $quote = $this->latestQuote($branch);

        if ($quote) {
            $values += $this->quoteValues($quote);
            $values += $this->quoteCustomerValues($quote);
        }

        return [
            'values' => $values,
            'items' => $this->documentItems($quote?->items, $branch),
        ];
    }

    /**
     * Service receipt: the HTML view of the service order, with the same money
     * and dates `useTemplateRenderer` writes.
     *
     * @return array{values: array<string, string>, items: array<int, array{quantity: int|float, description: string, lineTotal: float}>}
     */
    private function serviceReceiptDocument(Branch $branch): array
    {
        $values = $this->businessValues($branch);
        $order = $this->latestServiceOrder($branch);

        if ($order) {
            $values += $this->serviceReceiptValues($order);
            $values += $this->serviceReceiptCustomerValues($order);
        }

        return [
            'values' => $values,
            'items' => $this->documentItems($order?->items, $branch),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function quoteValues(Quote $quote): array
    {
        $values = [
            'cotizacion.folio' => (string) ($quote->folio ?? ''),
            'cotizacion.fecha_creacion' => $this->longDate($quote->created_at),
            'cotizacion.fecha_vencimiento' => $this->longDate($quote->expiry_date),
            'cotizacion.subtotal' => $this->money($quote->subtotal),
            'cotizacion.impuestos' => $this->money($quote->total_tax),
            'cotizacion.envio' => $this->money($quote->shipping_cost),
            'cotizacion.descuento' => $this->money($quote->total_discount),
            'cotizacion.total' => $this->money($quote->total_amount),
            'cotizacion.notas' => (string) ($quote->notes ?? ''),
        ];

        foreach ((array) ($quote->custom_fields ?? []) as $key => $value) {
            $values["cotizacion.custom.{$key}"] = $this->printValue($value);
        }

        return $values;
    }

    /**
     * @return array<string, string>
     */
    private function serviceReceiptValues(ServiceOrder $order): array
    {
        $receivedAt = $order->received_at;
        $time = $receivedAt ? $receivedAt->format('H:i') : '';

        $values = [
            'os.folio' => (string) ($order->folio ?? ''),
            'os.fecha_recepcion' => $this->longDate($receivedAt),
            'os.hora_recepcion' => $time,
            'os.fecha_hora_recepcion' => $receivedAt ? trim($this->longDate($receivedAt) . ' ' . $time) : '',
            'os.subtotal' => $this->money($order->subtotal),
            'os.descuento' => $this->money($order->discount_amount),
            'os.total' => $this->money($order->final_total),
            'os.problemas_reportados' => (string) ($order->reported_problems ?? ''),
            'os.item_description' => (string) ($order->item_description ?? ''),
            'os.diagnostico' => (string) ($order->technician_diagnosis ?? ''),
            'os.fecha_promesa' => $order->promised_at ? $this->longDate($order->promised_at) : '',
        ];

        foreach ((array) ($order->custom_fields ?? []) as $key => $value) {
            $values["os.custom.{$key}"] = $this->printValue($value);
        }

        return $values;
    }

    /*
    |--------------------------------------------------------------------------
    | CUSTOMER
    |--------------------------------------------------------------------------
    */

    /**
     * Customer data of a document: the record when the document carries one and,
     * for the fields the record leaves empty, the name and phone typed at the
     * counter.
     *
     * @param  array<string, string>  $typed  values of `cliente.*` written on the document
     * @return array<string, string>
     */
    private function customerValues(?Customer $customer, array $typed): array
    {
        $values = $customer ? $this->encoderValues($customer, ['cliente.']) : [];

        foreach ($typed as $key => $value) {
            if ($value !== '' && ($values[$key] ?? '') === '') {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    /**
     * @return array<string, string>
     */
    private function quoteCustomerValues(Quote $quote): array
    {
        return $this->customerValues($quote->customer, [
            'cliente.nombre' => (string) ($quote->recipient_name ?? ''),
            'cliente.email' => (string) ($quote->recipient_email ?? ''),
            'cliente.telefono' => (string) ($quote->recipient_phone ?? ''),
            'cliente.direccion' => $this->address($quote->shipping_address),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function serviceReceiptCustomerValues(ServiceOrder $order): array
    {
        return $this->customerValues($order->customer, [
            'cliente.nombre' => (string) ($order->customer_name ?? ''),
            'cliente.email' => (string) ($order->customer_email ?? ''),
            'cliente.telefono' => (string) ($order->customer_phone ?? ''),
            'cliente.direccion' => $this->address($order->customer_address),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | BUSINESS
    |--------------------------------------------------------------------------
    */

    /**
     * The merchant itself: the business and the branch of the editor, which are
     * known before any document exists.
     *
     * @return array<string, string>
     */
    private function businessValues(Branch $branch): array
    {
        $subscription = $branch->subscription;
        $businessName = (string) ($subscription?->commercial_name ?? '');

        return [
            'negocio.nombre' => $businessName,
            'negocio.razon_social' => (string) ($subscription?->business_name ?? ''),
            'negocio.direccion' => $this->address($subscription?->address),
            'negocio.telefono' => (string) ($subscription?->contact_phone ?? ''),
            'empresa.nombre' => $businessName,
            'sucursal.nombre' => (string) ($branch->name ?? ''),
            'sucursal.direccion' => $this->address($branch->address),
            'sucursal.telefono' => (string) ($branch->contact_phone ?? ''),
        ];
    }

    /**
     * Values the encoder prints for a record, keeping only the groups asked for:
     * the encoder keys them by the placeholder (`{{v.folio}}`) and the preview
     * wants the bare key (`v.folio`).
     *
     * @param  array<int, string>  $prefixes
     * @return array<string, string>
     */
    private function encoderValues(Model $record, array $prefixes): array
    {
        $values = [];

        foreach (PrintEncoderService::buildReplacements($record) as $placeholder => $value) {
            $key = trim((string) $placeholder, '{}');

            foreach ($prefixes as $prefix) {
                if (str_starts_with($key, $prefix)) {
                    $values[$key] = (string) $value;

                    break;
                }
            }
        }

        return $values;
    }

    /*
    |--------------------------------------------------------------------------
    | ROWS OF THE PRODUCTS TABLE
    |--------------------------------------------------------------------------
    */

    /**
     * Rows the products table of the preview draws: the items of the document
     * and, when it has none, the latest products of the branch. An empty list
     * leaves the sample sale of the frontend in place.
     *
     * @param  iterable<int, Model>|null  $items
     * @return array<int, array{quantity: int|float, description: string, lineTotal: float}>
     */
    private function documentItems(?iterable $items, Branch $branch): array
    {
        $rows = $this->itemRows($items ?? []);

        return $rows !== [] ? $rows : $this->productItems($branch);
    }

    /**
     * Items of a document in the shape of the products table
     * (`PrintEncoderService::resolveSaleItems()`).
     *
     * @param  iterable<int, Model>  $items
     * @return array<int, array{quantity: int|float, description: string, lineTotal: float}>
     */
    private function itemRows(iterable $items): array
    {
        $rows = [];

        foreach ($items as $item) {
            $rows[] = [
                'quantity' => $this->quantity($item->quantity),
                'description' => (string) $item->description,
                'lineTotal' => (float) $item->line_total,
            ];

            if (count($rows) === self::MAX_ITEMS) {
                break;
            }
        }

        return $rows;
    }

    /**
     * The latest products of the branch, one unit each.
     *
     * @return array<int, array{quantity: int, description: string, lineTotal: float}>
     */
    private function productItems(Branch $branch): array
    {
        return Product::where('branch_id', $branch->id)
            ->latest('id')
            ->limit(self::MAX_ITEMS)
            ->get()
            ->map(fn (Product $product) => [
                'quantity' => 1,
                'description' => (string) $product->name,
                'lineTotal' => (float) $product->selling_price,
            ])
            ->values()
            ->all();
    }

    /**
     * A quantity as the table prints it: a whole number without decimals.
     */
    private function quantity(mixed $quantity): int|float
    {
        $value = (float) $quantity;

        return $value === (float) (int) $value ? (int) $value : $value;
    }

    /*
    |--------------------------------------------------------------------------
    | RECORDS OF THE BRANCH
    |--------------------------------------------------------------------------
    */

    private function latestSale(Branch $branch): ?Transaction
    {
        return Transaction::where('branch_id', $branch->id)->latest('id')->first();
    }

    private function latestQuote(Branch $branch): ?Quote
    {
        return Quote::where('branch_id', $branch->id)->latest('id')->first();
    }

    private function latestServiceOrder(Branch $branch): ?ServiceOrder
    {
        return ServiceOrder::where('branch_id', $branch->id)->latest('id')->first();
    }

    private function latestProduct(Branch $branch): ?Product
    {
        return Product::where('branch_id', $branch->id)->latest('id')->first();
    }

    private function latestCustomer(Branch $branch): ?Customer
    {
        return Customer::where('branch_id', $branch->id)->latest('id')->first();
    }

    /*
    |--------------------------------------------------------------------------
    | FORMATS
    |--------------------------------------------------------------------------
    */

    /**
     * Address as the documents print it: the parts joined by commas, skipping
     * the empty ones.
     */
    private function address(mixed $address): string
    {
        return implode(', ', array_filter(
            (array) ($address ?? []),
            fn ($part) => is_scalar($part) && (string) $part !== '',
        ));
    }

    /**
     * Money as `Intl.NumberFormat('es-MX', { style: 'currency' })` writes it in
     * the HTML view of a quote: `$1,234.00`.
     */
    private function money(mixed $value): string
    {
        $amount = (float) ($value ?? 0);

        return ($amount < 0 ? '-$' : '$') . number_format(abs($amount), 2);
    }

    /**
     * Date as `toLocaleDateString('es-MX', { dateStyle: 'long' })` writes it in
     * the HTML view: `8 de diciembre de 2026`. An empty date prints the `N/A`
     * the view prints.
     */
    private function longDate(?DateTimeInterface $date): string
    {
        if (! $date) {
            return 'N/A';
        }

        return Carbon::instance($date)->locale('es')->translatedFormat('j \d\e F \d\e Y');
    }

    /**
     * Value of a custom field as the HTML view prints it: a list joined by
     * commas and a checkbox as `Sí` or `No`.
     */
    private function printValue(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'Sí' : 'No',
            is_array($value) => implode(', ', array_map(
                fn ($item) => is_scalar($item) ? (string) $item : '',
                $value,
            )),
            default => (string) $value,
        };
    }
}
