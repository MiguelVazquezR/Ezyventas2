<?php

namespace App\Http\Requests\SmartCheckout;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * On/off switch of the bulk scale, changed from the Point of Sale itself
 * (decision D2: the business can enable or disable it at any time from the POS).
 *
 * Body:
 *
 * ```json
 * { "scale_enabled": true }
 * ```
 *
 * This feature carries no permission of its own: every user who can open the
 * Point of Sale (`pos.access`, enforced by the route middleware) can use and
 * configure it. The route and this request deliberately check nothing else.
 */
class UpdatePreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'scale_enabled' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'scale_enabled.required' => 'Indica si la báscula está habilitada.',
            'scale_enabled.boolean' => 'La preferencia de la báscula debe ser verdadera o falsa.',
        ];
    }

    /**
     * The app renders every error outside /api/* as an Inertia page/redirect
     * (bootstrap/app.php + ApiExceptionRenderer), but this endpoint has a JSON
     * contract: the POS panel needs the 422 with the field errors.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
