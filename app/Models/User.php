<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'google_id', 'avatar', 'password', 'global_role', 'cs_code', 'aliases_json', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Default attributes aligning fresh instances with DB defaults under strict mode.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'global_role' => 'member',
        'is_active' => true,
    ];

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

    public function csDailyReports(): HasMany
    {
        return $this->hasMany(CsDailyReport::class, 'cs_user_id');
    }

    public function whatsappSession(): HasOne
    {
        return $this->hasOne(CsWhatsappSession::class, 'cs_user_id');
    }

    public function googleContactAccount(): HasOne
    {
        return $this->hasOne(CsGoogleContactAccount::class, 'cs_user_id');
    }

    public function waChatLeads(): HasMany
    {
        return $this->hasMany(CsWaChatLead::class, 'cs_user_id');
    }

    public function createdOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'created_by_user_id');
    }

    public function menuPermission(): HasOne
    {
        return $this->hasOne(UserMenuPermission::class);
    }

    /**
     * Resolve and cache active memberships + led teams on the current HTTP Request
     * so repeated middleware/controller calls execute zero duplicate DB queries,
     * while leaking zero mutable state across Octane/RoadRunner requests.
     *
     * @return array{
     *     activeMemberships: Collection<int, TeamUser>,
     *     ledTeamIds: array<int>,
     *     activeTeamIds: array<int>
     * }
     */
    public function resolveTeamAccessSnapshot(): array
    {
        $request = app()->bound('request') ? request() : null;
        $cacheKey = 'omsetin.team_snapshot.' . $this->id;

        if ($request && $request->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        $activeMemberships = $this->teamUsers()
            ->where('is_active', true)
            ->get(['team_id', 'team_role', 'is_advertiser', 'is_junior_dealer', 'is_cs', 'is_finance', 'handling_mode']);

        $ledTeamIds = Team::where('leader_user_id', $this->id)
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $activeTeamIds = array_values(array_unique(array_merge(
            $activeMemberships->pluck('team_id')->map(fn ($id) => (int) $id)->all(),
            $ledTeamIds
        )));

        $snapshot = [
            'activeMemberships' => $activeMemberships,
            'ledTeamIds' => $ledTeamIds,
            'activeTeamIds' => $activeTeamIds,
        ];

        if ($request) {
            $request->attributes->set($cacheKey, $snapshot);
        }

        return $snapshot;
    }

    public function flushRequestTeamAccessCache(): void
    {
        if (app()->bound('request')) {
            request()->attributes->remove('omsetin.team_snapshot.' . $this->id);
        }
    }

    #[Scope]
    protected function csMembersForTeam(Builder $query, ?int $teamId): void
    {
        $query->where('global_role', 'member');
        if ($teamId === -1) {
            $query->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $query->whereHas('teams', fn (Builder $q) => $q->where('teams.id', $teamId)->where(function (Builder $sub) {
                $sub->where('team_user.is_cs', true)->orWhere('team_user.team_role', 'cs');
            }));
        }
    }

    #[Scope]
    protected function advertiserMembersForTeam(Builder $query, ?int $teamId): void
    {
        $query->where('global_role', 'member');
        if ($teamId === -1) {
            $query->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $query->whereHas('teams', fn (Builder $q) => $q->where('teams.id', $teamId)->where(function (Builder $sub) {
                $sub->where('team_user.is_advertiser', true)->orWhereIn('team_user.team_role', ['advertiser', 'leader']);
            }));
        }
    }

    /**
     * All active team IDs accessible to this user.
     *
     * @return array<int>
     */
    public function activeTeamIds(): array
    {
        if ($this->canAccessAllTeams()) {
            $request = app()->bound('request') ? request() : null;
            $key = 'omsetin.all_active_team_ids';
            if ($request && $request->attributes->has($key)) {
                return $request->attributes->get($key);
            }

            $ids = Team::where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($request) {
                $request->attributes->set($key, $ids);
            }

            return $ids;
        }

        return $this->resolveTeamAccessSnapshot()['activeTeamIds'];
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
     * Managers can update any team order status; logged-in JD & Advertiser accounts
     * can update shipping status on orders attributed to their own account.
     */
    public function canUpdateOrderStatus(Order $order): bool
    {
        $teamId = (int) $order->team_id;
        if ($this->canManageTeamData($teamId)) {
            return true;
        }

        if ((int) ($order->advertiser_user_id ?? 0) !== (int) $this->id) {
            return false;
        }

        $membership = $this->resolveTeamAccessSnapshot()['activeMemberships']->firstWhere('team_id', $teamId);

        return $membership !== null
            && ($membership->is_advertiser || $membership->team_role === 'advertiser' || $membership->is_junior_dealer);
    }

    /**
     * Managers can mark JD payout for team orders; logged-in Junior Dealer accounts
     * can mark payout for their own JD orders. Regular Advertisers cannot mark payouts.
     */
    public function canMarkOrderJdPayout(Order $order): bool
    {
        $teamId = (int) $order->team_id;
        if ($this->canManageTeamData($teamId)) {
            return true;
        }

        if ((int) ($order->advertiser_user_id ?? 0) !== (int) $this->id) {
            return false;
        }

        $membership = $this->resolveTeamAccessSnapshot()['activeMemberships']->firstWhere('team_id', $teamId);

        return $membership !== null
            && $membership->team_role !== 'leader'
            && (bool) $membership->is_junior_dealer;
    }

    /**
     * Resolve team memberships & shared Inertia auth profile in minimal queries (eliminates duplicate team_user hits).
     *
     * @return array{active_team_id: ?int, is_team_finance: bool, is_team_leader: bool, permissions: array<string, mixed>}
     */
    public function resolveInertiaAuthContext(): array
    {
        $snapshot = $this->resolveTeamAccessSnapshot();
        $activeMemberships = $snapshot['activeMemberships'];
        $ledTeamIds = $snapshot['ledTeamIds'];
        $activeTeamIds = $snapshot['activeTeamIds'];

        $sessionTeam = session('active_team_id');
        $activeTeamId = null;
        if ($sessionTeam && $sessionTeam !== 'all' && $sessionTeam !== 'none' && is_numeric($sessionTeam)) {
            $candidate = (int) $sessionTeam;
            if ($this->canAccessAllTeams() || in_array($candidate, $activeTeamIds, true)) {
                $activeTeamId = $candidate;
            }
        }
        if ($activeTeamId === null && !empty($activeTeamIds)) {
            $activeTeamId = $activeTeamIds[0];
        }

        $scopedMembership = $activeTeamId ? $activeMemberships->firstWhere('team_id', $activeTeamId) : null;
        $isTeamLeader = $activeTeamId
            ? (in_array($activeTeamId, $ledTeamIds, true) || $scopedMembership?->team_role === 'leader')
            : (!empty($ledTeamIds) || $activeMemberships->contains('team_role', 'leader'));

        $isTeamFinance = $activeTeamId
            ? (bool) ($scopedMembership && ($scopedMembership->is_finance || $scopedMembership->team_role === 'finance'))
            : $activeMemberships->contains(fn ($m) => $m->is_finance || $m->team_role === 'finance');

        return [
            'active_team_id' => $activeTeamId,
            'is_team_finance' => $isTeamFinance,
            'is_team_leader' => $isTeamLeader,
            'permissions' => $this->buildPermissionProfileFromLoaded(
                $activeTeamId,
                $activeMemberships,
                $ledTeamIds,
                $activeTeamIds
            ),
        ];
    }

    /**
     * Normalized role & permission profile for controllers and frontend Inertia UI.
     *
     * @return array<string, mixed>
     */
    public function teamPermissionProfile(?int $teamId = null): array
    {
        if ($this->canAccessAllTeams()) {
            return $this->globalAdminPermissionProfile();
        }

        $snapshot = $this->resolveTeamAccessSnapshot();
        $activeMemberships = $snapshot['activeMemberships'];
        $ledTeamIds = $snapshot['ledTeamIds'];
        $activeTeamIds = $snapshot['activeTeamIds'];

        $resolvedTeamId = ($teamId !== null && $teamId > 0) ? $teamId : null;
        if ($resolvedTeamId === null) {
            $sessionTeam = session('active_team_id');
            if ($sessionTeam && $sessionTeam !== 'all' && $sessionTeam !== 'none' && is_numeric($sessionTeam)) {
                $candidate = (int) $sessionTeam;
                if (in_array($candidate, $activeTeamIds, true)) {
                    $resolvedTeamId = $candidate;
                }
            }
            $resolvedTeamId ??= ($activeTeamIds[0] ?? null);
        }

        return $this->buildPermissionProfileFromLoaded(
            $resolvedTeamId,
            $activeMemberships,
            $ledTeamIds,
            $activeTeamIds
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function globalAdminPermissionProfile(): array
    {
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
            'can_update_own_order_status' => true,
            'can_mark_own_jd_payout' => true,
            'can_manage_ai_settings' => $this->isOwner(),
            'can_input_order' => true,
            'can_input_ads' => true,
            'can_input_cs_report' => true,
            'can_manage_cs_followup' => true,
            'lock_advertiser_to_self' => false,
            'lock_cs_to_self' => false,
            'role_summary' => $this->isOwner() ? 'Owner' : 'Akuntansi',
            'is_advertiser' => false,
            'is_junior_dealer' => false,
            'is_cs' => false,
            'handling_mode' => 'manager',
            'team_role' => $this->global_role,
            'has_active_team' => true,
        ];
    }

    /**
     * @param \Illuminate\Support\Collection<int, TeamUser> $activeMemberships
     * @param array<int> $ledTeamIds
     * @param array<int> $activeTeamIds
     * @return array<string, mixed>
     */
    protected function buildPermissionProfileFromLoaded(?int $resolvedTeamId, $activeMemberships, array $ledTeamIds, array $activeTeamIds): array
    {
        if ($this->canAccessAllTeams()) {
            return $this->globalAdminPermissionProfile();
        }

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
                'can_update_own_order_status' => false,
                'can_mark_own_jd_payout' => false,
                'can_manage_ai_settings' => false,
                'can_input_order' => false,
                'can_input_ads' => false,
                'can_input_cs_report' => false,
                'can_manage_cs_followup' => false,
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

        $membership = $activeMemberships->firstWhere('team_id', $resolvedTeamId);
        $isLeader = in_array($resolvedTeamId, $ledTeamIds, true) || $membership?->team_role === 'leader';
        $isFinance = (bool) ($membership && ($membership->is_finance || $membership->team_role === 'finance'));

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
                'can_update_own_order_status' => true,
                'can_mark_own_jd_payout' => true,
                'can_manage_ai_settings' => false,
                'can_input_order' => true,
                'can_input_ads' => true,
                'can_input_cs_report' => true,
                'can_manage_cs_followup' => true,
                'lock_advertiser_to_self' => false,
                'lock_cs_to_self' => false,
                'role_summary' => $isLeader ? 'Dealer' : 'Finance',
                'is_advertiser' => $isLeader,
                'is_junior_dealer' => false,
                'is_cs' => false,
                'handling_mode' => $isLeader ? 'leader' : 'finance',
                'team_role' => $isLeader ? 'leader' : 'finance',
                'has_active_team' => true,
            ];
        }

        $isAdv = (bool) ($membership?->is_advertiser || $membership?->team_role === 'advertiser');
        $isJd = (bool) ($membership?->is_junior_dealer ?? false);
        $isCs = (bool) ($membership?->is_cs || $membership?->team_role === 'cs');
        $handlingMode = (string) ($membership?->handling_mode ?: ($isAdv && $isCs ? 'self_cs' : 'shared_cs'));

        $lockAdvToSelf = $isAdv;
        $lockCsToSelf = ($isCs && !$isAdv) || ($isAdv && $isCs && $handlingMode === 'self_cs');

        $roleSummary = match (true) {
            $isJd => 'Junior Dealer',
            $isAdv => 'Advertiser',
            $isCs => 'CS',
            default => 'Anggota',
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
            'can_update_own_order_status' => $isAdv || $isJd,
            'can_mark_own_jd_payout' => $isJd,
            'can_manage_ai_settings' => false,
            'can_input_order' => $isAdv || $isCs,
            'can_input_ads' => $isAdv,
            'can_input_cs_report' => $isCs,
            'can_manage_cs_followup' => $isCs,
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
