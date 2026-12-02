<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\MenuAccessService;
use Closure;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response|RedirectResponse
    {
        if (! config('auth.allow_public_registration', true)) {
            return redirect()->route('login')->withErrors([
                'email' => 'Pendaftaran akun publik dinonaktifkan. Silakan hubungi Owner tim untuk pembuatan akun.',
            ]);
        }

        return Inertia::render('Auth/Register', [
            'canResetPassword' => Route::has('password.request'),
            'canRegister' => Route::has('register'),
            'googleEnabled' => filled(config('services.google.client_id')) && filled(config('services.google.client_secret')),
            'firebaseEnabled' => filled(config('services.firebase.project_id')),
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        if (! config('auth.allow_public_registration', true)) {
            abort(403, 'Pendaftaran akun baru dinonaktifkan oleh administrator.');
        }
        $request->validate([
            'name' => 'required|string|max:120',
            'email' => [
                'required',
                'string',
                'email',
                'max:150',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $normalized = strtolower(trim((string) $value));
                    if (User::whereRaw('LOWER(email) = ?', [$normalized])->exists()) {
                        $fail('Email ini sudah terdaftar. Silakan masuk ke akun Anda.');
                    }
                },
            ],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => trim((string) $request->name),
            'email' => strtolower(trim((string) $request->email)),
            'password' => Hash::make($request->password),
            'global_role' => 'member',
            'is_active' => true,
        ]);

        event(new Registered($user));

        Auth::login($user);

        app(ActivityLogger::class)->log('auth', 'user_registered', "Akun baru terdaftar: {$user->name} ({$user->email})", [
            'user' => $user,
            'subject' => $user,
            'subject_label' => $user->email,
            'request' => $request,
        ]);

        return app(MenuAccessService::class)->intendedRedirect($user, $request);
    }
}
