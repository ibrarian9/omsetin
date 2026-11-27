<?php

namespace App\Http\Controllers;

use App\Models\Team;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Resolve validated table row limit (default 20, options 20 / 50 / 100).
     */
    protected function resolvePerPage(Request $request, array $allowed = [20, 50, 100], int $default = 20): int
    {
        $requested = (int) $request->query('per_page', $default);

        return in_array($requested, $allowed, true) ? $requested : $default;
    }

    /**
     * Resolve scoped team ID safely for the authenticated user.
     * Returns null only for Owner / Accounting when viewing all teams consolidated.
     * Returns -1 when a restricted member has no active team membership (yields zero rows).
     */
    protected function resolveScopedTeamId(Request $request, mixed $requestedTeamId = null): ?int
    {
        $user = $request->user();
        if (!$user) {
            return -1;
        }

        if ($user->canAccessAllTeams()) {
            $candidate = $requestedTeamId !== null && $requestedTeamId !== ''
                ? (string) $requestedTeamId
                : (string) session('active_team_id', '');

            if ($candidate === '' || $candidate === 'none') {
                $azizTeam = Team::where('code', 'TIM-AZIZ')->first();
                return $azizTeam ? (int) $azizTeam->id : null;
            }

            return $candidate === 'all' ? null : (int) $candidate;
        }

        $allowedIds = $user->activeTeamIds();
        if (empty($allowedIds)) {
            return -1;
        }

        if ($requestedTeamId !== null && $requestedTeamId !== '' && $requestedTeamId !== 'all' && $requestedTeamId !== 'none') {
            $reqId = (int) $requestedTeamId;
            if (!in_array($reqId, $allowedIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke tim lain.');
            }
            return $reqId;
        }

        $sessionTeam = session('active_team_id');
        if ($sessionTeam && is_numeric($sessionTeam) && in_array((int) $sessionTeam, $allowedIds, true)) {
            return (int) $sessionTeam;
        }

        return $allowedIds[0];
    }
}
