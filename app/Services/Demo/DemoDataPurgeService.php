<?php

namespace App\Services\Demo;

use App\Enums\CashRegisterSessionStatus;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Removes the demo records of an account without touching anything else.
 *
 * The filter is always the `is_demo` flag, never the date: a sale the merchant
 * made while the trial was running is demo data too, and a product they created
 * before or after the trial is theirs and stays. Print templates are the one
 * exception, and they are not deleted here: they become regular templates.
 *
 * Parents go last (customers and products are referenced by everything else)
 * and media owners are deleted one row at a time, because MediaLibrary only
 * removes the files from disk through the "deleting" event of the model.
 */
class DemoDataPurgeService
{
    /**
     * @return array<string, int> Deleted rows per entity.
     */
    public function purge(Subscription $subscription): array
    {
        $branchIds = $subscription->branches()->pluck('id')->all();

        if ($branchIds === []) {
            return [];
        }

        return DB::transaction(function () use ($branchIds): array {
            $summary = [];

            // Sales first: their items, payments and balance movements cascade.
            $summary['transactions'] = Transaction::query()
                ->whereIn('branch_id', $branchIds)
                ->demo()
                ->delete();

            $summary['cash_register_sessions'] = $this->deleteCashRegisterSessions($branchIds);

            $summary['customers'] = Customer::query()
                ->whereIn('branch_id', $branchIds)
                ->demo()
                ->delete();

            // Services own their image, so they are deleted one by one.
            $summary['services'] = $this->deleteWithMedia(
                Service::query()->whereIn('branch_id', $branchIds)->demo()
            );

            // Products last: kit components reference them with no foreign key.
            $summary['products'] = $this->deleteProducts($branchIds);

            return $summary;
        });
    }

    /**
     * Sessions of the demo data, plus the register they may have left busy.
     *
     * @param  array<int, int>  $branchIds
     */
    private function deleteCashRegisterSessions(array $branchIds): int
    {
        $sessionIds = CashRegisterSession::query()
            ->demo()
            ->whereHas('cashRegister', fn (Builder $query) => $query->whereIn('branch_id', $branchIds))
            ->pluck('id')
            ->all();

        if ($sessionIds === []) {
            return 0;
        }

        $registerIds = CashRegisterSession::query()
            ->whereIn('id', $sessionIds)
            ->pluck('cash_register_id')
            ->unique()
            ->all();

        $deleted = CashRegisterSession::query()->whereIn('id', $sessionIds)->delete();

        // Only a register with no session left can be handed back to the
        // merchant; one that is still open for real keeps its state.
        CashRegister::query()
            ->whereIn('id', $registerIds)
            ->whereDoesntHave('sessions', fn (Builder $query) => $query
                ->where('status', CashRegisterSessionStatus::OPEN->value))
            ->update(['in_use' => false]);

        return $deleted;
    }

    /**
     * Delete models one by one so MediaLibrary also removes their files from
     * disk.
     */
    private function deleteWithMedia(Builder $query): int
    {
        $deleted = 0;

        $query->chunkById(100, function ($models) use (&$deleted): void {
            foreach ($models as $model) {
                $model->delete();
                $deleted++;
            }
        });

        return $deleted;
    }

    /**
     * Products own images and can be the parent of a kit. Kit components are
     * polymorphic (no foreign key), so references to the deleted variants are
     * removed explicitly.
     *
     * @param  array<int, int>  $branchIds
     */
    private function deleteProducts(array $branchIds): int
    {
        $productIds = Product::query()
            ->whereIn('branch_id', $branchIds)
            ->demo()
            ->pluck('id')
            ->all();

        if ($productIds === []) {
            return 0;
        }

        $attributeIds = DB::table('product_attributes')
            ->whereIn('product_id', $productIds)
            ->pluck('id')
            ->all();

        $this->deleteKitComponents((new Product)->getMorphClass(), $productIds);
        $this->deleteKitComponents((new ProductAttribute)->getMorphClass(), $attributeIds);

        return $this->deleteWithMedia(Product::query()->whereIn('id', $productIds));
    }

    /**
     * @param  array<int, int>  $componentIds
     */
    private function deleteKitComponents(string $componentType, array $componentIds): void
    {
        if ($componentIds === []) {
            return;
        }

        DB::table('product_components')
            ->where('componentable_type', $componentType)
            ->whereIn('componentable_id', $componentIds)
            ->delete();
    }
}
