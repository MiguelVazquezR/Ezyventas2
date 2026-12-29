<?php

namespace Tests\Feature;

use App\Enums\TemplateContextType;
use App\Enums\TemplateType;
use App\Services\GiftCards\GiftCardDesignService;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\PrintTemplate;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\ServiceOrder;
use App\Models\SubscriptionVersion;
use App\Models\Transaction;
use App\Models\TransactionItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use App\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Inertia\Testing\AssertableInertia as Assert;

class PrintTemplateControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Branch $branch;
    private $subscription;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Crear datos base (Sucursal y Usuario)
        $this->branch = Branch::factory()->create();
        $this->user = User::factory()->create(['branch_id' => $this->branch->id]);
        $this->subscription = $this->branch->subscription;

        // 2. Configurar Suscripción Activa (Bypass de Middleware)
        $this->subscription->update(['onboarding_completed_at' => now()]);
        
        $version = SubscriptionVersion::create([
            'subscription_id' => $this->subscription->id,
            'start_date' => Carbon::yesterday(),
            'end_date' => Carbon::tomorrow(),
        ]);

        // 3. Configurar Permisos (Spatie)
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        
        // Crear todos los permisos necesarios
        $permissions = [
            'settings.templates.access',
            'settings.templates.create',
            'settings.templates.edit',
            'settings.templates.delete',
        ];

        foreach ($permissions as $p) {
            Permission::create(['name' => $p, 'module' => 'settings']);
        }

        $role = Role::create(['name' => 'Admin', 'branch_id' => $this->branch->id]);
        $role->givePermissionTo($permissions);
        $this->user->assignRole($role);

        // 4. Autenticar
        $this->actingAs($this->user);
    }

    #[Test]
    public function it_can_list_print_templates(): void
    {
        // Arrange: Crear algunas plantillas
        PrintTemplate::factory()->count(3)->create([
            'subscription_id' => $this->subscription->id
        ]);

        // Act
        $response = $this->get(route('print-templates.index'));

        // Assert
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Template/Index')
            ->has('templates', 3)
        );
    }

    #[Test]
    public function it_can_show_create_page_for_quote_template(): void
    {
        // Act: Navegar a crear cotización
        $response = $this->get(route('print-templates.create', ['type' => 'cotizacion']));

        // Assert
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Template/CreateQuoteTemplate') // Verifica que cargue el componente correcto
        );
    }

    #[Test]
    public function it_stores_a_quote_template_successfully(): void
    {
        // Arrange: Payload para una cotización (Actualizado con context_type obligatorio)
        $payload = [
            'name' => 'Cotización Corporativa A4',
            'type' => TemplateType::QUOTE->value,
            'context_type' => TemplateContextType::QUOTE->value, // REQUERIDO POR EL CONTROLADOR ACTUAL
            'branch_ids' => [$this->branch->id],
            'content' => [
                'config' => [
                    'pageSize' => 'a4',
                    'margins' => '2.5cm'
                ],
                'elements' => [
                    ['type' => 'text', 'data' => ['content' => 'Hola Mundo']]
                ]
            ]
        ];

        // Act
        $response = $this->post(route('print-templates.store'), $payload);

        // Assert
        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('print-templates.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('print_templates', [
            'name' => 'Cotización Corporativa A4',
            'type' => TemplateType::QUOTE->value,
            'context_type' => TemplateContextType::QUOTE->value,
            'subscription_id' => $this->subscription->id
        ]);
    }

    #[Test]
    public function it_stores_a_ticket_template_successfully(): void
    {
        // Arrange: Payload para un ticket (Actualizado con context_type obligatorio)
        $payload = [
            'name' => 'Ticket Venta 80mm',
            'type' => TemplateType::SALE_TICKET->value,
            'context_type' => TemplateContextType::TRANSACTION->value,
            'branch_ids' => [$this->branch->id],
            'content' => [
                'config' => ['paperWidth' => '80mm'],
                'elements' => [
                    ['type' => 'text', 'data' => ['text' => 'Folio: {{folio}}']] 
                ]
            ]
        ];

        // Act
        $response = $this->post(route('print-templates.store'), $payload);

        // Assert
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('print_templates', [
            'name' => 'Ticket Venta 80mm',
            'type' => TemplateType::SALE_TICKET->value,
            'context_type' => TemplateContextType::TRANSACTION->value,
        ]);
    }

    #[Test]
    public function it_updates_a_template_successfully(): void
    {
        $template = PrintTemplate::factory()->create([
            'subscription_id' => $this->subscription->id,
            'name' => 'Viejo Nombre'
        ]);

        // Payload válido y completo para evitar errores de validación
        $payload = [
            'name' => 'Nuevo Nombre Actualizado',
            'type' => $template->type->value,
            'context_type' => TemplateContextType::GENERAL->value, // Requerido
            'branch_ids' => [$this->branch->id],
            'content' => [
                'config' => ['paperWidth' => '80mm'], 
                'elements' => [
                    ['type' => 'text', 'data' => ['text' => 'Updated']]
                ]
            ]
        ];

        $response = $this->put(route('print-templates.update', $template), $payload);

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('print-templates.index'));
        $this->assertEquals('Nuevo Nombre Actualizado', $template->fresh()->name);
    }

    #[Test]
    public function it_prevents_creating_template_if_limit_reached(): void
    {
        $version = $this->subscription->versions()->latest('start_date')->first();
        
        $version->items()->create([
            'item_key' => 'limit_print_templates',
            'item_type' => 'user_limit', 
            'name' => 'Plantillas personalizadas',
            'unit_price' => 7.5,
            'quantity' => 1,
            'price' => 0 
        ]);

        PrintTemplate::factory()->create(['subscription_id' => $this->subscription->id]);

        $payload = [
            'name' => 'Plantilla Excedente',
            'type' => TemplateType::SALE_TICKET->value,
            'context_type' => TemplateContextType::POS->value, // Requerido
            'branch_ids' => [$this->branch->id],
            'content' => [
                'config' => ['paperWidth' => '80mm'],
                'elements' => []
            ]
        ];

        $response = $this->post(route('print-templates.store'), $payload);

        $response->assertSessionHasErrors(['limit']);
        $this->assertDatabaseMissing('print_templates', ['name' => 'Plantilla Excedente']);
    }

    #[Test]
    public function it_can_upload_an_image_for_template(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('logo.jpg');

        // Act
        $response = $this->post(route('print-templates.media.store'), [
            'image' => $file
        ]);

        // Assert
        $response->assertOk();
        $response->assertJsonStructure(['id', 'url', 'name']);
        
        // Verificar que se guardó en la colección correcta
        $this->assertCount(1, $this->subscription->getMedia('template-images'));
    }

    #[Test]
    public function it_can_delete_an_image_of_the_gallery(): void
    {
        Storage::fake('public');
        $media = $this->subscription
            ->addMedia(UploadedFile::fake()->image('logo.jpg'))
            ->toMediaCollection('template-images');

        // Act
        $response = $this->delete(route('print-templates.media.destroy', $media->id));

        // Assert
        $response->assertOk();
        $response->assertJson(['deleted' => $media->id]);
        $this->assertCount(0, $this->subscription->fresh()->getMedia('template-images'));
    }

    #[Test]
    public function it_cannot_delete_an_image_of_another_subscription(): void
    {
        Storage::fake('public');
        $otherBranch = Branch::factory()->create();
        $media = $otherBranch->subscription
            ->addMedia(UploadedFile::fake()->image('logo.jpg'))
            ->toMediaCollection('template-images');

        // Act
        $response = $this->delete(route('print-templates.media.destroy', $media->id));

        // Assert
        $response->assertNotFound();
        $this->assertModelExists($media);
    }

    #[Test]
    public function it_cannot_delete_template_from_another_subscription(): void
    {
        // Arrange: Crear plantilla de OTRA suscripción
        $otherBranch = Branch::factory()->create();
        $otherTemplate = PrintTemplate::factory()->create([
            'subscription_id' => $otherBranch->subscription_id
        ]);

        // Act
        $response = $this->delete(route('print-templates.destroy', $otherTemplate));

        // Assert
        $response->assertForbidden(); // 403
        $this->assertModelExists($otherTemplate);
    }

    #[Test]
    public function it_offers_the_logo_of_the_subscription_in_the_gallery_of_the_editor(): void
    {
        Storage::fake('public');

        $this->subscription
            ->addMedia(UploadedFile::fake()->image('logo.png'))
            ->toMediaCollection('logo');

        $this->subscription
            ->addMedia(UploadedFile::fake()->image('galeria.png'))
            ->toMediaCollection('template-images');

        $response = $this->get(route('print-templates.create', ['type' => 'etiqueta']));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Template/CreateLabel')
            // The logo registered in the subscription comes first and carries no
            // id: it is managed on /subscription, not in the editor.
            ->has('templateImages', 2)
            ->where('templateImages.0.id', null)
            ->where('templateImages.0.name', 'Logo del negocio')
            ->where('templateImages.0.is_business_logo', true)
            ->where('templateImages.0.url', fn ($url) => is_string($url) && str_contains($url, 'logo.png'))
            ->where('templateImages.1.name', 'galeria')
            ->where('templateImages.1.is_business_logo', false)
            ->where('templateImages.1.url', fn ($url) => is_string($url) && str_contains($url, 'galeria.png'))
        );
    }

    #[Test]
    public function it_offers_only_the_gallery_when_the_subscription_has_no_logo(): void
    {
        Storage::fake('public');

        $this->subscription
            ->addMedia(UploadedFile::fake()->image('galeria.png'))
            ->toMediaCollection('template-images');

        $response = $this->get(route('print-templates.create', ['type' => 'ticket_venta']));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Template/CreateTicket')
            ->has('templateImages', 1)
            ->where('templateImages.0.is_business_logo', false)
        );
    }

    // --- NUEVAS PRUEBAS AÑADIDAS PARA COBERTURA AL 100% ---

    #[Test]
    public function it_denies_access_without_permissions(): void
    {
        // Quitamos los permisos
        $this->user->roles()->detach();

        // El middleware debería interceptarlo
        $response = $this->get(route('print-templates.index'));
        
        $response->assertForbidden(); 
    }

    #[Test]
    public function it_renders_the_edit_template_page(): void
    {
        $template = PrintTemplate::factory()->create([
            'subscription_id' => $this->subscription->id,
            'type' => TemplateType::SALE_TICKET->value,
            'context_type' => TemplateContextType::POS->value,
        ]);

        $response = $this->get(route('print-templates.edit', $template));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Template/CreateTicket') // Para Sale Ticket redirige a CreateTicket
                ->has('template')
            );
    }

    #[Test]
    public function it_previews_the_variables_of_the_business_with_its_real_data(): void
    {
        $this->subscription->update([
            'commercial_name' => 'Abarrotes Don Pepe',
            'business_name' => 'Comercial Don Pepe SA de CV',
            'contact_phone' => '477 000 1111',
            'address' => ['street' => 'Calle Hidalgo 12', 'city' => 'León'],
        ]);

        $this->branch->update([
            'name' => 'Sucursal Norte',
            'contact_phone' => '477 000 2222',
            'address' => ['street' => 'Av. Norte 5', 'city' => 'León'],
        ]);

        $response = $this->get(route('print-templates.create', ['type' => 'cotizacion']));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Template/CreateQuoteTemplate')
            // The keys are the placeholders without braces, so they are read as one map.
            ->where('previewData.values', fn ($values) => $values['negocio.nombre'] === 'Abarrotes Don Pepe'
                && $values['negocio.razon_social'] === 'Comercial Don Pepe SA de CV'
                && $values['negocio.direccion'] === 'Calle Hidalgo 12, León'
                && $values['negocio.telefono'] === '477 000 1111'
                && $values['empresa.nombre'] === 'Abarrotes Don Pepe'
                && $values['sucursal.nombre'] === 'Sucursal Norte'
                && $values['sucursal.direccion'] === 'Av. Norte 5, León'
                && $values['sucursal.telefono'] === '477 000 2222')
            // The branch has no quote yet, so the preview falls back to its sample table.
            ->where('previewData.items', [])
        );
    }

    #[Test]
    public function it_previews_the_last_sale_of_the_branch_with_its_customer_and_products(): void
    {
        $customer = Customer::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Juan Pérez',
            'phone' => '477 555 0000',
        ]);
        Product::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Coca-Cola 600 ml',
            'selling_price' => 18,
        ]);
        $sale = Transaction::factory()->create([
            'branch_id' => $this->branch->id,
            'customer_id' => $customer->id,
            'user_id' => $this->user->id,
            'cash_register_session_id' => null,
            'folio' => 'TK-000184',
            'subtotal' => 36,
            'total_discount' => 0,
            'total_tax' => 0,
        ]);
        TransactionItem::create([
            'transaction_id' => $sale->id,
            'description' => 'Coca-Cola 600 ml',
            'quantity' => 2,
            'unit_price' => 18,
            'line_total' => 36,
        ]);

        $response = $this->get(route('print-templates.create', ['type' => 'ticket_venta']));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Template/CreateTicket')
            ->where('previewData.values', fn ($values) => $values['v.folio'] === 'TK-000184'
                && $values['cliente.nombre'] === 'Juan Pérez'
                && $values['vendedor.nombre'] === $this->user->name
                && $values['p.nombre'] === 'Coca-Cola 600 ml'
                && $values['p.precio'] === '18.00')
            ->where('previewData.items', [
                ['quantity' => 2, 'description' => 'Coca-Cola 600 ml', 'lineTotal' => 36],
            ])
        );
    }

    #[Test]
    public function it_previews_the_last_product_of_the_branch_when_it_has_no_sale(): void
    {
        Product::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Sabritas Original 45 g',
            'selling_price' => 18.5,
        ]);

        $response = $this->get(route('print-templates.create', ['type' => 'etiqueta']));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Template/CreateLabel')
            ->where('previewData.values', fn ($values) => $values['p.nombre'] === 'Sabritas Original 45 g')
            ->where('previewData.items', [
                ['quantity' => 1, 'description' => 'Sabritas Original 45 g', 'lineTotal' => 18.5],
            ])
        );
    }

    #[Test]
    public function it_previews_the_last_quote_with_the_format_of_the_html_view(): void
    {
        $customer = Customer::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'María López',
        ]);
        $product = Product::factory()->create([
            'branch_id' => $this->branch->id,
            'name' => 'Coca-Cola 600 ml',
        ]);
        $quote = Quote::factory()->create([
            'branch_id' => $this->branch->id,
            'customer_id' => $customer->id,
            'user_id' => $this->user->id,
            'folio' => 'COT-000245',
            'subtotal' => 184.5,
            'total_discount' => 0,
            'total_tax' => 29.52,
            'total_amount' => 214.02,
            'expiry_date' => Carbon::parse('2026-12-22'),
            'created_at' => Carbon::parse('2026-12-08 16:05:00'),
        ]);
        QuoteItem::create([
            'quote_id' => $quote->id,
            'itemable_type' => Product::class,
            'itemable_id' => $product->id,
            'description' => 'Coca-Cola 600 ml',
            'quantity' => 2,
            'unit_price' => 92.25,
            'line_total' => 184.5,
        ]);

        $response = $this->get(route('print-templates.create', ['type' => 'cotizacion']));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Template/CreateQuoteTemplate')
            ->where('previewData.values', fn ($values) => $values['cotizacion.folio'] === 'COT-000245'
                && $values['cotizacion.fecha_creacion'] === '8 de diciembre de 2026'
                && $values['cotizacion.fecha_vencimiento'] === '22 de diciembre de 2026'
                && $values['cotizacion.subtotal'] === '$184.50'
                && $values['cotizacion.impuestos'] === '$29.52'
                && $values['cotizacion.total'] === '$214.02'
                && $values['cliente.nombre'] === 'María López')
            ->where('previewData.items', [
                ['quantity' => 2, 'description' => 'Coca-Cola 600 ml', 'lineTotal' => 184.5],
            ])
        );
    }

    #[Test]
    public function it_previews_the_last_service_order_with_the_format_of_each_document(): void
    {
        ServiceOrder::factory()->create([
            'branch_id' => $this->branch->id,
            'user_id' => $this->user->id,
            'folio' => 'OS-000912',
            'received_at' => Carbon::parse('2026-12-05 10:20:00'),
            'promised_at' => Carbon::parse('2026-12-12 12:00:00'),
            'item_description' => 'Laptop Lenovo IdeaPad 3',
            'technician_diagnosis' => 'Fuente de poder dañada.',
            'subtotal' => 850,
            'discount_amount' => 0,
            'final_total' => 986,
        ]);

        // The HTML view of the service receipt writes $1,234.00 and long dates.
        $this->get(route('print-templates.create', ['type' => 'recibo_servicio']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Template/CreateQuoteTemplate')
                ->where('previewData.values', fn ($values) => $values['os.folio'] === 'OS-000912'
                    && $values['os.fecha_recepcion'] === '5 de diciembre de 2026'
                    && $values['os.hora_recepcion'] === '10:20'
                    && $values['os.total'] === '$986.00'
                    && $values['os.diagnostico'] === 'Fuente de poder dañada.')
            );

        // The thermal ticket writes the format of the encoder.
        $this->get(route('print-templates.create', ['type' => 'ticket_venta']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Template/CreateTicket')
                ->where('previewData.values', fn ($values) => $values['os.folio'] === 'OS-000912'
                    && $values['os.fecha_recepcion'] === '05/12/2026'
                    && $values['os.total'] === '986.00'
                    && $values['os.diagnostico'] === 'Fuente de poder dañada.')
            );
    }

    #[Test]
    public function it_toggles_the_default_status_of_a_template(): void
    {
        $template = PrintTemplate::factory()->create([
            'subscription_id' => $this->subscription->id,
            'is_default' => false,
        ]);

        // Asumiendo que la ruta se llame 'print-templates.toggle-default'
        // NOTA: Si le pusiste otro nombre en tu archivo web.php, ajusta el nombre del route().
        $response = $this->patch(route('print-templates.toggle-default', $template));
        
        $response->assertRedirect();
        $this->assertTrue($template->fresh()->is_default);

        // Volvemos a probar para asegurar que hace el toggle inverso
        $this->patch(route('print-templates.toggle-default', $template));
        $this->assertFalse($template->fresh()->is_default);
    }

    #[Test]
    public function it_cannot_edit_or_update_template_from_another_subscription(): void
    {
        // Arrange: Crear plantilla de OTRA suscripción
        $otherBranch = Branch::factory()->create();
        $otherTemplate = PrintTemplate::factory()->create([
            'subscription_id' => $otherBranch->subscription_id
        ]);

        // Intento de Ver vista de Edición
        $responseEdit = $this->get(route('print-templates.edit', $otherTemplate));
        $responseEdit->assertForbidden(); // 403

        // Intento de Actualizar
        $payload = [
            'name' => 'Hack Attempt',
            'type' => TemplateType::SALE_TICKET->value,
            'context_type' => TemplateContextType::POS->value,
            'content' => ['config' => [], 'elements' => []],
            'branch_ids' => [$this->branch->id],
        ];

        $responseUpdate = $this->put(route('print-templates.update', $otherTemplate), $payload);
        $responseUpdate->assertForbidden(); // 403
    }

    // --- Varios módulos por plantilla (punto de venta + historial de ventas) ---

    #[Test]
    public function it_stores_one_template_for_several_modules(): void
    {
        // Arrange: el mismo ticket se imprime al cobrar y al reimprimir.
        $payload = [
            'name' => 'Ticket de venta y reimpresión',
            'type' => TemplateType::SALE_TICKET->value,
            'context_types' => [
                TemplateContextType::POS->value,
                TemplateContextType::TRANSACTION->value,
            ],
            'branch_ids' => [$this->branch->id],
            'content' => ['config' => ['paperWidth' => '80mm'], 'elements' => [['type' => 'text']]],
        ];

        // Act
        $response = $this->post(route('print-templates.store'), $payload);

        // Assert
        $response->assertRedirect(route('print-templates.index'));

        $template = PrintTemplate::where('name', 'Ticket de venta y reimpresión')->firstOrFail();

        $this->assertSame(
            [TemplateContextType::POS->value, TemplateContextType::TRANSACTION->value],
            $template->contexts(),
        );
        // El contexto principal copia el primer módulo: la app móvil lee uno solo.
        $this->assertSame(TemplateContextType::POS->value, $template->context_type);

        $this->assertTrue(
            $this->branch->printTemplates()->forContexts(TemplateContextType::POS)->whereKey($template->id)->exists(),
        );
        $this->assertTrue(
            $this->branch->printTemplates()
                ->forContexts(TemplateContextType::TRANSACTION)
                ->whereKey($template->id)
                ->exists(),
        );
        $this->assertFalse(
            $this->branch->printTemplates()
                ->forContexts(TemplateContextType::CUSTOMER)
                ->whereKey($template->id)
                ->exists(),
        );
    }

    #[Test]
    public function it_updates_the_modules_of_a_template(): void
    {
        // Arrange: una plantilla que solo vivía en el punto de venta.
        $template = PrintTemplate::factory()->create([
            'subscription_id' => $this->subscription->id,
            'type' => TemplateType::SALE_TICKET->value,
            'context_type' => TemplateContextType::POS->value,
        ]);
        $template->branches()->attach($this->branch->id);

        // Act: se comparte con historial de ventas y clientes.
        $response = $this->put(route('print-templates.update', $template), [
            'name' => 'Ticket compartido',
            'type' => TemplateType::SALE_TICKET->value,
            'context_types' => [
                TemplateContextType::TRANSACTION->value,
                TemplateContextType::CUSTOMER->value,
            ],
            'content' => ['config' => ['paperWidth' => '80mm'], 'elements' => [['type' => 'text']]],
            'branch_ids' => [$this->branch->id],
        ]);

        // Assert
        $response->assertRedirect(route('print-templates.index'));

        $template->refresh();
        $this->assertSame(
            [TemplateContextType::TRANSACTION->value, TemplateContextType::CUSTOMER->value],
            $template->contexts(),
        );
        $this->assertSame(TemplateContextType::TRANSACTION->value, $template->context_type);
    }

    #[Test]
    public function it_requires_at_least_one_module(): void
    {
        // Arrange: sin módulos no se sabe en qué botón de imprimir aparece.
        $payload = [
            'name' => 'Plantilla sin módulo',
            'type' => TemplateType::SALE_TICKET->value,
            'branch_ids' => [$this->branch->id],
            'content' => ['config' => ['paperWidth' => '80mm'], 'elements' => [['type' => 'text']]],
        ];

        // Act
        $response = $this->post(route('print-templates.store'), $payload);

        // Assert
        $response->assertSessionHasErrors(['context_types', 'context_type']);
        $this->assertDatabaseMissing('print_templates', ['name' => 'Plantilla sin módulo']);
    }

    #[Test]
    public function it_keeps_printing_a_legacy_template_with_a_single_context(): void
    {
        // Arrange: fila creada antes de existir la lista de módulos, así que la
        // columna nueva está vacía y solo hay un contexto.
        $templateId = DB::table('print_templates')->insertGetId([
            'subscription_id' => $this->subscription->id,
            'name' => 'Ticket heredado',
            'type' => TemplateType::SALE_TICKET->value,
            'context_type' => TemplateContextType::TRANSACTION->value,
            'context_types' => null,
            'content' => json_encode(['config' => [], 'elements' => []]),
            'is_default' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->branch->printTemplates()->attach($templateId);

        // Assert
        $this->assertSame(
            [TemplateContextType::TRANSACTION->value],
            PrintTemplate::findOrFail($templateId)->contexts(),
        );
        $this->assertTrue(
            $this->branch->printTemplates()
                ->forContexts(TemplateContextType::TRANSACTION, TemplateContextType::GENERAL)
                ->whereKey($templateId)
                ->exists(),
        );
        $this->assertFalse(
            $this->branch->printTemplates()
                ->forContexts(TemplateContextType::POS, TemplateContextType::GENERAL)
                ->whereKey($templateId)
                ->exists(),
        );
    }

    // --- Gift card: the artwork the point of sale paints while selling ---

    /**
     * Payload of a gift card design, with the pieces a test wants to change.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function giftCardPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Tarjeta de regalo de temporada',
            'type' => TemplateType::GIFT_CARD->value,
            'context_types' => [TemplateContextType::GIFT_CARD->value],
            'branch_ids' => [$this->branch->id],
            'content' => [
                'config' => [
                    'from' => '#DB2777',
                    'to' => '#F472B6',
                    'accent' => '#FBCFE8',
                    'ornament' => 'sparkles',
                    'pattern' => 'gift_box',
                ],
                'elements' => [],
            ],
        ], $overrides);
    }

    #[Test]
    public function it_shows_the_gift_card_editor(): void
    {
        $response = $this->get(route('print-templates.create', ['type' => TemplateType::GIFT_CARD->value]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Template/CreateGiftCard')
            ->where('templateType', TemplateType::GIFT_CARD->value)
            ->has('previewBusiness')
        );
    }

    #[Test]
    public function it_stores_a_gift_card_design(): void
    {
        $response = $this->post(route('print-templates.store'), $this->giftCardPayload());

        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('print-templates.index'));

        $template = PrintTemplate::where('name', 'Tarjeta de regalo de temporada')->firstOrFail();

        // The design is stored normalized and with nothing to print: the card is
        // painted by the terminal, not by a print layout.
        $this->assertSame([
            'from' => '#DB2777',
            'to' => '#F472B6',
            'accent' => '#FBCFE8',
            'ornament' => 'sparkles',
            'pattern' => 'gift_box',
        ], $template->content['config']);
        $this->assertSame([], $template->content['elements']);

        // The module is forced: a gift card belongs to the point of sale only.
        $this->assertSame([TemplateContextType::GIFT_CARD->value], $template->contexts());
        $this->assertSame(TemplateContextType::GIFT_CARD->value, $template->context_type);
    }

    #[Test]
    public function it_keeps_a_single_gift_card_per_business(): void
    {
        $this->post(route('print-templates.store'), $this->giftCardPayload())->assertSessionHasNoErrors();

        // A second design would never be painted, so the store rejects it.
        $response = $this->post(route('print-templates.store'), $this->giftCardPayload([
            'name' => 'Otra tarjeta',
        ]));

        $response->assertSessionHasErrors('type');
        $this->assertSame(1, $this->subscription->printTemplates()
            ->where('type', TemplateType::GIFT_CARD)
            ->count());

        // Asking for a new one opens the editor of the design that already exists.
        $existing = $this->subscription->printTemplates()
            ->where('type', TemplateType::GIFT_CARD)
            ->firstOrFail();

        $this->get(route('print-templates.create', ['type' => TemplateType::GIFT_CARD->value]))
            ->assertRedirect(route('print-templates.edit', $existing));
    }

    #[Test]
    public function it_rejects_a_gift_card_with_an_invalid_color(): void
    {
        $response = $this->post(route('print-templates.store'), $this->giftCardPayload([
            'content' => ['config' => ['from' => 'naranja']],
        ]));

        $response->assertSessionHasErrors('content.config.from');
        $this->assertSame(0, $this->subscription->printTemplates()->count());
    }

    #[Test]
    public function it_rejects_a_gift_card_with_an_unknown_ornament_or_pattern(): void
    {
        $response = $this->post(route('print-templates.store'), $this->giftCardPayload([
            'content' => ['config' => ['ornament' => 'unicornio', 'pattern' => 'arcoiris']],
        ]));

        $response->assertSessionHasErrors(['content.config.ornament', 'content.config.pattern']);
    }

    #[Test]
    public function it_updates_the_gift_card_design(): void
    {
        $this->post(route('print-templates.store'), $this->giftCardPayload())->assertSessionHasNoErrors();

        $template = $this->subscription->printTemplates()
            ->where('type', TemplateType::GIFT_CARD)
            ->firstOrFail();

        $response = $this->put(route('print-templates.update', $template), $this->giftCardPayload([
            'name' => 'Tarjeta de regalo de aniversario',
            'content' => ['config' => ['ornament' => 'none', 'pattern' => 'confetti']],
        ]));

        // Saving the same design again is never a duplicate.
        $response->assertSessionHasNoErrors();
        $response->assertRedirect(route('print-templates.index'));

        $template->refresh();

        $this->assertSame('Tarjeta de regalo de aniversario', $template->name);
        $this->assertSame('none', $template->content['config']['ornament']);
        $this->assertSame('confetti', $template->content['config']['pattern']);
    }

    #[Test]
    public function the_point_of_sale_paints_the_gift_card_design_of_the_business(): void
    {
        $this->post(route('print-templates.store'), $this->giftCardPayload())->assertSessionHasNoErrors();

        // The terminal reads the design from the template of the business.
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->user->givePermissionTo(Permission::create(['name' => 'pos.access', 'module' => 'pos']));

        $response = $this->get(route('pos.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->where('giftCardDesign.from', '#DB2777')
            ->where('giftCardDesign.ornament', 'sparkles')
            ->where('giftCardDesign.pattern', 'gift_box')
        );
    }

}