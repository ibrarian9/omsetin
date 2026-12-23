<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\Team;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ProfileController extends Controller
{
    /**
     * Display the user's profile, team membership, security & active sessions page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $user->load(['teams' => fn ($q) => $q->orderBy('teams.name')]);

        $memberships = $user->teams->map(function (Team $team) use ($user) {
            $isLeader = $team->pivot?->team_role === 'leader' || (int) $team->leader_user_id === (int) $user->id;
            $isFinance = (bool) ($team->pivot?->is_finance) || $team->pivot?->team_role === 'finance';
            $isAdv = $isLeader || (! $isFinance && ((bool) ($team->pivot?->is_advertiser) || $team->pivot?->team_role === 'advertiser'));
            $isJd = ! $isLeader && ! $isFinance && (bool) ($team->pivot?->is_junior_dealer);
            $isCs = (bool) ($team->pivot?->is_cs) || $team->pivot?->team_role === 'cs';

            $roles = [];
            if ($isLeader) {
                $roles[] = 'Dealer';
            } elseif ($isFinance) {
                $roles[] = 'Finance Tim';
            } elseif ($isAdv) {
                $roles[] = $isJd ? 'JD • Modal Sendiri' : 'Advertiser • Tagihan JD';
            }
            if ($isCs) {
                $roles[] = $isAdv ? 'CS Mandiri' : 'Customer Service';
            }

            $billingTier = null;
            if ($isLeader || $isAdv) {
                $billingTier = $isLeader ? 'Entry Dealer' : 'Tagihan JD';
            }

            return [
                'team_id' => $team->id,
                'team_name' => $team->name,
                'team_code' => $team->code,
                'team_active' => (bool) $team->is_active,
                'member_active' => (bool) ($team->pivot?->is_active ?? false),
                'role_label' => ! empty($roles) ? implode(' • ', $roles) : 'Anggota Tim',
                'billing_tier' => $billingTier,
                'is_leader' => $isLeader,
                'is_junior_dealer' => $isJd,
            ];
        })->values();

        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            'googleEnabled' => filled(config('services.google.client_id')) && filled(config('services.google.client_secret')),
            'firebaseEnabled' => filled(config('services.firebase.project_id')),
            'hasPassword' => filled($user->password),
            'memberships' => $memberships,
            'sessions' => $this->resolveActiveSessions($request),
            'sessionDriver' => config('session.driver'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $oldName = (string) $user->name;
        $oldEmail = (string) $user->email;
        $newEmail = trim((string) $validated['email']);

        $user->name = trim((string) $validated['name']);
        $user->email = $newEmail;

        if (strtolower($oldEmail) !== strtolower($newEmail)) {
            $user->email_verified_at = null;
        }

        $user->save();

        app(ActivityLogger::class)->log('profile', 'profile_updated', "{$user->name} memperbarui profil akun", [
            'user' => $user,
            'subject' => $user,
            'subject_label' => $user->email,
            'before' => ['name' => $oldName, 'email' => $oldEmail],
            'after' => ['name' => $user->name, 'email' => $user->email],
            'request' => $request,
        ]);

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Log out from other browser sessions across devices.
     */
    public function destroyOtherSessions(Request $request): RedirectResponse
    {
        $user = $request->user();
        $hasPassword = filled($user->password);

        if ($hasPassword) {
            $request->validate([
                'password' => ['required', 'current_password'],
            ]);

            Auth::logoutOtherDevices((string) $request->input('password'));
        } else {
            $request->validate([
                'confirm_disconnect' => ['accepted'],
            ]);
        }

        if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        app(ActivityLogger::class)->log('profile', 'other_sessions_cleared', "{$user->name} mengeluarkan semua sesi perangkat lain", [
            'user' => $user,
            'subject' => $user,
            'subject_label' => $user->email,
            'request' => $request,
        ]);

        return Redirect::route('profile.edit')->with('status', 'sessions-cleared');
    }

    /**
     * Delete the user's account safely.
     */
    public function destroy(Request $request): SymfonyResponse
    {
        $user = $request->user();

        if (filled($user->password)) {
            $request->validate([
                'password' => ['required', 'current_password'],
            ]);
        } else {
            $request->validate([
                'confirm_email' => ['required', 'string'],
            ]);

            if (strtolower(trim((string) $request->input('confirm_email'))) !== strtolower((string) $user->email)) {
                throw ValidationException::withMessages([
                    'confirm_email' => 'Email konfirmasi tidak sesuai dengan email akun Anda.',
                ]);
            }
        }

        if (Team::where('leader_user_id', $user->id)->where('is_active', true)->exists()) {
            $errorField = filled($user->password) ? 'password' : 'confirm_email';
            throw ValidationException::withMessages([
                $errorField => 'Akun ini menjabat sebagai Dealer aktif sebuah tim. Alihkan kepemilikan tim terlebih dahulu sebelum menghapus akun.',
            ]);
        }

        app(ActivityLogger::class)->log('profile', 'account_deleted', "{$user->name} menghapus akun miliknya sendiri ({$user->email})", [
            'user' => $user,
            'subject' => $user,
            'subject_label' => $user->email,
            'request' => $request,
        ]);

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Inertia::location(Redirect::to('/'));
    }

    protected function resolveActiveSessions(Request $request): array
    {
        if (config('session.driver') !== 'database' || ! Schema::hasTable('sessions')) {
            return [];
        }

        return DB::table('sessions')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('last_activity')
            ->get()
            ->map(function ($session) use ($request) {
                $ua = (string) ($session->user_agent ?? '');
                $parsed = $this->parseUserAgent($ua);

                return [
                    'id' => $session->id,
                    'ip_address' => $session->ip_address ?: '-',
                    'is_current_device' => $session->id === $request->session()->getId(),
                    'is_desktop' => $parsed['is_desktop'],
                    'platform' => $parsed['platform'],
                    'browser' => $parsed['browser'],
                    'last_active' => Carbon::createFromTimestamp((int) $session->last_activity)
                        ->locale('id')
                        ->diffForHumans(),
                ];
            })
            ->values()
            ->all();
    }

    protected function parseUserAgent(string $ua): array
    {
        $lower = strtolower($ua);
        $isMobile = str_contains($lower, 'mobile') || str_contains($lower, 'android') || str_contains($lower, 'iphone') || str_contains($lower, 'ipad');

        $platform = match (true) {
            str_contains($lower, 'windows') => 'Windows',
            str_contains($lower, 'iphone') || str_contains($lower, 'ipad') || str_contains($lower, 'ios') => 'iOS',
            str_contains($lower, 'android') => 'Android',
            str_contains($lower, 'macintosh') || str_contains($lower, 'mac os') => 'macOS',
            str_contains($lower, 'linux') => 'Linux',
            default => 'Perangkat Lain',
        };

        $browser = match (true) {
            str_contains($lower, 'edg/') || str_contains($lower, 'edge/') => 'Microsoft Edge',
            str_contains($lower, 'opr/') || str_contains($lower, 'opera') => 'Opera',
            str_contains($lower, 'chrome') || str_contains($lower, 'crios') => 'Chrome',
            str_contains($lower, 'firefox') || str_contains($lower, 'fxios') => 'Firefox',
            str_contains($lower, 'safari') => 'Safari',
            default => $ua !== '' ? 'Browser Web' : 'Sesi Aplikasi',
        };

        return [
            'is_desktop' => ! $isMobile,
            'platform' => $platform,
            'browser' => $browser,
        ];
    }
}
