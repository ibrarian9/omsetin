<?php

namespace App\Actions\Reports;

use App\Concerns\TeamScope;
use App\Models\AdDailyMetric;
use App\Models\DailyFinancialSnapshot;
use App\Models\OperationalExpense;
use App\Models\Order;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

class RebuildDailySnapshotAction
{
    /**
     * Rebuild or update a daily financial snapshot for a specific team and date safely under lock.
     */
    public function execute(int $teamId, string $date): DailyFinancialSnapshot
    {
        return DB::transaction(function () use ($teamId, $date) {
            // Serialize concurrent snapshot updates per team to prevent lost updates and duplicate key races
            Team::whereKey($teamId)->lockForUpdate()->first();

            // 1. SQL-level Order Aggregation (excludes soft-deleted rows via SoftDeletingScope & avoids hydrating models)
            $orderAgg = Order::withoutGlobalScope(TeamScope::class)
                ->where('team_id', $teamId)
                ->where('order_date', $date)
                ->selectRaw("
                    COUNT(*) as total_orders,
                    SUM(CASE WHEN shipping_status = 'terkirim' THEN 1 ELSE 0 END) as delivered_orders,
                    SUM(CASE WHEN shipping_status = 'return' THEN 1 ELSE 0 END) as return_orders,
                    COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN total_box ELSE 0 END), 0) as total_box,
                    COALESCE(SUM(CASE WHEN shipping_status = 'terkirim' THEN total_box ELSE 0 END), 0) as delivered_box,
                    COALESCE(SUM(CASE WHEN shipping_status NOT IN ('terkirim', 'return') THEN total_box ELSE 0 END), 0) as in_process_box,
                    COALESCE(SUM(CASE WHEN shipping_status = 'return' THEN total_box ELSE 0 END), 0) as return_box,
                    COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN total_pv ELSE 0 END), 0) as total_pv,
                    COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN gross_revenue ELSE 0 END), 0) as gross_revenue,
                    COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN cogs_total ELSE 0 END), 0) as cogs_total,
                    COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN shipping_cost ELSE 0 END), 0) as shipping_total,
                    COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN payment_fee_amount ELSE 0 END), 0) as cod_cc_fee_total,
                    COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN promo_other_cost ELSE 0 END), 0) as promo_cost_total,
                    COALESCE(SUM(CASE WHEN shipping_status = 'return' THEN gross_profit ELSE 0 END), 0) as return_profit_raw,
                    COALESCE(SUM(gross_profit), 0) as gross_profit
                ")
                ->first();

            $totalOrders = (int) ($orderAgg?->total_orders ?? 0);
            $deliveredOrders = (int) ($orderAgg?->delivered_orders ?? 0);
            $returnOrders = (int) ($orderAgg?->return_orders ?? 0);
            $totalBox = round((float) ($orderAgg?->total_box ?? 0), 2);
            $deliveredBox = round((float) ($orderAgg?->delivered_box ?? 0), 2);
            $inProcessBox = round((float) ($orderAgg?->in_process_box ?? 0), 2);
            $returnBox = round((float) ($orderAgg?->return_box ?? 0), 2);
            $totalPv = (int) ($orderAgg?->total_pv ?? 0);
            $grossRevenue = round((float) ($orderAgg?->gross_revenue ?? 0), 2);
            $cogsTotal = (float) ($orderAgg?->cogs_total ?? 0);
            $shippingTotal = (float) ($orderAgg?->shipping_total ?? 0);
            $codCcFeeTotal = (float) ($orderAgg?->cod_cc_fee_total ?? 0);
            $promoCostTotal = (float) ($orderAgg?->promo_cost_total ?? 0);
            $returnLossTotal = (float) abs((float) ($orderAgg?->return_profit_raw ?? 0));
            $grossProfit = (float) ($orderAgg?->gross_profit ?? 0);

            // 2. SQL-level Ad Metrics Aggregation
            $adAgg = AdDailyMetric::withoutGlobalScopes()
                ->where('team_id', $teamId)
                ->where('metric_date', $date)
                ->selectRaw('COALESCE(SUM(total_spend_with_tax), 0) as ad_spend_total, COALESCE(SUM(total_chats), 0) as total_chats')
                ->first();

            $adSpendTotal = (float) ($adAgg?->ad_spend_total ?? 0);
            $totalChats = (int) ($adAgg?->total_chats ?? 0);

            // 3. Operational Expenses
            $expenseTotal = (float) OperationalExpense::where(function ($q) use ($teamId) {
                $q->where('team_id', $teamId)->orWhereNull('team_id');
            })->where('expense_date', $date)->sum('amount');

            // 4. Net Profits
            $netProfitAfterAds = round($grossProfit - $adSpendTotal, 2);
            $netProfitFinal = round($netProfitAfterAds - $expenseTotal, 2);

            return DailyFinancialSnapshot::withoutGlobalScopes()->updateOrCreate(
                [
                    'team_id' => $teamId,
                    'snapshot_date' => $date,
                ],
                [
                    'total_orders' => $totalOrders,
                    'delivered_orders' => $deliveredOrders,
                    'return_orders' => $returnOrders,
                    'total_box' => $totalBox,
                    'delivered_box' => $deliveredBox,
                    'in_process_box' => $inProcessBox,
                    'return_box' => $returnBox,
                    'total_pv' => $totalPv,
                    'gross_revenue' => $grossRevenue,
                    'cogs_total' => $cogsTotal,
                    'shipping_total' => $shippingTotal,
                    'cod_cc_fee_total' => $codCcFeeTotal,
                    'promo_cost_total' => $promoCostTotal,
                    'return_loss_total' => $returnLossTotal,
                    'gross_profit' => $grossProfit,
                    'ad_spend_total' => $adSpendTotal,
                    'total_chats' => $totalChats,
                    'operational_expense_total' => $expenseTotal,
                    'net_profit_after_ads' => $netProfitAfterAds,
                    'net_profit_final' => $netProfitFinal,
                ]
            );
        });
    }
}
