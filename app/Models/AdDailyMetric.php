<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'team_id',
    'metric_date',
    'ad_platform_id',
    'advertiser_user_id',
    'campaign_name',
    'spend_before_tax',
    'tax_percent',
    'tax_amount',
    'total_spend_with_tax',
    'total_chats',
    'cost_per_chat',
    'input_by_user_id',
    'verified_by_accounting_at',
])]
class AdDailyMetric extends Model
{
    use HasFactory, BelongsToTeam;

    protected function casts(): array
    {
        return [
            'metric_date' => 'date:Y-m-d',
            'spend_before_tax' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total_spend_with_tax' => 'decimal:2',
            'total_chats' => 'integer',
            'cost_per_chat' => 'decimal:2',
            'verified_by_accounting_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function forScopedTeam(Builder $query, ?int $teamId): void
    {
        if ($teamId === -1) {
            $query->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $query->where($this->getTable() . '.team_id', $teamId);
        }
    }

    public function platform(): BelongsTo
    {
        return $this->belongsTo(AdPlatform::class, 'ad_platform_id');
    }

    public function advertiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'advertiser_user_id');
    }

    public function inputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'input_by_user_id');
    }
}
