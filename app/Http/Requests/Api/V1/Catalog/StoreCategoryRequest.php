<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Http\Requests\Api\V1\Concerns\AuthorizesAnyPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creates a category of the subscription; names are unique inside the same
 * subscription and type.
 */
class StoreCategoryRequest extends FormRequest
{
    use AuthorizesAnyPermission;

    public function authorize(): bool
    {
        return $this->canAnyPermission(['products.create', 'products.edit']);
    }

    public function rules(): array
    {
        $subscriptionId = (int) $this->user()->branch->subscription_id;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')->where(
                    fn ($query) => $query
                        ->where('subscription_id', $subscriptionId)
                        ->where('type', (string) $this->input('type'))
                ),
            ],
            'type' => ['required', Rule::in(['product', 'service'])],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre de la categoría es obligatorio.',
            'name.string' => 'El nombre de la categoría no es válido.',
            'name.max' => 'El nombre de la categoría no puede superar los 255 caracteres.',
            'name.unique' => 'Ya existe una categoría con ese nombre.',
            'type.required' => 'El tipo de categoría es obligatorio.',
            'type.in' => 'El tipo de categoría debe ser "product" o "service".',
        ];
    }
}
