<?php

namespace App\Actions\Pos;

use App\Models\Customer;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Customers\CustomerAddressService;
use App\Services\TransactionPaymentService;

/**
 * Creates an order (pedido) with reserved stock and a pending delivery.
 *
 * Shared by the web POS drawer and the mobile app: both send the same payload
 * and both get the order normalized the same way (contact type and phone).
 */
class CreateStoreOrderAction
{
    public function __construct(
        private readonly TransactionPaymentService $payments,
        private readonly CustomerAddressService $customerAddresses,
    ) {}

    /**
     * @param  array<string, mixed>  $data  contact_info, cartItems, delivery_date, totals and customer id
     */
    public function execute(array $data, User $user): Transaction
    {
        $customer = $this->resolveCustomer($data);

        $data['customer_id'] = $data['customer_id'] ?? $data['customerId'] ?? $customer?->id;

        // Delivery vs. counter pickup belongs to the order contact, so the orders
        // modal can tell them apart without guessing from the address. The contact
        // itself wins: the mobile app already sends it inside `contact_info`.
        $fulfillment = ($data['contact_info']['fulfillment'] ?? $data['fulfillment'] ?? 'delivery') === 'pickup'
            ? 'pickup'
            : 'delivery';
        $data['contact_info'] = $this->normalizeContactInfo($data['contact_info'] ?? [], $customer, $fulfillment);

        // The address flags belong to the customer, not to the order: they are
        // handled here so the payment service only receives order data.
        $saveCustomerAddress = (bool) ($data['save_customer_address'] ?? false);
        $customerAddress = $data['customer_address'] ?? null;
        unset($data['save_customer_address'], $data['customer_address'], $data['fulfillment']);

        $transaction = $this->payments->handleNewOrder($user, $data);

        if ($saveCustomerAddress && $customer && is_array($customerAddress)) {
            $this->customerAddresses->save($customer, $customerAddress);
        }

        return $transaction;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveCustomer(array $data): ?Customer
    {
        $customerId = $data['customer_id'] ?? $data['customerId'] ?? null;

        return $customerId ? Customer::find($customerId) : null;
    }

    /**
     * Order contact: 'comanda' (restaurant mode) or 'pedido' (retail). When the
     * contact has no phone, the customer phone is inherited.
     *
     * @param  array<string, mixed>  $contactInfo
     * @return array<string, mixed>
     */
    private function normalizeContactInfo(array $contactInfo, ?Customer $customer, string $fulfillment): array
    {
        $contactInfo['type'] = ($contactInfo['type'] ?? null) === 'comanda' ? 'comanda' : 'pedido';
        $contactInfo['fulfillment'] = $fulfillment;

        if (empty($contactInfo['phone'] ?? null) && $customer?->phone) {
            $contactInfo['phone'] = $customer->phone;
        }

        return $contactInfo;
    }
}
