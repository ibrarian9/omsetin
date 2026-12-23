<?php

namespace App\Http\Middleware;

use App\Services\ReferenceDataCache;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class SetActiveTeamContext
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $refCache = app(ReferenceDataCache::class);
            $allActiveTeams = $refCache->activeTeams();
            $currentSessionTeam = session('active_team_id');
            $canAccessAll = $user->canAccessAllTeams();

            if ($canAccessAll) {
                if (!$currentSessionTeam || $currentSessionTeam === 'none') {
                    $azizTeamId = $refCache->defaultTeamId();
                    session(['active_team_id' => $azizTeamId ? (string) $azizTeamId : 'all']);
                }
                $availableTeams = $allActiveTeams->map(fn ($t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                ])->values();
            } else {
                $allowedIds = $user->activeTeamIds();
                if (empty($allowedIds)) {
                    session(['active_team_id' => 'none']);
                    $availableTeams = collect();
                } else {
                    if (!$currentSessionTeam || $currentSessionTeam === 'all' || $currentSessionTeam === 'none' || !in_array((int) $currentSessionTeam, $allowedIds, true)) {
                        session(['active_team_id' => (string) $allowedIds[0]]);
                    }
                    $allowedSet = array_flip($allowedIds);
                    $availableTeams = $allActiveTeams
                        ->filter(fn ($t) => isset($allowedSet[(int) $t->id]))
                        ->map(fn ($t) => [
                            'id' => $t->id,
                            'code' => $t->code,
                            'name' => $t->name,
                        ])
                        ->values();
                }
            }

            Inertia::share([
                'teamContext' => [
                    'activeTeamId' => session('active_team_id', $canAccessAll ? 'all' : 'none'),
                    'canAccessAll' => $canAccessAll,
                    'availableTeams' => $availableTeams,
                ],
            ]);
        }

        return $next($request);
    }
}
