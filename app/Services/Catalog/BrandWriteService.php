<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Write side of the brands of the subscription: listing, creation, rename and
 * deletion guarded by the products that still use the brand.
 */
class BrandWriteService
{
    /**
     * @return Collection<int, Brand>
     */
    public function forSubscription(int $subscriptionId): Collection
    {
        return Brand::where('subscription_id', $subscriptionId)
            ->orderBy('name')
            ->get();
    }

    public function findForSubscription(int $brandId, int $subscriptionId): Brand
    {
        $brand = Brand::where('subscription_id', $subscriptionId)->find($brandId);

        if (!$brand) {
            throw new NotFoundHttpException('Recurso no encontrado.');
        }

        return $brand;
    }

    /**
     * @param  array{name: string}  $data
     */
    public function create(int $subscriptionId, array $data): Brand
    {
        return Brand::create([
            'name' => $data['name'],
            'subscription_id' => $subscriptionId,
        ]);
    }

    /**
     * @param  array{name: string}  $data
     */
    public function update(Brand $brand, array $data): Brand
    {
        $brand->update(['name' => $data['name']]);

        return $brand;
    }

    /**
     * Deletes the brand. Returns null on success or the Spanish reason why the
     * brand cannot be deleted when one or more products still use it.
     */
    public function delete(Brand $brand): ?string
    {
        if ($brand->products()->exists()) {
            return 'No se puede eliminar la marca "' . $brand->name . '" porque ya está asignada a uno o más productos.';
        }

        $brand->delete();

        return null;
    }

    /**
     * @return array{id: int, name: string}
     */
    public function payload(Brand $brand): array
    {
        return [
            'id' => $brand->id,
            'name' => $brand->name,
        ];
    }
}
