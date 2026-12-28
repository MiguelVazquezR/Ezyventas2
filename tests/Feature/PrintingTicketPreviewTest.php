<?php

namespace Tests\Feature;

use App\Enums\TransactionChannel;
use App\Enums\TransactionStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\PrintTemplate;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Api\V1\Concerns\BuildsMobileApiContext;
use Tests\TestCase;

/**
 * Covers POST /print/ticket-preview: the selected template with the variables of
 * the document already resolved, which is what the print modal draws on paper
 * and exports as text, image and PDF.
 */
class PrintingTicketPreviewTest extends TestCase
{
    use BuildsMobileApiContext;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMobileApiContext();
        $this->user = $this->ownerUser();
        $this->actingAs($this->user);
    }

    #[Test]
    public function it_returns_the_template_with_the_values_of_the_sale(): void
    {
        $sale = $this->sale(['folio' => 'V-001']);
        $this->line($sale, 'Filtro de aceite', 2, 135);

        $template = $this->template([
            ['type' => 'text', 'data' => ['text' => 'Folio: {{v.folio}}', 'align' => 'center']],
            ['type' => 'separator'],
            ['type' => 'sales_table'],
            ['type' => 'barcode', 'data' => ['value' => '{{v.folio}}', 'type' => 'CODE128', 'height' => 80]],
        ]);

        $this->postJson(route('print.ticket-preview'), [
            'template_id' => $template->id,
            'data_source_type' => 'pos',
            'data_source_id' => $sale->id,
        ])
            ->assertOk()
            ->assertJsonPath('template.id', $template->id)
            ->assertJsonPath('paper_width', '80mm')
            ->assertJsonPath('feed_lines', 0)
            ->assertJsonPath('elements.0.data.text', 'Folio: V-001')
            ->assertJsonPath('elements.1.type', 'separator')
            ->assertJsonPath('elements.3.data.value', 'V-001')
            ->assertJsonPath('items.0.description', 'Filtro de aceite')
            // The raw value of the item: the preview pads the very string the
            // encoder pads, so the printed table is the same one on screen.
            ->assertJsonPath('items.0.quantity', '2.000')
            ->assertJsonPath('items.0.lineTotal', 270);
    }

    #[Test]
    public function it_carries_the_roll_and_the_feed_lines_of_the_template(): void
    {
        $sale = $this->sale();

        $template = $this->template([['type' => 'text', 'data' => ['text' => 'Total']]], [
            'paperWidth' => '58mm',
            'feedLines' => 3,
        ]);

        $this->postJson(route('print.ticket-preview'), [
            'template_id' => $template->id,
            'data_source_type' => 'transaction',
            'data_source_id' => $sale->id,
        ])
            ->assertOk()
            ->assertJsonPath('paper_width', '58mm')
            ->assertJsonPath('feed_lines', 3);
    }

    #[Test]
    public function it_reports_the_variables_the_document_cannot_provide(): void
    {
        $sale = $this->sale(['folio' => 'V-001']);

        $template = $this->template([
            ['type' => 'text', 'data' => ['text' => 'Folio: {{v.folio}} / Orden: {{os.folio}}']],
            ['type' => 'text', 'data' => ['text' => 'Total: {{v.total}}']],
            ['type' => 'qr', 'data' => ['value' => '{{cotizacion.folio}}']],
        ]);

        $this->postJson(route('print.ticket-preview'), [
            'template_id' => $template->id,
            'data_source_type' => 'transaction',
            'data_source_id' => $sale->id,
        ])
            ->assertOk()
            // The paper keeps what the printer receives: the variable belongs to
            // another document, so it leaves no trace on the text.
            ->assertJsonPath('elements.0.data.text', 'Folio: V-001 / Orden: ')
            ->assertJsonPath('elements.0.data.missing', ['os.folio'])
            // A variable the document does provide is never flagged.
            ->assertJsonPath('elements.1.data.text', 'Total: 270.00')
            ->assertJsonMissingPath('elements.1.data.missing')
            // Symbols report the missing variable too, so the preview does not
            // draw a code that encodes raw braces.
            ->assertJsonPath('elements.2.data.missing', ['cotizacion.folio']);
    }

    #[Test]
    public function it_does_not_return_a_template_of_another_business(): void
    {
        $sale = $this->sale();
        $foreign = PrintTemplate::factory()->create();

        $this->postJson(route('print.ticket-preview'), [
            'template_id' => $foreign->id,
            'data_source_type' => 'pos',
            'data_source_id' => $sale->id,
        ])->assertForbidden();
    }

    #[Test]
    public function it_does_not_resolve_documents_of_another_business(): void
    {
        $foreignBranch = Branch::factory()->create();
        $foreignSale = Transaction::factory()->create([
            'branch_id' => $foreignBranch->id,
            'status' => TransactionStatus::COMPLETED,
            'channel' => TransactionChannel::POS,
            'folio' => 'V-999',
            'subtotal' => 100,
        ]);

        $template = $this->template([['type' => 'text', 'data' => ['text' => '{{v.folio}}']]]);

        $this->postJson(route('print.ticket-preview'), [
            'template_id' => $template->id,
            'data_source_type' => 'transaction',
            'data_source_id' => $foreignSale->id,
        ])->assertNotFound();
    }

    #[Test]
    public function it_validates_the_template_and_the_document(): void
    {
        // The web endpoints answer validation errors with a redirect (the JSON
        // error renderer only covers /api/*), so the sheet never draws a half
        // resolved ticket.
        $this->from('/pos')
            ->post(route('print.ticket-preview'), [
                'template_id' => 999,
                'data_source_type' => 'unknown',
                'data_source_id' => 0,
            ])
            ->assertRedirect('/pos')
            ->assertSessionHasErrors(['template_id', 'data_source_type', 'data_source_id']);
    }

    #[Test]
    public function it_requires_a_session(): void
    {
        auth()->logout();

        $this->post(route('print.ticket-preview'), [
            'template_id' => 1,
            'data_source_type' => 'pos',
            'data_source_id' => 1,
        ])->assertRedirect(route('login'));
    }

    /**
     * Ticket template of the business with the given elements.
     *
     * @param  array<int, array<string, mixed>>  $elements
     * @param  array<string, mixed>  $config
     */
    private function template(array $elements, array $config = []): PrintTemplate
    {
        return PrintTemplate::factory()->create([
            'subscription_id' => $this->subscription->id,
            'content' => [
                'config' => array_merge(['paperWidth' => '80mm'], $config),
                'elements' => $elements,
            ],
        ]);
    }

    /**
     * Sale with a customer, ready to receive items.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function sale(array $attributes = []): Transaction
    {
        $customer = Customer::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Ana Ramírez',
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
}
