<?php

namespace App\Http\Requests\Printing;

use App\Services\Printing\PrintDataSourceResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Request that builds the ticket the print modal shows: the selected template
 * with the values of the document it is going to print.
 */
class ShowTicketPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'template_id' => ['required', 'integer', 'exists:print_templates,id'],
            'data_source_type' => ['required', 'string', Rule::in(PrintDataSourceResolver::SOURCE_TYPES)],
            'data_source_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'template_id.required' => 'Selecciona la plantilla que quieres ver.',
            'template_id.integer' => 'La plantilla seleccionada no es válida.',
            'template_id.exists' => 'La plantilla seleccionada ya no existe.',
            'data_source_type.required' => 'Indica el documento que se va a mostrar.',
            'data_source_type.in' => 'El tipo de documento no es válido.',
            'data_source_id.required' => 'Indica el documento que se va a mostrar.',
            'data_source_id.integer' => 'El documento seleccionado no es válido.',
            'data_source_id.min' => 'El documento seleccionado no es válido.',
        ];
    }
}
