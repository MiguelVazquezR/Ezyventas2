<?php

namespace App\Http\Requests\GiftCards;

use App\Enums\CashRegisterSessionStatus;
use App\Enums\PaymentMethod;
use App\Models\CashRegisterSession;
use App\Services\GiftCards\GiftCardService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Selling a gift card from the POS: the amount, who receives it and the cash the
 * customer handed over.
 */
class StoreGiftCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('pos.sell_gift_cards');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cash_register_session_id' => ['required', 'integer', 'exists:cash_register_sessions,id'],
            'amount' => [
                'required',
                'numeric',
                'min:' . GiftCardService::MIN_AMOUNT,
                'max:' . GiftCardService::MAX_AMOUNT,
            ],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            // The phone is the WhatsApp number that receives the card: ten digits.
            'recipient_phone' => ['nullable', 'string', 'digits:10'],
            'sender_name' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:300'],
            'expires_in_months' => ['nullable', 'integer', Rule::in(GiftCardService::EXPIRY_MONTHS)],
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01'],
            // A gift card is sold for cash only: the money enters the till of the
            // open session right away.
            'payments.*.method' => ['required', Rule::in([PaymentMethod::CASH->value])],
            'payments.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The cashier types digits only, but a pasted number may arrive with spaces,
     * dashes or parentheses. It is cleaned here so the rule stays simple.
     */
    protected function prepareForValidation(): void
    {
        if (!$this->filled('recipient_phone')) {
            return;
        }

        $digits = preg_replace('/\D/', '', (string) $this->input('recipient_phone'));

        $this->merge(['recipient_phone' => $digits !== '' ? $digits : null]);
    }

    /**
     * The sale needs an open session of the branch the cashier belongs to.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $sessionId = $this->input('cash_register_session_id');

                if (!$sessionId || $validator->errors()->has('cash_register_session_id')) {
                    return;
                }

                $session = CashRegisterSession::with('cashRegister')->find($sessionId);

                if (!$session || $session->status !== CashRegisterSessionStatus::OPEN) {
                    $validator->errors()->add(
                        'cash_register_session_id',
                        'Debes tener una sesión de caja abierta para vender tarjetas de regalo.'
                    );

                    return;
                }

                if ((int) $session->cashRegister?->branch_id !== (int) $this->user()->branch_id) {
                    $validator->errors()->add(
                        'cash_register_session_id',
                        'La sesión de caja no pertenece a la sucursal actual.'
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Captura el monto de la tarjeta de regalo.',
            'amount.numeric' => 'El monto de la tarjeta debe ser un número.',
            'amount.min' => 'El monto mínimo de una tarjeta de regalo es de $1.00.',
            'amount.max' => 'El monto máximo de una tarjeta de regalo es de $10,000.00.',
            'expires_in_months.in' => 'La vigencia debe ser de 6 o 12 meses.',
            'recipient_phone.digits' => 'El teléfono del destinatario debe tener 10 dígitos.',
            'message.max' => 'El mensaje no puede superar los 300 caracteres.',
            'payments.required' => 'Registra el pago en efectivo de la tarjeta de regalo.',
            'payments.*.method.in' => 'Las tarjetas de regalo solo se pueden pagar en efectivo.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'amount' => 'monto',
            'recipient_name' => 'nombre del destinatario',
            'recipient_phone' => 'teléfono del destinatario',
            'sender_name' => 'nombre de quien envía',
            'message' => 'mensaje',
            'expires_in_months' => 'vigencia',
            'payments' => 'pagos',
        ];
    }
}
