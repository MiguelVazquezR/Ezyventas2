<?php

namespace App\Http\Controllers\Api\V1\Products;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Products\ImportBaseCatalogRequest;
use App\Http\Requests\Api\V1\Products\IndexBaseCatalogRequest;
use App\Http\Requests\Api\V1\Products\UnlinkBaseCatalogRequest;
use App\Services\Products\BaseCatalogService;
use Illuminate\Http\JsonResponse;

/**
 * Base catalog of global products: branch-aware listing with the imported
 * state of every product, the import of the selected global products into the
 * branch catalog and the unlink that removes those imports again.
 */
class BaseCatalogController extends Controller
{
    public function __construct(private readonly BaseCatalogService $baseCatalog) {}

    public function index(IndexBaseCatalogRequest $request): JsonResponse
    {
        $branchId = (int) $request->user()->branch_id;
        $filters = $request->filters();

        return response()->json($this->baseCatalog->paginate(
            $branchId,
            $filters['search'],
            $filters['category_ids'],
            $request->perPage(),
        ));
    }

    public function import(ImportBaseCatalogRequest $request): JsonResponse
    {
        $user = $request->user();
        $importedCount = $this->baseCatalog->import(
            array_map('intval', $request->validated('products')),
            $user->branch,
        );

        return response()->json([
            'message' => $this->importedMessage($importedCount),
            'imported_count' => $importedCount,
            'total_imported_count' => $this->baseCatalog->totalImportedCount((int) $user->branch_id),
        ]);
    }

    public function unlink(UnlinkBaseCatalogRequest $request): JsonResponse
    {
        $user = $request->user();
        $unlinkedCount = $this->baseCatalog->unlink(
            array_map('intval', $request->validated('products')),
            $user->branch,
        );

        return response()->json([
            'message' => $this->unlinkedMessage($unlinkedCount),
            'unlinked_count' => $unlinkedCount,
            'total_imported_count' => $this->baseCatalog->totalImportedCount((int) $user->branch_id),
        ]);
    }

    private function importedMessage(int $importedCount): string
    {
        if ($importedCount === 0) {
            return 'Los productos seleccionados ya estaban en tu catálogo.';
        }

        return $importedCount === 1
            ? 'Se ha importado 1 producto correctamente.'
            : "Se han importado {$importedCount} productos correctamente.";
    }

    private function unlinkedMessage(int $unlinkedCount): string
    {
        if ($unlinkedCount === 0) {
            return 'Ninguno de los productos seleccionados estaba importado en tu catálogo.';
        }

        return $unlinkedCount === 1
            ? 'Se ha quitado 1 producto del catálogo.'
            : "Se han quitado {$unlinkedCount} productos del catálogo.";
    }
}
