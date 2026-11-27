<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $email = strtolower(trim((string) $this->string('email')));
        $existingUser = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($existingUser && ! $existingUser->is_active) {
            app(ActivityLogger::class)->log('auth', 'login_failed', "Percobaan login akun nonaktif ({$email})", [
                'user' => $existingUser,
                'actor_email' => $existingUser->email,
                'subject_label' => $existingUser->email,
                'meta' => ['reason' => 'inactive_user'],
            ]);

            throw ValidationException::withMessages([
                'email' => 'Akun Anda sedang nonaktif. Silakan hubungi Owner tim.',
            ]);
        }

        if ($existingUser && is_null($existingUser->password)) {
            app(ActivityLogger::class)->log('auth', 'login_failed', "Percobaan login password pada akun Google ({$existingUser->email})", [
                'user' => $existingUser,
                'actor_email' => $existingUser->email,
                'subject_label' => $existingUser->email,
                'meta' => ['reason' => 'google_only_account'],
            ]);

            throw ValidationException::withMessages([
                'email' => 'Akun ini terdaftar melalui Google. Silakan klik Masuk dengan Google atau gunakan Lupa Password untuk membuat kata sandi.',
            ]);
        }

        $credentials = [
            'email' => $existingUser?->email ?? $email,
            'password' => $this->input('password'),
        ];

        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            app(ActivityLogger::class)->log('auth', 'login_failed', "Login gagal karena kata sandi atau email salah ({$email})", [
                'user' => $existingUser,
                'actor_name' => $existingUser?->name ?? 'Tamu',
                'actor_email' => $existingUser?->email ?? $email,
                'subject_label' => $existingUser?->email ?? $email,
                'meta' => ['reason' => 'invalid_credentials'],
            ]);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
