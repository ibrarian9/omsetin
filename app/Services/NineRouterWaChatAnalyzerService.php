<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Services\Concerns\InteractsWithNineRouter;
use App\Services\WaChat\WaChatTextExtractor;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Coordinates 9Router AI analysis (with deterministic fallback) for WhatsApp Business text logs
 * using WaChatTextExtractor for sanitization, phone/price scrubbing, and latest-ID extraction.
 */
class NineRouterWaChatAnalyzerService
{
    use InteractsWithNineRouter;

    private const MAX_CHATS_PER_AI_BATCH = 25;

    protected WaChatTextExtractor $extractor;

    public function __construct(?WaChatTextExtractor $extractor = null)
    {
        $this->extractor = $extractor ?? new WaChatTextExtractor();
    }

    /**
     * Strip WA media placeholders so only pure text chat lines remain.
     */
    public function sanitizeTextOnlyContent(string $rawText): string
    {
        return $this->extractor->sanitizeTextOnlyContent($rawText);
    }

    /**
     * Strip Indonesian/international phone numbers & WhatsApp links while preserving 4-10 digit tracking IDs.
     */
    public function stripPhoneNumbersFromText(string $text): string
    {
        return $this->extractor->stripPhoneNumbersFromText($text);
    }

    /**
     * Parse text-only chat export deterministically into chunks and strictly validated rows.
     *
     * @return array{total_blocks: int, chunks: array<int, array<string, mixed>>, items: array<int, array<string, mixed>>}
     */
    public function parseDeterministicChats(string $textOnly, ?string $csPhone, string $originalFilename = ''): array
    {
        return $this->extractor->parseDeterministicChats($textOnly, $csPhone, $originalFilename);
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

        $textOnly = $this->extractor->sanitizeTextOnlyContent($rawText);
        $headerCsPhone = $this->extractor->extractHeaderValue($textOnly, 'CS_PHONE');
        $effectiveCsPhone = $this->extractor->normalizePhoneOrNull($options['cs_phone'] ?? $headerCsPhone);

        $prepared = $this->extractor->parseDeterministicChats(
            $textOnly,
            $effectiveCsPhone,
            (string) ($options['original_filename'] ?? '')
        );
        $deterministicItems = $prepared['items'];
        $deterministicIgnored = $prepared['ignored_items'] ?? [];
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
                'ignored_items' => [],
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
                'items' => $this->extractor->stripInternalFields($deterministicItems),
                'ignored_items' => $this->extractor->stripInternalFields($deterministicIgnored),
            ];
        }

        $batches = $this->buildAiBatches($chatChunks, $textOnly);
        $aiCollected = [];
        $aiIgnored = [];
        $sentBaselineCount = count($chatChunks);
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
                foreach ($batchResult['ignored_items'] ?? [] as $ignRow) {
                    $aiIgnored[] = $ignRow;
                }
            } else {
                $aiFailures[] = $batchResult['ai_error'];
                foreach ($batch['baseline'] as $fallbackRow) {
                    if (!empty($fallbackRow['lead_code'])) {
                        $fallbackRow['extraction_source'] = 'local';
                        $aiCollected[] = $fallbackRow;
                    } else {
                        $aiIgnored[] = $fallbackRow;
                    }
                }
            }
        }

        $allFailed = count($aiFailures) === count($batches);
        $finalItems = $this->extractor->deduplicateItems(
            $allFailed ? $deterministicItems : $aiCollected,
            $effectiveCsPhone
        );
        $mergedIgnored = $allFailed
            ? $deterministicIgnored
            : array_merge(
                array_values(array_filter($deterministicIgnored, static fn (array $r): bool => empty($r['_scrubbed_top_two']))),
                $sentBaselineCount > 0 ? $aiIgnored : $deterministicIgnored
            );
        $finalIgnored = $this->extractor->deduplicateIgnoredItems(
            $mergedIgnored,
            $finalItems,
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
            'total_chats_in_txt' => max($totalChatsInTxt, count($finalItems) + count($finalIgnored)),
            'items' => $this->extractor->stripInternalFields($finalItems),
            'ignored_items' => $this->extractor->stripInternalFields($finalIgnored),
        ];
    }

    /**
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
            $request = Http::timeout(max(10, $timeout))
                ->withOptions(['allow_redirects' => false])
                ->acceptJson()
                ->asJson();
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
                        'content' => "Ekstrak 1 ID chat paling TERBARU (4-10 digit pada pesan Customer di hari itu, contoh 8900 / 9900110), nomor HP customer, dan nomor HP CS dari log chat teks WA berikut:\n\n" . $batchText,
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

            $detectedCsPhone = $this->extractor->normalizePhoneOrNull($decoded['cs_phone'] ?? null) ?? $csPhone;
            $rawItems = $decoded['items'] ?? $decoded['chats'] ?? (array_is_list($decoded) ? $decoded : []);
            $baselineQueueByPhone = [];
            foreach ($baseline as $bIdx => $bRow) {
                if (!empty($bRow['customer_phone'])) {
                    $baselineQueueByPhone[(string) $bRow['customer_phone']][] = [
                        'index' => $bIdx,
                        'row' => $bRow,
                    ];
                }
            }

            $usedBaselineIndices = [];
            $matchedBaselineIndices = [];
            $normalized = [];
            $ignoredInBatch = [];

            foreach ($rawItems as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $candidatePhone = $this->extractor->normalizePhoneOrNull($item['customer_phone'] ?? $item['phone'] ?? null);
                $rowBaseline = [];
                $matchedBaselineIdx = null;

                if (
                    $candidatePhone !== null
                    && isset($baseline[$idx])
                    && !isset($usedBaselineIndices[$idx])
                    && ($baseline[$idx]['customer_phone'] ?? null) === $candidatePhone
                ) {
                    $rowBaseline = $baseline[$idx];
                    $matchedBaselineIdx = $idx;
                    $usedBaselineIndices[$idx] = true;
                } elseif ($candidatePhone !== null && !empty($baselineQueueByPhone[$candidatePhone])) {
                    foreach ($baselineQueueByPhone[$candidatePhone] as $candidateEntry) {
                        $bIdx = (int) $candidateEntry['index'];
                        if (!isset($usedBaselineIndices[$bIdx])) {
                            $rowBaseline = $candidateEntry['row'];
                            $matchedBaselineIdx = $bIdx;
                            $usedBaselineIndices[$bIdx] = true;
                            break;
                        }
                    }
                    if (empty($rowBaseline)) {
                        $rowBaseline = $baselineQueueByPhone[$candidatePhone][0]['row'];
                    }
                } elseif (isset($baseline[$idx]) && !isset($usedBaselineIndices[$idx])) {
                    $rowBaseline = $baseline[$idx];
                    $matchedBaselineIdx = $idx;
                    $usedBaselineIndices[$idx] = true;
                }

                $customerPhone = $candidatePhone ?? ($rowBaseline['customer_phone'] ?? null);

                if ($detectedCsPhone && $customerPhone === $detectedCsPhone && !empty($rowBaseline['customer_phone']) && $rowBaseline['customer_phone'] !== $detectedCsPhone) {
                    $customerPhone = $rowBaseline['customer_phone'];
                }

                $rawCode = isset($item['lead_code']) ? trim((string) $item['lead_code']) : null;
                if ($rawCode === '' || strtolower((string) $rawCode) === 'null' || $rawCode === '-') {
                    $rawCode = null;
                }

                $rejectionReason = null;
                $candidateCode = null;
                if ($rawCode !== null) {
                    if ($this->extractor->isValidLeadCodeCandidate($rawCode)) {
                        $candidateCode = strtoupper($rawCode);
                    } else {
                        $rejectionReason = "Kandidat '{$rawCode}' dari AI ditolak (bukan kode ID 4-10 digit atau menyerupai nomor HP/tahun).";
                    }
                }

                if ($candidateCode !== null && isset($rowBaseline['_scrubbed_top_two'])) {
                    $scrubbedCustomerText = (string) $rowBaseline['_scrubbed_top_two'];
                    if (
                        $scrubbedCustomerText === ''
                        || preg_match('/(?<![A-Z0-9])' . preg_quote($candidateCode, '/') . '(?![A-Z0-9])/i', $scrubbedCustomerText) !== 1
                    ) {
                        $rejectionReason = "Kandidat '{$candidateCode}' dari AI tidak ditemukan pada teks pesan Customer (indikasi berasal dari nomor/nama kontak/rekening).";
                        $candidateCode = null;
                    } elseif (!empty($rowBaseline['lead_code']) && strtoupper((string) $rowBaseline['lead_code']) !== $candidateCode) {
                        $baselineCode = strtoupper((string) $rowBaseline['lead_code']);
                        $posCandidate = mb_strripos($scrubbedCustomerText, $candidateCode);
                        $posBaseline = mb_strripos($scrubbedCustomerText, $baselineCode);
                        if ($posBaseline !== false && ($posCandidate === false || $posBaseline > $posCandidate)) {
                            $candidateCode = $baselineCode;
                        }
                    }
                }

                $itemCsPhone = $this->extractor->normalizePhoneOrNull($item['cs_phone'] ?? null) ?? $detectedCsPhone;
                $rawItemChatDate = isset($item['chat_date']) && is_string($item['chat_date']) ? trim($item['chat_date']) : '';
                $resolvedChatDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawItemChatDate)
                    ? $rawItemChatDate
                    : ($rowBaseline['chat_date'] ?? null);
                $normalizedTime = $this->extractor->normalizeTimeValue(isset($item['first_message_time']) ? (string) $item['first_message_time'] : null)
                    ?? ($rowBaseline['first_message_time'] ?? null);

                $leadCode = $candidateCode ?? ($rowBaseline['lead_code'] ?? null);
                if ($leadCode === null || !$this->extractor->isValidLeadCodeCandidate($leadCode)) {
                    if ($matchedBaselineIdx !== null) {
                        $matchedBaselineIndices[$matchedBaselineIdx] = true;
                    }
                    $ignoredInBatch[] = [
                        'lead_code' => null,
                        'has_lead_code' => false,
                        'customer_phone' => $customerPhone,
                        'customer_phone_raw' => $rowBaseline['customer_phone_raw'] ?? ($item['customer_phone'] ?? $customerPhone),
                        'customer_name' => $this->nullableShortString($item['customer_name'] ?? ($rowBaseline['customer_name'] ?? null), 120),
                        'cs_phone' => $itemCsPhone,
                        'chat_date' => $resolvedChatDate,
                        'first_message_time' => $normalizedTime,
                        'top_snippet' => $this->nullableShortString($item['top_snippet'] ?? ($rowBaseline['top_snippet'] ?? null), 280),
                        'extraction_source' => 'ai',
                        'ignore_reason' => $rejectionReason ?? ($rowBaseline['ignore_reason'] ?? 'AI tidak menemukan kode ID 4-10 digit yang valid pada pesan Customer.'),
                    ];
                    continue;
                }

                if ($matchedBaselineIdx !== null) {
                    $matchedBaselineIndices[$matchedBaselineIdx] = true;
                }

                $normalized[] = [
                    'lead_code' => $leadCode,
                    'has_lead_code' => true,
                    'customer_phone' => $customerPhone,
                    'customer_phone_raw' => $rowBaseline['customer_phone_raw'] ?? ($item['customer_phone'] ?? $customerPhone),
                    'customer_name' => $this->nullableShortString($item['customer_name'] ?? ($rowBaseline['customer_name'] ?? null), 120),
                    'cs_phone' => $itemCsPhone,
                    'chat_date' => $resolvedChatDate,
                    'first_message_time' => $normalizedTime,
                    'top_snippet' => $this->nullableShortString($item['top_snippet'] ?? ($rowBaseline['top_snippet'] ?? null), 280),
                    'extraction_source' => 'ai',
                ];
            }

            if (empty($normalized) && !empty($baseline)) {
                foreach ($baseline as $bRow) {
                    if (!empty($bRow['lead_code'])) {
                        $normalized[] = $bRow;
                    }
                }
            } else {
                foreach ($baseline as $bIdx => $bRow) {
                    if (isset($matchedBaselineIndices[$bIdx])) {
                        continue;
                    }
                    if (!empty($bRow['lead_code'])) {
                        continue;
                    }
                    $bRow['extraction_source'] = 'ai';
                    $bRow['ignore_reason'] = $bRow['ignore_reason'] ?? 'Chat dilewati AI karena tidak memuat kode ID 4-10 digit pada pesan Customer.';
                    $ignoredInBatch[] = $bRow;
                }
            }

            return [
                'ok' => true,
                'model_used' => (string) ($payload['model'] ?? $model),
                'ai_error' => null,
                'cs_phone' => $detectedCsPhone,
                'items' => $normalized,
                'ignored_items' => $ignoredInBatch,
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
1. Setiap blok chat mewakili percakapan 1 customer pada tanggal tersebut (=== CHAT #N ===). Fokus HANYA pada pesan yang dikirim Customer.
2. Ambil kode ID iklan/lead berukuran 4-10 digit seperti "8900", "8901", "9900110", "#9900110", "[9900110]", "ID: 9900110" ke field "lead_code".
3. JIKA DALAM 1 HARI TERDAPAT 2, 3, ATAU LEBIH ID dari Customer pada chat tersebut, WAJIB pilih hanya 1 ID yang PALING TERBARU (yang muncul paling akhir/bawah pada hari itu).
4. ABAIKAN & JANGAN MASUKKAN ke array "items" jika sebuah chat:
   - TIDAK memiliki kode ID 4-10 digit sama sekali di isi pesan Customer (kode <4 digit atau >10 digit diabaikan);
   - Angkanya berasal dari nomor HP Indonesia maupun internasional ("0812...", "628...", "+62 851-1131-8618", "+60 12-345 6789", "+65 8123 4567", "+886...", potongan nomor HP), rekening/resi, jam ("09:15"), tahun ("2026"), harga ("659000", "Rp 1.500.000"), kode pos, atau hanya ada di nama kontak / header nomor.
5. JANGAN pernah mengambil nomor HP sebagai "lead_code".
6. "customer_phone" adalah nomor HP customer pemilik chat dalam format digit E.164 tanpa '+' (misal "62813..." untuk Indonesia atau "6012...", "6581...", "886..." untuk nomor internasional; JANGAN ubah kode negara non-62 menjadi 62, dan JANGAN sama dengan nomor HP CS).
7. "cs_phone" adalah nomor HP WhatsApp Business CS dalam format digit E.164 tanpa '+' (misal "628..." atau kode negara asal nomor CS).

Kembalikan HANYA JSON dengan skema persis berikut:
{
  "cs_phone": "628xxxxxxxxxx",
  "items": [
    {
      "lead_code": "8900",
      "customer_phone": "62813xxxxxxxx",
      "customer_name": "string atau null",
      "cs_phone": "628xxxxxxxxxx",
      "chat_date": "YYYY-MM-DD dari CHAT_DATE atau null",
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
}
