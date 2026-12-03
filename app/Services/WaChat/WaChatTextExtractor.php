<?php

namespace App\Services\WaChat;

use App\Models\Customer;

/**
 * Deterministic parser & validator for text-only exported WhatsApp chat transcripts.
 * Strictly scans chat #1 and chat #2 for 4-10 digit lead IDs while stripping phones, prices, and media lines.
 */
class WaChatTextExtractor
{
    public const MAX_CHAT_MESSAGES_FOR_ID = 2;
    public const MIN_LEAD_CODE_DIGITS = 4;
    public const MAX_LEAD_CODE_DIGITS = 10;

    /**
     * Strip WA media placeholders so only pure text chat lines remain.
     */
    public function sanitizeTextOnlyContent(string $rawText): string
    {
        $lines = preg_split('/\R/u', str_replace("\r\n", "\n", $rawText)) ?: [];
        $kept = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '') {
                $kept[] = '';
                continue;
            }

            if (preg_match('/^(?:<|\x{200e})?\s*(?:media\s+omitted|media\s+tidak\s+disertakan|pesan\s+media\s+tidak\s+disertakan|image\s+omitted|video\s+omitted|sticker\s+omitted|audio\s+omitted|document\s+omitted|gif\s+omitted|contact\s+card\s+omitted|gambar\s+tidak\s+disertakan|video\s+tidak\s+disertakan|stiker\s+tidak\s+disertakan|audio\s+tidak\s+disertakan|dokumen\s+tidak\s+disertakan)\s*>?$/iu', $trimmed)) {
                continue;
            }

            if (preg_match('/:\s*(?:<|\x{200e})?(?:media\s+omitted|media\s+tidak\s+disertakan|image\s+omitted|video\s+omitted|sticker\s+omitted|audio\s+omitted|document\s+omitted|gif\s+omitted)>?\s*$/iu', $trimmed)) {
                continue;
            }

            if (preg_match('/Messages and calls are end-to-end encrypted|Pesan dan panggilan terenkripsi secara end-to-end/iu', $trimmed)) {
                continue;
            }

            $kept[] = rtrim($line);
        }

        $collapsed = preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept)) ?? implode("\n", $kept);

        return trim($collapsed);
    }

    /**
     * Parse text-only chat export deterministically into chunks and strictly validated rows.
     *
     * @return array{total_blocks: int, chunks: array<int, array<string, mixed>>, items: array<int, array<string, mixed>>}
     */
    public function parseDeterministicChats(string $textOnly, ?string $csPhone, string $originalFilename = ''): array
    {
        if (trim($textOnly) === '') {
            return ['total_blocks' => 0, 'chunks' => [], 'items' => []];
        }

        $chunks = $this->splitBlocks($textOnly);
        $items = [];
        $parsedChunks = [];
        $totalBlocks = 0;

        foreach ($chunks as $idx => $block) {
            $parsed = $this->extractSingleBlockDeterministic($block, $csPhone, $originalFilename, $idx === 0);
            if ($parsed === null) {
                continue;
            }
            $totalBlocks += 1;

            if ($parsed['_scrubbed_top_two'] !== '') {
                $parsedChunks[] = [
                    'index' => $idx + 1,
                    'compact_text' => $this->compactBlockForAi($block),
                    'baseline' => $parsed,
                ];
            }

            if (!empty($parsed['lead_code'])) {
                $items[] = $parsed;
            }
        }

        return [
            'total_blocks' => $totalBlocks,
            'chunks' => $parsedChunks,
            'items' => $this->deduplicateItems($items, $csPhone),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function splitBlocks(string $textOnly): array
    {
        if (preg_match('/^===\s*CHAT\s*#?\d+\s*===/im', $textOnly)) {
            $parts = preg_split('/(?=(?:^|\R)===\s*CHAT\s*#?\d+\s*===)/im', $textOnly) ?: [];
            $filtered = array_values(array_filter(array_map('trim', $parts), fn (string $p) => preg_match('/^===\s*CHAT\b/i', $p) === 1));
            if (!empty($filtered)) {
                return $filtered;
            }
        }

        $parts = preg_split('/\R\s*(?:={3,}|-{3,})\s*\R/u', $textOnly) ?: [];
        $parts = array_values(array_filter(array_map('trim', $parts), function (string $p): bool {
            if ($p === '') {
                return false;
            }
            $nonCommentLines = array_filter(preg_split('/\R/u', $p) ?: [], fn ($l) => trim($l) !== '' && !str_starts_with(trim($l), '#'));

            return !empty($nonCommentLines);
        }));

        if (count($parts) > 1) {
            return $parts;
        }

        $labeled = preg_split('/(?=(?:^|\R)\s*(?:CUSTOMER_PHONE|WhatsApp Chat with|CHAT\s+WITH)\s*:?)/iu', $textOnly) ?: [];
        $labeled = array_values(array_filter(array_map('trim', $labeled), fn ($p) => trim($p) !== ''));
        if (count($labeled) > 1) {
            return $labeled;
        }

        $paragraphs = preg_split('/\R{2,}/u', $textOnly) ?: [];
        $paragraphs = array_values(array_filter(array_map('trim', $paragraphs), fn ($p) => $p !== ''));
        if (count($paragraphs) > 1) {
            $chunksWithPhones = array_filter($paragraphs, fn (string $p) => preg_match('/(?:\+?62|0)8[0-9\-\s]{7,14}/', $p) === 1);
            if (count($chunksWithPhones) >= 2 && count($chunksWithPhones) === count($paragraphs)) {
                return $paragraphs;
            }
        }

        return [trim($textOnly)];
    }

    public function compactBlockForAi(string $block): string
    {
        $lines = preg_split('/\R/u', trim($block)) ?: [];
        $headerLines = [];
        $messageLines = [];
        $inMessages = false;

        foreach ($lines as $line) {
            $t = trim($line);
            if ($t === '' || str_starts_with($t, '#')) {
                continue;
            }
            if (preg_match('/^MESSAGES\s*(?:\(TEXT ONLY\))?\s*:/i', $t)) {
                $inMessages = true;
                $headerLines[] = $t;
                continue;
            }
            if (!$inMessages && preg_match('/^(?:===|CUSTOMER_PHONE:|CS_PHONE:|CHAT_DATE:)/i', $t)) {
                $headerLines[] = $t;
                continue;
            }
            if (!$inMessages && preg_match('/^CONTACT_NAME:/i', $t)) {
                continue;
            }
            $messageLines[] = mb_substr($t, 0, 220);
        }

        $firstTwoMessages = array_slice($messageLines, 0, self::MAX_CHAT_MESSAGES_FOR_ID);

        return implode("\n", array_merge($headerLines, $firstTwoMessages));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function extractSingleBlockDeterministic(string $block, ?string $csPhone, string $originalFilename, bool $isFirstBlock): ?array
    {
        $cleanLines = array_values(array_filter(
            array_map('trim', preg_split('/\R/u', $block) ?: []),
            fn (string $line) => $line !== '' && !str_starts_with($line, '#') && !preg_match('/^={5,}$/', $line)
        ));

        if (empty($cleanLines)) {
            return null;
        }

        $blockCsPhone = $this->normalizePhoneOrNull($this->extractHeaderValue($block, 'CS_PHONE')) ?? $csPhone;
        $rawChatDate = $this->extractHeaderValue($block, 'CHAT_DATE');
        $blockChatDate = ($rawChatDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawChatDate)) ? $rawChatDate : null;

        $customerPhoneRaw = $this->extractHeaderValue($block, 'CUSTOMER_PHONE');
        $customerPhone = $this->normalizePhoneOrNull($customerPhoneRaw);

        $contactName = (string) ($this->extractHeaderValue($block, 'CONTACT_NAME') ?? '');
        if ($contactName === '-') {
            $contactName = '';
        }

        if (!$customerPhone) {
            $detectedPhone = $this->detectCustomerPhoneFromWaLines($cleanLines, $blockCsPhone, $originalFilename, $isFirstBlock);
            $customerPhoneRaw = $detectedPhone['raw'];
            $customerPhone = $detectedPhone['normalized'];
            if ($contactName === '' && $detectedPhone['name'] !== '') {
                $contactName = $detectedPhone['name'];
            }
        }

        $firstTime = null;
        $messageOnlyLines = [];
        $inMessagesSection = false;
        $hasMessagesLabel = preg_match('/^MESSAGES\s*(?:\(TEXT ONLY\))?\s*:/im', $block) === 1;

        foreach ($cleanLines as $line) {
            if (preg_match('/^(?:===|CUSTOMER_PHONE:|CONTACT_NAME:|CS_PHONE:|CHAT_DATE:)/i', $line)) {
                continue;
            }
            if (preg_match('/^MESSAGES\s*(?:\(TEXT ONLY\))?\s*:/i', $line)) {
                $inMessagesSection = true;
                continue;
            }
            if ($hasMessagesLabel && !$inMessagesSection) {
                continue;
            }

            if ($firstTime === null && preg_match('/\[(?:\d{1,2}\/\d{1,2}\/\d{2,4},\s*)?(\d{1,2}[:.]\d{2})/', $line, $tm)) {
                $firstTime = str_replace('.', ':', $tm[1]);
            } elseif ($firstTime === null && preg_match('/^\d{1,2}\/\d{1,2}\/\d{2,4},\s*(\d{1,2}[:.]\d{2})\s*-/', $line, $tm)) {
                $firstTime = str_replace('.', ':', $tm[1]);
            }

            $payloadText = $this->stripWaTimestampAndSender($line);
            if ($payloadText !== '') {
                $messageOnlyLines[] = $payloadText;
            }
        }

        $firstTwoMessages = array_slice($messageOnlyLines, 0, self::MAX_CHAT_MESSAGES_FOR_ID);
        $scrubbedTopTwo = trim(implode("\n", array_map(
            fn (string $l) => $this->stripPhoneNumbersFromText($l),
            $firstTwoMessages
        )));

        $leadCode = $this->extractLeadCodeFromFirstTwoChats($firstTwoMessages);

        if (!$customerPhone && !$leadCode) {
            return null;
        }

        $topSnippetSource = !empty($firstTwoMessages)
            ? implode(' | ', $firstTwoMessages)
            : ($contactName ?: implode(' | ', array_slice($cleanLines, 0, 2)));

        return [
            'lead_code' => $leadCode,
            'has_lead_code' => $leadCode !== null,
            'customer_phone' => $customerPhone,
            'customer_phone_raw' => $customerPhoneRaw ?: $customerPhone,
            'customer_name' => $contactName !== '' ? mb_substr($contactName, 0, 120) : null,
            'cs_phone' => $blockCsPhone,
            'chat_date' => $blockChatDate,
            'first_message_time' => $firstTime,
            'top_snippet' => mb_substr(trim($topSnippetSource), 0, 280),
            'extraction_source' => 'local',
            '_scrubbed_top_two' => $scrubbedTopTwo,
        ];
    }

    public function extractHeaderValue(string $text, string $key): ?string
    {
        if (preg_match('/^(?:#\s*)?' . preg_quote($key, '/') . '\s*:\s*(.+)$/im', $text, $m)) {
            $val = trim($m[1]);

            return $val === '' || $val === '-' ? null : $val;
        }

        return null;
    }

    public function normalizePhoneOrNull(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '' || $trimmed === '-') {
            return null;
        }

        $digitsOnly = preg_replace('/[^0-9]/', '', $trimmed) ?? '';
        if (strlen($digitsOnly) < 8 || strlen($digitsOnly) > 16) {
            return null;
        }

        $norm = Customer::normalizePhone($digitsOnly);
        if (strlen($norm) < 9 || strlen($norm) > 16) {
            return null;
        }

        return $norm;
    }

    /**
     * @param array<int, string> $lines
     * @return array{raw: ?string, normalized: ?string, name: string}
     */
    protected function detectCustomerPhoneFromWaLines(array $lines, ?string $csPhone, string $originalFilename, bool $isFirstBlock): array
    {
        $candidateRaw = null;
        $candidateName = '';

        foreach ($lines as $line) {
            if (preg_match('/^(?:\[)?\d{1,2}\/\d{1,2}\/\d{2,4},\s*\d{1,2}[:.]\d{2}(?:[:.]\d{2})?(?:\])?\s*(?:-\s*)?([^:]{2,60}):\s+/u', $line, $m)) {
                $sender = trim($m[1]);
                if (!preg_match('/^(?:Customer|Pembeli|CS|Admin|Saya|Anda|You)$/iu', $sender)) {
                    $norm = $this->normalizePhoneOrNull($sender);
                    if ($norm && $norm !== $csPhone) {
                        return ['raw' => $sender, 'normalized' => $norm, 'name' => ''];
                    }
                    if ($candidateName === '') {
                        $candidateName = $sender;
                    }
                }
            }

            if ($candidateRaw === null && preg_match('/(\+?62[\s\-]?8[0-9\s\-]{7,14}|08[0-9\s\-]{8,14})/', $line, $pm)) {
                $norm = $this->normalizePhoneOrNull($pm[1]);
                if ($norm && $norm !== $csPhone) {
                    $candidateRaw = trim($pm[1]);

                    return ['raw' => $candidateRaw, 'normalized' => $norm, 'name' => $candidateName];
                }
            }
        }

        if ($isFirstBlock && $originalFilename !== '') {
            if (preg_match('/WhatsApp\s+Chat\s+(?:with|dengan)\s+(.+?)\.(?:txt|TXT)$/iu', $originalFilename, $fm)) {
                $label = trim($fm[1]);
                $norm = $this->normalizePhoneOrNull($label);
                if ($norm && $norm !== $csPhone) {
                    return ['raw' => $label, 'normalized' => $norm, 'name' => $candidateName];
                }
                if ($candidateName === '') {
                    $candidateName = $label;
                }
            }
        }

        return ['raw' => null, 'normalized' => null, 'name' => $candidateName];
    }

    protected function stripWaTimestampAndSender(string $line): string
    {
        $stripped = preg_replace('/^\[\d{1,2}[:.]\d{2}(?:[:.]\d{2})?\]\s*(?:[^:]{1,40}):\s*/u', '', $line) ?? $line;
        $stripped = preg_replace('/^(?:\[)?\d{1,2}\/\d{1,2}\/\d{2,4},\s*\d{1,2}[:.]\d{2}(?:[:.]\d{2})?(?:\])?\s*(?:-\s*)?(?:[^:]{1,60}):\s*/u', '', $stripped) ?? $stripped;

        return trim($stripped);
    }

    /**
     * Strip Indonesian/international phone numbers & WhatsApp links while preserving 4-10 digit tracking IDs.
     */
    public function stripPhoneNumbersFromText(string $text): string
    {
        $cleaned = preg_replace('#https?://\S+|\bwa\.me/[0-9]+#iu', ' ', $text) ?? $text;
        $cleaned = preg_replace('/(?<!\d)(?:\+?62|0)[\s.\-\/]*(?:\(?\d{2,4}\)?[\s.\-\/]*){2,6}\d{2,5}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/(?<!\d)8[1235789][0-9](?:[\s.\-\/]+\d{2,5}){2,4}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b((?:nomor|no\.?\s*hp|no\.?\s*wa|no|hp|wa|whatsapp|telp|tlp|telepon|hubungi|kontak|alternatif|call)\b[\s:.\-]*)8[1235789][0-9]\d{6,11}(?!\d)/iu', '$1 ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/(?<!\d)\d{2,4}(?:[\s\-]+\d{2,5}){2,4}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/(?<!\d)(?:\d[\s.\-]?){10,18}\d(?!\d)/u', ' ', $cleaned) ?? $cleaned;

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * Strip prices, currency values, and measurement/time tokens before numeric ID scans.
     */
    public function stripPricesAndUnitsFromText(string $text): string
    {
        $cleaned = preg_replace('/\b(?:Rp|IDR)\.?\s*[0-9.,]+|\b\d{1,3}(?:\.\d{3})+\b/iu', ' ', $text) ?? $text;
        $cleaned = preg_replace('/\b(?:harga|harganya|nominal|total|ongkir|dp|transfer|tf|bayar|diskon|cashback|senilai|sebesar)\b[\s:.\-]*[0-9.,]+/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b[0-9.,]+\s*(?:rb|ribu|jt|juta|rupiah|gr|gram|kg|ml|liter|pcs|box|botol|sachet|kapsul|tablet|wib|wita|wit)\b/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(?:jam|pukul)\s*[0-9.:]{3,5}\b/iu', ' ', $cleaned) ?? $cleaned;

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * Search ONLY first chat & second chat lines for 4-10 digit IDs like "8900", "9900110", "#9900110", "[9900110]", "ID: 9900110".
     *
     * @param array<int, string> $firstTwoMessages
     */
    protected function extractLeadCodeFromFirstTwoChats(array $firstTwoMessages): ?string
    {
        foreach (array_slice($firstTwoMessages, 0, self::MAX_CHAT_MESSAGES_FOR_ID) as $rawLine) {
            $trimmedRaw = trim((string) $rawLine);
            if ($trimmedRaw === '' || preg_match('/\b(?:kode\s*pos|postal|rt\s*\d|rw\s*\d|ongkir|total\s*:?\s*rp)\b/iu', $trimmedRaw)) {
                continue;
            }

            $line = $this->stripPhoneNumbersFromText($trimmedRaw);
            if ($line === '') {
                continue;
            }

            $explicitPatterns = [
                '/^[#\[\(\s]*([0-9]{4,10})[\]\)\s]*$/u',
                '/(?:^|\s)(?:#|ID\s*:?\s*|KODE\s*:?\s*|REF\s*:?\s*|\([OFR]\)\s*)([A-Z0-9\-]{4,14})(?=\s|$|[\]\),.!?:])/iu',
                '/[\[\(]([0-9]{4,10})[\]\)]/u',
            ];
            foreach ($explicitPatterns as $pattern) {
                if (preg_match($pattern, $line, $m)) {
                    $code = strtoupper($m[1]);
                    if ($this->isValidLeadCodeCandidate($code)) {
                        return $code;
                    }
                }
            }

            $withoutPrices = $this->stripPricesAndUnitsFromText($line);
            if ($withoutPrices === '') {
                continue;
            }

            foreach (['/^([0-9]{4,10})(?=\s|[-|_,.:;]|$)/u', '/\b([1-9][0-9]{3,9})\b/'] as $fallbackPattern) {
                if (preg_match($fallbackPattern, $withoutPrices, $m) && $this->isValidLeadCodeCandidate($m[1])) {
                    return $m[1];
                }
            }
        }

        return null;
    }

    public function isValidLeadCodeCandidate(string $code): bool
    {
        $clean = trim($code);
        if ($clean === '' || strlen($clean) < self::MIN_LEAD_CODE_DIGITS || strlen($clean) > 14) {
            return false;
        }
        if (preg_match('/^20[23][0-9]$/', $clean) || preg_match('/^(?:\+?62|0)8/i', $clean)) {
            return false;
        }
        $digitsOnly = preg_replace('/[^0-9]/', '', $clean) ?? '';
        if (strlen($digitsOnly) < self::MIN_LEAD_CODE_DIGITS || strlen($digitsOnly) > self::MAX_LEAD_CODE_DIGITS) {
            return false;
        }
        if (ctype_digit($clean) && (strlen($clean) < self::MIN_LEAD_CODE_DIGITS || strlen($clean) > self::MAX_LEAD_CODE_DIGITS)) {
            return false;
        }

        return true;
    }

    /**
     * Deduplicate extracted items within a single export by chat_date + customer_phone.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public function deduplicateItems(array $items, ?string $defaultCsPhone): array
    {
        $byKey = [];
        $anonymous = [];

        foreach ($items as $item) {
            $rawCode = isset($item['lead_code']) ? trim((string) $item['lead_code']) : '';
            if ($rawCode === '' || !$this->isValidLeadCodeCandidate($rawCode)) {
                continue;
            }

            $item['lead_code'] = strtoupper($rawCode);
            $item['has_lead_code'] = true;

            $phone = $this->normalizePhoneOrNull($item['customer_phone'] ?? null);
            $item['customer_phone'] = $phone;
            $item['cs_phone'] = $this->normalizePhoneOrNull($item['cs_phone'] ?? null) ?? $defaultCsPhone;

            if ($phone === null) {
                $anonymous[] = $item;
                continue;
            }

            $dedupKey = !empty($item['chat_date']) ? "{$item['chat_date']}|{$phone}" : $phone;
            if (!isset($byKey[$dedupKey])) {
                $byKey[$dedupKey] = $item;
                continue;
            }
            if (empty($byKey[$dedupKey]['lead_code']) && !empty($item['lead_code'])) {
                $byKey[$dedupKey] = $item;
            }
        }

        return array_values(array_merge(array_values($byKey), $anonymous));
    }

    /**
     * Strip internal scratch fields before returning items to callers.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public function stripInternalFields(array $items): array
    {
        return array_values(array_map(function (array $item): array {
            unset($item['_scrubbed_top_two']);

            return $item;
        }, $items));
    }
}

