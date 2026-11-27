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
            $azizTeam = Team::where('code', 'TIM-AZIZ')->first();
            $azizTeamId = $azizTeam ? (string) $azizTeam->id : null;

            if (!$currentSessionTeam) {
                if ($user->canAccessAllTeams()) {
                    session(['active_team_id' => $azizTeamId ?? 'all']);
                } else {
                    $defaultTeamId = $user->currentTeamId() ?? $azizTeamId;
                    session(['active_team_id' => $defaultTeamId ? (string)$defaultTeamId : ($azizTeamId ?? 'all')]);
                }
            }

            // Teams list for switcher
            $availableTeams = $user->canAccessAllTeams()
                ? Team::where('is_active', true)->select('id', 'code', 'name')->get()
                : $user->teams()->where('team_user.is_active', true)->select('teams.id', 'teams.code', 'teams.name')->get();

            Inertia::share([
                'teamContext' => [
                    'activeTeamId' => session('active_team_id', 'all'),
                    'canAccessAll' => $user->canAccessAllTeams(),
                    'availableTeams' => $availableTeams,
                ],
            ]);
        }

        return $next($request);
    }
}

