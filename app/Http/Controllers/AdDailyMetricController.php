<?php

namespace App\Http\Controllers;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Models\AdDailyMetric;
use App\Models\AdPlatform;
use App\Models\DailyFinancialSnapshot;
use App\Models\Order;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdDailyMetricController extends Controller
{
    public function __construct(
        protected RebuildDailySnapshotAction $rebuildSnapshot
    ) {}

    public function index(Request $request): Response
    {
        $activeTeamId = session('active_team_id');
        if (!$activeTeamId || $activeTeamId === 'all') {
            $azizTeam = Team::where('code', 'TIM-AZIZ')->first();
            $activeTeamId = $azizTeam ? (string)$azizTeam->id : null;
        }
        $selectedTeamId = $request->query('team_id', ($activeTeamId === 'all' || !$activeTeamId) ? null : (int) $activeTeamId);
        $selectedAdvertiserId = $request->query('advertiser_id') ? (int) $request->query('advertiser_id') : null;

        // Date range
        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());

        $query = AdDailyMetric::withoutGlobalScopes()
            ->with(['platform', 'advertiser', 'inputBy', 'team'])
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->orderBy('metric_date', 'desc')
            ->orderBy('advertiser_user_id', 'asc');

        if ($selectedTeamId) {
            $query->where('team_id', $selectedTeamId);
        }

        if ($selectedAdvertiserId) {
            $query->where('advertiser_user_id', $selectedAdvertiserId);
        }

        $metrics = $query->get();

        // Also fetch daily snapshots for these dates to show combined omset, cogs, profit
        $snapshotQuery = DailyFinancialSnapshot::withoutGlobalScopes()
            ->whereBetween('snapshot_date', [$startDate, $endDate]);

        if ($selectedTeamId) {
            $snapshotQuery->where('team_id', $selectedTeamId);
        }

        $snapshots = $snapshotQuery->get()->keyBy(fn($s) => Carbon::parse($s->snapshot_date)->toDateString());

        // Fetch orders in range with items & relations for sales, profit, and product margin breakdown
        $orderQuery = Order::withoutGlobalScopes()
            ->with(['items.bundle', 'items.product', 'cs:id,name,cs_code', 'advertiser:id,name,cs_code', 'customer:id,name', 'courier:id,code,name', 'paymentMethod:id,code'])
            ->whereBetween('order_date', [$startDate, $endDate])
            ->orderBy('order_date', 'desc')
            ->orderBy('id', 'desc');

        if ($selectedTeamId) {
            $orderQuery->where('team_id', $selectedTeamId);
        }

        if ($selectedAdvertiserId) {
            $orderQuery->where('advertiser_user_id', $selectedAdvertiserId);
        }

        $orders = $orderQuery->get();

        // Helper to compute sales, product margin, and transaction detail for any slice of orders + ad spend
        $buildSalesData = function ($orderSlice, float $adSpend = 0.0) {
            $validOrders = $orderSlice->where('shipping_status', '!=', 'return');
            $totalOrders = $orderSlice->count();
            $returnOrders = $orderSlice->where('shipping_status', 'return')->count();
            $totalBox = round((float) $validOrders->sum('total_box'), 2);

            $grossRevenue = (float) $validOrders->sum('gross_revenue');
            $cogsTotal = (float) $validOrders->sum('cogs_total');
            $shippingTotal = (float) $orderSlice->sum('shipping_cost');
            $feeTotal = (float) $validOrders->sum('payment_fee_amount');
            $promoTotal = (float) $validOrders->sum('promo_other_cost');
            $otherCostTotal = round($shippingTotal + $feeTotal + $promoTotal, 2);

            $productMarginRp = round($grossRevenue - $cogsTotal, 2);
            $productMarginPercent = $grossRevenue > 0 ? round(($productMarginRp / $grossRevenue) * 100, 1) : 0.0;

            $grossProfit = (float) $orderSlice->sum('gross_profit');
            $grossProfitMarginPercent = $grossRevenue > 0 ? round(($grossProfit / $grossRevenue) * 100, 1) : 0.0;

            $netProfit = round($grossProfit - $adSpend, 2);
            $netMarginPercent = $grossRevenue > 0 ? round(($netProfit / $grossRevenue) * 100, 1) : 0.0;
            $roas = $adSpend > 0 ? round($grossRevenue / $adSpend, 2) : 0.0;

            // Breakdown per Product / Bundle from non-return orders
            $productMap = [];
            foreach ($validOrders as $ord) {
                if ($ord->items->isNotEmpty()) {
                    foreach ($ord->items as $item) {
                        $label = $item->item_label ?: ($item->bundle?->name ?? ($item->product?->name ?? 'Produk'));
                        $key = $item->product_bundle_id ? 'bundle_' . $item->product_bundle_id : 'label_' . $label;
                        if (!isset($productMap[$key])) {
                            $productMap[$key] = [
                                'label' => $label,
                                'orders_count' => 0,
                                'qty' => 0,
                                'box_qty' => 0.0,
                                'revenue' => 0.0,
                                'cogs' => 0.0,
                            ];
                        }
                        $productMap[$key]['orders_count'] += 1;
                        $productMap[$key]['qty'] += (int) $item->qty;
                        $productMap[$key]['box_qty'] += (float) $item->box_qty;
                        $productMap[$key]['revenue'] += (float) $item->subtotal_revenue;
                        $productMap[$key]['cogs'] += (float) $item->subtotal_cogs;
                    }
                } else {
                    $label = 'Paket Order';
                    if (!isset($productMap['fallback'])) {
                        $productMap['fallback'] = [
                            'label' => $label,
                            'orders_count' => 0,
                            'qty' => 0,
                            'box_qty' => 0.0,
                            'revenue' => 0.0,
                            'cogs' => 0.0,
                        ];
                    }
                    $productMap['fallback']['orders_count'] += 1;
                    $productMap['fallback']['qty'] += 1;
                    $productMap['fallback']['box_qty'] += (float) $ord->total_box;
                    $productMap['fallback']['revenue'] += (float) $ord->gross_revenue;
                    $productMap['fallback']['cogs'] += (float) $ord->cogs_total;
                }
            }

            $productBreakdown = collect(array_values($productMap))->map(function ($p) {
                $marginRp = round($p['revenue'] - $p['cogs'], 2);
                $marginPct = $p['revenue'] > 0 ? round(($marginRp / $p['revenue']) * 100, 1) : 0.0;
                return [
                    'label' => $p['label'],
                    'orders_count' => $p['orders_count'],
                    'qty' => $p['qty'],
                    'box_qty' => round($p['box_qty'], 2),
                    'revenue' => round($p['revenue'], 2),
                    'cogs' => round($p['cogs'], 2),
                    'margin_rp' => $marginRp,
                    'margin_percent' => $marginPct,
                ];
            })->sortByDesc('revenue')->values()->toArray();

            $ordersList = $orderSlice->map(function ($ord) {
                $rev = (float) $ord->gross_revenue;
                $cogs = (float) $ord->cogs_total;
                $otherCosts = round((float)$ord->shipping_cost + (float)$ord->payment_fee_amount + (float)$ord->promo_other_cost, 2);
                $gp = (float) $ord->gross_profit;
                $prodMarginPct = $rev > 0 ? round((($rev - $cogs) / $rev) * 100, 1) : 0.0;
                $netOrderMarginPct = $rev > 0 ? round(($gp / $rev) * 100, 1) : 0.0;
                $itemLabel = $ord->items->first()?->item_label ?? 'Paket Produk';

                return [
                    'id' => $ord->id,
                    'order_number' => $ord->order_number,
                    'order_date' => Carbon::parse($ord->order_date)->toDateString(),
                    'customer_name' => $ord->customer?->name ?? '-',
                    'cs_name' => $ord->cs?->name ?? '-',
                    'item_label' => $itemLabel,
                    'total_box' => round((float) $ord->total_box, 2),
                    'gross_revenue' => $rev,
                    'cogs_total' => $cogs,
                    'cogs_tier' => $ord->cogs_tier,
                    'other_costs' => $otherCosts,
                    'gross_profit' => $gp,
                    'product_margin_percent' => $prodMarginPct,
                    'order_margin_percent' => $netOrderMarginPct,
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
        };

        // Group orders by date & advertiser and also by date alone (for team-level rows)
        $ordersByDateAdv = $orders->groupBy(fn($o) => Carbon::parse($o->order_date)->toDateString() . '_' . ($o->advertiser_user_id ?: 0));
        $ordersByDate = $orders->groupBy(fn($o) => Carbon::parse($o->order_date)->toDateString());
        $ordersByAdv = $orders->groupBy(fn($o) => $o->advertiser_user_id ?: 0);

        // Attach per-row sales summary & detail onto each metric item
        $metrics = $metrics->map(function ($m) use ($ordersByDateAdv, $ordersByDate, $buildSalesData) {
            $dateStr = Carbon::parse($m->metric_date)->toDateString();
            $rowOrders = $m->advertiser_user_id
                ? $ordersByDateAdv->get($dateStr . '_' . $m->advertiser_user_id, collect())
                : $ordersByDate->get($dateStr, collect());

            $salesData = $buildSalesData($rowOrders, (float) $m->total_spend_with_tax);
            $m->setAttribute('sales_summary', $salesData['summary']);
            $m->setAttribute('sales_detail', $salesData);
            return $m;
        });

        // Aggregate statistics for KPI cards
        $totalSpendBeforeTax = (float) $metrics->sum('spend_before_tax');
        $totalTaxAmount = (float) $metrics->sum('tax_amount');
        $totalSpendWithTax = (float) $metrics->sum('total_spend_with_tax');
        $totalChats = (int) $metrics->sum('total_chats');
        $avgCpl = $totalChats > 0 ? round($totalSpendWithTax / $totalChats, 2) : 0.00;

        $overallSales = $buildSalesData($orders, $totalSpendWithTax);
        $totalGrossProfit = $overallSales['summary']['gross_profit'];
        $totalNetProfit = $overallSales['summary']['net_profit'];

        // Chronological chart data aggregated per date across advertisers
        $groupedByDate = $metrics->groupBy(fn($m) => Carbon::parse($m->metric_date)->toDateString())->sortKeys();
        $chartData = [
            'labels' => $groupedByDate->keys()->map(fn($d) => Carbon::parse($d)->format('d M'))->values()->toArray(),
            'spend' => $groupedByDate->map(fn($dayMetrics) => (float) $dayMetrics->sum('total_spend_with_tax'))->values()->toArray(),
            'chats' => $groupedByDate->map(fn($dayMetrics) => (int) $dayMetrics->sum('total_chats'))->values()->toArray(),
            'revenue' => $groupedByDate->keys()->map(function ($dateStr) use ($ordersByDate) {
                return (float) $ordersByDate->get($dateStr, collect())->where('shipping_status', '!=', 'return')->sum('gross_revenue');
            })->values()->toArray(),
            'netProfit' => $groupedByDate->map(function ($dayMetrics, $dateStr) use ($ordersByDate) {
                $dayGrossProfit = (float) $ordersByDate->get($dateStr, collect())->sum('gross_profit');
                $daySpend = (float) $dayMetrics->sum('total_spend_with_tax');
                return round($dayGrossProfit - $daySpend, 2);
            })->values()->toArray(),
        ];

        // Advertiser list in active team with their role & handling mode
        $advertisers = collect();
        if ($selectedTeamId) {
            $teamModel = Team::with(['activeMembers'])->find($selectedTeamId);
            if ($teamModel) {
                $advertisers = $teamModel->activeMembers
                    ->filter(fn($u) => $u->pivot->is_advertiser || in_array($u->pivot->team_role, ['advertiser', 'leader']))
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
                            'cogs_tier' => $isJd ? 'junior_dealer' : 'entry_dealer',
                        ];
                    })
                    ->values();
            }
        } else {
            $advertisers = User::whereHas('teams', fn($q) => $q->where('team_user.is_advertiser', true)->orWhereIn('team_user.team_role', ['advertiser', 'leader']))
                ->get(['id', 'name', 'cs_code'])
                ->map(fn($u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'cs_code' => $u->cs_code,
                    'team_role' => 'advertiser',
                    'is_junior_dealer' => false,
                    'is_cs' => false,
                    'handling_mode' => 'shared_cs',
                    'cogs_tier' => 'entry_dealer',
                ]);
        }

        // Breakdown per Advertiser for summary table/cards (including sales, product margin & net profit)
        $advertiserStats = $metrics->groupBy(fn($m) => $m->advertiser_user_id ?: 0)->map(function ($advMetrics, $advId) use ($advertisers, $ordersByAdv, $orders, $buildSalesData) {
            $first = $advMetrics->first();
            $advMeta = $advertisers->firstWhere('id', (int) $advId);
            $spendBeforeTax = (float) $advMetrics->sum('spend_before_tax');
            $taxAmount = (float) $advMetrics->sum('tax_amount');
            $spend = (float) $advMetrics->sum('total_spend_with_tax');
            $chats = (int) $advMetrics->sum('total_chats');

            $advOrders = $advId ? $ordersByAdv->get($advId, collect()) : $orders;
            $salesData = $buildSalesData($advOrders, $spend);

            // Rincian CS penangan untuk expand-more row pada tabel Rekap Advertiser & CS
            $advValidRevenue = (float) $salesData['summary']['gross_revenue'];
            $csBreakdown = $advOrders->groupBy('cs_user_id')->map(function ($csOrders) use ($advId, $advValidRevenue) {
                $csUser = $csOrders->first()?->cs;
                $validCsOrders = $csOrders->where('shipping_status', '!=', 'return');
                $csRev = (float) $validCsOrders->sum('gross_revenue');
                $csCogs = (float) $validCsOrders->sum('cogs_total');
                $csGp = (float) $csOrders->sum('gross_profit');
                $csMarginPct = $csRev > 0 ? round((($csRev - $csCogs) / $csRev) * 100, 1) : 0.0;
                $sharePct = $advValidRevenue > 0 ? round(($csRev / $advValidRevenue) * 100, 1) : 0.0;

                return [
                    'cs_user_id' => $csUser?->id,
                    'name' => $csUser?->name ?? 'Tanpa CS',
                    'cs_code' => $csUser?->cs_code ?? '-',
                    'is_self_cs' => $advId && $csUser && ((int) $advId === (int) $csUser->id),
                    'total_orders' => $csOrders->count(),
                    'return_orders' => $csOrders->where('shipping_status', 'return')->count(),
                    'total_box' => round((float) $validCsOrders->sum('total_box'), 2),
                    'gross_revenue' => round($csRev, 2),
                    'gross_profit' => round($csGp, 2),
                    'product_margin_percent' => $csMarginPct,
                    'share_percent' => $sharePct,
                ];
            })->sortByDesc('gross_revenue')->values()->toArray();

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
        })->sortByDesc('total_spend_with_tax')->values();

        $teams = Team::where('is_active', true)->get(['id', 'code', 'name']);
        $platforms = AdPlatform::where('is_active', true)->get();

        return Inertia::render('Ads/DailyAnalysis', [
            'metrics' => $metrics,
            'snapshots' => $snapshots,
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
                'totalGrossRevenue' => $overallSales['summary']['gross_revenue'],
                'totalCogs' => $overallSales['summary']['cogs_total'],
                'productMarginPercent' => $overallSales['summary']['product_margin_percent'],
                'totalGrossProfit' => $totalGrossProfit,
                'totalNetProfit' => $totalNetProfit,
                'roas' => $overallSales['summary']['roas'],
                'verifiedCount' => $metrics->whereNotNull('verified_by_accounting_at')->count(),
                'totalDays' => $groupedByDate->count(),
                'totalEntries' => $metrics->count(),
            ],
            'chartData' => $chartData,
            'teams' => $teams,
            'platforms' => $platforms,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'team_id' => $selectedTeamId,
                'advertiser_id' => $selectedAdvertiserId,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'team_id' => 'required|exists:teams,id',
            'metric_date' => 'required|date',
            'ad_platform_id' => 'nullable|exists:ad_platforms,id',
            'advertiser_user_id' => 'nullable|exists:users,id',
            'spend_before_tax' => 'required|numeric|min:0',
            'tax_percent' => 'nullable|numeric|min:0',
            'total_chats' => 'required|integer|min:0',
        ]);

        $spendBeforeTax = (float) $validated['spend_before_tax'];
        $taxPercent = array_key_exists('tax_percent', $validated) && $validated['tax_percent'] !== null
            ? (float) $validated['tax_percent']
            : 1.00;
        $taxAmount = round($spendBeforeTax * ($taxPercent / 100), 2);
        $totalSpendWithTax = round($spendBeforeTax + $taxAmount, 2);
        $totalChats = (int) $validated['total_chats'];
        $costPerChat = $totalChats > 0 ? round($totalSpendWithTax / $totalChats, 2) : 0.00;

        AdDailyMetric::withoutGlobalScopes()->updateOrCreate(
            [
                'team_id' => $validated['team_id'],
                'metric_date' => $validated['metric_date'],
                'ad_platform_id' => $validated['ad_platform_id'] ?? null,
                'advertiser_user_id' => $validated['advertiser_user_id'] ?? null,
                'campaign_name' => 'ALL',
            ],
            [
                'spend_before_tax' => $spendBeforeTax,
                'tax_percent' => $taxPercent,
                'tax_amount' => $taxAmount,
                'total_spend_with_tax' => $totalSpendWithTax,
                'total_chats' => $totalChats,
                'cost_per_chat' => $costPerChat,
                'input_by_user_id' => auth()->id(),
            ]
        );

        $this->rebuildSnapshot->execute((int)$validated['team_id'], $validated['metric_date']);

        return back()->with('success', 'Data iklan harian per advertiser berhasil disimpan.');
    }

    public function batchStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'entries' => 'required|array|min:1',
            'entries.*.team_id' => 'required|exists:teams,id',
            'entries.*.metric_date' => 'required|date',
            'entries.*.ad_platform_id' => 'nullable|exists:ad_platforms,id',
            'entries.*.advertiser_user_id' => 'nullable|exists:users,id',
            'entries.*.spend_before_tax' => 'required|numeric|min:0',
            'entries.*.tax_percent' => 'nullable|numeric|min:0',
            'entries.*.total_chats' => 'required|integer|min:0',
        ]);

        $affectedDatesByTeam = [];

        foreach ($validated['entries'] as $entry) {
            $spendBeforeTax = (float) $entry['spend_before_tax'];
            $taxPercent = array_key_exists('tax_percent', $entry) && $entry['tax_percent'] !== null
                ? (float) $entry['tax_percent']
                : 1.00;
            $taxAmount = round($spendBeforeTax * ($taxPercent / 100), 2);
            $totalSpendWithTax = round($spendBeforeTax + $taxAmount, 2);
            $totalChats = (int) $entry['total_chats'];
            $costPerChat = $totalChats > 0 ? round($totalSpendWithTax / $totalChats, 2) : 0.00;

            AdDailyMetric::withoutGlobalScopes()->updateOrCreate(
                [
                    'team_id' => $entry['team_id'],
                    'metric_date' => $entry['metric_date'],
                    'ad_platform_id' => $entry['ad_platform_id'] ?? null,
                    'advertiser_user_id' => $entry['advertiser_user_id'] ?? null,
                    'campaign_name' => 'ALL',
                ],
                [
                    'spend_before_tax' => $spendBeforeTax,
                    'tax_percent' => $taxPercent,
                    'tax_amount' => $taxAmount,
                    'total_spend_with_tax' => $totalSpendWithTax,
                    'total_chats' => $totalChats,
                    'cost_per_chat' => $costPerChat,
                    'input_by_user_id' => auth()->id(),
                ]
            );

            $affectedDatesByTeam[$entry['team_id']][$entry['metric_date']] = true;
        }

        foreach ($affectedDatesByTeam as $teamId => $dates) {
            foreach (array_keys($dates) as $date) {
                $this->rebuildSnapshot->execute((int)$teamId, $date);
            }
        }

        return back()->with('success', count($validated['entries']) . ' entri data iklan berhasil disimpan secara batch.');
    }

    public function verify(Request $request, AdDailyMetric $metric): RedirectResponse
    {
        $user = $request->user();
        if (!$user->isAccounting() && !$user->isOwner()) {
            abort(403, 'Hanya Akuntansi atau Owner yang dapat memverifikasi iklan.');
        }

        $metric->update([
            'verified_by_accounting_at' => $metric->verified_by_accounting_at ? null : now(),
        ]);

        return back()->with('success', 'Status verifikasi akuntansi diperbarui.');
    }
}
