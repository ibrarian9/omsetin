<?php

namespace App\Actions\Cs;

use App\Models\CsWhatsappSession;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use App\Services\WhatsAppBridgeService;
use Illuminate\Auth\Access\AuthorizationException;

class ResolveCsTargetAction
{
    public function __construct(
        protected WhatsAppBridgeService $bridge
    ) {}

    public function canAccessTarget(User $actor, int $teamId, int $csUserId): bool
    {
        if ($teamId <= 0 || $csUserId <= 0) {
            return false;
        }

        $team = Team::whereKey($teamId)->where('is_active', true)->first();
        if (!$team) {
            return false;
        }

        $isManager = $actor->canManageTeamData($teamId);
        if (!$isManager) {
            $profile = $actor->teamPermissionProfile($teamId);
            if (!$profile['has_active_team'] || !$profile['can_input_cs_report']) {
                return false;
            }
            if ((int) $actor->id !== $csUserId) {
                return false;
            }

            return true;
        }

        if ($actor->isOwner() && (int) $actor->id === $csUserId) {
            return true;
        }

        return TeamUser::where('team_id', $teamId)
            ->where('user_id', $csUserId)
            ->where('is_active', true)
            ->exists() || (int) $team->leader_user_id === $csUserId;
    }

    /**
     * Resolve authorized team, CS user, and persistent WA session record.
     *
     * @return array{team: Team, csUser: User, session: CsWhatsappSession}
     */
    public function resolveAndEnsureSession(User $actor, int $teamId, int $csUserId): array
    {
        if (!$this->canAccessTarget($actor, $teamId, $csUserId)) {
            throw new AuthorizationException('Anda tidak memiliki izin mengelola sesi WhatsApp CS untuk target ini.');
        }

        $team = Team::findOrFail($teamId);
        $csUser = User::findOrFail($csUserId);
        $sessionKey = $this->bridge->buildSessionKey($csUser->id);

        $session = CsWhatsappSession::firstOrCreate(
            ['cs_user_id' => $csUser->id],
            [
                'team_id' => $team->id,
                'session_key' => $sessionKey,
                'status' => 'disconnected',
            ]
        );

        if ((int) $session->team_id !== (int) $team->id) {
            $session->update(['team_id' => $team->id]);
        }

        return [
            'team' => $team,
            'csUser' => $csUser,
            'session' => $session,
        ];
    }
}

