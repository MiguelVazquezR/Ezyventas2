<?php

namespace App\Http\Requests\Api\V1\Products\Concerns;

use App\Models\Product;
use App\Models\ProductAttribute;
use Illuminate\Validation\Validator;

/**
 * Ensures every kit component belongs to the subscription of the user: the
 * morph type only accepts Product/ProductAttribute and its id must exist in
 * the same tenant, never in another business.
 */
trait ValidatesProductComponents
{
    protected function validateCompositeComponents(Validator $validator): void
    {
        $items = $this->input('composite_items', []);

        if (!is_array($items)) {
            return;
        }

        $subscriptionId = (int) ($this->user()?->branch?->subscription_id ?? 0);

        foreach ($items as $index => $item) {
            $type = $item['type'] ?? null;
            $id = $item['id'] ?? null;

            if ($type === Product::class) {
                $exists = Product::whereKey($id)
                    ->whereHas('branches', fn ($query) => $query->where('subscription_id', $subscriptionId))
                    ->exists();
            } elseif ($type === ProductAttribute::class) {
                $exists = ProductAttribute::whereKey($id)
                    ->whereHas('product.branches', fn ($query) => $query->where('subscription_id', $subscriptionId))
                    ->exists();
            } else {
                continue;
            }

            if (!$exists) {
                $validator->errors()->add(
                    "composite_items.{$index}.id",
                    'Uno de los componentes del kit no pertenece a tu catálogo.'
                );
            }
        }
    }
}
