<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Global products selected to be imported into the branch catalog.
 */
class ImportBaseCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.manage_global_products') ?? false;
    }

    public function rules(): array
    {
        return [
            'products' => ['required', 'array', 'min:1'],
            'products.*' => ['integer', 'exists:global_products,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'products.required' => 'Selecciona al menos un producto del catálogo base.',
            'products.array' => 'Los productos seleccionados no son válidos.',
            'products.min' => 'Selecciona al menos un producto del catálogo base.',
            'products.*.integer' => 'Los productos seleccionados no son válidos.',
            'products.*.exists' => 'Uno de los productos seleccionados ya no está disponible en el catálogo base.',
        ];
    }
}
