<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Inventory detail of a single product of the current branch.
 */
class ShowProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.see_details') ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}
