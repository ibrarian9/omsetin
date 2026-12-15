<?php

namespace App\Models;

use App\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'team_id',
    'snapshot_date',
    'total_orders',
    'delivered_orders',
    'return_orders',
    'total_box',
    'delivered_box',
    'in_process_box',
    'return_box',
    'total_pv',
    'gross_revenue',
    'cogs_total',
    'shipping_total',
    'cod_cc_fee_total',
    'promo_cost_total',
    'return_loss_total',
    'gross_profit',
    'ad_spend_total',
    'total_chats',
    'operational_expense_total',
    'net_profit_after_ads',
    'net_profit_final',
])]
class DailyFinancialSnapshot extends Model
{
    use HasFactory, BelongsToTeam;

    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date:Y-m-d',
            'total_orders' => 'integer',
            'delivered_orders' => 'integer',
            'return_orders' => 'integer',
            'total_box' => 'decimal:2',
            'delivered_box' => 'decimal:2',
            'in_process_box' => 'decimal:2',
            'return_box' => 'decimal:2',
            'total_pv' => 'integer',
            'gross_revenue' => 'decimal:2',
            'cogs_total' => 'decimal:2',
            'shipping_total' => 'decimal:2',
            'cod_cc_fee_total' => 'decimal:2',
            'promo_cost_total' => 'decimal:2',
            'return_loss_total' => 'decimal:2',
            'gross_profit' => 'decimal:2',
            'ad_spend_total' => 'decimal:2',
            'total_chats' => 'integer',
            'operational_expense_total' => 'decimal:2',
            'net_profit_after_ads' => 'decimal:2',
            'net_profit_final' => 'decimal:2',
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
}

