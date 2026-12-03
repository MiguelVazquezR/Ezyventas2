<?php

namespace App\Services\Customers;

use App\Models\Customer;

/**
 * Writes the delivery address of an order back into the customer profile, so the
 * next order of the same customer arrives with the address already filled.
 */
class CustomerAddressService
{
    /**
     * Fields the POS address form edits. Everything else already stored in the
     * customer (cross streets, references typed in other screens) is preserved.
     */
    private const EDITABLE_FIELDS = [
        'street',
        'exterior_number',
        'interior_number',
        'neighborhood',
        'city',
        'state',
        'zip_code',
        'notes',
    ];

    /**
     * @param  array<string, mixed>  $address
     */
    public function save(Customer $customer, array $address): Customer
    {
        $stored = is_array($customer->address) ? $customer->address : [];

        // Legacy single-line key: the structured fields replace it from now on.
        unset($stored['text']);

        foreach (self::EDITABLE_FIELDS as $field) {
            $stored[$field] = trim((string) ($address[$field] ?? ''));
        }

        $customer->address = $stored;
        $customer->save();

        return $customer;
    }
}
