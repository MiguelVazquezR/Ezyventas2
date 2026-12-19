<?php

namespace App\Services\Catalog;

use App\Models\Category;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Write side of the product and service categories of the subscription.
 * Global categories (no subscription) are read only and are never found here.
 */
class CategoryWriteService
{
    public function findForSubscription(int $categoryId, int $subscriptionId): Category
    {
        $category = Category::where('subscription_id', $subscriptionId)->find($categoryId);

        if (!$category) {
            throw new NotFoundHttpException('Recurso no encontrado.');
        }

        return $category;
    }

    /**
     * @param  array{name: string, type: string}  $data
     */
    public function create(int $subscriptionId, array $data): Category
    {
        return Category::create([
            'name' => $data['name'],
            'type' => $data['type'],
            'subscription_id' => $subscriptionId,
        ]);
    }

    /**
     * @param  array{name: string, type: string}  $data
     */
    public function update(Category $category, array $data): Category
    {
        $category->update([
            'name' => $data['name'],
            'type' => $data['type'],
        ]);

        return $category;
    }

    /**
     * Deletes the category. Returns null on success or the Spanish reason why
     * the category cannot be deleted when products or services still use it.
     */
    public function delete(Category $category): ?string
    {
        if ($category->products()->exists() || $category->services()->exists()) {
            return 'No se puede eliminar la categoría porque está en uso.';
        }

        $category->delete();

        return null;
    }

    /**
     * @return array{id: int, name: string, type: string}
     */
    public function payload(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'type' => $category->type,
        ];
    }
}
