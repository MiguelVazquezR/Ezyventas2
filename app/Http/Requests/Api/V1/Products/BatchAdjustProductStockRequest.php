<?php

namespace App\Http\Requests\Api\V1\Products;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Batch manual stock adjustment of products of the current branch.
 */
class BatchAdjustProductStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('products.manage_stock') ?? false;
    }

    public function rules(): array
    {
        return [
            'operation' => ['required', Rule::in(['entry', 'exit'])],
            'reason' => ['required', 'string', 'max:255'],
            'products' => ['required', 'array', 'min:1'],
            'products.*.id' => ['required', 'integer'],
            'products.*.type' => ['required', Rule::in(['simple', 'bulk', 'variant'])],
            'products.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'products.*.variants' => ['nullable', 'array'],
            'products.*.variants.*.id' => ['required', 'integer'],
            'products.*.variants.*.quantity' => ['nullable', 'numeric', 'min:0'],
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
            'operation.required' => 'Selecciona si es una entrada o una salida.',
            'reason.required' => 'Indica el motivo del movimiento.',
            'products.required' => 'Selecciona al menos un producto.',
            'products.min' => 'Selecciona al menos un producto.',
            'products.*.id.required' => 'Cada producto necesita su identificador.',
            'products.*.type.required' => 'Cada producto necesita su tipo.',
            'payment_method.required_if' => 'Selecciona el método de pago.',
            'bank_account_id.required_if' => 'Selecciona la cuenta bancaria.',
        ];
    }
}
