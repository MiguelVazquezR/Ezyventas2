<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\Concerns\AuthorizesAnyPermission;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Deletes a category of the subscription when neither products nor services
 * use it.
 */
class DeleteCategoryRequest extends FormRequest
{
    use AuthorizesAnyPermission;

    public function authorize(): bool
    {
        return $this->canAnyPermission(['products.create', 'products.edit']);
    }

    public function rules(): array
    {
        return [];
    }
}
