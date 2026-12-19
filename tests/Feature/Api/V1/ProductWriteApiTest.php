<?php

namespace Tests\Feature\Api\V1;

use App\Enums\PlanItemType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\PlanItem;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\Provider;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Api\V1\Concerns\BuildsMobileApiContext;
use Tests\TestCase;

/**
 * Covers the write side of the mobile products module: CRUD, variants, kits,
 * visibility toggles, stock/layaway adjustments, inventory count and media.
 */
class ProductWriteApiTest extends TestCase
{
    use RefreshDatabase;
    use BuildsMobileApiContext;

    private Category $productCategory;

    private Brand $brand;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMobileApiContext();

        PlanItem::create([
            'key' => 'module_products',
            'type' => PlanItemType::MODULE,
            'name' => 'Productos',
            'monthly_price' => 0,
            'is_active' => true,
        ]);

        $version = $this->subscription->versions()->first();

        SubscriptionItem::create([
            'subscription_version_id' => $version->id,
            'item_key' => 'module_products',
            'item_type' => 'module',
            'name' => 'Productos',
            'quantity' => 1,
            'unit_price' => 0,
        ]);

        foreach ([
            'products.access',
            'products.see_details',
            'products.create',
            'products.edit',
            'products.delete',
            'products.manage_stock',
        ] as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission, 'guard_name' => 'web'],
                ['module' => 'Productos']
            );
        }

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->productCategory = Category::factory()->create([
            'subscription_id' => $this->subscription->id,
            'type' => 'product',
            'name' => 'Refacciones',
        ]);
        $this->brand = Brand::factory()->create([
            'subscription_id' => $this->subscription->id,
            'name' => 'Bosch',
        ]);
        $this->provider = Provider::factory()->create([
            'subscription_id' => $this->subscription->id,
            'name' => 'Proveedor central',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function simplePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Filtro premium',
            'description' => '<p>Filtro de aceite premium</p>',
            'sku' => 'FIL-100',
            'category_id' => $this->productCategory->id,
            'brand_id' => $this->brand->id,
            'provider_id' => $this->provider->id,
            'cost_price' => 90,
            'selling_price' => 180.5,
            'product_type' => 'simple',
            'current_stock' => 12,
            'min_stock' => 2,
            'max_stock' => 50,
            'location' => 'Pasillo 2',
            'measure_unit' => 'Pza',
            'show_in_pos' => true,
            'show_online' => false,
            'branch_ids' => [$this->branch->id],
        ], $overrides);
    }

    private function grantLimit(int $quantity): void
    {
        $version = $this->subscription->versions()->first();

        SubscriptionItem::create([
            'subscription_version_id' => $version->id,
            'item_key' => 'limit_products',
            'item_type' => 'limit',
            'name' => 'Productos',
            'quantity' => $quantity,
            'unit_price' => 0,
        ]);
    }

    private function createForeignSubscription(): Subscription
    {
        return Subscription::factory()->create();
    }

    #[Test]
    public function it_creates_a_simple_product_with_initial_stock(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $response = $this->withToken($token)->postJson('/api/v1/products', $this->simplePayload([
            'price_tiers' => [
                ['min_quantity' => 3, 'price' => 170],
                ['min_quantity' => 6, 'price' => 160],
            ],
        ]));

        $response->assertCreated()
            ->assertJsonPath('message', 'Producto creado con éxito.')
            ->assertJsonPath('product.name', 'Filtro premium')
            ->assertJsonPath('product.sku', 'FIL-100')
            ->assertJsonPath('product.selling_price', '180.50')
            ->assertJsonPath('product.current_stock', 12)
            ->assertJsonPath('product.available_stock', 12)
            ->assertJsonPath('product.min_stock', 2)
            ->assertJsonPath('product.max_stock', 50)
            ->assertJsonPath('product.location', 'Pasillo 2')
            ->assertJsonPath('product.category.id', $this->productCategory->id)
            ->assertJsonPath('product.brand.id', $this->brand->id)
            ->assertJsonPath('product.provider.id', $this->provider->id)
            ->assertJsonPath('product.price_tiers.0.min_quantity', 3)
            ->assertJsonPath('product.branch_ids.0', $this->branch->id)
            ->assertJsonPath('product.is_bulk', false)
            ->assertJsonPath('product.variants_count', 0);

        $product = Product::findOrFail($response->json('product.id'));

        $this->assertSame($this->branch->id, (int) $product->branch_id);
        $this->assertNotEmpty($product->slug);

        $pivot = $product->branches()->where('branches.id', $this->branch->id)->first()?->pivot;
        $this->assertNotNull($pivot);
        $this->assertSame('12.000', (string) $pivot->current_stock);
        $this->assertSame('2.000', (string) $pivot->min_stock);
        $this->assertSame('Pasillo 2', $pivot->location);
    }

    #[Test]
    public function it_scopes_catalogs_and_enforces_the_plan_limit(): void
    {
        $owner = $this->ownerUser();
        $token = $this->tokenFor($owner);

        $foreignSubscription = $this->createForeignSubscription();
        $foreignCategory = Category::factory()->create([
            'subscription_id' => $foreignSubscription->id,
            'type' => 'product',
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/products', $this->simplePayload([
                'category_id' => $foreignCategory->id,
            ]))
            ->assertStatus(422)
            ->assertJsonPath('errors.category_id.0', 'La categoría seleccionada no existe.');

        $this->grantLimit(1);

        Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
            'category_id' => $this->productCategory->id,
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/products', $this->simplePayload(['sku' => 'FIL-101']))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Excedes tu límite de productos. Mejora tu suscripción.');

        $this->assertDatabaseCount('products', 1);
    }

    #[Test]
    public function it_updates_variants_keeping_existing_ids_and_removing_missing_ones(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $product = Product::factory()->withStock($this->branch->id, 5)->create([
            'branch_id' => $this->branch->id,
            'category_id' => $this->productCategory->id,
            'selling_price' => 150,
        ]);

        $variantPayload = [
            'name' => 'Playera básica',
            'sku' => 'PLA-001',
            'category_id' => $this->productCategory->id,
            'selling_price' => 150,
            'measure_unit' => 'Pza',
            'show_in_pos' => true,
            'show_online' => true,
            'product_type' => 'variant',
            'branch_ids' => [$this->branch->id],
            'variants_matrix' => [
                [
                    'attributes' => ['Talla' => 'M'],
                    'sku' => '-M',
                    'location' => 'A1',
                    'current_stock' => 4,
                    'min_stock' => 1,
                    'max_stock' => 10,
                    'selling_price_modifier' => 15,
                ],
                [
                    'attributes' => ['Talla' => 'S'],
                    'sku' => '-S',
                    'current_stock' => 2,
                    'selling_price_modifier' => 0,
                ],
            ],
        ];

        $created = $this->withToken($token)
            ->putJson('/api/v1/products/' . $product->id, $variantPayload)
            ->assertOk()
            ->assertJsonPath('message', 'Producto actualizado con éxito.')
            ->assertJsonPath('product.name', 'Playera básica')
            ->assertJsonPath('product.variants_count', 2)
            ->assertJsonPath('product.current_stock', 6);

        $mediumId = $created->json('product.variants.0.id');
        $this->assertSame('M', $created->json('product.variants.0.attributes.Talla'));
        $this->assertSame(15, (int) $created->json('product.variants.0.selling_price_modifier'));

        $this->withToken($token)
            ->putJson('/api/v1/products/' . $product->id, array_merge($variantPayload, [
                'variants_matrix' => [
                    [
                        'id' => $mediumId,
                        'attributes' => ['Talla' => 'M'],
                        'sku' => '-M',
                        'current_stock' => 9,
                        'selling_price_modifier' => 20,
                    ],
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('product.variants_count', 1)
            ->assertJsonPath('product.variants.0.id', $mediumId)
            ->assertJsonPath('product.variants.0.current_stock', 9)
            ->assertJsonPath('product.variants.0.selling_price_modifier', 20);

        $this->assertDatabaseCount('product_attributes', 1);
        $variant = ProductAttribute::findOrFail($mediumId);
        $pivot = $variant->branches()->where('branches.id', $this->branch->id)->first()?->pivot;
        $this->assertSame('9.000', (string) $pivot?->current_stock);
    }

    #[Test]
    public function it_creates_a_kit_and_rejects_components_from_another_subscription(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $component = Product::factory()->withStock($this->branch->id, 8)->create([
            'branch_id' => $this->branch->id,
            'category_id' => $this->productCategory->id,
            'name' => 'Aceite 5W30',
        ]);

        $kitPayload = $this->simplePayload([
            'name' => 'Kit cambio de aceite',
            'sku' => 'KIT-001',
            'product_type' => 'composite',
            'current_stock' => null,
            'selling_price' => 499,
            'composite_items' => [
                [
                    'id' => $component->id,
                    'type' => Product::class,
                    'quantity' => 2,
                ],
            ],
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/products', $kitPayload)
            ->assertCreated()
            ->assertJsonPath('product.is_composite', true)
            ->assertJsonPath('product.components.0.name', 'Aceite 5W30')
            ->assertJsonPath('product.components.0.quantity', 2)
            ->assertJsonPath('product.components.0.type', Product::class);

        $foreignBranch = \App\Models\Branch::factory()->create();
        $foreignProduct = Product::factory()->withStock($foreignBranch->id, 5)->create([
            'branch_id' => $foreignBranch->id,
            'category_id' => Category::factory()->create([
                'subscription_id' => $foreignBranch->subscription_id,
                'type' => 'product',
            ])->id,
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/products', array_merge($kitPayload, [
                'sku' => 'KIT-002',
                'composite_items' => [
                    [
                        'id' => $foreignProduct->id,
                        'type' => Product::class,
                        'quantity' => 1,
                    ],
                ],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'composite_items.0.id' => 'Uno de los componentes del kit no pertenece a tu catálogo.',
            ]);
    }

    #[Test]
    public function it_toggles_visibility_and_deletes_only_products_of_the_branch(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $product = Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
            'category_id' => $this->productCategory->id,
            'show_in_pos' => true,
            'show_online' => false,
            'is_featured' => false,
        ]);

        $this->withToken($token)
            ->putJson('/api/v1/products/' . $product->id . '/toggle-pos')
            ->assertOk()
            ->assertJsonPath('message', 'El producto ahora está oculto del punto de venta.')
            ->assertJsonPath('product.show_in_pos', false);

        $this->withToken($token)
            ->putJson('/api/v1/products/' . $product->id . '/toggle-online')
            ->assertOk()
            ->assertJsonPath('product.show_online', true);

        $this->withToken($token)
            ->putJson('/api/v1/products/' . $product->id . '/toggle-featured')
            ->assertOk()
            ->assertJsonPath('product.is_featured', true);

        $foreignBranch = \App\Models\Branch::factory()->create();
        $foreignProduct = Product::factory()->withStock($foreignBranch->id)->create([
            'branch_id' => $foreignBranch->id,
            'category_id' => Category::factory()->create([
                'subscription_id' => $foreignBranch->subscription_id,
                'type' => 'product',
            ])->id,
        ]);

        $this->withToken($token)
            ->deleteJson('/api/v1/products/' . $foreignProduct->id)
            ->assertStatus(404);

        $this->withToken($token)
            ->deleteJson('/api/v1/products/' . $product->id)
            ->assertOk()
            ->assertJsonPath('message', 'Producto eliminado con éxito.');

        $this->assertDatabaseMissing('products', ['id' => $product->id]);

        $ownA = Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
            'category_id' => $this->productCategory->id,
        ]);
        $ownB = Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
            'category_id' => $this->productCategory->id,
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/products/batch-destroy', [
                'ids' => [$ownA->id, $ownB->id, $foreignProduct->id],
            ])
            ->assertOk()
            ->assertJsonPath('deleted', 2);

        $this->assertDatabaseMissing('products', ['id' => $ownA->id]);
        $this->assertDatabaseMissing('products', ['id' => $ownB->id]);
        $this->assertDatabaseHas('products', ['id' => $foreignProduct->id]);
    }

    #[Test]
    public function it_adjusts_stock_layaway_and_saves_the_inventory_count(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $product = Product::factory()->withStock($this->branch->id, 10)->create([
            'branch_id' => $this->branch->id,
            'category_id' => $this->productCategory->id,
            'sku' => 'FIL-100',
            'name' => 'Filtro premium',
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/products/' . $product->id . '/stock', [
                'type' => 'simple',
                'operation' => 'entry',
                'reason' => 'Compra / Reabastecimiento',
                'quantity' => 5,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Stock actualizado con éxito en la sucursal.')
            ->assertJsonPath('product.current_stock', 15);

        $this->withToken($token)
            ->postJson('/api/v1/products/' . $product->id . '/stock', [
                'type' => 'simple',
                'operation' => 'exit',
                'reason' => 'Ajuste de inventario (-)',
                'quantity' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('product.current_stock', 12);

        $this->withToken($token)
            ->putJson('/api/v1/products/' . $product->id . '/layaway-stock', [
                'reserved_stock' => 2,
                'available_stock' => 8,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Ajuste de apartados guardado correctamente.')
            ->assertJsonPath('product.current_stock', 10)
            ->assertJsonPath('product.reserved_stock', 2)
            ->assertJsonPath('product.available_stock', 8);

        $variantProduct = Product::factory()->withStock($this->branch->id, 0)->create([
            'branch_id' => $this->branch->id,
            'category_id' => $this->productCategory->id,
            'sku' => 'PLA-100',
            'name' => 'Playera',
        ]);
        $variant = ProductAttribute::create([
            'product_id' => $variantProduct->id,
            'attributes' => ['Talla' => 'M'],
            'selling_price_modifier' => 0,
            'sku_suffix' => '-M',
        ]);
        $variant->branches()->attach($this->branch->id, [
            'current_stock' => 3,
            'reserved_stock' => 0,
        ]);

        $this->withToken($token)
            ->postJson('/api/v1/products/' . $variantProduct->id . '/stock', [
                'type' => 'variant',
                'operation' => 'entry',
                'reason' => 'Inventario inicial',
                'variants' => [
                    ['id' => $variant->id, 'quantity' => 2],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('product.variants.0.current_stock', 5);

        $this->withToken($token)
            ->postJson('/api/v1/products/stock/batch', [
                'operation' => 'entry',
                'reason' => 'Inventario inicial',
                'products' => [
                    ['id' => $product->id, 'type' => 'simple', 'quantity' => 2],
                ],
            ])
            ->assertOk();

        $this->withToken($token)
            ->getJson('/api/v1/products/inventory-count/search?query=FIL-100')
            ->assertOk()
            ->assertJsonPath('0.id', $product->id)
            ->assertJsonPath('0.current_stock', 12)
            ->assertJsonPath('0.has_variants', false);

        $this->withToken($token)
            ->postJson('/api/v1/products/inventory-count', [
                'items' => [
                    ['product_id' => $product->id, 'counted_quantity' => 7],
                    [
                        'product_id' => $variantProduct->id,
                        'variants' => [
                            ['id' => $variant->id, 'counted_quantity' => 4],
                        ],
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('result.products', 1)
            ->assertJsonPath('result.variants', 1);

        $this->assertDatabaseHas('branch_product', [
            'product_id' => $product->id,
            'branch_id' => $this->branch->id,
            'current_stock' => 7,
        ]);
        $this->assertDatabaseHas('branch_product_attribute', [
            'product_attribute_id' => $variant->id,
            'branch_id' => $this->branch->id,
            'current_stock' => 4,
        ]);
    }

    #[Test]
    public function it_returns_form_options_with_catalogs_and_plan_metadata(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $foreignSubscription = $this->createForeignSubscription();
        Category::factory()->create([
            'subscription_id' => $foreignSubscription->id,
            'type' => 'product',
            'name' => 'Ajena',
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/products/form-options')
            ->assertOk()
            ->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.id', $this->productCategory->id)
            ->assertJsonPath('categories.0.name', 'Refacciones')
            ->assertJsonPath('brands.0.id', $this->brand->id)
            ->assertJsonPath('providers.0.id', $this->provider->id)
            ->assertJsonPath('branches.0.id', $this->branch->id)
            ->assertJsonPath('current_branch_id', $this->branch->id)
            ->assertJsonPath('product_limit', -1)
            ->assertJsonPath('product_usage', 0)
            ->assertJsonPath('limit_reached', false);
    }

    #[Test]
    public function it_requires_permissions_and_hides_products_of_other_branches(): void
    {
        $this->postJson('/api/v1/products', $this->simplePayload())
            ->assertStatus(401)
            ->assertJsonPath('message', 'No autenticado.');

        $reader = $this->employeeUser(['products.access', 'products.see_details']);
        $readerToken = $this->tokenFor($reader);

        $this->withToken($readerToken)
            ->postJson('/api/v1/products', $this->simplePayload())
            ->assertStatus(403)
            ->assertJsonPath('message', 'Tu usuario no tiene permiso para esta acción.');

        $this->withToken($readerToken)
            ->getJson('/api/v1/products/form-options')
            ->assertStatus(403);

        $editor = $this->employeeUser(['products.edit']);
        $editorToken = $this->tokenFor($editor);

        $this->withToken($editorToken)
            ->deleteJson('/api/v1/products/1')
            ->assertStatus(403);

        $this->withToken($editorToken)
            ->postJson('/api/v1/products/1/stock', [
                'type' => 'simple',
                'operation' => 'entry',
                'reason' => 'Compra / Reabastecimiento',
                'quantity' => 1,
            ])
            ->assertStatus(403);

        $creator = $this->employeeUser(['products.create']);
        $this->withToken($this->tokenFor($creator))
            ->getJson('/api/v1/products/form-options')
            ->assertOk();

        $foreignBranch = \App\Models\Branch::factory()->create();
        $foreignCategory = Category::factory()->create([
            'subscription_id' => $foreignBranch->subscription_id,
            'type' => 'product',
        ]);
        $foreignProduct = Product::factory()->withStock($foreignBranch->id)->create([
            'branch_id' => $foreignBranch->id,
            'category_id' => $foreignCategory->id,
        ]);

        $this->withToken($readerToken)
            ->putJson('/api/v1/products/' . $foreignProduct->id, [
                'name' => 'Ajeno',
                'category_id' => $this->productCategory->id,
                'selling_price' => 10,
                'measure_unit' => 'Pza',
                'product_type' => 'simple',
                'current_stock' => 1,
                'branch_ids' => [$this->branch->id],
            ])
            ->assertStatus(403);
    }

    #[Test]
    public function it_uploads_and_deletes_general_product_images(): void
    {
        Storage::fake('public');

        $token = $this->tokenFor($this->ownerUser());

        $response = $this->withToken($token)->post('/api/v1/products', array_merge(
            $this->simplePayload(['sku' => 'IMG-001']),
            ['general_images' => [$this->evidenceImage('producto-1.jpg')]]
        ));

        $response->assertCreated()
            ->assertJsonPath('product.media.0.collection_name', 'product-general-images');

        $mediaId = $response->json('product.media.0.id');

        $this->assertNotNull($mediaId);
        $this->assertDatabaseHas('media', [
            'id' => $mediaId,
            'collection_name' => 'product-general-images',
        ]);

        $this->withToken($token)
            ->putJson('/api/v1/products/' . $response->json('product.id'), array_merge(
                $this->simplePayload(['sku' => 'IMG-001']),
                ['deleted_media_ids' => [$mediaId]]
            ))
            ->assertOk()
            ->assertJsonCount(0, 'product.media');

        $this->assertDatabaseMissing('media', ['id' => $mediaId]);
    }
}
