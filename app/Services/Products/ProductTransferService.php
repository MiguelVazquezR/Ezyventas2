<?php

namespace App\Services\Products;

use App\Exports\ProductsExport;
use App\Imports\ProductRowsImport;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Import and export of the products of the subscription: the counters shown
 * before exporting, the Excel download and the Excel upload into the branch
 * catalog (products plus their initial branch stock).
 */
class ProductTransferService
{
    public function __construct(private readonly ProductSlugGenerator $slugs) {}

    /**
     * @return array{own_products: int, catalog_products: int}
     */
    public function counts(User $user): array
    {
        $subscriptionId = (int) $user->branch->subscription_id;

        return [
            'own_products' => $this->productsQuery($subscriptionId)
                ->whereNull('global_product_id')
                ->count(),
            'catalog_products' => $this->productsQuery($subscriptionId)
                ->whereNotNull('global_product_id')
                ->count(),
        ];
    }

    public function download(): BinaryFileResponse
    {
        return Excel::download(new ProductsExport(), 'productos.xlsx');
    }

    /**
     * Imports the rows of the Excel file as products of the user branch. Rows
     * without a name are ignored, unknown categories and brands stay empty and
     * the stock columns are stored in the branch pivot of every product.
     */
    public function import(UploadedFile $file, User $user): int
    {
        /** @var Collection<int, Collection<string, mixed>> $rows */
        $rows = Excel::toCollection(new ProductRowsImport(), $file)->first() ?? collect();

        $subscriptionId = (int) $user->branch->subscription_id;
        $branchId = (int) $user->branch_id;

        $categories = Category::where('subscription_id', $subscriptionId)->pluck('id', 'name');
        $brands = Brand::where('subscription_id', $subscriptionId)->pluck('id', 'name');

        $importedCount = 0;

        DB::transaction(function () use ($rows, $categories, $brands, $branchId, &$importedCount) {
            foreach ($rows as $row) {
                $name = trim((string) ($row['nombre'] ?? ''));

                if ($name === '') {
                    continue;
                }

                $product = Product::create([
                    'name' => $name,
                    'sku' => $this->nullableString($row['sku'] ?? null),
                    'description' => $this->nullableString($row['descripcion'] ?? null),
                    'selling_price' => $this->decimal($row['precio_de_venta'] ?? null) ?? 0,
                    'cost_price' => $this->decimal($row['precio_de_compra'] ?? null),
                    'category_id' => $categories->get($this->nullableString($row['categoria'] ?? null)),
                    'brand_id' => $brands->get($this->nullableString($row['marca'] ?? null)),
                    'branch_id' => $branchId,
                    'slug' => $this->slugs->forBranch($name, $branchId),
                    'show_online' => false,
                ]);

                $product->branches()->attach($branchId, [
                    'current_stock' => $this->decimal($row['stock_actual'] ?? null) ?? 0,
                    'reserved_stock' => 0,
                    'min_stock' => $this->decimal($row['stock_minimo'] ?? null),
                    'max_stock' => $this->decimal($row['stock_maximo'] ?? null),
                    'location' => null,
                ]);

                $importedCount++;
            }
        });

        return $importedCount;
    }

    private function productsQuery(int $subscriptionId): Builder
    {
        return Product::whereHas('branch', fn (Builder $query) => $query->where('subscription_id', $subscriptionId));
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function decimal(mixed $value): ?float
    {
        if (!is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }
}
