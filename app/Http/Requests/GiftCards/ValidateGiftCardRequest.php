<?php

namespace App\Http\Requests\GiftCards;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The cashier typed (or scanned) a gift card code in the cart.
 */
class ValidateGiftCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('pos.redeem_gift_cards');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Captura el código de la tarjeta de regalo.',
            'code.max' => 'El código de la tarjeta de regalo no es válido.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => 'código',
        ];
    }
}
