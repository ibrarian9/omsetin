<?php

namespace App\Services;

use App\Models\AdDailyMetric;
use App\Models\AdPlatform;
use App\Models\AiSetting;
use App\Models\Team;
use App\Services\Concerns\InteractsWithNineRouter;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Parses WhatsApp / chat ad spend & lead reports into structured batch AdDailyMetric drafts
 * via either instant deterministic extraction or 9Router AI.
 */
class NineRouterAdSpendParserService
{
    use InteractsWithNineRouter;

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function parseSpendText(string $rawText, array $options = []): array
    {
        $config = AiSetting::resolvedConfig();
        $mode = $options['mode'] ?? 'ai';
        $model = trim((string) ($options['model'] ?? '')) ?: $config['default_model'];
        $baseUrl = $this->normalizeBaseUrl($options['base_url'] ?? $config['base_url']);
        $apiKey = !empty($options['api_key']) ? (string) $options['api_key'] : (string) ($config['api_key'] ?? '');

        $context = $this->loadContext($options);
        $deterministicEntries = $this->parseDeterministicBlocks($rawText, $context);

        if ($mode === 'local') {
            return [
                'ok' => true,
                'source' => 'local_parser',
                'used_fallback' => false,
                'model_used' => 'Parser Lokal (Tanpa AI)',
                'base_url' => $baseUrl,
                'ai_error' => null,
                'entries' => $this->annotateExistingConflicts($deterministicEntries),
                'raw_ai_response' => null,
            ];
        }

        try {
            $request = Http::timeout((int) ($config['timeout'] ?? 45))
                ->withOptions(['allow_redirects' => false])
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
                        'content' => "Ekstrak seluruh data spend iklan & chat harian dari laporan berikut ke JSON sesuai skema:\n\n" . trim($rawText),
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
                    'entries' => $this->annotateExistingConflicts($deterministicEntries),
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
                    'entries' => $this->annotateExistingConflicts($deterministicEntries),
                    'raw_ai_response' => mb_substr($content, 0, 600),
                ];
            }

            $rawEntries = $decoded['entries'] ?? (array_is_list($decoded) ? $decoded : [$decoded]);
            $normalized = [];

            foreach ($rawEntries as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $baseline = $deterministicEntries[$idx] ?? ($deterministicEntries[0] ?? []);
                $row = $this->normalizeEntry($item, $baseline, $context);
                if ($row !== null) {
                    $normalized[] = $row;
                }
            }

            if (empty($normalized)) {
                $normalized = $deterministicEntries;
            }

            return [
                'ok' => true,
                'source' => '9router_ai',
                'used_fallback' => false,
                'model_used' => $payload['model'] ?? $model,
                'base_url' => $baseUrl,
                'ai_error' => null,
                'entries' => $this->annotateExistingConflicts($normalized),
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
                'entries' => $this->annotateExistingConflicts($deterministicEntries),
                'raw_ai_response' => null,
            ];
        }
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected function loadContext(array $options): array
    {
        $teams = Team::where('is_active', true)->with('activeMembers')->get();
        $defaultTeamId = !empty($options['team_id']) ? (int) $options['team_id'] : null;
        $activeTeam = ($defaultTeamId ? $teams->firstWhere('id', $defaultTeamId) : null)
            ?? $teams->firstWhere('code', 'TIM-AZIZ')
            ?? $teams->first();

        $platforms = AdPlatform::where('is_active', true)->orderBy('id')->get();
        $defaultPlatformId = !empty($options['default_ad_platform_id'])
            ? (int) $options['default_ad_platform_id']
            : ($platforms->first()?->id ?? null);

        $defaultAdvId = !empty($options['default_advertiser_user_id'])
            ? (int) $options['default_advertiser_user_id']
            : null;

        $defaultTaxPercent = array_key_exists('default_tax_percent', $options) && $options['default_tax_percent'] !== null
            ? (float) $options['default_tax_percent']
            : 1.00;

        $advertisers = ($activeTeam?->activeMembers ?? collect())
            ->filter(fn ($m) => $m->pivot?->is_advertiser || in_array($m->pivot?->team_role, ['advertiser', 'leader'], true))
            ->values();

        return [
            'teams' => $teams,
            'active_team' => $activeTeam,
            'platforms' => $platforms,
            'advertisers' => $advertisers,
            'default_ad_platform_id' => $defaultPlatformId,
            'default_advertiser_user_id' => $defaultAdvId,
            'default_tax_percent' => $defaultTaxPercent,
            'fallback_year' => (int) Carbon::now()->year,
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function buildSystemPrompt(array $context): string
    {
        $advList = $context['advertisers']->map(function ($m) {
            $aliases = is_array($m->aliases_json) ? implode(',', $m->aliases_json) : '';
            $role = $m->pivot?->team_role === 'leader' ? 'DEALER' : ($m->pivot?->is_junior_dealer ? 'JD' : 'ADV');
            return "{$m->id}:{$m->name} [code={$m->cs_code}; role={$role}" . ($aliases ? "; alias={$aliases}" : '') . ']';
        })->implode("\n");

        $platformList = $context['platforms']->map(fn ($p) => "{$p->id}:{$p->code} ({$p->name}, default PPN {$p->default_tax_percent}%)")->implode(', ');
        $fallbackYear = $context['fallback_year'];
        $defaultTax = $context['default_tax_percent'];

        return <<<PROMPT
Kamu adalah AI Ad Spend Parser untuk sistem Omsetin (omsetin.my.id). Tugasmu mengekstrak laporan harian spend iklan & total chat WhatsApp menjadi JSON valid SAJA tanpa markdown atau penjelasan tambahan.

ATURAN PARSING:
- Pesan sering diawali header seperti "Report iklan dan chat Aziz" -> artinya seluruh baris tanggal di bawahnya milik Advertiser Aziz sampai ada nama advertiser baru.
- Contoh tanggal: "1November 2026" (tanpa spasi), "2 November 2026", "02/11/2026", atau "1 Nov" (gunakan tahun default {$fallbackYear} bila tahun tidak ditulis). Format output wajib YYYY-MM-DD.
- Angka rupiah Indonesia memakai titik pemisah ribuan (mis. "1.477.480" -> 1477480). Keluarkan angka numerik murni untuk spend_before_tax.
- PPN default adalah {$defaultTax}% kecuali teks secara eksplisit menulis persentase PPN lain (mis. "PPN 0%" atau "tanpa pajak").
- Jika 1 pesan berisi beberapa tanggal sekaligus, keluarkan semua tanggal sebagai elemen terpisah di array "entries".

Daftar Advertiser Tim Aktif:
{$advList}

Daftar Platform Iklan: {$platformList}

Kembalikan HANYA objek JSON dengan skema persis berikut:
{
  "entries": [
    {
      "advertiser_hint": "string nama advertiser dari teks atau null",
      "advertiser_user_id": number_or_null,
      "metric_date": "YYYY-MM-DD",
      "platform_text": "string platform atau null",
      "ad_platform_id": number_or_null,
      "spend_before_tax": 1477480,
      "tax_percent": {$defaultTax},
      "total_chats": 15
    }
  ]
}
PROMPT;
    }

    /**
     * Deterministic WhatsApp / text parser supporting both multi-line labeled blocks and inline tables.
     *
     * @param array<string, mixed> $context
     * @return array<int, array<string, mixed>>
     */
    public function parseDeterministicBlocks(string $rawText, array $context): array
    {
        $lines = preg_split('/\R/u', $rawText) ?: [];
        $stickyAdvHint = '';
        $stickyPlatformHint = '';
        $entries = [];

        $current = null;
        $resetBlock = function () use (&$stickyAdvHint, &$stickyPlatformHint): array {
            return [
                'advertiser_hint' => $stickyAdvHint,
                'platform_text' => $stickyPlatformHint,
                'metric_date' => null,
                'spend_before_tax' => null,
                'tax_percent' => null,
                'total_chats' => null,
            ];
        };

        $flushBlock = function () use (&$current, &$entries, $context) {
            if ($current === null) {
                return;
            }
            if ($current['metric_date'] !== null && ($current['spend_before_tax'] !== null || $current['total_chats'] !== null)) {
                $normalized = $this->normalizeEntry($current, [], $context);
                if ($normalized !== null) {
                    $entries[] = $normalized;
                }
            }
            $current = null;
        };

        foreach ($lines as $rawLine) {
            $line = trim((string) preg_replace('/^[✨📌•\-\*\>\s]+/u', '', trim($rawLine)));
            if ($line === '') {
                continue;
            }

            // 1. Inline single-line summary check (e.g. "01/11/2026 | Aziz | 1.477.480 | 15")
            if ($inline = $this->tryParseInlineSummaryLine($line, $stickyAdvHint, $stickyPlatformHint, $context)) {
                $flushBlock();
                $entries[] = $inline;
                continue;
            }

            // 2. Check labeled key : value lines
            if (preg_match('/^([^:=]{2,40})\s*[:=]\s*(.+)$/u', $line, $kv)) {
                $key = strtolower(trim($kv[1]));
                $val = trim($kv[2]);

                if (preg_match('/\b(tanggal|tgl|date|hari)\b/i', $key)) {
                    $parsedDate = $this->extractDateFromFragment($val, $context['fallback_year']);
                    if ($parsedDate !== null) {
                        if ($current !== null && ($current['metric_date'] !== null || $current['spend_before_tax'] !== null || $current['total_chats'] !== null)) {
                            $flushBlock();
                        }
                        if ($current === null) {
                            $current = $resetBlock();
                        }
                        $current['metric_date'] = $parsedDate;
                        continue;
                    }
                }

                if (preg_match('/\b(spend|biaya|budget|keluar|iklan|ads|omset_iklan)\b/i', $key) && !preg_match('/\b(report|laporan|nama|adv|advertiser)\b/i', $key)) {
                    if ($current === null) {
                        $current = $resetBlock();
                    }
                    $current['spend_before_tax'] = $this->parseIndonesianMoney($val);
                    if (preg_match('/(\d+(?:[.,]\d+)?)\s*%/i', $val, $tm)) {
                        $current['tax_percent'] = (float) str_replace(',', '.', $tm[1]);
                    } elseif (preg_match('/tanpa\s*ppn|non\s*ppn|free\s*ppn/i', $line)) {
                        $current['tax_percent'] = 0.0;
                    }
                    continue;
                }

                if (preg_match('/\b(chat|leads?|pesan|wa|masuk)\b/i', $key)) {
                    if ($current === null) {
                        $current = $resetBlock();
                    }
                    $digits = preg_replace('/[^0-9]/', '', $val);
                    $current['total_chats'] = $digits !== '' ? (int) $digits : 0;
                    continue;
                }

                if (preg_match('/\b(ppn|pajak|tax)\b/i', $key)) {
                    if ($current === null) {
                        $current = $resetBlock();
                    }
                    $num = str_replace(',', '.', (string) preg_replace('/[^0-9.,]/', '', $val));
                    if ($num !== '' && is_numeric($num)) {
                        $current['tax_percent'] = (float) $num;
                    }
                    continue;
                }

                if (preg_match('/\b(adv|advertiser|pengiklan|nama|akun|tim)\b/i', $key)) {
                    $stickyAdvHint = $val;
                    if ($current !== null) {
                        $current['advertiser_hint'] = $val;
                    }
                    continue;
                }

                if (preg_match('/\b(platform|channel|media|sumber)\b/i', $key)) {
                    $stickyPlatformHint = $val;
                    if ($current !== null) {
                        $current['platform_text'] = $val;
                    }
                    continue;
                }
            }

            // 3. Unlabeled lines: check standalone date line or section header mentioning Advertiser / Platform
            $standaloneDate = $this->extractDateFromFragment($line, $context['fallback_year']);
            if ($standaloneDate !== null && mb_strlen($line) <= 35) {
                $flushBlock();
                $current = $resetBlock();
                $current['metric_date'] = $standaloneDate;
                continue;
            }

            // Header line like "Report iklan dan chat Aziz" or "Laporan Iklan Meta - Ibra"
            $matchedHeaderAdv = $this->matchMemberByHint($line, $context['advertisers']);
            $platformMatched = $this->matchPlatform($line, $context['platforms']);
            if ($matchedHeaderAdv !== null) {
                $flushBlock();
                $stickyAdvHint = $matchedHeaderAdv->name;
            }
            if ($platformMatched !== null) {
                $stickyPlatformHint = $platformMatched->name;
            }
        }

        $flushBlock();

        return $entries;
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     */
    protected function tryParseInlineSummaryLine(string $line, string $stickyAdv, string $stickyPlat, array $context): ?array
    {
        // Only treat as inline summary when both a date AND a number/spend indicator exist on the same line
        if (!str_contains($line, '|') && !preg_match('/\b(rp|spend|chat|lead)\b/i', $line)) {
            return null;
        }

        $date = $this->extractDateFromFragment($line, $context['fallback_year']);
        if ($date === null) {
            return null;
        }

        // Split by pipe or tab if structured inline row
        if (str_contains($line, '|') || str_contains($line, "\t")) {
            $parts = array_values(array_filter(array_map('trim', preg_split('/[|\t]+/', $line) ?: [])));
            $spend = null;
            $chats = null;
            $advHint = $stickyAdv;
            $platHint = $stickyPlat;

            foreach ($parts as $part) {
                if ($this->extractDateFromFragment($part, $context['fallback_year']) !== null && mb_strlen($part) <= 30) {
                    continue;
                }
                if (preg_match('/^(\d+)\s*(?:chat|leads?)?$/i', $part, $cm) && (int) $cm[1] <= 50000 && !str_contains($part, '.') && !str_contains($part, ',')) {
                    $chats = (int) $cm[1];
                } elseif (preg_match('/\d/', $part)) {
                    $val = $this->parseIndonesianMoney($part);
                    if ($val >= 1000 && $spend === null) {
                        $spend = $val;
                    } elseif ($chats === null) {
                        $chats = (int) $val;
                    }
                } else {
                    if ($m = $this->matchMemberByHint($part, $context['advertisers'])) {
                        $advHint = $m->name;
                    }
                    if ($p = $this->matchPlatform($part, $context['platforms'])) {
                        $platHint = $p->name;
                    }
                }
            }

            if ($spend !== null || $chats !== null) {
                return $this->normalizeEntry([
                    'metric_date' => $date,
                    'advertiser_hint' => $advHint,
                    'platform_text' => $platHint,
                    'spend_before_tax' => $spend ?? 0,
                    'total_chats' => $chats ?? 0,
                ], [], $context);
            }
        }

        return null;
    }

    protected function extractDateFromFragment(string $text, int $fallbackYear): ?string
    {
        $clean = trim($text);
        if ($direct = $this->parseIndonesianDate($clean, $fallbackYear)) {
            return $direct;
        }

        // Match embedded ISO or Indonesian date (e.g. "Tanggal 1November 2026", "1 Nov 2026:", "02/11/2026")
        if (preg_match('/(\d{4}-\d{2}-\d{2}|\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}|\d{1,2}\s*[a-zA-Z]{3,12}(?:\s*\d{2,4})?)/u', $clean, $m)) {
            return $this->parseIndonesianDate($m[1], $fallbackYear);
        }

        return null;
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $baseline
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     */
    protected function normalizeEntry(array $item, array $baseline, array $context): ?array
    {
        $teamId = (int) ($context['active_team']?->id ?? 1);
        $rawDate = (string) ($item['metric_date'] ?? ($baseline['metric_date'] ?? ''));
        $metricDate = $this->parseIndonesianDate($rawDate, $context['fallback_year'])
            ?: ($this->extractDateFromFragment($rawDate, $context['fallback_year']))
            ?: ($baseline['metric_date'] ?? null);

        if (!$metricDate) {
            return null;
        }

        $advId = !empty($item['advertiser_user_id']) && is_numeric($item['advertiser_user_id'])
            ? (int) $item['advertiser_user_id']
            : null;
        if ($advId && !$context['advertisers']->contains('id', $advId)) {
            $advId = null;
        }

        if ($advId === null) {
            $advHint = trim((string) ($item['advertiser_hint'] ?? ($baseline['advertiser_hint'] ?? '')));
            if ($advHint !== '' && ($matchedAdv = $this->matchMemberByHint($advHint, $context['advertisers']))) {
                $advId = (int) $matchedAdv->id;
            }
        }

        if ($advId === null) {
            $advId = $baseline['advertiser_user_id'] ?? $context['default_advertiser_user_id'];
        }

        $platformId = !empty($item['ad_platform_id']) && is_numeric($item['ad_platform_id'])
            ? (int) $item['ad_platform_id']
            : null;
        if ($platformId && !$context['platforms']->contains('id', $platformId)) {
            $platformId = null;
        }

        if ($platformId === null) {
            $platText = trim((string) ($item['platform_text'] ?? ($baseline['platform_text'] ?? '')));
            if ($platText !== '' && ($matchedPlat = $this->matchPlatform($platText, $context['platforms']))) {
                $platformId = (int) $matchedPlat->id;
            }
        }

        if ($platformId === null) {
            $platformId = $baseline['ad_platform_id'] ?? $context['default_ad_platform_id'];
        }

        $rawSpend = $item['spend_before_tax'] ?? ($baseline['spend_before_tax'] ?? 0);
        $spendBeforeTax = is_string($rawSpend)
            ? $this->parseIndonesianMoney($rawSpend)
            : max(0.0, (float) $rawSpend);

        $taxPercent = isset($item['tax_percent']) && $item['tax_percent'] !== ''
            ? max(0.0, (float) $item['tax_percent'])
            : ($baseline['tax_percent'] ?? (float) $context['default_tax_percent']);

        $rawChats = $item['total_chats'] ?? ($baseline['total_chats'] ?? 0);
        $totalChats = is_string($rawChats)
            ? (int) preg_replace('/[^0-9]/', '', $rawChats)
            : max(0, (int) $rawChats);

        $advObj = $advId ? $context['advertisers']->firstWhere('id', $advId) : null;
        $platObj = $platformId ? $context['platforms']->firstWhere('id', $platformId) : null;

        return [
            'team_id' => $teamId,
            'advertiser_user_id' => $advId,
            'advertiser_name' => $advObj?->name ?? 'Umum / Tim',
            'metric_date' => $metricDate,
            'ad_platform_id' => $platformId,
            'platform_name' => $platObj?->name ?? 'Meta Ads',
            'spend_before_tax' => round($spendBeforeTax, 2),
            'tax_percent' => round($taxPercent, 2),
            'total_chats' => $totalChats,
            'already_exists' => false,
        ];
    }

    /**
     * @param Collection<int, AdPlatform> $platforms
     */
    protected function matchPlatform(string $text, Collection $platforms): ?AdPlatform
    {
        $u = strtoupper(trim($text));
        if ($u === '') {
            return null;
        }

        if (str_contains($u, 'TIKTOK') || preg_match('/\bTT\b/', $u)) {
            return $platforms->first(fn ($p) => strtolower((string) $p->code) === 'tiktok_ads') ?? $platforms->first();
        }
        if (str_contains($u, 'GOOGLE') || str_contains($u, 'YOUTUBE') || preg_match('/\bSEM\b/', $u)) {
            return $platforms->first(fn ($p) => strtolower((string) $p->code) === 'google_ads') ?? $platforms->first();
        }
        if (str_contains($u, 'META') || str_contains($u, 'FACEBOOK') || str_contains($u, 'INSTAGRAM') || preg_match('/\b(FB|IG)\b/', $u)) {
            return $platforms->first(fn ($p) => strtolower((string) $p->code) === 'meta_ads') ?? $platforms->first();
        }

        foreach ($platforms as $p) {
            if (str_contains($u, strtoupper((string) $p->code)) || str_contains($u, strtoupper((string) $p->name))) {
                return $p;
            }
        }

        return null;
    }

    /**
     * Mark entries whose (team_id, metric_date, ad_platform_id, advertiser_user_id) already exists in DB.
     *
     * @param array<int, array<string, mixed>> $entries
     * @return array<int, array<string, mixed>>
     */
    public function annotateExistingConflicts(array $entries): array
    {
        if (empty($entries)) {
            return [];
        }

        $dates = array_values(array_unique(array_column($entries, 'metric_date')));
        $teamIds = array_values(array_unique(array_column($entries, 'team_id')));

        $existingKeys = AdDailyMetric::withoutGlobalScopes()
            ->whereIn('team_id', $teamIds)
            ->whereIn('metric_date', $dates)
            ->where('campaign_name', 'ALL')
            ->get(['team_id', 'metric_date', 'ad_platform_id', 'advertiser_user_id'])
            ->mapWithKeys(function ($m) {
                $d = $m->metric_date instanceof Carbon ? $m->metric_date->toDateString() : (string) $m->metric_date;
                return ["{$m->team_id}_{$d}_{$m->ad_platform_id}_{$m->advertiser_user_id}" => true];
            });

        return array_map(function ($row) use ($existingKeys) {
            $key = "{$row['team_id']}_{$row['metric_date']}_{$row['ad_platform_id']}_{$row['advertiser_user_id']}";
            $row['already_exists'] = $existingKeys->has($key);
            return $row;
        }, $entries);
    }
}

