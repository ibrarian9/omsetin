<?php

namespace App\Actions\Reports;

use App\Models\AdDailyMetric;
use App\Models\DailyFinancialSnapshot;
use App\Models\OperationalExpense;
use App\Models\Order;

class RebuildDailySnapshotAction
{
    /**
     * Rebuild or update a daily financial snapshot for a specific team and date.
     */
    public function execute(int $teamId, string $date): DailyFinancialSnapshot
    {
        // 1. Orders
        $orders = Order::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('order_date', $date)
            ->get();

        $totalOrders = $orders->count();
        $deliveredOrders = $orders->where('shipping_status', 'terkirim')->count();
        $returnOrders = $orders->where('shipping_status', 'return')->count();

        $successfulOrders = $orders->where('shipping_status', '!=', 'return');

        $totalBox = round((float) $successfulOrders->sum('total_box'), 2);
        $grossRevenue = round((float) $successfulOrders->sum('gross_revenue'), 2);
        $cogsTotal = (float) $successfulOrders->sum('cogs_total');
        $shippingTotal = (float) $orders->sum('shipping_cost');
        $codCcFeeTotal = (float) $successfulOrders->sum('payment_fee_amount');
        $promoCostTotal = (float) $successfulOrders->sum('promo_other_cost');
        $returnLossTotal = (float) abs($orders->where('shipping_status', 'return')->sum('gross_profit'));
        $grossProfit = (float) $orders->sum('gross_profit');

        // 2. Ad Metrics
        $adMetrics = AdDailyMetric::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('metric_date', $date)
            ->get();

        $adSpendTotal = (float) $adMetrics->sum('total_spend_with_tax');
        $totalChats = (int) $adMetrics->sum('total_chats');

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
    }
}

