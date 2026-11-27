<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'request_code',
    'team_id',
    'advertiser_user_id',
    'requested_by_user_id',
    'period_start',
    'period_end',
    'orders_count',
    'gross_profit_amount',
    'ad_spend_reference',
    'requested_amount',
    'bank_info',
    'notes',
    'status',
    'approved_ready_by_user_id',
    'approved_ready_at',
    'transferred_by_user_id',
    'transferred_at',
    'transfer_reference',
])]
class JdPayoutRequest extends Model
{
    use BelongsToTeam;

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'orders_count' => 'integer',
            'gross_profit_amount' => 'decimal:2',
            'ad_spend_reference' => 'decimal:2',
            'requested_amount' => 'decimal:2',
            'approved_ready_at' => 'datetime',
            'transferred_at' => 'datetime',
        ];
    }

    public function advertiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'advertiser_user_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function approvedReadyBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_ready_by_user_id');
    }

    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by_user_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'jd_payout_request_id');
    }
}

