<?php

namespace App\Imports;

use App\Models\Category;
use App\Models\Service;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Str;

class ServicesImport implements ToModel, WithHeadingRow
{
    private $categories;

    /**
     * Slugs handed out to the rows of this file. The importer builds every model
     * before saving the batch, so the database check alone would repeat a slug
     * when the same service name appears twice in the sheet.
     *
     * @var array<int, string>
     */
    private array $usedSlugs = [];

    public function __construct()
    {
        $subscriptionId = Auth::user()->branch->subscription_id;
        $this->categories = Category::where('subscription_id', $subscriptionId)
            ->where('type', 'service')
            ->pluck('id', 'name');
    }

    public function model(array $row)
    {
        $categoryId = $this->categories->get($row['categoria']);
        if (!$categoryId) {
            return null; // Omitir si la categoría no existe
        }

        return new Service([
            'name' => $row['nombre'],
            'slug' => $this->uniqueSlug((string) $row['nombre']),
            'description' => $row['descripcion'],
            'category_id' => $categoryId,
            'base_price' => $row['precio_base'],
            'duration_estimate' => $row['duracion_estimada'],
            'show_online' => strtolower($row['visible_en_tienda']) === 'si',
            'branch_id' => Auth::user()->branch_id,
        ]);
    }

    /**
     * Slug no other service is using, not even a row already built in this batch.
     */
    private function uniqueSlug(string $name): string
    {
        $baseSlug = Str::slug($name) ?: 'servicio';
        $slug = $baseSlug;
        $counter = 1;

        while (in_array($slug, $this->usedSlugs, true) || Service::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        $this->usedSlugs[] = $slug;

        return $slug;
    }
}
