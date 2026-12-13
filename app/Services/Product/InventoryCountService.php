<?php

namespace App\Services\Product;

use App\Models\Product;
use App\Models\ProductAttribute;
use App\Support\ProductVariants\VariantImageKey;
use Illuminate\Support\Collection;

/**
 * Builds the product matches the inventory count screen needs: one row per
 * product with its branch stock and, when it applies, every variant with its
 * own stock.
 */
class InventoryCountService
{
    /**
     * Products that can be physically counted in the branch. Kits are excluded
     * on purpose: their stock lives in the components, not in the kit itself.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function search(int $branchId, string $query, int $limit = 10): Collection
    {
        $term = trim($query);

        if ($term === '') {
            return collect();
        }

        $normalizedTerm = mb_strtolower($term);
        $like = "%{$term}%";

        return Product::query()
            ->whereHas('branches', fn ($q) => $q->where('branches.id', $branchId))
            ->whereDoesntHave('components')
            ->where(function ($q) use ($like, $normalizedTerm) {
                $q->where('products.sku', 'like', $like)
                    ->orWhere('products.name', 'like', $like)
                    ->orWhereHas('productAttributes', fn ($sub) => $sub->where('sku_suffix', 'like', $like))
                    // Labels often print the parent SKU plus the variant suffix
                    // (TSHIRT-001-ROJO-M), so the composed code must match too.
                    ->orWhere(function ($composed) use ($normalizedTerm) {
                        $composed->whereExists(function ($exists) use ($normalizedTerm) {
                            $exists->selectRaw('1')
                                ->from('product_attributes as scan_variants')
                                ->whereColumn('scan_variants.product_id', 'products.id')
                                ->whereRaw(
                                    "LOWER(CONCAT(COALESCE(products.sku, ''), COALESCE(scan_variants.sku_suffix, ''))) = ?",
                                    [$normalizedTerm]
                                );
                        });
                    });
            })
            ->with([
                'media',
                'branches' => fn ($q) => $q->where('branches.id', $branchId),
                'productAttributes.branches' => fn ($q) => $q->where('branches.id', $branchId),
            ])
            ->limit($limit)
            ->get(['id', 'name', 'sku'])
            ->map(fn (Product $product) => $this->formatProduct($product, $normalizedTerm))
            // The exact barcode / SKU always lands first so a scanner can add it blindly.
            ->sortByDesc('exact')
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProduct(Product $product, string $normalizedTerm): array
    {
        $pivot = $product->branches->first()?->pivot;
        $generalImage = $product->getMedia('product-general-images')->first()?->getUrl();

        // Each combination owns its photo under its `variant_key`; a variant
        // without a photo of its own is shown with the product photo.
        $variantImages = $product->getMedia('product-variant-images')
            ->filter(fn ($media) => (string) $media->getCustomProperty('variant_key') !== '')
            ->keyBy(fn ($media) => (string) $media->getCustomProperty('variant_key'));

        $variants = $product->productAttributes
            ->map(function (ProductAttribute $variant) use ($product, $generalImage, $variantImages) {
                $variantPivot = $variant->branches->first()?->pivot;
                $variantImage = $variantImages
                    ->get(VariantImageKey::make((array) $variant->attributes))
                    ?->getUrl();

                return [
                    'id' => $variant->id,
                    'label' => implode(' / ', array_values((array) $variant->attributes)),
                    'sku' => $variant->sku_suffix ?: $product->sku,
                    'current_stock' => (float) ($variantPivot->current_stock ?? 0),
                    'reserved_stock' => (float) ($variantPivot->reserved_stock ?? 0),
                    'image_url' => $variantImage ?: $generalImage,
                ];
            })
            ->values();

        $matchedVariant = $product->productAttributes->first(
            fn (ProductAttribute $variant) => $this->matchesVariantCode($variant, $product->sku, $normalizedTerm)
        );

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'image_url' => $generalImage,
            'current_stock' => (float) ($pivot->current_stock ?? 0),
            'reserved_stock' => (float) ($pivot->reserved_stock ?? 0),
            'has_variants' => $variants->isNotEmpty(),
            'variants' => $variants,
            'matched_variant_id' => $matchedVariant?->id,
            'exact' => $matchedVariant !== null
                || mb_strtolower((string) $product->sku) === $normalizedTerm,
        ];
    }

    /**
     * A variant barcode may be its suffix alone (-ROJO-M) or the parent SKU
     * followed by the suffix (TSHIRT-001-ROJO-M).
     */
    private function matchesVariantCode(
        ProductAttribute $variant,
        ?string $productSku,
        string $normalizedTerm
    ): bool {
        $suffix = mb_strtolower(trim((string) $variant->sku_suffix));

        if ($suffix === '') {
            return false;
        }

        $candidates = [$suffix, ltrim($suffix, '-')];
        $normalizedSku = mb_strtolower((string) $productSku);

        if ($normalizedSku !== '') {
            $candidates[] = $normalizedSku.$suffix;
        }

        return in_array($normalizedTerm, $candidates, true);
    }
}
