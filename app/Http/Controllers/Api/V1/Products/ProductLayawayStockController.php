<?php

namespace App\Http\Controllers\Api\V1\Products;

use App\Actions\Product\AdjustLayawayStockAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Products\AdjustLayawayStockRequest;
use App\Services\Products\ProductWriteService;
use Illuminate\Http\JsonResponse;

/**
 * Adjustment of reserved/available stock of a product and its variants.
 */
class ProductLayawayStockController extends Controller
{
    public function __construct(private readonly ProductWriteService $writes) {}

    public function update(
        AdjustLayawayStockRequest $request,
        int $productId,
        AdjustLayawayStockAction $action
    ): JsonResponse {
        $user = $request->user();
        $product = $this->writes->findForBranch($productId, (int) $user->branch_id);
        $data = $request->validated();
        $this->writes->assertLayawayVariantsBelong($product, $data);

        $action->execute($product, $data, $user);

        return response()->json([
            'message' => 'Ajuste de apartados guardado correctamente.',
            'product' => $this->writes->detailPayload($product, $user),
        ]);
    }
}
