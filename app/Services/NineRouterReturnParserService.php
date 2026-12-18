<?php

namespace App\Services;

use App\Concerns\TeamScope;
use App\Models\AiSetting;
use App\Models\Order;
use App\Models\ReturnShipment;
use App\Models\Team;
use App\Models\User;
use App\Services\Concerns\InteractsWithNineRouter;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Parses return tracker reports from pasted chat/text, CSV/TXT, or Excel (.xlsx)
 * via deterministic extraction or 9Router AI, auto-linking orders and flagging duplicates.
 */
class NineRouterReturnParserService
{
    use InteractsWithNineRouter;

    public function __construct(
        protected XlsxWorkbookReader $xlsxReader
    ) {}

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function parseReturnsInput(?string $rawText, ?UploadedFile $file, array $options = []): array
    {
        $config = AiSetting::resolvedConfig();
        $mode = ($options['mode'] ?? 'ai') === 'local' ? 'local' : 'ai';
        $model = trim((string) ($options['model'] ?? '')) ?: $config['default_model'];
        $baseUrl = $this->normalizeBaseUrl($config['base_url'] ?? '');
        $apiKey = (string) ($config['api_key'] ?? '');

        $teamId = isset($options['team_id']) && $options['team_id'] !== '' ? (int) $options['team_id'] : null;
        $context = $this->loadTeamContext($teamId);

        $fileText = '';
        if ($file !== null) {
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
            if ($ext === 'xlsx') {
                $xlsxResult = $this->parseXlsxFile($file->getRealPath(), $context);
                if (! empty($xlsxResult['entries'])) {
                    return [
                        'ok' => true,
                        'source' => 'xlsx_parser',
                        'used_fallback' => false,
                        'model_used' => 'Excel Tracker (.xlsx)',
                        'ai_error' => null,
                        'entries' => $this->enrichAndAnnotateEntries($xlsxResult['entries'], $context),
                        'sheet_name' => $xlsxResult['sheet_name'],
                    ];
                }
                $fileText = $xlsxResult['fallback_text'];
            } else {
                $rawBytes = @file_get_contents($file->getRealPath());
                $fileText = is_string($rawBytes) ? $this->stripUtf8Bom($rawBytes) : '';
            }
        }

        $combinedText = trim(implode("\n\n", array_filter([
            trim((string) ($rawText ?? '')),
            trim($fileText),
        ])));

        if ($combinedText === '') {
            return [
                'ok' => false,
                'source' => 'empty',
                'used_fallback' => false,
                'model_used' => $mode === 'local' ? 'Parser Lokal' : $model,
                'ai_error' => 'Teks atau isi file tidak mengandung baris return yang terbaca.',
                'entries' => [],
            ];
        }

        $deterministicEntries = $this->parseDeterministicText($combinedText, $context);

        if ($mode === 'local') {
            return [
                'ok' => true,
                'source' => 'local_parser',
                'used_fallback' => false,
                'model_used' => 'Ekstrak Otomatis (Tanpa AI)',
                'ai_error' => null,
                'entries' => $this->enrichAndAnnotateEntries($deterministicEntries, $context),
            ];
        }

        if ($baseUrl === '') {
            return [
                'ok' => ! empty($deterministicEntries),
                'source' => 'local_fallback',
                'used_fallback' => true,
                'model_used' => 'Ekstrak Otomatis (Cadangan)',
                'ai_error' => 'Base URL 9Router belum dikonfigurasi, memakai ekstraksi lokal.',
                'entries' => $this->enrichAndAnnotateEntries($deterministicEntries, $context),
            ];
        }

        try {
            $request = Http::timeout((int) ($config['timeout'] ?? 45))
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
                        'content' => $this->buildSystemPrompt($context),
                    ],
                    [
                        'role' => 'user',
                        'content' => "Ekstrak seluruh data paket return dari laporan berikut ke JSON sesuai skema:\n\n" . $combinedText,
                    ],
                ],
            ]);

            if (! $response->successful()) {
                $errorBody = trim(mb_substr($response->body(), 0, 220));
                return [
                    'ok' => false,
                    'source' => 'local_fallback',
                    'used_fallback' => true,
                    'model_used' => $model,
                    'ai_error' => "9Router HTTP {$response->status()}" . ($errorBody !== '' ? ": {$errorBody}" : ''),
                    'entries' => $this->enrichAndAnnotateEntries($deterministicEntries, $context),
                ];
            }

            $content = $this->extractAssistantText($response->json() ?? []);
            $decoded = $this->decodeJsonFromLlm($content);

            if ($decoded === null) {
                return [
                    'ok' => false,
                    'source' => 'local_fallback',
                    'used_fallback' => true,
                    'model_used' => $model,
                    'ai_error' => 'Respons AI bukan JSON valid. Menampilkan hasil ekstraksi lokal.',
                    'entries' => $this->enrichAndAnnotateEntries($deterministicEntries, $context),
                ];
            }

            $rawList = is_array($decoded['returns'] ?? null)
                ? $decoded['returns']
                : (is_array($decoded['items'] ?? null)
                    ? $decoded['items']
                    : (array_is_list($decoded) ? $decoded : []));

            $normalized = [];
            foreach ($rawList as $item) {
                if (is_array($item)) {
                    $normalized[] = $this->normalizeCandidateEntry($item, $context);
                }
            }

            $normalized = array_values(array_filter(
                $normalized,
                fn (array $row) => $row['customer_name'] !== '' || $row['tracking_number'] !== '' || $row['order_ref'] !== ''
            ));

            return [
                'ok' => true,
                'source' => '9router_ai',
                'used_fallback' => false,
                'model_used' => $model,
                'ai_error' => null,
                'entries' => $this->enrichAndAnnotateEntries($normalized, $context),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'source' => 'local_fallback',
                'used_fallback' => true,
                'model_used' => $model,
                'ai_error' => mb_substr($e->getMessage(), 0, 220),
                'entries' => $this->enrichAndAnnotateEntries($deterministicEntries, $context),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function loadTeamContext(?int $teamId): array
    {
        $team = $teamId ? Team::with('activeMembers')->find($teamId) : null;
        if (! $team) {
            $team = Team::where('is_active', true)->with('activeMembers')->orderBy('id')->first();
        }

        $members = $team?->activeMembers ?? collect();
        $aliasMap = [];
        foreach ($members as $member) {
            $division = 'Customer Service';
            if ($member->pivot?->is_junior_dealer) {
                $division = 'Junior Dealer';
            } elseif ($member->pivot?->is_advertiser || in_array($member->pivot?->team_role, ['advertiser', 'leader'], true)) {
                $division = 'Advertiser';
            }

            $terms = array_filter([
                mb_strtolower(trim((string) $member->name)),
                mb_strtolower(trim((string) ($member->cs_code ?? ''))),
                ...array_map(fn ($a) => mb_strtolower(trim((string) $a)), (array) ($member->aliases_json ?? [])),
            ]);

            foreach ($terms as $term) {
                if ($term !== '' && ! isset($aliasMap[$term])) {
                    $aliasMap[$term] = [
                        'user_id' => $member->id,
                        'name' => $member->name,
                        'division' => $division,
                    ];
                }
            }
        }

        return [
            'team_id' => $team?->id,
            'team_name' => $team?->name ?? 'Tim Aktif',
            'members' => $members,
            'alias_map' => $aliasMap,
        ];
    }

    /**
     * @param array<string, mixed> $context
     * @return array{entries: array<int, array<string, mixed>>, sheet_name: ?string, fallback_text: string}
     */
    protected function parseXlsxFile(string $path, array $context): array
    {
        $sheets = $this->xlsxReader->readWorkbook($path);
        $fallbackLines = [];

        foreach ($sheets as $sheet) {
            $rows = array_values($sheet['rows'] ?? []);
            if (empty($rows)) {
                continue;
            }

            $headerResult = $this->detectHeaderMap($rows);
            if ($headerResult !== null) {
                ['header_index' => $headerIdx, 'col_map' => $colMap] = $headerResult;
                $entries = [];
                $count = count($rows);

                for ($i = $headerIdx + 1; $i < $count; $i++) {
                    if (! isset($rows[$i])) {
                        continue;
                    }
                    $extracted = $this->extractFromTabularRow($rows[$i], $colMap, $context);
                    if ($extracted !== null) {
                        $entries[] = $extracted;
                    }
                }

                if (! empty($entries)) {
                    return [
                        'entries' => $entries,
                        'sheet_name' => $sheet['name'],
                        'fallback_text' => '',
                    ];
                }
            }

            // Collect raw text fallback if structured return headers weren't matched
            foreach ($rows as $row) {
                $cells = array_values(array_filter(array_map('trim', $row), fn ($c) => $c !== ''));
                if (! empty($cells)) {
                    $fallbackLines[] = implode(' | ', $cells);
                }
            }
        }

        return [
            'entries' => [],
            'sheet_name' => null,
            'fallback_text' => implode("\n", array_slice($fallbackLines, 0, 250)),
        ];
    }

    /**
     * @param array<int, array<string, string>> $rows
     * @return array{header_index: int, col_map: array<string, string>}|null
     */
    protected function detectHeaderMap(array $rows): ?array
    {
        $rows = array_values($rows);
        $limit = min(15, count($rows));

        for ($i = 0; $i < $limit; $i++) {
            $row = $rows[$i] ?? null;
            if (! is_array($row)) {
                continue;
            }
            $colMap = [];

            foreach ($row as $col => $rawLabel) {
                $label = mb_strtolower(trim((string) $rawLabel));
                if ($label === '') {
                    continue;
                }

                $field = match (true) {
                    str_contains($label, 'order id') || $label === 'order_ref' || $label === 'id order' => 'order_ref',
                    str_contains($label, 'resi') || str_contains($label, 'tracking') || str_contains($label, 'awb') => 'tracking_number',
                    str_contains($label, 'tgl order') || str_contains($label, 'tgl closing') || str_contains($label, 'tanggal order') => 'order_date',
                    str_contains($label, 'tgl return') || str_contains($label, 'tanggal return') || str_contains($label, 'tgl lapor') => 'return_reported_date',
                    str_contains($label, 'customer') || str_contains($label, 'penerima') || str_contains($label, 'pelanggan') => 'customer_name',
                    str_contains($label, 'produk') || str_contains($label, 'product') || str_contains($label, 'barang') => 'product_label',
                    str_contains($label, 'box utuh') || $label === 'whole_boxes' => 'whole_boxes',
                    str_contains($label, 'sachet') => 'sachets',
                    str_contains($label, 'jml box') || $label === 'box' || $label === 'total box' => 'total_box',
                    $label === 'pic' || str_contains($label, 'nama pic') => 'pic_name',
                    str_contains($label, 'divisi') => 'division',
                    str_contains($label, 'tipe') || $label === 'closing_type' => 'closing_type',
                    str_contains($label, 'ongkos kirim') || str_contains($label, 'ongkir kirim') || $label === 'ongkir' => 'shipping_cost',
                    str_contains($label, 'ongkos balik') || str_contains($label, 'ongkir balik') => 'return_shipping_cost',
                    str_contains($label, 'alasan') => 'return_reason',
                    str_contains($label, 'status') || str_contains($label, 'posisi') => 'return_status',
                    str_contains($label, 'catatan') || str_contains($label, 'note') || str_contains($label, 'ket') => 'notes',
                    default => null,
                };

                if ($field !== null && ! isset($colMap[$field])) {
                    $colMap[$field] = (string) $col;
                }
            }

            if (
                isset($colMap['customer_name'])
                && (isset($colMap['tracking_number']) || isset($colMap['product_label']) || isset($colMap['return_reported_date']))
            ) {
                return ['header_index' => $i, 'col_map' => $colMap];
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $row
     * @param array<string, string> $colMap
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     */
    protected function extractFromTabularRow(array $row, array $colMap, array $context): ?array
    {
        $get = fn (string $field): string => isset($colMap[$field]) ? trim((string) ($row[$colMap[$field]] ?? '')) : '';

        $customer = $get('customer_name');
        $tracking = $get('tracking_number');
        $orderRef = $get('order_ref');

        if ($customer === '' && $tracking === '' && $orderRef === '') {
            return null;
        }
        // Abaikan baris total / footer rekap
        $lowerCust = mb_strtolower($customer);
        if (in_array($lowerCust, ['total', 'jumlah', 'grand total', 'summary'], true)) {
            return null;
        }

        $wholeRaw = $get('whole_boxes');
        $sachetRaw = $get('sachets');
        $totalBoxRaw = $get('total_box');

        $wholeBoxes = $wholeRaw !== '' ? (float) str_replace(',', '.', $wholeRaw) : 0.0;
        $sachets = $sachetRaw !== '' ? max(0, (int) round((float) str_replace(',', '.', $sachetRaw))) : 0;

        if ($wholeRaw === '' && $sachetRaw === '' && $totalBoxRaw !== '') {
            $totalVal = max(0.0, (float) str_replace(',', '.', $totalBoxRaw));
            $wholeBoxes = floor($totalVal);
            $sachets = (int) round(($totalVal - $wholeBoxes) * 10);
        }

        if ($wholeBoxes === 0.0 && $sachets === 0) {
            $wholeBoxes = 1.0;
        }

        $shippingCost = $this->parseIndonesianMoney($get('shipping_cost'));
        $returnShippingRaw = $get('return_shipping_cost');
        $returnShippingCost = $returnShippingRaw !== ''
            ? $this->parseIndonesianMoney($returnShippingRaw)
            : $shippingCost;

        return $this->normalizeCandidateEntry([
            'order_ref' => $orderRef,
            'tracking_number' => $tracking,
            'order_date' => $this->parseFlexibleDate($get('order_date')),
            'return_reported_date' => $this->parseFlexibleDate($get('return_reported_date')),
            'customer_name' => $customer,
            'product_label' => $get('product_label') ?: 'DVN',
            'whole_boxes' => $wholeBoxes,
            'sachets' => $sachets,
            'pic_name' => $get('pic_name'),
            'division' => $get('division'),
            'closing_type' => $get('closing_type') ?: 'O',
            'shipping_cost' => $shippingCost,
            'return_shipping_cost' => $returnShippingCost,
            'return_reason' => $get('return_reason'),
            'return_status' => $get('return_status') ?: 'proses_dikembalikan',
            'notes' => $get('notes'),
        ], $context);
    }

    /**
     * Parse plain-text, CSV/TSV, or WhatsApp return logs deterministically.
     *
     * @param array<string, mixed> $context
     * @return array<int, array<string, mixed>>
     */
    protected function parseDeterministicText(string $rawText, array $context): array
    {
        $lines = preg_split('/\R/u', $this->stripUtf8Bom($rawText)) ?: [];
        $nonEmptyLines = array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== ''));

        // 1. Cek jika CSV/TSV bertabel
        if (count($nonEmptyLines) >= 2 && (str_contains($nonEmptyLines[0], "\t") || str_contains($nonEmptyLines[0], ';') || substr_count($nonEmptyLines[0], ',') >= 3)) {
            $delimiter = str_contains($nonEmptyLines[0], "\t") ? "\t" : (substr_count($nonEmptyLines[0], ';') >= 2 ? ';' : ',');
            $tableRows = [];
            foreach ($nonEmptyLines as $line) {
                $cols = str_getcsv($line, $delimiter);
                $assoc = [];
                foreach ($cols as $idx => $cell) {
                    $assoc['COL_' . $idx] = trim((string) $cell);
                }
                $tableRows[] = $assoc;
            }

            $headerResult = $this->detectHeaderMap($tableRows);
            if ($headerResult !== null) {
                ['header_index' => $headerIdx, 'col_map' => $colMap] = $headerResult;
                $entries = [];
                for ($i = $headerIdx + 1; $i < count($tableRows); $i++) {
                    $extracted = $this->extractFromTabularRow($tableRows[$i], $colMap, $context);
                    if ($extracted !== null) {
                        $entries[] = $extracted;
                    }
                }
                if (! empty($entries)) {
                    return $entries;
                }
            }
        }

        // 2. Parse blok chat WA / key-value multi-line atau list berdelimiter |
        $blocks = $this->splitChatReturnBlocks($rawText);
        $entries = [];

        foreach ($blocks as $block) {
            $candidate = $this->extractFromTextBlock($block, $context);
            if ($candidate !== null) {
                $entries[] = $candidate;
            }
        }

        return $entries;
    }

    /**
     * @return array<int, string>
     */
    protected function splitChatReturnBlocks(string $rawText): array
    {
        $trimmed = trim($rawText);
        if ($trimmed === '') {
            return [];
        }

        // Split by double blank line or explicit dividers (--- / ===)
        $chunks = preg_split('/(?:\R\s*\R+|\R\s*[-=]{3,}\s*\R)/u', $trimmed) ?: [];
        $blocks = [];

        foreach ($chunks as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '') {
                continue;
            }

            // If single chunk has numbered lines like "1. Customer..." or multiple pipe-delimited rows
            $chunkLines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $chunk) ?: [])));
            if (count($chunkLines) > 1 && collect($chunkLines)->every(fn ($l) => str_contains($l, '|'))) {
                foreach ($chunkLines as $pipeLine) {
                    $blocks[] = $pipeLine;
                }
                continue;
            }

            $blocks[] = $chunk;
        }

        return $blocks;
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     */
    protected function extractFromTextBlock(string $block, array $context): ?array
    {
        // Pipe-delimited one-liner fallback:
        // e.g. "2026-12-10 | JNE12345 | Budi Santoso | Coffiy 1 box | Ongkir 45000 | COD ditolak | Gilang"
        if (! str_contains($block, "\n") && str_contains($block, '|')) {
            return $this->extractFromPipeLine($block, $context);
        }

        $data = [
            'order_ref' => '',
            'tracking_number' => '',
            'order_date' => null,
            'return_reported_date' => null,
            'customer_name' => '',
            'product_label' => '',
            'whole_boxes' => 1.0,
            'sachets' => 0,
            'pic_name' => '',
            'division' => '',
            'closing_type' => 'O',
            'shipping_cost' => 0.0,
            'return_shipping_cost' => 0.0,
            'return_reason' => '',
            'return_status' => 'proses_dikembalikan',
            'notes' => '',
        ];

        $lines = preg_split('/\R/u', $block) ?: [];
        foreach ($lines as $line) {
            $clean = trim(preg_replace('/^\s*(?:\d+[\.\)]\s*|[-*•]\s*)/u', '', trim($line)) ?? trim($line));
            if ($clean === '') {
                continue;
            }

            if (preg_match('/^([^:]+)\s*:\s*(.+)$/u', $clean, $m)) {
                $key = mb_strtolower(trim($m[1]));
                $val = trim($m[2]);

                match (true) {
                    str_contains($key, 'order id') || $key === 'order' || $key === 'id order' => $data['order_ref'] = $val,
                    str_contains($key, 'resi') || str_contains($key, 'awb') || str_contains($key, 'tracking') => $data['tracking_number'] = $val,
                    str_contains($key, 'tgl order') || str_contains($key, 'tanggal order') || str_contains($key, 'closing') => $data['order_date'] = $this->parseFlexibleDate($val),
                    str_contains($key, 'tgl return') || str_contains($key, 'tanggal return') || str_contains($key, 'tgl lapor') || $key === 'tanggal' => $data['return_reported_date'] = $this->parseFlexibleDate($val),
                    str_contains($key, 'customer') || str_contains($key, 'nama') || str_contains($key, 'penerima') || str_contains($key, 'pembeli') => $data['customer_name'] = $val,
                    str_contains($key, 'produk') || str_contains($key, 'paket') || str_contains($key, 'barang') => $this->applyProductAndBoxFromText($val, $data),
                    str_contains($key, 'box') => $data['whole_boxes'] = max(0.0, (float) str_replace(',', '.', preg_replace('/[^0-9.,]/', '', $val) ?: '0')),
                    str_contains($key, 'sachet') => $data['sachets'] = max(0, (int) preg_replace('/\D/', '', $val)),
                    $key === 'pic' || str_contains($key, 'adv') || $key === 'cs' => $data['pic_name'] = $val,
                    str_contains($key, 'divisi') => $data['division'] = $val,
                    str_contains($key, 'tipe') => $data['closing_type'] = $val,
                    str_contains($key, 'ongkir balik') || str_contains($key, 'ongkos balik') => $data['return_shipping_cost'] = $this->parseIndonesianMoney($val),
                    str_contains($key, 'ongkir') || str_contains($key, 'ongkos kirim') => $data['shipping_cost'] = $this->parseIndonesianMoney($val),
                    str_contains($key, 'alasan') || str_contains($key, 'kendala') || str_contains($key, 'penyebab') => $data['return_reason'] = $val,
                    str_contains($key, 'status') || str_contains($key, 'posisi') => $data['return_status'] = $val,
                    str_contains($key, 'catatan') || str_contains($key, 'note') || str_contains($key, 'ket') => $data['notes'] = $val,
                    default => null,
                };
            }
        }

        if ($data['customer_name'] === '' && $data['tracking_number'] === '' && $data['order_ref'] === '') {
            return null;
        }

        if ($data['return_shipping_cost'] <= 0 && $data['shipping_cost'] > 0) {
            $data['return_shipping_cost'] = $data['shipping_cost'];
        }

        return $this->normalizeCandidateEntry($data, $context);
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     */
    protected function extractFromPipeLine(string $line, array $context): ?array
    {
        $parts = array_values(array_map('trim', explode('|', $line)));
        if (count($parts) < 2) {
            return null;
        }

        $data = [
            'return_reported_date' => null,
            'tracking_number' => '',
            'order_ref' => '',
            'customer_name' => '',
            'product_label' => '',
            'whole_boxes' => 1.0,
            'sachets' => 0,
            'shipping_cost' => 0.0,
            'return_shipping_cost' => 0.0,
            'pic_name' => '',
            'return_reason' => '',
            'return_status' => 'proses_dikembalikan',
        ];

        $textCandidates = [];
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if (! $data['return_reported_date'] && ($parsedDate = $this->parseFlexibleDate($part))) {
                $data['return_reported_date'] = $parsedDate;
            } elseif (preg_match('/^TRD\d+/i', $part)) {
                $data['order_ref'] = strtoupper($part);
            } elseif (preg_match('/^(?:ongkir|balik|rp)/i', $part)) {
                $amt = $this->parseIndonesianMoney($part);
                if (str_contains(mb_strtolower($part), 'balik')) {
                    $data['return_shipping_cost'] = $amt;
                } else {
                    $data['shipping_cost'] = $amt;
                }
            } elseif (preg_match('/^(?:[A-Z0-9]{7,20})$/', strtoupper($part)) && preg_match('/\d/', $part)) {
                $data['tracking_number'] = strtoupper($part);
            } elseif (preg_match('/\b(dvn|sglow|novia|erojan|coffiy|biolingzhi|blz)\b/i', $part)) {
                $this->applyProductAndBoxFromText($part, $data);
            } elseif (preg_match('/\b(ditolak|batal|tolak|alamat|tidak di tempat|rusak|salah kirim|nomor)\b/i', $part)) {
                $data['return_reason'] = $part;
            } elseif (preg_match('/\b(belum|proses|perjalanan|gudang|raden|aziz|ulang|selesai)\b/i', $part)) {
                $data['return_status'] = $part;
            } else {
                $textCandidates[] = $part;
            }
        }

        foreach ($textCandidates as $txt) {
            $lower = mb_strtolower($txt);
            if (isset($context['alias_map'][$lower])) {
                $data['pic_name'] = $context['alias_map'][$lower]['name'];
            } elseif ($data['customer_name'] === '') {
                $data['customer_name'] = $txt;
            }
        }

        if ($data['return_shipping_cost'] <= 0 && $data['shipping_cost'] > 0) {
            $data['return_shipping_cost'] = $data['shipping_cost'];
        }

        if ($data['customer_name'] === '' && $data['tracking_number'] === '' && $data['order_ref'] === '') {
            return null;
        }

        return $this->normalizeCandidateEntry($data, $context);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function applyProductAndBoxFromText(string $text, array &$data): void
    {
        $data['product_label'] = $this->matchCanonicalProduct($text);

        if (preg_match('/(\d+(?:[.,]\d+)?)\s*box/i', $text, $m)) {
            $data['whole_boxes'] = max(0.0, (float) str_replace(',', '.', $m[1]));
        }
        if (preg_match('/(\d+)\s*(?:sachet|sct|sac)/i', $text, $m)) {
            $data['sachets'] = max(0, (int) $m[1]);
            if (! preg_match('/\bbox\b/i', $text)) {
                $data['whole_boxes'] = 0.0;
            }
        }
    }

    protected function matchCanonicalProduct(string $raw): string
    {
        $lower = mb_strtolower(trim($raw));
        if ($lower === '') {
            return 'DVN';
        }

        $matched = ReturnShipment::matchedRecapProducts($raw);
        if (in_array('Erojan', $matched, true) && in_array('Coffiy', $matched, true)) {
            return 'Erojan + Coffiy';
        }
        if (str_contains($lower, 'sachet') && in_array('Coffiy', $matched, true)) {
            return '5 sachet coffiy';
        }
        if (! empty($matched)) {
            return $matched[0];
        }

        return trim($raw) ?: 'DVN';
    }

    protected function parseFlexibleDate(?string $raw): ?string
    {
        $clean = trim((string) ($raw ?? ''));
        if ($clean === '' || $clean === '-') {
            return null;
        }

        if (is_numeric($clean) && (float) $clean >= 30000 && (float) $clean <= 80000) {
            return XlsxWorkbookReader::parseExcelDate($clean);
        }

        $ind = $this->parseIndonesianDate($clean);
        if ($ind !== null) {
            return $ind;
        }

        try {
            return Carbon::parse($clean)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $raw
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    protected function normalizeCandidateEntry(array $raw, array $context): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $today = Carbon::now($tz)->toDateString();

        $shippingCost = is_numeric($raw['shipping_cost'] ?? null)
            ? round(max(0, (float) $raw['shipping_cost']), 2)
            : $this->parseIndonesianMoney((string) ($raw['shipping_cost'] ?? ''));

        $rawReturnCost = $raw['return_shipping_cost'] ?? null;
        $returnShippingCost = ($rawReturnCost !== null && $rawReturnCost !== '')
            ? (is_numeric($rawReturnCost)
                ? round(max(0, (float) $rawReturnCost), 2)
                : $this->parseIndonesianMoney((string) $rawReturnCost))
            : $shippingCost;

        $wholeBoxes = round(max(0, (float) str_replace(',', '.', (string) ($raw['whole_boxes'] ?? 0))), 2);
        $sachets = max(0, (int) ($raw['sachets'] ?? 0));
        if ($wholeBoxes === 0.0 && $sachets === 0) {
            $wholeBoxes = 1.0;
        }

        $closingType = strtoupper(trim((string) ($raw['closing_type'] ?? 'O')));
        if (! in_array($closingType, ['O', 'F', 'R', 'F_DB', 'R_DB'], true)) {
            $closingType = 'O';
        }

        $picName = trim((string) ($raw['pic_name'] ?? ''));
        $picUserId = ! empty($raw['pic_user_id']) ? (int) $raw['pic_user_id'] : null;
        $division = trim((string) ($raw['division'] ?? ''));

        if ($picName !== '') {
            $lowerPic = mb_strtolower($picName);
            $matchedMember = $context['alias_map'][$lowerPic] ?? null;
            if ($matchedMember) {
                $picUserId = $matchedMember['user_id'];
                $picName = $matchedMember['name'];
                if ($division === '') {
                    $division = $matchedMember['division'];
                }
            } elseif (! empty($context['members']) && $context['members'] instanceof Collection) {
                $hintMatch = $this->matchMemberByHint($picName, $context['members']);
                if ($hintMatch) {
                    $picUserId = $hintMatch->id;
                    $picName = $hintMatch->name;
                    if ($division === '' && isset($context['alias_map'][mb_strtolower(trim($hintMatch->name))])) {
                        $division = $context['alias_map'][mb_strtolower(trim($hintMatch->name))]['division'];
                    }
                }
            }
        }

        if (! in_array($division, ReturnShipment::DIVISIONS, true)) {
            $division = $division !== '' ? $division : 'Advertiser';
        }

        $orderDate = $this->parseFlexibleDate(isset($raw['order_date']) ? (string) $raw['order_date'] : null);
        $returnDate = $this->parseFlexibleDate(isset($raw['return_reported_date']) ? (string) $raw['return_reported_date'] : null) ?? $today;

        $reason = $this->normalizeReason((string) ($raw['return_reason'] ?? ''));
        $status = ReturnShipment::normalizeStatusKey((string) ($raw['return_status'] ?? 'proses_dikembalikan'));

        return [
            'team_id' => $context['team_id'],
            'order_id' => null,
            'order_ref' => trim((string) ($raw['order_ref'] ?? '')) ?: null,
            'tracking_number' => trim((string) ($raw['tracking_number'] ?? '')) ?: null,
            'order_date' => $orderDate,
            'return_reported_date' => $returnDate,
            'customer_name' => trim((string) ($raw['customer_name'] ?? '')) ?: 'Customer Return',
            'product_label' => $this->matchCanonicalProduct((string) ($raw['product_label'] ?? 'DVN')),
            'whole_boxes' => $wholeBoxes,
            'sachets' => $sachets,
            'pic_user_id' => $picUserId,
            'pic_name' => $picName ?: ($context['members']->first()?->name ?? 'Tim Return'),
            'division' => $division,
            'closing_type' => $closingType,
            'shipping_cost' => $shippingCost,
            'return_shipping_cost' => $returnShippingCost,
            'return_reason' => $reason,
            'return_status' => $status,
            'notes' => trim((string) ($raw['notes'] ?? '')) ?: null,
            'already_exists' => false,
        ];
    }

    protected function normalizeReason(string $raw): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return 'Customer tolak/batal';
        }

        foreach (ReturnShipment::REASONS as $candidate) {
            if (mb_strtolower($candidate) === mb_strtolower($clean)) {
                return $candidate;
            }
        }

        $lower = mb_strtolower($clean);
        return match (true) {
            str_contains($lower, 'cod') => 'COD ditolak',
            str_contains($lower, 'tolak') || str_contains($lower, 'batal') || str_contains($lower, 'cancel') => 'Customer tolak/batal',
            str_contains($lower, 'alamat') => 'Alamat tidak ditemukan',
            str_contains($lower, 'nomor') || str_contains($lower, 'aktif') || str_contains($lower, 'wa') => 'Nomor tidak aktif',
            str_contains($lower, 'tidak di tempat') || str_contains($lower, 'kosong') => 'Customer tidak di tempat',
            str_contains($lower, 'rusak') || str_contains($lower, 'cacat') || str_contains($lower, 'pecah') => 'Barang rusak/cacat',
            str_contains($lower, 'salah') => 'Salah kirim produk',
            str_contains($lower, 'komplain') => 'Komplain produk',
            default => $clean,
        };
    }

    /**
     * Link each candidate row to existing orders and flag existing return_shipments duplicates.
     *
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, mixed> $context
     * @return array<int, array<string, mixed>>
     */
    protected function enrichAndAnnotateEntries(array $entries, array $context): array
    {
        $teamId = $context['team_id'];
        if (! $teamId || empty($entries)) {
            return $entries;
        }

        $resis = collect($entries)->pluck('tracking_number')->filter()->map(fn ($v) => strtoupper(trim((string) $v)))->unique()->values()->all();
        $refs = collect($entries)->pluck('order_ref')->filter()->map(fn ($v) => strtoupper(trim((string) $v)))->unique()->values()->all();

        $ordersByResi = ! empty($resis)
            ? Order::withoutGlobalScope(TeamScope::class)
                ->with(['customer:id,name', 'advertiser:id,name', 'cs:id,name'])
                ->where('team_id', $teamId)
                ->whereIn('tracking_number', $resis)
                ->get()
                ->keyBy(fn (Order $o) => strtoupper(trim((string) $o->tracking_number)))
            : collect();

        $ordersByNum = ! empty($refs)
            ? Order::withoutGlobalScope(TeamScope::class)
                ->with(['customer:id,name', 'advertiser:id,name', 'cs:id,name'])
                ->where('team_id', $teamId)
                ->whereIn('order_number', $refs)
                ->get()
                ->keyBy(fn (Order $o) => strtoupper(trim((string) $o->order_number)))
            : collect();

        $existingResiKeys = ReturnShipment::withoutGlobalScope(TeamScope::class)
            ->where('team_id', $teamId)
            ->whereNotNull('tracking_number')
            ->where('tracking_number', '!=', '')
            ->pluck('tracking_number')
            ->map(fn ($v) => strtoupper(trim((string) $v)))
            ->flip();

        $existingOrderIds = ReturnShipment::withoutGlobalScope(TeamScope::class)
            ->where('team_id', $teamId)
            ->whereNotNull('order_id')
            ->pluck('order_id')
            ->flip();

        $existingCompositeKeys = ReturnShipment::withoutGlobalScope(TeamScope::class)
            ->where('team_id', $teamId)
            ->get(['customer_name', 'return_reported_date', 'order_ref'])
            ->map(fn (ReturnShipment $r) => mb_strtolower(trim($r->customer_name)) . '|' . ($r->return_reported_date?->toDateString() ?? '') . '|' . strtoupper(trim((string) ($r->order_ref ?? ''))))
            ->flip();

        return array_values(array_map(function (array $row) use ($ordersByResi, $ordersByNum, $existingResiKeys, $existingOrderIds, $existingCompositeKeys) {
            $resiKey = $row['tracking_number'] ? strtoupper(trim((string) $row['tracking_number'])) : '';
            $refKey = $row['order_ref'] ? strtoupper(trim((string) $row['order_ref'])) : '';

            /** @var Order|null $matchedOrder */
            $matchedOrder = ($resiKey !== '' ? $ordersByResi->get($resiKey) : null)
                ?? ($refKey !== '' ? $ordersByNum->get($refKey) : null);

            if ($matchedOrder) {
                $row['order_id'] = $matchedOrder->id;
                if (empty($row['order_ref'])) {
                    $row['order_ref'] = $matchedOrder->order_number;
                }
                if (empty($row['order_date']) && $matchedOrder->order_date) {
                    $row['order_date'] = $matchedOrder->order_date->toDateString();
                }
                if ($row['customer_name'] === 'Customer Return' && $matchedOrder->customer?->name) {
                    $row['customer_name'] = $matchedOrder->customer->name;
                }
                if ((float) $row['shipping_cost'] <= 0 && (float) $matchedOrder->shipping_cost > 0) {
                    $row['shipping_cost'] = (float) $matchedOrder->shipping_cost;
                    if ((float) $row['return_shipping_cost'] <= 0) {
                        $row['return_shipping_cost'] = (float) $matchedOrder->shipping_cost;
                    }
                }
                if (! empty($matchedOrder->closing_type)) {
                    $row['closing_type'] = $matchedOrder->closing_type;
                }
                if (! $row['pic_user_id'] && $matchedOrder->advertiser) {
                    $row['pic_user_id'] = $matchedOrder->advertiser->id;
                    $row['pic_name'] = $matchedOrder->advertiser->name;
                    $row['division'] = 'Advertiser';
                } elseif (! $row['pic_user_id'] && $matchedOrder->cs) {
                    $row['pic_user_id'] = $matchedOrder->cs->id;
                    $row['pic_name'] = $matchedOrder->cs->name;
                    $row['division'] = 'Customer Service';
                }
            }

            $composite = mb_strtolower(trim((string) $row['customer_name']))
                . '|' . ($row['return_reported_date'] ?? '')
                . '|' . strtoupper(trim((string) ($row['order_ref'] ?? '')));

            $row['already_exists'] = ($resiKey !== '' && $existingResiKeys->has($resiKey))
                || (! empty($row['order_id']) && $existingOrderIds->has($row['order_id']))
                || $existingCompositeKeys->has($composite);

            $derived = ReturnShipment::calculateDerivedMetrics(
                (float) $row['whole_boxes'],
                (int) $row['sachets'],
                (float) $row['shipping_cost'],
                (float) $row['return_shipping_cost'],
                $row['order_date'],
                (string) $row['return_reported_date']
            );
            $row['total_box'] = $derived['total_box'];
            $row['profit_loss'] = $derived['profit_loss'];
            $row['days_to_return'] = $derived['days_to_return'];

            return $row;
        }, $entries));
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function buildSystemPrompt(array $context): string
    {
        $memberLines = ($context['members'] ?? collect())->map(function (User $m) {
            return "- {$m->name} (kode: " . ($m->cs_code ?: '-') . ')';
        })->implode("\n");

        $reasons = implode(', ', ReturnShipment::REASONS);
        $statuses = implode(', ', array_keys(ReturnShipment::STATUS_LABELS));
        $products = implode(', ', ReturnShipment::PRODUCT_OPTIONS);
        $today = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();

        return <<<PROMPT
Kamu adalah asisten parser data paket return untuk Tracker Return e-commerce Indonesia.
Tugasmu mengekstrak seluruh baris paket return dari teks laporan/chat/tabel menjadi JSON murni TANPA teks lain.

Konteks Hari Ini: {$today}
Daftar PIC Tim ({$context['team_name']}):
{$memberLines}

Standar Produk: {$products}
Standar Alasan Return: {$reasons}
Standar Status Return (key): {$statuses}

Format JSON wajib:
{
  "returns": [
    {
      "order_ref": "string|null (misal TRD2026112411904)",
      "tracking_number": "string|null (nomor resi ekspedisi)",
      "order_date": "YYYY-MM-DD|null",
      "return_reported_date": "YYYY-MM-DD (default {$today} jika tidak ada)",
      "customer_name": "string",
      "product_label": "string (utamakan salah satu Standar Produk)",
      "whole_boxes": 1,
      "sachets": 0,
      "pic_name": "string (nama PIC yang paling cocok)",
      "division": "Advertiser|Customer Service|Junior Dealer|Content Creator|Lainnya",
      "closing_type": "O|F|R|F_DB|R_DB",
      "shipping_cost": 0,
      "return_shipping_cost": 0,
      "return_reason": "string (utamakan salah satu Standar Alasan Return)",
      "return_status": "string (salah satu key Standar Status Return, default proses_dikembalikan)",
      "notes": "string|null"
    }
  ]
}

Aturan:
1. Jika hanya disebut sachet (misal "5 sachet coffiy"), isi whole_boxes=0 dan sachets=5.
2. Jika ongkos balik tidak disebut terpisah tapi ongkos kirim ada, isi return_shipping_cost sama dengan shipping_cost.
3. Konversi nominal IDR ("63rb" -> 63000, "Rp 125.000" -> 125000).
4. Jawab hanya JSON valid.
PROMPT;
    }

    protected function stripUtf8Bom(string $text): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
    }
}
