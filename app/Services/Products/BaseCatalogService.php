<?php

namespace App\Services\Products;

use App\Models\Branch;
use App\Models\Category;
use App\Models\GlobalProduct;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Base catalog of global products: branch-aware listing (with the imported
 * state of every global product) and the import of selected global products
 * into the branch catalog.
 */
class BaseCatalogService
{
    public function __construct(private readonly ProductSlugGenerator $slugs) {}

    /**
     * Page of the base catalog plus the filters metadata the screen needs.
     *
     * @param  array<int, int>  $categoryIds
     * @return array{products: array<string, mixed>, categories: array<int, array{id: int, name: string}>, total_imported_count: int}
     */
    public function paginate(int $branchId, ?string $search, array $categoryIds, int $perPage): array
    {
        $query = GlobalProduct::query()
            ->with(['category', 'media'])
            // The search groups its two LIKEs: without the nested where the OR
            // would escape the category filter and leak unrelated products.
            ->when($search, fn ($q) => $q->where(function ($inner) use ($search) {
                $inner->where('name', 'LIKE', "%{$search}%")
                    ->orWhere('sku', 'LIKE', "%{$search}%");
            }))
            ->when(!empty($categoryIds), fn ($q) => $q->whereIn('category_id', $categoryIds))
            ->orderBy('name');

        $products = $query->paginate($perPage)->withQueryString();

        $importedIds = Product::where('branch_id', $branchId)
            ->whereNotNull('global_product_id')
            ->whereIn('global_product_id', $products->pluck('id'))
            ->pluck('global_product_id')
            ->all();

        $products->through(fn (GlobalProduct $globalProduct) => [
            'id' => $globalProduct->id,
            'name' => $globalProduct->name,
            'sku' => $globalProduct->sku,
            'image_url' => $globalProduct->getFirstMediaUrl('product-general-images') ?: null,
            'category' => $globalProduct->category?->name ?? 'General',
            'suggested_price' => $globalProduct->selling_price,
            'is_imported' => in_array($globalProduct->id, $importedIds, true),
        ]);

        return [
            'products' => $products->toArray(),
            'categories' => $this->categories(),
            'total_imported_count' => $this->totalImportedCount($branchId),
        ];
    }

    /**
     * Global categories that actually have products in the base catalog.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function categories(): array
    {
        return Category::whereNull('subscription_id')
            ->whereHas('globalProducts')
            ->select('id', 'name')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
            ])
            ->all();
    }

    public function totalImportedCount(int $branchId): int
    {
        return Product::where('branch_id', $branchId)
            ->whereNotNull('global_product_id')
            ->count();
    }

    /**
     * Imports the global products that the branch does not own yet: creates the
     * local product, links it to the branch pivot and copies its image. Already
     * imported global products are skipped, so the count only reflects new ones.
     *
     * @param  array<int, int>  $globalProductIds
     */
    public function import(array $globalProductIds, Branch $branch): int
    {
        $importedCount = 0;

        DB::transaction(function () use ($globalProductIds, $branch, &$importedCount) {
            $globalProducts = GlobalProduct::with('media')
                ->whereIn('id', $globalProductIds)
                ->get();

            foreach ($globalProducts as $globalProduct) {
                $alreadyImported = Product::where('branch_id', $branch->id)
                    ->where('global_product_id', $globalProduct->id)
                    ->exists();

                if ($alreadyImported) {
                    continue;
                }

                $newProduct = Product::create([
                    'branch_id' => $branch->id,
                    'global_product_id' => $globalProduct->id,
                    'name' => $globalProduct->name,
                    'sku' => $globalProduct->sku,
                    'description' => $globalProduct->description,
                    'selling_price' => $globalProduct->selling_price,
                    'category_id' => $globalProduct->category_id,
                    'brand_id' => $globalProduct->brand_id,
                    'slug' => $this->slugs->forBranch($globalProduct->name, (int) $branch->id),
                    'show_online' => false,
                ]);

                // The pivot link is required for the product to appear in the
                // inventory listing, the POS catalog and the product detail.
                $newProduct->branches()->attach($branch->id, [
                    'current_stock' => 0,
                    'reserved_stock' => 0,
                    'min_stock' => null,
                    'max_stock' => null,
                    'location' => null,
                ]);

                foreach ($globalProduct->getMedia('product-general-images') as $media) {
                    try {
                        $media->copy($newProduct, 'product-general-images');
                    } catch (\Exception $exception) {
                        Log::warning("Error copying image for global product {$globalProduct->id}: " . $exception->getMessage());
                    }
                }

                $importedCount++;
            }
        });

        return $importedCount;
    }

    /**
     * Removes from the branch catalog the local products that were imported
     * from the given global products, so they can be imported again later.
     * Products created by hand in the branch are never touched.
     *
     * @param  array<int, int>  $globalProductIds
     */
    public function unlink(array $globalProductIds, Branch $branch): int
    {
        $products = Product::where('branch_id', $branch->id)
            ->whereNotNull('global_product_id')
            ->whereIn('global_product_id', $globalProductIds)
            ->get();

        foreach ($products as $product) {
            $product->delete();
        }

        return $products->count();
    }
}
