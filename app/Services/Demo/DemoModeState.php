<?php

namespace App\Services\Demo;

use Illuminate\Support\Facades\DB;

/**
 * Tells whether a branch still runs the trial mode ("modo prueba").
 *
 * Registered as a scoped binding, so a burst of inserts in the same request (or
 * queued job) resolves the flag once per branch instead of querying for every
 * row. The action that disables the trial forgets the branch afterwards,
 * because the answer changes inside the request that purges the demo data.
 */
class DemoModeState
{
    /**
     * Trial state per branch for the current request.
     *
     * @var array<int, bool>
     */
    private array $branches = [];

    public function isEnabledForBranch(?int $branchId): bool
    {
        if ($branchId === null) {
            return false;
        }

        if (! array_key_exists($branchId, $this->branches)) {
            $this->branches[$branchId] = (bool) DB::table('branches')
                ->join('subscriptions', 'subscriptions.id', '=', 'branches.subscription_id')
                ->where('branches.id', $branchId)
                ->value('subscriptions.demo_mode_enabled');
        }

        return $this->branches[$branchId];
    }

    /**
     * Drops the memoized state of one branch, or of every branch.
     */
    public function forget(?int $branchId = null): void
    {
        if ($branchId === null) {
            $this->branches = [];

            return;
        }

        unset($this->branches[$branchId]);
    }
}
