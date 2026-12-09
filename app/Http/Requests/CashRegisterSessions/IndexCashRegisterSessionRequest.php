<?php

namespace App\Http\Requests\CashRegisterSessions;

use App\Models\CashRegisterSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexCashRegisterSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('cash_registers.sessions.access');
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'sortField' => ['nullable', 'string', Rule::in(CashRegisterSession::SORTABLE_COLUMNS)],
            'sortOrder' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'difference' => ['nullable', 'string', Rule::in(['all', 'shortage', 'surplus', 'balanced'])],
            'rows' => ['nullable', 'integer', Rule::in([20, 50, 100, 200])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'search.max' => 'La búsqueda no puede superar los 100 caracteres.',
            'difference.in' => 'El filtro de diferencia seleccionado no es válido.',
            'sortField.in' => 'El campo de ordenamiento no es válido.',
            'sortOrder.in' => 'El sentido de ordenamiento no es válido.',
            'rows.in' => 'La cantidad de registros por página no es válida.',
        ];
    }
}
