<?php

namespace App\Services\Dashboard;

use App\Enums\TemplateType;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\PrintTemplate;
use App\Models\Product;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Builds the workspace pulse card payload: how big the workspace is (users,
 * roles, branches, catalog and print templates) scoped to the active branch
 * and its subscription. Kept short-cached so the setup checklist never stays
 * stale for long after the owner creates the first record.
 */
class WorkspaceOverviewService
{
    private const CACHE_TTL_SECONDS = 120;

    /**
     * @return array<string, mixed>
     */
    public function forBranch(int $branchId): array
    {
        $branch = Branch::find($branchId);

        if (! $branch) {
            return [];
        }

        $subscriptionId = (int) $branch->subscription_id;
        $cacheKey = "dashboard_workspace_overview_{$branchId}_{$subscriptionId}_v2";

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($branchId, $subscriptionId) {
            return [
                'branches' => Branch::where('subscription_id', $subscriptionId)->count(),
                'users' => [
                    'active' => User::where('branch_id', $branchId)->where('is_active', true)->count(),
                    'total' => User::where('branch_id', $branchId)->count(),
                ],
                'roles' => Role::where('branch_id', $branchId)->count(),
                'products' => Product::where('branch_id', $branchId)->count(),
                'customers' => Customer::where('branch_id', $branchId)->count(),
                'cash_registers' => $this->cashRegisterCounts($branchId, $subscriptionId),
                'print_templates' => $this->printTemplateCounts($subscriptionId),
            ];
        });
    }

    /**
     * Registers of the branch plus how much of the plan quota they consume.
     * The `in_use` flag only reflects an open session, so it is not used here:
     * the headline number is usage against the contracted limit (e.g. 1/1).
     *
     * @return array{total: int, usage: int, limit: int}
     */
    private function cashRegisterCounts(int $branchId, int $subscriptionId): array
    {
        $total = CashRegister::where('branch_id', $branchId)
            ->where('is_active', true)
            ->count();

        $subscription = Subscription::find($subscriptionId);

        return [
            'total' => $total,
            'usage' => $subscription ? $subscription->cashRegisters()->count() : $total,
            'limit' => $this->cashRegisterLimit($subscription),
        ];
    }

    /**
     * Contracted limit for cash registers; -1 means unlimited.
     */
    private function cashRegisterLimit(?Subscription $subscription): int
    {
        $limitItem = $subscription?->currentVersion()?->items()
            ->where('item_key', 'limit_cash_registers')
            ->first();

        return $limitItem ? (int) $limitItem->quantity : -1;
    }

    /**
     * @return array{total: int, by_type: array<string, int>}
     */
    private function printTemplateCounts(int $subscriptionId): array
    {
        $templates = PrintTemplate::where('subscription_id', $subscriptionId)->get(['type']);

        $byType = array_fill_keys(array_map(fn (TemplateType $type) => $type->value, TemplateType::cases()), 0);

        foreach ($templates as $template) {
            $type = $template->getRawOriginal('type');

            if (is_string($type) && array_key_exists($type, $byType)) {
                $byType[$type]++;
            }
        }

        return [
            'total' => $templates->count(),
            'by_type' => $byType,
        ];
    }
}
