<?php

namespace App\Actions\Demo;

use App\Models\PrintTemplate;
use App\Models\Subscription;
use App\Services\Demo\DemoDataPurgeService;
use App\Services\Demo\DemoModeState;
use Illuminate\Support\Facades\DB;

/**
 * Turns the trial mode off for good.
 *
 * The demo records are purged, every row the merchant created survives, and the
 * seeded print templates stay as regular templates because they are the printing
 * setup of the account. There is no way back on purpose: once the sample data is
 * gone there is nothing left to show.
 */
class DisableDemoModeAction
{
    public function __construct(private readonly DemoDataPurgeService $demoDataPurgeService) {}

    /**
     * @return array<string, int> Purged rows per entity.
     */
    public function execute(Subscription $subscription): array
    {
        return DB::transaction(function () use ($subscription): array {
            $summary = $this->demoDataPurgeService->purge($subscription);

            // Seeded templates are handed over to the merchant, not deleted.
            PrintTemplate::query()
                ->where('subscription_id', $subscription->id)
                ->where('is_demo', true)
                ->update(['is_demo' => false]);

            $subscription->markDemoModeDisabled();

            // From here on everything created belongs to the merchant, so the
            // cached answer of the trial state has to be dropped.
            $this->forgetDemoModeState($subscription);

            return $summary;
        });
    }

    /**
     * The flag is read per branch, so every branch of the account is dropped.
     */
    private function forgetDemoModeState(Subscription $subscription): void
    {
        $demoModeState = app(DemoModeState::class);

        foreach ($subscription->branches()->pluck('id') as $branchId) {
            $demoModeState->forget((int) $branchId);
        }
    }
}
