<?php

namespace App\Http\Requests\Printing;

use App\Rules\TrustedImageUrl;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the request for the black and white version of an image.
 *
 * Two clients ask for it: the preview in the browser, which is logged in, and a
 * print client (the desktop plugin or the HTML of a ticket), which has no
 * session and proves it may read the image with the signature of the link.
 */
class ShowMonochromeImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->hasValidSignature() || $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'src' => ['required', 'string', 'max:2048', new TrustedImageUrl],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'src.required' => 'Falta la dirección de la imagen.',
            'src.string' => 'La dirección de la imagen no es válida.',
            'src.max' => 'La dirección de la imagen es demasiado larga.',
        ];
    }
}
