<?php

namespace App\Http\Requests\OnlineStore;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('online_store.orders.access');
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'sortField' => ['nullable', Rule::in(Order::SORTABLE_COLUMNS)],
            'sortOrder' => ['nullable', Rule::in(['asc', 'desc'])],
            'rows' => ['nullable', 'integer', Rule::in([20, 50, 100, 200])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.enum' => 'El estatus seleccionado no es válido.',
            'search.max' => 'La búsqueda no puede exceder los 100 caracteres.',
            'sortField.in' => 'El campo de ordenamiento no es válido.',
            'sortOrder.in' => 'El orden seleccionado no es válido.',
            'rows.in' => 'La cantidad de registros por página no es válida.',
        ];
    }
}
