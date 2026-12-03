<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ServiceOrderStatus;
use App\Enums\TransactionChannel;
use App\Enums\TransactionStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Api\V1\Concerns\BuildsMobileApiContext;
use Tests\TestCase;

/**
 * Covers POST /print/preview: the data-only summary the print modal draws as a
 * ticket inside the printer illustration.
 */
class PrintPreviewTest extends TestCase
{
    use RefreshDatabase;
    use BuildsMobileApiContext;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMobileApiContext();
        $this->user = $this->ownerUser();
        $this->actingAs($this->user);
    }

    #[Test]
    public function it_returns_the_cash_sale_summary_with_the_change(): void
    {
        $sale = $this->sale(['folio' => 'V-001', 'subtotal' => 270]);
        $this->line($sale, 'Filtro de aceite', 2, 135);
        $this->payment($sale, PaymentMethod::CASH, 300);

        $this->postJson(route('print.preview'), [
            'data_source_type' => 'pos',
            'data_source_id' => $sale->id,
        ])
            ->assertOk()
            ->assertJsonPath('kind', 'sale')
            ->assertJsonPath('folio', 'V-001')
            ->assertJsonPath('customer.name', 'Ana Ramírez')
            ->assertJsonPath('items.0.description', 'Filtro de aceite')
            ->assertJsonPath('items.0.quantity', 2)
            ->assertJsonPath('amounts.total', 270)
            ->assertJsonPath('amounts.paid', 300)
            ->assertJsonPath('amounts.change', 30)
            ->assertJsonPath('amounts.remaining', 0)
            ->assertJsonPath('payments.0.label', 'Efectivo');
    }

    #[Test]
    public function it_groups_the_payments_and_keeps_the_credit_balance(): void
    {
        $sale = $this->sale([
            'folio' => 'V-002',
            'subtotal' => 1000,
            'status' => TransactionStatus::PENDING,
        ]);
        $this->payment($sale, PaymentMethod::CASH, 300);
        $this->payment($sale, PaymentMethod::CARD, 200);

        $this->postJson(route('print.preview'), [
            'data_source_type' => 'transaction',
            'data_source_id' => $sale->id,
        ])
            ->assertOk()
            ->assertJsonPath('kind', 'sale')
            ->assertJsonPath('amounts.total', 1000)
            ->assertJsonPath('amounts.paid', 500)
            ->assertJsonPath('amounts.remaining', 500)
            ->assertJsonCount(2, 'payments')
            ->assertJsonPath('payments.0.label', 'Efectivo')
            ->assertJsonPath('payments.1.label', 'Tarjeta')
            ->assertJsonPath('extra.status_label', 'Pendiente');
    }

    #[Test]
    public function it_returns_the_label_preview_of_a_product(): void
    {
        $product = Product::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Aceite 5W-30',
            'sku' => 'ACE-530',
            'selling_price' => 250,
            'sale_price' => null,
            'is_on_sale' => false,
        ]);

        $this->postJson(route('print.preview'), [
            'data_source_type' => 'product',
            'data_source_id' => $product->id,
        ])
            ->assertOk()
            ->assertJsonPath('kind', 'label')
            ->assertJsonPath('folio', 'ACE-530')
            ->assertJsonPath('title', 'Aceite 5W-30')
            ->assertJsonPath('items.0.description', 'Aceite 5W-30')
            ->assertJsonPath('amounts.total', 250);
    }

    #[Test]
    public function it_returns_the_service_order_summary(): void
    {
        $order = ServiceOrder::factory()->create([
            'branch_id' => $this->branch->id,
            'folio' => 'OS-010',
            'customer_name' => 'Luis Torres',
            'customer_phone' => '3311112222',
            'status' => ServiceOrderStatus::IN_PROGRESS,
            'item_description' => 'Laptop HP Pavilion',
            'subtotal' => 800,
            'discount_amount' => 0,
            'final_total' => 800,
        ]);

        $linkedSale = $order->transaction()->create([
            'branch_id' => $this->branch->id,
            'subtotal' => 800,
            'status' => TransactionStatus::PENDING,
            'folio' => 'OS-T-010',
            'channel' => TransactionChannel::SERVICE_ORDER->value,
        ]);
        $this->payment($linkedSale, PaymentMethod::CASH, 300);

        $this->postJson(route('print.preview'), [
            'data_source_type' => 'service_order',
            'data_source_id' => $order->id,
        ])
            ->assertOk()
            ->assertJsonPath('kind', 'service_order')
            ->assertJsonPath('folio', 'OS-010')
            ->assertJsonPath('customer.name', 'Luis Torres')
            ->assertJsonPath('extra.status_label', 'En reparación')
            ->assertJsonPath('extra.equipment', 'Laptop HP Pavilion')
            ->assertJsonPath('amounts.total', 800)
            ->assertJsonPath('amounts.paid', 300)
            ->assertJsonPath('amounts.remaining', 500);
    }

    #[Test]
    public function it_does_not_expose_documents_of_another_business(): void
    {
        $foreignBranch = Branch::factory()->create();
        $foreignSale = Transaction::factory()->create([
            'branch_id' => $foreignBranch->id,
            'status' => TransactionStatus::COMPLETED,
            'channel' => TransactionChannel::POS,
            'folio' => 'V-999',
            'subtotal' => 100,
        ]);

        $this->postJson(route('print.preview'), [
            'data_source_type' => 'transaction',
            'data_source_id' => $foreignSale->id,
        ])->assertNotFound();
    }

    #[Test]
    public function it_rejects_an_unknown_source_type(): void
    {
        // The web endpoints answer validation errors with a redirect (the JSON
        // error renderer only covers /api/*), so the modal never receives a
        // half-built summary.
        $this->from('/pos')
            ->post(route('print.preview'), [
                'data_source_type' => 'unknown',
                'data_source_id' => 1,
            ])
            ->assertRedirect('/pos')
            ->assertSessionHasErrors('data_source_type');
    }

    /**
     * Sale (or layaway) with a customer, ready to receive items and payments.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function sale(array $attributes = []): Transaction
    {
        $customer = Customer::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Ana Ramírez',
            'phone' => '4771112233',
        ]);

        return Transaction::factory()->create(array_merge([
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'customer_id' => $customer->id,
            'status' => TransactionStatus::COMPLETED,
            'channel' => TransactionChannel::POS,
            'folio' => 'V-001',
            'subtotal' => 270,
            'total_discount' => 0,
            'total_tax' => 0,
            'shipping_cost' => 0,
        ], $attributes));
    }

    private function line(Transaction $transaction, string $description, float $quantity, float $unitPrice): void
    {
        TransactionItem::create([
            'transaction_id' => $transaction->id,
            'itemable_type' => Product::class,
            'itemable_id' => Product::factory()->create(['branch_id' => $this->branch->id])->id,
            'description' => $description,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'line_total' => $quantity * $unitPrice,
        ]);
    }

    private function payment(Transaction $transaction, PaymentMethod $method, float $amount): void
    {
        Payment::factory()->create([
            'transaction_id' => $transaction->id,
            'amount' => $amount,
            'payment_method' => $method,
            'status' => PaymentStatus::COMPLETED,
        ]);
    }
}
