<?php

namespace App\Services\Products;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Write side of the products module: tenant scoped lookups, plan limits,
 * payload/file normalization and the visibility toggles shared by the API.
 */
class ProductWriteService
{
    public function __construct(private readonly ProductInventoryService $inventory) {}

    public function findForBranch(int $productId, int $branchId): Product
    {
        $product = $this->inventory->findForBranch($productId, $branchId);

        if (!$product) {
            throw new NotFoundHttpException('Recurso no encontrado.');
        }

        return $product;
    }

    /**
     * Catalogs used by the create/edit form of the mobile app.
     *
     * @return array<string, mixed>
     */
    public function formOptions(User $user): array
    {
        $subscriptionId = (int) $user->branch->subscription_id;

        return array_merge([
            'categories' => Category::where('subscription_id', $subscriptionId)
                ->where('type', 'product')
                ->orderBy('name')
                ->get(['id', 'name']),
            'brands' => Brand::where('subscription_id', $subscriptionId)
                ->orderBy('name')
                ->get(['id', 'name']),
            'providers' => Provider::where('subscription_id', $subscriptionId)
                ->orderBy('name')
                ->get(['id', 'name']),
            'branches' => Branch::where('subscription_id', $subscriptionId)
                ->orderBy('name')
                ->get(['id', 'name']),
            'current_branch_id' => (int) $user->branch_id,
        ], $this->planMeta($user));
    }

    /**
     * @return array{product_limit: int, product_usage: int, limit_reached: bool}
     */
    public function planMeta(User $user): array
    {
        $subscription = $user->branch->subscription;
        $currentVersion = $subscription->currentVersion();
        $limitItem = $currentVersion
            ? $currentVersion->items()->where('item_key', 'limit_products')->first()
            : null;
        $limit = $limitItem ? (int) $limitItem->quantity : -1;
        $usage = (int) $subscription->products_count;

        return [
            'product_limit' => $limit,
            'product_usage' => $usage,
            'limit_reached' => $limit !== -1 && $usage >= $limit,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assertCanCreate(User $user, array $data): void
    {
        $newItems = 1;

        if (($data['product_type'] ?? '') === 'variant' && !empty($data['variants_matrix'])) {
            $newItems += count($data['variants_matrix']);
        }

        if ($user->branch->subscription->hasReachedProductLimit($newItems)) {
            throw ValidationException::withMessages([
                'product_type' => 'Excedes tu límite de productos. Mejora tu suscripción.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assertCanUpdate(User $user, array $data): void
    {
        if (($data['product_type'] ?? '') !== 'variant' || empty($data['variants_matrix'])) {
            return;
        }

        $newVariants = collect($data['variants_matrix'])
            ->filter(fn (array $variant) => empty($variant['id']))
            ->count();

        if ($newVariants > 0 && $user->branch->subscription->hasReachedProductLimit($newVariants)) {
            throw ValidationException::withMessages([
                'variants_matrix' => 'No puedes agregar estas variantes porque excedes el límite de productos de tu plan.',
            ]);
        }
    }

    /**
     * Product attributes accepted by CreateProduct/UpdateProduct.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function productData(array $validated): array
    {
        return collect($validated)->except([
            'composite_items',
            'deleted_media_ids',
            'general_images',
            'variant_images',
            'variant_image_keys',
            'branch_ids',
        ])->toArray();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<int, int>
     */
    public function branchIds(array $validated, User $user): array
    {
        $branchIds = $validated['branch_ids'] ?? [$user->branch_id];

        return array_values(array_map('intval', (array) $branchIds));
    }

    /**
     * @return array{general_images: array<int|string, mixed>, variant_images: array<int|string, mixed>}
     */
    public function files(Request $request): array
    {
        return [
            'general_images' => $this->normalizeFiles($request->file('general_images')),
            'variant_images' => $this->normalizeFiles($request->file('variant_images'), true),
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function normalizeFiles(mixed $files, bool $keepKeys = false): array
    {
        if ($files === null) {
            return [];
        }

        if (!is_array($files)) {
            return [$files];
        }

        return $keepKeys ? $files : array_values($files);
    }

    /**
     * Fresh detail payload after a write (includes media and form fields).
     *
     * @return array<string, mixed>
     */
    public function detailPayload(Product $product, User $user): array
    {
        $fresh = $this->inventory->findForBranch($product->id, (int) $user->branch_id) ?? $product;

        return $this->inventory->detailPayload($fresh, (int) $user->branch_id);
    }

    public function toggleVisibility(Product $product, string $field): bool
    {
        $product->update([$field => !$product->getAttribute($field)]);

        return (bool) $product->getAttribute($field);
    }

    public function delete(Product $product): void
    {
        $product->delete();
    }

    /**
     * @param  array<int, int>  $ids
     */
    public function deleteBatch(array $ids, User $user): int
    {
        return Product::whereIn('id', $ids)
            ->whereHas('branches', fn ($query) => $query->where('branches.id', $user->branch_id))
            ->delete();
    }

    /**
     * Normalizes a single stock adjustment and verifies the variants belong to
     * the product of the current branch.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function normalizeStockAdjustment(Product $product, array $validated): array
    {
        if (($validated['type'] ?? '') === 'variant') {
            $this->assertVariantsBelong($product, $validated['variants'] ?? []);
        }

        $validated['product_id'] = $product->id;

        return $validated;
    }

    /**
     * Batch adjustments only accept products of the current branch and variants
     * that belong to each product.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function normalizeBatchStockAdjustment(array $validated, User $user): array
    {
        $products = $validated['products'] ?? [];
        $ids = collect($products)->pluck('id')->map(fn ($id) => (int) $id)->unique()->values();

        $owned = Product::query()
            ->whereIn('id', $ids)
            ->whereHas('branches', fn ($query) => $query->where('branches.id', $user->branch_id))
            ->with('productAttributes:id,product_id')
            ->get()
            ->keyBy('id');

        foreach ($products as $index => $item) {
            $product = $owned->get((int) ($item['id'] ?? 0));

            if (!$product) {
                throw ValidationException::withMessages([
                    "products.{$index}.id" => 'Uno de los productos seleccionados no pertenece a esta sucursal.',
                ]);
            }

            if (($item['type'] ?? '') === 'variant') {
                $this->assertVariantsBelong($product, $item['variants'] ?? [], "products.{$index}.variants");
            }
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function assertLayawayVariantsBelong(Product $product, array $data): void
    {
        if (!empty($data['variants'])) {
            $this->assertVariantsBelong($product, $data['variants'], 'variants');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $variants
     */
    private function assertVariantsBelong(Product $product, array $variants, string $errorKey = 'variants'): void
    {
        $ids = collect($variants)->pluck('id')->map(fn ($id) => (int) $id)->unique();
        $owned = ProductAttribute::where('product_id', $product->id)
            ->whereIn('id', $ids)
            ->pluck('id');

        if ($ids->diff($owned)->isNotEmpty()) {
            throw ValidationException::withMessages([
                $errorKey => 'Una de las variantes no pertenece a este producto.',
            ]);
        }
    }
}
