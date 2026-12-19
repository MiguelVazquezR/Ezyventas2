<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Authorizes the products export information and the Excel download.
 */
class ExportProductsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.import_export') ?? false;
    }

    public function rules(): array
    {
        return [];
    }
}
