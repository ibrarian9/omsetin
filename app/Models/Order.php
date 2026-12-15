<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'team_id',
    'order_number',
    'order_date',
    'customer_id',
    'cs_user_id',
    'advertiser_user_id',
    'created_by_user_id',
    'closing_type',
    'lead_source_code',
    'courier_id',
    'tracking_number',
    'shipping_status',
    'shipping_notes',
    'delivered_date',
    'payment_method_id',
    'gross_revenue',
    'cogs_total',
    'cogs_tier',
    'shipping_cost',
    'payment_fee_amount',
    'promo_other_cost',
    'total_box',
    'total_pv',
    'gross_profit',
    'pending_payout_amount',
    'reconciliation_status',
    'reconciliation_diff',
    'reconciliation_notes',
    'verified_by_accounting_at',
    'jd_payout_status',
    'jd_payout_request_id',
    'jd_eligible_at',
    'jd_eligible_by_user_id',
    'jd_transferred_at',
    'jd_transferred_by_user_id',
    'jd_transfer_reference',
])]
class Order extends Model
{
    use HasFactory, SoftDeletes, BelongsToTeam;

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'delivered_date' => 'date',
            'gross_revenue' => 'decimal:2',
            'cogs_total' => 'decimal:2',
            'shipping_cost' => 'decimal:2',
            'payment_fee_amount' => 'decimal:2',
            'promo_other_cost' => 'decimal:2',
            'total_box' => 'decimal:2',
            'total_pv' => 'integer',
            'gross_profit' => 'decimal:2',
            'pending_payout_amount' => 'decimal:2',
            'reconciliation_diff' => 'decimal:2',
            'verified_by_accounting_at' => 'datetime',
            'jd_eligible_at' => 'datetime',
            'jd_transferred_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function cs(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cs_user_id');
    }

    public function advertiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'advertiser_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function checklist(): HasOne
    {
        return $this->hasOne(OrderChecklist::class);
    }

    public function bonusShipments(): HasMany
    {
        return $this->hasMany(BonusShipment::class);
    }

    public function returnShipment(): HasOne
    {
        return $this->hasOne(ReturnShipment::class);
    }

    public function jdPayoutRequest(): BelongsTo
    {
        return $this->belongsTo(JdPayoutRequest::class, 'jd_payout_request_id');
    }

    public function jdEligibleBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'jd_eligible_by_user_id');
    }

    public function jdTransferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'jd_transferred_by_user_id');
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

    public function getTrackingUrlAttribute(): ?string
    {
        return $this->courier?->getTrackingUrl($this->tracking_number);
    }
}

