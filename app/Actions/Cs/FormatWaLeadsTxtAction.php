<?php

namespace App\Actions\Cs;

use App\Models\CsWaChatLead;

class FormatWaLeadsTxtAction
{
    /**
     * Format extracted WA chat leads strictly as: id,no_hp_customer,no_hp_wa_cs.
     *
     * @param iterable<int, array<string, mixed>|CsWaChatLead> $rows
     */
    public function format(iterable $rows, bool $preferMatchedOnly = true, ?string $defaultCsPhone = null): string
    {
        $lines = [];
        $seen = [];

        foreach ($rows as $row) {
            $leadCode = trim((string) (is_array($row) ? ($row['lead_code'] ?? '') : ($row->lead_code ?? '')));
            $customerPhone = trim((string) (is_array($row) ? ($row['customer_phone'] ?? '') : ($row->customer_phone ?? '')));
            $csPhone = trim((string) (is_array($row) ? ($row['cs_phone'] ?? $defaultCsPhone ?? '') : ($row->cs_phone ?? $defaultCsPhone ?? '')));

            // Strict Rule 1: Always ignore any chat/lead without a valid tracking ID
            if ($leadCode === '' || $leadCode === '-') {
                continue;
            }

            $line = $this->formatSingleLine($leadCode, $customerPhone, $csPhone);
            if (isset($seen[$line])) {
                continue;
            }

            $seen[$line] = true;
            $lines[] = $line;
        }

        return implode("\n", $lines);
    }

    public function formatSingleLine(?string $leadCode, ?string $customerPhone, ?string $csPhone): string
    {
        $clean = static fn (?string $v): string => preg_replace('/\s+/', '', trim((string) $v)) ?? '';

        $id = $clean($leadCode);
        $cust = $clean($customerPhone);
        $cs = $clean($csPhone);

        return ($id !== '' ? $id : '-')
            . ','
            . ($cust !== '' ? $cust : '-')
            . ','
            . ($cs !== '' ? $cs : '-');
    }
}

