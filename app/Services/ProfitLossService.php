<?php

namespace App\Services;

use App\Models\AdDailyMetric;
use App\Models\DailyFinancialSnapshot;
use App\Models\OperationalExpense;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ProfitLossService
{
    /**
     * Compute financial summary for given date range and optional team.
     */
    public function getSummary(?int $teamId = null, ?string $startDate = null, ?string $endDate = null): array
    {
        $startDate = $startDate ?? Carbon::now()->startOfMonth()->toDateString();
        $endDate = $endDate ?? Carbon::now()->endOfMonth()->toDateString();

        // Orders aggregation
        $ordersQuery = Order::withoutGlobalScopes()
            ->whereBetween('order_date', [$startDate, $endDate]);

        if ($teamId) {
            $ordersQuery->where('team_id', $teamId);
        }

        $allOrders = (clone $ordersQuery)->get();
        $totalOrders = $allOrders->count();
        $returnOrders = $allOrders->where('shipping_status', 'return')->count();
        $deliveredOrders = $allOrders->where('shipping_status', 'terkirim')->count();

        // Non-return orders for revenue and cogs
        $successfulOrders = $allOrders->where('shipping_status', '!=', 'return');

        $grossRevenue = round((float) $successfulOrders->sum('gross_revenue'), 2);
        $cogsTotal = round((float) $successfulOrders->sum('cogs_total'), 2);
        $shippingTotal = round((float) $allOrders->sum('shipping_cost'), 2);
        $codCcFeeTotal = round((float) $successfulOrders->sum('payment_fee_amount'), 2);
        $promoCostTotal = round((float) $successfulOrders->sum('promo_other_cost'), 2);
        $totalBox = round((float) $successfulOrders->sum('total_box'), 2);

        // Return losses
        $returnLossTotal = round((float) abs($allOrders->where('shipping_status', 'return')->sum('gross_profit')), 2);

        // Gross profit = sum of all orders gross_profit
        $grossProfit = round((float) $allOrders->sum('gross_profit'), 2);

        // Ad Metrics aggregation
        $adQuery = AdDailyMetric::withoutGlobalScopes()
            ->whereBetween('metric_date', [$startDate, $endDate]);

        if ($teamId) {
            $adQuery->where('team_id', $teamId);
        }

        $adMetrics = $adQuery->get();
        $adSpendBeforeTax = (float) $adMetrics->sum('spend_before_tax');
        $adTaxTotal = (float) $adMetrics->sum('tax_amount');
        $adSpendTotal = (float) $adMetrics->sum('total_spend_with_tax');
        $totalChats = (int) $adMetrics->sum('total_chats');
        $cpl = $totalChats > 0 ? round($adSpendTotal / $totalChats, 2) : 0.00;
        $cpa = $totalOrders > 0 ? round($adSpendTotal / $totalOrders, 2) : 0.00;
        $roas = $adSpendTotal > 0 ? round($grossRevenue / $adSpendTotal, 2) : 0.00;
        $closingRate = $totalChats > 0 ? round(($totalOrders / $totalChats) * 100, 2) : 0.00;
        $returnRate = $totalOrders > 0 ? round(($returnOrders / $totalOrders) * 100, 2) : 0.00;

        // Operational Expenses
        $expenseQuery = OperationalExpense::whereBetween('expense_date', [$startDate, $endDate]);
        if ($teamId) {
            $expenseQuery->where(function ($q) use ($teamId) {
                $q->where('team_id', $teamId)->orWhereNull('team_id');
            });
        }
        $operationalExpenses = (float) $expenseQuery->sum('amount');

        // Net Profits
        $netProfitAfterAds = round($grossProfit - $adSpendTotal, 2);
        $netProfitFinal = round($netProfitAfterAds - $operationalExpenses, 2);

        // COD pending payouts
        $pendingPayoutTotal = (float) $allOrders->where('reconciliation_status', 'unreconciled')->sum('pending_payout_amount');

        return [
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'total_orders' => $totalOrders,
            'delivered_orders' => $deliveredOrders,
            'return_orders' => $returnOrders,
            'return_rate' => $returnRate,
            'total_box' => $totalBox,
            'gross_revenue' => $grossRevenue,
            'cogs_total' => $cogsTotal,
            'shipping_total' => $shippingTotal,
            'cod_cc_fee_total' => $codCcFeeTotal,
            'promo_cost_total' => $promoCostTotal,
            'return_loss_total' => $returnLossTotal,
            'gross_profit' => $grossProfit,
            'ad_spend_before_tax' => $adSpendBeforeTax,
            'ad_tax_total' => $adTaxTotal,
            'ad_spend_total' => $adSpendTotal,
            'total_chats' => $totalChats,
            'cpl' => $cpl,
            'cpa' => $cpa,
            'roas' => $roas,
            'closing_rate' => $closingRate,
            'net_profit_after_ads' => $netProfitAfterAds,
            'is_profitable_after_ads' => $netProfitAfterAds >= 0,
            'operational_expenses' => $operationalExpenses,
            'net_profit_final' => $netProfitFinal,
            'is_profitable_final' => $netProfitFinal >= 0,
            'pending_payout_total' => $pendingPayoutTotal,
        ];
    }

    /**
     * Get daily trend for chart (Gross Profit vs Ad Spend vs Net Profit).
     */
    public function getDailyTrend(?int $teamId = null, ?string $startDate = null, ?string $endDate = null): array
    {
        $startDate = $startDate ?? Carbon::now()->startOfMonth()->toDateString();
        $endDate = $endDate ?? Carbon::now()->endOfMonth()->toDateString();

        $dates = [];
        $current = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        while ($current->lte($end)) {
            $dates[] = $current->toDateString();
            $current->addDay();
        }

        // Fetch daily snapshots or fallback to orders + metrics
        $snapshotsQuery = DailyFinancialSnapshot::withoutGlobalScopes()
            ->whereBetween('snapshot_date', [$startDate, $endDate]);

        if ($teamId) {
            $snapshotsQuery->where('team_id', $teamId);
        }

        $snapshots = $snapshotsQuery->get()->groupBy(fn($item) => Carbon::parse($item->snapshot_date)->toDateString());

        $trend = [];
        foreach ($dates as $date) {
            $daySnapshots = $snapshots->get($date, collect());

            $revenue = (float) $daySnapshots->sum('gross_revenue');
            $grossProfit = (float) $daySnapshots->sum('gross_profit');
            $adSpend = (float) $daySnapshots->sum('ad_spend_total');
            $netProfit = (float) $daySnapshots->sum('net_profit_after_ads');
            $chats = (int) $daySnapshots->sum('total_chats');
            $orders = (int) $daySnapshots->sum('total_orders');

            $trend[] = [
                'date' => $date,
                'revenue' => $revenue,
                'gross_profit' => $grossProfit,
                'ad_spend' => $adSpend,
                'net_profit' => $netProfit,
                'is_profitable' => $netProfit >= 0,
                'total_chats' => $chats,
                'total_orders' => $orders,
            ];
        }

        return $trend;
    }
}

