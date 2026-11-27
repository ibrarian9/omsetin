<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\Courier;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\Team;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

class NineRouterOrderParserService
{
    public const CURATED_ANTIGRAVITY_MODELS = [
        ['id' => 'ag/gemini-2.5-flash', 'label' => 'Antigravity • Gemini 2.5 Flash (Cepat & Hemat)', 'is_antigravity' => true],
        ['id' => 'ag/gemini-2.5-pro', 'label' => 'Antigravity • Gemini 2.5 Pro (Akurat)', 'is_antigravity' => true],
        ['id' => 'ag/gemini-3-flash', 'label' => 'Antigravity • Gemini 3 Flash', 'is_antigravity' => true],
        ['id' => 'ag/gemini-3-pro-high', 'label' => 'Antigravity • Gemini 3 Pro High', 'is_antigravity' => true],
        ['id' => 'ag/claude-sonnet-4-5', 'label' => 'Antigravity • Claude Sonnet 4.5', 'is_antigravity' => true],
        ['id' => 'ag/claude-sonnet-4-5-thinking', 'label' => 'Antigravity • Claude Sonnet 4.5 Thinking', 'is_antigravity' => true],
        ['id' => 'antigravity/gemini-pro-agent', 'label' => 'Antigravity • Gemini Pro Agent', 'is_antigravity' => true],
    ];

    /**
     * Normalize 9Router OpenAI-compatible base URL so both root domain and /v1 paths work cleanly.
     */
    public function normalizeBaseUrl(?string $baseUrl): string
    {
        $url = trim((string) ($baseUrl ?: 'https://herbalcarebytasya.my.id/v1'));
        $url = rtrim($url, '/');
        $url = preg_replace('#/(chat/completions|models)$#i', '', $url) ?? $url;
        $url = rtrim($url, '/');

        if (!preg_match('#/v\d+$#i', $url)) {
            $url .= '/v1';
        }

        return $url;
    }

    /**
     * Fetch live model list from 9Router GET /v1/models (prioritizing Antigravity IDE models).
     */
    public function fetchModels(?string $baseUrlOverride = null, ?string $apiKeyOverride = null): array
    {
        $config = AiSetting::resolvedConfig();
        $baseUrl = $this->normalizeBaseUrl($baseUrlOverride ?: $config['base_url']);
        $apiKey = $apiKeyOverride !== null && $apiKeyOverride !== '' ? $apiKeyOverride : ($config['api_key'] ?? '');

        try {
            $request = Http::timeout(15)->acceptJson();
            if (!empty($apiKey)) {
                $request = $request->withToken($apiKey);
            }

            $response = $request->get("{$baseUrl}/models");

            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'base_url' => $baseUrl,
                    'models' => [],
                    'error' => "9Router merespons HTTP {$response->status()}: " . mb_substr($response->body(), 0, 220),
                ];
            }

            $json = $response->json();
            $rawList = $json['data'] ?? (is_array($json) && array_is_list($json) ? $json : []);

            $models = collect($rawList)
                ->map(function ($item) {
                    $id = is_array($item) ? ($item['id'] ?? ($item['name'] ?? '')) : (string) $item;
                    $ownedBy = is_array($item) ? (string) ($item['owned_by'] ?? ($item['provider'] ?? '')) : '';
                    $isAntigravity = $this->isAntigravityModel($id, $ownedBy);

                    return [
                        'id' => $id,
                        'label' => $id,
                        'owned_by' => $ownedBy,
                        'is_antigravity' => $isAntigravity,
                    ];
                })
                ->filter(fn ($m) => !empty($m['id']))
                ->unique('id')
                ->sortByDesc('is_antigravity')
                ->values()
                ->all();

            return [
                'ok' => true,
                'base_url' => $baseUrl,
                'models' => $models,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'base_url' => $baseUrl,
                'models' => [],
                'error' => 'Gagal menghubungi 9Router: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Parse raw WhatsApp / CS order text via 9Router AI (with deterministic fallback if AI fails or local mode is requested).
     */
    public function parseOrdersText(string $rawText, array $options = []): array
    {
        $config = AiSetting::resolvedConfig();
        $mode = $options['mode'] ?? 'ai';
        $model = trim((string) ($options['model'] ?? '')) ?: $config['default_model'];
        $baseUrl = $this->normalizeBaseUrl($options['base_url'] ?? $config['base_url']);
        $apiKey = !empty($options['api_key']) ? (string) $options['api_key'] : (string) ($config['api_key'] ?? '');
        $defaultTeamId = !empty($options['team_id']) ? (int) $options['team_id'] : null;
        $defaultCsUserId = !empty($options['default_cs_user_id']) ? (int) $options['default_cs_user_id'] : null;

        $context = $this->loadCatalogContext($defaultTeamId, $defaultCsUserId);
        $deterministicOrders = $this->parseDeterministicBlocks($rawText, $context);

        if ($mode === 'local') {
            return [
                'ok' => true,
                'source' => 'local_parser',
                'used_fallback' => false,
                'model_used' => 'Parser Lokal (Tanpa AI)',
                'base_url' => $baseUrl,
                'ai_error' => null,
                'orders' => $deterministicOrders,
                'raw_ai_response' => null,
            ];
        }

        try {
            $request = Http::timeout((int) ($config['timeout'] ?? 45))
                ->acceptJson()
                ->asJson();

            if (!empty($apiKey)) {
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
                        'content' => "Ekstrak semua data order dari teks CS berikut ke JSON sesuai skema:\n\n" . trim($rawText),
                    ],
                ],
            ]);

            if (!$response->successful()) {
                $errorBody = trim(mb_substr($response->body(), 0, 260));
                return [
                    'ok' => false,
                    'source' => 'local_fallback',
                    'used_fallback' => true,
                    'model_used' => $model,
                    'base_url' => $baseUrl,
                    'ai_error' => "9Router HTTP {$response->status()}" . ($errorBody ? ": {$errorBody}" : ''),
                    'orders' => $deterministicOrders,
                    'raw_ai_response' => null,
                ];
            }

            $payload = $response->json();
            $content = $this->extractAssistantText($payload);
            $decoded = $this->decodeJsonFromLlm($content);

            if ($decoded === null) {
                return [
                    'ok' => false,
                    'source' => 'local_fallback',
                    'used_fallback' => true,
                    'model_used' => $model,
                    'base_url' => $baseUrl,
                    'ai_error' => 'Respons AI dari 9Router bukan JSON valid.',
                    'orders' => $deterministicOrders,
                    'raw_ai_response' => mb_substr($content, 0, 600),
                ];
            }

            $rawOrders = $decoded['orders'] ?? (array_is_list($decoded) ? $decoded : [$decoded]);
            $normalizedOrders = [];

            foreach ($rawOrders as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $baseline = $deterministicOrders[$idx] ?? ($deterministicOrders[0] ?? []);
                $normalizedOrders[] = $this->normalizeAndResolveOrder($item, $baseline, $context);
            }

            if (empty($normalizedOrders)) {
                $normalizedOrders = $deterministicOrders;
            }

            return [
                'ok' => true,
                'source' => '9router_ai',
                'used_fallback' => false,
                'model_used' => $payload['model'] ?? $model,
                'base_url' => $baseUrl,
                'ai_error' => null,
                'orders' => $normalizedOrders,
                'raw_ai_response' => $content,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'source' => 'local_fallback',
                'used_fallback' => true,
                'model_used' => $model,
                'base_url' => $baseUrl,
                'ai_error' => 'Koneksi ke 9Router gagal: ' . $e->getMessage(),
                'orders' => $deterministicOrders,
                'raw_ai_response' => null,
            ];
        }
    }

    protected function isAntigravityModel(string $id, string $ownedBy = ''): bool
    {
        $haystack = strtolower($id . ' ' . $ownedBy);
        return str_starts_with($haystack, 'ag/')
            || str_starts_with($haystack, 'agy/')
            || str_contains($haystack, 'antigravity')
            || str_contains($haystack, 'gemini')
            || str_contains($haystack, 'claude');
    }

    protected function loadCatalogContext(?int $defaultTeamId, ?int $defaultCsUserId): array
    {
        $teams = Team::where('is_active', true)->with('activeMembers')->get();
        $activeTeam = ($defaultTeamId ? $teams->firstWhere('id', $defaultTeamId) : null)
            ?? $teams->firstWhere('code', 'TIM-AZIZ')
            ?? $teams->first();

        $bundles = ProductBundle::where('is_active', true)->orderBy('id')->get();
        $couriers = Courier::where('is_active', true)->get();
        $paymentMethods = PaymentMethod::all();

        return [
            'teams' => $teams,
            'active_team' => $activeTeam,
            'default_cs_user_id' => $defaultCsUserId,
            'bundles' => $bundles,
            'couriers' => $couriers,
            'payment_methods' => $paymentMethods,
        ];
    }

    protected function buildSystemPrompt(array $context): string
    {
        $bundleList = $context['bundles']->map(fn ($b) => "{$b->id}:{$b->name}|Rp" . (int) $b->selling_price)->implode("\n");
        $courierList = $context['couriers']->map(fn ($c) => "{$c->id}:{$c->code} ({$c->name})")->implode(', ');
        $paymentList = $context['payment_methods']->map(fn ($p) => "{$p->id}:{$p->code} ({$p->name})")->implode(', ');
        $memberList = ($context['active_team']?->activeMembers ?? collect())->map(function ($m) {
            $roles = [];
            if ($m->pivot?->team_role === 'leader') $roles[] = 'KETUA_TIM';
            if ($m->pivot?->is_advertiser) $roles[] = 'ADVERTISER';
            if ($m->pivot?->is_cs || $m->pivot?->team_role === 'cs') $roles[] = 'CS';
            $aliases = is_array($m->aliases_json) ? implode(',', $m->aliases_json) : '';
            return "{$m->id}:{$m->name} [code={$m->cs_code}; roles=" . implode('+', $roles) . ($aliases ? "; alias={$aliases}" : '') . ']';
        })->implode("\n");

        return <<<PROMPT
Kamu adalah AI Order Parser untuk sistem Omsetin (omsetin.my.id). Tugasmu mengekstrak data closing chat WhatsApp CS menjadi JSON valid SAJA tanpa penjelasan tambahan.

PENTING: Format chat CS sering memiliki beberapa pola berikut:
- Header tim/advertiser: contoh "INPUT KE ID AZIZ" -> advertiser adalah AZIZ.
- Label "Transfer bank : COD" artinya metode pembayaran adalah COD (bukan transfer!). Jika nilainya BCA/BRI/Mandiri/TF/Transfer maka TRANSFER.
- Baris seperti "J&T EXPRESS COD FREE ONGKIR Rp57.000" -> ekspedisi J&T Express, metode COD, shipping_cost = 57000 (biaya ongkir riil ekspedisi walaupun free ongkir ke pembeli).
- Catatan antar di tengah blok alamat (misal "TELEPON DULU SEBELUM DI ANTAR") -> masukkan ke shipping_notes.
- Baris "(O) 9319" -> closing_type = "O", lead_source_code = "9319". Tipe closing valid: "O", "F", "R", "F_DB", "R_DB".
- Tanggal Indonesia seperti "25 November 2026" -> format YYYY-MM-DD ("2026-11-25").
- Teks bisa berisi 1 order atau beberapa order sekaligus.

Daftar Paket Produk (id:nama|harga):
{$bundleList}

Daftar Ekspedisi: {$courierList}
Daftar Pembayaran: {$paymentList}
Daftar Anggota Tim Aktif:
{$memberList}

Kembalikan HANYA object JSON dengan struktur persis berikut:
{
  "orders": [
    {
      "advertiser_hint": "string atau null",
      "cs_hint": "string nama CS / Tanya ... atau null",
      "closing_type": "O|F|R|F_DB|R_DB",
      "lead_source_code": "string atau null",
      "order_date": "YYYY-MM-DD",
      "customer_name": "string",
      "customer_age": 45,
      "customer_phone": "string angka",
      "customer_address": "string jalan/RT/RW",
      "customer_subdistrict": "string kecamatan atau null",
      "customer_city": "string kota/kabupaten atau null",
      "customer_province": "string provinsi atau null",
      "customer_postal_code": "string kode pos atau null",
      "shipping_notes": "string catatan kirim/telepon sebelum diantar atau null",
      "product_text": "string nama pesanan asli dari teks",
      "product_bundle_id": number_or_null,
      "courier_text": "string nama ekspedisi dari teks",
      "courier_id": number_or_null,
      "payment_text": "COD|TRANSFER|CC|TIKTOK",
      "payment_method_id": number_or_null,
      "shipping_cost": 57000,
      "total_price_text": 659000
    }
  ]
}
PROMPT;
    }

    protected function extractAssistantText(array $payload): string
    {
        $content = $payload['choices'][0]['message']['content'] ?? '';
        if (is_array($content)) {
            return collect($content)->map(fn ($part) => is_array($part) ? ($part['text'] ?? '') : (string) $part)->implode("\n");
        }
        return (string) $content;
    }

    protected function decodeJsonFromLlm(string $raw): ?array
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }

        // Strip markdown code fences if present
        $clean = preg_replace('/^```(?:json)?\s*/i', '', $clean) ?? $clean;
        $clean = preg_replace('/\s*```$/', '', $clean) ?? $clean;
        $clean = trim($clean);

        $decoded = json_decode($clean, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        // Fallback: extract first JSON object or array span
        if (preg_match('/(\{[\s\S]*\}|\[[\s\S]*\])/', $clean, $m)) {
            $decoded = json_decode($m[1], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * Split multiple WhatsApp closing blocks and extract fields deterministically.
     */
    public function parseDeterministicBlocks(string $rawText, ?array $context = null): array
    {
        $context ??= $this->loadCatalogContext(null, null);
        $trimmed = trim($rawText);
        if ($trimmed === '') {
            return [];
        }

        // Split by separator lines (---, ===) or repeated "INPUT KE ID" headers
        $chunks = preg_split('/(?=(?:^|\R)\s*INPUT\s+KE\s+ID\b)|\R\s*(?:={3,}|-{3,})\s*\R/iu', $trimmed);
        $chunks = array_values(array_filter(array_map('trim', $chunks ?: [])));

        if (count($chunks) <= 1) {
            // Also handle repeated "✨Nama :" without header
            $byName = preg_split('/(?=(?:^|\R)\s*[^\w\r\n]*Nama\s*:)/iu', $trimmed);
            $byName = array_values(array_filter(array_map('trim', $byName ?: []), fn ($c) => preg_match('/Nama\s*:/i', $c)));
            if (count($byName) > 1) {
                $chunks = $byName;
            }
        }

        if (empty($chunks)) {
            $chunks = [$trimmed];
        }

        return array_values(array_map(fn ($chunk) => $this->parseSingleChunkDeterministic($chunk, $context), $chunks));
    }

    protected function parseSingleChunkDeterministic(string $text, array $context): array
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $advertiserHint = '';
        $name = '';
        $age = null;
        $address = '';
        $subdistrict = '';
        $city = '';
        $province = '';
        $postalCode = '';
        $phone = '';
        $paymentHint = '';
        $productHint = '';
        $courierHint = '';
        $shippingCost = 0.0;
        $totalPrice = 0.0;
        $shippingNotes = [];
        $csHints = [];
        $closingType = 'O';
        $leadCode = '';
        $orderDate = now()->toDateString();

        $knownLabels = 'Nama|Usia|Umur|Alamat\s*lengkap|Alamat|Kecamatan|Kec|Kabupaten\s*\/?\s*Kota|Kabupaten|Kota|Provinsi|Kode\s*Pos|No\.?\s*HP|No\.?\s*WA|Nomor\s*HP|Telp|Telepon|Transfer\s*bank|Pembayaran|Metode\s*Bayar|Metode\s*Pembayaran|Pesanan|Orderan|Order|Paket|Ekspedisi|Kurir|Ongkir|Total';

        $lastField = '';

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            // Strip leading decorative emojis/symbols (keep letters/digits/parentheses)
            $cleanLine = preg_replace('/^[\p{So}\p{Cs}\x{FE0E}\x{FE0F}\x{200D}\s•*\-]+/u', '', $line) ?? $line;
            $cleanLine = trim($cleanLine);

            // Header: INPUT KE ID AZIZ
            if (preg_match('/^INPUT\s+KE\s+(?:ID\s+)?(.+)$/iu', $cleanLine, $m)) {
                $advertiserHint = trim($m[1]);
                $lastField = '';
                continue;
            }

            // Closing type + lead ID: (O) 9319 / (F DB) 1234 / (R)
            if (preg_match('/^\(([OFR](?:[\s_]*DB)?)\)\s*(.*)$/iu', $cleanLine, $m)) {
                $normalizedClosing = strtoupper(preg_replace('/\s+/', '_', trim($m[1])));
                if (in_array($normalizedClosing, ['O', 'F', 'R', 'F_DB', 'R_DB'], true)) {
                    $closingType = $normalizedClosing;
                }
                if (trim($m[2]) !== '') {
                    $leadCode = trim($m[2]);
                }
                $lastField = '';
                continue;
            }

            // Date line: 25 November 2026 or 25/11/2026 or 2026-11-25
            if ($parsedDate = $this->parseIndonesianDate($cleanLine)) {
                $orderDate = $parsedDate;
                $lastField = '';
                continue;
            }

            // Total line: Total Rp659.000
            if (preg_match('/^Total(?:\s+Bayar|\s+Order)?\s*:?\s*(?:Rp\.?\s*)?([\d.,]+)/iu', $cleanLine, $m)) {
                $totalPrice = $this->parseIndonesianMoney($m[1]);
                $lastField = '';
                continue;
            }

            // Key : Value lines (evaluate BEFORE freeform courier lines so "Kode Pos" isn't confused with "POS")
            if (preg_match("/^({$knownLabels})\s*:\s*(.*)$/iu", $cleanLine, $m)) {
                $key = strtolower(preg_replace('/\s+/', ' ', trim($m[1])));
                $val = trim($m[2]);
                // Strip trailing decorative emojis on product/text values
                $valClean = trim(preg_replace('/[\p{So}\p{Cs}\x{FE0E}\x{FE0F}\x{200D}]+$/u', '', $val) ?? $val);

                if (str_contains($key, 'nama')) {
                    $name = $valClean;
                    $lastField = 'name';
                } elseif (str_contains($key, 'usia') || str_contains($key, 'umur')) {
                    if (preg_match('/(\d+)/', $valClean, $am)) {
                        $age = (int) $am[1];
                    }
                    $lastField = 'age';
                } elseif (str_contains($key, 'alamat')) {
                    $address = $valClean;
                    $lastField = 'address';
                } elseif ($key === 'kecamatan' || $key === 'kec') {
                    $subdistrict = $valClean;
                    $lastField = 'subdistrict';
                } elseif (str_contains($key, 'kabupaten') || str_contains($key, 'kota')) {
                    $city = $valClean;
                    $lastField = 'city';
                } elseif (str_contains($key, 'provinsi')) {
                    $province = $valClean;
                    $lastField = 'province';
                } elseif (str_contains($key, 'kode pos')) {
                    $postalCode = preg_replace('/[^0-9]/', '', $valClean);
                    $lastField = 'postal_code';
                } elseif (str_contains($key, 'hp') || str_contains($key, 'wa') || str_contains($key, 'tel')) {
                    $phone = preg_replace('/[^0-9+]/', '', $valClean);
                    $lastField = 'phone';
                } elseif (str_contains($key, 'transfer') || str_contains($key, 'bayar') || str_contains($key, 'pembayaran')) {
                    $paymentHint = $valClean;
                    $lastField = 'payment';
                } elseif (str_contains($key, 'pesanan') || str_contains($key, 'order') || str_contains($key, 'paket')) {
                    $productHint = $valClean;
                    $lastField = 'product';
                } elseif (str_contains($key, 'ekspedisi') || str_contains($key, 'kurir')) {
                    $courierHint = $valClean;
                    if (preg_match('/\b(COD|TRANSFER|MANUAL|TF|CC|TIKTOK)\b/iu', $valClean, $pm)) {
                        $paymentHint = strtoupper($pm[1]);
                    }
                    if (preg_match('/(?:ONGKIR|RP\.?)\s*:?\s*Rp?\.?\s*([\d.,]+)/iu', $valClean, $om)) {
                        $shippingCost = $this->parseIndonesianMoney($om[1]);
                    }
                    $lastField = 'courier';
                } elseif (str_contains($key, 'ongkir')) {
                    $shippingCost = $this->parseIndonesianMoney($valClean);
                    $lastField = 'shipping';
                }
                continue;
            }

            // Courier + COD/TF + Shipping line: J&T EXPRESS COD FREE ONGKIR Rp57.000
            if (preg_match('/\b(J&T|JNT|JNE|SICEPAT|NINJA|LION|SPX|SHOPEE|ANTERAJA|ID\s*EXPRESS|POS\s+INDONESIA|PT\s+POS)\b/iu', $cleanLine)) {
                $courierHint = $cleanLine;
                if (preg_match('/\b(COD|TRANSFER|MANUAL|TF|CC|TIKTOK)\b/iu', $cleanLine, $pm)) {
                    $paymentHint = strtoupper($pm[1]);
                }
                if (preg_match('/(?:ONGKIR|RP\.?)\s*:?\s*Rp?\.?\s*([\d.,]+)/iu', $cleanLine, $om)) {
                    $shippingCost = $this->parseIndonesianMoney($om[1]);
                } elseif (preg_match('/Rp\.?\s*([\d.,]+)/iu', $cleanLine, $om)) {
                    $shippingCost = $this->parseIndonesianMoney($om[1]);
                }
                $lastField = '';
                continue;
            }

            // Unlabeled instruction / notes or CS lines (e.g. "TELEPON DULU SEBELUM DI ANTAR", "Tanya Deva", "Ibra")
            if ($lastField === 'address') {
                // Lines right under Alamat (e.g. TELEPON DULU SEBELUM DI ANTAR) become shipping note
                $shippingNotes[] = $cleanLine;
                continue;
            }

            if (preg_match('/^tanya\s+(.+)$/iu', $cleanLine, $tm)) {
                $csHints[] = trim($tm[1]);
                $csHints[] = $cleanLine;
            } elseif (strlen($cleanLine) <= 45 && !preg_match('/\d{4,}/', $cleanLine)) {
                $csHints[] = $cleanLine;
            } else {
                $shippingNotes[] = $cleanLine;
            }
        }

        $rawItem = [
            'advertiser_hint' => $advertiserHint ?: null,
            'cs_hint' => !empty($csHints) ? implode(' | ', array_unique($csHints)) : null,
            'closing_type' => $closingType,
            'lead_source_code' => $leadCode ?: null,
            'order_date' => $orderDate,
            'customer_name' => $name,
            'customer_age' => $age,
            'customer_phone' => $phone,
            'customer_address' => $address,
            'customer_subdistrict' => $subdistrict ?: null,
            'customer_city' => $city ?: null,
            'customer_province' => $province ?: null,
            'customer_postal_code' => $postalCode ?: null,
            'shipping_notes' => !empty($shippingNotes) ? implode(' | ', $shippingNotes) : null,
            'product_text' => $productHint,
            'courier_text' => $courierHint,
            'payment_text' => $paymentHint,
            'shipping_cost' => $shippingCost,
            'total_price_text' => $totalPrice,
        ];

        return $this->normalizeAndResolveOrder($rawItem, [], $context);
    }

    /**
     * Resolve raw AI/regex fields against database records (Teams, Advertisers, CS, Bundles, Couriers, PaymentMethods).
     */
    protected function normalizeAndResolveOrder(array $item, array $fallbackBaseline, array $context): array
    {
        $team = $context['active_team'];
        $teamId = $team?->id ?? ($context['teams']->first()?->id ?? 1);

        $advHint = (string) ($item['advertiser_hint'] ?? ($fallbackBaseline['advertiser_hint'] ?? ''));
        $csHint = (string) ($item['cs_hint'] ?? ($fallbackBaseline['cs_hint'] ?? ''));
        $productText = (string) ($item['product_text'] ?? ($fallbackBaseline['product_text'] ?? ''));
        $courierText = (string) ($item['courier_text'] ?? ($fallbackBaseline['courier_text'] ?? ''));
        $paymentText = (string) ($item['payment_text'] ?? ($fallbackBaseline['payment_text'] ?? ''));

        $advertiserId = $this->matchAdvertiserId($advHint, $team);
        $csId = $this->matchCsId($csHint, $team, $advertiserId, $context['default_cs_user_id'] ?? null);

        $bundle = (!empty($item['product_bundle_id']) ? $context['bundles']->firstWhere('id', (int) $item['product_bundle_id']) : null)
            ?? $this->matchBundle($productText, $context['bundles'])
            ?? $context['bundles']->first();

        $courier = (!empty($item['courier_id']) ? $context['couriers']->firstWhere('id', (int) $item['courier_id']) : null)
            ?? $this->matchCourier($courierText, $context['couriers'])
            ?? $context['couriers']->first();

        $payment = (!empty($item['payment_method_id']) ? $context['payment_methods']->firstWhere('id', (int) $item['payment_method_id']) : null)
            ?? $this->matchPaymentMethod($paymentText ?: $courierText, $context['payment_methods'])
            ?? $context['payment_methods']->firstWhere('code', 'COD')
            ?? $context['payment_methods']->first();

        $closingType = strtoupper(preg_replace('/\s+/', '_', trim((string) ($item['closing_type'] ?? ($fallbackBaseline['closing_type'] ?? 'O')))));
        if (!in_array($closingType, ['O', 'F', 'R', 'F_DB', 'R_DB'], true)) {
            $closingType = 'O';
        }

        $rawDate = (string) ($item['order_date'] ?? ($fallbackBaseline['order_date'] ?? ''));
        $resolvedDate = $this->parseIndonesianDate($rawDate) ?? (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDate) ? $rawDate : ($fallbackBaseline['order_date'] ?? now()->toDateString()));

        $shippingCost = is_numeric($item['shipping_cost'] ?? null)
            ? (float) $item['shipping_cost']
            : $this->parseIndonesianMoney((string) ($item['shipping_cost'] ?? ($fallbackBaseline['shipping_cost'] ?? 0)));

        $totalPriceText = is_numeric($item['total_price_text'] ?? null)
            ? (float) $item['total_price_text']
            : $this->parseIndonesianMoney((string) ($item['total_price_text'] ?? ($fallbackBaseline['total_price_text'] ?? 0)));

        $phone = preg_replace('/[^0-9+]/', '', (string) ($item['customer_phone'] ?? ($fallbackBaseline['customer_phone'] ?? '')));
        $ageRaw = $item['customer_age'] ?? ($fallbackBaseline['customer_age'] ?? null);
        $age = is_numeric($ageRaw) ? (int) $ageRaw : null;

        $leadCode = trim((string) ($item['lead_source_code'] ?? ($fallbackBaseline['lead_source_code'] ?? '')));
        if ($leadCode === '' && $advHint !== '') {
            $leadCode = 'ID-' . strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $advHint));
        }

        return [
            'team_id' => $teamId,
            'order_date' => $resolvedDate,
            'advertiser_user_id' => $advertiserId ?? '',
            'advertiser_hint' => $advHint,
            'cs_user_id' => $csId ?? '',
            'cs_hint' => $csHint,
            'closing_type' => $closingType,
            'lead_source_code' => $leadCode ?: 'IKLAN',
            'customer_name' => trim((string) ($item['customer_name'] ?? ($fallbackBaseline['customer_name'] ?? ''))),
            'customer_age' => $age,
            'customer_phone' => $phone,
            'customer_address' => trim((string) ($item['customer_address'] ?? ($fallbackBaseline['customer_address'] ?? ''))),
            'customer_subdistrict' => trim((string) ($item['customer_subdistrict'] ?? ($fallbackBaseline['customer_subdistrict'] ?? ''))),
            'customer_city' => trim((string) ($item['customer_city'] ?? ($fallbackBaseline['customer_city'] ?? ''))),
            'customer_province' => trim((string) ($item['customer_province'] ?? ($fallbackBaseline['customer_province'] ?? ''))),
            'customer_postal_code' => preg_replace('/[^0-9]/', '', (string) ($item['customer_postal_code'] ?? ($fallbackBaseline['customer_postal_code'] ?? ''))),
            'shipping_notes' => trim((string) ($item['shipping_notes'] ?? ($fallbackBaseline['shipping_notes'] ?? ''))),
            'product_bundle_id' => $bundle?->id ?? '',
            'product_text' => $productText,
            'courier_id' => $courier?->id ?? '',
            'courier_text' => $courierText,
            'payment_method_id' => $payment?->id ?? '',
            'payment_text' => $paymentText,
            'shipping_cost' => $shippingCost,
            'promo_other_cost' => 0,
            'shipping_status' => 'dalam_proses',
            'tracking_number' => '',
            'total_price_text' => $totalPriceText,
        ];
    }

    protected function matchAdvertiserId(string $hint, ?Team $team): ?int
    {
        if (!$team || trim($hint) === '') {
            return null;
        }

        $needle = strtolower(trim($hint));
        $advertisers = $team->activeMembers->filter(
            fn ($m) => $m->pivot?->is_advertiser || in_array($m->pivot?->team_role, ['advertiser', 'leader'], true)
        );

        foreach ($advertisers as $adv) {
            $candidates = array_filter(array_merge(
                [$adv->name, $adv->cs_code],
                is_array($adv->aliases_json) ? $adv->aliases_json : []
            ));

            foreach ($candidates as $cand) {
                $candLower = strtolower(trim((string) $cand));
                if ($candLower !== '' && ($needle === $candLower || str_contains($needle, $candLower) || str_contains($candLower, $needle))) {
                    return (int) $adv->id;
                }
            }
        }

        return null;
    }

    protected function matchCsId(string $hint, ?Team $team, ?int $matchedAdvertiserId, ?int $fallbackCsId): ?int
    {
        if (!$team) {
            return $fallbackCsId;
        }

        $members = $team->activeMembers;

        // If the matched advertiser is self_cs, prefer them when no explicit different CS matched
        if (trim($hint) !== '') {
            $parts = array_filter(array_map('trim', explode('|', strtolower($hint))));
            $csCandidates = $members->filter(fn ($m) => $m->pivot?->is_cs || $m->pivot?->team_role === 'cs');
            foreach ($csCandidates as $cs) {
                $names = array_filter(array_merge(
                    [$cs->name, $cs->cs_code],
                    is_array($cs->aliases_json) ? $cs->aliases_json : []
                ));
                foreach ($parts as $part) {
                    $cleanPart = preg_replace('/^tanya\s+/i', '', $part) ?? $part;
                    foreach ($names as $n) {
                        $nl = strtolower(trim((string) $n));
                        if ($nl !== '' && ($cleanPart === $nl || str_contains($cleanPart, $nl) || str_contains($part, $nl))) {
                            return (int) $cs->id;
                        }
                    }
                }
            }
        }

        if ($matchedAdvertiserId) {
            $adv = $members->firstWhere('id', $matchedAdvertiserId);
            if ($adv && ($adv->pivot?->handling_mode === 'self_cs' || $adv->pivot?->is_cs)) {
                return (int) $adv->id;
            }
        }

        return $fallbackCsId;
    }

    protected function matchBundle(string $text, $bundles): ?ProductBundle
    {
        $clean = strtolower(trim(preg_replace('/[^\p{L}\p{N}\s+]/u', ' ', $text) ?? $text));
        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;
        if ($clean === '') {
            return null;
        }

        // Normalize shorthand ("1 sc coffiy", "1 box coffiy", etc.)
        $cleanNorm = str_replace(['sachet', 'btl', 'botol'], ['sc', 'botol', 'botol'], $clean);

        $best = null;
        $bestScore = -1;

        foreach ($bundles as $b) {
            $bName = strtolower(trim(preg_replace('/\s+/', ' ', (string) $b->name)));
            $bCode = strtolower(str_replace('-', ' ', (string) $b->code));

            if ($clean === $bName || $clean === $bCode) {
                return $b;
            }

            $score = 0;
            if (str_contains($clean, $bName) || str_contains($bName, $clean)) {
                $score += 80;
            }
            if (str_contains($cleanNorm, $bName)) {
                $score += 75;
            }

            // Token overlap scoring
            $tokensA = array_unique(array_filter(explode(' ', $cleanNorm)));
            $tokensB = array_unique(array_filter(explode(' ', $bName)));
            $common = count(array_intersect($tokensA, $tokensB));
            $score += ($common * 15) - abs(count($tokensA) - count($tokensB)) * 3;

            // Slight penalty for discount bundles unless text explicitly mentions "disc"
            if (str_contains($bName, 'disc') && !str_contains($clean, 'disc')) {
                $score -= 25;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $b;
            }
        }

        return $bestScore >= 20 ? $best : null;
    }

    protected function matchCourier(string $text, $couriers): ?Courier
    {
        $u = strtoupper($text);
        $codeHint = null;

        if (str_contains($u, 'J&T') || str_contains($u, 'JNT') || str_contains($u, 'J AND T')) {
            $codeHint = 'jnt';
        } elseif (str_contains($u, 'JNE')) {
            $codeHint = 'jne';
        } elseif (str_contains($u, 'SICEPAT')) {
            $codeHint = 'sicepat';
        } elseif (str_contains($u, 'LION')) {
            $codeHint = 'lion';
        } elseif (str_contains($u, 'NINJA')) {
            $codeHint = 'ninja';
        } elseif (str_contains($u, 'SPX') || str_contains($u, 'SHOPEE')) {
            $codeHint = 'spx';
        } elseif (str_contains($u, 'GOSEND') || str_contains($u, 'SAMEDAY') || str_contains($u, 'INSTANT')) {
            $codeHint = 'sameday';
        }

        if ($codeHint) {
            $found = $couriers->first(fn ($c) => strtolower((string) $c->code) === $codeHint);
            if ($found) {
                return $found;
            }
        }

        foreach ($couriers as $c) {
            if ($u !== '' && (str_contains($u, strtoupper($c->code)) || str_contains($u, strtoupper($c->name)))) {
                return $c;
            }
        }

        return null;
    }

    protected function matchPaymentMethod(string $text, $paymentMethods): ?PaymentMethod
    {
        $u = strtoupper(trim($text));
        $targetCode = null;

        if (str_contains($u, 'COD') || str_contains($u, 'BAYAR DITEMPAT') || str_contains($u, 'CASH ON DELIVERY')) {
            $targetCode = 'COD';
        } elseif (preg_match('/\b(TRANSFER|TF|BCA|BRI|BNI|MANDIRI|BSI|BANK)\b/i', $u)) {
            $targetCode = 'TRANSFER';
        } elseif (preg_match('/\b(CC|KARTU KREDIT|CREDIT CARD)\b/i', $u)) {
            $targetCode = 'CC';
        } elseif (str_contains($u, 'TIKTOK')) {
            $targetCode = 'TIKTOK';
        }

        if ($targetCode) {
            return $paymentMethods->first(fn ($p) => strtoupper((string) $p->code) === $targetCode);
        }

        return null;
    }

    public function parseIndonesianMoney(string $raw): float
    {
        $digits = preg_replace('/[^0-9]/', '', $raw);
        return $digits !== '' ? (float) $digits : 0.0;
    }

    public function parseIndonesianDate(string $raw): ?string
    {
        $clean = trim($raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            return $clean;
        }

        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $clean, $m)) {
            try {
                return Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1])->toDateString();
            } catch (Throwable) {
                return null;
            }
        }

        $months = [
            'januari' => 1, 'jan' => 1, 'january' => 1,
            'februari' => 2, 'feb' => 2, 'pebruari' => 2, 'february' => 2,
            'maret' => 3, 'mar' => 3, 'march' => 3,
            'april' => 4, 'apr' => 4,
            'mei' => 5, 'may' => 5,
            'juni' => 6, 'jun' => 6, 'june' => 6,
            'juli' => 7, 'jul' => 7, 'july' => 7,
            'agustus' => 8, 'agu' => 8, 'agt' => 8, 'aug' => 8, 'august' => 8,
            'september' => 9, 'sep' => 9, 'sept' => 9,
            'oktober' => 10, 'okt' => 10, 'oct' => 10, 'october' => 10,
            'november' => 11, 'nov' => 11, 'nop' => 11, 'nopember' => 11,
            'desember' => 12, 'des' => 12, 'dec' => 12, 'december' => 12,
        ];

        if (preg_match('/^(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})$/i', $clean, $m)) {
            $monthNum = $months[strtolower($m[2])] ?? null;
            if ($monthNum) {
                try {
                    return Carbon::createFromDate((int) $m[3], $monthNum, (int) $m[1])->toDateString();
                } catch (Throwable) {
                    return null;
                }
            }
        }

        return null;
    }
}
