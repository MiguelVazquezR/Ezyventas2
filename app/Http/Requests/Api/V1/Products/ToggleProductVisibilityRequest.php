<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Visibility toggles (POS, online store, featured) require edit permission.
 */
class ToggleProductVisibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.edit') ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}
