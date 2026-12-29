<?php

namespace App\Services\Demo;

use App\Enums\TemplateContextType;
use App\Enums\TemplateType;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\PrintTemplate;
use App\Models\Product;
use App\Models\Service;
use App\Models\Subscription;
use App\Services\GiftCards\GiftCardDesignService;
use App\Support\ProductVariants\VariantImageKey;
use Illuminate\Support\Str;

/**
 * Builds the sample business a brand new account sees during the trial.
 *
 * Everything is created inside the main branch of the account that just signed
 * up and flagged as demo, so the teardown can remove it later without touching
 * a single row the merchant created. The catalog is deliberately small and
 * realistic: enough to sell, print and open a cash register on the first minute.
 */
class DemoDataSeederService
{
    /**
     * Photos of the sample catalog, shipped with the repository.
     */
    private const DEMO_IMAGES_DIRECTORY = 'images/demo';

    /**
     * Extensions tried, in order, when looking for the photo of a product.
     *
     * @var array<int, string>
     */
    private const DEMO_IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    /**
     * Products of the sample catalog. A product with `variants` is sold by
     * variant, the rest are simple products with stock in the main branch.
     *
     * `image` is the name of the photo in `public/images/demo` without the
     * extension, written in lowerCamelCase. The photo of a variant appends its
     * value after an underscore (`tazaDeCeramica_blanco`). A missing file is
     * skipped, so a stripped deployment still seeds the whole catalog.
     *
     * @var array<int, array<string, mixed>>
     */
    private const PRODUCTS = [
        [
            'name' => 'Café americano 12 oz',
            'image' => 'cafeAmericano',
            'description' => 'Café de grano recién preparado, vaso de 12 oz.',
            'sku' => 'DEMO-CAF-012',
            'selling_price' => 35.00,
            'cost_price' => 12.00,
            'measure_unit' => 'pz',
            'stock' => 40,
            'min_stock' => 10,
            'variants' => [],
        ],
        [
            'name' => 'Sándwich de pavo',
            'image' => 'sandwichDePavo',
            'description' => 'Pan artesanal con pavo, lechuga, jitomate y aderezo.',
            'sku' => 'DEMO-SAN-PAV',
            'selling_price' => 55.00,
            'cost_price' => 28.00,
            'measure_unit' => 'pz',
            'stock' => 18,
            'min_stock' => 6,
            'variants' => [],
        ],
        [
            'name' => 'Agua mineral 600 ml',
            'image' => 'aguaMineral',
            'description' => 'Botella de agua mineral natural de 600 ml.',
            'sku' => 'DEMO-AGU-600',
            'selling_price' => 18.00,
            'cost_price' => 8.50,
            'measure_unit' => 'pz',
            'stock' => 60,
            'min_stock' => 12,
            'variants' => [],
        ],
        [
            'name' => 'Galletas de avena',
            'image' => 'galletasDeAvena',
            'description' => 'Paquete de galletas de avena con pasas, 90 g.',
            'sku' => 'DEMO-GAL-AVE',
            'selling_price' => 22.50,
            'cost_price' => 11.00,
            'measure_unit' => 'pz',
            'stock' => 30,
            'min_stock' => 10,
            'variants' => [],
        ],
        [
            'name' => 'Playera básica',
            'image' => 'playeraBasica',
            'description' => 'Playera de algodón peinado, cuello redondo.',
            'sku' => 'DEMO-PLA-BAS',
            'selling_price' => 199.00,
            'cost_price' => 95.00,
            'measure_unit' => 'pz',
            'stock' => 0,
            'min_stock' => null,
            'variants' => [
                ['attributes' => ['Talla' => 'S'], 'sku_suffix' => 'S', 'price_modifier' => 0.00, 'stock' => 6],
                ['attributes' => ['Talla' => 'M'], 'sku_suffix' => 'M', 'price_modifier' => 0.00, 'stock' => 8],
                ['attributes' => ['Talla' => 'L'], 'sku_suffix' => 'L', 'price_modifier' => 20.00, 'stock' => 4],
            ],
        ],
        [
            'name' => 'Taza de cerámica',
            'image' => 'tazaDeCeramica',
            'description' => 'Taza de cerámica de 350 ml, apta para microondas.',
            'sku' => 'DEMO-TAZ-CER',
            'selling_price' => 149.00,
            'cost_price' => 68.00,
            'measure_unit' => 'pz',
            'stock' => 0,
            'min_stock' => null,
            'variants' => [
                ['attributes' => ['Color' => 'Blanco'], 'sku_suffix' => 'BLA', 'price_modifier' => 0.00, 'stock' => 5],
                ['attributes' => ['Color' => 'Negro'], 'sku_suffix' => 'NEG', 'price_modifier' => 0.00, 'stock' => 5],
            ],
        ],
    ];

    /**
     * Customers of the sample catalog. The email is generated per account
     * because the column is globally unique.
     *
     * @var array<int, array<string, mixed>>
     */
    private const CUSTOMERS = [
        [
            'name' => 'María Fernanda López',
            'phone' => '477 555 0198',
            'credit_limit' => 500.00,
        ],
        [
            'name' => 'Jorge Ramírez',
            'phone' => '477 555 0142',
            'credit_limit' => 0.00,
        ],
    ];

    /**
     * Services of the sample catalog, sold both from the service module and the
     * point of sale.
     *
     * @var array<int, array<string, mixed>>
     */
    private const SERVICES = [
        [
            'name' => 'Cambio de pantalla',
            'description' => 'Sustitución de pantalla con refacción incluida.',
            'base_price' => 850.00,
            'duration_estimate' => '1 a 2 horas',
        ],
        [
            'name' => 'Mantenimiento preventivo',
            'description' => 'Limpieza interna, cambio de pasta térmica y revisión general.',
            'base_price' => 450.00,
            'duration_estimate' => '45 minutos',
        ],
        [
            'name' => 'Diagnóstico a domicilio',
            'description' => 'Visita para revisar el equipo y entregar un presupuesto.',
            'base_price' => 250.00,
            'duration_estimate' => '30 minutos',
        ],
    ];

    /**
     * Creates the whole sample business of the given branch.
     */
    public function seed(Branch $branch): void
    {
        $subscription = $branch->subscription;

        $this->seedProducts($branch);
        $this->seedCustomers($branch, $subscription);
        $this->seedServices($branch);
        $this->seedCashRegister($branch);
        $this->seedPrintTemplates($branch, $subscription);
    }

    /**
     * Products, their stock in the branch and, when it has them, its variants.
     */
    private function seedProducts(Branch $branch): void
    {
        foreach (self::PRODUCTS as $definition) {
            $product = Product::create([
                'name' => $definition['name'],
                'description' => $definition['description'],
                'sku' => $definition['sku'],
                'selling_price' => $definition['selling_price'],
                'cost_price' => $definition['cost_price'],
                'branch_id' => $branch->id,
                'measure_unit' => $definition['measure_unit'],
                'currency' => 'MXN',
                'show_in_pos' => true,
                'show_online' => false,
                'requires_shipping' => false,
                'is_bulk' => false,
                'slug' => Str::slug($definition['name']).'-'.$branch->id,
                'is_demo' => true,
            ]);

            $product->branches()->sync([
                $branch->id => [
                    'current_stock' => $definition['stock'],
                    'reserved_stock' => 0,
                    'min_stock' => $definition['min_stock'],
                ],
            ]);

            foreach ($definition['variants'] as $variantDefinition) {
                $variant = $product->productAttributes()->create([
                    'attributes' => $variantDefinition['attributes'],
                    'sku_suffix' => $variantDefinition['sku_suffix'],
                    'selling_price_modifier' => $variantDefinition['price_modifier'],
                ]);

                $variant->branches()->sync([
                    $branch->id => [
                        'current_stock' => $variantDefinition['stock'],
                        'reserved_stock' => 0,
                    ],
                ]);
            }

            $this->seedProductImages($product, $definition);
        }
    }

    /**
     * Copies the demo photos of the product into its media collections, using
     * the same contract as the product form: the main photo goes to
     * `product-general-images` and the photo of each variant to
     * `product-variant-images` with the `variant_key` the catalog reader
     * resolves from the attributes.
     *
     * `preservingOriginal()` is not optional: without it MediaLibrary unlinks
     * the file it was handed, so the photos shipped with the repository would
     * be gone after the first account is seeded.
     *
     * @param  array<string, mixed>  $definition
     */
    private function seedProductImages(Product $product, array $definition): void
    {
        $variantImages = $this->variantImages($product, $definition);
        $generalImage = $this->demoImagePath((string) $definition['image']);

        // The mug is sold only by colour and ships no photo of its own, so its
        // first combination answers for the product until one is chosen.
        if ($generalImage === null && $variantImages !== []) {
            $generalImage = $variantImages[0]['path'];
        }

        if ($generalImage !== null) {
            $product->addMedia($generalImage)
                ->preservingOriginal()
                ->toMediaCollection('product-general-images');
        }

        foreach ($variantImages as $variantImage) {
            $product->addMedia($variantImage['path'])
                ->preservingOriginal()
                ->withCustomProperties(['variant_key' => $variantImage['key']])
                ->toMediaCollection('product-variant-images');
        }
    }

    /**
     * Photo of each variant that the repository ships, keyed the same way the
     * catalog reader looks it up.
     *
     * @param  array<string, mixed>  $definition
     * @return array<int, array{key: string, path: string}>
     */
    private function variantImages(Product $product, array $definition): array
    {
        $images = [];

        foreach ($product->productAttributes()->get() as $variant) {
            $attributes = (array) $variant->attributes;

            if ($attributes === []) {
                continue;
            }

            $path = $this->demoImagePath(
                $definition['image'].'_'.$this->variantImageSuffix($attributes)
            );

            if ($path === null) {
                continue;
            }

            $images[] = ['key' => VariantImageKey::make($attributes), 'path' => $path];
        }

        return $images;
    }

    /**
     * Part of the file name that identifies a variant: its values in
     * lowerCamelCase, joined by a hyphen when the variant combines attributes.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function variantImageSuffix(array $attributes): string
    {
        return implode('-', array_map(
            static fn (mixed $value): string => Str::camel((string) $value),
            array_values($attributes)
        ));
    }

    /**
     * Absolute path of a demo photo, or null when the repository does not ship
     * it: a missing image never prevents an account from being seeded.
     */
    private function demoImagePath(string $baseName): ?string
    {
        foreach (self::DEMO_IMAGE_EXTENSIONS as $extension) {
            $path = public_path(self::DEMO_IMAGES_DIRECTORY.'/'.$baseName.'.'.$extension);

            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Two customers with credit line, so a credit sale and the customer account
     * can be tried without typing anything.
     */
    private function seedCustomers(Branch $branch, Subscription $subscription): void
    {
        foreach (self::CUSTOMERS as $index => $definition) {
            Customer::create([
                'branch_id' => $branch->id,
                'name' => $definition['name'],
                'phone' => $definition['phone'],
                // The column is unique across accounts, so the trial account id
                // keeps every seeded customer apart.
                'email' => sprintf('cliente%d.demo%d@ezyventas.mx', $index + 1, $subscription->id),
                'balance' => 0,
                'credit_limit' => $definition['credit_limit'],
                'is_demo' => true,
            ]);
        }
    }

    /**
     * Services of the branch, linked so the point of sale can sell them too.
     * The slug comes from the model generator because the column is unique over
     * the whole table: every new account would collide with the previous one.
     */
    private function seedServices(Branch $branch): void
    {
        foreach (self::SERVICES as $definition) {
            $service = Service::create([
                'branch_id' => $branch->id,
                'name' => $definition['name'],
                'description' => $definition['description'],
                'slug' => Service::generateUniqueSlug($definition['name']),
                'base_price' => $definition['base_price'],
                'duration_estimate' => $definition['duration_estimate'],
                'show_online' => false,
                'is_demo' => true,
            ]);

            $service->branches()->sync([$branch->id]);
        }
    }

    /**
     * The cash register the merchant opens on the first day. A branch that
     * already has one keeps it: the trial never adds a duplicate.
     */
    private function seedCashRegister(Branch $branch): void
    {
        if ($branch->cashRegisters()->exists()) {
            return;
        }

        CashRegister::create([
            'branch_id' => $branch->id,
            'name' => 'Caja principal',
            'is_active' => true,
            'in_use' => false,
        ]);
    }

    /**
     * Print templates ready to use from the first sale. They are flagged as demo
     * only while the trial runs: the teardown turns them into regular templates
     * instead of deleting them, because the merchant already configured them.
     */
    private function seedPrintTemplates(Branch $branch, Subscription $subscription): void
    {
        $definitions = [
            [
                'name' => 'Ticket de venta',
                'type' => TemplateType::SALE_TICKET,
                'contexts' => [TemplateContextType::POS->value, TemplateContextType::TRANSACTION->value],
                'is_default' => true,
                'content' => $this->saleTicketContent(),
            ],
            [
                'name' => 'Ticket de abono',
                'type' => TemplateType::SALE_TICKET,
                'contexts' => [TemplateContextType::TRANSACTION->value],
                'is_default' => false,
                'content' => $this->layawayTicketContent(),
            ],
            [
                'name' => 'Estado de cuenta del cliente',
                'type' => TemplateType::SALE_TICKET,
                'contexts' => [TemplateContextType::CUSTOMER->value],
                'is_default' => false,
                'content' => $this->customerStatementContent(),
            ],
            [
                'name' => 'Etiqueta de producto',
                'type' => TemplateType::LABEL,
                'contexts' => [TemplateContextType::PRODUCT->value],
                'is_default' => false,
                'content' => $this->productLabelContent(),
            ],
            [
                'name' => 'Ticket de orden de servicio',
                'type' => TemplateType::SALE_TICKET,
                'contexts' => [TemplateContextType::SERVICE_ORDER->value],
                'is_default' => false,
                'content' => $this->serviceOrderTicketContent(),
            ],
            [
                'name' => 'Tarjeta de regalo',
                'type' => TemplateType::GIFT_CARD,
                'contexts' => [TemplateContextType::GIFT_CARD->value],
                'is_default' => true,
                'content' => $this->giftCardContent(),
            ],
        ];

        foreach ($definitions as $definition) {
            $template = PrintTemplate::create([
                'subscription_id' => $subscription->id,
                'name' => $definition['name'],
                'type' => $definition['type'],
                'context_types' => $definition['contexts'],
                'content' => $definition['content'],
                'is_default' => $definition['is_default'],
                'is_demo' => true,
            ]);

            $template->branches()->attach($branch->id);
        }
    }

    /**
     * Artwork of the gift card: the palette, the ornament and the background the
     * point of sale paints around the amount, the recipient and the expiry.
     */
    private function giftCardContent(): array
    {
        return [
            'config' => GiftCardDesignService::DEFAULT_DESIGN,
            'elements' => [],
        ];
    }

    /**
     * The ticket of a paid sale: business header, sale data, the items table,
     * the totals and the payment summary.
     */
    private function saleTicketContent(): array
    {
        return $this->ticketContent([
            $this->textElement('{{negocio.nombre}}', 'center'),
            $this->textElement('{{sucursal.nombre}}', 'center'),
            $this->textElement("{{negocio.direccion}}\nTel. {{negocio.telefono}}", 'center'),
            $this->separatorElement(),
            $this->textElement('Folio: {{v.folio}}'),
            $this->textElement('Fecha: {{v.fecha_hora}}'),
            $this->textElement('Atendió: {{vendedor.nombre}}'),
            $this->textElement('Cliente: {{cliente.nombre}}'),
            $this->separatorElement(),
            $this->element('sales_table'),
            $this->separatorElement(),
            $this->textElement('Subtotal: {{v.subtotal}}', 'right'),
            $this->textElement('Descuentos: {{v.descuentos}}', 'right'),
            $this->textElement('Impuestos: {{v.impuestos}}', 'right'),
            $this->textElement('Total: {{v.total}}', 'right'),
            $this->lineBreakElement(),
            $this->textElement('Pago: {{v.metodos_pago}}'),
            $this->textElement('Cambio: {{v.cambio}}'),
            $this->lineBreakElement(),
            $this->textElement('¡Gracias por su compra!', 'center'),
        ]);
    }

    /**
     * The ticket of a layaway installment: what was paid and what is still owed.
     */
    private function layawayTicketContent(): array
    {
        return $this->ticketContent([
            $this->textElement('{{negocio.nombre}}', 'center'),
            $this->textElement('Abono a venta', 'center'),
            $this->separatorElement(),
            $this->textElement('Folio: {{v.folio}}'),
            $this->textElement('Fecha: {{v.fecha_hora}}'),
            $this->textElement('Cliente: {{cliente.nombre}}'),
            $this->separatorElement(),
            $this->textElement('Importe del abono: {{v.ultimo_pago}}', 'right'),
            $this->textElement('Total pagado: {{v.total_pagado}}', 'right'),
            $this->textElement('Restante por pagar: {{v.restante_por_pagar}}', 'right'),
            $this->textElement('Fecha límite: {{v.fecha_vencimiento_apartado}}'),
            $this->separatorElement(),
            $this->textElement('Conserve este ticket para cualquier aclaración', 'center'),
        ]);
    }

    /**
     * The customer statement: the balance, the available credit and the pending
     * sales, so the merchant can hand it over at the counter.
     */
    private function customerStatementContent(): array
    {
        return $this->ticketContent([
            $this->textElement('{{negocio.nombre}}', 'center'),
            $this->textElement('Estado de cuenta', 'center'),
            $this->separatorElement(),
            $this->textElement('Cliente: {{cliente.nombre}}'),
            $this->textElement('Teléfono: {{cliente.telefono}}'),
            $this->separatorElement(),
            $this->textElement('Saldo actual: {{c.saldo_actual}}', 'right'),
            $this->textElement('Crédito disponible: {{c.credito_disponible}}', 'right'),
            $this->textElement('Límite de crédito: {{c.limite_credito}}', 'right'),
            $this->textElement('Ventas pendientes: {{c.conteo_ventas_pendientes}}', 'right'),
            $this->separatorElement(),
            $this->textElement('Ventas pendientes de pago'),
            $this->textElement('{{c.tabla_ventas_pendientes}}'),
            $this->lineBreakElement(),
            $this->textElement('Generado el {{v.fecha}}', 'center'),
        ]);
    }

    /**
     * Product label: the barcode on top and, underneath, the name and the price.
     * Every position is in millimetres, the unit of the label.
     */
    private function productLabelContent(): array
    {
        return $this->labelContent([
            $this->labelBarcode('{{p.codigo_barras}}', 2, 3, 40),
            $this->labelText('{{p.nombre}}', 2, 10, 2),
            $this->labelText('${{p.precio}}', 2, 14, 3),
        ]);
    }

    /**
     * Service order ticket: the reception voucher the customer keeps. It carries
     * the folio the counter asks for, the equipment left and the promised date.
     */
    private function serviceOrderTicketContent(): array
    {
        return $this->ticketContent([
            $this->textElement('{{negocio.nombre}}', 'center'),
            $this->textElement('{{sucursal.nombre}}', 'center'),
            $this->textElement("{{negocio.direccion}}\nTel. {{negocio.telefono}}", 'center'),
            $this->separatorElement(),
            $this->textElement('Orden de servicio', 'center'),
            $this->textElement('Folio: {{os.folio}}'),
            $this->textElement('Recepción: {{os.fecha_hora_recepcion}}'),
            $this->textElement('Cliente: {{cliente.nombre}}'),
            $this->textElement('Teléfono: {{cliente.telefono}}'),
            $this->separatorElement(),
            $this->textElement('Equipo: {{os.item_description}}'),
            $this->textElement('Falla reportada: {{os.problemas_reportados}}'),
            $this->textElement('Entrega prometida: {{os.fecha_promesa}}'),
            $this->textElement('Atendió: {{vendedor.nombre}}'),
            $this->separatorElement(),
            $this->textElement('Total del servicio: {{os.total}}', 'right'),
            $this->lineBreakElement(),
            $this->textElement('Conserve este ticket para recoger su equipo.', 'center'),
            $this->textElement('¡Gracias por su preferencia!', 'center'),
        ]);
    }

    /**
     * Ticket document with the paper the thermal printer expects.
     *
     * @param  array<int, array<string, mixed>>  $elements
     */
    private function ticketContent(array $elements): array
    {
        return [
            'config' => [
                'paperWidth' => '80mm',
                'feedLines' => 3,
                'codepage' => 'cp850',
            ],
            'elements' => $elements,
        ];
    }

    /**
     * Label document measured in millimetres, the unit TSPL works with.
     *
     * @param  array<int, array<string, mixed>>  $elements
     */
    private function labelContent(array $elements): array
    {
        return [
            'config' => [
                'width' => 50,
                'height' => 25,
                'unit' => 'mm',
                'dpi' => 203,
                'gap' => 2,
            ],
            'elements' => $elements,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function element(string $type, array $data = []): array
    {
        return [
            'id' => (string) Str::uuid(),
            'type' => $type,
            'data' => $data,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function textElement(string $text, string $align = 'left'): array
    {
        return $this->element('text', ['text' => $text, 'align' => $align]);
    }

    /**
     * @return array<string, mixed>
     */
    private function separatorElement(): array
    {
        return $this->element('separator', ['align' => 'left']);
    }

    /**
     * @return array<string, mixed>
     */
    private function lineBreakElement(): array
    {
        return $this->element('line_break', ['align' => 'left']);
    }

    /**
     * Text block of a label, positioned in millimetres with an internal font.
     *
     * @return array<string, mixed>
     */
    private function labelText(string $value, int $x, int $y, int $fontSize = 3): array
    {
        return $this->element('text', [
            'x' => $x,
            'y' => $y,
            'rotation' => 0,
            'value' => $value,
            'font_size' => $fontSize,
            'x_scale' => 1,
            'y_scale' => 1,
        ]);
    }

    /**
     * Barcode block of a label. The height is in dots, the unit TSPL expects.
     *
     * @return array<string, mixed>
     */
    private function labelBarcode(string $value, int $x, int $y, int $height = 50): array
    {
        return $this->element('barcode', [
            'x' => $x,
            'y' => $y,
            'rotation' => 0,
            'value' => $value,
            'type' => '128',
            'height' => $height,
        ]);
    }
}
