<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Write side of the providers of the subscription: listing, creation, edition
 * with contact data and deletion guarded by the products of the provider.
 */
class ProviderWriteService
{
    /**
     * @return Collection<int, Provider>
     */
    public function forSubscription(int $subscriptionId): Collection
    {
        return Provider::where('subscription_id', $subscriptionId)
            ->orderBy('name')
            ->get();
    }

    public function findForSubscription(int $providerId, int $subscriptionId): Provider
    {
        $provider = Provider::where('subscription_id', $subscriptionId)->find($providerId);

        if (!$provider) {
            throw new NotFoundHttpException('Recurso no encontrado.');
        }

        return $provider;
    }

    /**
     * @param  array{name: string, contact_name?: string|null, contact_email?: string|null, contact_phone?: string|null, address?: array<string, mixed>|null}  $data
     */
    public function create(int $subscriptionId, array $data): Provider
    {
        return Provider::create([
            'name' => $data['name'],
            'contact_name' => $data['contact_name'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
            'contact_phone' => $data['contact_phone'] ?? null,
            'address' => $data['address'] ?? null,
            'subscription_id' => $subscriptionId,
        ]);
    }

    /**
     * @param  array{name: string, contact_name?: string|null, contact_email?: string|null, contact_phone?: string|null, address?: array<string, mixed>|null}  $data
     */
    public function update(Provider $provider, array $data): Provider
    {
        $provider->update([
            'name' => $data['name'],
            'contact_name' => $data['contact_name'] ?? null,
            'contact_email' => $data['contact_email'] ?? null,
            'contact_phone' => $data['contact_phone'] ?? null,
            'address' => $data['address'] ?? null,
        ]);

        return $provider;
    }

    /**
     * Deletes the provider. Returns null on success or the Spanish reason why
     * the provider cannot be deleted when products still reference it.
     */
    public function delete(Provider $provider): ?string
    {
        if (Product::where('provider_id', $provider->id)->exists()) {
            return 'Este proveedor está siendo utilizado por uno o más productos y no puede ser eliminado.';
        }

        $provider->delete();

        return null;
    }

    /**
     * @return array{id: int, name: string, contact_name: string|null, contact_email: string|null, contact_phone: string|null, address: array<string, mixed>|null}
     */
    public function payload(Provider $provider): array
    {
        return [
            'id' => $provider->id,
            'name' => $provider->name,
            'contact_name' => $provider->contact_name,
            'contact_email' => $provider->contact_email,
            'contact_phone' => $provider->contact_phone,
            'address' => $provider->address,
        ];
    }
}
