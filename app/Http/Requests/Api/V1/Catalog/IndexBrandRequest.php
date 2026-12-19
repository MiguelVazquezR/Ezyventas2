<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\Concerns\AuthorizesAnyPermission;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Brands of the subscription: the product form and the product catalog
 * management screen both read them.
 */
class IndexBrandRequest extends FormRequest
{
    use AuthorizesAnyPermission;

    public function authorize(): bool
    {
        return $this->canAnyPermission(['products.access', 'products.create', 'products.edit']);
    }

    public function rules(): array
    {
        return [];
    }
}
