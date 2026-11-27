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

            if ($user->canAccessAllTeams()) {
                if (!$currentSessionTeam || $currentSessionTeam === 'none') {
                    session(['active_team_id' => $azizTeamId ?? 'all']);
                }
            } else {
                $allowedIds = $user->activeTeamIds();
                if (empty($allowedIds)) {
                    session(['active_team_id' => 'none']);
                } elseif (!$currentSessionTeam || $currentSessionTeam === 'all' || $currentSessionTeam === 'none' || !in_array((int) $currentSessionTeam, $allowedIds, true)) {
                    session(['active_team_id' => (string) $allowedIds[0]]);
                }
            }

            // Teams list for switcher
            $availableTeams = $user->canAccessAllTeams()
                ? Team::where('is_active', true)->select('id', 'code', 'name')->get()
                : Team::whereIn('id', $user->activeTeamIds())->select('id', 'code', 'name')->get();

            Inertia::share([
                'teamContext' => [
                    'activeTeamId' => session('active_team_id', $user->canAccessAllTeams() ? 'all' : 'none'),
                    'canAccessAll' => $user->canAccessAllTeams(),
                    'availableTeams' => $availableTeams,
                ],
            ]);
        }

        return $next($request);
    }
}
