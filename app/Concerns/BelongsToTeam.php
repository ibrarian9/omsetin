<?php

namespace App\Concerns;

use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Scope;

class TeamScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $activeTeamId = session('active_team_id');
        $user = auth()->user();

        // If user is owner or accounting, allow viewing all if activeTeamId is 'all' or empty
        if ($user && in_array($user->global_role, ['owner', 'accounting'])) {
            if ($activeTeamId && $activeTeamId !== 'all') {
                $builder->where($model->getTable() . '.team_id', $activeTeamId);
            }
            return;
        }

        // For leaders and members, restrict to active team or their assigned team
        if ($activeTeamId && $activeTeamId !== 'all') {
            $builder->where($model->getTable() . '.team_id', $activeTeamId);
        } elseif ($user && $user->currentTeamId()) {
            $builder->where($model->getTable() . '.team_id', $user->currentTeamId());
        }
    }
}

trait BelongsToTeam
{
    public static function bootBelongsToTeam(): void
    {
        static::addGlobalScope(new TeamScope);

        static::creating(function (Model $model) {
            if (empty($model->team_id)) {
                $activeTeamId = session('active_team_id');
                if ($activeTeamId && $activeTeamId !== 'all') {
                    $model->team_id = $activeTeamId;
                } elseif (auth()->check() && auth()->user()->currentTeamId()) {
                    $model->team_id = auth()->user()->currentTeamId();
                }
            }
        });
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}

