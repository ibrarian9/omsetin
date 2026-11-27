<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        $mode = $request->query('mode') === 'register' ? 'register' : 'login';
        session(['google_auth_mode' => $mode]);

        if (! $this->isGoogleConfigured()) {
            return redirect()->route($mode)->withErrors([
                'oauth' => 'Login & daftar via Google belum dikonfigurasi (.env: GOOGLE_CLIENT_ID & GOOGLE_CLIENT_SECRET). Silakan gunakan opsi Email & Password.',
            ]);
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $mode = session('google_auth_mode', 'login');
        session()->forget('google_auth_mode');
        $fallbackRoute = $mode === 'register' ? 'register' : 'login';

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

        $user = User::where('google_id', $googleId)->first()
            ?? User::where('email', $googleEmail)->first();

        if ($user) {
            if (! $user->is_active) {
                return redirect()->route($fallbackRoute)->withErrors([
                    'oauth' => 'Akun Anda sedang nonaktif. Silakan hubungi Owner tim.',
                ]);
            }

            $user->forceFill([
                'google_id' => $user->google_id ?: $googleId,
                'avatar' => $googleUser->getAvatar() ?: $user->avatar,
                'email_verified_at' => $user->email_verified_at ?: now(),
            ])->save();
        } else {
            $rawName = trim((string) $googleUser->getName());
            $safeName = Str::limit($rawName !== '' ? $rawName : Str::before($googleEmail, '@'), 120, '');

            $user = User::create([
                'name' => $safeName,
                'email' => $googleEmail,
                'google_id' => $googleId,
                'avatar' => $googleUser->getAvatar(),
                'password' => null,
                'global_role' => 'member',
                'is_active' => true,
            ]);

            $user->forceFill(['email_verified_at' => now()])->save();

            event(new Registered($user));
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    protected function isGoogleConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }
}

