<?php

namespace App\Http\Controllers;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Concerns\TeamScope;
use App\Models\AdDailyMetric;
use App\Models\AdPlatform;
use App\Models\AiSetting;
use App\Models\DailyFinancialSnapshot;
use App\Models\Order;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NineRouterAdSpendParserService;
use App\Services\NineRouterOrderParserService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AdDailyMetricController extends Controller
{
    public function __construct(
        protected RebuildDailySnapshotAction $rebuildSnapshot,
        protected NineRouterAdSpendParserService $spendParser
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $selectedTeamId = $this->resolveScopedTeamId($request, $request->query('team_id'));
        $selectedAdvertiserId = $request->query('advertiser_id') ? (int) $request->query('advertiser_id') : null;

        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());

        $query = AdDailyMetric::withoutGlobalScopes()
            ->with(['platform', 'advertiser', 'inputBy', 'team'])
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->orderBy('metric_date', 'desc')
            ->orderBy('advertiser_user_id', 'asc');

        if ($selectedTeamId === -1) {
            $query->whereRaw('1 = 0');
        } elseif ($selectedTeamId !== null) {
            $query->where('team_id', $selectedTeamId);
        }

        if ($selectedAdvertiserId) {
            $query->where('advertiser_user_id', $selectedAdvertiserId);
        }

        $metrics = $query->get();

        $snapshotQuery = DailyFinancialSnapshot::withoutGlobalScopes()
            ->whereBetween('snapshot_date', [$startDate, $endDate]);

        if ($selectedTeamId === -1) {
            $snapshotQuery->whereRaw('1 = 0');
        } elseif ($selectedTeamId !== null) {
            $snapshotQuery->where('team_id', $selectedTeamId);
        }

        $snapshots = $snapshotQuery->get()->keyBy(fn ($s) => Carbon::parse($s->snapshot_date)->toDateString());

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
            ->whereBetween('order_date', [$startDate, $endDate])
            ->orderBy('order_date', 'desc')
            ->orderBy('id', 'desc');

        if ($selectedTeamId === -1) {
            $orderQuery->whereRaw('1 = 0');
        } elseif ($selectedTeamId !== null) {
            $orderQuery->where('team_id', $selectedTeamId);
        }

        if ($selectedAdvertiserId) {
            $orderQuery->where('advertiser_user_id', $selectedAdvertiserId);
        }

        $orders = $orderQuery->get([
            'id', 'team_id', 'order_number', 'order_date', 'customer_id', 'cs_user_id',
            'advertiser_user_id', 'courier_id', 'payment_method_id', 'shipping_status',
            'cogs_tier', 'total_box', 'gross_revenue', 'cogs_total', 'shipping_cost',
            'payment_fee_amount', 'promo_other_cost', 'gross_profit',
        ]);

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
                $otherCosts = round((float) $ord->shipping_cost + (float) $ord->payment_fee_amount + (float) $ord->promo_other_cost, 2);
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

        $ordersByDateAdv = $orders->groupBy(fn ($o) => Carbon::parse($o->order_date)->toDateString() . '_' . ($o->advertiser_user_id ?: 0));
        $ordersByDate = $orders->groupBy(fn ($o) => Carbon::parse($o->order_date)->toDateString());
        $ordersByAdv = $orders->groupBy(fn ($o) => $o->advertiser_user_id ?: 0);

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

        $totalSpendBeforeTax = (float) $metrics->sum('spend_before_tax');
        $totalTaxAmount = (float) $metrics->sum('tax_amount');
        $totalSpendWithTax = (float) $metrics->sum('total_spend_with_tax');
        $totalChats = (int) $metrics->sum('total_chats');
        $avgCpl = $totalChats > 0 ? round($totalSpendWithTax / $totalChats, 2) : 0.00;

        $overallSales = $buildSalesData($orders, $totalSpendWithTax);
        $totalGrossProfit = $overallSales['summary']['gross_profit'];
        $totalNetProfit = $overallSales['summary']['net_profit'];

        $groupedByDate = $metrics->groupBy(fn ($m) => Carbon::parse($m->metric_date)->toDateString())->sortKeys();
        $chartData = [
            'labels' => $groupedByDate->keys()->map(fn ($d) => Carbon::parse($d)->format('d M'))->values()->toArray(),
            'spend' => $groupedByDate->map(fn ($dayMetrics) => (float) $dayMetrics->sum('total_spend_with_tax'))->values()->toArray(),
            'chats' => $groupedByDate->map(fn ($dayMetrics) => (int) $dayMetrics->sum('total_chats'))->values()->toArray(),
            'revenue' => $groupedByDate->keys()->map(function ($dateStr) use ($ordersByDate) {
                return (float) $ordersByDate->get($dateStr, collect())->where('shipping_status', '!=', 'return')->sum('gross_revenue');
            })->values()->toArray(),
            'netProfit' => $groupedByDate->map(function ($dayMetrics, $dateStr) use ($ordersByDate) {
                $dayGrossProfit = (float) $ordersByDate->get($dateStr, collect())->sum('gross_profit');
                $daySpend = (float) $dayMetrics->sum('total_spend_with_tax');
                return round($dayGrossProfit - $daySpend, 2);
            })->values()->toArray(),
        ];

        $teams = $user->canAccessAllTeams()
            ? Team::where('is_active', true)->get(['id', 'code', 'name'])
            : Team::whereIn('id', $user->activeTeamIds())->where('is_active', true)->get(['id', 'code', 'name']);

        $advertisers = collect();
        if ($selectedTeamId === -1) {
            $advertisers = collect();
        } elseif ($selectedTeamId !== null) {
            $teamModel = $teams->firstWhere('id', $selectedTeamId) ?? Team::find($selectedTeamId);
            if ($teamModel) {
                $teamModel->loadMissing('activeMembers');
                $advertisers = $teamModel->activeMembers
                    ->filter(fn ($u) => $u->pivot->is_advertiser || in_array($u->pivot->team_role, ['advertiser', 'leader']))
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
            $advertisers = User::whereHas('teams', fn ($q) => $q->where('team_user.is_advertiser', true)->orWhereIn('team_user.team_role', ['advertiser', 'leader']))
                ->get(['id', 'name', 'cs_code'])
                ->map(fn ($u) => [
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

        $advertiserStats = $metrics->groupBy(fn ($m) => $m->advertiser_user_id ?: 0)->map(function ($advMetrics, $advId) use ($advertisers, $ordersByAdv, $orders, $buildSalesData) {
            $first = $advMetrics->first();
            $advMeta = $advertisers->firstWhere('id', (int) $advId);
            $spendBeforeTax = (float) $advMetrics->sum('spend_before_tax');
            $taxAmount = (float) $advMetrics->sum('tax_amount');
            $spend = (float) $advMetrics->sum('total_spend_with_tax');
            $chats = (int) $advMetrics->sum('total_chats');

            $advOrders = $advId ? $ordersByAdv->get($advId, collect()) : $orders;
            $salesData = $buildSalesData($advOrders, $spend);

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
                'team_id' => ($selectedTeamId !== null && $selectedTeamId > 0) ? $selectedTeamId : null,
                'advertiser_id' => $selectedAdvertiserId,
            ],
            'permissions' => $user->teamPermissionProfile($selectedTeamId),
            'aiConfig' => (function () {
                $cfg = AiSetting::resolvedConfig();
                return [
                    'provider' => $cfg['provider'],
                    'default_model' => $cfg['default_model'],
                    'has_api_key' => $cfg['has_api_key'],
                    'curated_models' => NineRouterOrderParserService::CURATED_ANTIGRAVITY_MODELS,
                ];
            })(),
        ]);
    }

    public function parse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'raw_text' => 'required|string|min:5|max:250000',
            'mode' => 'nullable|in:ai,local',
            'model' => 'nullable|string|max:150',
            'team_id' => 'nullable|exists:teams,id',
            'default_advertiser_user_id' => 'nullable|exists:users,id',
            'default_ad_platform_id' => 'nullable|exists:ad_platforms,id',
            'default_tax_percent' => 'nullable|numeric|min:0|max:100',
        ]);

        $user = $request->user();
        $scopedTeamId = $this->resolveScopedTeamId($request, $validated['team_id'] ?? null);
        if ($scopedTeamId === -1) {
            abort(403, 'Akun Anda belum terhubung ke tim aktif.');
        }

        $effectiveTeamId = (int) ($validated['team_id'] ?? $scopedTeamId ?: Team::where('is_active', true)->value('id'));
        $profile = $user->teamPermissionProfile($effectiveTeamId);

        if (!$profile['has_active_team'] || !$profile['can_input_ads']) {
            abort(403, 'Hanya Advertiser, Junior Dealer, Ketua Tim, Finance tim, Akuntansi, atau Owner yang dapat memproses input spend iklan.');
        }

        $defaultAdvId = $profile['lock_advertiser_to_self']
            ? (int) $user->id
            : ($validated['default_advertiser_user_id'] ?? null);

        $result = $this->spendParser->parseSpendText($validated['raw_text'], [
            'mode' => $validated['mode'] ?? 'ai',
            'model' => $validated['model'] ?? null,
            'team_id' => $effectiveTeamId,
            'default_advertiser_user_id' => $defaultAdvId,
            'default_ad_platform_id' => $validated['default_ad_platform_id'] ?? null,
            'default_tax_percent' => $validated['default_tax_percent'] ?? 1.00,
        ]);

        // Clamp parsed drafts strictly to the user's own account when Adv / JD
        if ($profile['lock_advertiser_to_self'] && !empty($result['entries']) && is_array($result['entries'])) {
            $clamped = array_map(function (array $row) use ($user, $effectiveTeamId) {
                $row['team_id'] = $effectiveTeamId;
                $row['advertiser_user_id'] = (int) $user->id;
                $row['advertiser_name'] = $user->name;
                return $row;
            }, $result['entries']);
            $result['entries'] = $this->spendParser->annotateExistingConflicts($clamped);
        }

        return response()->json($result);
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
        $teamId = (int) $validated['team_id'];
        $user = $request->user();

        [$metric, $beforeSpend, $wasExisting] = DB::transaction(function () use (
            $user,
            $validated,
            $teamId,
            $spendBeforeTax,
            $taxPercent,
            $taxAmount,
            $totalSpendWithTax,
            $totalChats,
            $costPerChat
        ) {
            Team::whereKey($teamId)->lockForUpdate()->first();

            $existingMetric = $this->authorizeAdMetricEntry($user, $validated);
            $beforeSpend = $existingMetric ? [
                'spend_before_tax' => (float) $existingMetric->spend_before_tax,
                'tax_percent' => (float) $existingMetric->tax_percent,
                'total_spend_with_tax' => (float) $existingMetric->total_spend_with_tax,
                'total_chats' => (int) $existingMetric->total_chats,
            ] : null;

            $metric = AdDailyMetric::withoutGlobalScopes()->updateOrCreate(
                [
                    'team_id' => $teamId,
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
                    'input_by_user_id' => $user->id,
                ]
            );

            $this->rebuildSnapshot->execute($teamId, $validated['metric_date']);

            return [$metric, $beforeSpend, (bool) $existingMetric];
        });

        $advUser = !empty($validated['advertiser_user_id']) ? User::find($validated['advertiser_user_id']) : null;
        $advName = $advUser?->name ?? 'Umum Tim';
        app(ActivityLogger::class)->log(
            'ads',
            $wasExisting ? 'ad_spend_updated' : 'ad_spend_created',
            ($wasExisting ? 'Memperbarui' : 'Menginput') . " spend iklan {$validated['metric_date']} untuk {$advName} (Rp " . number_format($totalSpendWithTax, 0, ',', '.') . ", {$totalChats} chat)",
            [
                'team_id' => $teamId,
                'subject' => $metric,
                'subject_label' => "{$validated['metric_date']} • {$advName}",
                'before' => $beforeSpend,
                'after' => [
                    'spend_before_tax' => $spendBeforeTax,
                    'tax_percent' => $taxPercent,
                    'total_spend_with_tax' => $totalSpendWithTax,
                    'total_chats' => $totalChats,
                ],
                'request' => $request,
            ]
        );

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

        $user = $request->user();
        $affectedDatesByTeam = [];
        $batchByTeam = [];

        DB::transaction(function () use ($validated, $user, &$affectedDatesByTeam, &$batchByTeam) {
            $batchTeamIds = collect($validated['entries'])->pluck('team_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
            if (!empty($batchTeamIds)) {
                Team::whereIn('id', $batchTeamIds)->orderBy('id')->lockForUpdate()->get();
            }

            foreach ($validated['entries'] as $entry) {
                $this->authorizeAdMetricEntry($user, $entry);
            }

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
                if (!isset($batchByTeam[$entry['team_id']])) {
                    $batchByTeam[$entry['team_id']] = ['count' => 0, 'total_spend' => 0.0, 'total_chats' => 0];
                }
                $batchByTeam[$entry['team_id']]['count']++;
                $batchByTeam[$entry['team_id']]['total_spend'] += $totalSpendWithTax;
                $batchByTeam[$entry['team_id']]['total_chats'] += $totalChats;
            }

            foreach ($affectedDatesByTeam as $teamId => $dates) {
                foreach (array_keys($dates) as $date) {
                    $this->rebuildSnapshot->execute((int) $teamId, $date);
                }
            }
        });

        $logger = app(ActivityLogger::class);
        foreach ($batchByTeam as $teamId => $stats) {
            $logger->log(
                'ads',
                'ad_spend_batch_saved',
                "Input batch {$stats['count']} entri spend iklan (Rp " . number_format($stats['total_spend'], 0, ',', '.') . ", {$stats['total_chats']} chat)",
                [
                    'team_id' => (int) $teamId,
                    'subject_type' => 'AdDailyMetric',
                    'subject_label' => "{$stats['count']} Entri Spend Batch",
                    'after' => [
                        'entries_count' => $stats['count'],
                        'total_spend_with_tax' => round($stats['total_spend'], 2),
                        'total_chats' => $stats['total_chats'],
                    ],
                    'request' => $request,
                ]
            );
        }

        return back()->with('success', count($validated['entries']) . ' entri data iklan berhasil disimpan secara batch.');
    }

    public function verify(Request $request, AdDailyMetric $metric): RedirectResponse
    {
        $user = $request->user();
        if (!$user->canManageTeamData((int) $metric->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat memverifikasi spend iklan.');
        }

        [$lockedMetric, $wasVerified] = DB::transaction(function () use ($metric) {
            $lockedMetric = AdDailyMetric::withoutGlobalScopes()->whereKey($metric->id)->lockForUpdate()->firstOrFail();
            $wasVerified = (bool) $lockedMetric->verified_by_accounting_at;
            $lockedMetric->update([
                'verified_by_accounting_at' => $wasVerified ? null : now(),
            ]);

            return [$lockedMetric, $wasVerified];
        });

        app(ActivityLogger::class)->log(
            'ads',
            $wasVerified ? 'ad_spend_unverified' : 'ad_spend_verified',
            ($wasVerified ? 'Membatalkan verifikasi' : 'Memverifikasi') . " spend iklan tanggal {$lockedMetric->metric_date->toDateString()}",
            [
                'team_id' => (int) $lockedMetric->team_id,
                'subject' => $lockedMetric,
                'subject_label' => "{$lockedMetric->metric_date->toDateString()}",
                'before' => ['verified' => $wasVerified],
                'after' => ['verified' => !$wasVerified],
                'request' => $request,
            ]
        );

        return back()->with('success', 'Status verifikasi akuntansi diperbarui.');
    }

    /**
     * Delete ad daily metric strictly allowed for Finance Tim, Ketua Tim (Dealer), Accounting, and Owner.
     */
    public function destroy(Request $request, AdDailyMetric $metric): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $metric->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat menghapus data spend iklan.');
        }

        $metric->loadMissing('advertiser:id,name');
        $metricId = (int) $metric->id;
        $teamId = (int) $metric->team_id;
        $metricDate = $metric->metric_date?->toDateString();
        $advName = $metric->advertiser?->name ?? 'Umum Tim';
        $before = [
            'metric_date' => $metricDate,
            'advertiser' => $advName,
            'spend_before_tax' => (float) $metric->spend_before_tax,
            'tax_percent' => (float) $metric->tax_percent,
            'total_spend_with_tax' => (float) $metric->total_spend_with_tax,
            'total_chats' => (int) $metric->total_chats,
        ];

        $metricDate = DB::transaction(function () use ($metricId, $teamId) {
            Team::whereKey($teamId)->lockForUpdate()->first();
            $lockedMetric = AdDailyMetric::withoutGlobalScopes()->whereKey($metricId)->lockForUpdate()->firstOrFail();
            $date = $lockedMetric->metric_date?->toDateString();
            $lockedMetric->delete();

            if ($date) {
                $this->rebuildSnapshot->execute($teamId, $date);
            }

            return $date;
        });

        app(ActivityLogger::class)->log(
            'ads',
            'ad_spend_deleted',
            "Menghapus data spend iklan {$metricDate} untuk {$advName}",
            [
                'team_id' => $teamId,
                'subject_type' => AdDailyMetric::class,
                'subject_id' => $metricId,
                'subject_label' => "{$metricDate} • {$advName}",
                'before' => $before,
                'request' => $request,
            ]
        );

        return back()->with('success', "Data spend iklan tanggal {$metricDate} berhasil dihapus.");
    }

    /**
     * Validate team & role boundaries for creating/updating AdDailyMetric.
     * - Managers (Owner, Accounting, Ketua Tim, Finance Tim): can input & update any advertiser in team.
     * - Adv & JD: can ONLY input new metrics for their own advertiser_user_id (no overwriting/editing existing rows).
     * - Pure CS / unassigned users: 403 Forbidden.
     */
    protected function authorizeAdMetricEntry(User $user, array $entry): ?AdDailyMetric
    {
        $teamId = (int) $entry['team_id'];
        $advUserId = !empty($entry['advertiser_user_id']) ? (int) $entry['advertiser_user_id'] : null;

        $query = AdDailyMetric::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('metric_date', $entry['metric_date'])
            ->where('ad_platform_id', $entry['ad_platform_id'] ?? null)
            ->where('advertiser_user_id', $advUserId)
            ->where('campaign_name', 'ALL');

        if (DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $existingMetric = $query->first();

        if ($user->canManageTeamData($teamId)) {
            return $existingMetric;
        }

        $profile = $user->teamPermissionProfile($teamId);
        if (!$profile['has_active_team'] || !$profile['can_input_ads']) {
            abort(403, 'Hanya Advertiser, Junior Dealer, Ketua Tim, Finance tim, Akuntansi, atau Owner yang dapat menginput spend iklan.');
        }

        if ($advUserId !== (int) $user->id) {
            abort(403, 'Sesuai batasan peran Anda, Anda hanya dapat menginput spend iklan untuk akun Anda sendiri.');
        }

        if ($existingMetric) {
            abort(403, 'Spend iklan untuk tanggal tersebut sudah terinput. Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat mengubah atau menghapus data.');
        }

        return null;
    }
}
