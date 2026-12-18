<?php

namespace App\Http\Controllers;

use App\Services\MenuAccessService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LegalController extends Controller
{
    public function home(Request $request): View|RedirectResponse
    {
        if ($user = $request->user()) {
            return redirect()->route(app(MenuAccessService::class)->firstAccessibleRouteName($user));
        }

        return view('public.home', $this->sharedPublicData($request, 'home'));
    }

    public function privacyPolicy(Request $request): View
    {
        return view('public.privacy-policy', $this->sharedPublicData($request, 'privacy'));
    }

    public function termsOfService(Request $request): View
    {
        return view('public.terms-of-service', $this->sharedPublicData($request, 'terms'));
    }

    /**
     * @return array<string, string>
     */
    protected function sharedPublicData(Request $request, string $activePage): array
    {
        $appName = trim((string) config('app.name', 'Omsetin')) ?: 'Omsetin';
        $appUrl = rtrim((string) config('app.url', url('/')), '/');
        $host = (string) (parse_url($appUrl, PHP_URL_HOST) ?: 'omsetin.my.id');
        $mailFrom = trim((string) config('mail.from.address', ''));

        $contactEmail = ($mailFrom !== '' && ! str_ends_with(strtolower($mailFrom), '@example.com'))
            ? $mailFrom
            : 'support@'.$host;

        $user = $request->user();
        $authHomeRoute = $user
            ? app(MenuAccessService::class)->firstAccessibleRouteName($user)
            : 'dashboard';

        return [
            'appName' => $appName,
            'appUrl' => $appUrl,
            'appHost' => $host,
            'contactEmail' => $contactEmail,
            'effectiveDate' => '18 Desember 2026',
            'activePage' => $activePage,
            'authHomeRoute' => $authHomeRoute,
        ];
    }
}
