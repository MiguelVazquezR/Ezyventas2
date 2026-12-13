<?php

namespace App\Actions\Product;

use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Applies a physical inventory count: every captured quantity becomes the new
 * current stock of its product or variant in the user's branch.
 */
class SaveInventoryCountAction
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{products: int, variants: int, units: float}
     */
    public function execute(array $items, User $user): array
    {
        $branchId = $user->branch_id;

        return DB::transaction(function () use ($items, $user, $branchId) {
            $productsAdjusted = 0;
            $variantsAdjusted = 0;
            $unitsAdjusted = 0.0;

            foreach ($items as $item) {
                $product = Product::query()
                    ->whereHas('branches', fn ($q) => $q->where('branches.id', $branchId))
                    ->with('productAttributes:id,product_id')
                    ->find($item['product_id'] ?? null);

                if (! $product) {
                    continue;
                }

                if ($product->productAttributes->isNotEmpty()) {
                    $result = $this->applyVariantCounts(
                        $product,
                        $item['variants'] ?? [],
                        $branchId,
                        $user
                    );

                    $variantsAdjusted += $result['adjusted'];
                    $unitsAdjusted += $result['units'];

                    continue;
                }

                $counted = $this->normalizeCounted($item['counted_quantity'] ?? null);

                if ($counted === null) {
                    continue;
                }

                $this->ensureStockRow('branch_product', 'product_id', $product->id, $branchId);

                $current = (float) (DB::table('branch_product')
                    ->where('product_id', $product->id)
                    ->where('branch_id', $branchId)
                    ->value('current_stock') ?? 0);

                $difference = round($counted - $current, 3);

                if (abs($difference) < 0.0005) {
                    continue;
                }

                $this->applyDifference($product, $difference, $branchId, $user);
                $productsAdjusted++;
                $unitsAdjusted += abs($difference);
            }

            return [
                'products' => $productsAdjusted,
                'variants' => $variantsAdjusted,
                'units' => round($unitsAdjusted, 3),
            ];
        });
    }

    /**
     * Only the variants sent back by the count sheet are touched: a variant the
     * user never counted keeps its current stock.
     *
     * @param  array<int, array<string, mixed>>  $variants
     * @return array{adjusted: int, units: float}
     */
    private function applyVariantCounts(Product $product, array $variants, int $branchId, User $user): array
    {
        $countedByVariant = collect($variants)->keyBy('id');
        $adjusted = 0;
        $units = 0.0;

        foreach ($product->productAttributes as $variant) {
            $counted = $this->normalizeCounted(
                $countedByVariant->get($variant->id)['counted_quantity'] ?? null
            );

            if ($counted === null) {
                continue;
            }

            $this->ensureStockRow('branch_product_attribute', 'product_attribute_id', $variant->id, $branchId);

            $current = (float) (DB::table('branch_product_attribute')
                ->where('product_attribute_id', $variant->id)
                ->where('branch_id', $branchId)
                ->value('current_stock') ?? 0);

            $difference = round($counted - $current, 3);

            if (abs($difference) < 0.0005) {
                continue;
            }

            $this->applyDifference($variant, $difference, $branchId, $user);
            $adjusted++;
            $units += abs($difference);
        }

        return ['adjusted' => $adjusted, 'units' => $units];
    }

    private function normalizeCounted(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(0, round((float) $value, 3));
    }

    /**
     * A product or variant may be attached to the branch without a stock row
     * (older catalogs). Counting it should still create the row at zero.
     */
    private function ensureStockRow(string $table, string $foreignKey, int $id, int $branchId): void
    {
        DB::table($table)->insertOrIgnore([
            $foreignKey => $id,
            'branch_id' => $branchId,
            'current_stock' => 0,
            'reserved_stock' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function applyDifference(
        Product|ProductAttribute $model,
        float $difference,
        int $branchId,
        User $user
    ): void {
        $action = $difference > 0 ? 'restock' : 'deduct';

        $model->applyDirectStockChange(
            $branchId,
            abs($difference),
            $action,
            $user,
            'Conteo de inventario'
        );
    }
}
