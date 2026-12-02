<?php

namespace App\Http\Middleware;

use App\Services\MenuAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMenuAccess
{
    public function __construct(
        protected MenuAccessService $menuAccess
    ) {}

    public function handle(Request $request, Closure $next, string ...$menuKeys): Response
    {
        $user = $request->user();

        if (!$user) {
            return $next($request);
        }

        if ($user->isOwner()) {
            return $next($request);
        }

        $teamId = $this->menuAccess->resolveSessionTeamId($request);

        foreach ($menuKeys as $menuKey) {
            if (!$this->menuAccess->canAccessMenu($user, $menuKey, $teamId)) {
                $label = $this->menuAccess->menuLabel($menuKey);
                abort(403, "Akses ke menu {$label} dibatasi oleh Super Admin.");
            }
        }

        return $next($request);
    }
}

