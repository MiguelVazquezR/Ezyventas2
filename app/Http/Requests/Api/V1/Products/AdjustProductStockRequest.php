<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Manual stock adjustment of one product of the current branch. Mirrors the
 * web ProductStockController rules, including the optional purchase expense.
 */
class AdjustProductStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.manage_stock') ?? false;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['simple', 'bulk', 'variant'])],
            'operation' => ['required', Rule::in(['entry', 'exit'])],
            'reason' => ['required', 'string', 'max:255'],
            'quantity' => ['nullable', 'required_unless:type,variant', 'numeric', 'min:0.001'],
            'variants' => ['nullable', 'required_if:type,variant', 'array', 'min:1'],
            'variants.*.id' => ['required', 'integer'],
            'variants.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'register_expense' => ['boolean'],
            'expense_amount_type' => ['nullable', Rule::in(['calculated', 'manual'])],
            'expense_amount' => ['required_if:expense_amount_type,manual', 'nullable', 'numeric', 'min:0'],
            'expense_date' => ['nullable', 'required_if:register_expense,true', 'date'],
            'payment_method' => ['required_if:register_expense,true', 'nullable', 'string'],
            'take_from_cash_register' => ['boolean'],
            'bank_account_id' => [
                'required_if:payment_method,tarjeta',
                'required_if:payment_method,transferencia',
                'nullable',
                'exists:bank_accounts,id',
            ],
            'cash_register_session_id' => ['nullable', 'exists:cash_register_sessions,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'El tipo de producto es obligatorio.',
            'operation.required' => 'Selecciona si es una entrada o una salida.',
            'reason.required' => 'Indica el motivo del movimiento.',
            'quantity.required_unless' => 'Captura la cantidad a mover.',
            'quantity.min' => 'La cantidad debe ser mayor a cero.',
            'variants.required_if' => 'Captura la cantidad de al menos una variante.',
            'variants.*.id.required' => 'Cada variante necesita su identificador.',
            'expense_amount.required_if' => 'Captura el total pagado.',
            'expense_date.required_if' => 'Selecciona la fecha de la compra.',
            'payment_method.required_if' => 'Selecciona el método de pago.',
            'bank_account_id.required_if' => 'Selecciona la cuenta bancaria.',
        ];
    }
}
