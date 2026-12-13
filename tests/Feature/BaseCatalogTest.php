<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\GlobalProduct;
use App\Models\Product;
use App\Models\SubscriptionVersion;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BaseCatalogTest extends TestCase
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

        $this->actingAs($this->user);
    }

    #[Test]
    public function it_lists_the_catalog_in_alphabetical_order(): void
    {
        GlobalProduct::factory()->create(['name' => 'Zapato casual']);
        GlobalProduct::factory()->create(['name' => 'Agua mineral']);

        $this->get(route('products.base-catalog.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Product/BaseCatalog')
                ->has('products.data', 2)
                ->where('products.data.0.name', 'Agua mineral')
                ->where('products.data.1.name', 'Zapato casual')
            );
    }

    #[Test]
    public function it_keeps_the_search_inside_the_selected_category(): void
    {
        $shirts = Category::factory()->create(['subscription_id' => null, 'name' => 'Camisas']);
        $pants = Category::factory()->create(['subscription_id' => null, 'name' => 'Pantalones']);

        GlobalProduct::factory()->create(['name' => 'Camisa azul', 'sku' => 'CAM-001', 'category_id' => $shirts->id]);
        GlobalProduct::factory()->create(['name' => 'Camisa roja', 'sku' => 'CAM-002', 'category_id' => $pants->id]);

        // Both names match the search; only the one inside the category may come back.
        $this->get(route('products.base-catalog.index', [
            'search' => 'Camisa',
            'category_ids' => [$shirts->id],
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.sku', 'CAM-001')
            );
    }

    #[Test]
    public function it_marks_the_products_already_imported_in_the_branch(): void
    {
        $imported = GlobalProduct::factory()->create(['name' => 'Agua mineral']);
        GlobalProduct::factory()->create(['name' => 'Café molido']);

        Product::factory()->create([
            'branch_id' => $this->branch->id,
            'global_product_id' => $imported->id,
        ]);

        $this->get(route('products.base-catalog.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.data.0.is_imported', true)
                ->where('products.data.1.is_imported', false)
                ->where('totalImportedCount', 1)
            );
    }
}
