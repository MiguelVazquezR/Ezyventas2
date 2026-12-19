<?php

namespace App\Http\Controllers\Api\V1\Products;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Products\ExportProductsRequest;
use App\Http\Requests\Api\V1\Products\ImportProductsRequest;
use App\Services\Products\ProductTransferService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Import and export of the products of the subscription: the counters shown
 * before exporting, the Excel download and the Excel upload.
 */
class ProductTransferController extends Controller
{
    public function __construct(private readonly ProductTransferService $transfer) {}

    public function exportInfo(ExportProductsRequest $request): JsonResponse
    {
        return response()->json($this->transfer->counts($request->user()));
    }

    public function export(ExportProductsRequest $request): BinaryFileResponse
    {
        return $this->transfer->download();
    }

    public function import(ImportProductsRequest $request): JsonResponse
    {
        $importedCount = $this->transfer->import($request->file('file'), $request->user());

        return response()->json([
            'message' => $this->importedMessage($importedCount),
            'imported_count' => $importedCount,
        ]);
    }

    private function importedMessage(int $importedCount): string
    {
        if ($importedCount === 0) {
            return 'El archivo no contiene productos para importar.';
        }

        return $importedCount === 1
            ? 'Se ha importado 1 producto correctamente.'
            : "Se han importado {$importedCount} productos correctamente.";
    }
}
