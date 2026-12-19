<?php

namespace Tests\Feature\Api\V1;

use App\Enums\PlanItemType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\PlanItem;
use App\Models\Product;
use App\Models\Provider;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Api\V1\Concerns\BuildsMobileApiContext;
use Tests\TestCase;

/**
 * Covers the management of the subscription brands, providers and categories
 * used by the product catalog screen: subscription scoping, delete guards and
 * validation messages.
 */
class CatalogWriteApiTest extends TestCase
{
    use RefreshDatabase;
    use BuildsMobileApiContext;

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

        foreach (['products.access', 'products.create', 'products.edit'] as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission, 'guard_name' => 'web'],
                ['module' => 'Productos']
            );
        }

        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function foreignSubscriptionId(): int
    {
        return Subscription::factory()->create()->id;
    }

    #[Test]
    public function it_manages_the_brands_of_the_subscription(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $foreignBrand = Brand::factory()->create([
            'subscription_id' => $this->foreignSubscriptionId(),
            'name' => 'Bosch',
        ]);
        $ownBrand = Brand::factory()->create([
            'subscription_id' => $this->subscription->id,
            'name' => 'NGK',
        ]);

        $list = $this->withToken($token)->getJson('/api/v1/catalog/brands');
        $list->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'NGK');

        $created = $this->withToken($token)->postJson('/api/v1/catalog/brands', ['name' => 'Denso']);
        $created->assertCreated()
            ->assertJsonPath('message', 'Marca creada con éxito.')
            ->assertJsonPath('brand.name', 'Denso');

        $this->assertDatabaseHas('brands', [
            'id' => $created->json('brand.id'),
            'subscription_id' => $this->subscription->id,
        ]);

        // Same name is allowed in another subscription, blocked in ours.
        $this->withToken($token)->postJson('/api/v1/catalog/brands', ['name' => 'Bosch'])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/catalog/brands', ['name' => 'Denso'])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'Ya existe una marca con ese nombre.');

        $this->withToken($token)->putJson('/api/v1/catalog/brands/' . $ownBrand->id, ['name' => 'NGK Iridium'])
            ->assertOk()
            ->assertJsonPath('message', 'Marca actualizada con éxito.')
            ->assertJsonPath('brand.name', 'NGK Iridium');

        $this->withToken($token)->putJson('/api/v1/catalog/brands/' . $foreignBrand->id, ['name' => 'Robada'])
            ->assertNotFound();
        $this->assertDatabaseHas('brands', ['id' => $foreignBrand->id, 'name' => 'Bosch']);

        $this->withToken($token)->deleteJson('/api/v1/catalog/brands/' . $ownBrand->id)
            ->assertOk()
            ->assertJsonPath('message', 'Marca eliminada con éxito.');
        $this->assertDatabaseMissing('brands', ['id' => $ownBrand->id]);

        $usedBrand = Brand::factory()->create([
            'subscription_id' => $this->subscription->id,
            'name' => 'Valeo',
        ]);
        Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
            'brand_id' => $usedBrand->id,
        ]);

        $this->withToken($token)->deleteJson('/api/v1/catalog/brands/' . $usedBrand->id)
            ->assertStatus(422)
            ->assertJsonPath('message', 'No se puede eliminar la marca "Valeo" porque ya está asignada a uno o más productos.');
        $this->assertDatabaseHas('brands', ['id' => $usedBrand->id]);

        $this->withToken($token)->deleteJson('/api/v1/catalog/brands/' . $foreignBrand->id)->assertNotFound();
    }

    #[Test]
    public function it_manages_the_providers_of_the_subscription(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $foreignProvider = Provider::factory()->create([
            'subscription_id' => $this->foreignSubscriptionId(),
            'name' => 'Proveedor ajeno',
        ]);

        $this->withToken($token)->getJson('/api/v1/catalog/providers')
            ->assertOk()
            ->assertJsonCount(0);

        $created = $this->withToken($token)->postJson('/api/v1/catalog/providers', [
            'name' => 'Distribuidora del norte',
            'contact_name' => 'Laura Méndez',
            'contact_email' => 'laura@distribuidora.test',
            'contact_phone' => '8111234567',
            'address' => [
                'street' => 'Av. Constitución 120',
                'city' => 'Monterrey',
            ],
        ]);

        $created->assertCreated()
            ->assertJsonPath('message', 'Proveedor creado con éxito.')
            ->assertJsonPath('provider.name', 'Distribuidora del norte')
            ->assertJsonPath('provider.contact_name', 'Laura Méndez')
            ->assertJsonPath('provider.contact_email', 'laura@distribuidora.test')
            ->assertJsonPath('provider.address.city', 'Monterrey');

        $providerId = (int) $created->json('provider.id');

        $this->assertDatabaseHas('providers', [
            'id' => $providerId,
            'subscription_id' => $this->subscription->id,
        ]);

        $this->withToken($token)->postJson('/api/v1/catalog/providers', [
            'name' => 'Distribuidora del norte',
        ])->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'Ya existe un proveedor con ese nombre.');

        $this->withToken($token)->postJson('/api/v1/catalog/providers', [
            'name' => 'Proveedor inválido',
            'contact_email' => 'no-es-un-correo',
        ])->assertStatus(422)
            ->assertJsonPath('errors.contact_email.0', 'El correo de contacto no es válido.');

        $this->withToken($token)->putJson('/api/v1/catalog/providers/' . $providerId, [
            'name' => 'Distribuidora del norte',
            'contact_phone' => '8187654321',
        ])->assertOk()
            ->assertJsonPath('message', 'Proveedor actualizado con éxito.')
            ->assertJsonPath('provider.contact_phone', '8187654321')
            ->assertJsonPath('provider.contact_name', null);

        $this->withToken($token)->putJson('/api/v1/catalog/providers/' . $foreignProvider->id, [
            'name' => 'Nombre cambiado',
        ])->assertNotFound();

        Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
            'provider_id' => $providerId,
        ]);

        $this->withToken($token)->deleteJson('/api/v1/catalog/providers/' . $providerId)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Este proveedor está siendo utilizado por uno o más productos y no puede ser eliminado.');
        $this->assertDatabaseHas('providers', ['id' => $providerId]);

        $unused = Provider::factory()->create([
            'subscription_id' => $this->subscription->id,
            'name' => 'Proveedor libre',
        ]);

        $this->withToken($token)->deleteJson('/api/v1/catalog/providers/' . $unused->id)
            ->assertOk()
            ->assertJsonPath('message', 'Proveedor eliminado con éxito.');
        $this->assertDatabaseMissing('providers', ['id' => $unused->id]);
    }

    #[Test]
    public function it_manages_the_categories_of_the_subscription(): void
    {
        $token = $this->tokenFor($this->ownerUser());

        $globalCategory = Category::factory()->create([
            'subscription_id' => null,
            'type' => 'product',
            'name' => 'Global',
        ]);
        $foreignCategory = Category::factory()->create([
            'subscription_id' => $this->foreignSubscriptionId(),
            'type' => 'product',
            'name' => 'Ajena',
        ]);

        $created = $this->withToken($token)->postJson('/api/v1/catalog/categories', [
            'name' => 'Frenos',
            'type' => 'product',
        ]);

        $created->assertCreated()
            ->assertJsonPath('message', 'Categoría creada con éxito.')
            ->assertJsonPath('category.name', 'Frenos')
            ->assertJsonPath('category.type', 'product');

        $categoryId = (int) $created->json('category.id');

        $this->assertDatabaseHas('categories', [
            'id' => $categoryId,
            'subscription_id' => $this->subscription->id,
        ]);

        $this->withToken($token)->postJson('/api/v1/catalog/categories', [
            'name' => 'Frenos',
            'type' => 'product',
        ])->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'Ya existe una categoría con ese nombre.');

        $this->withToken($token)->postJson('/api/v1/catalog/categories', [
            'name' => 'Categoría inválida',
            'type' => 'otro',
        ])->assertStatus(422)
            ->assertJsonPath('errors.type.0', 'El tipo de categoría debe ser "product" o "service".');

        $this->withToken($token)->putJson('/api/v1/catalog/categories/' . $categoryId, [
            'name' => 'Frenos y suspensión',
            'type' => 'product',
        ])->assertOk()
            ->assertJsonPath('message', 'Categoría actualizada con éxito.')
            ->assertJsonPath('category.name', 'Frenos y suspensión');

        // Global categories and categories of other subscriptions are read only.
        foreach ([$globalCategory, $foreignCategory] as $untouchable) {
            $this->withToken($token)->putJson('/api/v1/catalog/categories/' . $untouchable->id, [
                'name' => 'Nombre cambiado',
                'type' => 'product',
            ])->assertNotFound();

            $this->withToken($token)->deleteJson('/api/v1/catalog/categories/' . $untouchable->id)
                ->assertNotFound();
        }

        $this->assertDatabaseHas('categories', ['id' => $globalCategory->id, 'name' => 'Global']);

        Product::factory()->withStock($this->branch->id)->create([
            'branch_id' => $this->branch->id,
            'category_id' => $categoryId,
        ]);

        $this->withToken($token)->deleteJson('/api/v1/catalog/categories/' . $categoryId)
            ->assertStatus(422)
            ->assertJsonPath('message', 'No se puede eliminar la categoría porque está en uso.');
        $this->assertDatabaseHas('categories', ['id' => $categoryId]);

        $unused = Category::factory()->create([
            'subscription_id' => $this->subscription->id,
            'type' => 'service',
            'name' => 'Lavado',
        ]);

        $this->withToken($token)->deleteJson('/api/v1/catalog/categories/' . $unused->id)
            ->assertOk()
            ->assertJsonPath('message', 'Categoría eliminada con éxito.');
        $this->assertDatabaseMissing('categories', ['id' => $unused->id]);
    }

    #[Test]
    public function it_requires_product_write_permissions_for_catalog_changes(): void
    {
        $this->tokenFor($this->ownerUser());

        $brand = Brand::factory()->create([
            'subscription_id' => $this->subscription->id,
            'name' => 'Bosch',
        ]);
        $provider = Provider::factory()->create([
            'subscription_id' => $this->subscription->id,
            'name' => 'Proveedor central',
        ]);
        $category = Category::factory()->create([
            'subscription_id' => $this->subscription->id,
            'type' => 'product',
            'name' => 'Refacciones',
        ]);

        $readerToken = $this->tokenFor($this->employeeUser(['products.access']));

        $this->withToken($readerToken)->getJson('/api/v1/catalog/brands')->assertOk();
        $this->withToken($readerToken)->getJson('/api/v1/catalog/providers')->assertOk();
        $this->withToken($readerToken)->getJson('/api/v1/catalog/categories?type=product')->assertOk();

        $this->withToken($readerToken)->postJson('/api/v1/catalog/brands', ['name' => 'Denso'])->assertForbidden();
        $this->withToken($readerToken)->putJson('/api/v1/catalog/brands/' . $brand->id, ['name' => 'Otra'])->assertForbidden();
        $this->withToken($readerToken)->deleteJson('/api/v1/catalog/brands/' . $brand->id)->assertForbidden();

        $this->withToken($readerToken)->postJson('/api/v1/catalog/providers', ['name' => 'Otro'])->assertForbidden();
        $this->withToken($readerToken)->putJson('/api/v1/catalog/providers/' . $provider->id, ['name' => 'Otro'])->assertForbidden();
        $this->withToken($readerToken)->deleteJson('/api/v1/catalog/providers/' . $provider->id)->assertForbidden();

        $this->withToken($readerToken)->postJson('/api/v1/catalog/categories', [
            'name' => 'Nueva',
            'type' => 'product',
        ])->assertForbidden();
        $this->withToken($readerToken)->putJson('/api/v1/catalog/categories/' . $category->id, [
            'name' => 'Nueva',
            'type' => 'product',
        ])->assertForbidden();
        $this->withToken($readerToken)->deleteJson('/api/v1/catalog/categories/' . $category->id)->assertForbidden();
    }
}
