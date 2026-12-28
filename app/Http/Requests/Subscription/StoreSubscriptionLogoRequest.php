<?php

namespace App\Http\Requests\Subscription;

use Illuminate\Foundation\Http\FormRequest;

class StoreSubscriptionLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && ! $this->user()->roles()->exists();
    }

    public function rules(): array
    {
        return [
            'logo' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'logo.required' => 'Selecciona una imagen para el logotipo.',
            'logo.image'    => 'El archivo debe ser una imagen válida.',
            'logo.mimes'    => 'Solo se permiten imágenes JPG, PNG o WebP.',
            'logo.max'      => 'La imagen no debe pesar más de 2 MB.',
            'logo.uploaded' => 'No se pudo subir la imagen. Verifica que no exceda el tamaño permitido.',
        ];
    }
}
