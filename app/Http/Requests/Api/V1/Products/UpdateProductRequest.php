<?php

namespace App\Http\Requests\Api\V1\Products;

use App\Http\Requests\Api\V1\Products\Concerns\ValidatesProductComponents;
use App\Models\Product;
use App\Models\ProductAttribute;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Update of a product of the current branch. Mirrors the web validation and
 * scopes every catalog id to the subscription of the user.
 */
class UpdateProductRequest extends FormRequest
{
    use ValidatesProductComponents;

    public function authorize(): bool
    {
        return $this->user()?->can('products.edit') ?? false;
    }

    public function rules(): array
    {
        $user = $this->user();
        $subscriptionId = (int) $user->branch->subscription_id;
        $branchId = (int) $user->branch_id;
        $productId = (int) $this->route('productId');

        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sku' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('products')
                    ->ignore($productId)
                    ->where(fn (Builder $query) => $query->where('branch_id', $branchId)),
            ],
            'sat_product_code' => ['nullable', 'string', 'max:8'],
            'sat_unit_code' => ['nullable', 'string', 'max:10'],
            'location' => ['nullable', 'string', 'max:255'],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => [
                'integer',
                Rule::exists('branches', 'id')->where('subscription_id', $subscriptionId),
            ],
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('subscription_id', $subscriptionId)
                    ->where('type', 'product'),
            ],
            'brand_id' => [
                'nullable',
                'integer',
                Rule::exists('brands', 'id')->where('subscription_id', $subscriptionId),
            ],
            'provider_id' => [
                'nullable',
                'integer',
                Rule::exists('providers', 'id')->where('subscription_id', $subscriptionId),
            ],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'show_in_pos' => ['boolean'],
            'created_at' => ['nullable', 'date'],
            'price_tiers' => ['nullable', 'array'],
            'price_tiers.*.min_quantity' => ['required', 'numeric', 'min:2', 'distinct'],
            'price_tiers.*.price' => ['required', 'numeric', 'min:0.01'],
            'tax_rate' => ['nullable', 'numeric'],
            'product_type' => ['required', Rule::in(['simple', 'bulk', 'variant', 'composite'])],
            // Negative stock is allowed: it can be a legitimate state caused by prior sales.
            'current_stock' => ['required_if:product_type,simple', 'nullable', 'numeric'],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
            'max_stock' => ['nullable', 'numeric', 'min:0'],
            'measure_unit' => ['required', 'string', 'max:50'],
            'variants_matrix' => ['required_if:product_type,variant', 'array'],
            'variants_matrix.*.id' => ['nullable', 'integer'],
            'variants_matrix.*.attributes' => ['required', 'array'],
            'variants_matrix.*.sku' => ['nullable', 'string', 'max:255'],
            'variants_matrix.*.location' => ['nullable', 'string', 'max:255'],
            'variants_matrix.*.current_stock' => ['nullable', 'numeric'],
            'variants_matrix.*.min_stock' => ['nullable', 'numeric', 'min:0'],
            'variants_matrix.*.max_stock' => ['nullable', 'numeric', 'min:0'],
            'variants_matrix.*.selling_price_modifier' => ['nullable', 'numeric'],
            'composite_items' => ['nullable', 'array'],
            'composite_items.*.id' => ['required', 'integer'],
            'composite_items.*.type' => ['required', Rule::in([Product::class, ProductAttribute::class])],
            'composite_items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'general_images' => ['nullable', 'array', 'max:5'],
            'general_images.*' => ['image', 'mimes:jpeg,png,jpg,gif,webp,avif'],
            'variant_images' => ['nullable', 'array'],
            'variant_images.*' => ['image', 'mimes:jpeg,png,jpg,gif,webp,avif'],
            'variant_image_keys' => ['nullable', 'array'],
            'variant_image_keys.*' => ['string', 'max:255'],
            'deleted_media_ids' => ['nullable', 'array'],
            'deleted_media_ids.*' => ['integer'],
            'show_online' => ['sometimes', 'boolean'],
            'online_price' => ['nullable', 'numeric', 'min:0'],
            'requires_shipping' => ['sometimes', 'boolean'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'length' => ['nullable', 'numeric', 'min:0'],
            'width' => ['nullable', 'numeric', 'min:0'],
            'height' => ['nullable', 'numeric', 'min:0'],
            'delivery_days' => ['nullable', 'integer', 'min:0'],
            'tags' => ['nullable', 'string'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_on_sale' => ['sometimes', 'boolean'],
            'sale_price' => ['nullable', 'numeric', 'min:0'],
            'sale_start_date' => ['nullable', 'date'],
            'sale_end_date' => ['nullable', 'date', 'after_or_equal:sale_start_date'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->validateCompositeComponents($validator),
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del producto es obligatorio.',
            'category_id.required' => 'Selecciona una categoría.',
            'category_id.exists' => 'La categoría seleccionada no existe.',
            'brand_id.exists' => 'La marca seleccionada no existe.',
            'provider_id.exists' => 'El proveedor seleccionado no existe.',
            'branch_ids.required' => 'Selecciona al menos una sucursal.',
            'branch_ids.min' => 'Selecciona al menos una sucursal.',
            'branch_ids.*.exists' => 'Una de las sucursales seleccionadas no existe.',
            'selling_price.required' => 'El precio de venta es obligatorio.',
            'selling_price.min' => 'El precio de venta no puede ser negativo.',
            'sku.unique' => 'Ya existe un producto con ese SKU en esta sucursal.',
            'measure_unit.required' => 'Indica la unidad de venta.',
            'current_stock.required_if' => 'Captura el stock actual del producto.',
            'product_type.required' => 'El tipo de producto es obligatorio.',
            'variants_matrix.required_if' => 'Agrega al menos una variante.',
            'variants_matrix.*.attributes.required' => 'Cada variante necesita sus atributos.',
            'composite_items.*.quantity.min' => 'La cantidad de cada componente debe ser mayor a cero.',
            'general_images.max' => 'Puedes subir hasta 5 fotos.',
            'general_images.*.image' => 'Las fotos deben ser imágenes válidas.',
            'general_images.*.mimes' => 'Las fotos deben ser JPG, PNG, GIF, WEBP o AVIF.',
            'price_tiers.*.min_quantity.min' => 'El precio por volumen aplica desde 2 piezas.',
            'price_tiers.*.price.min' => 'El precio por volumen debe ser mayor a cero.',
        ];
    }
}
