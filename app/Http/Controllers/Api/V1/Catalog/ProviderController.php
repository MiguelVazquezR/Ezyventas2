<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Catalog\DeleteProviderRequest;
use App\Http\Requests\Api\V1\Catalog\IndexProviderRequest;
use App\Http\Requests\Api\V1\Catalog\StoreProviderRequest;
use App\Http\Requests\Api\V1\Catalog\UpdateProviderRequest;
use App\Models\Provider;
use App\Services\Catalog\ProviderWriteService;
use Illuminate\Http\JsonResponse;

/**
 * Providers of the subscription for the product form and the product catalog
 * management screen. Providers of another subscription are reported as
 * missing and providers used by products cannot be deleted.
 */
class ProviderController extends Controller
{
    public function __construct(private readonly ProviderWriteService $providers) {}

    public function index(IndexProviderRequest $request): JsonResponse
    {
        $providers = $this->providers->forSubscription($this->subscriptionId($request));

        return response()->json(
            $providers->map(fn (Provider $provider) => $this->providers->payload($provider))->all()
        );
    }

    public function store(StoreProviderRequest $request): JsonResponse
    {
        $provider = $this->providers->create($this->subscriptionId($request), $request->validated());

        return response()->json([
            'message' => 'Proveedor creado con éxito.',
            'provider' => $this->providers->payload($provider),
        ], 201);
    }

    public function update(UpdateProviderRequest $request, int $providerId): JsonResponse
    {
        $provider = $this->providers->findForSubscription($providerId, $this->subscriptionId($request));
        $updated = $this->providers->update($provider, $request->validated());

        return response()->json([
            'message' => 'Proveedor actualizado con éxito.',
            'provider' => $this->providers->payload($updated),
        ]);
    }

    public function destroy(DeleteProviderRequest $request, int $providerId): JsonResponse
    {
        $provider = $this->providers->findForSubscription($providerId, $this->subscriptionId($request));
        $blockedMessage = $this->providers->delete($provider);

        if ($blockedMessage !== null) {
            return response()->json(['message' => $blockedMessage], 422);
        }

        return response()->json(['message' => 'Proveedor eliminado con éxito.']);
    }

    private function subscriptionId(IndexProviderRequest|StoreProviderRequest|UpdateProviderRequest|DeleteProviderRequest $request): int
    {
        return (int) $request->user()->branch->subscription_id;
    }
}
