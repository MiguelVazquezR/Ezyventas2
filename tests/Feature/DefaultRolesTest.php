<?php

namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Roles\CreateDefaultRolesAction;
use App\Models\Branch;
use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PlanItemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every fresh account ships with a cashier and a manager role so the merchant
 * can assign staff without building the permission matrix from scratch.
 */
class DefaultRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    /** Role of the given name owned by the branch. */
    private function role(Branch $branch, string $name): Role
    {
        return Role::query()
            ->where('branch_id', $branch->id)
            ->where('name', $name)
            ->where('guard_name', 'web')
            ->firstOrFail();
    }

    #[Test]
    public function it_seeds_the_cashier_role_with_sales_permissions_only(): void
    {
        $branch = Branch::factory()->create();

        app(CreateDefaultRolesAction::class)->execute($branch);

        $cashier = $this->role($branch, CreateDefaultRolesAction::CASHIER_ROLE);

        $this->assertTrue($cashier->hasPermissionTo('pos.access'));
        $this->assertTrue($cashier->hasPermissionTo('pos.create_sale'));
        $this->assertTrue($cashier->hasPermissionTo('customers.create'));
        $this->assertTrue($cashier->hasPermissionTo('services.orders.create'));

        $this->assertFalse($cashier->hasPermissionTo('products.delete'));
        $this->assertFalse($cashier->hasPermissionTo('settings.roles_permissions.manage'));
        $this->assertFalse($cashier->hasPermissionTo('financial_reports.access'));
    }

    #[Test]
    public function it_seeds_the_manager_role_with_the_operation_but_without_owner_decisions(): void
    {
        $branch = Branch::factory()->create();

        app(CreateDefaultRolesAction::class)->execute($branch);

        $manager = $this->role($branch, CreateDefaultRolesAction::MANAGER_ROLE);

        $this->assertTrue($manager->hasPermissionTo('pos.access'));
        $this->assertTrue($manager->hasPermissionTo('products.delete'));
        $this->assertTrue($manager->hasPermissionTo('financial_reports.access'));
        $this->assertTrue($manager->hasPermissionTo('settings.users.create'));

        $this->assertFalse($manager->hasPermissionTo('settings.roles_permissions.manage'));
        $this->assertFalse($manager->hasPermissionTo('settings.generals.update_subscription'));
        $this->assertFalse($manager->hasPermissionTo('settings.users.delete'));
        $this->assertFalse($manager->hasPermissionTo('stamps.purchase'));
        $this->assertFalse($manager->hasPermissionTo('products.manage_global_products'));
    }

    #[Test]
    public function it_is_idempotent_and_keeps_the_permissions_the_merchant_customized(): void
    {
        $branch = Branch::factory()->create();
        $action = app(CreateDefaultRolesAction::class);

        $action->execute($branch);

        $cashier = $this->role($branch, CreateDefaultRolesAction::CASHIER_ROLE);
        $cashier->syncPermissions(['pos.access']);

        $action->execute($branch);

        $roles = Role::query()->where('branch_id', $branch->id)->get();

        $this->assertCount(2, $roles);
        $this->assertSame(['pos.access'], $this->role($branch, CreateDefaultRolesAction::CASHIER_ROLE)->permissions()->pluck('name')->all());
    }

    #[Test]
    public function registering_an_account_seeds_both_roles_on_its_main_branch(): void
    {
        $this->seed(PlanItemSeeder::class);

        $user = app(CreateNewUser::class)->create([
            'business_name' => 'Abarrotes La Esquina',
            'name' => 'María López',
            'email' => 'maria@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'terms' => 'on',
        ]);

        $branch = $user->branch;

        $this->assertTrue($branch->is_main);
        $this->assertSame(
            [CreateDefaultRolesAction::CASHIER_ROLE, CreateDefaultRolesAction::MANAGER_ROLE],
            Role::query()->where('branch_id', $branch->id)->orderBy('name')->pluck('name')->all(),
        );
        $this->assertTrue($this->role($branch, CreateDefaultRolesAction::MANAGER_ROLE)->hasPermissionTo('pos.access'));
    }
}
