<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\Concerns\AuthorizesAnyPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creates a brand of the subscription; names are unique inside the subscription.
 */
class StoreBrandRequest extends FormRequest
{
    use AuthorizesAnyPermission;

    public function authorize(): bool
    {
        return $this->canAnyPermission(['products.create', 'products.edit']);
    }

    public function rules(): array
    {
        $subscriptionId = (int) $this->user()->branch->subscription_id;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('brands', 'name')
                    ->where(fn ($query) => $query->where('subscription_id', $subscriptionId)),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la marca es obligatorio.',
            'name.string' => 'El nombre de la marca no es válido.',
            'name.max' => 'El nombre de la marca no puede superar los 255 caracteres.',
            'name.unique' => 'Ya existe una marca con ese nombre.',
        ];
    }
}
