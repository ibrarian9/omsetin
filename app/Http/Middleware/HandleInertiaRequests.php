<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $activeTeamId = $user?->currentTeamId();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'has_password' => filled($user?->password),
                'is_team_finance' => $user?->isTeamFinance($activeTeamId) ?? false,
                'is_team_leader' => $user?->isTeamLeader($activeTeamId) ?? false,
                'permissions' => $user ? $user->teamPermissionProfile($activeTeamId) : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }
}
