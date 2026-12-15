<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Stateless, Octane-safe HTTP client for the local Node.js WhatsApp Business (Baileys) bridge.
 */
class WhatsAppBridgeService
{
    protected const INSECURE_DEFAULT_SECRET = 'omsetin-local-wa-bridge-secret';

    public function isEnabled(): bool
    {
        return (bool) config('services.whatsapp_bridge.enabled', true);
    }

    public function hasUnsafeProductionSecret(): bool
    {
        if (! app()->isProduction()) {
            return false;
        }

        $secret = trim((string) config('services.whatsapp_bridge.secret', ''));

        return $secret === '' || $secret === self::INSECURE_DEFAULT_SECRET || strlen($secret) < 16;
    }

    protected function resolveSecret(): string
    {
        $secret = trim((string) config('services.whatsapp_bridge.secret', ''));

        return $secret !== '' ? $secret : self::INSECURE_DEFAULT_SECRET;
    }

    /**
     * Normalize single/range date parameters into ordered [startDate, endDate] YYYY-MM-DD strings.
     *
     * @return array{0: string, 1: string}
     */
    public function normalizeDateRange(?string $startInput, ?string $endInput, ?string $fallbackSingle = null): array
    {
        $tz = (string) config('services.whatsapp_bridge.timezone', config('app.timezone', 'Asia/Jakarta'));
        $today = Carbon::now($tz)->toDateString();

        $parseYmd = static fn (string $raw): string => Carbon::parse(trim($raw), $tz)->timezone($tz)->toDateString();

        $fallback = ($fallbackSingle !== null && trim($fallbackSingle) !== '')
            ? $parseYmd($fallbackSingle)
            : $today;

        $start = ($startInput !== null && trim($startInput) !== '')
            ? $parseYmd($startInput)
            : $fallback;

        $end = ($endInput !== null && trim($endInput) !== '')
            ? $parseYmd($endInput)
            : (($startInput !== null && trim($startInput) !== '') ? $start : $fallback);

        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        return [$start, $end];
    }

    public function buildSessionKey(int $csUserId): string
    {
        return 'cs-' . $csUserId;
    }

    protected function client(): PendingRequest
    {
        $baseUrl = rtrim((string) config('services.whatsapp_bridge.url', 'http://127.0.0.1:3100'), '/');
        $secret = $this->resolveSecret();
        $timeout = max(5, (int) config('services.whatsapp_bridge.timeout', 25));

        return Http::baseUrl($baseUrl)
            ->timeout($timeout)
            ->connectTimeout(4)
            ->acceptJson()
            ->withHeaders([
                'X-Bridge-Secret' => $secret,
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        if (!$this->isEnabled()) {
            return [
                'ok' => false,
                'reachable' => false,
                'error' => 'WA Bridge dinonaktifkan pada konfigurasi server.',
            ];
        }

        if ($this->hasUnsafeProductionSecret()) {
            return [
                'ok' => false,
                'reachable' => false,
                'error' => 'WA_BRIDGE_SECRET di server production belum dikonfigurasi dengan aman (minimal 16 karakter & bukan nilai default).',
            ];
        }

        try {
            $response = $this->client()->timeout(4)->get('/health');

            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'reachable' => false,
                    'error' => 'Layanan WA di server sedang bermasalah. Coba sebentar lagi.',
                ];
            }

            $json = $response->json() ?? [];

            return [
                'ok' => (bool) ($json['ok'] ?? true),
                'reachable' => true,
                'sessions' => $json['sessions'] ?? [],
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'reachable' => false,
                'error' => 'Layanan WA di server belum aktif. Hubungi admin atau pakai Upload .txt dulu.',
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getSessionStatus(string $sessionKey, bool $refresh = false): array
    {
        return $this->requestBridge('GET', "/sessions/{$sessionKey}/status", $refresh ? ['refresh' => 1] : []);
    }

    /**
     * @return array<string, mixed>
     */
    public function purgePhoneDatabase(string $csPhone): array
    {
        return $this->requestBridge('POST', '/phones/' . rawurlencode($csPhone) . '/purge');
    }

    /**
     * @return array<string, mixed>
     */
    public function connectSession(string $sessionKey, bool $forceQr = false): array
    {
        return $this->requestBridge('POST', "/sessions/{$sessionKey}/connect", [
            'force_qr' => $forceQr,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function disconnectSession(string $sessionKey, bool $logout = true): array
    {
        return $this->requestBridge('POST', "/sessions/{$sessionKey}/disconnect", [
            'logout' => $logout,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchHistory(string $sessionKey, string $startDate, ?string $endDate = null, int $limit = 150): array
    {
        $end = $endDate ?: $startDate;

        return $this->requestBridge('POST', "/sessions/{$sessionKey}/fetch-history", [
            'start_date' => $startDate,
            'end_date' => $end,
            'target_date' => $end,
            'limit' => $limit,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function exportTextChats(string $sessionKey, string $startDate, string $csName = '', ?string $endDate = null): array
    {
        $end = $endDate ?: $startDate;

        return $this->requestBridge('GET', "/sessions/{$sessionKey}/export-txt", [
            'date' => $end,
            'start_date' => $startDate,
            'end_date' => $end,
            'cs_name' => $csName,
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    protected function requestBridge(string $method, string $path, array $payload = []): array
    {
        if (!$this->isEnabled()) {
            return [
                'ok' => false,
                'reachable' => false,
                'error' => 'WA Bridge dinonaktifkan pada konfigurasi server.',
            ];
        }

        if ($this->hasUnsafeProductionSecret()) {
            return [
                'ok' => false,
                'reachable' => false,
                'error' => 'WA_BRIDGE_SECRET di server production belum dikonfigurasi dengan aman (minimal 16 karakter & bukan nilai default).',
            ];
        }

        try {
            $client = $this->client();
            $response = strtoupper($method) === 'GET'
                ? $client->get($path, $payload)
                : $client->asJson()->post($path, $payload);

            $json = $response->json();

            if (!$response->successful()) {
                $err = is_array($json) ? ($json['error'] ?? null) : null;

                return [
                    'ok' => false,
                    'reachable' => true,
                    'error' => $err ? (string) $err : 'Layanan WA sedang bermasalah. Coba ulang sebentar lagi.',
                ];
            }

            if (!is_array($json)) {
                return [
                    'ok' => false,
                    'reachable' => true,
                    'error' => 'Respons layanan WA tidak valid. Coba ulang sebentar lagi.',
                ];
            }

            return array_merge($json, [
                'ok' => (bool) ($json['ok'] ?? true),
                'reachable' => true,
                'error' => $json['error'] ?? null,
            ]);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'reachable' => false,
                'error' => 'Layanan WA di server belum aktif. Hubungi admin atau pakai Upload .txt dulu.',
            ];
        }
    }
}

