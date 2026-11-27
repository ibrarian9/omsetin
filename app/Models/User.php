<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'google_id', 'avatar', 'password', 'global_role', 'cs_code', 'aliases_json', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'aliases_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_user')
            ->withPivot(['id', 'team_role', 'is_advertiser', 'is_junior_dealer', 'is_cs', 'is_finance', 'daily_order_target', 'daily_box_target', 'handling_mode', 'joined_at', 'left_at', 'is_active'])
            ->withTimestamps();
    }

    public function teamUsers(): HasMany
    {
        return $this->hasMany(TeamUser::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'cs_user_id');
    }

    public function createdOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'created_by_user_id');
    }

    /**
     * All active team IDs accessible to this user.
     *
     * @return array<int>
     */
    public function activeTeamIds(): array
    {
        if ($this->canAccessAllTeams()) {
            return Team::where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $pivotTeamIds = $this->teamUsers()
            ->where('is_active', true)
            ->pluck('team_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $ledTeamIds = Team::where('leader_user_id', $this->id)
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique(array_merge($pivotTeamIds, $ledTeamIds)));
    }

    public function activeMembershipForTeam(int $teamId): ?TeamUser
    {
        return $this->teamUsers()
            ->where('team_id', $teamId)
            ->where('is_active', true)
            ->first();
    }

    public function currentTeamId(): ?int
    {
        $sessionTeam = session('active_team_id');
        if ($sessionTeam && $sessionTeam !== 'all' && $sessionTeam !== 'none' && is_numeric($sessionTeam)) {
            $teamId = (int) $sessionTeam;
            if ($this->canAccessAllTeams() || in_array($teamId, $this->activeTeamIds(), true)) {
                return $teamId;
            }
        }

        $teamIds = $this->activeTeamIds();

        return $teamIds[0] ?? null;
    }

    public function currentTeamRole(): ?string
    {
        $teamId = $this->currentTeamId();
        if (!$teamId) {
            return null;
        }

        if ($this->isTeamLeader($teamId)) {
            return 'leader';
        }

        $membership = $this->activeMembershipForTeam($teamId);

        return $membership?->team_role;
    }

    public function isOwner(): bool
    {
        return $this->global_role === 'owner';
    }

    public function isAccounting(): bool
    {
        return $this->global_role === 'accounting';
    }

    public function isTeamLeader(?int $teamId = null): bool
    {
        $pivotQuery = $this->teamUsers()
            ->where('is_active', true)
            ->where('team_role', 'leader');

        if ($teamId !== null) {
            $pivotQuery->where('team_id', $teamId);
        }

        if ($pivotQuery->exists()) {
            return true;
        }

        $teamQuery = Team::where('leader_user_id', $this->id)->where('is_active', true);
        if ($teamId !== null) {
            $teamQuery->where('id', $teamId);
        }

        return $teamQuery->exists();
    }

    public function isLeader(): bool
    {
        return $this->isOwner() || $this->isTeamLeader($this->currentTeamId());
    }

    public function canAccessAllTeams(): bool
    {
        return in_array($this->global_role, ['owner', 'accounting'], true);
    }

    /**
     * Active team IDs where this user holds a per-team Finance role.
     *
     * @return array<int>
     */
    public function managedFinanceTeamIds(): array
    {
        return $this->teamUsers()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('is_finance', true)
                    ->orWhere('team_role', 'finance');
            })
            ->pluck('team_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function isTeamFinance(?int $teamId = null): bool
    {
        $query = $this->teamUsers()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('is_finance', true)
                    ->orWhere('team_role', 'finance');
            });

        if ($teamId !== null) {
            $query->where('team_id', $teamId);
        }

        return $query->exists();
    }

    public function canManageTeamFinance(?int $teamId = null): bool
    {
        if ($this->isOwner() || $this->isAccounting()) {
            return true;
        }

        return $this->isTeamFinance($teamId);
    }

    /**
     * Full data manager within team: Owner, Accounting, Ketua Tim (Dealer), and Finance Tim
     * can edit, verify, reconcile, and delete all data in their authorized team(s).
     */
    public function canManageTeamData(?int $teamId = null): bool
    {
        if ($this->isOwner() || $this->isAccounting()) {
            return true;
        }

        if ($teamId !== null && $teamId <= 0) {
            return false;
        }

        return $this->isTeamFinance($teamId) || $this->isTeamLeader($teamId);
    }

    /**
     * Normalized role & permission profile for controllers and frontend Inertia UI.
     *
     * @return array<string, mixed>
     */
    public function teamPermissionProfile(?int $teamId = null): array
    {
        if ($this->canAccessAllTeams()) {
            return [
                'is_manager' => true,
                'can_manage_all_data' => true,
                'can_edit_orders' => true,
                'can_delete_orders' => true,
                'can_edit_ads' => true,
                'can_delete_ads' => true,
                'can_verify_ads' => true,
                'can_reconcile_cod' => true,
                'can_manage_jd_payouts' => true,
                'can_manage_ai_settings' => true,
                'can_input_order' => true,
                'can_input_ads' => true,
                'lock_advertiser_to_self' => false,
                'lock_cs_to_self' => false,
                'role_summary' => $this->isOwner() ? 'Owner' : 'Akuntansi Pusat',
                'is_advertiser' => false,
                'is_junior_dealer' => false,
                'is_cs' => false,
                'handling_mode' => 'manager',
                'team_role' => $this->global_role,
                'has_active_team' => true,
            ];
        }

        $resolvedTeamId = ($teamId !== null && $teamId > 0) ? $teamId : $this->currentTeamId();
        $activeTeamIds = $this->activeTeamIds();

        if (!$resolvedTeamId || !in_array($resolvedTeamId, $activeTeamIds, true)) {
            return [
                'is_manager' => false,
                'can_manage_all_data' => false,
                'can_edit_orders' => false,
                'can_delete_orders' => false,
                'can_edit_ads' => false,
                'can_delete_ads' => false,
                'can_verify_ads' => false,
                'can_reconcile_cod' => false,
                'can_manage_jd_payouts' => false,
                'can_manage_ai_settings' => false,
                'can_input_order' => false,
                'can_input_ads' => false,
                'lock_advertiser_to_self' => false,
                'lock_cs_to_self' => false,
                'role_summary' => 'Belum Terhubung Tim',
                'is_advertiser' => false,
                'is_junior_dealer' => false,
                'is_cs' => false,
                'handling_mode' => 'unassigned',
                'team_role' => null,
                'has_active_team' => false,
            ];
        }

        $isLeader = $this->isTeamLeader($resolvedTeamId);
        $isFinance = $this->isTeamFinance($resolvedTeamId);

        if ($isLeader || $isFinance) {
            return [
                'is_manager' => true,
                'can_manage_all_data' => true,
                'can_edit_orders' => true,
                'can_delete_orders' => true,
                'can_edit_ads' => true,
                'can_delete_ads' => true,
                'can_verify_ads' => true,
                'can_reconcile_cod' => true,
                'can_manage_jd_payouts' => true,
                'can_manage_ai_settings' => true,
                'can_input_order' => true,
                'can_input_ads' => true,
                'lock_advertiser_to_self' => false,
                'lock_cs_to_self' => false,
                'role_summary' => $isLeader ? 'Dealer / Ketua Tim' : 'Finance Tim',
                'is_advertiser' => $isLeader,
                'is_junior_dealer' => false,
                'is_cs' => false,
                'handling_mode' => $isLeader ? 'leader' : 'finance',
                'team_role' => $isLeader ? 'leader' : 'finance',
                'has_active_team' => true,
            ];
        }

        $membership = $this->activeMembershipForTeam($resolvedTeamId);
        $isAdv = (bool) ($membership?->is_advertiser || $membership?->team_role === 'advertiser');
        $isJd = (bool) ($membership?->is_junior_dealer ?? false);
        $isCs = (bool) ($membership?->is_cs || $membership?->team_role === 'cs');
        $handlingMode = (string) ($membership?->handling_mode ?: ($isAdv && $isCs ? 'self_cs' : 'shared_cs'));

        $lockAdvToSelf = $isAdv;
        $lockCsToSelf = ($isCs && !$isAdv) || ($isAdv && $isCs && $handlingMode === 'self_cs');

        $roleSummary = match (true) {
            $isJd && $isCs => 'JD • Modal Sendiri & CS Mandiri',
            $isJd => 'Junior Dealer • Modal Sendiri',
            $isAdv && $isCs => 'Advertiser • CS Mandiri',
            $isAdv => 'Advertiser • Modal Tim',
            $isCs => 'Customer Service',
            default => 'Anggota Tim',
        };

        return [
            'is_manager' => false,
            'can_manage_all_data' => false,
            'can_edit_orders' => false,
            'can_delete_orders' => false,
            'can_edit_ads' => false,
            'can_delete_ads' => false,
            'can_verify_ads' => false,
            'can_reconcile_cod' => false,
            'can_manage_jd_payouts' => false,
            'can_manage_ai_settings' => false,
            'can_input_order' => $isAdv || $isCs,
            'can_input_ads' => $isAdv,
            'lock_advertiser_to_self' => $lockAdvToSelf,
            'lock_cs_to_self' => $lockCsToSelf,
            'role_summary' => $roleSummary,
            'is_advertiser' => $isAdv,
            'is_junior_dealer' => $isJd,
            'is_cs' => $isCs,
            'handling_mode' => $handlingMode,
            'team_role' => $membership?->team_role,
            'has_active_team' => true,
        ];
    }
}
