<?php

namespace App\Services\Products;

use App\Models\Product;
use App\Models\ProductAttribute;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Read model of the products inventory of a branch.
 *
 * The web ProductController::index builds its table from the same query
 * scopes; keeping the logic here means the mobile list, counts, sorting and
 * stock math match the web without duplicating SQL in the API controller.
 */
class ProductInventoryService
{
    /**
     * Inventory query of the branch with search, category and reserved filters.
     *
     * Hidden-from-POS products are included on purpose: this is the management
     * listing, not the sales catalog.
     *
     * @param  array<string, mixed>  $filters
     */
    public function baseQuery(int $branchId, array $filters = []): Builder
    {
        $query = Product::query()
            ->whereHas('branches', fn (Builder $q) => $q->where('branches.id', $branchId))
            ->with([
                'media',
                'category:id,name',
                'brand:id,name',
                'provider:id,name',
                'branches',
                'productAttributes.branches' => fn ($q) => $q->where('branches.id', $branchId),
                'components.componentable' => function (MorphTo $morphTo) {
                    $morphTo->morphWith([
                        ProductAttribute::class => ['product'],
                    ]);
                },
            ]);

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if (!empty($filters['category_id'])) {
            $query->where('products.category_id', (int) $filters['category_id']);
        }

        $reserved = (string) ($filters['reserved'] ?? 'all');

        if ($reserved === 'with_reserved') {
            $query->withReservedStock($branchId);
        } elseif ($reserved === 'without_reserved') {
            $query->withoutReservedStock($branchId);
        }

        return $query;
    }

    /**
     * Stock pill counters, calculated before applying the stock filter so the
     * user always sees the total of every pill (same as the web).
     *
     * @return array{all: int, low: int, out: int}
     */
    public function counts(Builder $query, int $branchId): array
    {
        return [
            'all' => (clone $query)->count(),
            'low' => (clone $query)->stockLevel($branchId, 'low')->count(),
            'out' => (clone $query)->stockLevel($branchId, 'out')->count(),
        ];
    }

    /**
     * Applies the active stock pill (`low` / `out`).
     */
    public function applyStockFilter(Builder $query, int $branchId, string $stock): Builder
    {
        if (in_array($stock, ['low', 'out'], true)) {
            return $query->stockLevel($branchId, $stock);
        }

        return $query;
    }

    /**
     * Applies the whitelisted order of the web toolbar.
     */
    public function applySort(
        Builder $query,
        int $branchId,
        string $sortField,
        string $sortOrder,
    ): Builder {
        $direction = $sortOrder === 'asc' ? 'asc' : 'desc';

        if ($sortField === 'current_stock') {
            $available = Product::availableStockSql();

            return $query
                ->orderByRaw("{$available} {$direction}", [$branchId, $branchId])
                ->orderBy('products.id');
        }

        if (in_array($sortField, ['name', 'selling_price', 'created_at'], true)) {
            return $query
                ->orderBy("products.{$sortField}", $direction)
                ->orderBy('products.id');
        }

        return $query->orderBy('products.created_at', 'desc')->orderBy('products.id');
    }

    /**
     * Finds one product of the branch, or null when it belongs to another one.
     */
    public function findForBranch(int $productId, int $branchId): ?Product
    {
        return $this->baseQuery($branchId)->find($productId);
    }

    /**
     * List payload shown in the inventory cards.
     *
     * @return array<string, mixed>
     */
    public function payload(Product $product, int $branchId): array
    {
        $pivot = $product->branches->where('id', $branchId)->first()?->pivot;
        $variants = $product->relationLoaded('productAttributes')
            ? $product->productAttributes
            : collect();
        $hasVariants = $variants->isNotEmpty();

        if ($hasVariants) {
            $currentStock = $variants->sum(
                fn ($variant) => (float) ($variant->branches->where('id', $branchId)->first()?->pivot->current_stock ?? 0)
            );
            $reservedStock = $variants->sum(
                fn ($variant) => (float) ($variant->branches->where('id', $branchId)->first()?->pivot->reserved_stock ?? 0)
            );
        } else {
            $currentStock = (float) ($pivot->current_stock ?? 0);
            $reservedStock = (float) ($pivot->reserved_stock ?? 0);
        }

        $negativeVariants = $variants->filter(function ($variant) use ($branchId) {
            $variantPivot = $variant->branches->where('id', $branchId)->first()?->pivot;
            $current = (float) ($variantPivot->current_stock ?? 0);
            $reserved = (float) ($variantPivot->reserved_stock ?? 0);

            return ($current - $reserved) < 0;
        })->count();

        $images = $product->getMedia('product-general-images')->map->getUrl()->values();

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'selling_price' => (string) $product->selling_price,
            'category' => $product->category ? [
                'id' => $product->category->id,
                'name' => $product->category->name,
            ] : null,
            'image' => $images->first(),
            'general_images' => $images->all(),
            'current_stock' => round($currentStock, 3),
            'reserved_stock' => round($reservedStock, 3),
            'available_stock' => round($currentStock - $reservedStock, 3),
            'min_stock' => $pivot?->min_stock !== null ? (float) $pivot->min_stock : null,
            'max_stock' => $pivot?->max_stock !== null ? (float) $pivot->max_stock : null,
            'location' => $pivot?->location,
            'is_bulk' => (bool) $product->is_bulk,
            'measure_unit' => $product->measure_unit,
            'show_in_pos' => (bool) $product->show_in_pos,
            'show_online' => (bool) $product->show_online,
            'is_featured' => (bool) $product->is_featured,
            'is_composite' => $product->relationLoaded('components') && $product->components->isNotEmpty(),
            'variants_count' => $variants->count(),
            'negative_variants_count' => $negativeVariants,
        ];
    }

    /**
     * Detail payload: list fields plus description, variants and components.
     *
     * @return array<string, mixed>
     */
    public function detailPayload(Product $product, int $branchId): array
    {
        return array_merge($this->payload($product, $branchId), [
            'description' => $product->description,
            'category_id' => $product->category_id,
            'brand_id' => $product->brand_id,
            'provider_id' => $product->provider_id,
            'brand' => $product->brand ? [
                'id' => $product->brand->id,
                'name' => $product->brand->name,
            ] : null,
            'provider' => $product->provider ? [
                'id' => $product->provider->id,
                'name' => $product->provider->name,
            ] : null,
            'cost_price' => $product->cost_price !== null ? (string) $product->cost_price : null,
            'sat_product_code' => $product->sat_product_code,
            'sat_unit_code' => $product->sat_unit_code,
            'price_tiers' => $product->price_tiers ?? [],
            'online_price' => $product->online_price !== null ? (string) $product->online_price : null,
            'requires_shipping' => (bool) $product->requires_shipping,
            'weight' => $product->weight !== null ? (string) $product->weight : null,
            'length' => $product->length !== null ? (string) $product->length : null,
            'width' => $product->width !== null ? (string) $product->width : null,
            'height' => $product->height !== null ? (string) $product->height : null,
            'delivery_days' => $product->delivery_days,
            'tags' => $product->tags,
            'is_on_sale' => (bool) $product->is_on_sale,
            'sale_price' => $product->sale_price !== null ? (string) $product->sale_price : null,
            'created_at' => $product->created_at?->toDateTimeString(),
            'branch_ids' => $product->branches->pluck('id')->values()->all(),
            'media' => $product->media->map(fn ($media) => [
                'id' => $media->id,
                'collection_name' => $media->collection_name,
                'url' => $media->getUrl(),
                'original_url' => $media->getUrl(),
                'custom_properties' => $media->custom_properties ?? [],
            ])->values()->all(),
            'variants' => $product->productAttributes->map(function ($variant) use ($branchId, $product) {
                $pivot = $variant->branches->where('id', $branchId)->first()?->pivot;
                $current = (float) ($pivot->current_stock ?? 0);
                $reserved = (float) ($pivot->reserved_stock ?? 0);

                return [
                    'id' => $variant->id,
                    'attributes' => $variant->attributes ?? [],
                    'sku_suffix' => $variant->sku_suffix,
                    'location' => $pivot?->location,
                    'current_stock' => round($current, 3),
                    'reserved_stock' => round($reserved, 3),
                    'available_stock' => round($current - $reserved, 3),
                    'min_stock' => $pivot?->min_stock !== null ? (float) $pivot->min_stock : null,
                    'max_stock' => $pivot?->max_stock !== null ? (float) $pivot->max_stock : null,
                    'selling_price_modifier' => (float) $variant->selling_price_modifier,
                    'final_price' => (float) $product->selling_price + (float) $variant->selling_price_modifier,
                ];
            })->values()->all(),
            'components' => $product->components->map(function ($component) {
                $itemable = $component->componentable;
                $name = $itemable?->name ?? 'Componente';

                if ($component->componentable_type === ProductAttribute::class && $itemable) {
                    $parentName = $itemable->product?->name ?? 'Producto';
                    $name = trim($parentName . ' · ' . implode(' ', array_values((array) $itemable->attributes)));
                }

                return [
                    'id' => $component->id,
                    'component_id' => $component->componentable_id,
                    'component_type' => class_basename($component->componentable_type),
                    'type' => $component->componentable_type,
                    'name' => $name,
                    'quantity' => (float) $component->quantity,
                ];
            })->values()->all(),
        ]);
    }
}
