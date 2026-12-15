<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CsGoogleContactsController;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\FirebaseTokenVerifier;
use App\Services\MenuAccessService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $allowPublicRegistration = (bool) config('auth.allow_public_registration', true);
        $requestedMode = $request->query('mode') === 'register' ? 'register' : 'login';

        if ($requestedMode === 'register' && ! $allowPublicRegistration) {
            return redirect()->route('login')->withErrors([
                'oauth' => 'Pendaftaran akun publik sedang dinonaktifkan. Silakan masuk dengan akun yang sudah terdaftar.',
            ]);
        }

        $mode = $requestedMode;
        session(['google_auth_mode' => $mode]);

        if (! $this->isGoogleConfigured()) {
            return redirect()->route($mode)->withErrors([
                'oauth' => 'Login & daftar via Google belum dikonfigurasi (.env: GOOGLE_CLIENT_ID & GOOGLE_CLIENT_SECRET). Silakan gunakan opsi Email & Password.',
            ]);
        }

        return Socialite::driver('google')->redirect();
    }

    public function connect(Request $request): RedirectResponse
    {
        if (! $this->isGoogleConfigured()) {
            return redirect()->route('profile.edit')->withErrors([
                'oauth' => 'Tautan Google belum dikonfigurasi (.env: GOOGLE_CLIENT_ID & GOOGLE_CLIENT_SECRET).',
            ]);
        }

        session([
            'google_auth_mode' => 'link',
            'google_link_user_id' => $request->user()->id,
        ]);

        return Socialite::driver('google')->redirect();
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! filled($user->password)) {
            throw ValidationException::withMessages([
                'oauth' => 'Buat kata sandi lokal terlebih dahulu di bagian Keamanan Password sebelum memutuskan tautan Google agar Anda tidak terkunci.',
            ]);
        }

        $user->forceFill([
            'google_id' => null,
        ])->save();

        app(ActivityLogger::class)->log('profile', 'google_disconnected', "{$user->name} memutuskan tautan akun Google", [
            'user' => $user,
            'subject' => $user,
            'subject_label' => $user->email,
            'request' => $request,
        ]);

        return redirect()->route('profile.edit')->with('status', 'google-disconnected');
    }

    public function callback(Request $request): RedirectResponse
    {
        $mode = session('google_auth_mode', 'login');
        $linkUserId = session('google_link_user_id');
        $waContactsContext = session('google_contacts_connect_context');
        session()->forget(['google_auth_mode', 'google_link_user_id', 'google_contacts_connect_context']);

        if ($mode === 'wa_contacts') {
            return app(CsGoogleContactsController::class)->handleOAuthCallback(
                $request,
                is_array($waContactsContext) ? $waContactsContext : null
            );
        }

        if ($mode === 'link') {
            return $this->handleLinkCallback($request, $linkUserId);
        }

        if (Auth::check()) {
            return redirect()->route('profile.edit');
        }

        $allowPublicRegistration = (bool) config('auth.allow_public_registration', true);
        $fallbackRoute = ($mode === 'register' && $allowPublicRegistration) ? 'register' : 'login';

        if ($request->filled('error')) {
            return redirect()->route($fallbackRoute)->withErrors([
                'oauth' => 'Autentikasi Google dibatalkan. Silakan coba lagi atau gunakan Email & Password.',
            ]);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            return redirect()->route($fallbackRoute)->withErrors([
                'oauth' => 'Gagal memverifikasi akun Google Anda. Silakan coba lagi atau masuk dengan Email & Password.',
            ]);
        }

        $googleEmail = strtolower(trim((string) $googleUser->getEmail()));
        $googleId = trim((string) $googleUser->getId());

        if ($googleEmail === '' || $googleId === '') {
            return redirect()->route($fallbackRoute)->withErrors([
                'oauth' => 'Akun Google tidak menyertakan alamat email yang valid.',
            ]);
        }

        return $this->completeGoogleAuthentication(
            $request,
            $googleId,
            $googleEmail,
            (string) $googleUser->getName(),
            $googleUser->getAvatar(),
            $fallbackRoute
        );
    }

    /**
     * Authenticate or register a user using a verified Firebase Authentication Google ID token.
     */
    public function firebaseCallback(Request $request, FirebaseTokenVerifier $verifier): RedirectResponse
    {
        if ($user = $request->user()) {
            return app(MenuAccessService::class)->intendedRedirect($user, $request);
        }

        $validated = $request->validate([
            'id_token' => 'required|string|min:20',
            'mode' => 'nullable|in:login,register',
        ]);

        $allowPublicRegistration = (bool) config('auth.allow_public_registration', true);
        $fallbackRoute = (($validated['mode'] ?? 'login') === 'register' && $allowPublicRegistration) ? 'register' : 'login';

        try {
            $verified = $verifier->verifyIdToken($validated['id_token']);
        } catch (\Throwable $e) {
            return redirect()->route($fallbackRoute)->withErrors([
                'oauth' => $e->getMessage() ?: 'Gagal memverifikasi sesi Google Firebase. Silakan coba lagi.',
            ]);
        }

        return $this->completeGoogleAuthentication(
            $request,
            $verified['google_id'],
            $verified['email'],
            $verified['name'],
            $verified['avatar'],
            $fallbackRoute,
            $verified['sub'] !== $verified['google_id'] ? $verified['sub'] : null
        );
    }

    /**
     * Link a verified Firebase Authentication Google account to the currently authenticated user.
     */
    public function firebaseConnect(Request $request, FirebaseTokenVerifier $verifier): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'id_token' => 'required|string|min:20',
        ]);

        try {
            $verified = $verifier->verifyIdToken($validated['id_token']);
        } catch (\Throwable $e) {
            return redirect()->route('profile.edit')->withErrors([
                'oauth' => $e->getMessage() ?: 'Gagal memverifikasi akun Google Firebase.',
            ]);
        }

        return $this->completeGoogleLinking(
            $request,
            $user,
            $verified['google_id'],
            $verified['email'],
            $verified['avatar'],
            $verified['sub'] !== $verified['google_id'] ? $verified['sub'] : null
        );
    }

    protected function handleLinkCallback(Request $request, mixed $linkUserId): RedirectResponse
    {
        $user = $request->user();

        if (! $user || (int) $linkUserId !== (int) $user->id) {
            return redirect()->route('login')->withErrors([
                'oauth' => 'Sesi tautan akun Google kedaluwarsa. Silakan masuk kembali dan ulangi.',
            ]);
        }

        if ($request->filled('error')) {
            return redirect()->route('profile.edit')->withErrors([
                'oauth' => 'Penautan akun Google dibatalkan.',
            ]);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            return redirect()->route('profile.edit')->withErrors([
                'oauth' => 'Gagal memverifikasi akun Google. Silakan coba lagi.',
            ]);
        }

        $googleEmail = strtolower(trim((string) $googleUser->getEmail()));
        $googleId = trim((string) $googleUser->getId());

        if ($googleEmail === '' || $googleId === '') {
            return redirect()->route('profile.edit')->withErrors([
                'oauth' => 'Akun Google tidak menyertakan email atau ID yang valid.',
            ]);
        }

        return $this->completeGoogleLinking(
            $request,
            $user,
            $googleId,
            $googleEmail,
            $googleUser->getAvatar()
        );
    }

    protected function completeGoogleAuthentication(
        Request $request,
        string $googleId,
        string $googleEmail,
        string $rawName,
        ?string $avatar,
        string $fallbackRoute,
        ?string $alternateGoogleId = null
    ): RedirectResponse {
        $googleIds = array_values(array_filter([$googleId, $alternateGoogleId]));

        $user = User::whereIn('google_id', $googleIds)->first()
            ?? User::whereRaw('LOWER(email) = ?', [$googleEmail])->first();

        if ($user) {
            if (! $user->is_active) {
                app(ActivityLogger::class)->log('auth', 'login_failed', "Percobaan login Google akun nonaktif ({$googleEmail})", [
                    'user' => $user,
                    'subject_label' => $user->email,
                    'request' => $request,
                ]);

                return redirect()->route($fallbackRoute)->withErrors([
                    'oauth' => 'Akun Anda sedang nonaktif. Silakan hubungi Owner tim.',
                ]);
            }

            $user->forceFill([
                'google_id' => $user->google_id ?: $googleId,
                'avatar' => $avatar ?: $user->avatar,
                'email_verified_at' => $user->email_verified_at ?: now(),
            ])->save();
            $wasRegistered = false;
        } else {
            if (! config('auth.allow_public_registration', true)) {
                app(ActivityLogger::class)->log('auth', 'register_blocked', "Percobaan pendaftaran Google ditolak karena registrasi publik nonaktif ({$googleEmail})", [
                    'actor_email' => $googleEmail,
                    'subject_label' => $googleEmail,
                    'request' => $request,
                ]);

                return redirect()->route('login')->withErrors([
                    'oauth' => 'Akun Google Anda belum terdaftar. Pendaftaran publik dinonaktifkan—silakan hubungi Owner tim.',
                ]);
            }

            $safeName = Str::limit(trim($rawName) !== '' ? trim($rawName) : Str::before($googleEmail, '@'), 120, '');

            $user = User::create([
                'name' => $safeName,
                'email' => $googleEmail,
                'google_id' => $googleId,
                'avatar' => $avatar,
                'password' => null,
                'global_role' => 'member',
                'is_active' => true,
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();

            event(new Registered($user));
            $wasRegistered = true;
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        app(ActivityLogger::class)->log(
            'auth',
            $wasRegistered ? 'google_registered' : 'google_login',
            $wasRegistered
                ? "{$user->name} mendaftar & masuk via Google ({$user->email})"
                : "{$user->name} masuk ke sistem via Google",
            [
                'user' => $user,
                'subject' => $user,
                'subject_label' => $user->email,
                'request' => $request,
            ]
        );

        return app(MenuAccessService::class)->intendedRedirect($user, $request);
    }

    protected function completeGoogleLinking(
        Request $request,
        User $user,
        string $googleId,
        string $googleEmail,
        ?string $avatar,
        ?string $alternateGoogleId = null
    ): RedirectResponse {
        $googleIds = array_values(array_filter([$googleId, $alternateGoogleId]));

        if (User::whereIn('google_id', $googleIds)->where('id', '!=', $user->id)->exists()) {
            return redirect()->route('profile.edit')->withErrors([
                'oauth' => 'Akun Google ini sudah terhubung dengan akun pengguna lain.',
            ]);
        }

        if (User::whereRaw('LOWER(email) = ?', [$googleEmail])->where('id', '!=', $user->id)->exists()) {
            return redirect()->route('profile.edit')->withErrors([
                'oauth' => 'Email Google ini sudah digunakan oleh akun pengguna lain di sistem.',
            ]);
        }

        $user->forceFill([
            'google_id' => $googleId,
            'avatar' => $avatar ?: $user->avatar,
            'email_verified_at' => $user->email_verified_at ?: now(),
        ])->save();

        app(ActivityLogger::class)->log('profile', 'google_connected', "{$user->name} menautkan akun Google ({$googleEmail})", [
            'user' => $user,
            'subject' => $user,
            'subject_label' => $googleEmail,
            'request' => $request,
        ]);

        return redirect()->route('profile.edit')->with('status', 'google-connected');
    }

    protected function isGoogleConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }
}
