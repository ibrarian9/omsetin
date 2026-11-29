<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'name',
    'leader_user_id',
    'min_members',
    'max_members',
    'monthly_revenue_target',
    'monthly_box_target',
    'is_active',
])]
class Team extends Model
{
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'min_members' => 'integer',
            'max_members' => 'integer',
            'monthly_revenue_target' => 'decimal:2',
            'monthly_box_target' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'leader_user_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_user')
            ->withPivot([
                'id', 'team_role', 'is_advertiser', 'is_junior_dealer', 'is_cs', 'is_finance',
                'daily_order_target', 'daily_box_target',
                'handling_mode', 'joined_at', 'left_at', 'is_active'
            ])
            ->withTimestamps();
    }

    public function teamUsers(): HasMany
    {
        return $this->hasMany(TeamUser::class);
    }

    public function activeMembers(): BelongsToMany
    {
        return $this->members()->wherePivot('is_active', true);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function adDailyMetrics(): HasMany
    {
        return $this->hasMany(AdDailyMetric::class);
    }

    public function dailySnapshots(): HasMany
    {
        return $this->hasMany(DailyFinancialSnapshot::class);
    }

    public function bonusShipments(): HasMany
    {
        return $this->hasMany(BonusShipment::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(OperationalExpense::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}

