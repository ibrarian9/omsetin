<?php

namespace App\Services\Concerns;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Throwable;

trait InteractsWithNineRouter
{
    public const INDONESIAN_MONTHS = [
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

    /**
     * Validate that an AI endpoint base URL uses HTTP(S) and never targets metadata or disallowed internal hosts.
     */
    public static function validateExternalBaseUrl(?string $value, bool $allowPrivate = false): ?string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }

        $parts = parse_url($trimmed);
        if (!is_array($parts)) {
            return 'Format Base URL 9Router tidak valid.';
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return 'Base URL 9Router wajib menggunakan skema http:// atau https://.';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'Base URL 9Router tidak boleh menyertakan kredensial pada URL.';
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '') {
            return 'Base URL 9Router harus menyertakan nama host yang valid.';
        }

        $blockedAlways = [
            '0.0.0.0',
            '::',
            'metadata',
            'metadata.google.internal',
            '169.254.169.254',
            '100.100.100.200',
        ];
        if (in_array($host, $blockedAlways, true) || str_starts_with($host, '169.254.') || str_starts_with($host, 'fe80:')) {
            return 'Base URL mengarah ke host metadata/link-local yang dilarang.';
        }

        $long = ip2long($host);
        if ($long !== false) {
            $normalizedIpv4 = long2ip($long);
            if (str_starts_with($normalizedIpv4, '169.254.') || $normalizedIpv4 === '0.0.0.0') {
                return 'Base URL mengarah ke alamat IP terlarang.';
            }
            if (!$allowPrivate && filter_var($normalizedIpv4, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return 'Base URL internal/private tidak diizinkan kecuali NINEROUTER_ALLOW_PRIVATE_URLS diaktifkan.';
            }

            return null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = @inet_pton($host);
            if ($packed !== false && strlen($packed) === 16 && str_starts_with($packed, str_repeat("\x00", 10) . "\xff\xff")) {
                $mappedIpv4 = inet_ntop(substr($packed, 12));
                if ($mappedIpv4 !== false && (str_starts_with($mappedIpv4, '169.254.') || $mappedIpv4 === '0.0.0.0' || (!$allowPrivate && filter_var($mappedIpv4, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false))) {
                    return 'Base URL mengarah ke alamat IP lokal/terlarang.';
                }
            }
            if (!$allowPrivate && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return 'Base URL IPv6 internal/private tidak diizinkan kecuali NINEROUTER_ALLOW_PRIVATE_URLS diaktifkan.';
            }

            return null;
        }

        // Reject obfuscated integer/hex/octal IPv4 literals (e.g. 2130706433, 0x7f000001, 0177.0.0.1, 127.1)
        $segments = explode('.', $host);
        if (!empty($segments) && collect($segments)->every(fn (string $seg) => $seg !== '' && preg_match('/^(?:0x[0-9a-f]+|[0-9]+)$/i', $seg) === 1)) {
            return 'Format host IP numerik/non-standar tidak diizinkan.';
        }

        if (!$allowPrivate) {
            if (!str_contains($host, '.')
                || in_array($host, ['localhost', 'ip6-localhost', 'ip6-loopback'], true)
                || preg_match('/\.(localhost|local|internal|localdomain)$/i', $host)) {
                return 'Base URL host lokal/internal tidak diizinkan kecuali NINEROUTER_ALLOW_PRIVATE_URLS diaktifkan.';
            }
        }

        return null;
    }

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

        $clean = preg_replace('/^```(?:json)?\s*/i', '', $clean) ?? $clean;
        $clean = preg_replace('/\s*```$/', '', $clean) ?? $clean;
        $clean = trim($clean);

        $decoded = json_decode($clean, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/(\{[\s\S]*\}|\[[\s\S]*\])/', $clean, $m)) {
            $decoded = json_decode($m[1], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    public function parseIndonesianMoney(string $raw): float
    {
        $clean = trim($raw);
        if ($clean === '') {
            return 0.0;
        }

        // Strip decimal suffix like ",00" or ",-" before stripping dots/separators
        $clean = preg_replace('/,\d{1,2}\b|,-$/', '', $clean) ?? $clean;
        $digits = preg_replace('/[^0-9]/', '', $clean);

        return $digits !== '' ? (float) $digits : 0.0;
    }

    public function parseIndonesianDate(string $raw, ?int $fallbackYear = null): ?string
    {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $clean)) {
            return $clean;
        }

        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/', $clean, $m)) {
            $year = (int) $m[3];
            if ($year < 100) {
                $year += 2000;
            }
            try {
                return Carbon::createFromDate($year, (int) $m[2], (int) $m[1])->toDateString();
            } catch (Throwable) {
                return null;
            }
        }

        if (preg_match('/^(\d{1,2})\s*([a-zA-Z]+)(?:\s*(\d{2,4}))?$/i', $clean, $m)) {
            $monthNum = self::INDONESIAN_MONTHS[strtolower($m[2])] ?? null;
            if ($monthNum) {
                $year = !empty($m[3]) ? (int) $m[3] : ($fallbackYear ?? (int) Carbon::now()->year);
                if ($year < 100) {
                    $year += 2000;
                }
                try {
                    return Carbon::createFromDate($year, $monthNum, (int) $m[1])->toDateString();
                } catch (Throwable) {
                    return null;
                }
            }
        }

        return null;
    }

    /**
     * Match a text hint against active advertiser members using name, cs_code, or aliases_json.
     *
     * @param Collection<int, User> $candidates
     */
    protected function matchMemberByHint(string $hint, Collection $candidates): ?User
    {
        $trimmed = strtolower(trim($hint));
        if ($trimmed === '') {
            return null;
        }

        // Exact token match first so short aliases ("Aziz", "Ibra") win cleanly
        foreach ($candidates as $member) {
            $aliases = $this->memberMatchTerms($member);
            foreach ($aliases as $term) {
                if ($trimmed === $term) {
                    return $member;
                }
            }
        }

        // Word-boundary match inside longer header phrases ("Report iklan dan chat Aziz")
        foreach ($candidates as $member) {
            $aliases = $this->memberMatchTerms($member);
            foreach ($aliases as $term) {
                if (preg_match('/\b' . preg_quote($term, '/') . '\b/u', $trimmed)) {
                    return $member;
                }
            }
        }

        // Substring fallback for multi-word names
        foreach ($candidates as $member) {
            $aliases = $this->memberMatchTerms($member);
            foreach ($aliases as $term) {
                if (mb_strlen($term) >= 3 && str_contains($trimmed, $term)) {
                    return $member;
                }
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function memberMatchTerms(User $member): array
    {
        $terms = [];

        foreach ([$member->name, $member->cs_code] as $val) {
            $lower = strtolower(trim((string) $val));
            if ($lower !== '') {
                $terms[] = $lower;
            }
            foreach (preg_split('/[\s•\-]+/u', $lower) ?: [] as $part) {
                $p = trim($part);
                if (mb_strlen($p) >= 3) {
                    $terms[] = $p;
                }
            }
        }

        foreach (is_array($member->aliases_json) ? $member->aliases_json : [] as $alias) {
            $lower = strtolower(trim((string) $alias));
            if ($lower !== '') {
                $terms[] = $lower;
            }
        }

        return array_values(array_unique($terms));
    }
}

