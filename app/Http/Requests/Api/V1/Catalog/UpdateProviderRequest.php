<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\Concerns\AuthorizesAnyPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Updates a provider of the subscription, ignoring the provider itself on the
 * uniqueness check of the name.
 */
class UpdateProviderRequest extends FormRequest
{
    use AuthorizesAnyPermission;

    public function authorize(): bool
    {
        return $this->canAnyPermission(['products.create', 'products.edit']);
    }

    public function rules(): array
    {
        $subscriptionId = (int) $this->user()->branch->subscription_id;
        $providerId = (int) $this->route('providerId');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('providers', 'name')
                    ->where(fn ($query) => $query->where('subscription_id', $subscriptionId))
                    ->ignore($providerId),
            ],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del proveedor es obligatorio.',
            'name.string' => 'El nombre del proveedor no es válido.',
            'name.max' => 'El nombre del proveedor no puede superar los 255 caracteres.',
            'name.unique' => 'Ya existe un proveedor con ese nombre.',
            'contact_email.email' => 'El correo de contacto no es válido.',
            'contact_name.max' => 'El nombre de contacto no puede superar los 255 caracteres.',
            'contact_phone.max' => 'El teléfono de contacto no puede superar los 255 caracteres.',
            'address.array' => 'La dirección del proveedor no es válida.',
        ];
    }
}
