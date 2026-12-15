<?php

namespace App\Services;

use App\Concerns\TeamScope;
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

        // Orders SQL aggregation (preserves SoftDeletingScope while bypassing TeamScope)
        $ordersQuery = Order::withoutGlobalScope(TeamScope::class)
            ->whereBetween('order_date', [$startDate, $endDate]);

        if ($teamId) {
            $ordersQuery->where('team_id', $teamId);
        }

        $orderAgg = $ordersQuery->selectRaw("
            COUNT(*) as total_orders,
            SUM(CASE WHEN shipping_status = 'return' THEN 1 ELSE 0 END) as return_orders,
            SUM(CASE WHEN shipping_status = 'terkirim' THEN 1 ELSE 0 END) as delivered_orders,
            SUM(CASE WHEN shipping_status NOT IN ('terkirim', 'return') THEN 1 ELSE 0 END) as in_process_orders,
            COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN gross_revenue ELSE 0 END), 0) as gross_revenue,
            COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN cogs_total ELSE 0 END), 0) as cogs_total,
            COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN shipping_cost ELSE 0 END), 0) as shipping_total,
            COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN payment_fee_amount ELSE 0 END), 0) as cod_cc_fee_total,
            COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN promo_other_cost ELSE 0 END), 0) as promo_cost_total,
            COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN total_box ELSE 0 END), 0) as total_box,
            COALESCE(SUM(CASE WHEN shipping_status = 'terkirim' THEN total_box ELSE 0 END), 0) as delivered_box,
            COALESCE(SUM(CASE WHEN shipping_status NOT IN ('terkirim', 'return') THEN total_box ELSE 0 END), 0) as in_process_box,
            COALESCE(SUM(CASE WHEN shipping_status = 'return' THEN total_box ELSE 0 END), 0) as return_box,
            COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN total_pv ELSE 0 END), 0) as total_pv,
            COALESCE(SUM(CASE WHEN shipping_status = 'terkirim' THEN total_pv ELSE 0 END), 0) as delivered_pv,
            COALESCE(SUM(CASE WHEN shipping_status NOT IN ('terkirim', 'return') THEN total_pv ELSE 0 END), 0) as in_process_pv,
            COALESCE(SUM(CASE WHEN shipping_status = 'return' THEN total_pv ELSE 0 END), 0) as return_pv,
            COALESCE(SUM(CASE WHEN shipping_status = 'return' THEN gross_profit ELSE 0 END), 0) as return_profit_raw,
            COALESCE(SUM(gross_profit), 0) as gross_profit,
            COALESCE(SUM(CASE WHEN reconciliation_status = 'unreconciled' THEN pending_payout_amount ELSE 0 END), 0) as pending_payout_total
        ")->first();

        $totalOrders = (int) ($orderAgg?->total_orders ?? 0);
        $returnOrders = (int) ($orderAgg?->return_orders ?? 0);
        $deliveredOrders = (int) ($orderAgg?->delivered_orders ?? 0);
        $inProcessOrders = (int) ($orderAgg?->in_process_orders ?? 0);
        $grossRevenue = round((float) ($orderAgg?->gross_revenue ?? 0), 2);
        $cogsTotal = round((float) ($orderAgg?->cogs_total ?? 0), 2);
        $shippingTotal = round((float) ($orderAgg?->shipping_total ?? 0), 2);
        $codCcFeeTotal = round((float) ($orderAgg?->cod_cc_fee_total ?? 0), 2);
        $promoCostTotal = round((float) ($orderAgg?->promo_cost_total ?? 0), 2);
        $totalBox = round((float) ($orderAgg?->total_box ?? 0), 2);
        $deliveredBox = round((float) ($orderAgg?->delivered_box ?? 0), 2);
        $inProcessBox = round((float) ($orderAgg?->in_process_box ?? 0), 2);
        $returnBox = round((float) ($orderAgg?->return_box ?? 0), 2);
        $totalBoxAll = round($deliveredBox + $inProcessBox + $returnBox, 2);
        $totalPv = (int) ($orderAgg?->total_pv ?? 0);
        $deliveredPv = (int) ($orderAgg?->delivered_pv ?? 0);
        $inProcessPv = (int) ($orderAgg?->in_process_pv ?? 0);
        $returnPv = (int) ($orderAgg?->return_pv ?? 0);
        $returnLossTotal = round((float) abs((float) ($orderAgg?->return_profit_raw ?? 0)), 2);
        $grossProfit = round((float) ($orderAgg?->gross_profit ?? 0), 2);
        $pendingPayoutTotal = (float) ($orderAgg?->pending_payout_total ?? 0);

        // Ad Metrics SQL aggregation
        $adQuery = AdDailyMetric::withoutGlobalScopes()
            ->whereBetween('metric_date', [$startDate, $endDate]);

        if ($teamId) {
            $adQuery->where('team_id', $teamId);
        }

        $adAgg = $adQuery->selectRaw('
            COALESCE(SUM(spend_before_tax), 0) as spend_before_tax,
            COALESCE(SUM(tax_amount), 0) as tax_amount,
            COALESCE(SUM(total_spend_with_tax), 0) as ad_spend_total,
            COALESCE(SUM(total_chats), 0) as total_chats
        ')->first();

        $adSpendBeforeTax = (float) ($adAgg?->spend_before_tax ?? 0);
        $adTaxTotal = (float) ($adAgg?->tax_amount ?? 0);
        $adSpendTotal = (float) ($adAgg?->ad_spend_total ?? 0);
        $totalChats = (int) ($adAgg?->total_chats ?? 0);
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

        return [
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'total_orders' => $totalOrders,
            'delivered_orders' => $deliveredOrders,
            'in_process_orders' => $inProcessOrders,
            'return_orders' => $returnOrders,
            'return_rate' => $returnRate,
            'total_box' => $totalBox,
            'delivered_box' => $deliveredBox,
            'in_process_box' => $inProcessBox,
            'return_box' => $returnBox,
            'total_box_all' => $totalBoxAll,
            'total_pv' => $totalPv,
            'delivered_pv' => $deliveredPv,
            'in_process_pv' => $inProcessPv,
            'return_pv' => $returnPv,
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

        // Fetch daily snapshots with explicit columns (zero model bloat)
        $snapshotsQuery = DailyFinancialSnapshot::withoutGlobalScopes()
            ->whereBetween('snapshot_date', [$startDate, $endDate]);

        if ($teamId) {
            $snapshotsQuery->where('team_id', $teamId);
        }

        $snapshots = $snapshotsQuery->get([
            'id', 'team_id', 'snapshot_date', 'gross_revenue', 'gross_profit',
            'ad_spend_total', 'net_profit_after_ads', 'total_chats', 'total_orders',
        ])->groupBy(fn (DailyFinancialSnapshot $item) => $item->snapshot_date?->format('Y-m-d') ?? '');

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

