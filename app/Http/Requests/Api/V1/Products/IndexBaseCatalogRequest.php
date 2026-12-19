<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query filters of the base catalog listing. They mirror the filters accepted
 * by the web BaseCatalogController so the mobile app sees the same global
 * products of the marketplace catalog.
 */
class IndexBaseCatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.manage_global_products') ?? false;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_ids.array' => 'El filtro de categorías no es válido.',
            'category_ids.*.integer' => 'El filtro de categorías no es válido.',
            'category_ids.*.min' => 'El filtro de categorías no es válido.',
            'per_page.max' => 'No puedes pedir más de 100 productos por página.',
        ];
    }

    /**
     * Normalized filters of the base catalog listing.
     *
     * @return array{search: string|null, category_ids: array<int, int>}
     */
    public function filters(): array
    {
        $search = $this->validated('search');
        $search = $search !== null ? trim((string) $search) : null;

        $categoryIds = collect($this->validated('category_ids') ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values()
            ->all();

        return [
            'search' => $search === '' ? null : $search,
            'category_ids' => $categoryIds,
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 30);
    }
}
