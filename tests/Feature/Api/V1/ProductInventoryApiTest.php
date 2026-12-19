<?php

namespace Tests\Feature\Api\V1;

use App\Enums\PlanItemType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\PlanItem;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\SubscriptionItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Api\V1\Concerns\BuildsMobileApiContext;
use Tests\TestCase;

/**
 * Covers the mobile inventory products endpoints: branch scoped listing with
 * the web filters/counts, variant totals and the product detail.
 */
class ProductInventoryApiTest extends TestCase
{
    use RefreshDatabase;
    use BuildsMobileApiContext;

    private Category $productCategory;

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

        foreach (['products.access', 'products.see_details'] as $permission) {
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
    }

    #[Test]
    public function it_lists_inventory_products_of_the_branch_including_hidden_from_pos(): void
    {
        $owner = $this->ownerUser();

        $product = Product::factory()->withStock($this->branch->id, 24, 4)->create([
            'name' => 'Filtro de aceite',
            'sku' => 'FIL-001',
            'selling_price' => 150,
            'category_id' => $this->productCategory->id,
            'show_in_pos' => false,
        ]);

        // Another branch must stay hidden.
        Product::factory()->withStock(Branch::factory()->create()->id, 10)->create();

        $response = $this->withToken($this->tokenFor($owner))
            ->getJson('/api/v1/products');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.name', 'Filtro de aceite')
            ->assertJsonPath('data.0.sku', 'FIL-001')
            ->assertJsonPath('data.0.selling_price', '150.00')
            ->assertJsonPath('data.0.category.id', $this->productCategory->id)
            ->assertJsonPath('data.0.category.name', 'Refacciones')
            ->assertJsonPath('data.0.current_stock', 24)
            ->assertJsonPath('data.0.reserved_stock', 4)
            ->assertJsonPath('data.0.available_stock', 20)
            ->assertJsonPath('data.0.min_stock', 5)
            ->assertJsonPath('data.0.max_stock', 200)
            ->assertJsonPath('data.0.show_in_pos', false)
            ->assertJsonPath('data.0.is_bulk', false)
            ->assertJsonPath('data.0.is_composite', false)
            ->assertJsonPath('data.0.variants_count', 0)
            ->assertJsonPath('data.0.negative_variants_count', 0)
            ->assertJsonPath('counts.all', 1)
            ->assertJsonPath('counts.low', 0)
            ->assertJsonPath('counts.out', 0)
            ->assertJsonPath('product_limit', -1)
            ->assertJsonPath('limit_reached', false)
            ->assertJsonPath('total', 1);
    }

    #[Test]
    public function it_filters_by_search_category_stock_reserved_and_sorts(): void
    {
        $owner = $this->ownerUser();
        $otherCategory = Category::factory()->create([
            'subscription_id' => $this->subscription->id,
            'type' => 'product',
            'name' => 'Aceites',
        ]);

        Product::factory()->withStock($this->branch->id, 10, 0, 5)->create([
            'name' => 'Aceite 5W30',
            'sku' => 'ACE-001',
            'selling_price' => 300,
            'category_id' => $this->productCategory->id,
        ]);
        Product::factory()->withStock($this->branch->id, 3, 0, 5)->create([
            'name' => 'Filtro de aire',
            'sku' => 'FIL-002',
            'selling_price' => 200,
            'category_id' => $this->productCategory->id,
        ]);
        Product::factory()->withStock($this->branch->id, 0, 0, 5)->create([
            'name' => 'Bujía',
            'sku' => 'BUJ-003',
            'selling_price' => 100,
            'category_id' => $otherCategory->id,
        ]);
        Product::factory()->withStock($this->branch->id, 8, 2, 5)->create([
            'name' => 'Llanta 15',
            'sku' => 'LLA-004',
            'selling_price' => 800,
            'category_id' => $otherCategory->id,
        ]);

        $token = $this->tokenFor($owner);

        $this->withToken($token)
            ->getJson('/api/v1/products?search=ACE')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', 'ACE-001');

        $this->withToken($token)
            ->getJson('/api/v1/products?category_id=' . $otherCategory->id)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // The counters ignore the active stock pill but respect search/category.
        $this->withToken($token)
            ->getJson('/api/v1/products?category_id=' . $this->productCategory->id . '&stock=low')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Filtro de aire')
            ->assertJsonPath('counts.all', 2)
            ->assertJsonPath('counts.low', 1)
            ->assertJsonPath('counts.out', 0);

        $this->withToken($token)
            ->getJson('/api/v1/products?category_id=' . $this->productCategory->id . '&stock=out')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('counts.all', 2);

        $this->withToken($token)
            ->getJson('/api/v1/products?reserved=with_reserved')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Llanta 15');

        $this->withToken($token)
            ->getJson('/api/v1/products?sort_field=selling_price&sort_order=asc')
            ->assertOk()
            ->assertJsonPath('data.0.sku', 'BUJ-003')
            ->assertJsonPath('data.3.sku', 'LLA-004');
    }

    #[Test]
    public function it_aggregates_variants_and_returns_the_product_detail(): void
    {
        $owner = $this->ownerUser();

        $product = Product::factory()->withStock($this->branch->id, 0, 0)->create([
            'name' => 'Playera básica',
            'description' => '<p>Algodón 100 %</p>',
            'selling_price' => 150,
            'category_id' => $this->productCategory->id,
        ]);

        $medium = ProductAttribute::create([
            'product_id' => $product->id,
            'attributes' => ['Talla' => 'M'],
            'selling_price_modifier' => 15,
            'sku_suffix' => 'M',
        ]);
        $medium->branches()->attach($this->branch->id, [
            'current_stock' => 5,
            'reserved_stock' => 1,
        ]);

        $small = ProductAttribute::create([
            'product_id' => $product->id,
            'attributes' => ['Talla' => 'S'],
            'selling_price_modifier' => 0,
            'sku_suffix' => 'S',
        ]);
        $small->branches()->attach($this->branch->id, [
            'current_stock' => 2,
            'reserved_stock' => 4,
        ]);

        $foreignProduct = Product::factory()
            ->withStock(Branch::factory()->create()->id, 10)
            ->create();

        $token = $this->tokenFor($owner);

        $this->withToken($token)
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('data.0.current_stock', 7)
            ->assertJsonPath('data.0.reserved_stock', 5)
            ->assertJsonPath('data.0.available_stock', 2)
            ->assertJsonPath('data.0.variants_count', 2)
            ->assertJsonPath('data.0.negative_variants_count', 1);

        $this->withToken($token)
            ->getJson('/api/v1/products/' . $product->id)
            ->assertOk()
            ->assertJsonPath('id', $product->id)
            ->assertJsonPath('description', '<p>Algodón 100 %</p>')
            ->assertJsonPath('variants.0.attributes.Talla', 'M')
            ->assertJsonPath('variants.0.available_stock', 4)
            ->assertJsonPath('variants.1.available_stock', -2)
            ->assertJsonPath('variants.1.selling_price_modifier', 0);

        $this->withToken($token)
            ->getJson('/api/v1/products/' . $foreignProduct->id)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Recurso no encontrado.');
    }

    #[Test]
    public function it_exposes_the_plan_product_limit(): void
    {
        $owner = $this->ownerUser();

        Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
        ]);

        $version = $this->subscription->versions()->first();
        SubscriptionItem::create([
            'subscription_version_id' => $version->id,
            'item_key' => 'limit_products',
            'item_type' => 'limit',
            'name' => 'Productos',
            'quantity' => 1,
            'unit_price' => 0,
        ]);

        $this->withToken($this->tokenFor($owner))
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('product_limit', 1)
            ->assertJsonPath('product_usage', 1)
            ->assertJsonPath('limit_reached', true);
    }

    #[Test]
    public function it_requires_token_and_the_products_permissions(): void
    {
        $this->getJson('/api/v1/products')
            ->assertStatus(401)
            ->assertJsonPath('message', 'No autenticado.');

        $withoutProducts = $this->employeeUser(['customers.access']);

        $this->withToken($this->tokenFor($withoutProducts))
            ->getJson('/api/v1/products')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Tu usuario no tiene permiso para esta acción.');

        $withoutDetails = $this->employeeUser(['products.access']);

        $this->withToken($this->tokenFor($withoutDetails))
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('data', []);

        $this->withToken($this->tokenFor($withoutDetails))
            ->getJson('/api/v1/products/1')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Tu usuario no tiene permiso para esta acción.');
    }
}
