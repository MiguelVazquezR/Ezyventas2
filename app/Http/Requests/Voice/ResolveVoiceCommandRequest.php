<?php

namespace App\Http\Requests\Voice;

use App\Services\Voice\VoiceTextNormalizer;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Lines of a voice dictation, already parsed by the browser:
 *
 * ```json
 * {
 *   "lines": [
 *     { "cantidad": 2, "unidad": null, "consulta": "cocas 600", "texto": "dos cocas de 600" }
 *   ]
 * }
 * ```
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
            'lines.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'lines.*.unidad' => ['nullable', 'string', Rule::in(VoiceTextNormalizer::UNITS)],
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
            'lines.*.cantidad.required' => 'Falta la cantidad de un producto.',
            'lines.*.cantidad.numeric' => 'La cantidad de un producto no es válida.',
            'lines.*.cantidad.gt' => 'La cantidad de un producto debe ser mayor que cero.',
            'lines.*.unidad.in' => 'La unidad dictada no es válida.',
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
