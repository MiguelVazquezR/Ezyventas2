<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckOnboardingStatus;
use App\Http\Middleware\CheckSubscriptionStatus;
use App\Http\Middleware\EnsureSubscriptionScope;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class InventoryReportNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckOnboardingStatus::class,
            CheckSubscriptionStatus::class,
            EnsureSubscriptionScope::class,
        ]);
    }

    private function userWithFinancialReportsAccess(): User
    {
        Permission::create([
            'name' => 'financial_reports.access',
            'module' => 'Reportes financieros',
            'guard_name' => 'web',
        ]);

        $branch = Branch::factory()->create();
        $user = User::factory()->create(['branch_id' => $branch->id]);
        $user->givePermissionTo('financial_reports.access');

        return $user;
    }

    #[Test]
    public function inventory_report_renders_inside_the_financial_reports_module(): void
    {
        $response = $this->actingAs($this->userWithFinancialReportsAccess())
            ->get(route('financial-control.inventory'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('FinancialControl/Inventory')
            ->has('categories')
            ->has('overview'));
    }

    #[Test]
    public function legacy_product_report_url_redirects_to_the_inventory_tab(): void
    {
        $this->actingAs($this->userWithFinancialReportsAccess())
            ->get(route('products.reports', ['report_type' => 'dead_stock']))
            ->assertStatus(301)
            ->assertRedirect(route('financial-control.inventory', ['report_type' => 'dead_stock']));
    }

    #[Test]
    public function user_without_financial_permission_cannot_open_the_inventory_tab(): void
    {
        Permission::create([
            'name' => 'financial_reports.access',
            'module' => 'Reportes financieros',
            'guard_name' => 'web',
        ]);

        // Gate::before grants every ability to user id 1 (platform support).
        // Create it first so the tested user is a regular user with id 2.
        User::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('financial-control.inventory'))
            ->assertForbidden();
    }
}
