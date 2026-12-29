<?php

namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Enums\TemplateContextType;
use App\Enums\TemplateType;
use App\Models\Branch;
use App\Models\PrintTemplate;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Demo\DemoDataSeederService;
use App\Services\GiftCards\GiftCardDesignService;
use App\Services\PrintEncoderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Default print templates of a fresh account: the label the merchant prints
 * from the catalog and the ticket handed over for a service order.
 */
class DemoPrintTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
        $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

        app(DemoDataSeederService::class)->seed($this->branch);
    }

    /** The seeded template with the given name. */
    private function template(string $name): PrintTemplate
    {
        return PrintTemplate::query()->where('name', $name)->firstOrFail();
    }

    #[Test]
    public function product_label_seeds_the_barcode_name_and_price_positions(): void
    {
        $label = $this->template('Etiqueta de producto');

        $this->assertSame(TemplateType::LABEL, $label->type);
        $this->assertSame([TemplateContextType::PRODUCT->value], $label->contexts());
        $this->assertTrue($label->branches()->whereKey($this->branch->id)->exists());

        $elements = collect($label->content['elements']);

        $barcode = $elements->firstWhere('type', 'barcode');

        $this->assertSame('{{p.codigo_barras}}', $barcode['data']['value']);
        $this->assertSame(2, $barcode['data']['x']);
        $this->assertSame(3, $barcode['data']['y']);
        $this->assertSame(40, $barcode['data']['height']);

        $texts = $elements->where('type', 'text')->values();

        $this->assertSame('{{p.nombre}}', $texts[0]['data']['value']);
        $this->assertSame(2, $texts[0]['data']['x']);
        $this->assertSame(10, $texts[0]['data']['y']);

        $this->assertSame('${{p.precio}}', $texts[1]['data']['value']);
        $this->assertSame(2, $texts[1]['data']['x']);
        $this->assertSame(14, $texts[1]['data']['y']);
    }

    #[Test]
    public function product_label_is_encoded_in_dots_at_the_seeded_positions(): void
    {
        $label = $this->template('Etiqueta de producto');

        $product = Product::factory()->create([
            'branch_id' => $this->branch->id,
            'sku' => 'LBL-001',
            'selling_price' => 99.00,
        ]);

        $operations = PrintEncoderService::encode($label, $product);

        $this->assertNotEmpty($operations);

        $tspl = $operations[0]['argumentos'][0];

        // 2 mm, 3 mm, 10 mm and 14 mm at the 203 dpi of the template.
        $this->assertMatchesRegularExpression('/BARCODE 15\.98\d*,23\.97\d*,"128",40,1,0,2,2,"LBL-001"/', $tspl);
        $this->assertMatchesRegularExpression('/TEXT 15\.98\d*,79\.92\d*,"2",0,1,1,"/', $tspl);
        $this->assertMatchesRegularExpression('/TEXT 15\.98\d*,111\.\d+,"3",0,1,1,"\$99\.00"/', $tspl);
    }

    #[Test]
    public function service_orders_get_a_ticket_instead_of_a_label(): void
    {
        $this->assertDatabaseMissing('print_templates', ['name' => 'Etiqueta de orden de servicio']);

        $ticket = $this->template('Ticket de orden de servicio');

        $this->assertSame(TemplateType::SALE_TICKET, $ticket->type);
        $this->assertSame([TemplateContextType::SERVICE_ORDER->value], $ticket->contexts());
        $this->assertSame('80mm', $ticket->content['config']['paperWidth']);

        $texts = collect($ticket->content['elements'])
            ->where('type', 'text')
            ->pluck('data.text')
            ->all();

        $this->assertContains('Orden de servicio', $texts);
        $this->assertContains('Folio: {{os.folio}}', $texts);
        $this->assertContains('Equipo: {{os.item_description}}', $texts);
        $this->assertContains('Conserve este ticket para recoger su equipo.', $texts);
    }

    #[Test]
    public function service_order_ticket_prints_the_folio_and_the_customer(): void
    {
        $ticket = $this->template('Ticket de orden de servicio');

        $serviceOrder = ServiceOrder::factory()->create([
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'folio' => 'OS-001',
            'customer_name' => 'Ana Torres',
            'customer_phone' => '477 111 2233',
            'item_description' => 'iPhone 13',
            'reported_problems' => 'No enciende',
            'final_total' => 850.00,
            'promised_at' => now()->addDays(3),
        ]);

        $operations = PrintEncoderService::encode($ticket, $serviceOrder);

        $this->assertSame('TextoSegunPaginaDeCodigos', $operations[0]['nombre']);

        $receipt = $operations[0]['argumentos'][2];

        $this->assertStringContainsString('Orden de servicio', $receipt);
        $this->assertStringContainsString('Folio: OS-001', $receipt);
        $this->assertStringContainsString('Cliente: Ana Torres', $receipt);
        $this->assertStringContainsString('Equipo: iPhone 13', $receipt);
        $this->assertStringContainsString('Total del servicio: 850.00', $receipt);
        $this->assertStringNotContainsString('{{', $receipt);
    }

    #[Test]
    public function the_gift_card_seeds_the_default_design_of_the_point_of_sale(): void
    {
        $card = $this->template('Tarjeta de regalo');

        $this->assertSame(TemplateType::GIFT_CARD, $card->type);
        $this->assertSame([TemplateContextType::GIFT_CARD->value], $card->contexts());
        $this->assertSame(GiftCardDesignService::DEFAULT_DESIGN, $card->content['config']);
        $this->assertSame([], $card->content['elements']);

        // The terminal paints the design of the business without waiting for the
        // merchant to customize it.
        $this->assertSame(
            GiftCardDesignService::DEFAULT_DESIGN,
            app(GiftCardDesignService::class)->forSubscription($this->branch->subscription),
        );
    }

    #[Test]
    public function a_fresh_account_receives_every_default_template(): void
    {
        // The trial limit of templates and the seeded templates grow together:
        // a seeded account must never arrive with its limit already reached.
        $seeded = PrintTemplate::query()->where('is_demo', true)->count();

        $this->assertSame(6, $seeded);
        $this->assertSame($seeded, CreateNewUser::TRIAL_TEMPLATE_COUNT);
    }
}
