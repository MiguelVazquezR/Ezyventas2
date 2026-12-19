<?php

namespace App\Http\Controllers\Api\V1\Products;

use App\Actions\Product\SaveInventoryCountAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Products\SearchInventoryCountRequest;
use App\Http\Requests\Api\V1\Products\StoreInventoryCountRequest;
use App\Services\Product\InventoryCountService;
use Illuminate\Http\JsonResponse;

/**
 * Physical inventory count sheet: product lookup and save of counted units.
 */
class ProductInventoryCountController extends Controller
{
    public function search(
        SearchInventoryCountRequest $request,
        InventoryCountService $inventoryCountService
    ): JsonResponse {
        $matches = $inventoryCountService->search(
            (int) $request->user()->branch_id,
            (string) $request->validated('query')
        );

        return response()->json($matches->values()->all());
    }

    public function store(
        StoreInventoryCountRequest $request,
        SaveInventoryCountAction $action
    ): JsonResponse {
        $result = $action->execute($request->validated('items'), $request->user());

        return response()->json([
            'message' => 'Conteo de inventario guardado con éxito.',
            'result' => $result,
        ]);
    }
}
