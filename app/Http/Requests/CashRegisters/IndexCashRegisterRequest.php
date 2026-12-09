<?php

namespace App\Http\Requests\CashRegisters;

use App\Models\CashRegister;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexCashRegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('cash_registers.access');
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', Rule::in(['all', 'active', 'inactive'])],
            'session' => ['nullable', 'string', Rule::in(['all', 'open', 'closed'])],
            'sortField' => ['nullable', 'string', Rule::in(CashRegister::SORTABLE_COLUMNS)],
            'sortOrder' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'rows' => ['nullable', 'integer', Rule::in([20, 50, 100])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'search.max' => 'La búsqueda no puede superar los 100 caracteres.',
            'status.in' => 'El estatus seleccionado no es válido.',
            'session.in' => 'El estado de sesión seleccionado no es válido.',
            'sortField.in' => 'El campo de ordenamiento no es válido.',
            'sortOrder.in' => 'El sentido de ordenamiento no es válido.',
            'rows.in' => 'La cantidad de registros por página no es válida.',
        ];
    }
}
