<?php

namespace App\Actions\Orders;

use App\Models\Team;
use App\Models\User;

class AuthorizeOrderInputRowAction
{
    /**
     * Enforce role-based input boundaries:
     * - Owner, Accounting, Ketua Tim, Finance Tim: unrestricted within authorized teams.
     * - CS: can only input orders under their own cs_user_id.
     * - Advertiser / JD: can only input orders under their own advertiser_user_id (and own cs_user_id if self_cs).
     */
    public function execute(User $user, Team $team, array $row): void
    {
        $teamId = (int) $team->id;
        if ($user->canManageTeamData($teamId)) {
            return;
        }

        $profile = $user->teamPermissionProfile($teamId);
        if (!$profile['has_active_team'] || !$profile['can_input_order']) {
            abort(403, 'Akun Anda belum memiliki izin menginput order di tim ini.');
        }

        $csUserId = (int) ($row['cs_user_id'] ?? 0);
        $advUserId = !empty($row['advertiser_user_id']) ? (int) $row['advertiser_user_id'] : null;

        if ($profile['lock_cs_to_self'] && $csUserId !== (int) $user->id) {
            abort(403, 'Sesuai batasan peran Anda, Anda hanya dapat menginput order untuk akun CS Anda sendiri.');
        }

        if ($profile['lock_advertiser_to_self'] && $advUserId !== (int) $user->id) {
            abort(403, 'Sesuai batasan peran Anda, Anda hanya dapat menginput order atas nama akun pengiklan Anda sendiri.');
        }

        $team->loadMissing('activeMembers');

        if (!$profile['lock_cs_to_self']) {
            $validCs = $team->activeMembers->first(
                fn ($m) => (int) $m->id === $csUserId && ($m->pivot?->is_cs || $m->pivot?->team_role === 'cs')
            );
            if (!$validCs) {
                abort(403, 'CS yang dipilih harus merupakan CS aktif dalam tim Anda.');
            }
        }

        if (!$profile['lock_advertiser_to_self'] && $advUserId !== null) {
            $validAdv = $team->activeMembers->first(
                fn ($m) => (int) $m->id === $advUserId && ($m->pivot?->is_advertiser || in_array($m->pivot?->team_role, ['advertiser', 'leader'], true))
            );
            if (!$validAdv) {
                abort(403, 'Advertiser yang dipilih harus merupakan pengiklan aktif dalam tim Anda.');
            }
        }
    }
}

