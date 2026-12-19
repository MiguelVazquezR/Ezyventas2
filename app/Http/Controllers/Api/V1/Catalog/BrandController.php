<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Catalog\DeleteBrandRequest;
use App\Http\Requests\Api\V1\Catalog\IndexBrandRequest;
use App\Http\Requests\Api\V1\Catalog\StoreBrandRequest;
use App\Http\Requests\Api\V1\Catalog\UpdateBrandRequest;
use App\Models\Brand;
use App\Services\Catalog\BrandWriteService;
use Illuminate\Http\JsonResponse;

/**
 * Brands of the subscription for the product form and the product catalog
 * management screen. Brands of another subscription are reported as missing.
 */
class BrandController extends Controller
{
    public function __construct(private readonly BrandWriteService $brands) {}

    public function index(IndexBrandRequest $request): JsonResponse
    {
        $brands = $this->brands->forSubscription($this->subscriptionId($request));

        return response()->json(
            $brands->map(fn (Brand $brand) => $this->brands->payload($brand))->all()
        );
    }

    public function store(StoreBrandRequest $request): JsonResponse
    {
        $brand = $this->brands->create($this->subscriptionId($request), $request->validated());

        return response()->json([
            'message' => 'Marca creada con éxito.',
            'brand' => $this->brands->payload($brand),
        ], 201);
    }

    public function update(UpdateBrandRequest $request, int $brandId): JsonResponse
    {
        $brand = $this->brands->findForSubscription($brandId, $this->subscriptionId($request));
        $updated = $this->brands->update($brand, $request->validated());

        return response()->json([
            'message' => 'Marca actualizada con éxito.',
            'brand' => $this->brands->payload($updated),
        ]);
    }

    public function destroy(DeleteBrandRequest $request, int $brandId): JsonResponse
    {
        $brand = $this->brands->findForSubscription($brandId, $this->subscriptionId($request));
        $blockedMessage = $this->brands->delete($brand);

        if ($blockedMessage !== null) {
            return response()->json(['message' => $blockedMessage], 422);
        }

        return response()->json(['message' => 'Marca eliminada con éxito.']);
    }

    private function subscriptionId(IndexBrandRequest|StoreBrandRequest|UpdateBrandRequest|DeleteBrandRequest $request): int
    {
        return (int) $request->user()->branch->subscription_id;
    }
}
