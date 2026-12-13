<?php

namespace App\Http\Controllers;

use App\Actions\Product\SaveInventoryCountAction;
use App\Http\Requests\Product\StoreInventoryCountRequest;
use App\Services\Product\InventoryCountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProductInventoryCountController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly InventoryCountService $inventoryCountService,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:products.manage_stock'),
        ];
    }

    /**
     * Simple counting sheet for the current branch.
     */
    public function index(): Response
    {
        return Inertia::render('Product/InventoryCount', [
            'branchName' => Auth::user()->branch->name,
        ]);
    }

    /**
     * Product lookup used by the scanner and the manual search box.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:100'],
        ]);

        return response()->json(
            $this->inventoryCountService->search(Auth::user()->branch_id, $validated['query'])
        );
    }

    /**
     * Applies the counted quantities to the branch stock.
     */
    public function store(
        StoreInventoryCountRequest $request,
        SaveInventoryCountAction $action
    ): RedirectResponse {
        $action->execute($request->validated('items'), $request->user());

        return redirect()
            ->route('products.index')
            ->with('success', 'Conteo de inventario guardado con éxito.');
    }
}
