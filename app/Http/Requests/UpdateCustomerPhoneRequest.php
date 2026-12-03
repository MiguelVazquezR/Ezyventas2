<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\ValidationException;

class UpdateCustomerPhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The cashier may paste the number with the country code (+52 / 521 / 044)
     * or with spaces and dashes, so the national number is extracted before
     * validating. Same rule as the WhatsApp row in the print dialog.
     */
    protected function prepareForValidation(): void
    {
        $phone = preg_replace('/\D+/', '', (string) $this->input('phone'));

        // Longer than the national number: the leading prefixes are dropped.
        if (strlen($phone) > 10) {
            $phone = substr($phone, -10);
        }

        $this->merge(['phone' => $phone]);
    }

    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'digits:10'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.required' => 'El teléfono es obligatorio.',
            'phone.digits' => 'El teléfono debe tener 10 dígitos.',
        ];
    }

    /**
     * The print dialog saves the phone through axios, so this endpoint always
     * answers JSON: a redirect would leave the SPA without the error bag.
     */
    protected function failedValidation(Validator $validator): void
    {
        if ($this->expectsJson()) {
            throw new HttpResponseException(response()->json([
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422));
        }

        throw new ValidationException($validator);
    }
}
