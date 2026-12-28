<?php

namespace App\Http\Requests\Voice;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * On/off switch of the voice product entry, flipped from the Point of Sale itself.
 *
 * Body:
 *
 * ```json
 * { "voice_enabled": true }
 * ```
 *
 * Like the scale switch, this endpoint carries no permission of its own: every
 * user who can open the Point of Sale (`pos.access`, enforced by the route
 * middleware) can turn the dictation on or off for the business.
 */
class UpdateVoicePreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'voice_enabled' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'voice_enabled.required' => 'Indica si el dictado por voz está habilitado.',
            'voice_enabled.boolean' => 'La preferencia del dictado por voz debe ser verdadera o falsa.',
        ];
    }

    /**
     * The POS panel consumes a JSON contract: the 422 must carry the field
     * errors instead of an Inertia redirect.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
