<?php

namespace App\Actions\Teams;

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Collection;

class TeamFilterOptionsAction
{
    /**
     * @return Collection<int, Team>
     */
    public function accessibleTeams(User $user, bool $withActiveMembers = false): Collection
    {
        if (! $withActiveMembers) {
            $all = app(\App\Services\ReferenceDataCache::class)->activeTeams();
            if (! $user->canAccessAllTeams()) {
                $allowedSet = array_flip($user->activeTeamIds());
                $all = $all->filter(fn (Team $t) => isset($allowedSet[(int) $t->id]))->values();
            }

            return $all;
        }

        $query = Team::query()->active();
        if (!$user->canAccessAllTeams()) {
            $query->whereIn('id', $user->activeTeamIds() ?: [-1]);
        }

        return $query->with('activeMembers')->get();
    }

    /**
     * @return Collection<int, User>
     */
    public function csUsersForTeam(?int $teamId): Collection
    {
        return User::query()
            ->csMembersForTeam($teamId)
            ->orderBy('name')
            ->get(['id', 'name', 'cs_code']);
    }

    /**
     * @return Collection<int, User>
     */
    public function advertiserUsersForTeam(?int $teamId): Collection
    {
        return User::query()
            ->advertiserMembersForTeam($teamId)
            ->orderBy('name')
            ->get(['id', 'name', 'cs_code']);
    }
}

