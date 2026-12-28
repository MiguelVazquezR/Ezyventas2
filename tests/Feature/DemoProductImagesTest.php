<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Demo\DemoDataSeederService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Photos of the sample catalog: every demo product opens with the picture the
 * repository ships in `public/images/demo`, and the mug also with one picture
 * per colour.
 */
class DemoProductImagesTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->branch = Branch::factory()->create();

        app(DemoDataSeederService::class)->seed($this->branch);
    }

    /** The seeded product with the given name. */
    private function product(string $name): Product
    {
        return Product::query()->where('name', $name)->firstOrFail();
    }

    #[Test]
    public function every_demo_product_gets_the_photo_named_after_it(): void
    {
        $expected = [
            'Café americano 12 oz' => 'cafeAmericano',
            'Sándwich de pavo' => 'sandwichDePavo',
            'Agua mineral 600 ml' => 'aguaMineral',
            'Galletas de avena' => 'galletasDeAvena',
            'Playera básica' => 'playeraBasica',
            // The mug ships only its colours, so the first one answers for it.
            'Taza de cerámica' => 'tazaDeCeramica_blanco',
        ];

        foreach ($expected as $name => $fileName) {
            $images = $this->product($name)->getMedia('product-general-images');

            $this->assertCount(1, $images, "El producto «{$name}» debe tener una imagen principal.");
            $this->assertSame($fileName.'.png', $images->first()->file_name);
        }
    }

    #[Test]
    public function the_mug_gets_one_photo_per_colour(): void
    {
        $images = $this->product('Taza de cerámica')
            ->getMedia('product-variant-images')
            ->keyBy(fn ($media) => (string) $media->getCustomProperty('variant_key'));

        $this->assertCount(2, $images);
        $this->assertSame('tazaDeCeramica_blanco.png', $images['color-blanco']->file_name);
        $this->assertSame('tazaDeCeramica_negro.png', $images['color-negro']->file_name);
    }

    #[Test]
    public function a_product_without_variant_photos_only_gets_the_general_one(): void
    {
        $shirt = $this->product('Playera básica');

        $this->assertCount(1, $shirt->getMedia('product-general-images'));
        $this->assertCount(0, $shirt->getMedia('product-variant-images'));
    }

    #[Test]
    public function the_pos_payload_serves_the_demo_photo_instead_of_the_placeholder(): void
    {
        $catalog = app(ProductCatalogService::class);
        $product = $catalog->findForBranch($this->product('Agua mineral 600 ml')->id, $this->branch->id);

        $payload = $catalog->payload($product, $this->branch->id);

        $this->assertStringContainsString('aguaMineral.png', $payload['image']);
        $this->assertStringNotContainsString('placehold.co', $payload['image']);
    }

    #[Test]
    public function the_pos_payload_serves_the_bundled_empty_image_for_a_product_without_photos(): void
    {
        $catalog = app(ProductCatalogService::class);
        $product = Product::factory()->withStock($this->branch->id, 8)->create(['name' => 'Producto sin foto']);

        $payload = $catalog->payload($catalog->findForBranch($product->id, $this->branch->id), $this->branch->id);

        $this->assertFileExists(public_path('images/empty_image.png'));
        $this->assertSame(asset('images/empty_image.png'), $payload['image']);
        $this->assertCount(0, $payload['general_images']);
    }

    #[Test]
    public function the_pos_payload_resolves_the_photo_of_each_colour_of_the_mug(): void
    {
        $catalog = app(ProductCatalogService::class);
        $product = $catalog->findForBranch($this->product('Taza de cerámica')->id, $this->branch->id);

        $payload = $catalog->payload($product, $this->branch->id);

        $combinations = collect($payload['variant_combinations'])
            ->keyBy(fn (array $combination) => $combination['attributes']['Color']);

        $this->assertStringContainsString('tazaDeCeramica_blanco.png', $combinations['Blanco']['image_url']);
        $this->assertStringContainsString('tazaDeCeramica_negro.png', $combinations['Negro']['image_url']);
    }

    #[Test]
    public function seeding_never_consumes_the_photos_shipped_with_the_repository(): void
    {
        // MediaLibrary deletes the file it is handed unless the adder preserves
        // the original, which would wipe `public/images/demo` on the first seed.
        foreach ([
            'aguaMineral.png',
            'cafeAmericano.png',
            'galletasDeAvena.png',
            'playeraBasica.png',
            'sandwichDePavo.png',
            'tazaDeCeramica_blanco.png',
            'tazaDeCeramica_negro.png',
        ] as $file) {
            $this->assertFileExists(
                public_path('images/demo/'.$file),
                "La imagen «{$file}» se perdió al sembrar el catálogo de prueba."
            );
        }
    }
}
