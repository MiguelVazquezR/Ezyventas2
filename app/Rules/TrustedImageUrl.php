<?php

namespace App\Rules;

use App\Services\Printing\MonochromeImage;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Only an image served by this application may be converted.
 *
 * The conversion downloads the file on the server, so accepting any address
 * would let a template read the private network of the business (SSRF). The
 * images of the gallery and of the public disk are the only ones a template can
 * hold and the only ones that can be read.
 */
class TrustedImageUrl implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !MonochromeImage::isOwnImage($value)) {
            $fail('La imagen debe estar subida a la aplicación.');
        }
    }
}
