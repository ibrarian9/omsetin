<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Stateless, Octane-safe HTTP client for the local Node.js WhatsApp Business (Baileys) bridge.
 */
class WhatsAppBridgeService
{
    public function isEnabled(): bool
    {
        return (bool) config('services.whatsapp_bridge.enabled', true);
    }

    public function buildSessionKey(int $csUserId): string
    {
        return 'cs-' . $csUserId;
    }

    protected function client(): PendingRequest
    {
        $baseUrl = rtrim((string) config('services.whatsapp_bridge.url', 'http://127.0.0.1:3100'), '/');
        $secret = (string) config('services.whatsapp_bridge.secret', 'omsetin-local-wa-bridge-secret');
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
    public function getSessionStatus(string $sessionKey): array
    {
        return $this->requestBridge('GET', "/sessions/{$sessionKey}/status");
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
    public function fetchHistory(string $sessionKey, string $targetDate, int $limit = 35): array
    {
        return $this->requestBridge('POST', "/sessions/{$sessionKey}/fetch-history", [
            'target_date' => $targetDate,
            'limit' => $limit,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function exportTextChats(string $sessionKey, string $date, string $csName = ''): array
    {
        return $this->requestBridge('GET', "/sessions/{$sessionKey}/export-txt", [
            'date' => $date,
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

