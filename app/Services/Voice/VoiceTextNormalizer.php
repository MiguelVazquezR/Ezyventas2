<?php

namespace App\Services\Voice;

use Illuminate\Support\Str;

/**
 * Normalization shared by the voice dictation matcher.
 *
 * It mirrors the browser parser (resources/js/Support/voice/parseVoiceCommand.js)
 * so both sides of the comparison speak the same language: lowercase, no
 * accents, decimal separator turned into a dot, punctuation turned into spaces
 * and plural folded to singular.
 */
class VoiceTextNormalizer
{
    /** Units accepted in a dicted line (`lines.*.unidad`). */
    public const UNITS = ['kg', 'g', 'l', 'ml', 'pza', 'paquete', 'caja'];

    /**
     * Presentation units: "coca 600" and "coca 600 ml" are the same product, so
     * these tokens never take part in the comparison.
     */
    public const PRESENTATION_TOKENS = [
        'kg', 'kilo', 'kilos', 'kilogramo', 'kilogramos',
        'g', 'gr', 'grs', 'gramo', 'gramos',
        'l', 'lt', 'lts', 'litro', 'litros',
        'ml', 'mililitro', 'mililitros',
        'pza', 'pzas', 'pieza', 'piezas',
        'paquete', 'paquetes', 'pqte',
        'caja', 'cajas',
    ];

    /** Placeholder that protects the decimal separator while punctuation is stripped. */
    private const DECIMAL_MARK = "\x00";

    public function normalize(?string $text): string
    {
        $value = strtolower(Str::ascii((string) $text));

        $value = (string) preg_replace('/(\d)\s*[.,]\s*(\d)/', '$1'.self::DECIMAL_MARK.'$2', $value);
        $value = (string) preg_replace('/[^a-z0-9'.self::DECIMAL_MARK.']+/', ' ', $value);
        $value = str_replace(self::DECIMAL_MARK, '.', $value);

        return trim((string) preg_replace('/\s+/', ' ', $value));
    }

    /**
     * @return array<int, string>
     */
    public function tokens(?string $text): array
    {
        $normalized = $this->normalize($text);

        return $normalized === '' ? [] : explode(' ', $normalized);
    }

    /**
     * Tokens used to compare names: singular and without presentation units.
     *
     * @return array<int, string>
     */
    public function matchTokens(?string $text): array
    {
        $tokens = [];

        foreach ($this->tokens($text) as $token) {
            if (in_array($token, self::PRESENTATION_TOKENS, true)) {
                continue;
            }

            $tokens[] = $this->singularize($token);
        }

        return array_values(array_unique($tokens));
    }

    /**
     * SKU as an identifier: lowercase and without separators ("HAR-001" and
     * "har 001" are the same code).
     */
    public function normalizeSku(?string $sku): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii((string) $sku)));
    }

    /**
     * Folds the plural of a token ("cocas" -> "coca", "panes" -> "pan"). Both
     * the query and the catalog go through here, so the comparison stays
     * consistent even when the singular is not perfect.
     */
    public function singularize(string $token): string
    {
        $length = mb_strlen($token);

        if ($length <= 3 || ! str_ends_with($token, 's')) {
            return $token;
        }

        if (str_ends_with($token, 'es')) {
            return substr($token, 0, -2);
        }

        return substr($token, 0, -1);
    }
}
