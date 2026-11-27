<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $hasPassword = filled($request->user()?->password);

        $validated = $request->validate([
            'current_password' => $hasPassword ? ['required', 'current_password'] : ['nullable'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $user = $request->user();
        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        app(ActivityLogger::class)->log(
            'profile',
            'password_updated',
            $hasPassword
                ? "{$user->name} memperbarui kata sandi akun"
                : "{$user->name} mengaktifkan kata sandi lokal",
            [
                'user' => $user,
                'subject' => $user,
                'subject_label' => $user->email,
                'request' => $request,
            ]
        );

        return back()->with('status', 'password-updated');
    }
}
