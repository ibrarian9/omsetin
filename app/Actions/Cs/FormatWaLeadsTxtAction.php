<?php

namespace App\Actions\Cs;

use App\Models\CsWaChatLead;

class FormatWaLeadsTxtAction
{
    /**
     * Format extracted WA chat leads strictly as: id, no_hp_customer, no_hp_wa_cs.
     *
     * @param iterable<int, array<string, mixed>|CsWaChatLead> $rows
     */
    public function format(iterable $rows, bool $preferMatchedOnly = true, ?string $defaultCsPhone = null): string
    {
        $normalized = [];

        foreach ($rows as $row) {
            $leadCode = trim((string) (is_array($row) ? ($row['lead_code'] ?? '') : ($row->lead_code ?? '')));
            $customerPhone = trim((string) (is_array($row) ? ($row['customer_phone'] ?? '') : ($row->customer_phone ?? '')));
            $csPhone = trim((string) (is_array($row) ? ($row['cs_phone'] ?? $defaultCsPhone ?? '') : ($row->cs_phone ?? $defaultCsPhone ?? '')));

            // Strict Rule 1: Always ignore any chat/lead without a valid tracking ID
            if ($leadCode === '' || $leadCode === '-') {
                continue;
            }

            $normalized[] = [
                'lead_code' => $leadCode,
                'customer_phone' => $customerPhone,
                'cs_phone' => $csPhone,
            ];
        }

        return implode("\n", array_map(
            fn (array $item) => $this->formatSingleLine($item['lead_code'], $item['customer_phone'], $item['cs_phone']),
            $normalized
        ));
    }

    public function formatSingleLine(?string $leadCode, ?string $customerPhone, ?string $csPhone): string
    {
        $id = ($leadCode !== null && trim($leadCode) !== '') ? trim($leadCode) : '-';
        $cust = ($customerPhone !== null && trim($customerPhone) !== '') ? trim($customerPhone) : '-';
        $cs = ($csPhone !== null && trim($csPhone) !== '') ? trim($csPhone) : '-';

        return "{$id}, {$cust}, {$cs}";
    }
}

