<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Role;
use App\Models\SubscriptionVersion;
use App\Models\User;
use App\Support\ProductVariants\VariantImageKey;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductInventoryCountTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::factory()->create();
        $this->user = User::factory()->create(['branch_id' => $this->branch->id]);

        $subscription = $this->branch->subscription;
        $subscription->update(['onboarding_completed_at' => now()]);

        SubscriptionVersion::create([
            'subscription_id' => $subscription->id,
            'start_date' => Carbon::yesterday(),
            'end_date' => Carbon::tomorrow(),
        ]);

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        Permission::create(['name' => 'products.manage_stock', 'module' => 'products']);

        $role = Role::create(['name' => 'Administrador', 'branch_id' => $this->branch->id]);
        $role->givePermissionTo('products.manage_stock');
        $this->user->assignRole($role);

        $this->actingAs($this->user);
    }

    #[Test]
    public function it_renders_the_inventory_count_page(): void
    {
        $this->get(route('products.inventory-count.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Product/InventoryCount')
                ->where('branchName', $this->branch->name)
            );
    }

    #[Test]
    public function it_searches_products_by_exact_sku_for_the_scanner(): void
    {
        $product = Product::factory()->withStock($this->branch->id, 12)->create([
            'branch_id' => $this->branch->id,
            'name' => 'Café molido',
            'sku' => 'CAFE-001',
        ]);

        $response = $this->getJson(route('products.inventory-count.search', ['query' => 'CAFE-001']));

        $response->assertOk()->assertJsonFragment([
            'id' => $product->id,
            'name' => 'Café molido',
            'sku' => 'CAFE-001',
            'has_variants' => false,
            'exact' => true,
        ]);
    }

    #[Test]
    public function it_matches_a_variant_suffix_when_the_barcode_belongs_to_a_variant(): void
    {
        $product = Product::factory()->withStock($this->branch->id, 9)->create([
            'branch_id' => $this->branch->id,
            'name' => 'Camiseta',
            'sku' => 'TSHIRT-001',
        ]);

        $variant = $product->productAttributes()->create([
            'attributes' => ['Talla' => 'M', 'Color' => 'Rojo'],
            'sku_suffix' => '-ROJO-M',
            'selling_price_modifier' => 0,
        ]);

        $variant->branches()->attach($this->branch->id, [
            'current_stock' => 9,
            'reserved_stock' => 0,
        ]);

        $response = $this->getJson(route('products.inventory-count.search', ['query' => '-ROJO-M']));

        $response->assertOk();

        $match = $response->json('0');

        $this->assertSame($product->id, $match['id']);
        $this->assertTrue($match['has_variants']);
        $this->assertTrue($match['exact']);
        $this->assertSame($variant->id, $match['matched_variant_id']);
        $this->assertSame('M / Rojo', $match['variants'][0]['label']);

        // Barcode labels that concatenate the parent SKU with the suffix work too.
        $composedResponse = $this->getJson(
            route('products.inventory-count.search', ['query' => 'TSHIRT-001-ROJO-M'])
        );

        $composedResponse->assertOk();
        $this->assertSame($variant->id, $composedResponse->json('0.matched_variant_id'));
        $this->assertTrue($composedResponse->json('0.exact'));
    }

    #[Test]
    public function it_serves_the_photo_of_the_product_and_of_each_variant(): void
    {
        Storage::fake('public');

        $product = Product::factory()->withStock($this->branch->id, 10)->create([
            'branch_id' => $this->branch->id,
            'name' => 'Camiseta con foto',
            'sku' => 'PHOTO-001',
        ]);

        $product->addMediaFromString('general photo')
            ->usingFileName('general.png')
            ->toMediaCollection('product-general-images');

        $redVariant = $product->productAttributes()->create([
            'attributes' => ['Color' => 'Rojo'],
            'sku_suffix' => '-ROJO',
            'selling_price_modifier' => 0,
        ]);

        $plainVariant = $product->productAttributes()->create([
            'attributes' => ['Color' => 'Azul'],
            'sku_suffix' => '-AZUL',
            'selling_price_modifier' => 0,
        ]);

        $redVariant->branches()->attach($this->branch->id, ['current_stock' => 4]);
        $plainVariant->branches()->attach($this->branch->id, ['current_stock' => 6]);

        $product->addMediaFromString('red photo')
            ->usingFileName('rojo.png')
            ->withCustomProperties(['variant_key' => VariantImageKey::make(['Color' => 'Rojo'])])
            ->toMediaCollection('product-variant-images');

        $match = $this->getJson(route('products.inventory-count.search', ['query' => 'PHOTO-001']))
            ->assertOk()
            ->json('0');

        $this->assertStringContainsString('general.png', $match['image_url']);

        $variants = collect($match['variants'])->keyBy('sku');

        // The colour with its own photo uses it, the other one the product photo.
        $this->assertStringContainsString('rojo.png', $variants['-ROJO']['image_url']);
        $this->assertStringContainsString('general.png', $variants['-AZUL']['image_url']);
    }

    #[Test]
    public function it_sets_the_counted_quantity_as_the_new_stock_of_a_simple_product(): void
    {
        $product = Product::factory()->withStock($this->branch->id, 10)->create([
            'branch_id' => $this->branch->id,
            'name' => 'Producto simple',
            'sku' => 'SIMPLE-001',
        ]);

        $this->post(route('products.inventory-count.store'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'counted_quantity' => 7,
                    'variants' => [],
                ],
            ],
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('branch_product', [
            'product_id' => $product->id,
            'branch_id' => $this->branch->id,
            'current_stock' => 7,
        ]);

        // A surplus also lands on the pivot (entry instead of exit).
        $this->post(route('products.inventory-count.store'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'counted_quantity' => 15,
                    'variants' => [],
                ],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('branch_product', [
            'product_id' => $product->id,
            'branch_id' => $this->branch->id,
            'current_stock' => 15,
        ]);
    }

    #[Test]
    public function it_only_touches_the_variants_that_were_counted(): void
    {
        $product = Product::factory()->withStock($this->branch->id, 15)->create([
            'branch_id' => $this->branch->id,
            'name' => 'Camiseta',
            'sku' => 'TSHIRT-002',
        ]);

        $countedVariant = $product->productAttributes()->create([
            'attributes' => ['Talla' => 'M'],
            'sku_suffix' => '-M',
            'selling_price_modifier' => 0,
        ]);

        $untouchedVariant = $product->productAttributes()->create([
            'attributes' => ['Talla' => 'L'],
            'sku_suffix' => '-L',
            'selling_price_modifier' => 0,
        ]);

        $countedVariant->branches()->attach($this->branch->id, ['current_stock' => 9]);
        $untouchedVariant->branches()->attach($this->branch->id, ['current_stock' => 6]);

        $this->post(route('products.inventory-count.store'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'counted_quantity' => null,
                    'variants' => [
                        ['id' => $countedVariant->id, 'counted_quantity' => 12],
                    ],
                ],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('branch_product_attribute', [
            'product_attribute_id' => $countedVariant->id,
            'branch_id' => $this->branch->id,
            'current_stock' => 12,
        ]);

        $this->assertDatabaseHas('branch_product_attribute', [
            'product_attribute_id' => $untouchedVariant->id,
            'branch_id' => $this->branch->id,
            'current_stock' => 6,
        ]);

        // The parent keeps mirroring the sum of its variants.
        $this->assertDatabaseHas('branch_product', [
            'product_id' => $product->id,
            'branch_id' => $this->branch->id,
            'current_stock' => 18,
        ]);
    }

    #[Test]
    public function it_requires_at_least_one_counted_quantity(): void
    {
        $product = Product::factory()->withStock($this->branch->id, 5)->create([
            'branch_id' => $this->branch->id,
            'name' => 'Sin captura',
            'sku' => 'EMPTY-001',
        ]);

        $this->post(route('products.inventory-count.store'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'counted_quantity' => null,
                    'variants' => [],
                ],
            ],
        ])->assertSessionHasErrors('items');

        $this->assertDatabaseHas('branch_product', [
            'product_id' => $product->id,
            'branch_id' => $this->branch->id,
            'current_stock' => 5,
        ]);
    }

    #[Test]
    public function it_creates_the_stock_row_when_the_variant_was_never_stocked(): void
    {
        $product = Product::factory()->withStock($this->branch->id, 0)->create([
            'branch_id' => $this->branch->id,
            'name' => 'Variante sin stock',
            'sku' => 'NOSTOCK-001',
        ]);

        $variant = $product->productAttributes()->create([
            'attributes' => ['Talla' => 'Única'],
            'sku_suffix' => '-UNICA',
            'selling_price_modifier' => 0,
        ]);

        $this->post(route('products.inventory-count.store'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'counted_quantity' => null,
                    'variants' => [
                        ['id' => $variant->id, 'counted_quantity' => 4],
                    ],
                ],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('branch_product_attribute', [
            'product_attribute_id' => $variant->id,
            'branch_id' => $this->branch->id,
            'current_stock' => 4,
        ]);

        $this->assertDatabaseHas('branch_product', [
            'product_id' => $product->id,
            'branch_id' => $this->branch->id,
            'current_stock' => 4,
        ]);
    }

    #[Test]
    public function it_requires_the_manage_stock_permission(): void
    {
        $stranger = User::factory()->create(['branch_id' => $this->branch->id]);

        $this->actingAs($stranger)
            ->get(route('products.inventory-count.index'))
            ->assertForbidden();
    }
}
