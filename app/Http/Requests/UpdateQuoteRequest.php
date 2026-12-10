<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateQuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Empty money inputs show a placeholder and mean zero.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'subtotal' => $this->input('subtotal') ?? 0,
            'total_discount' => $this->input('total_discount') ?? 0,
            'total_tax' => $this->input('total_tax') ?? 0,
            'shipping_cost' => $this->input('shipping_cost') ?? 0,
            'total_amount' => $this->input('total_amount') ?? 0,
            'items' => collect($this->input('items', []))->map(function ($item) {
                $item['unit_price'] = $item['unit_price'] ?? 0;
                $item['line_total'] = $item['line_total'] ?? 0;

                return $item;
            })->all(),
        ]);
    }

    public function rules(): array
    {
        // Las reglas son idénticas a las de creación para este caso
        return [
            'customer_id' => 'nullable|exists:customers,id',
            'expiry_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'subtotal' => 'required|numeric',
            'total_discount' => 'required|numeric',
            'total_tax' => 'required|numeric',
            'tax_type' => 'nullable|string|in:added,included',
            'tax_rate' => 'nullable|numeric',
            'shipping_cost' => 'required|numeric',
            'total_amount' => 'required|numeric',
            'recipient_name' => 'nullable|string|max:255',
            'recipient_email' => 'nullable|email|max:255',
            'recipient_phone' => 'nullable|string|max:255',
            'shipping_address' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.itemable_id' => 'required',
            'items.*.itemable_type' => 'required|string',
            'items.*.description' => 'required|string',
            'items.*.quantity' => 'required|numeric|min:1',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.line_total' => 'required|numeric|min:0',
            'items.*.variant_details' => 'nullable|array',
            'custom_fields' => 'nullable|array',
        ];
    }
}