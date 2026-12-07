<?php

namespace App\Http\Requests\Suggestions;

use Illuminate\Foundation\Http\FormRequest;

class StoreSuggestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Any authenticated user can send feedback from the sidebar dialog.
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'category'    => ['required', 'string', 'in:feature,improvement,bug,other'],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'category.required'    => 'Selecciona el tipo de mensaje.',
            'category.in'          => 'Selecciona un tipo de mensaje válido.',
            'description.required' => 'Escribe tu mensaje antes de enviarlo.',
            'description.min'      => 'Cuéntanos un poco más: necesitamos al menos 10 caracteres.',
            'description.max'      => 'El mensaje no puede superar los 2000 caracteres.',
        ];
    }
}