<?php

namespace App\Http\Controllers\Api\V1\Products;

use App\Actions\Product\AdjustProductStockAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Products\AdjustProductStockRequest;
use App\Http\Requests\Api\V1\Products\BatchAdjustProductStockRequest;
use App\Services\Products\ProductWriteService;
use Illuminate\Http\JsonResponse;

/**
 * Manual stock adjustments (single product and batch) of the branch.
 */
class ProductStockController extends Controller
{
    public function __construct(private readonly ProductWriteService $writes) {}

    public function store(
        AdjustProductStockRequest $request,
        int $productId,
        AdjustProductStockAction $action
    ): JsonResponse {
        $user = $request->user();
        $product = $this->writes->findForBranch($productId, (int) $user->branch_id);
        $data = $this->writes->normalizeStockAdjustment($product, $request->validated());

        $action->execute($data, $user);

        return response()->json([
            'message' => 'Stock actualizado con éxito en la sucursal.',
            'product' => $this->writes->detailPayload($product, $user),
        ]);
    }

    public function batchStore(
        BatchAdjustProductStockRequest $request,
        AdjustProductStockAction $action
    ): JsonResponse {
        $user = $request->user();
        $data = $this->writes->normalizeBatchStockAdjustment($request->validated(), $user);

        $action->execute($data, $user);

        return response()->json([
            'message' => 'Stock actualizado con éxito en la sucursal para los productos seleccionados.',
        ]);
    }
}
