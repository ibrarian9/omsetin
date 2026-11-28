<?php

namespace App\Http\Middleware;

use App\Models\Team;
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
            $currentSessionTeam = session('active_team_id');
            $canAccessAll = $user->canAccessAllTeams();

            if ($canAccessAll) {
                if (!$currentSessionTeam || $currentSessionTeam === 'none') {
                    $azizTeamId = Team::where('code', 'TIM-AZIZ')->value('id');
                    session(['active_team_id' => $azizTeamId ? (string) $azizTeamId : 'all']);
                }
                $availableTeams = Team::where('is_active', true)->select('id', 'code', 'name')->get();
            } else {
                $allowedIds = $user->activeTeamIds();
                if (empty($allowedIds)) {
                    session(['active_team_id' => 'none']);
                    $availableTeams = collect();
                } else {
                    if (!$currentSessionTeam || $currentSessionTeam === 'all' || $currentSessionTeam === 'none' || !in_array((int) $currentSessionTeam, $allowedIds, true)) {
                        session(['active_team_id' => (string) $allowedIds[0]]);
                    }
                    $availableTeams = Team::whereIn('id', $allowedIds)->where('is_active', true)->select('id', 'code', 'name')->get();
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
