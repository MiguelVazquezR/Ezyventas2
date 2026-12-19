<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Product lookup used by the inventory count sheet.
 */
class SearchInventoryCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.manage_stock') ?? false;
    }

    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'query.required' => 'Escribe un nombre o código para buscar.',
            'query.max' => 'La búsqueda es demasiado larga.',
        ];
    }
}
