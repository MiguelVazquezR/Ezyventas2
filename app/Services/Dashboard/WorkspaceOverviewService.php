<?php

namespace App\Services\Dashboard;

use App\Enums\TemplateType;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Customer;
use App\Models\PrintTemplate;
use App\Models\Product;
use App\Models\Role;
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
        $cacheKey = "dashboard_workspace_overview_{$branchId}_{$subscriptionId}_v1";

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
                'cash_registers' => $this->cashRegisterCounts($branchId),
                'print_templates' => $this->printTemplateCounts($subscriptionId),
            ];
        });
    }

    /**
     * @return array{in_use: int, available: int, total: int}
     */
    private function cashRegisterCounts(int $branchId): array
    {
        $aggregates = CashRegister::where('branch_id', $branchId)
            ->where('is_active', true)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COUNT(CASE WHEN in_use = 1 THEN 1 END) as in_use')
            ->first();

        $total = (int) ($aggregates->total ?? 0);
        $inUse = (int) ($aggregates->in_use ?? 0);

        return [
            'in_use' => $inUse,
            'available' => max($total - $inUse, 0),
            'total' => $total,
        ];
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
