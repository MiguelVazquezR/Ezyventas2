<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\Concerns\AuthorizesAnyPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Renames a brand of the subscription, ignoring the brand itself on uniqueness.
 */
class UpdateBrandRequest extends FormRequest
{
    use AuthorizesAnyPermission;

    public function authorize(): bool
    {
        return $this->canAnyPermission(['products.create', 'products.edit']);
    }

    public function rules(): array
    {
        $subscriptionId = (int) $this->user()->branch->subscription_id;
        $brandId = (int) $this->route('brandId');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('brands', 'name')
                    ->where(fn ($query) => $query->where('subscription_id', $subscriptionId))
                    ->ignore($brandId),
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
