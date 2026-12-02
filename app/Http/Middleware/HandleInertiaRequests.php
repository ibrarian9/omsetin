<?php

namespace App\Http\Middleware;

use App\Services\MenuAccessService;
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
        $authCtx = $user?->resolveInertiaAuthContext();
        $menuAccess = app(MenuAccessService::class);
        $activeTeamId = $authCtx['active_team_id'] ?? null;

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user,
                'has_password' => filled($user?->password),
                'is_team_finance' => $authCtx['is_team_finance'] ?? false,
                'is_team_leader' => $authCtx['is_team_leader'] ?? false,
                'permissions' => $authCtx['permissions'] ?? null,
                'allowed_menus' => $user ? $menuAccess->allowedMenusForUser($user, $activeTeamId) : [],
                'effective_role_key' => $user ? $menuAccess->resolveEffectiveRoleKey($user, $activeTeamId) : null,
                'home_route' => $user ? $menuAccess->firstAccessibleRouteName($user, $activeTeamId) : 'dashboard',
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }
}
