<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query filters of the inventory product listing.
 *
 * Mirrors the filters accepted by the web ProductController::index so the
 * mobile app and the web see the same products, counts and order.
 */
class IndexProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.access') ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'stock' => ['nullable', 'in:all,low,out'],
            'reserved' => ['nullable', 'in:all,with_reserved,without_reserved'],
            'sort_field' => ['nullable', 'in:created_at,name,selling_price,current_stock'],
            'sort_order' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.exists' => 'La categoría seleccionada no existe.',
            'stock.in' => 'El filtro de existencias no es válido.',
            'reserved.in' => 'El filtro de apartados no es válido.',
            'sort_field.in' => 'El campo de orden no es válido.',
            'sort_order.in' => 'El sentido de orden no es válido.',
            'per_page.max' => 'No puedes pedir más de 100 productos por página.',
        ];
    }

    /**
     * Normalized filters with the web defaults.
     *
     * @return array{search: string|null, category_id: int|null, stock: string, reserved: string, sort_field: string, sort_order: string}
     */
    public function filters(): array
    {
        $search = $this->validated('search');
        $search = $search !== null ? trim((string) $search) : null;

        return [
            'search' => $search === '' ? null : $search,
            'category_id' => $this->validated('category_id') !== null
                ? (int) $this->validated('category_id')
                : null,
            'stock' => (string) ($this->validated('stock') ?? 'all'),
            'reserved' => (string) ($this->validated('reserved') ?? 'all'),
            'sort_field' => (string) ($this->validated('sort_field') ?? 'created_at'),
            'sort_order' => strtolower((string) ($this->validated('sort_order') ?? 'desc')),
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }
}
