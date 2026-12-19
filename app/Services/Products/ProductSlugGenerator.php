<?php

namespace App\Services\Products;

use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Builds a slug that is unique inside one branch, so products created outside
 * the regular create form (base catalog import, Excel import) never collide.
 */
class ProductSlugGenerator
{
    public function forBranch(string $name, int $branchId): string
    {
        $baseSlug = Str::slug($name);
        $slug = $baseSlug;
        $counter = 1;

        while (Product::where('branch_id', $branchId)->where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        return $slug;
    }
}
