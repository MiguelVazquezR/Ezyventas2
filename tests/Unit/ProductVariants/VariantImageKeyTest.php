<?php

namespace Tests\Unit\ProductVariants;

use App\Support\ProductVariants\VariantImageKey;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The photo key is a contract shared with the frontend
 * (resources/js/Support/variantImageKey.js): the form uploads each variant photo
 * under this name and every reader (catalog, ticket, gallery) looks it up with
 * the same string. These cases mirror tests/js/products/variantMatrix.test.mjs,
 * so a change on either side that breaks the parity fails here.
 */
class VariantImageKeyTest extends TestCase
{
    #[Test]
    public function it_joins_the_slugged_pairs_with_a_double_hyphen(): void
    {
        $this->assertSame(
            'color-rojo--talla-m',
            VariantImageKey::make(['Color' => 'Rojo', 'Talla' => 'M']),
        );
    }

    #[Test]
    public function the_attribute_order_never_changes_the_key(): void
    {
        $this->assertSame(
            VariantImageKey::make(['Talla' => 'Chica', 'Color' => 'Rojo']),
            VariantImageKey::make(['Color' => 'Rojo', 'Talla' => 'Chica']),
        );
    }

    #[Test]
    public function different_values_produce_different_keys(): void
    {
        $this->assertNotSame(
            VariantImageKey::make(['Color' => 'Rojo', 'Talla' => 'Chica']),
            VariantImageKey::make(['Color' => 'Azul', 'Talla' => 'Chica']),
        );
    }

    #[Test]
    public function accents_and_separators_become_ascii_slugs(): void
    {
        $this->assertSame(
            'talla-nina-mediana-m',
            VariantImageKey::make(['Talla Niña' => 'Mediana (M)']),
        );
    }

    #[Test]
    public function a_combination_without_attributes_has_no_key(): void
    {
        $this->assertSame('', VariantImageKey::make([]));
    }
}
