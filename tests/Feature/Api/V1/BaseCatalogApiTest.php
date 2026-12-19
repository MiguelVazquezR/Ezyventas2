<?php

namespace Tests\Feature\Api\V1;

use App\Enums\PlanItemType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\GlobalProduct;
use App\Models\PlanItem;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Api\V1\Concerns\BuildsMobileApiContext;
use Tests\TestCase;

/**
 * Covers the mobile base catalog: branch-aware listing with the imported state
 * of every global product, the import of the selection into the branch catalog
 * and the unlink that removes those imports again.
 */
class BaseCatalogApiTest extends TestCase
{
    use RefreshDatabase;
    use BuildsMobileApiContext;

    private Category $globalCategory;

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
            'products.create',
            'products.edit',
            'products.manage_global_products',
        ] as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission, 'guard_name' => 'web'],
                ['module' => 'Productos']
            );
        }

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->globalCategory = Category::factory()->create([
            'subscription_id' => null,
            'type' => 'product',
            'name' => 'Accesorios',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function globalProduct(array $overrides = []): GlobalProduct
    {
        return GlobalProduct::factory()->create(array_merge([
            'name' => 'Audífonos bluetooth',
            'sku' => 'AUD-001',
            'selling_price' => 180.5,
            'category_id' => $this->globalCategory->id,
        ], $overrides));
    }

    private function importedProduct(GlobalProduct $globalProduct, Branch $branch): Product
    {
        return Product::factory()->withStock($branch->id)->create([
            'branch_id' => $branch->id,
            'global_product_id' => $globalProduct->id,
            'name' => $globalProduct->name,
            'sku' => $globalProduct->sku,
            'selling_price' => $globalProduct->selling_price,
        ]);
    }

    #[Test]
    public function it_lists_the_base_catalog_with_the_imported_state_of_every_product(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $imported = $this->globalProduct();
        $available = $this->globalProduct(['name' => 'Cargador rápido', 'sku' => 'CAR-002']);
        $this->importedProduct($imported, $this->branch);

        // Imported in another subscription must not mark the product here.
        $foreignBranch = Branch::factory()->create([
            'subscription_id' => Subscription::factory()->create()->id,
        ]);
        $this->importedProduct($available, $foreignBranch);

        $response = $this->withToken($token)->getJson('/api/v1/products/base-catalog');

        $response->assertOk()
            ->assertJsonCount(2, 'products.data')
            ->assertJsonPath('total_imported_count', 1)
            ->assertJsonPath('categories.0.id', $this->globalCategory->id)
            ->assertJsonPath('categories.0.name', 'Accesorios');

        $products = collect($response->json('products.data'))->keyBy('sku');

        $this->assertTrue($products['AUD-001']['is_imported']);
        $this->assertFalse($products['CAR-002']['is_imported']);
        $this->assertSame('180.50', $products['AUD-001']['suggested_price']);
        $this->assertSame('Accesorios', $products['AUD-001']['category']);
        $this->assertNull($products['AUD-001']['image_url']);
    }

    #[Test]
    public function it_filters_the_base_catalog_by_search_and_category(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $otherCategory = Category::factory()->create([
            'subscription_id' => null,
            'type' => 'product',
            'name' => 'Cables',
        ]);

        $this->globalProduct(['name' => 'Audífonos bluetooth', 'sku' => 'AUD-001']);
        $this->globalProduct(['name' => 'Cable usb-c', 'sku' => 'CAB-002', 'category_id' => $otherCategory->id]);

        $bySku = $this->withToken($token)->getJson('/api/v1/products/base-catalog?search=CAB-002');
        $bySku->assertOk()
            ->assertJsonCount(1, 'products.data')
            ->assertJsonPath('products.data.0.sku', 'CAB-002');

        $byCategory = $this->withToken($token)
            ->getJson('/api/v1/products/base-catalog?category_ids[]=' . $this->globalCategory->id);
        $byCategory->assertOk()
            ->assertJsonCount(1, 'products.data')
            ->assertJsonPath('products.data.0.sku', 'AUD-001')
            ->assertJsonCount(2, 'categories');
    }

    #[Test]
    public function it_imports_selected_global_products_into_the_branch_catalog_only_once(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $first = $this->globalProduct();
        $second = $this->globalProduct(['name' => 'Cargador rápido', 'sku' => 'CAR-002']);

        $response = $this->withToken($token)->postJson('/api/v1/products/base-catalog/import', [
            'products' => [$first->id, $second->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('imported_count', 2)
            ->assertJsonPath('total_imported_count', 2)
            ->assertJsonPath('message', 'Se han importado 2 productos correctamente.');

        $local = Product::where('branch_id', $this->branch->id)
            ->where('global_product_id', $first->id)
            ->firstOrFail();

        $this->assertSame($first->name, $local->name);
        $this->assertSame('180.50', (string) $local->selling_price);
        $this->assertSame($this->globalCategory->id, $local->category_id);
        $this->assertSame($this->branch->id, (int) $local->branch_id);
        $this->assertNotEmpty($local->slug);

        $pivot = $local->branches()->where('branches.id', $this->branch->id)->first()?->pivot;
        $this->assertNotNull($pivot);
        $this->assertSame('0.000', (string) $pivot->current_stock);

        $this->withToken($token)->postJson('/api/v1/products/base-catalog/import', [
            'products' => [$first->id],
        ])->assertOk()
            ->assertJsonPath('imported_count', 0)
            ->assertJsonPath('total_imported_count', 2)
            ->assertJsonPath('message', 'Los productos seleccionados ya estaban en tu catálogo.');

        $this->assertSame(2, Product::where('branch_id', $this->branch->id)->count());
    }

    #[Test]
    public function it_unlinks_imported_products_without_touching_manual_products(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $globalProduct = $this->globalProduct();
        $imported = $this->importedProduct($globalProduct, $this->branch);

        $manual = Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
            'name' => 'Producto propio',
            'sku' => 'PRO-001',
        ]);

        $response = $this->withToken($token)->postJson('/api/v1/products/base-catalog/unlink', [
            'products' => [$globalProduct->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('unlinked_count', 1)
            ->assertJsonPath('total_imported_count', 0)
            ->assertJsonPath('message', 'Se ha quitado 1 producto del catálogo.');

        $this->assertDatabaseMissing('products', ['id' => $imported->id]);
        $this->assertDatabaseMissing('branch_product', ['product_id' => $imported->id]);
        $this->assertDatabaseHas('products', ['id' => $manual->id]);

        $this->withToken($token)->postJson('/api/v1/products/base-catalog/unlink', [
            'products' => [$globalProduct->id],
        ])->assertOk()
            ->assertJsonPath('unlinked_count', 0)
            ->assertJsonPath('message', 'Ninguno de los productos seleccionados estaba importado en tu catálogo.');
    }

    #[Test]
    public function it_requires_the_global_products_permission_and_validates_the_selection(): void
    {
        $employeeToken = $this->tokenFor($this->employeeUser(['products.access']));
        $globalProduct = $this->globalProduct();

        $this->withToken($employeeToken)->getJson('/api/v1/products/base-catalog')->assertForbidden();
        $this->withToken($employeeToken)->postJson('/api/v1/products/base-catalog/import', [
            'products' => [$globalProduct->id],
        ])->assertForbidden();
        $this->withToken($employeeToken)->postJson('/api/v1/products/base-catalog/unlink', [
            'products' => [$globalProduct->id],
        ])->assertForbidden();

        $ownerToken = $this->tokenFor($this->ownerUser());

        $this->withToken($ownerToken)->postJson('/api/v1/products/base-catalog/import', ['products' => []])
            ->assertStatus(422)
            ->assertJsonPath('errors.products.0', 'Selecciona al menos un producto del catálogo base.');

        $missing = $this->withToken($ownerToken)->postJson('/api/v1/products/base-catalog/import', ['products' => [999999]]);
        $missing->assertStatus(422);
        $this->assertSame(
            'Uno de los productos seleccionados ya no está disponible en el catálogo base.',
            $missing->json('errors')['products.0'][0] ?? null,
        );
    }
}
