<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('settings.users.access');
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'sortField' => ['nullable', 'string', Rule::in(User::SORTABLE_COLUMNS)],
            'sortOrder' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'rows' => ['nullable', 'integer', Rule::in([20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'search.max' => 'La búsqueda no puede superar los 100 caracteres.',
            'sortField.in' => 'El campo de ordenamiento no es válido.',
            'sortOrder.in' => 'El sentido de ordenamiento no es válido.',
            'rows.in' => 'La cantidad de registros por página no es válida.',
        ];
    }
}
