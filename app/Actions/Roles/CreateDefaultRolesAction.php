<?php

namespace App\Actions\Roles;

use App\Models\Branch;
use App\Models\Role;
use Spatie\Permission\Models\Permission;

/**
 * Gives every new account two ready-to-use roles so the merchant can assign
 * staff from the first minute without designing the permission matrix.
 *
 * Cajero only sells and serves customers; Gerente mirrors the whole operation
 * minus the account-owner decisions (role administration, subscription
 * settings, digital stamp purchases, stamp certificates and destructive
 * deletions of users).
 *
 * Roles belong to the main branch, as every role in the system does, and the
 * action is idempotent: running it twice never duplicates a role nor overrides
 * permissions the merchant already customized.
 */
class CreateDefaultRolesAction
{
    /**
     * Cashier role name.
     */
    public const CASHIER_ROLE = 'Cajero';

    /**
     * Manager role name.
     */
    public const MANAGER_ROLE = 'Gerente';

    /**
     * Guard every role and permission uses in the platform.
     */
    private const GUARD = 'web';

    /**
     * Permissions of the cashier: sell, charge, register customers, quotes and
     * service orders, plus the read-only home panels of the day.
     *
     * @var array<int, string>
     */
    private const CASHIER_PERMISSIONS = [
        'pos.access',
        'pos.create_sale',
        'pos.edit_prices',
        'pos.sell_gift_cards',
        'pos.redeem_gift_cards',
        'transactions.access',
        'transactions.see_details',
        'transactions.add_payment',
        'products.access',
        'products.see_details',
        'customers.access',
        'customers.see_details',
        'customers.create',
        'customers.edit',
        'customers.store_sale',
        'services.catalog.access',
        'services.catalog.see_details',
        'services.orders.access',
        'services.orders.see_details',
        'services.orders.create',
        'services.orders.edit',
        'services.orders.change_status',
        'services.orders.see_customer_info',
        'services.print_tickets',
        'services.print_etiquetas',
        'quotes.access',
        'quotes.see_details',
        'quotes.create',
        'quotes.create_sale',
        'cash_registers.sessions.create_movements',
        'dashboard.see_sales',
        'dashboard.see_layaways',
        'dashboard.see_orders',
        'dashboard.see_outstanding_balances',
    ];

    /**
     * Permissions the manager does not get. Everything else is granted: the
     * manager runs the business, the owner keeps the account decisions.
     *
     * @var array<int, string>
     */
    private const MANAGER_EXCLUDED_PERMISSIONS = [
        'settings.roles_permissions.access',
        'settings.roles_permissions.manage',
        'settings.roles_permissions.delete',
        'settings.generals.update_subscription',
        'settings.users.delete',
        'products.manage_global_products',
        'invoices.settings.upload_csd',
        'stamps.purchase',
    ];

    /**
     * Creates both roles in the branch that just started its account.
     */
    public function execute(Branch $branch): void
    {
        $this->createRole($branch, self::CASHIER_ROLE, self::CASHIER_PERMISSIONS);
        $this->createRole($branch, self::MANAGER_ROLE, $this->managerPermissions());
    }

    /**
     * Creates one role with its permissions when it does not exist yet.
     *
     * @param  array<int, string>  $permissionNames
     */
    private function createRole(Branch $branch, string $name, array $permissionNames): void
    {
        $role = Role::query()->firstOrCreate([
            'name' => $name,
            'branch_id' => $branch->id,
            'guard_name' => self::GUARD,
        ]);

        if (! $role->wasRecentlyCreated) {
            return;
        }

        $permissions = Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereIn('name', $permissionNames)
            ->get();

        $role->syncPermissions($permissions);
    }

    /**
     * Every catalog permission except the ones reserved to the account owner.
     *
     * @return array<int, string>
     */
    private function managerPermissions(): array
    {
        return Permission::query()
            ->where('guard_name', self::GUARD)
            ->whereNotIn('name', self::MANAGER_EXCLUDED_PERMISSIONS)
            ->pluck('name')
            ->all();
    }
}
