<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\ActivityLogger;
use App\Services\MenuAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'canRegister' => Route::has('register') && (bool) config('auth.allow_public_registration', true),
            'googleEnabled' => filled(config('services.google.client_id')) && filled(config('services.google.client_secret')),
            'firebaseEnabled' => filled(config('services.firebase.project_id')),
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();
        app(ActivityLogger::class)->log('auth', 'login', "{$user->name} masuk ke sistem melalui Email", [
            'user' => $user,
            'subject' => $user,
            'subject_label' => $user->email,
            'request' => $request,
        ]);

        return app(MenuAccessService::class)->intendedRedirect($user, $request);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): SymfonyResponse
    {
        $user = $request->user();
        if ($user) {
            app(ActivityLogger::class)->log('auth', 'logout', "{$user->name} keluar dari sistem", [
                'user' => $user,
                'subject' => $user,
                'subject_label' => $user->email,
                'request' => $request,
            ]);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        // Public homepage (/) is server-rendered Blade HTML, so force a full window redirect on Inertia requests
        return Inertia::location(redirect('/'));
    }
}
