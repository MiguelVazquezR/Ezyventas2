<?php

namespace App\Http\Controllers\Api\V1\Products;

use App\Actions\Product\CreateProduct;
use App\Actions\Product\UpdateProduct;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Products\BatchDestroyProductsRequest;
use App\Http\Requests\Api\V1\Products\DeleteProductRequest;
use App\Http\Requests\Api\V1\Products\FormOptionsProductRequest;
use App\Http\Requests\Api\V1\Products\IndexProductRequest;
use App\Http\Requests\Api\V1\Products\ShowProductRequest;
use App\Http\Requests\Api\V1\Products\StoreProductRequest;
use App\Http\Requests\Api\V1\Products\ToggleProductVisibilityRequest;
use App\Http\Requests\Api\V1\Products\UpdateProductRequest;
use App\Models\Product;
use App\Services\Products\ProductInventoryService;
use App\Services\Products\ProductWriteService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Inventory products of the branch: listing, detail and the write side of the
 * module (CRUD, visibility toggles and batch deletion).
 */
class ProductController extends Controller
{
    public function __construct(
        private readonly ProductInventoryService $inventory,
        private readonly ProductWriteService $writes,
    ) {}

    public function index(IndexProductRequest $request): JsonResponse
    {
        $branchId = (int) $request->user()->branch_id;
        $filters = $request->filters();

        $baseQuery = $this->inventory->baseQuery($branchId, $filters);
        $counts = $this->inventory->counts($baseQuery, $branchId);

        $query = $this->inventory->applyStockFilter($baseQuery, $branchId, $filters['stock']);
        $this->inventory->applySort($query, $branchId, $filters['sort_field'], $filters['sort_order']);

        $products = $query->paginate($request->perPage())->withQueryString();
        $products->through(fn (Product $product) => $this->inventory->payload($product, $branchId));

        return response()->json(array_merge(
            $products->toArray(),
            ['counts' => $counts],
            $this->writes->planMeta($request->user())
        ));
    }

    public function show(ShowProductRequest $request, int $productId): JsonResponse
    {
        $branchId = (int) $request->user()->branch_id;
        $product = $this->inventory->findForBranch($productId, $branchId);

        if (!$product) {
            throw new NotFoundHttpException('Recurso no encontrado.');
        }

        return response()->json($this->inventory->detailPayload($product, $branchId));
    }

    public function formOptions(FormOptionsProductRequest $request): JsonResponse
    {
        return response()->json($this->writes->formOptions($request->user()));
    }

    public function store(StoreProductRequest $request, CreateProduct $createProduct): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $this->writes->assertCanCreate($user, $validated);

        $product = $createProduct->execute(
            $this->writes->productData($validated),
            $validated['composite_items'] ?? [],
            $this->writes->branchIds($validated, $user),
            $user,
            $this->writes->files($request),
        );

        return response()->json([
            'message' => 'Producto creado con éxito.',
            'product' => $this->writes->detailPayload($product, $user),
        ], 201);
    }

    public function update(
        UpdateProductRequest $request,
        int $productId,
        UpdateProduct $updateProduct
    ): JsonResponse {
        $user = $request->user();
        $product = $this->writes->findForBranch($productId, (int) $user->branch_id);
        $validated = $request->validated();
        $this->writes->assertCanUpdate($user, $validated);

        $updated = $updateProduct->execute(
            $product,
            $this->writes->productData($validated),
            $validated['composite_items'] ?? [],
            $this->writes->branchIds($validated, $user),
            $user,
            $this->writes->files($request),
            $validated['deleted_media_ids'] ?? [],
            $validated['variant_image_keys'] ?? [],
        );

        return response()->json([
            'message' => 'Producto actualizado con éxito.',
            'product' => $this->writes->detailPayload($updated, $user),
        ]);
    }

    public function destroy(DeleteProductRequest $request, int $productId): JsonResponse
    {
        $product = $this->writes->findForBranch($productId, (int) $request->user()->branch_id);
        $this->writes->delete($product);

        return response()->json(['message' => 'Producto eliminado con éxito.']);
    }

    public function batchDestroy(BatchDestroyProductsRequest $request): JsonResponse
    {
        $deleted = $this->writes->deleteBatch(
            array_map('intval', $request->validated('ids')),
            $request->user()
        );

        return response()->json([
            'message' => 'Productos seleccionados eliminados con éxito.',
            'deleted' => $deleted,
        ]);
    }

    public function togglePos(ToggleProductVisibilityRequest $request, int $productId): JsonResponse
    {
        return $this->toggle($request, $productId, 'show_in_pos', [
            true => 'El producto ahora es visible en el punto de venta.',
            false => 'El producto ahora está oculto del punto de venta.',
        ]);
    }

    public function toggleOnline(ToggleProductVisibilityRequest $request, int $productId): JsonResponse
    {
        return $this->toggle($request, $productId, 'show_online', [
            true => 'El producto ahora es visible en tu tienda en línea.',
            false => 'El producto ahora está oculto de tu tienda en línea.',
        ]);
    }

    public function toggleFeatured(ToggleProductVisibilityRequest $request, int $productId): JsonResponse
    {
        return $this->toggle($request, $productId, 'is_featured', [
            true => 'El producto ahora es destacado en tu tienda en línea.',
            false => 'El producto ya no es destacado.',
        ]);
    }

    /**
     * @param  array<bool, string>  $messages
     */
    private function toggle(
        ToggleProductVisibilityRequest $request,
        int $productId,
        string $field,
        array $messages
    ): JsonResponse {
        $user = $request->user();
        $product = $this->writes->findForBranch($productId, (int) $user->branch_id);
        $visible = $this->writes->toggleVisibility($product, $field);

        return response()->json([
            'message' => $messages[$visible],
            'product' => $this->writes->detailPayload($product, $user),
        ]);
    }
}
