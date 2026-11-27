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
            ->withPivot(['id', 'team_role', 'is_advertiser', 'is_junior_dealer', 'is_cs', 'daily_order_target', 'daily_box_target', 'joined_at', 'left_at', 'is_active'])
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

    public function currentTeamId(): ?int
    {
        $sessionTeam = session('active_team_id');
        if ($sessionTeam && $sessionTeam !== 'all') {
            return (int) $sessionTeam;
        }

        $firstTeam = $this->teams()->where('team_user.is_active', true)->first();
        return $firstTeam ? $firstTeam->id : null;
    }

    public function currentTeamRole(): ?string
    {
        $teamId = $this->currentTeamId();
        if (!$teamId) {
            return null;
        }

        $membership = $this->teamUsers()->where('team_id', $teamId)->where('is_active', true)->first();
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

    public function isLeader(): bool
    {
        return $this->currentTeamRole() === 'leader' || $this->isOwner();
    }

    public function canAccessAllTeams(): bool
    {
        return in_array($this->global_role, ['owner', 'accounting']);
    }
}
