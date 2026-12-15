<?php

namespace App\Services;

use App\Models\CsGoogleContactAccount;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Stateless, Octane-safe client for Google People API v1 and OAuth 2.0 token lifecycle.
 *
 * Scopes used: https://www.googleapis.com/auth/contacts
 */
class GoogleContactsService
{
    public const CONTACTS_SCOPE = 'https://www.googleapis.com/auth/contacts';

    protected const PEOPLE_API_BASE = 'https://people.googleapis.com/v1';

    protected const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    protected const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    protected const MAX_BATCH_CREATE = 200;

    protected const MAX_LIST_PAGES = 25;

    public function __construct(
        protected WaUnsavedContactParserService $parser
    ) {}

    public function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }

    /**
     * Ensure the account holds a valid, non-expired OAuth access token, refreshing via refresh_token when needed.
     */
    public function ensureValidAccessToken(CsGoogleContactAccount $account, bool $forceRefresh = false): string
    {
        $needsRefresh = $forceRefresh
            || blank($account->access_token)
            || ($account->token_expires_at !== null && $account->token_expires_at->lte(now()->addMinutes(2)));

        if (! $needsRefresh) {
            return (string) $account->access_token;
        }

        if (blank($account->refresh_token)) {
            if (! $forceRefresh && filled($account->access_token)) {
                return (string) $account->access_token;
            }

            throw new RuntimeException(
                'Sesi Google Contacts sudah kedaluwarsa dan tidak memiliki refresh token. Silakan klik "Hubungkan Ulang" akun Google Contacts.'
            );
        }

        if (! $this->isConfigured()) {
            throw new RuntimeException(
                'Konfigurasi Google OAuth belum lengkap (.env: GOOGLE_CLIENT_ID & GOOGLE_CLIENT_SECRET).'
            );
        }

        $response = Http::asForm()
            ->timeout(20)
            ->connectTimeout(5)
            ->post(self::TOKEN_URL, [
                'client_id' => (string) config('services.google.client_id'),
                'client_secret' => (string) config('services.google.client_secret'),
                'refresh_token' => (string) $account->refresh_token,
                'grant_type' => 'refresh_token',
            ]);

        if (! $response->successful()) {
            $errCode = (string) ($response->json('error') ?? '');
            $errDesc = (string) ($response->json('error_description') ?? '');

            if ($errCode === 'invalid_grant') {
                throw new RuntimeException(
                    'Akses Google Contacts telah dicabut atau kedaluwarsa. Silakan klik "Hubungkan Ulang" untuk memberikan izin kembali.'
                );
            }

            throw new RuntimeException(
                'Gagal memperbarui token Google Contacts' . ($errDesc !== '' ? " ({$errDesc})" : '.')
            );
        }

        $json = $response->json();
        $newAccessToken = (string) ($json['access_token'] ?? '');
        if ($newAccessToken === '') {
            throw new RuntimeException('Google OAuth tidak mengembalikan access_token baru.');
        }

        $expiresIn = max(60, (int) ($json['expires_in'] ?? 3600));
        $update = [
            'access_token' => $newAccessToken,
            'token_expires_at' => now()->addSeconds($expiresIn),
        ];

        if (! empty($json['refresh_token'])) {
            $update['refresh_token'] = (string) $json['refresh_token'];
        }

        $account->forceFill($update)->save();

        return $newAccessToken;
    }

    /**
     * Fetch all saved contacts (phones + names) from the connected Google account for exact deduplication
     * and monotonic A{n}-{tgl} counter continuation.
     *
     * @return array{
     *   phones: array<int, string>,
     *   names: array<int, string>,
     *   total_connections: int
     * }
     */
    public function listExistingContacts(CsGoogleContactAccount $account): array
    {
        $token = $this->ensureValidAccessToken($account);
        $phones = [];
        $names = [];
        $totalConnections = 0;
        $pageToken = null;
        $retriedAuth = false;

        for ($page = 0; $page < self::MAX_LIST_PAGES; $page++) {
            $query = [
                'personFields' => 'names,phoneNumbers',
                'pageSize' => 1000,
                'sources' => 'READ_SOURCE_TYPE_CONTACT',
            ];
            if ($pageToken !== null && $pageToken !== '') {
                $query['pageToken'] = $pageToken;
            }

            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(25)
                ->connectTimeout(5)
                ->get(self::PEOPLE_API_BASE . '/people/me/connections', $query);

            if ($response->status() === 401 && ! $retriedAuth && $account->hasRefreshToken()) {
                $retriedAuth = true;
                $token = $this->ensureValidAccessToken($account, true);
                $page--;

                continue;
            }

            if (! $response->successful()) {
                throw new RuntimeException($this->describeApiError($response, 'membaca daftar Google Contacts'));
            }

            $payload = $response->json() ?? [];
            $connections = is_array($payload['connections'] ?? null) ? $payload['connections'] : [];
            $totalConnections += count($connections);

            foreach ($connections as $person) {
                if (! is_array($person)) {
                    continue;
                }

                foreach ((array) ($person['names'] ?? []) as $nameObj) {
                    if (! is_array($nameObj)) {
                        continue;
                    }
                    foreach (['displayName', 'givenName', 'unstructuredName'] as $field) {
                        $val = trim((string) ($nameObj[$field] ?? ''));
                        if ($val !== '') {
                            $names[$val] = true;
                        }
                    }
                }

                foreach ((array) ($person['phoneNumbers'] ?? []) as $phoneObj) {
                    if (! is_array($phoneObj)) {
                        continue;
                    }
                    foreach (['canonicalForm', 'value'] as $field) {
                        $rawPhone = (string) ($phoneObj[$field] ?? '');
                        $norm = $this->parser->normalizePhone($rawPhone, $field === 'canonicalForm');
                        if ($norm !== null) {
                            $phones[$norm] = true;
                        }
                    }
                }
            }

            $nextPageToken = $payload['nextPageToken'] ?? null;
            if (! is_string($nextPageToken) || $nextPageToken === '') {
                break;
            }
            $pageToken = $nextPageToken;
        }

        return [
            'phones' => array_keys($phones),
            'names' => array_keys($names),
            'total_connections' => $totalConnections,
        ];
    }

    /**
     * Create contacts sequentially in chunks of 200 via People API batchCreateContacts.
     *
     * @param array<int, array{
     *   assigned_name: string,
     *   phone: string,
     *   chat_date: string,
     *   original_wa_name: string
     * }> $items
     * @return array{
     *   saved_count: int,
     *   failed_count: int,
     *   results: array<int, array{
     *     assigned_name: string,
     *     phone: string,
     *     chat_date: string,
     *     original_wa_name: string,
     *     status: string,
     *     google_resource_name: string|null,
     *     error_message: string|null
     *   }>
     * }
     */
    public function batchCreateContacts(CsGoogleContactAccount $account, array $items): array
    {
        if (empty($items)) {
            return [
                'saved_count' => 0,
                'failed_count' => 0,
                'results' => [],
            ];
        }

        $token = $this->ensureValidAccessToken($account);
        $results = [];
        $savedCount = 0;
        $failedCount = 0;
        $retriedAuth = false;

        foreach (array_chunk(array_values($items), self::MAX_BATCH_CREATE) as $chunk) {
            $contactsPayload = [];
            foreach ($chunk as $item) {
                $contactsPayload[] = [
                    'contactPerson' => [
                        'names' => [
                            ['givenName' => (string) $item['assigned_name']],
                        ],
                        'phoneNumbers' => [
                            [
                                'value' => (string) $item['phone'],
                                'type' => 'mobile',
                            ],
                        ],
                    ],
                ];
            }

            $response = Http::withToken($token)
                ->acceptJson()
                ->asJson()
                ->timeout(35)
                ->connectTimeout(5)
                ->post(self::PEOPLE_API_BASE . '/people:batchCreateContacts', [
                    'contacts' => $contactsPayload,
                    'readMask' => 'names,phoneNumbers',
                ]);

            if ($response->status() === 401 && ! $retriedAuth && $account->hasRefreshToken()) {
                $retriedAuth = true;
                $token = $this->ensureValidAccessToken($account, true);
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->asJson()
                    ->timeout(35)
                    ->connectTimeout(5)
                    ->post(self::PEOPLE_API_BASE . '/people:batchCreateContacts', [
                        'contacts' => $contactsPayload,
                        'readMask' => 'names,phoneNumbers',
                    ]);
            }

            if (! $response->successful()) {
                $errMessage = $this->describeApiError($response, 'menyimpan kontak ke Google Contacts');
                foreach ($chunk as $item) {
                    $failedCount++;
                    $results[] = [
                        'assigned_name' => (string) $item['assigned_name'],
                        'phone' => (string) $item['phone'],
                        'chat_date' => (string) $item['chat_date'],
                        'original_wa_name' => (string) ($item['original_wa_name'] ?? ''),
                        'status' => 'failed',
                        'google_resource_name' => null,
                        'error_message' => $errMessage,
                    ];
                }

                // Auth/quota/permission errors affect subsequent chunks too; stop early with clear report
                if (in_array($response->status(), [401, 403, 429], true)) {
                    break;
                }

                continue;
            }

            $createdPeople = (array) ($response->json('createdPeople') ?? []);

            foreach ($chunk as $idx => $item) {
                $entry = is_array($createdPeople[$idx] ?? null) ? $createdPeople[$idx] : [];
                $entryStatus = is_array($entry['status'] ?? null) ? $entry['status'] : [];
                $statusCode = (int) ($entryStatus['code'] ?? 0);
                $resourceName = is_array($entry['person'] ?? null)
                    ? ($entry['person']['resourceName'] ?? null)
                    : null;

                if ($statusCode === 0) {
                    $savedCount++;
                    $results[] = [
                        'assigned_name' => (string) $item['assigned_name'],
                        'phone' => (string) $item['phone'],
                        'chat_date' => (string) $item['chat_date'],
                        'original_wa_name' => (string) ($item['original_wa_name'] ?? ''),
                        'status' => 'saved',
                        'google_resource_name' => is_string($resourceName) ? $resourceName : null,
                        'error_message' => null,
                    ];
                } else {
                    $failedCount++;
                    $results[] = [
                        'assigned_name' => (string) $item['assigned_name'],
                        'phone' => (string) $item['phone'],
                        'chat_date' => (string) $item['chat_date'],
                        'original_wa_name' => (string) ($item['original_wa_name'] ?? ''),
                        'status' => 'failed',
                        'google_resource_name' => null,
                        'error_message' => (string) ($entryStatus['message'] ?? "Google People API status code {$statusCode}"),
                    ];
                }
            }
        }

        return [
            'saved_count' => $savedCount,
            'failed_count' => $failedCount,
            'results' => $results,
        ];
    }

    /**
     * Best-effort OAuth token revocation when user disconnects Google Contacts.
     */
    public function revokeToken(?string $token): void
    {
        if (blank($token)) {
            return;
        }

        try {
            Http::asForm()
                ->timeout(8)
                ->post(self::REVOKE_URL, ['token' => $token]);
        } catch (Throwable) {
            // Best-effort revocation; local disconnect still succeeds.
        }
    }

    protected function describeApiError(Response $response, string $context): string
    {
        $status = $response->status();
        $apiMessage = (string) ($response->json('error.message') ?? '');

        if ($status === 401) {
            return 'Sesi akses Google Contacts kedaluwarsa. Silakan klik "Hubungkan Ulang" akun Google.';
        }

        if ($status === 403) {
            if (stripos($apiMessage, 'People API has not been used') !== false || stripos($apiMessage, 'disabled') !== false) {
                return 'Google People API belum diaktifkan di Google Cloud Console untuk project ini. Aktifkan "Google People API" di APIs & Services lalu coba lagi.';
            }

            return 'Izin akses Google Contacts ditolak oleh Google. Pastikan Anda mencentang izin "Lihat, edit, download, dan hapus kontak secara permanen" saat menghubungkan akun Google.';
        }

        if ($status === 429) {
            return 'Kuota Google People API sedang penuh sementara (HTTP 429). Silakan tunggu 1–2 menit lalu coba lagi.';
        }

        return "Gagal {$context} (HTTP {$status})" . ($apiMessage !== '' ? ": {$apiMessage}" : '.');
    }
}

