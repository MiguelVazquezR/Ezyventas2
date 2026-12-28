<?php

namespace App\Http\Requests\Voice;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Lines of a voice dictation, already parsed by the browser:
 *
 * ```json
 * {
 *   "lines": [
 *     { "consulta": "coca cola 600", "texto": "coca cola 600" }
 *   ]
 * }
 * ```
 *
 * A line names the product and nothing else: the cashier sets how much to sell
 * in the review panel, so no amount travels with the dictation.
 *
 * The endpoint is part of the Point of Sale and carries no permission of its
 * own: `pos.access` (route middleware) is the only gate, the same rule the
 * scale endpoints follow.
 */
class ResolveVoiceCommandRequest extends FormRequest
{
    /** A single dictation never carries more products than this. */
    private const MAX_LINES = 20;

    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('pos.access');
    }

    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*.consulta' => ['required', 'string', 'max:120'],
            'lines.*.texto' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'lines.required' => 'No se recibió ningún producto dictado.',
            'lines.min' => 'No se recibió ningún producto dictado.',
            'lines.max' => 'Solo se pueden dictar hasta '.self::MAX_LINES.' productos a la vez.',
            'lines.*.consulta.required' => 'Falta el nombre de un producto.',
            'lines.*.consulta.max' => 'El nombre dictado es demasiado largo.',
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
