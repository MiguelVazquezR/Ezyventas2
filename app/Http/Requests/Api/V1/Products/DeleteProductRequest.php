<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Deletion of a product requires the products.delete permission.
 */
class DeleteProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.delete') ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}
