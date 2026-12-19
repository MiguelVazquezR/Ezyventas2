<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Catalogs of the product form: available to users that can create or edit.
 */
class FormOptionsProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return ($user?->can('products.create') ?? false)
            || ($user?->can('products.edit') ?? false);
    }

    public function rules(): array
    {
        return [];
    }
}
