<?php

namespace App\Services\WaChat;

use App\Models\Customer;

/**
 * Deterministic parser & validator for text-only exported WhatsApp chat transcripts.
 * Scans Customer messages in a day chronologically in reverse so 2, 3+ IDs in the same day yield the 1 latest valid ID.
 */
class WaChatTextExtractor
{
    public const MAX_AI_MESSAGES_PER_BLOCK = 25;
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
        $ignoredItems = [];
        $parsedChunks = [];
        $totalBlocks = 0;

        foreach ($chunks as $idx => $block) {
            $parsed = $this->extractSingleBlockDeterministic($block, $csPhone, $originalFilename, $idx === 0);
            if ($parsed === null) {
                $emptyDiagnostic = $this->diagnoseUnreadableBlock($block, $csPhone);
                if ($emptyDiagnostic !== null) {
                    $totalBlocks += 1;
                    $ignoredItems[] = $emptyDiagnostic;
                }
                continue;
            }
            $totalBlocks += 1;

            if (!empty($parsed['_scrubbed_top_two'])) {
                $parsedChunks[] = [
                    'index' => $idx + 1,
                    'compact_text' => $this->compactBlockForAi($block, $parsed['cs_phone'] ?? $csPhone),
                    'baseline' => $parsed,
                ];
            } elseif (empty($parsed['lead_code'])) {
                $ignoredItems[] = $parsed;
            }

            if (!empty($parsed['lead_code'])) {
                $items[] = $parsed;
            } elseif (!empty($parsed['_scrubbed_top_two'])) {
                $ignoredItems[] = $parsed;
            }
        }

        $dedupedValid = $this->deduplicateItems($items, $csPhone);

        return [
            'total_blocks' => $totalBlocks,
            'chunks' => $parsedChunks,
            'items' => $dedupedValid,
            'ignored_items' => $this->deduplicateIgnoredItems($ignoredItems, $dedupedValid, $csPhone),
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

    public function compactBlockForAi(string $block, ?string $csPhone = null): string
    {
        $lines = preg_split('/\R/u', trim($block)) ?: [];
        $headerLines = [];
        $customerLines = [];
        $fallbackLines = [];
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
            $snippet = mb_substr($t, 0, 220);
            $fallbackLines[] = $snippet;
            $parsedLine = $this->parseWaMessageLine($t, $csPhone);
            if (!$parsedLine['is_cs']) {
                $customerLines[] = $snippet;
            }
        }

        $selectedMessages = !empty($customerLines) ? $customerLines : $fallbackLines;
        $tailMessages = array_slice($selectedMessages, -self::MAX_AI_MESSAGES_PER_BLOCK);

        return implode("\n", array_merge($headerLines, $tailMessages));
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

        $blockCsPhone = $this->normalizePhoneOrNull($this->extractHeaderValue($block, 'CS_PHONE'), true) ?? $csPhone;
        $rawChatDate = $this->extractHeaderValue($block, 'CHAT_DATE');
        $blockChatDate = ($rawChatDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawChatDate)) ? $rawChatDate : null;

        $customerPhoneRaw = $this->extractHeaderValue($block, 'CUSTOMER_PHONE');
        $customerPhone = $this->normalizePhoneOrNull($customerPhoneRaw, true);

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
        $allMessageEntries = [];
        $customerMessageEntries = [];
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

            $parsedLine = $this->parseWaMessageLine($line, $blockCsPhone);
            if ($parsedLine['text'] === '') {
                continue;
            }

            if ($firstTime === null && $parsedLine['time'] !== null) {
                $firstTime = $parsedLine['time'];
            }

            $allMessageEntries[] = $parsedLine;
            if (!$parsedLine['is_cs']) {
                $customerMessageEntries[] = $parsedLine;
            }
        }

        $candidateEntries = !empty($customerMessageEntries) ? $customerMessageEntries : $allMessageEntries;
        $scrubbedCustomerText = trim(implode("\n", array_filter(array_map(
            fn (array $entry) => $this->stripPricesAndUnitsFromText($this->stripPhoneNumbersFromText($entry['text'])),
            $candidateEntries
        ), fn (string $s) => $s !== '')));

        $matched = $this->extractLatestLeadCodeFromMessages($candidateEntries);
        $leadCode = $matched['lead_code'];
        $matchedTime = $matched['time'] ?? $firstTime;

        if (!$customerPhone && !$leadCode) {
            return null;
        }

        $topSnippetSource = $matched['text'] !== null
            ? $matched['text']
            : (!empty($candidateEntries)
                ? implode(' | ', array_map(fn (array $e) => $e['text'], array_slice($candidateEntries, -2)))
                : ($contactName ?: implode(' | ', array_slice($cleanLines, 0, 2))));

        $ignoreReason = $leadCode === null
            ? $this->diagnoseIgnoreReason(
                $customerMessageEntries,
                $allMessageEntries,
                $scrubbedCustomerText,
                $contactName
            )
            : null;

        return [
            'lead_code' => $leadCode,
            'has_lead_code' => $leadCode !== null,
            'customer_phone' => $customerPhone,
            'customer_phone_raw' => $customerPhoneRaw ?: $customerPhone,
            'customer_name' => $contactName !== '' ? mb_substr($contactName, 0, 120) : null,
            'cs_phone' => $blockCsPhone,
            'chat_date' => $blockChatDate,
            'first_message_time' => $matchedTime,
            'top_snippet' => mb_substr(trim($topSnippetSource), 0, 280),
            'extraction_source' => 'local',
            'ignore_reason' => $ignoreReason,
            '_scrubbed_top_two' => $scrubbedCustomerText,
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

    public function normalizePhoneOrNull(?string $raw, bool $assumeInternational = false): ?string
    {
        return Customer::normalizeOptionalPhone($raw, $assumeInternational, 30);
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

            if ($candidateRaw === null && preg_match('/(\+[1-9][0-9\s\-]{6,15}[0-9]|00[1-9][0-9\s\-]{6,15}[0-9]|08[0-9\s\-]{7,14})/', $line, $pm)) {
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

    /**
     * @return array{text: string, time: ?string, is_cs: bool}
     */
    protected function parseWaMessageLine(string $line, ?string $csPhone): array
    {
        $time = null;
        $isCs = false;
        $sender = '';

        if (preg_match('/^\[(?:\d{1,2}\/\d{1,2}\/\d{2,4},\s*)?(\d{1,2}[:.]\d{2})(?:[:.]\d{2})?(?:\s*(AM|PM))?\]\s*([^:]{1,40}):\s*/iu', $line, $m)) {
            $time = $this->normalizeTime24Hour($m[1], $m[2] ?? '');
            $sender = trim($m[3]);
        } elseif (preg_match('/^(?:\[)?\d{1,2}\/\d{1,2}\/\d{2,4},\s*(\d{1,2}[:.]\d{2})(?:[:.]\d{2})?(?:\s*(AM|PM))?(?:\])?\s*(?:-\s*)?([^:]{1,60}):\s*/iu', $line, $m)) {
            $time = $this->normalizeTime24Hour($m[1], $m[2] ?? '');
            $sender = trim($m[3]);
        } elseif (preg_match('/^\[(?:\d{1,2}\/\d{1,2}\/\d{2,4},\s*)?(\d{1,2}[:.]\d{2})(?:[:.]\d{2})?(?:\s*(AM|PM))?\]/iu', $line, $m)) {
            $time = $this->normalizeTime24Hour($m[1], $m[2] ?? '');
        }

        if ($sender !== '') {
            if (preg_match('/^(?:CS|Admin|Saya|Anda|You)$/iu', $sender)) {
                $isCs = true;
            } else {
                $senderPhone = $this->normalizePhoneOrNull($sender);
                if ($senderPhone !== null && $csPhone !== null && $senderPhone === $csPhone) {
                    $isCs = true;
                }
            }
        }

        return [
            'text' => $this->stripWaTimestampAndSender($line),
            'time' => $time,
            'is_cs' => $isCs,
        ];
    }

    public function normalizeTimeValue(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '' || $trimmed === '-') {
            return null;
        }
        if (preg_match('/(\d{1,2}[:.]\d{2})(?:[:.]\d{2})?(?:\s*(AM|PM))?/iu', $trimmed, $m)) {
            return $this->normalizeTime24Hour($m[1], $m[2] ?? '');
        }

        return null;
    }

    protected function normalizeTime24Hour(string $rawTime, string $meridiem = ''): ?string
    {
        $parts = explode(':', str_replace('.', ':', trim($rawTime)));
        if (count($parts) !== 2) {
            return null;
        }
        $hour = (int) $parts[0];
        $minute = (int) $parts[1];
        $ampm = strtoupper(trim($meridiem));
        if ($ampm === 'PM' && $hour < 12) {
            $hour += 12;
        } elseif ($ampm === 'AM' && $hour === 12) {
            $hour = 0;
        }
        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
            return null;
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }

    protected function stripWaTimestampAndSender(string $line): string
    {
        $stripped = preg_replace('/^\[\d{1,2}[:.]\d{2}(?:[:.]\d{2})?(?:\s*(?:AM|PM))?\]\s*(?:[^:]{1,40}):\s*/iu', '', $line) ?? $line;
        $stripped = preg_replace('/^(?:\[)?\d{1,2}\/\d{1,2}\/\d{2,4},\s*\d{1,2}[:.]\d{2}(?:[:.]\d{2})?(?:\s*(?:AM|PM))?(?:\])?\s*(?:-\s*)?(?:[^:]{1,60}):\s*/iu', '', $stripped) ?? $stripped;

        return trim($stripped);
    }

    /**
     * Strip Indonesian/international phone numbers & WhatsApp links while preserving 4-10 digit tracking IDs.
     */
    public function stripPhoneNumbersFromText(string $text): string
    {
        $cleaned = preg_replace('#https?://\S+|\bwa\.me/[0-9]+#iu', ' ', $text) ?? $text;
        // Explicit '+' or '00' international numbers (e.g. +60 12-345 6789, +65 8123 4567, +886 912 345 678, +1 415 555 1234)
        $cleaned = preg_replace('/(?<!\d)\+[1-9]\d{0,3}[\s.\-\/]*(?:\(?\d{1,5}\)?[\s.\-\/]*){1,5}\d{2,6}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/(?<!\d)00[1-9]\d{6,14}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        // Indonesian +62 / 0 local numbers
        $cleaned = preg_replace('/(?<!\d)(?:\+?62|0)[\s.\-\/]*(?:\(?\d{2,4}\)?[\s.\-\/]*){2,6}\d{2,5}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        // Spaced local/international phone patterns without prefix (>= 9 digits total so short grouped quantities stay intact)
        $cleaned = preg_replace_callback('/(?<!\d)\d{1,4}(?:[\s.\-]+\d{2,5}){2,4}(?!\d)/u', static function (array $m): string {
            $digits = preg_replace('/[^0-9]/', '', $m[0]) ?? '';

            return (strlen($digits) >= 9 && strlen($digits) <= 16) ? ' ' : $m[0];
        }, $cleaned) ?? $cleaned;
        // Keyword-prefixed Indonesian or international numbers (8-16 digits)
        $cleaned = preg_replace('/\b((?:nomor|no\.?\s*hp|no\.?\s*wa|no\.?\s*telp|no|hp|wa|whatsapp|telp|tlp|telepon|phone|mobile|hubungi|kontak|alternatif|call|contact)\b[\s:.\-]*)(?:\+?\d[\d\s.\-]{6,15}\d)(?!\d)/iu', '$1 ', $cleaned) ?? $cleaned;
        // Long unspaced phone sequences (>= 11 digits)
        $cleaned = preg_replace('/(?<!\d)(?:\d[\s.\-]?){10,18}\d(?!\d)/u', ' ', $cleaned) ?? $cleaned;

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * Strip prices, currency values, bank/resi/postal/NIK/address numbers, and units before numeric ID scans.
     */
    public function stripPricesAndUnitsFromText(string $text): string
    {
        $cleaned = preg_replace('/\b(?:Rp|IDR)\.?\s*[0-9.,]+|\b\d{1,3}(?:\.\d{3})+\b/iu', ' ', $text) ?? $text;
        $cleaned = preg_replace('/\b(?:harga|harganya|nominal|total|ongkir|dp|transfer|tf|bayar|diskon|cashback|senilai|sebesar|cod)\b[\s:.\-]*[0-9.,]+/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(?:kode\s*pos|postal|rt|rw|rekening|no\.?\s*rek(?:ening)?|norek|bank|bca|bri|bni|mandiri|bsi|cimb|danamon|permata|ovo|dana|gopay|shopeepay|qris|nik|ktp|npwp|no\.?\s*resi|resi|awb)\b(?:\s+(?:bca|bri|bni|mandiri|bsi|cimb|danamon|permata|jne|j&t|jnt|sicepat|anteraja|tiki|pos|ninja))?[\s:.\-]*[A-Z]{0,4}\d[A-Z0-9\-]{1,20}/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b\d{1,2}[\/\-.]\d{1,2}[\/\-.]\d{2,4}\b/u', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b[0-9.,]+\s*(?:rb|ribu|jt|juta|rupiah|gr|gram|kg|ml|liter|pcs|box|botol|sachet|kapsul|tablet|wib|wita|wit)\b/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(?:jam|pukul)\s*[0-9.:]{3,5}\b/iu', ' ', $cleaned) ?? $cleaned;

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * Scan Customer messages of the day from newest to oldest so if 2, 3+ IDs appear in 1 day, the 1 latest valid ID is returned.
     *
     * @param array<int, array{text: string, time: ?string, is_cs: bool}> $entries
     * @return array{lead_code: ?string, time: ?string, text: ?string}
     */
    protected function extractLatestLeadCodeFromMessages(array $entries): array
    {
        foreach (array_reverse($entries) as $entry) {
            $trimmedRaw = trim((string) ($entry['text'] ?? ''));
            if ($trimmedRaw === '') {
                continue;
            }

            $withoutPhones = $this->stripPhoneNumbersFromText($trimmedRaw);
            if ($withoutPhones === '') {
                continue;
            }

            $withoutSensitive = $this->stripPricesAndUnitsFromText($withoutPhones);
            if ($withoutSensitive === '') {
                continue;
            }

            $explicitPatterns = [
                '/^[#\[\(\s]*([0-9]{4,10})[\]\)\s]*$/u',
                '/(?:^|\s)(?:#|ID\s*:?\s*|KODE\s*:?\s*|REF\s*:?\s*|\([OFR]\)\s*)([A-Z0-9\-]{4,14})(?=\s|$|[\]\),.!?:])/iu',
                '/[\[\(]([0-9]{4,10})[\]\)]/u',
            ];
            foreach ($explicitPatterns as $pattern) {
                if (preg_match_all($pattern, $withoutSensitive, $matches) && !empty($matches[1])) {
                    foreach (array_reverse($matches[1]) as $candidate) {
                        $code = strtoupper($candidate);
                        if ($this->isValidLeadCodeCandidate($code)) {
                            return [
                                'lead_code' => $code,
                                'time' => $entry['time'] ?? null,
                                'text' => $trimmedRaw,
                            ];
                        }
                    }
                }
            }

            foreach (['/^([0-9]{4,10})(?=\s|[-|_,.:;]|$)/u', '/\b([1-9][0-9]{3,9})\b/'] as $fallbackPattern) {
                if (preg_match_all($fallbackPattern, $withoutSensitive, $matches) && !empty($matches[1])) {
                    foreach (array_reverse($matches[1]) as $candidate) {
                        if ($this->isValidLeadCodeCandidate($candidate)) {
                            return [
                                'lead_code' => $candidate,
                                'time' => $entry['time'] ?? null,
                                'text' => $trimmedRaw,
                            ];
                        }
                    }
                }
            }
        }

        return ['lead_code' => null, 'time' => null, 'text' => null];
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
     * Deduplicate extracted items within a single export by chat_date + customer_phone + cs_phone, keeping the LATEST ID.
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

            $phone = $this->normalizePhoneOrNull($item['customer_phone'] ?? null, true);
            $item['customer_phone'] = $phone;
            $item['cs_phone'] = $this->normalizePhoneOrNull($item['cs_phone'] ?? null, true) ?? $defaultCsPhone;

            if ($phone === null) {
                $anonymous[] = $item;
                continue;
            }

            $phoneScope = $item['cs_phone'] ?: '-';
            $dedupKey = !empty($item['chat_date']) ? "{$item['chat_date']}|{$phone}|{$phoneScope}" : "{$phone}|{$phoneScope}";
            if (!isset($byKey[$dedupKey])) {
                $byKey[$dedupKey] = $item;
                continue;
            }

            $prevTime = trim((string) ($byKey[$dedupKey]['first_message_time'] ?? ''));
            $nextTime = trim((string) ($item['first_message_time'] ?? ''));
            if ($prevTime === '' || $nextTime === '' || $nextTime >= $prevTime) {
                $byKey[$dedupKey] = $item;
            }
        }

        return array_values(array_merge(array_values($byKey), $anonymous));
    }

    /**
     * Diagnose a human-readable Indonesian reason when a chat block has no valid 4-10 digit lead ID.
     *
     * @param array<int, array{text: string, time: ?string, is_cs: bool}> $customerEntries
     * @param array<int, array{text: string, time: ?string, is_cs: bool}> $allEntries
     */
    protected function diagnoseIgnoreReason(
        array $customerEntries,
        array $allEntries,
        string $scrubbedCustomerText,
        string $contactName
    ): string {
        if (empty($customerEntries)) {
            if (!empty($allEntries)) {
                return 'Hanya ada balasan CS atau lampiran media tanpa pesan teks ID dari Customer.';
            }

            return 'Chat tidak memiliki pesan teks (kemungkinan hanya foto/video/stiker tanpa caption).';
        }

        $rawText = implode(' ', array_map(static fn (array $e): string => (string) ($e['text'] ?? ''), $customerEntries));

        if ($scrubbedCustomerText === '' && $rawText !== '') {
            if (preg_match('/\b(?:rekening|no\.?\s*rek|norek|bank|bca|bri|bni|mandiri|bsi|cimb|danamon|permata|ovo|dana|gopay|qris)\b/iu', $rawText)) {
                return 'Angka pada chat hanya berupa nomor rekening/bank/e-wallet (bukan kode ID iklan).';
            }
            if (preg_match('/\b(?:resi|awb|kode\s*pos|postal|nik|ktp|npwp)\b/iu', $rawText)) {
                return 'Angka pada chat hanya berupa nomor resi, kode pos, atau identitas (bukan kode ID).';
            }
            if (preg_match('/(?:\+?62|0)8|\+[1-9]/', $rawText)) {
                return 'Angka pada chat hanya berupa nomor HP (disaring agar tidak tertukar kode ID).';
            }

            return 'Chat hanya berisi harga/nominal, jumlah unit, jam, atau tanggal tanpa kode ID 4-10 digit.';
        }

        if ($contactName !== '' && preg_match('/\b\d{4,10}\b/', $contactName) && !preg_match('/\b\d{4,10}\b/', $scrubbedCustomerText)) {
            return 'Angka 4-10 digit hanya ada pada nama kontak WA, tidak tertulis di pesan Customer.';
        }

        if (preg_match('/\b(?:rekening|no\.?\s*rek|norek|bank|bca|bri|bni|mandiri|bsi|cimb|danamon|permata|ovo|dana|gopay|qris)\b/iu', $rawText) && preg_match('/\d{4,}/', $rawText)) {
            return 'Angka yang terdeteksi berdekatan dengan kata rekening/bank/resi sehingga diabaikan.';
        }

        if (preg_match('/\b(?:resi|awb|kode\s*pos|postal|nik|ktp|npwp)\b/iu', $rawText) && preg_match('/\d{4,}/', $rawText)) {
            return 'Angka yang terdeteksi merupakan nomor resi/kode pos/identitas, bukan ID iklan.';
        }

        if (preg_match('/\b(?:\d{1,3}|\d{11,})\b/', $scrubbedCustomerText) && !preg_match('/\b\d{4,10}\b/', $scrubbedCustomerText)) {
            return 'Angka di pesan Customer kurang dari 4 digit atau lebih dari 10 digit (di luar standar ID).';
        }

        if (preg_match('/\b(?:Rp|IDR)\b|\b(?:harga|nominal|ongkir|transfer|bayar|dp|total)\b/iu', $rawText)) {
            return 'Angka di pesan Customer terdeteksi sebagai nominal harga/ongkir/pembayaran, bukan ID iklan.';
        }

        return 'Tidak ditemukan kode ID iklan/lead 4-10 digit pada pesan Customer.';
    }

    /**
     * Inspect an unreadable chat block (missing both customer phone & ID) so non-header media-only blocks get a reason.
     *
     * @return array<string, mixed>|null
     */
    protected function diagnoseUnreadableBlock(string $block, ?string $defaultCsPhone): ?array
    {
        if (preg_match('/^===\s*CHAT\b/im', $block) !== 1 && preg_match('/^(?:CUSTOMER_PHONE|MESSAGES)\s*:/im', $block) !== 1) {
            return null;
        }

        $blockCsPhone = $this->normalizePhoneOrNull($this->extractHeaderValue($block, 'CS_PHONE'), true) ?? $defaultCsPhone;
        $rawChatDate = $this->extractHeaderValue($block, 'CHAT_DATE');
        $blockChatDate = ($rawChatDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawChatDate)) ? $rawChatDate : null;
        $contactName = (string) ($this->extractHeaderValue($block, 'CONTACT_NAME') ?? '');

        return [
            'lead_code' => null,
            'has_lead_code' => false,
            'customer_phone' => null,
            'customer_phone_raw' => null,
            'customer_name' => $contactName !== '' && $contactName !== '-' ? mb_substr($contactName, 0, 120) : null,
            'cs_phone' => $blockCsPhone,
            'chat_date' => $blockChatDate,
            'first_message_time' => null,
            'top_snippet' => $contactName !== '' && $contactName !== '-' ? $contactName : 'Chat tanpa nomor HP / hanya media',
            'extraction_source' => 'local',
            'ignore_reason' => 'Nomor HP Customer tidak terdeteksi dan pesan tidak memuat ID 4-10 digit.',
        ];
    }

    /**
     * Deduplicate ignored chats while excluding any chat already matched with a valid ID in the same period/slot.
     *
     * @param array<int, array<string, mixed>> $ignoredItems
     * @param array<int, array<string, mixed>> $validItems
     * @return array<int, array<string, mixed>>
     */
    public function deduplicateIgnoredItems(array $ignoredItems, array $validItems, ?string $defaultCsPhone): array
    {
        $validKeys = [];
        foreach ($validItems as $v) {
            $phone = $this->normalizePhoneOrNull($v['customer_phone'] ?? null, true);
            $cs = $this->normalizePhoneOrNull($v['cs_phone'] ?? null, true) ?? $defaultCsPhone;
            $date = !empty($v['chat_date']) ? trim((string) $v['chat_date']) : '';
            if ($phone !== null) {
                $validKeys["{$date}|{$phone}|" . ($cs ?? '')] = true;
                if ($date !== '') {
                    $validKeys["|{$phone}|" . ($cs ?? '')] = true;
                }
            }
        }

        $deduped = [];
        foreach ($ignoredItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $phone = $this->normalizePhoneOrNull($item['customer_phone'] ?? null, true);
            $cs = $this->normalizePhoneOrNull($item['cs_phone'] ?? null, true) ?? $defaultCsPhone;
            $date = !empty($item['chat_date']) ? trim((string) $item['chat_date']) : '';

            if ($phone !== null && (isset($validKeys["{$date}|{$phone}|" . ($cs ?? '')]) || isset($validKeys["|{$phone}|" . ($cs ?? '')]))) {
                continue;
            }

            $item['lead_code'] = null;
            $item['has_lead_code'] = false;
            $item['customer_phone'] = $phone;
            $item['cs_phone'] = $cs;
            $item['ignore_reason'] = trim((string) ($item['ignore_reason'] ?? '')) ?: 'Tidak ditemukan kode ID 4-10 digit yang valid pada pesan Customer.';

            $dedupKey = $phone !== null
                ? "{$date}|phone|{$phone}|" . ($cs ?? '')
                : "{$date}|snippet|" . mb_strtolower(trim((string) ($item['top_snippet'] ?? $item['customer_name'] ?? ''))) . '|' . ($cs ?? '');

            $deduped[$dedupKey] = $item;
        }

        return array_values($deduped);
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

