<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Catalog\DeleteCategoryRequest;
use App\Http\Requests\Api\V1\Catalog\IndexCategoryRequest;
use App\Http\Requests\Api\V1\Catalog\StoreCategoryRequest;
use App\Http\Requests\Api\V1\Catalog\UpdateCategoryRequest;
use App\Services\Catalog\CategoryCatalogService;
use App\Services\Catalog\CategoryWriteService;
use Illuminate\Http\JsonResponse;

/**
 * Product and service categories of the subscription, including the write
 * side used by the product catalog management screen. Global categories are
 * read only and categories of another subscription are reported as missing.
 */
class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryCatalogService $categories,
        private readonly CategoryWriteService $writes,
    ) {}

    public function index(IndexCategoryRequest $request): JsonResponse
    {
        $subscriptionId = (int) $request->user()->branch->subscription_id;

        return response()->json($this->categories->forSubscription($subscriptionId, $request->type()));
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->writes->create($this->subscriptionId($request), $request->validated());

        return response()->json([
            'message' => 'Categoría creada con éxito.',
            'category' => $this->writes->payload($category),
        ], 201);
    }

    public function update(UpdateCategoryRequest $request, int $categoryId): JsonResponse
    {
        $category = $this->writes->findForSubscription($categoryId, $this->subscriptionId($request));
        $updated = $this->writes->update($category, $request->validated());

        return response()->json([
            'message' => 'Categoría actualizada con éxito.',
            'category' => $this->writes->payload($updated),
        ]);
    }

    public function destroy(DeleteCategoryRequest $request, int $categoryId): JsonResponse
    {
        $category = $this->writes->findForSubscription($categoryId, $this->subscriptionId($request));
        $blockedMessage = $this->writes->delete($category);

        if ($blockedMessage !== null) {
            return response()->json(['message' => $blockedMessage], 422);
        }

        return response()->json(['message' => 'Categoría eliminada con éxito.']);
    }

    private function subscriptionId(
        IndexCategoryRequest|StoreCategoryRequest|UpdateCategoryRequest|DeleteCategoryRequest $request
    ): int {
        return (int) $request->user()->branch->subscription_id;
    }
}
