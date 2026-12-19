<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Physical inventory count: every captured quantity becomes the new stock of
 * the product or variant in the branch.
 */
class StoreInventoryCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.manage_stock') ?? false;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.counted_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'items.*.variants' => ['nullable', 'array'],
            'items.*.variants.*.id' => [
                'required_with:items.*.variants',
                'integer',
                'exists:product_attributes,id',
            ],
            'items.*.variants.*.counted_quantity' => [
                'required_with:items.*.variants',
                'numeric',
                'min:0',
                'max:999999',
            ],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $hasCountedValue = collect($this->input('items', []))->contains(
                    fn ($item) => (isset($item['counted_quantity']) && $item['counted_quantity'] !== '')
                        || !empty($item['variants'])
                );

                if (!$hasCountedValue) {
                    $validator->errors()->add('items', 'Captura al menos una cantidad contada.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Agrega al menos un producto al conteo.',
            'items.array' => 'El conteo debe enviarse como una lista de productos.',
            'items.min' => 'Agrega al menos un producto al conteo.',
            'items.*.product_id.required' => 'Cada fila del conteo necesita un producto.',
            'items.*.product_id.exists' => 'Uno de los productos del conteo ya no existe.',
            'items.*.counted_quantity.numeric' => 'La cantidad contada debe ser un número.',
            'items.*.counted_quantity.min' => 'La cantidad contada no puede ser negativa.',
            'items.*.counted_quantity.max' => 'La cantidad contada es demasiado grande.',
            'items.*.variants.*.id.required_with' => 'Cada variante del conteo necesita su identificador.',
            'items.*.variants.*.id.exists' => 'Una de las variantes del conteo ya no existe.',
            'items.*.variants.*.counted_quantity.required_with' => 'Captura la cantidad de cada variante.',
            'items.*.variants.*.counted_quantity.numeric' => 'La cantidad contada de la variante debe ser un número.',
            'items.*.variants.*.counted_quantity.min' => 'La cantidad contada de la variante no puede ser negativa.',
            'items.*.variants.*.counted_quantity.max' => 'La cantidad contada de la variante es demasiado grande.',
        ];
    }
}
