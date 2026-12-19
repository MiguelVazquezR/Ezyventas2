<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Batch deletion of products of the current branch.
 */
class BatchDestroyProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.delete') ?? false;
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'ids.required' => 'Selecciona al menos un producto.',
            'ids.min' => 'Selecciona al menos un producto.',
        ];
    }
}
