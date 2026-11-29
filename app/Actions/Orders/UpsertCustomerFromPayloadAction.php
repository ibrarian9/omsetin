<?php

namespace App\Actions\Orders;

use App\Models\Customer;
use Illuminate\Database\UniqueConstraintViolationException;

class UpsertCustomerFromPayloadAction
{
    public function forNewOrder(array $payload, int $teamId, string $defaultLeadSource = 'IKLAN'): Customer
    {
        $cleanPhone = Customer::normalizePhone($payload['customer_phone'] ?? '');
        [$customer, $wasCreated] = $this->findOrCreateLocked($cleanPhone, $payload, $teamId, $defaultLeadSource);

        if (!$wasCreated) {
            $updates = array_filter([
                'age' => $payload['customer_age'] ?? null,
                'address_detail' => $payload['customer_address'] ?? null,
                'subdistrict' => $payload['customer_subdistrict'] ?? null,
                'city' => $payload['customer_city'] ?? null,
                'province' => $payload['customer_province'] ?? null,
                'postal_code' => isset($payload['customer_postal_code']) ? mb_substr((string) $payload['customer_postal_code'], 0, 10) : null,
            ], fn ($v) => $v !== null && $v !== '');

            if (!empty($updates)) {
                $customer->update($updates);
            }
        }

        $customer->increment('total_orders_count');

        return $customer;
    }

    public function forOrderUpdate(array $payload, int $teamId, ?Customer $existingCustomer): Customer
    {
        $normalizedPhone = Customer::normalizePhone($payload['customer_phone'] ?? '');

        if ($existingCustomer && $existingCustomer->phone_normalized === $normalizedPhone) {
            $customer = Customer::whereKey($existingCustomer->id)->lockForUpdate()->firstOrFail();
            $customerUpdate = [
                'name' => trim((string) $payload['customer_name']),
                'address_detail' => $payload['customer_address'] ?? $customer->address_detail,
            ];

            foreach ([
                'customer_subdistrict' => 'subdistrict',
                'customer_city' => 'city',
                'customer_province' => 'province',
            ] as $inputKey => $column) {
                if (array_key_exists($inputKey, $payload)) {
                    $customerUpdate[$column] = $payload[$inputKey] ? trim((string) $payload[$inputKey]) : null;
                }
            }

            if (array_key_exists('customer_postal_code', $payload)) {
                $customerUpdate['postal_code'] = $payload['customer_postal_code']
                    ? mb_substr(trim((string) $payload['customer_postal_code']), 0, 10)
                    : null;
            }

            $customer->update($customerUpdate);

            return $customer;
        }

        [$customer, $wasCreated] = $this->findOrCreateLocked($normalizedPhone, $payload, $teamId, $payload['lead_source_code'] ?? 'IKLAN');

        if (!$wasCreated) {
            $customerUpdate = [
                'name' => trim((string) $payload['customer_name']),
                'address_detail' => $payload['customer_address'] ?? $customer->address_detail,
            ];

            foreach ([
                'customer_subdistrict' => 'subdistrict',
                'customer_city' => 'city',
                'customer_province' => 'province',
            ] as $inputKey => $column) {
                if (array_key_exists($inputKey, $payload)) {
                    $customerUpdate[$column] = $payload[$inputKey] ? trim((string) $payload[$inputKey]) : $customer->{$column};
                }
            }

            if (array_key_exists('customer_postal_code', $payload)) {
                $customerUpdate['postal_code'] = $payload['customer_postal_code']
                    ? mb_substr(trim((string) $payload['customer_postal_code']), 0, 10)
                    : $customer->postal_code;
            }

            $customer->update($customerUpdate);
        }

        return $customer;
    }

    /**
     * @return array{0: Customer, 1: bool}
     */
    protected function findOrCreateLocked(string $cleanPhone, array $payload, int $teamId, string $defaultLeadSource): array
    {
        $customer = Customer::where('phone_normalized', $cleanPhone)->lockForUpdate()->first();
        if ($customer) {
            return [$customer, false];
        }

        try {
            $created = Customer::create([
                'phone_normalized' => $cleanPhone,
                'name' => trim((string) $payload['customer_name']),
                'age' => $payload['customer_age'] ?? null,
                'address_detail' => $payload['customer_address'] ?? null,
                'subdistrict' => $payload['customer_subdistrict'] ?? null,
                'city' => $payload['customer_city'] ?? null,
                'province' => $payload['customer_province'] ?? null,
                'postal_code' => isset($payload['customer_postal_code']) ? mb_substr((string) $payload['customer_postal_code'], 0, 10) : null,
                'first_lead_source' => $payload['lead_source_code'] ?? $defaultLeadSource,
                'owned_by_team_id' => $teamId,
            ]);

            return [$created, true];
        } catch (UniqueConstraintViolationException) {
            $locked = Customer::where('phone_normalized', $cleanPhone)->lockForUpdate()->firstOrFail();

            return [$locked, false];
        }
    }
}

