<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    public function privacyPolicy(): Response
    {
        return Inertia::render('Legal/PrivacyPolicy', $this->sharedLegalProps());
    }

    public function termsOfService(): Response
    {
        return Inertia::render('Legal/TermsOfService', $this->sharedLegalProps());
    }

    /**
     * @return array<string, string>
     */
    protected function sharedLegalProps(): array
    {
        $appName = trim((string) config('app.name', 'Omsetin')) ?: 'Omsetin';
        $appUrl = rtrim((string) config('app.url', url('/')), '/');
        $host = (string) (parse_url($appUrl, PHP_URL_HOST) ?: 'omsetin.my.id');
        $mailFrom = trim((string) config('mail.from.address', ''));

        $contactEmail = ($mailFrom !== '' && ! str_ends_with(strtolower($mailFrom), '@example.com'))
            ? $mailFrom
            : 'support@'.$host;

        return [
            'appName' => $appName,
            'appUrl' => $appUrl,
            'appHost' => $host,
            'contactEmail' => $contactEmail,
            'effectiveDate' => '18 Desember 2026',
        ];
    }
}

