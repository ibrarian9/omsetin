<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebaseTokenVerifier
{
    public const CERTS_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    /**
     * Verify a Firebase Auth ID token (RS256 JWT) and return normalized user attributes.
     *
     * @return array{sub: string, google_id: string, email: string, name: string, avatar: ?string}
     */
    public function verifyIdToken(string $idToken): array
    {
        $projectId = trim((string) config('services.firebase.project_id'));
        if ($projectId === '') {
            throw new RuntimeException('FIREBASE_PROJECT_ID belum dikonfigurasi pada server.');
        }

        $parts = explode('.', trim($idToken));
        if (count($parts) !== 3) {
            throw new RuntimeException('Format Firebase ID token tidak valid.');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;

        $header = json_decode($this->base64UrlDecode($encodedHeader), true);
        $payload = json_decode($this->base64UrlDecode($encodedPayload), true);
        $signature = $this->base64UrlDecode($encodedSignature);

        if (!is_array($header) || !is_array($payload) || $signature === '') {
            throw new RuntimeException('Payload token Firebase tidak dapat dibaca.');
        }

        if (($header['alg'] ?? null) !== 'RS256' || empty($header['kid'])) {
            throw new RuntimeException('Header algoritma atau key ID token Firebase tidak valid.');
        }

        $certs = $this->fetchPublicCertificates();
        $kid = (string) $header['kid'];
        if (!isset($certs[$kid])) {
            Cache::forget('firebase_securetoken_x509_certs');
            $certs = $this->fetchPublicCertificates();
        }

        if (!isset($certs[$kid])) {
            throw new RuntimeException('Sertifikat publik Google Firebase untuk token ini tidak ditemukan.');
        }

        $publicKey = openssl_pkey_get_public((string) $certs[$kid]);
        if (!$publicKey) {
            throw new RuntimeException('Kunci publik Google Firebase tidak valid.');
        }

        $verified = openssl_verify(
            "{$encodedHeader}.{$encodedPayload}",
            $signature,
            $publicKey,
            OPENSSL_ALGO_SHA256
        );

        if ($verified !== 1) {
            throw new RuntimeException('Tanda tangan digital token Firebase tidak sah.');
        }

        $now = time();
        $expectedIssuer = "https://securetoken.google.com/{$projectId}";

        if (($payload['aud'] ?? null) !== $projectId) {
            throw new RuntimeException('Audience token Firebase tidak cocok dengan proyek ini.');
        }
        if (($payload['iss'] ?? null) !== $expectedIssuer) {
            throw new RuntimeException('Issuer token Firebase tidak valid.');
        }
        if (empty($payload['exp']) || (int) $payload['exp'] <= $now) {
            throw new RuntimeException('Sesi login Google Firebase telah kedaluwarsa. Silakan ulangi.');
        }
        if (isset($payload['iat']) && (int) $payload['iat'] > ($now + 300)) {
            throw new RuntimeException('Waktu penerbitan token Firebase belum valid.');
        }
        if (isset($payload['auth_time']) && (int) $payload['auth_time'] > ($now + 300)) {
            throw new RuntimeException('Waktu autentikasi token Firebase tidak valid.');
        }

        $sub = trim((string) ($payload['sub'] ?? ''));
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $emailVerified = (bool) ($payload['email_verified'] ?? false);

        if ($sub === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Akun Google Firebase tidak menyertakan alamat email yang valid.');
        }

        if (!$emailVerified) {
            throw new RuntimeException('Email akun Google belum terverifikasi oleh Google.');
        }

        $googleIdentities = $payload['firebase']['identities']['google.com'] ?? [];
        $googleProviderId = is_array($googleIdentities) && !empty($googleIdentities[0])
            ? trim((string) $googleIdentities[0])
            : $sub;

        return [
            'sub' => $sub,
            'google_id' => $googleProviderId,
            'email' => $email,
            'name' => trim((string) ($payload['name'] ?? '')),
            'avatar' => !empty($payload['picture']) ? trim((string) $payload['picture']) : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function fetchPublicCertificates(): array
    {
        return Cache::remember('firebase_securetoken_x509_certs', 3000, function () {
            $response = Http::timeout(10)->get(self::CERTS_URL);
            if (!$response->successful()) {
                throw new RuntimeException('Gagal mengunduh sertifikat publik verifikasi Firebase.');
            }

            $data = $response->json();
            if (!is_array($data) || empty($data)) {
                throw new RuntimeException('Daftar sertifikat publik Google Firebase kosong.');
            }

            return $data;
        });
    }

    protected function base64UrlDecode(string $input): string
    {
        $remainder = strlen($input) % 4;
        if ($remainder > 0) {
            $input .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($input, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }
}

