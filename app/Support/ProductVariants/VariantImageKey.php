<?php

namespace App\Support\ProductVariants;

use Normalizer;

/**
 * Storage key of a variant photo (the `variant_key` custom property).
 *
 * The key is the contract between the product form — which uploads each photo
 * under this name because a multipart field cannot carry accents, spaces or
 * dots — and every reader that resolves it: the sellable combinations of the
 * catalog (`ProductCatalogService::variantCombinations()`, used by the POS, the
 * public API and the scale) and the smart checkout gallery.
 *
 *   ['Color' => 'Rojo', 'Talla' => 'M']  ->  'color-rojo--talla-m'
 *
 * Each attribute name and value becomes an ASCII slug, the two halves are
 * joined by a hyphen and the pairs by a double hyphen, so the key of a
 * combination never depends on the order of its attributes.
 *
 * It must stay byte compatible with resources/js/Support/variantImageKey.js:
 * if both sides disagree the form uploads a key the readers never look up, so
 * the photo is ignored and deleted on the next save.
 */
final class VariantImageKey
{
    /**
     * Key of the photo that belongs to one combination.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function make(array $attributes): string
    {
        $names = array_keys($attributes);

        // Same order JavaScript's Array#sort() produces, so the attribute order
        // of the JSON never changes the key.
        sort($names, SORT_STRING);

        $pairs = [];

        foreach ($names as $name) {
            $value = $attributes[$name] ?? null;

            $pairs[] = self::slug((string) $name).'-'.self::slug(is_scalar($value) ? (string) $value : '');
        }

        return implode('--', $pairs);
    }

    /**
     * ASCII slug of one half of the key: "Talla Niña" -> "talla-nina".
     */
    public static function slug(string $value): string
    {
        $normalized = class_exists(Normalizer::class)
            ? Normalizer::normalize($value, Normalizer::FORM_D)
            : false;

        if ($normalized === false) {
            $normalized = function_exists('iconv')
                ? (iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value)
                : $value;
        }

        // FORM_D splits every accent from its base letter, so dropping the
        // combining marks keeps the letter ("Niña" -> "nina") instead of
        // losing the whole character.
        $text = (string) preg_replace('/\p{Mn}+/u', '', $normalized);
        $text = mb_strtolower($text, 'UTF-8');

        return trim((string) preg_replace('/[^a-z0-9]+/u', '-', $text), '-');
    }
}
