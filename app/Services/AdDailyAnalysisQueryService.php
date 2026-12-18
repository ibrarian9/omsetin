<?php

namespace App\Services;

use App\Concerns\TeamScope;
use App\Models\AdDailyMetric;
use App\Models\DailyFinancialSnapshot;
use App\Models\Order;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Builds daily ad spend metrics, sales/margin breakdowns, advertiser rollups,
 * and chart series cleanly outside HTTP controllers.
 */
class AdDailyAnalysisQueryService
{
    /**
     * @return array<string, mixed>
     */
    public function buildAnalysisPayload(
        User $user,
        ?int $selectedTeamId,
        ?int $selectedAdvertiserId,
        string $startDate,
        string $endDate,
        Collection $teams
    ): array {
        $metricsQuery = AdDailyMetric::withoutGlobalScopes()
            ->with(['platform:id,code,name', 'advertiser:id,name,cs_code', 'inputBy:id,name', 'team:id,code,name'])
            ->forScopedTeam($selectedTeamId)
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->orderBy('metric_date', 'desc')
            ->orderBy('advertiser_user_id', 'asc');

        if ($selectedAdvertiserId) {
            $metricsQuery->where('advertiser_user_id', $selectedAdvertiserId);
        }

        $metrics = $metricsQuery->get([
            'id', 'team_id', 'metric_date', 'ad_platform_id', 'advertiser_user_id',
            'campaign_name', 'spend_before_tax', 'tax_percent', 'tax_amount',
            'total_spend_with_tax', 'total_chats', 'cost_per_chat',
            'input_by_user_id', 'verified_by_accounting_at',
        ]);

        $orderQuery = Order::withoutGlobalScope(TeamScope::class)
            ->with([
                'items:id,order_id,product_id,product_bundle_id,item_label,qty,box_qty,subtotal_revenue,subtotal_cogs',
                'items.bundle:id,code,name',
                'items.product:id,sku,name',
                'cs:id,name,cs_code',
                'advertiser:id,name,cs_code',
                'customer:id,name',
                'courier:id,code,name',
                'paymentMethod:id,code',
            ])
            ->forScopedTeam($selectedTeamId)
            ->whereBetween('order_date', [$startDate, $endDate])
            ->orderBy('order_date', 'desc')
            ->orderBy('id', 'desc');

        if ($selectedAdvertiserId) {
            $orderQuery->where('advertiser_user_id', $selectedAdvertiserId);
        }

        $orders = $orderQuery->get([
            'id', 'team_id', 'order_number', 'order_date', 'customer_id', 'cs_user_id',
            'advertiser_user_id', 'courier_id', 'payment_method_id', 'shipping_status',
            'cogs_tier', 'total_box', 'gross_revenue', 'cogs_total', 'shipping_cost',
            'payment_fee_amount', 'promo_other_cost', 'gross_profit',
        ]);

        $ordersByDateAdv = $orders->groupBy(
            fn ($o) => ($o->order_date?->format('Y-m-d') ?? '') . '_' . ($o->advertiser_user_id ?: 0)
        );
        $ordersByDate = $orders->groupBy(fn ($o) => $o->order_date?->format('Y-m-d') ?? '');
        $ordersByAdv = $orders->groupBy(fn ($o) => $o->advertiser_user_id ?: 0);

        $metrics = $metrics->map(function ($m) use ($ordersByDateAdv, $ordersByDate) {
            $dateStr = $m->metric_date?->format('Y-m-d') ?? '';
            $rowOrders = $m->advertiser_user_id
                ? $ordersByDateAdv->get($dateStr . '_' . $m->advertiser_user_id, collect())
                : $ordersByDate->get($dateStr, collect());

            $salesData = $this->buildSalesData($rowOrders, (float) $m->total_spend_with_tax);
            $m->setAttribute('sales_summary', $salesData['summary']);
            $m->setAttribute('sales_detail', $salesData);

            return $m;
        });

        $totalSpendBeforeTax = (float) $metrics->sum('spend_before_tax');
        $totalTaxAmount = (float) $metrics->sum('tax_amount');
        $totalSpendWithTax = (float) $metrics->sum('total_spend_with_tax');
        $totalChats = (int) $metrics->sum('total_chats');
        $avgCpl = $totalChats > 0 ? round($totalSpendWithTax / $totalChats, 2) : 0.00;

        $overallSales = $this->buildSalesData($orders, $totalSpendWithTax);
        $groupedByDate = $metrics->groupBy(fn ($m) => $m->metric_date?->format('Y-m-d') ?? '')->sortKeys();

        $advertisers = $this->resolveAdvertiserOptions($selectedTeamId, $teams);

        $advertiserStats = $metrics->groupBy(fn ($m) => $m->advertiser_user_id ?: 0)->map(
            function ($advMetrics, $advId) use ($advertisers, $ordersByAdv, $orders) {
                $first = $advMetrics->first();
                $advMeta = $advertisers->firstWhere('id', (int) $advId);
                $spendBeforeTax = (float) $advMetrics->sum('spend_before_tax');
                $taxAmount = (float) $advMetrics->sum('tax_amount');
                $spend = (float) $advMetrics->sum('total_spend_with_tax');
                $chats = (int) $advMetrics->sum('total_chats');

                $advOrders = $advId ? $ordersByAdv->get($advId, collect()) : $orders;
                $salesData = $this->buildSalesData($advOrders, $spend);
                $csBreakdown = $this->buildCsBreakdown($advOrders, (int) $advId, (float) $salesData['summary']['gross_revenue']);

                return [
                    'advertiser_id' => $advId ?: null,
                    'name' => $first?->advertiser?->name ?? ($advMeta['name'] ?? 'Tanpa Advertiser / Tim'),
                    'cs_code' => $first?->advertiser?->cs_code ?? ($advMeta['cs_code'] ?? '-'),
                    'team_role' => $advMeta['team_role'] ?? 'advertiser',
                    'is_junior_dealer' => $advMeta['is_junior_dealer'] ?? false,
                    'cogs_tier' => $advMeta['cogs_tier'] ?? 'entry_dealer',
                    'handling_mode' => $advMeta['handling_mode'] ?? 'shared_cs',
                    'is_cs' => $advMeta['is_cs'] ?? false,
                    'spend_before_tax' => $spendBeforeTax,
                    'tax_amount' => $taxAmount,
                    'total_spend_with_tax' => $spend,
                    'total_chats' => $chats,
                    'avg_cpl' => $chats > 0 ? round($spend / $chats, 2) : 0.00,
                    'days_count' => $advMetrics->count(),
                    'sales_summary' => $salesData['summary'],
                    'sales_detail' => $salesData,
                    'cs_breakdown' => $csBreakdown,
                ];
            }
        )->sortByDesc('total_spend_with_tax')->values();

        return [
            'metrics' => $metrics,
            'advertisers' => $advertisers,
            'advertiserStats' => $advertiserStats,
            'stats' => [
                'totalSpendBeforeTax' => $totalSpendBeforeTax,
                'totalTaxAmount' => $totalTaxAmount,
                'totalSpendWithTax' => $totalSpendWithTax,
                'totalChats' => $totalChats,
                'avgCpl' => $avgCpl,
                'totalOrders' => $overallSales['summary']['total_orders'],
                'totalBox' => $overallSales['summary']['total_box'],
                'deliveredBox' => $overallSales['summary']['delivered_box'],
                'inProcessBox' => $overallSales['summary']['in_process_box'],
                'returnBox' => $overallSales['summary']['return_box'],
                'totalGrossRevenue' => $overallSales['summary']['gross_revenue'],
                'totalCogs' => $overallSales['summary']['cogs_total'],
                'productMarginPercent' => $overallSales['summary']['product_margin_percent'],
                'totalGrossProfit' => $overallSales['summary']['gross_profit'],
                'totalNetProfit' => $overallSales['summary']['net_profit'],
                'roas' => $overallSales['summary']['roas'],
                'verifiedCount' => $metrics->whereNotNull('verified_by_accounting_at')->count(),
                'totalDays' => $groupedByDate->count(),
                'totalEntries' => $metrics->count(),
            ],
        ];
    }

    /**
     * Build deferred snapshots lookup cleanly for the requested period.
     *
     * @return Collection<string, DailyFinancialSnapshot>
     */
    public function getSnapshotsKeyedByDate(?int $selectedTeamId, string $startDate, string $endDate): Collection
    {
        return DailyFinancialSnapshot::withoutGlobalScopes()
            ->forScopedTeam($selectedTeamId)
            ->whereBetween('snapshot_date', [$startDate, $endDate])
            ->get(['id', 'team_id', 'snapshot_date', 'total_orders', 'gross_revenue', 'gross_profit', 'ad_spend_total', 'net_profit_after_ads'])
            ->keyBy(fn (DailyFinancialSnapshot $s) => $s->snapshot_date?->format('Y-m-d') ?? '');
    }

    /**
     * Build deferred daily trend series from SQL aggregates (no full Order model hydration needed).
     *
     * @return array<string, array<int, mixed>>
     */
    public function getDeferredChartData(?int $selectedTeamId, ?int $selectedAdvertiserId, string $startDate, string $endDate): array
    {
        $adByDate = AdDailyMetric::withoutGlobalScopes()
            ->forScopedTeam($selectedTeamId)
            ->when($selectedAdvertiserId, fn ($q) => $q->where('advertiser_user_id', $selectedAdvertiserId))
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->groupBy('metric_date')
            ->orderBy('metric_date')
            ->selectRaw('metric_date, COALESCE(SUM(total_spend_with_tax), 0) as spend, COALESCE(SUM(total_chats), 0) as chats')
            ->get()
            ->keyBy(fn ($r) => $r->metric_date?->format('Y-m-d') ?? '');

        $orderByDate = Order::withoutGlobalScope(TeamScope::class)
            ->forScopedTeam($selectedTeamId)
            ->when($selectedAdvertiserId, fn ($q) => $q->where('advertiser_user_id', $selectedAdvertiserId))
            ->whereBetween('order_date', [$startDate, $endDate])
            ->groupBy('order_date')
            ->selectRaw("order_date, COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN gross_revenue ELSE 0 END), 0) as revenue, COALESCE(SUM(gross_profit), 0) as gross_profit")
            ->get()
            ->keyBy(fn ($r) => $r->order_date?->format('Y-m-d') ?? '');

        $labels = [];
        $spend = [];
        $chats = [];
        $revenue = [];
        $netProfit = [];

        foreach ($adByDate as $dateStr => $adRow) {
            $ordRow = $orderByDate->get($dateStr);
            $daySpend = (float) $adRow->spend;
            $dayGp = (float) ($ordRow->gross_profit ?? 0);

            $labels[] = $adRow->metric_date?->format('d M') ?? $dateStr;
            $spend[] = $daySpend;
            $chats[] = (int) $adRow->chats;
            $revenue[] = (float) ($ordRow->revenue ?? 0);
            $netProfit[] = round($dayGp - $daySpend, 2);
        }

        return [
            'labels' => $labels,
            'spend' => $spend,
            'chats' => $chats,
            'revenue' => $revenue,
            'netProfit' => $netProfit,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function resolveAdvertiserOptions(?int $selectedTeamId, Collection $teams): Collection
    {
        if ($selectedTeamId === -1) {
            return collect();
        }

        if ($selectedTeamId !== null) {
            $teamModel = $teams->firstWhere('id', $selectedTeamId) ?? Team::find($selectedTeamId, ['id', 'code', 'name']);
            if (!$teamModel) {
                return collect();
            }

            $teamModel->loadMissing('activeMembers:id,name,cs_code');

            return $teamModel->activeMembers
                ->filter(fn ($u) => $u->pivot->is_advertiser || in_array($u->pivot->team_role, ['advertiser', 'leader'], true))
                ->map(function ($u) {
                    $isLeader = $u->pivot->team_role === 'leader';
                    $isJd = !$isLeader && (bool) ($u->pivot->is_junior_dealer ?? false);

                    return [
                        'id' => $u->id,
                        'name' => $u->name,
                        'cs_code' => $u->cs_code,
                        'team_role' => $u->pivot->team_role,
                        'is_junior_dealer' => $isJd,
                        'is_cs' => (bool) $u->pivot->is_cs,
                        'handling_mode' => $u->pivot->handling_mode ?? 'shared_cs',
                        'cogs_tier' => $isLeader ? 'entry_dealer' : 'junior_dealer',
                    ];
                })
                ->values();
        }

        $leaderIds = TeamUser::where('team_role', 'leader')
            ->where('is_active', true)
            ->pluck('user_id')
            ->flip();

        return User::query()
            ->advertiserMembersForTeam(null)
            ->orderBy('name')
            ->get(['id', 'name', 'cs_code'])
            ->map(function ($u) use ($leaderIds) {
                $isLeader = $leaderIds->has($u->id);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'cs_code' => $u->cs_code,
                    'team_role' => $isLeader ? 'leader' : 'advertiser',
                    'is_junior_dealer' => false,
                    'is_cs' => false,
                    'handling_mode' => 'shared_cs',
                    'cogs_tier' => $isLeader ? 'entry_dealer' : 'junior_dealer',
                ];
            });
    }

    /**
     * @param Collection<int, Order> $orderSlice
     * @return array<string, mixed>
     */
    protected function buildSalesData(Collection $orderSlice, float $adSpend = 0.0): array
    {
        $validOrders = $orderSlice->where('shipping_status', '!=', 'return');
        $totalOrders = $orderSlice->count();
        $returnOrders = $orderSlice->where('shipping_status', 'return')->count();
        $totalBox = round((float) $validOrders->sum('total_box'), 2);
        $deliveredBox = round((float) $orderSlice->where('shipping_status', 'terkirim')->sum('total_box'), 2);
        $inProcessBox = round((float) $orderSlice->whereNotIn('shipping_status', ['terkirim', 'return'])->sum('total_box'), 2);
        $returnBox = round((float) $orderSlice->where('shipping_status', 'return')->sum('total_box'), 2);

        $grossRevenue = (float) $validOrders->sum('gross_revenue');
        $cogsTotal = (float) $validOrders->sum('cogs_total');
        $shippingTotal = (float) $validOrders->sum('shipping_cost');
        $feeTotal = (float) $validOrders->sum('payment_fee_amount');
        $promoTotal = (float) $validOrders->sum('promo_other_cost');
        $returnLossTotal = round(abs((float) $orderSlice->where('shipping_status', 'return')->sum('gross_profit')), 2);
        $otherCostTotal = round($shippingTotal + $feeTotal + $promoTotal + $returnLossTotal, 2);

        $productMarginRp = round($grossRevenue - $cogsTotal, 2);
        $productMarginPercent = $grossRevenue > 0 ? round(($productMarginRp / $grossRevenue) * 100, 1) : 0.0;

        $grossProfit = (float) $orderSlice->sum('gross_profit');
        $grossProfitMarginPercent = $grossRevenue > 0 ? round(($grossProfit / $grossRevenue) * 100, 1) : 0.0;

        $netProfit = round($grossProfit - $adSpend, 2);
        $netMarginPercent = $grossRevenue > 0 ? round(($netProfit / $grossRevenue) * 100, 1) : 0.0;
        $roas = $adSpend > 0 ? round($grossRevenue / $adSpend, 2) : 0.0;

        $productMap = [];
        foreach ($validOrders as $ord) {
            if ($ord->items->isNotEmpty()) {
                foreach ($ord->items as $item) {
                    $label = $item->item_label ?: ($item->bundle?->name ?? ($item->product?->name ?? 'Produk'));
                    $key = $item->product_bundle_id ? 'bundle_' . $item->product_bundle_id : 'label_' . $label;
                    if (!isset($productMap[$key])) {
                        $productMap[$key] = ['label' => $label, 'orders_count' => 0, 'qty' => 0, 'box_qty' => 0.0, 'revenue' => 0.0, 'cogs' => 0.0];
                    }
                    $productMap[$key]['orders_count']++;
                    $productMap[$key]['qty'] += (int) $item->qty;
                    $productMap[$key]['box_qty'] += (float) $item->box_qty;
                    $productMap[$key]['revenue'] += (float) $item->subtotal_revenue;
                    $productMap[$key]['cogs'] += (float) $item->subtotal_cogs;
                }
            } else {
                if (!isset($productMap['fallback'])) {
                    $productMap['fallback'] = ['label' => 'Paket Order', 'orders_count' => 0, 'qty' => 0, 'box_qty' => 0.0, 'revenue' => 0.0, 'cogs' => 0.0];
                }
                $productMap['fallback']['orders_count']++;
                $productMap['fallback']['qty']++;
                $productMap['fallback']['box_qty'] += (float) $ord->total_box;
                $productMap['fallback']['revenue'] += (float) $ord->gross_revenue;
                $productMap['fallback']['cogs'] += (float) $ord->cogs_total;
            }
        }

        $productBreakdown = collect(array_values($productMap))->map(function ($p) {
            $marginRp = round($p['revenue'] - $p['cogs'], 2);

            return [
                'label' => $p['label'],
                'orders_count' => $p['orders_count'],
                'qty' => $p['qty'],
                'box_qty' => round($p['box_qty'], 2),
                'revenue' => round($p['revenue'], 2),
                'cogs' => round($p['cogs'], 2),
                'margin_rp' => $marginRp,
                'margin_percent' => $p['revenue'] > 0 ? round(($marginRp / $p['revenue']) * 100, 1) : 0.0,
            ];
        })->sortByDesc('revenue')->values()->toArray();

        $ordersList = $orderSlice->map(function ($ord) {
            $rev = (float) $ord->gross_revenue;
            $cogs = (float) $ord->cogs_total;
            $gp = (float) $ord->gross_profit;

            return [
                'id' => $ord->id,
                'order_number' => $ord->order_number,
                'order_date' => $ord->order_date?->format('Y-m-d') ?? '',
                'customer_name' => $ord->customer?->name ?? '-',
                'cs_name' => $ord->cs?->name ?? '-',
                'item_label' => $ord->items->first()?->item_label ?? 'Paket Produk',
                'total_box' => round((float) $ord->total_box, 2),
                'gross_revenue' => $rev,
                'cogs_total' => $cogs,
                'cogs_tier' => $ord->cogs_tier,
                'other_costs' => $ord->shipping_status === 'return'
                    ? round(abs($gp), 2)
                    : round((float) $ord->shipping_cost + (float) $ord->payment_fee_amount + (float) $ord->promo_other_cost, 2),
                'gross_profit' => $gp,
                'product_margin_percent' => $rev > 0 ? round((($rev - $cogs) / $rev) * 100, 1) : 0.0,
                'order_margin_percent' => $rev > 0 ? round(($gp / $rev) * 100, 1) : 0.0,
                'shipping_status' => $ord->shipping_status,
                'payment_code' => $ord->paymentMethod?->code ?? '-',
                'courier_code' => $ord->courier?->code ?? '-',
            ];
        })->values()->toArray();

        return [
            'summary' => [
                'total_orders' => $totalOrders,
                'return_orders' => $returnOrders,
                'total_box' => $totalBox,
                'delivered_box' => $deliveredBox,
                'in_process_box' => $inProcessBox,
                'return_box' => $returnBox,
                'gross_revenue' => round($grossRevenue, 2),
                'cogs_total' => round($cogsTotal, 2),
                'other_costs_total' => $otherCostTotal,
                'product_margin_rp' => $productMarginRp,
                'product_margin_percent' => $productMarginPercent,
                'gross_profit' => round($grossProfit, 2),
                'gross_profit_margin_percent' => $grossProfitMarginPercent,
                'ad_spend' => round($adSpend, 2),
                'net_profit' => $netProfit,
                'net_margin_percent' => $netMarginPercent,
                'roas' => $roas,
            ],
            'product_breakdown' => $productBreakdown,
            'orders' => $ordersList,
        ];
    }

    /**
     * @param Collection<int, Order> $advOrders
     * @return array<int, array<string, mixed>>
     */
    protected function buildCsBreakdown(Collection $advOrders, int $advId, float $advValidRevenue): array
    {
        return $advOrders->groupBy('cs_user_id')->map(function ($csOrders) use ($advId, $advValidRevenue) {
            $csUser = $csOrders->first()?->cs;
            $validCsOrders = $csOrders->where('shipping_status', '!=', 'return');
            $csRev = (float) $validCsOrders->sum('gross_revenue');
            $csCogs = (float) $validCsOrders->sum('cogs_total');
            $csGp = (float) $csOrders->sum('gross_profit');

            return [
                'cs_user_id' => $csUser?->id,
                'name' => $csUser?->name ?? 'Tanpa CS',
                'cs_code' => $csUser?->cs_code ?? '-',
                'is_self_cs' => $advId && $csUser && ($advId === (int) $csUser->id),
                'total_orders' => $csOrders->count(),
                'return_orders' => $csOrders->where('shipping_status', 'return')->count(),
                'total_box' => round((float) $validCsOrders->sum('total_box'), 2),
                'delivered_box' => round((float) $csOrders->where('shipping_status', 'terkirim')->sum('total_box'), 2),
                'in_process_box' => round((float) $csOrders->whereNotIn('shipping_status', ['terkirim', 'return'])->sum('total_box'), 2),
                'return_box' => round((float) $csOrders->where('shipping_status', 'return')->sum('total_box'), 2),
                'gross_revenue' => round($csRev, 2),
                'gross_profit' => round($csGp, 2),
                'product_margin_percent' => $csRev > 0 ? round((($csRev - $csCogs) / $csRev) * 100, 1) : 0.0,
                'share_percent' => $advValidRevenue > 0 ? round(($csRev / $advValidRevenue) * 100, 1) : 0.0,
            ];
        })->sortByDesc('gross_revenue')->values()->toArray();
    }
}

