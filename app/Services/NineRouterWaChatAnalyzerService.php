<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\Customer;
use App\Services\Concerns\InteractsWithNineRouter;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Analyzes text-only exported WhatsApp Business chats using 9Router AI (with deterministic fallback)
 * to collect top-of-chat Lead IDs (e.g., 8900, 8901), customer phone numbers, and the CS WA phone.
 */
class NineRouterWaChatAnalyzerService
{
    use InteractsWithNineRouter;

    private const MAX_CHATS_PER_AI_BATCH = 25;
    private const MAX_CHAT_MESSAGES_FOR_ID = 2;
    private const MIN_LEAD_CODE_DIGITS = 4;
    private const MAX_LEAD_CODE_DIGITS = 10;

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

            // Drop standalone WA media/system omission lines
            if (preg_match('/^(?:<|\x{200e})?\s*(?:media\s+omitted|media\s+tidak\s+disertakan|pesan\s+media\s+tidak\s+disertakan|image\s+omitted|video\s+omitted|sticker\s+omitted|audio\s+omitted|document\s+omitted|gif\s+omitted|contact\s+card\s+omitted|gambar\s+tidak\s+disertakan|video\s+tidak\s+disertakan|stiker\s+tidak\s+disertakan|audio\s+tidak\s+disertakan|dokumen\s+tidak\s+disertakan)\s*>?$/iu', $trimmed)) {
                continue;
            }

            // Drop timestamped WA message lines whose entire body is a media placeholder
            if (preg_match('/:\s*(?:<|\x{200e})?(?:media\s+omitted|media\s+tidak\s+disertakan|image\s+omitted|video\s+omitted|sticker\s+omitted|audio\s+omitted|document\s+omitted|gif\s+omitted)>?\s*$/iu', $trimmed)) {
                continue;
            }

            // Drop WhatsApp encryption notice line
            if (preg_match('/Messages and calls are end-to-end encrypted|Pesan dan panggilan terenkripsi secara end-to-end/iu', $trimmed)) {
                continue;
            }

            $kept[] = rtrim($line);
        }

        // Collapse 3+ consecutive blank lines cleanly
        $collapsed = preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept)) ?? implode("\n", $kept);

        return trim($collapsed);
    }

    /**
     * Analyze text-only chat log and collect [lead_code, customer_phone, cs_phone] per chat.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function analyzeChatText(string $rawText, array $options = []): array
    {
        $config = AiSetting::resolvedConfig();
        $mode = ($options['mode'] ?? 'ai') === 'local' ? 'local' : 'ai';
        $model = trim((string) ($options['model'] ?? '')) ?: $config['default_model'];
        $baseUrl = $this->normalizeBaseUrl($options['base_url'] ?? $config['base_url']);
        $apiKey = !empty($options['api_key']) ? (string) $options['api_key'] : (string) ($config['api_key'] ?? '');

        $textOnly = $this->sanitizeTextOnlyContent($rawText);
        $headerCsPhone = $this->extractHeaderValue($textOnly, 'CS_PHONE');
        $effectiveCsPhone = $this->normalizePhoneOrNull($options['cs_phone'] ?? $headerCsPhone);

        $prepared = $this->parseDeterministicChats($textOnly, $effectiveCsPhone);
        $deterministicItems = $prepared['items'];
        $chatChunks = $prepared['chunks'];
        $totalChatsInTxt = $prepared['total_blocks'];

        if ($textOnly === '') {
            return [
                'ok' => true,
                'source' => $mode === 'local' ? 'local_parser' : '9router_ai',
                'used_fallback' => false,
                'model_used' => $mode === 'local' ? 'Parser Lokal (Tanpa AI)' : $model,
                'base_url' => $baseUrl,
                'ai_error' => null,
                'cs_phone' => $effectiveCsPhone,
                'clean_txt' => '',
                'total_chats_in_txt' => 0,
                'items' => [],
            ];
        }

        if ($mode === 'local') {
            return [
                'ok' => true,
                'source' => 'local_parser',
                'used_fallback' => false,
                'model_used' => 'Parser Lokal (Tanpa AI)',
                'base_url' => $baseUrl,
                'ai_error' => null,
                'cs_phone' => $effectiveCsPhone,
                'clean_txt' => $textOnly,
                'total_chats_in_txt' => max($totalChatsInTxt, count($deterministicItems)),
                'items' => $this->stripInternalFields($deterministicItems),
            ];
        }

        $batches = $this->buildAiBatches($chatChunks, $textOnly);
        $aiCollected = [];
        $modelUsed = $model;
        $aiFailures = [];

        foreach ($batches as $batch) {
            $batchResult = $this->callNineRouterForBatch(
                $batch['text'],
                $batch['baseline'],
                $effectiveCsPhone,
                $baseUrl,
                $apiKey,
                $model,
                (int) ($config['timeout'] ?? 45)
            );

            if ($batchResult['ok']) {
                $modelUsed = $batchResult['model_used'];
                $effectiveCsPhone ??= $batchResult['cs_phone'];
                foreach ($batchResult['items'] as $row) {
                    $aiCollected[] = $row;
                }
            } else {
                $aiFailures[] = $batchResult['ai_error'];
                foreach ($batch['baseline'] as $fallbackRow) {
                    if (!empty($fallbackRow['lead_code'])) {
                        $fallbackRow['extraction_source'] = 'local';
                        $aiCollected[] = $fallbackRow;
                    }
                }
            }
        }

        $allFailed = count($aiFailures) === count($batches);
        $finalItems = $this->deduplicateItems(
            $allFailed ? $deterministicItems : $aiCollected,
            $effectiveCsPhone
        );

        return [
            'ok' => !$allFailed,
            'source' => $allFailed ? 'local_fallback' : '9router_ai',
            'used_fallback' => !empty($aiFailures),
            'model_used' => $modelUsed,
            'base_url' => $baseUrl,
            'ai_error' => !empty($aiFailures) ? implode(' | ', array_unique($aiFailures)) : null,
            'cs_phone' => $effectiveCsPhone,
            'clean_txt' => $textOnly,
            'total_chats_in_txt' => max($totalChatsInTxt, count($finalItems)),
            'items' => $this->stripInternalFields($finalItems),
        ];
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

            // Only include blocks that have at least one non-phone message candidate in first/second chat for AI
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
    protected function splitBlocks(string $textOnly): array
    {
        // Format 1: Omsetin structured WA Bridge export ("=== CHAT #1 ===")
        if (preg_match('/^===\s*CHAT\s*#?\d+\s*===/im', $textOnly)) {
            $parts = preg_split('/(?=(?:^|\R)===\s*CHAT\s*#?\d+\s*===)/im', $textOnly) ?: [];
            $filtered = array_values(array_filter(array_map('trim', $parts), fn (string $p) => preg_match('/^===\s*CHAT\b/i', $p) === 1));
            if (!empty($filtered)) {
                return $filtered;
            }
        }

        // Format 2: Generic separator headers ("=== ... ===" or "--- ... ---")
        $parts = preg_split('/\R\s*(?:={3,}|-{3,})\s*\R/u', $textOnly) ?: [];
        $parts = array_values(array_filter(array_map('trim', $parts), function (string $p): bool {
            if ($p === '') {
                return false;
            }
            // Skip pure metadata file header block (# OMSETIN...)
            $nonCommentLines = array_filter(preg_split('/\R/u', $p) ?: [], fn ($l) => trim($l) !== '' && !str_starts_with(trim($l), '#'));

            return !empty($nonCommentLines);
        }));

        if (count($parts) > 1) {
            return $parts;
        }

        // Format 3: Repeated labeled customer/chat blocks ("CUSTOMER_PHONE:" or "Nomor HP:" or "Chat:")
        $labeled = preg_split('/(?=(?:^|\R)\s*(?:CUSTOMER_PHONE|WhatsApp Chat with|CHAT\s+WITH)\s*:?)/iu', $textOnly) ?: [];
        $labeled = array_values(array_filter(array_map('trim', $labeled), fn ($p) => trim($p) !== ''));
        if (count($labeled) > 1) {
            return $labeled;
        }

        // Format 4: Multiple standalone chat snippets pasted with blank lines, where >=2 chunks each have their own phone number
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

    protected function compactBlockForAi(string $block): string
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
            // Exclude CONTACT_NAME from AI context so IDs are strictly taken from 1st/2nd chat messages only
            if (!$inMessages && preg_match('/^(?:===|CUSTOMER_PHONE:|CS_PHONE:|CHAT_DATE:)/i', $t)) {
                $headerLines[] = $t;
                continue;
            }
            if (!$inMessages && preg_match('/^CONTACT_NAME:/i', $t)) {
                continue;
            }
            $messageLines[] = mb_substr($t, 0, 220);
        }

        // Send ONLY first chat (#1) and second chat (#2)
        $firstTwoMessages = array_slice($messageLines, 0, self::MAX_CHAT_MESSAGES_FOR_ID);

        return implode("\n", array_merge($headerLines, $firstTwoMessages));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function extractSingleBlockDeterministic(string $block, ?string $csPhone, string $originalFilename, bool $isFirstBlock): ?array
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

        // 1. Customer phone resolution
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

        // 2. First message timestamp & message text lines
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

            // Strip sender/timestamp prefix so lead code scan looks cleanly at text payload
            $payloadText = $this->stripWaTimestampAndSender($line);
            if ($payloadText !== '') {
                $messageOnlyLines[] = $payloadText;
            }
        }

        // 3. Strictly scan ONLY first chat (#1) and second chat (#2), ignoring phone numbers and chats without IDs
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

    protected function extractHeaderValue(string $text, string $key): ?string
    {
        if (preg_match('/^(?:#\s*)?' . preg_quote($key, '/') . '\s*:\s*(.+)$/im', $text, $m)) {
            $val = trim($m[1]);

            return $val === '' || $val === '-' ? null : $val;
        }

        return null;
    }

    protected function normalizePhoneOrNull(?string $raw): ?string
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
            // WhatsApp export sender patterns: "01/12/26, 09.12 - +62 813-1111-2222: ..." or "[01/12/26, 09.12] +62 813-1111-2222: ..."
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

            // General phone pattern anywhere in early header lines
            if ($candidateRaw === null && preg_match('/(\+?62[\s\-]?8[0-9\s\-]{7,14}|08[0-9\s\-]{8,14})/', $line, $pm)) {
                $norm = $this->normalizePhoneOrNull($pm[1]);
                if ($norm && $norm !== $csPhone) {
                    $candidateRaw = trim($pm[1]);

                    return ['raw' => $candidateRaw, 'normalized' => $norm, 'name' => $candidateName];
                }
            }
        }

        // Fallback to uploaded filename e.g. "WhatsApp Chat with +62 813-1111-2222.txt"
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
        // Strip "[09:12] Customer: " or "[09:12] CS: "
        $stripped = preg_replace('/^\[\d{1,2}[:.]\d{2}(?:[:.]\d{2})?\]\s*(?:[^:]{1,40}):\s*/u', '', $line) ?? $line;
        // Strip Android/iOS WA export timestamp & sender: "01/12/26, 09.12 - +62 813...: "
        $stripped = preg_replace('/^(?:\[)?\d{1,2}\/\d{1,2}\/\d{2,4},\s*\d{1,2}[:.]\d{2}(?:[:.]\d{2})?(?:\])?\s*(?:-\s*)?(?:[^:]{1,60}):\s*/u', '', $stripped) ?? $stripped;

        return trim($stripped);
    }

    /**
     * Strip Indonesian/international phone numbers & WhatsApp links so phone digits are never mistaken for IDs.
     * Preserves contiguous 4-10 digit tracking IDs (including e.g. 9900110 or 89001234).
     */
    public function stripPhoneNumbersFromText(string $text): string
    {
        $cleaned = preg_replace('#https?://\S+|\bwa\.me/[0-9]+#iu', ' ', $text) ?? $text;
        // Strip +62 / 62 / 0xx phone numbers including dashes/spaces/dots/parens (e.g. +62 851-1131-8618, 0812-3456-7890)
        $cleaned = preg_replace('/(?<!\d)(?:\+?62|0)[\s.\-\/]*(?:\(?\d{2,4}\)?[\s.\-\/]*){2,6}\d{2,5}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        // Strip leading-zero-dropped Indonesian mobile numbers written with separators (e.g. 812-3456-7890, 851 1131 8618)
        $cleaned = preg_replace('/(?<!\d)8[1235789][0-9](?:[\s.\-\/]+\d{2,5}){2,4}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        // Strip leading-zero-dropped Indonesian phones explicitly preceded by phone keywords (e.g. "Hubungi 8123456789")
        $cleaned = preg_replace('/\b((?:nomor|no\.?\s*hp|no\.?\s*wa|no|hp|wa|whatsapp|telp|tlp|telepon|hubungi|kontak|alternatif|call)\b[\s:.\-]*)8[1235789][0-9]\d{6,11}(?!\d)/iu', '$1 ', $cleaned) ?? $cleaned;
        // Strip 3+ dash/space-separated digit segments totaling 8+ digits (e.g. 555-123-4567, 813-8900-1234)
        $cleaned = preg_replace('/(?<!\d)\d{2,4}(?:[\s\-]+\d{2,5}){2,4}(?!\d)/u', ' ', $cleaned) ?? $cleaned;
        // Strip any remaining 11+ digit sequences (longer than max 10-digit ID, e.g. 81311112222)
        $cleaned = preg_replace('/(?<!\d)(?:\d[\s.\-]?){10,18}\d(?!\d)/u', ' ', $cleaned) ?? $cleaned;

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * Strip prices, currency values, and measurement/time tokens before fallback numeric ID scans.
     */
    protected function stripPricesAndUnitsFromText(string $text): string
    {
        $cleaned = preg_replace('/\b(?:Rp|IDR)\.?\s*[0-9.,]+|\b\d{1,3}(?:\.\d{3})+\b/iu', ' ', $text) ?? $text;
        $cleaned = preg_replace('/\b(?:harga|harganya|nominal|total|ongkir|dp|transfer|tf|bayar|diskon|cashback|senilai|sebesar)\b[\s:.\-]*[0-9.,]+/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b[0-9.,]+\s*(?:rb|ribu|jt|juta|rupiah|gr|gram|kg|ml|liter|pcs|box|botol|sachet|kapsul|tablet|wib|wita|wit)\b/iu', ' ', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(?:jam|pukul)\s*[0-9.:]{3,5}\b/iu', ' ', $cleaned) ?? $cleaned;

        return trim(preg_replace('/\s+/', ' ', $cleaned) ?? $cleaned);
    }

    /**
     * Search ONLY first chat & second chat lines (never 3rd+ chat, contact names, or phone numbers)
     * for 4-10 digit IDs like "8900", "9900110", "#9900110", "[9900110]", "ID: 9900110".
     *
     * @param array<int, string> $firstTwoMessages
     */
    protected function extractLeadCodeFromFirstTwoChats(array $firstTwoMessages): ?string
    {
        foreach (array_slice($firstTwoMessages, 0, self::MAX_CHAT_MESSAGES_FOR_ID) as $rawLine) {
            $trimmedRaw = trim((string) $rawLine);
            if ($trimmedRaw === '') {
                continue;
            }

            // Skip address/postal/price lines
            if (preg_match('/\b(?:kode\s*pos|postal|rt\s*\d|rw\s*\d|ongkir|total\s*:?\s*rp)\b/iu', $trimmedRaw)) {
                continue;
            }

            // Scrub all phone numbers FIRST so phone fragments are ignored completely
            $line = $this->stripPhoneNumbersFromText($trimmedRaw);
            if ($line === '') {
                continue;
            }

            // Pattern 1: Entire message is an ID like "8900", "9900110", "#9900110", or "[9900110]"
            if (preg_match('/^[#\[\(\s]*([0-9]{4,10})[\]\)\s]*$/u', $line, $m)) {
                if ($this->isValidLeadCodeCandidate($m[1])) {
                    return $m[1];
                }
            }

            // Pattern 2: Explicit label e.g. "ID: 9900110", "ID 8901", "Kode: 9900110", "(O) 8900", "#9900110"
            if (preg_match('/(?:^|\s)(?:#|ID\s*:?\s*|KODE\s*:?\s*|REF\s*:?\s*|\([OFR]\)\s*)([A-Z0-9\-]{4,14})(?=\s|$|[\]\),.!?:])/iu', $line, $m)) {
                $code = strtoupper($m[1]);
                if ($this->isValidLeadCodeCandidate($code)) {
                    return $code;
                }
            }

            // Pattern 3: Bracketed numeric code e.g. "[9900110]" or "(8901)"
            if (preg_match('/[\[\(]([0-9]{4,10})[\]\)]/u', $line, $m)) {
                if ($this->isValidLeadCodeCandidate($m[1])) {
                    return $m[1];
                }
            }

            $withoutPrices = $this->stripPricesAndUnitsFromText($line);
            if ($withoutPrices === '') {
                continue;
            }

            // Pattern 4: Leading 4-10 digit number token at start of chat message e.g. "9900110 Halo kak" or "8900 - Budi"
            if (preg_match('/^([0-9]{4,10})(?=\s|[-|_,.:;]|$)/u', $withoutPrices, $m)) {
                if ($this->isValidLeadCodeCandidate($m[1])) {
                    return $m[1];
                }
            }

            // Pattern 5: Standalone 4-10 digit code inside greeting line (excluding prices, units & years)
            if (preg_match('/\b([1-9][0-9]{3,9})\b/', $withoutPrices, $m)) {
                if ($this->isValidLeadCodeCandidate($m[1])) {
                    return $m[1];
                }
            }
        }

        return null;
    }

    protected function isValidLeadCodeCandidate(string $code): bool
    {
        $clean = trim($code);
        if ($clean === '' || strlen($clean) < self::MIN_LEAD_CODE_DIGITS || strlen($clean) > 14) {
            return false;
        }
        // Reject years 2020..2039
        if (preg_match('/^20[23][0-9]$/', $clean)) {
            return false;
        }
        // Reject Indonesian phone prefixes (+628 / 628 / 08)
        if (preg_match('/^(?:\+?62|0)8/i', $clean)) {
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
     * Group chat chunks into manageable LLM prompt batches.
     *
     * @param array<int, array<string, mixed>> $chatChunks
     * @return array<int, array{text: string, baseline: array<int, array<string, mixed>>}>
     */
    protected function buildAiBatches(array $chatChunks, string $fallbackFullText): array
    {
        if (empty($chatChunks)) {
            return [[
                'text' => mb_substr($fallbackFullText, 0, 20000),
                'baseline' => [],
            ]];
        }

        $batches = [];
        $currentTexts = [];
        $currentBaseline = [];
        $currentChars = 0;

        foreach ($chatChunks as $chunk) {
            $len = mb_strlen($chunk['compact_text']);
            if (!empty($currentTexts) && (count($currentTexts) >= self::MAX_CHATS_PER_AI_BATCH || ($currentChars + $len) > 14000)) {
                $batches[] = [
                    'text' => implode("\n\n", $currentTexts),
                    'baseline' => $currentBaseline,
                ];
                $currentTexts = [];
                $currentBaseline = [];
                $currentChars = 0;
            }
            $currentTexts[] = $chunk['compact_text'];
            $currentBaseline[] = $chunk['baseline'];
            $currentChars += $len;
        }

        if (!empty($currentTexts)) {
            $batches[] = [
                'text' => implode("\n\n", $currentTexts),
                'baseline' => $currentBaseline,
            ];
        }

        return $batches;
    }

    /**
     * @param array<int, array<string, mixed>> $baseline
     * @return array<string, mixed>
     */
    protected function callNineRouterForBatch(
        string $batchText,
        array $baseline,
        ?string $csPhone,
        string $baseUrl,
        string $apiKey,
        string $model,
        int $timeout
    ): array {
        try {
            $request = Http::timeout(max(10, $timeout))->acceptJson()->asJson();
            if ($apiKey !== '') {
                $request = $request->withToken($apiKey);
            }

            $response = $request->post("{$baseUrl}/chat/completions", [
                'model' => $model,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => $this->buildSystemPrompt($csPhone),
                    ],
                    [
                        'role' => 'user',
                        'content' => "Ekstrak daftar ID chat (4-10 digit di bagian atas tiap chat, contoh 8900 / 9900110), nomor HP ID/customer, dan nomor HP CS dari log chat teks WA berikut:\n\n" . $batchText,
                    ],
                ],
            ]);

            if (!$response->successful()) {
                $errorBody = trim(mb_substr($response->body(), 0, 240));

                return [
                    'ok' => false,
                    'model_used' => $model,
                    'ai_error' => "9Router HTTP {$response->status()}" . ($errorBody !== '' ? ": {$errorBody}" : ''),
                    'cs_phone' => $csPhone,
                    'items' => [],
                ];
            }

            $payload = $response->json();
            $content = $this->extractAssistantText($payload);
            $decoded = $this->decodeJsonFromLlm($content);

            if ($decoded === null) {
                return [
                    'ok' => false,
                    'model_used' => $model,
                    'ai_error' => 'Respons AI dari 9Router bukan JSON valid.',
                    'cs_phone' => $csPhone,
                    'items' => [],
                ];
            }

            $detectedCsPhone = $this->normalizePhoneOrNull($decoded['cs_phone'] ?? null) ?? $csPhone;
            $rawItems = $decoded['items'] ?? $decoded['chats'] ?? (array_is_list($decoded) ? $decoded : []);
            $baselineByPhone = [];
            foreach ($baseline as $bRow) {
                if (!empty($bRow['customer_phone'])) {
                    $baselineByPhone[(string) $bRow['customer_phone']] = $bRow;
                }
            }

            $normalized = [];

            foreach ($rawItems as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $candidatePhone = $this->normalizePhoneOrNull($item['customer_phone'] ?? $item['phone'] ?? null);
                $rowBaseline = ($candidatePhone !== null && isset($baselineByPhone[$candidatePhone]))
                    ? $baselineByPhone[$candidatePhone]
                    : ($baseline[$idx] ?? []);
                $customerPhone = $candidatePhone ?? ($rowBaseline['customer_phone'] ?? null);

                // Ensure AI never puts CS phone into customer_phone
                if ($detectedCsPhone && $customerPhone === $detectedCsPhone && !empty($rowBaseline['customer_phone']) && $rowBaseline['customer_phone'] !== $detectedCsPhone) {
                    $customerPhone = $rowBaseline['customer_phone'];
                }

                $rawCode = isset($item['lead_code']) ? trim((string) $item['lead_code']) : null;
                if ($rawCode === '' || strtolower((string) $rawCode) === 'null' || $rawCode === '-') {
                    $rawCode = null;
                }

                $candidateCode = ($rawCode && $this->isValidLeadCodeCandidate($rawCode))
                    ? strtoupper($rawCode)
                    : null;

                // Strictly verify AI-detected ID appears in phone/price-scrubbed 1st or 2nd chat only (Rules 2 & 3)
                if ($candidateCode !== null && isset($rowBaseline['_scrubbed_top_two'])) {
                    $scrubbedTopTwo = $this->stripPricesAndUnitsFromText((string) $rowBaseline['_scrubbed_top_two']);
                    if (
                        $scrubbedTopTwo === ''
                        || preg_match('/(?<![A-Z0-9])' . preg_quote($candidateCode, '/') . '(?![A-Z0-9])/i', $scrubbedTopTwo) !== 1
                    ) {
                        $candidateCode = null;
                    }
                }

                $leadCode = $candidateCode ?? ($rowBaseline['lead_code'] ?? null);

                // Rules 1, 2, 3: Ignore any chat without a valid tracking ID in chat #1 or #2
                if ($leadCode === null || !$this->isValidLeadCodeCandidate($leadCode)) {
                    continue;
                }

                $itemCsPhone = $this->normalizePhoneOrNull($item['cs_phone'] ?? null) ?? $detectedCsPhone;

                $normalized[] = [
                    'lead_code' => $leadCode,
                    'has_lead_code' => true,
                    'customer_phone' => $customerPhone,
                    'customer_phone_raw' => $rowBaseline['customer_phone_raw'] ?? ($item['customer_phone'] ?? $customerPhone),
                    'customer_name' => $this->nullableShortString($item['customer_name'] ?? ($rowBaseline['customer_name'] ?? null), 120),
                    'cs_phone' => $itemCsPhone,
                    'chat_date' => $rowBaseline['chat_date'] ?? null,
                    'first_message_time' => $this->nullableShortString($item['first_message_time'] ?? ($rowBaseline['first_message_time'] ?? null), 20),
                    'top_snippet' => $this->nullableShortString($item['top_snippet'] ?? ($rowBaseline['top_snippet'] ?? null), 280),
                    'extraction_source' => 'ai',
                ];
            }

            if (empty($normalized) && !empty($baseline)) {
                $normalized = array_values(array_filter(
                    $baseline,
                    fn (array $row): bool => !empty($row['lead_code'])
                ));
            }

            return [
                'ok' => true,
                'model_used' => (string) ($payload['model'] ?? $model),
                'ai_error' => null,
                'cs_phone' => $detectedCsPhone,
                'items' => $normalized,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'model_used' => $model,
                'ai_error' => 'Koneksi ke 9Router gagal: ' . $e->getMessage(),
                'cs_phone' => $csPhone,
                'items' => [],
            ];
        }
    }

    protected function buildSystemPrompt(?string $csPhone): string
    {
        $csHint = $csPhone ? "Nomor HP CS terhubung adalah {$csPhone}." : 'Deteksi CS_PHONE dari header # CS_PHONE atau CS_PHONE pada teks.';

        return <<<PROMPT
Kamu adalah AI Chat Analyzer untuk sistem Omsetin (omsetin.my.id). Tugasmu menganalisis file .txt hasil export chat teks WhatsApp Business CS harian dan mengembalikan JSON VALID SAJA tanpa penjelasan tambahan.

{$csHint}

ATURAN EKSTRAKSI KETAT:
1. Setiap blok chat mewakili percakapan dengan 1 nomor customer (=== CHAT #N ===). Fokus HANYA pada isi MESSAGES (pesan chat #1 dan chat #2 saja).
2. Ambil kode ID iklan/lead berukuran 4-10 digit seperti "8900", "8901", "9900110", "#9900110", "[9900110]", "ID: 9900110" ke field "lead_code" HANYA JIKA ID tersebut muncul di CHAT PERTAMA (pesan #1) atau CHAT KEDUA (pesan #2).
3. ABAIKAN & JANGAN MASUKKAN ke array "items" jika sebuah chat:
   - TIDAK memiliki kode ID 4-10 digit sama sekali (kode <4 digit atau >10 digit diabaikan);
   - Angkanya berasal dari nomor HP ("0812...", "628...", "+62 851-1131-8618", potongan nomor HP), jam ("09:15"), tahun ("2026"), harga ("659000", "Rp 1.500.000"), atau kode pos;
   - Kode ID hanya muncul di chat KE-3 atau setelahnya (pesan #3 ke atas), atau hanya ada di nama kontak / header nomor.
4. JANGAN pernah mengambil nomor HP sebagai "lead_code".
5. "customer_phone" adalah nomor HP customer pemilik chat (format angka 628xxx, JANGAN sama dengan nomor HP CS).
6. "cs_phone" adalah nomor HP WhatsApp Business CS (format angka 628xxx).

Kembalikan HANYA JSON dengan skema persis berikut:
{
  "cs_phone": "628xxxxxxxxxx",
  "items": [
    {
      "lead_code": "8900",
      "customer_phone": "62813xxxxxxxx",
      "customer_name": "string atau null",
      "cs_phone": "628xxxxxxxxxx",
      "first_message_time": "09:12",
      "top_snippet": "cuplikan singkat pesan teratas"
    }
  ]
}
PROMPT;
    }

    protected function nullableShortString(mixed $val, int $max): ?string
    {
        if (!is_string($val) && !is_numeric($val)) {
            return null;
        }
        $trimmed = trim((string) $val);
        if ($trimmed === '' || $trimmed === '-' || strtolower($trimmed) === 'null') {
            return null;
        }

        return mb_substr($trimmed, 0, $max);
    }

    /**
     * Deduplicate extracted items within a single export by customer_phone (preferring rows with lead_code).
     * Note: Multiple distinct customers CAN share the same lead_code (e.g. 8900) and all are preserved!
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    protected function deduplicateItems(array $items, ?string $defaultCsPhone): array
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

            // Keep existing unless the new item has a lead_code while existing didn't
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
    protected function stripInternalFields(array $items): array
    {
        return array_values(array_map(function (array $item): array {
            unset($item['_scrubbed_top_two']);

            return $item;
        }, $items));
    }
}
