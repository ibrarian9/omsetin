<?php

namespace App\Http\Controllers;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Models\BonusShipment;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\JdPayoutRequest;
use App\Models\Order;
use App\Models\OrderChecklist;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use App\Services\OrderFinancialCalculator;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        protected OrderFinancialCalculator $calculator,
        protected RebuildDailySnapshotAction $rebuildSnapshot
    ) {}

    public function index(Request $request): Response
    {
        $activeTeamId = session('active_team_id');
        if (!$activeTeamId || $activeTeamId === 'all') {
            $azizTeam = Team::where('code', 'TIM-AZIZ')->first();
            $activeTeamId = $azizTeam ? (string)$azizTeam->id : null;
        }
        $teamId = ($activeTeamId === 'all' || !$activeTeamId) ? null : (int) $activeTeamId;

        $activeTab = in_array($request->query('tab'), ['daily', 'all'], true) ? $request->query('tab') : 'daily';

        $baseQuery = Order::withoutGlobalScopes();

        if ($teamId) {
            $baseQuery->where('team_id', $teamId);
        }

        $applyJdExistsScope = function ($q) {
            $q->whereExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('team_user')
                    ->whereColumn('team_user.team_id', 'orders.team_id')
                    ->whereColumn('team_user.user_id', 'orders.advertiser_user_id')
                    ->where('team_user.is_active', true)
                    ->where('team_user.is_junior_dealer', true)
                    ->where('team_user.team_role', '!=', 'leader');
            });
        };

        if ($request->filled('status')) {
            $baseQuery->where('shipping_status', $request->query('status'));
        }

        if ($request->filled('payout_status')) {
            $pStatus = $request->query('payout_status');
            if ($pStatus === 'sudah_tf') {
                $applyJdExistsScope($baseQuery);
                $baseQuery->where('jd_payout_status', 'sudah_tf');
            } elseif ($pStatus === 'siap_cair') {
                $applyJdExistsScope($baseQuery);
                $baseQuery->where('shipping_status', 'terkirim')->where('jd_payout_status', '!=', 'sudah_tf');
            } elseif ($pStatus === 'belum_sampai') {
                $applyJdExistsScope($baseQuery);
                $baseQuery->where('shipping_status', '!=', 'terkirim')->where('jd_payout_status', '!=', 'sudah_tf');
            } elseif ($pStatus === 'non_jd') {
                $baseQuery->whereNotExists(function ($sub) {
                    $sub->selectRaw('1')
                        ->from('team_user')
                        ->whereColumn('team_user.team_id', 'orders.team_id')
                        ->whereColumn('team_user.user_id', 'orders.advertiser_user_id')
                        ->where('team_user.is_active', true)
                        ->where('team_user.is_junior_dealer', true)
                        ->where('team_user.team_role', '!=', 'leader');
                });
            } elseif ($pStatus === 'cod_matched') {
                $baseQuery->where('reconciliation_status', 'matched');
            }
        }

        if ($request->filled('cs_id')) {
            $baseQuery->where('cs_user_id', $request->query('cs_id'));
        }

        if ($request->filled('advertiser_id')) {
            $baseQuery->where('advertiser_user_id', $request->query('advertiser_id'));
        }

        if ($request->filled('search')) {
            $search = trim($request->query('search'));
            $baseQuery->where(function ($q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('tracking_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone_normalized', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $baseQuery->whereBetween('order_date', [$request->query('start_date'), $request->query('end_date')]);
        }

        $jdPairSet = TeamUser::where('is_active', true)
            ->where('is_junior_dealer', true)
            ->where('team_role', '!=', 'leader')
            ->when($teamId, fn ($q) => $q->where('team_id', $teamId))
            ->get(['team_id', 'user_id'])
            ->mapWithKeys(fn ($tu) => ["{$tu->team_id}_{$tu->user_id}" => true]);

        $isOrderJd = fn ($o) => $o->advertiser_user_id && $jdPairSet->has("{$o->team_id}_{$o->advertiser_user_id}");

        // Calculate KPI summary stats and chart data for the filtered scope
        $statsOrders = (clone $baseQuery)
            ->with(['courier:id,code', 'paymentMethod:id,code'])
            ->get([
                'id', 'team_id', 'advertiser_user_id', 'order_date', 'shipping_status',
                'gross_revenue', 'cogs_total', 'cogs_tier', 'total_box', 'gross_profit',
                'courier_id', 'payment_method_id', 'jd_payout_status', 'reconciliation_status',
            ]);

        // Tab 1: Rekap Harian (Expand More per Tanggal, paginated per 10 tanggal)
        $allDates = $statsOrders
            ->map(fn($o) => Carbon::parse($o->order_date)->toDateString())
            ->unique()
            ->sortDesc()
            ->values();

        $perPage = $this->resolvePerPage($request);
        $perPageDays = $perPage;
        $currentPage = max(1, (int) $request->query('page', 1));
        $pageDates = $allDates->slice(($currentPage - 1) * $perPageDays, $perPageDays)->values();

        $pageOrders = $pageDates->isNotEmpty()
            ? (clone $baseQuery)
                ->with(['customer', 'cs', 'advertiser', 'courier', 'paymentMethod', 'team', 'checklist', 'jdTransferredBy:id,name', 'jdPayoutRequest:id,request_code,status'])
                ->whereIn('order_date', $pageDates->all())
                ->latest('order_date')
                ->latest('id')
                ->get()
            : collect();

        $pageOrders->each(function ($o) use ($isOrderJd) {
            $o->setAttribute('tracking_url', $o->tracking_url);
            $o->setAttribute('advertiser_is_jd', $isOrderJd($o));
        });

        $ordersByDate = $pageOrders->groupBy(fn($o) => Carbon::parse($o->order_date)->toDateString());

        $dailyGroups = $pageDates->map(function ($dateStr) use ($ordersByDate, $isOrderJd) {
            $dayOrders = $ordersByDate->get($dateStr, collect())->values();
            $validDayOrders = $dayOrders->where('shipping_status', '!=', 'return');

            return [
                'date' => $dateStr,
                'total_orders' => $dayOrders->count(),
                'total_box' => round((float) $validDayOrders->sum('total_box'), 2),
                'gross_revenue' => round((float) $validDayOrders->sum('gross_revenue'), 2),
                'cogs_total' => round((float) $validDayOrders->sum('cogs_total'), 2),
                'gross_profit' => round((float) $dayOrders->sum('gross_profit'), 2),
                'delivered_count' => $dayOrders->where('shipping_status', 'terkirim')->count(),
                'in_process_count' => $dayOrders->whereIn('shipping_status', ['dalam_proses', 'proses_cair'])->count(),
                'return_count' => $dayOrders->where('shipping_status', 'return')->count(),
                'jd_disbursed_count' => $dayOrders->filter($isOrderJd)->where('jd_payout_status', 'sudah_tf')->count(),
                'jd_ready_count' => $dayOrders->filter($isOrderJd)->where('shipping_status', 'terkirim')->where('jd_payout_status', '!=', 'sudah_tf')->count(),
                'crm_counts' => [
                    'O' => $dayOrders->filter(fn($o) => (bool) $o->checklist?->crm_order_at)->count(),
                    'R' => $dayOrders->filter(fn($o) => (bool) $o->checklist?->crm_repeat_at)->count(),
                    'F' => $dayOrders->filter(fn($o) => (bool) $o->checklist?->crm_fu_at)->count(),
                    'F_DB' => $dayOrders->filter(fn($o) => (bool) $o->checklist?->crm_fu_db_at)->count(),
                ],
                'orders' => $dayOrders,
            ];
        })->values();

        $daysPaginator = (new LengthAwarePaginator(
            $dailyGroups,
            $allDates->count(),
            $perPageDays,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        ))->appends(array_merge($request->except('page'), ['tab' => 'daily', 'per_page' => $perPage]));

        $daysPagination = [
            'links' => $daysPaginator->linkCollection()->toArray(),
            'from' => $daysPaginator->firstItem(),
            'to' => $daysPaginator->lastItem(),
            'total' => $allDates->count(),
            'per_page' => $perPageDays,
            'total_orders_count' => $statsOrders->count(),
        ];

        // Tab 2: Seluruh Daftar Order (Flat paginated table, default 20 data, pilihan 20/50/100)
        $orders = (clone $baseQuery)
            ->with(['customer', 'cs', 'advertiser', 'courier', 'paymentMethod', 'team', 'checklist', 'jdTransferredBy:id,name', 'jdPayoutRequest:id,request_code,status'])
            ->latest('order_date')
            ->latest('id')
            ->paginate($perPage, ['*'], 'order_page')
            ->appends(array_merge($request->except('order_page'), ['tab' => 'all', 'per_page' => $perPage]));

        $orders->getCollection()->transform(function ($o) use ($isOrderJd) {
            $o->setAttribute('tracking_url', $o->tracking_url);
            $o->setAttribute('advertiser_is_jd', $isOrderJd($o));
            return $o;
        });

        $validStatsOrders = $statsOrders->where('shipping_status', '!=', 'return');
        $totalOrders = $statsOrders->count();
        $totalBox = round((float) $validStatsOrders->sum('total_box'), 2);
        $totalRevenue = round((float) $validStatsOrders->sum('gross_revenue'), 2);
        $totalGrossProfit = round((float) $statsOrders->sum('gross_profit'), 2);
        $avgOrderValue = $totalOrders > 0 ? round($totalRevenue / $totalOrders, 2) : 0;
        $avgBoxPerOrder = $totalOrders > 0 ? round($totalBox / $totalOrders, 1) : 0;
        $profitMargin = $totalRevenue > 0 ? round(($totalGrossProfit / $totalRevenue) * 100, 1) : 0;

        $statusCounts = [
            'terkirim' => $statsOrders->where('shipping_status', 'terkirim')->count(),
            'dalam_proses' => $statsOrders->where('shipping_status', 'dalam_proses')->count(),
            'proses_cair' => $statsOrders->where('shipping_status', 'proses_cair')->count(),
            'return' => $statsOrders->where('shipping_status', 'return')->count(),
            'bermasalah' => $statsOrders->where('shipping_status', 'bermasalah')->count(),
        ];

        $deliveredCount = $statusCounts['terkirim'];
        $inProcessCount = $statusCounts['dalam_proses'];
        $returnCount = $statusCounts['return'];
        $deliverySuccessRate = $totalOrders > 0 ? round(($deliveredCount / $totalOrders) * 100, 1) : 0;
        $returnRate = $totalOrders > 0 ? round(($returnCount / $totalOrders) * 100, 1) : 0;

        $codCount = $statsOrders->filter(fn($o) => strtoupper($o->paymentMethod?->code ?? '') === 'COD')->count();
        $transferCount = $totalOrders - $codCount;
        $codPercent = $totalOrders > 0 ? round(($codCount / $totalOrders) * 100, 1) : 0;

        $jdStatsOrders = $statsOrders->filter($isOrderJd);
        $jdDisbursedOrders = $jdStatsOrders->where('jd_payout_status', 'sudah_tf');
        $jdDisbursedCount = $jdDisbursedOrders->count();
        $jdDisbursedProfit = round((float) $jdDisbursedOrders->sum('gross_profit'), 2);
        $jdReadyCount = $jdStatsOrders->where('shipping_status', 'terkirim')->where('jd_payout_status', '!=', 'sudah_tf')->count();

        // Daily trend (chronological)
        $dailyOrders = $statsOrders->groupBy(fn($o) => Carbon::parse($o->order_date)->format('Y-m-d'))->sortKeys();
        $chartData = [
            'dates' => $dailyOrders->keys()->map(fn($d) => Carbon::parse($d)->format('d M'))->values()->toArray(),
            'dailyRevenue' => $dailyOrders->map(fn($g) => (float)$g->sum('gross_revenue'))->values()->toArray(),
            'dailyOrdersCount' => $dailyOrders->map(fn($g) => $g->count())->values()->toArray(),
            'dailyProfit' => $dailyOrders->map(fn($g) => (float)$g->sum('gross_profit'))->values()->toArray(),
            'statusBreakdown' => [
                'labels' => ['Terkirim', 'Dalam Proses', 'Proses Cair', 'Return', 'Bermasalah'],
                'data' => [
                    $statusCounts['terkirim'],
                    $statusCounts['dalam_proses'],
                    $statusCounts['proses_cair'],
                    $statusCounts['return'],
                    $statusCounts['bermasalah'],
                ],
            ],
            'courierBreakdown' => [
                'labels' => $statsOrders->groupBy(fn($o) => strtoupper($o->courier?->code ?: 'Lainnya'))->keys()->toArray(),
                'data' => $statsOrders->groupBy(fn($o) => strtoupper($o->courier?->code ?: 'Lainnya'))->map->count()->values()->toArray(),
            ],
        ];

        $csQuery = User::where('global_role', 'member');
        $advQuery = User::where('global_role', 'member');
        if ($teamId) {
            $csQuery->whereHas('teams', fn($q) => $q->where('teams.id', $teamId)->where(function ($sub) {
                $sub->where('team_user.is_cs', true)->orWhere('team_user.team_role', 'cs');
            }));
            $advQuery->whereHas('teams', fn($q) => $q->where('teams.id', $teamId)->where(function ($sub) {
                $sub->where('team_user.is_advertiser', true)->orWhereIn('team_user.team_role', ['advertiser', 'leader']);
            }));
        }
        $csList = $csQuery->get(['id', 'name', 'cs_code']);
        $advertiserList = $advQuery->get(['id', 'name', 'cs_code']);
        $couriers = Courier::where('is_active', true)->get(['id', 'code', 'name']);
        $paymentMethods = PaymentMethod::all(['id', 'code', 'name', 'fee_percent', 'tax_on_fee_percent']);

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
            'dailyGroups' => $dailyGroups,
            'daysPagination' => $daysPagination,
            'activeTab' => $activeTab,
            'stats' => [
                'totalOrders' => $totalOrders,
                'totalBox' => $totalBox,
                'totalRevenue' => $totalRevenue,
                'totalGrossProfit' => $totalGrossProfit,
                'avgOrderValue' => $avgOrderValue,
                'avgBoxPerOrder' => $avgBoxPerOrder,
                'profitMargin' => $profitMargin,
                'statusCounts' => $statusCounts,
                'deliveredCount' => $deliveredCount,
                'inProcessCount' => $inProcessCount,
                'returnCount' => $returnCount,
                'deliverySuccessRate' => $deliverySuccessRate,
                'returnRate' => $returnRate,
                'codCount' => $codCount,
                'transferCount' => $transferCount,
                'codPercent' => $codPercent,
                'jdDisbursedCount' => $jdDisbursedCount,
                'jdDisbursedProfit' => $jdDisbursedProfit,
                'jdReadyCount' => $jdReadyCount,
            ],
            'chartData' => $chartData,
            'filters' => array_merge(
                $request->only(['tab', 'status', 'payout_status', 'cs_id', 'advertiser_id', 'search', 'start_date', 'end_date']),
                ['per_page' => $perPage]
            ),
            'csList' => $csList,
            'advertiserList' => $advertiserList,
            'couriers' => $couriers,
            'paymentMethods' => $paymentMethods,
        ]);
    }

    public function create(): Response
    {
        $bundles = ProductBundle::where('is_active', true)->with('bonusProduct')->orderBy('id')->get();
        $couriers = Courier::where('is_active', true)->get();
        $paymentMethods = PaymentMethod::all();
        $teams = Team::where('is_active', true)->with('activeMembers')->get();

        $activeTeamId = session('active_team_id');
        if (!$activeTeamId || $activeTeamId === 'all') {
            $azizTeam = Team::where('code', 'TIM-AZIZ')->first();
            $activeTeamId = $azizTeam ? (string)$azizTeam->id : null;
        }

        return Inertia::render('Orders/Create', [
            'bundles' => $bundles,
            'couriers' => $couriers,
            'paymentMethods' => $paymentMethods,
            'teams' => $teams,
            'activeTeamId' => $activeTeamId,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'team_id' => 'required|exists:teams,id',
            'order_date' => 'required|date',
            'customer_name' => 'required|string|max:150',
            'customer_phone' => 'required|string|max:25',
            'customer_age' => 'nullable|integer|min:1|max:120',
            'customer_address' => 'nullable|string',
            'customer_subdistrict' => 'nullable|string|max:100',
            'customer_city' => 'nullable|string|max:100',
            'customer_province' => 'nullable|string|max:100',
            'customer_postal_code' => 'nullable|string|max:10',
            'shipping_notes' => 'nullable|string|max:255',
            'cs_user_id' => 'required|exists:users,id',
            'advertiser_user_id' => 'nullable|exists:users,id',
            'closing_type' => 'required|in:O,F,R,F_DB,R_DB',
            'lead_source_code' => 'nullable|string|max:100',
            'product_bundle_id' => 'required|exists:product_bundles,id',
            'courier_id' => 'required|exists:couriers,id',
            'tracking_number' => 'nullable|string|max:100',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'shipping_cost' => 'required|numeric|min:0',
            'promo_other_cost' => 'nullable|numeric|min:0',
            'shipping_status' => 'required|in:dalam_proses,terkirim,return,bermasalah,proses_cair',
        ]);

        $team = Team::findOrFail($validated['team_id']);
        $bundle = ProductBundle::findOrFail($validated['product_bundle_id']);
        $courier = Courier::findOrFail($validated['courier_id']);
        $paymentMethod = PaymentMethod::findOrFail($validated['payment_method_id']);

        // Customer Find or Create + Enrich demographics
        $customer = $this->upsertCustomerFromPayload($validated, $team->id);

        // Order Number generator
        $orderDate = Carbon::parse($validated['order_date']);
        $datePrefix = $orderDate->format('Ym');
        $randomSeq = str_pad(Order::withoutGlobalScopes()->whereYear('order_date', $orderDate->year)->whereMonth('order_date', $orderDate->month)->count() + 1, 4, '0', STR_PAD_LEFT);
        $orderNumber = strtoupper($team->code) . "-{$datePrefix}-{$randomSeq}";

        // Financial calculations (Entry Dealer untuk Ketua Tim & Advertiser Modal Tim; Junior Dealer khusus JD Modal Sendiri)
        $team->loadMissing('activeMembers');
        $cogsResolved = $this->calculator->resolveBundleCogs(
            $bundle,
            $team,
            isset($validated['advertiser_user_id']) ? (int) $validated['advertiser_user_id'] : null
        );
        $grossRevenue = (float) $bundle->selling_price;
        $cogsTotal = (float) $cogsResolved['cogs'];
        $shippingCost = (float) $validated['shipping_cost'];
        $promoOtherCost = (float) ($validated['promo_other_cost'] ?? $bundle->default_promo_cost);
        $totalBox = (float) $bundle->total_box;

        $paymentFee = $this->calculator->calculatePaymentFee($paymentMethod, $grossRevenue);
        $grossProfit = $this->calculator->calculateGrossProfit(
            $validated['shipping_status'],
            $grossRevenue,
            $cogsTotal,
            $shippingCost,
            $paymentFee,
            $promoOtherCost,
            $courier
        );
        $pendingPayout = $this->calculator->calculatePendingPayout(
            $paymentMethod,
            $validated['shipping_status'],
            $grossRevenue,
            $shippingCost,
            $paymentFee
        );

        $isJdEligible = $validated['shipping_status'] === 'terkirim'
            && $this->isMemberJuniorDealer($team, isset($validated['advertiser_user_id']) ? (int) $validated['advertiser_user_id'] : null);

        $order = Order::withoutGlobalScopes()->create([
            'team_id' => $team->id,
            'order_number' => $orderNumber,
            'order_date' => $validated['order_date'],
            'customer_id' => $customer->id,
            'cs_user_id' => $validated['cs_user_id'],
            'advertiser_user_id' => $validated['advertiser_user_id'] ?? null,
            'created_by_user_id' => auth()->id() ?? $validated['cs_user_id'],
            'closing_type' => $validated['closing_type'],
            'lead_source_code' => $validated['lead_source_code'] ?? null,
            'courier_id' => $courier->id,
            'tracking_number' => $validated['tracking_number'] ?? null,
            'shipping_status' => $validated['shipping_status'],
            'shipping_notes' => $validated['shipping_notes'] ?? null,
            'delivered_date' => $validated['shipping_status'] === 'terkirim' ? $validated['order_date'] : null,
            'payment_method_id' => $paymentMethod->id,
            'gross_revenue' => $grossRevenue,
            'cogs_total' => $cogsTotal,
            'cogs_tier' => $cogsResolved['tier'],
            'shipping_cost' => $shippingCost,
            'payment_fee_amount' => $paymentFee,
            'promo_other_cost' => $promoOtherCost,
            'total_box' => $totalBox,
            'gross_profit' => $grossProfit,
            'pending_payout_amount' => $pendingPayout,
            'reconciliation_status' => 'unreconciled',
            'jd_payout_status' => $isJdEligible ? 'siap_cair' : 'belum_sampai',
            'jd_eligible_at' => $isJdEligible ? now() : null,
        ]);

        // Order Item
        $defaultProductId = $bundle->eligible_bonus_product_id ?? Product::value('id') ?? Product::create([
            'sku' => 'BASE-BOX',
            'name' => 'Base Box',
            'type' => 'main',
            'box_equivalent' => 1,
            'base_selling_price' => 200000,
            'base_cogs_price' => 100000,
            'current_stock' => 1000,
        ])->id;

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $defaultProductId,
            'product_bundle_id' => $bundle->id,
            'item_label' => $bundle->name,
            'qty' => 1,
            'box_qty' => $totalBox,
            'unit_selling_price' => $grossRevenue,
            'unit_cogs_price' => $cogsTotal,
            'subtotal_revenue' => $grossRevenue,
            'subtotal_cogs' => $cogsTotal,
        ]);

        // Order Checklist
        OrderChecklist::create(array_merge(
            ['order_id' => $order->id],
            $this->buildChecklistAttributes($validated['closing_type'], $order->tracking_number)
        ));

        // Eligible Bonus Shipment
        if ($bundle->eligible_bonus_product_id) {
            BonusShipment::create([
                'team_id' => $team->id,
                'order_id' => $order->id,
                'customer_id' => $customer->id,
                'product_id' => $bundle->eligible_bonus_product_id,
                'quantity' => 1,
                'status' => 'pending',
                'shipping_address' => $customer->address_detail,
                'unit_cost' => 30000.00,
            ]);
        }

        // Rebuild Snapshot
        $this->rebuildSnapshot->execute($team->id, $order->order_date->toDateString());

        return redirect()->route('orders.index')->with('success', "Order #{$orderNumber} berhasil disimpan.");
    }

    public function batchCreate(): Response
    {
        $bundles = ProductBundle::where('is_active', true)->orderBy('id')->get();
        $couriers = Courier::where('is_active', true)->get();
        $paymentMethods = PaymentMethod::all();
        $teams = Team::where('is_active', true)->with('activeMembers')->get();

        $activeTeamId = session('active_team_id');
        if (!$activeTeamId || $activeTeamId === 'all') {
            $azizTeam = Team::where('code', 'TIM-AZIZ')->first();
            $activeTeamId = $azizTeam ? (string)$azizTeam->id : null;
        }

        $csQuery = User::where('global_role', 'member');
        if ($activeTeamId && $activeTeamId !== 'all') {
            $csQuery->whereHas('teams', fn($q) => $q->where('teams.id', (int) $activeTeamId)->where(function ($sub) {
                $sub->where('team_user.is_cs', true)->orWhere('team_user.team_role', 'cs');
            }));
        }
        $csUsers = $csQuery->get(['id', 'name', 'cs_code']);

        return Inertia::render('Orders/BatchCreate', [
            'bundles' => $bundles,
            'couriers' => $couriers,
            'paymentMethods' => $paymentMethods,
            'teams' => $teams,
            'csUsers' => $csUsers,
            'activeTeamId' => $activeTeamId,
        ]);
    }

    public function batchStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'orders' => 'required|array|min:1',
            'orders.*.team_id' => 'required|exists:teams,id',
            'orders.*.order_date' => 'required|date',
            'orders.*.customer_name' => 'required|string|max:150',
            'orders.*.customer_phone' => 'required|string|max:25',
            'orders.*.customer_age' => 'nullable|integer|min:1|max:120',
            'orders.*.customer_address' => 'nullable|string',
            'orders.*.customer_subdistrict' => 'nullable|string|max:100',
            'orders.*.customer_city' => 'nullable|string|max:100',
            'orders.*.customer_province' => 'nullable|string|max:100',
            'orders.*.customer_postal_code' => 'nullable|string|max:10',
            'orders.*.shipping_notes' => 'nullable|string|max:255',
            'orders.*.cs_user_id' => 'required|exists:users,id',
            'orders.*.advertiser_user_id' => 'nullable|exists:users,id',
            'orders.*.closing_type' => 'required|in:O,F,R,F_DB,R_DB',
            'orders.*.lead_source_code' => 'nullable|string|max:100',
            'orders.*.product_bundle_id' => 'required|exists:product_bundles,id',
            'orders.*.courier_id' => 'required|exists:couriers,id',
            'orders.*.tracking_number' => 'nullable|string|max:100',
            'orders.*.payment_method_id' => 'required|exists:payment_methods,id',
            'orders.*.shipping_cost' => 'required|numeric|min:0',
            'orders.*.promo_other_cost' => 'nullable|numeric|min:0',
            'orders.*.shipping_status' => 'required|in:dalam_proses,terkirim,return,bermasalah,proses_cair',
        ]);

        $bundles = ProductBundle::all()->keyBy('id');
        $couriers = Courier::all()->keyBy('id');
        $paymentMethods = PaymentMethod::all()->keyBy('id');
        $teams = Team::with('activeMembers')->get()->keyBy('id');

        $affectedDatesByTeam = [];
        $createdCount = 0;

        DB::transaction(function () use ($validated, $bundles, $couriers, $paymentMethods, $teams, &$affectedDatesByTeam, &$createdCount) {
            foreach ($validated['orders'] as $row) {
                $team = $teams->get($row['team_id']);
                $bundle = $bundles->get($row['product_bundle_id']);
                $courier = $couriers->get($row['courier_id']);
                $paymentMethod = $paymentMethods->get($row['payment_method_id']);

                if (!$team || !$bundle || !$courier || !$paymentMethod) {
                    continue;
                }

                $customer = $this->upsertCustomerFromPayload($row, $team->id, 'META-ADS');

                $orderDate = Carbon::parse($row['order_date']);
                $datePrefix = $orderDate->format('Ym');
                $randomSeq = str_pad(Order::withoutGlobalScopes()->whereYear('order_date', $orderDate->year)->whereMonth('order_date', $orderDate->month)->count() + 1, 4, '0', STR_PAD_LEFT);
                $orderNumber = strtoupper($team->code) . "-{$datePrefix}-{$randomSeq}";

                $cogsResolved = $this->calculator->resolveBundleCogs(
                    $bundle,
                    $team,
                    isset($row['advertiser_user_id']) ? (int) $row['advertiser_user_id'] : null
                );
                $grossRevenue = (float) $bundle->selling_price;
                $cogsTotal = (float) $cogsResolved['cogs'];
                $shippingCost = (float) $row['shipping_cost'];
                $promoOtherCost = (float) ($row['promo_other_cost'] ?? $bundle->default_promo_cost);
                $totalBox = (float) $bundle->total_box;

                $paymentFee = $this->calculator->calculatePaymentFee($paymentMethod, $grossRevenue);
                $grossProfit = $this->calculator->calculateGrossProfit(
                    $row['shipping_status'],
                    $grossRevenue,
                    $cogsTotal,
                    $shippingCost,
                    $paymentFee,
                    $promoOtherCost,
                    $courier
                );
                $pendingPayout = $this->calculator->calculatePendingPayout(
                    $paymentMethod,
                    $row['shipping_status'],
                    $grossRevenue,
                    $shippingCost,
                    $paymentFee
                );

                $isJdEligible = $row['shipping_status'] === 'terkirim'
                    && $this->isMemberJuniorDealer($team, isset($row['advertiser_user_id']) ? (int) $row['advertiser_user_id'] : null);

                $order = Order::withoutGlobalScopes()->create([
                    'team_id' => $team->id,
                    'order_number' => $orderNumber,
                    'order_date' => $row['order_date'],
                    'customer_id' => $customer->id,
                    'cs_user_id' => $row['cs_user_id'],
                    'advertiser_user_id' => $row['advertiser_user_id'] ?? null,
                    'created_by_user_id' => auth()->id() ?? $row['cs_user_id'],
                    'closing_type' => $row['closing_type'],
                    'lead_source_code' => $row['lead_source_code'] ?? 'META-ADS',
                    'courier_id' => $courier->id,
                    'tracking_number' => $row['tracking_number'] ?? null,
                    'shipping_status' => $row['shipping_status'],
                    'shipping_notes' => $row['shipping_notes'] ?? null,
                    'delivered_date' => $row['shipping_status'] === 'terkirim' ? $row['order_date'] : null,
                    'payment_method_id' => $paymentMethod->id,
                    'gross_revenue' => $grossRevenue,
                    'cogs_total' => $cogsTotal,
                    'cogs_tier' => $cogsResolved['tier'],
                    'shipping_cost' => $shippingCost,
                    'payment_fee_amount' => $paymentFee,
                    'promo_other_cost' => $promoOtherCost,
                    'total_box' => $totalBox,
                    'gross_profit' => $grossProfit,
                    'pending_payout_amount' => $pendingPayout,
                    'reconciliation_status' => 'unreconciled',
                    'jd_payout_status' => $isJdEligible ? 'siap_cair' : 'belum_sampai',
                    'jd_eligible_at' => $isJdEligible ? now() : null,
                ]);

                $defaultProductId = $bundle->eligible_bonus_product_id ?? Product::value('id') ?? Product::create([
                    'sku' => 'BASE-BOX',
                    'name' => 'Base Box',
                    'type' => 'main',
                    'box_equivalent' => 1,
                    'base_selling_price' => 200000,
                    'base_cogs_price' => 100000,
                    'current_stock' => 1000,
                ])->id;

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $defaultProductId,
                    'product_bundle_id' => $bundle->id,
                    'item_label' => $bundle->name,
                    'qty' => 1,
                    'box_qty' => $totalBox,
                    'unit_selling_price' => $grossRevenue,
                    'unit_cogs_price' => $cogsTotal,
                    'subtotal_revenue' => $grossRevenue,
                    'subtotal_cogs' => $cogsTotal,
                ]);

                OrderChecklist::create(array_merge(
                    ['order_id' => $order->id],
                    $this->buildChecklistAttributes($row['closing_type'], $order->tracking_number)
                ));

                $affectedDatesByTeam[$team->id][$orderDate->toDateString()] = true;
                $createdCount++;
            }
        });

        foreach ($affectedDatesByTeam as $teamId => $dates) {
            foreach (array_keys($dates) as $date) {
                $this->rebuildSnapshot->execute((int)$teamId, $date);
            }
        }

        return redirect()->route('orders.index')->with('success', "{$createdCount} order baru berhasil disimpan secara batch.");
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'shipping_status' => 'required|in:dalam_proses,terkirim,return,bermasalah,proses_cair',
            'shipping_notes' => 'nullable|string|max:255',
        ]);

        $order->load(['courier', 'paymentMethod']);

        $grossProfit = $this->calculator->calculateGrossProfit(
            $validated['shipping_status'],
            (float) $order->gross_revenue,
            (float) $order->cogs_total,
            (float) $order->shipping_cost,
            (float) $order->payment_fee_amount,
            (float) $order->promo_other_cost,
            $order->courier
        );

        $pendingPayout = $this->calculator->calculatePendingPayout(
            $order->paymentMethod,
            $validated['shipping_status'],
            (float) $order->gross_revenue,
            (float) $order->shipping_cost,
            (float) $order->payment_fee_amount,
            $order->reconciliation_status
        );

        $updatePayload = [
            'shipping_status' => $validated['shipping_status'],
            'shipping_notes' => $validated['shipping_notes'] ?? $order->shipping_notes,
            'gross_profit' => $grossProfit,
            'pending_payout_amount' => $pendingPayout,
            'delivered_date' => $validated['shipping_status'] === 'terkirim' ? ($order->delivered_date ?? now()) : null,
        ];

        if ($validated['shipping_status'] !== 'terkirim' && $order->jd_payout_status !== 'sudah_tf') {
            $updatePayload['jd_payout_status'] = 'belum_sampai';
            $updatePayload['jd_eligible_at'] = null;
            $updatePayload['jd_eligible_by_user_id'] = null;
        } elseif ($validated['shipping_status'] === 'terkirim'
            && $order->jd_payout_status === 'belum_sampai'
            && $order->advertiser_user_id
        ) {
            $order->loadMissing('team');

            // Hanya Junior Dealer (JD / is_junior_dealer = true) yang otomatis menjadi Bisa Dicairkan;
            // Advertiser biasa (modal tim) dan Ketua Tim tetap tidak bisa cair.
            if ($this->isMemberJuniorDealer($order->team, (int) $order->advertiser_user_id)) {
                $updatePayload['jd_payout_status'] = 'siap_cair';
                $updatePayload['jd_eligible_at'] = $order->jd_eligible_at ?? now();
            }
        }

        $order->update($updatePayload);

        $this->syncOpenJdPayoutRequest($order);
        $this->rebuildSnapshot->execute($order->team_id, $order->order_date->toDateString());

        return back()->with('success', 'Status pengiriman berhasil diperbarui.');
    }

    public function updatePaymentMethod(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'payment_method_id' => 'required|exists:payment_methods,id',
        ]);

        $paymentMethod = PaymentMethod::findOrFail($validated['payment_method_id']);
        $order->loadMissing('courier');

        $grossRevenue = (float) $order->gross_revenue;
        $paymentFee = $this->calculator->calculatePaymentFee($paymentMethod, $grossRevenue);
        $grossProfit = $this->calculator->calculateGrossProfit(
            $order->shipping_status,
            $grossRevenue,
            (float) $order->cogs_total,
            (float) $order->shipping_cost,
            $paymentFee,
            (float) $order->promo_other_cost,
            $order->courier
        );
        $pendingPayout = $this->calculator->calculatePendingPayout(
            $paymentMethod,
            $order->shipping_status,
            $grossRevenue,
            (float) $order->shipping_cost,
            $paymentFee,
            $order->reconciliation_status
        );

        $order->update([
            'payment_method_id' => $paymentMethod->id,
            'payment_fee_amount' => $paymentFee,
            'gross_profit' => $grossProfit,
            'pending_payout_amount' => $pendingPayout,
        ]);

        $this->syncOpenJdPayoutRequest($order);
        $this->rebuildSnapshot->execute($order->team_id, $order->order_date->toDateString());

        return back()->with('success', 'Metode pembayaran & tagihan COD otomatis berhasil diperbarui.');
    }

    public function updateChecklist(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'field' => 'required|in:crm_order,crm_repeat,crm_fu,crm_fu_db,resi_sent,delivered_to_cust,delivered_in_app,fu_week_1,fu_week_2,fu_week_3,fu_week_4',
            'value' => 'required|boolean',
            'fu_notes' => 'nullable|string',
        ]);

        $checklist = $order->checklist ?? OrderChecklist::create(['order_id' => $order->id]);

        $column = match ($validated['field']) {
            'crm_order' => 'crm_order_at',
            'crm_repeat' => 'crm_repeat_at',
            'crm_fu' => 'crm_fu_at',
            'crm_fu_db' => 'crm_fu_db_at',
            'resi_sent' => 'resi_sent_at',
            'delivered_to_cust' => 'delivered_to_cust_at',
            'delivered_in_app' => 'delivered_in_app_at',
            'fu_week_1' => 'fu_week_1_at',
            'fu_week_2' => 'fu_week_2_at',
            'fu_week_3' => 'fu_week_3_at',
            'fu_week_4' => 'fu_week_4_at',
        };

        $checklist->update([
            $column => $validated['value'] ? now() : null,
            'fu_notes' => $validated['fu_notes'] ?? $checklist->fu_notes,
            'updated_by_user_id' => auth()->id(),
        ]);

        return back()->with('success', 'Checklist CRM diperbarui.');
    }

    /**
     * Keep any open (not yet transferred) JD payout request synced when order status or payment method changes.
     */
    protected function syncOpenJdPayoutRequest(Order $order): void
    {
        if (!$order->jd_payout_request_id) {
            return;
        }

        $payoutReq = JdPayoutRequest::withoutGlobalScopes()->find($order->jd_payout_request_id);
        if (!$payoutReq || $payoutReq->status === 'transferred') {
            return;
        }

        if ($order->shipping_status !== 'terkirim' && $order->jd_payout_status !== 'sudah_tf') {
            $order->update(['jd_payout_request_id' => null]);
        }

        $reqOrders = Order::withoutGlobalScopes()
            ->where('jd_payout_request_id', $payoutReq->id)
            ->get();

        $grossProfitAmount = round((float) $reqOrders->sum('gross_profit'), 2);
        $payoutReq->update([
            'orders_count' => $reqOrders->count(),
            'gross_profit_amount' => $grossProfitAmount,
            'requested_amount' => max(0.0, $grossProfitAmount),
            'status' => $reqOrders->isEmpty() ? 'rejected' : $payoutReq->status,
        ]);
    }

    /**
     * Find or create customer and enrich demographic fields (age, subdistrict, city, province, postal code).
     */
    protected function upsertCustomerFromPayload(array $payload, int $teamId, string $defaultLeadSource = 'IKLAN'): Customer
    {
        $cleanPhone = Customer::normalizePhone($payload['customer_phone'] ?? '');

        $customer = Customer::firstOrCreate(
            ['phone_normalized' => $cleanPhone],
            [
                'name' => $payload['customer_name'],
                'age' => $payload['customer_age'] ?? null,
                'address_detail' => $payload['customer_address'] ?? null,
                'subdistrict' => $payload['customer_subdistrict'] ?? null,
                'city' => $payload['customer_city'] ?? null,
                'province' => $payload['customer_province'] ?? null,
                'postal_code' => isset($payload['customer_postal_code']) ? mb_substr((string) $payload['customer_postal_code'], 0, 10) : null,
                'first_lead_source' => $payload['lead_source_code'] ?? $defaultLeadSource,
                'owned_by_team_id' => $teamId,
            ]
        );

        $updates = array_filter([
            'age' => $payload['customer_age'] ?? null,
            'address_detail' => $payload['customer_address'] ?? null,
            'subdistrict' => $payload['customer_subdistrict'] ?? null,
            'city' => $payload['customer_city'] ?? null,
            'province' => $payload['customer_province'] ?? null,
            'postal_code' => isset($payload['customer_postal_code']) ? mb_substr((string) $payload['customer_postal_code'], 0, 10) : null,
        ], fn ($v) => $v !== null && $v !== '');

        if (!empty($updates) && !$customer->wasRecentlyCreated) {
            $customer->update($updates);
        }

        $customer->increment('total_orders_count');

        return $customer;
    }

    protected function isMemberJuniorDealer(?Team $team, ?int $advertiserUserId): bool
    {
        if (!$advertiserUserId || !$team) {
            return false;
        }
        if ((int) $team->leader_user_id === (int) $advertiserUserId) {
            return false;
        }

        $member = $team->relationLoaded('activeMembers')
            ? $team->activeMembers->firstWhere('id', (int) $advertiserUserId)
            : null;

        if ($member) {
            return $member->pivot?->team_role !== 'leader'
                && (bool) ($member->pivot?->is_junior_dealer ?? false);
        }

        return TeamUser::where('team_id', $team->id)
            ->where('user_id', (int) $advertiserUserId)
            ->where('is_active', true)
            ->where('team_role', '!=', 'leader')
            ->where('is_junior_dealer', true)
            ->exists();
    }

    /**
     * Build default CRM checklist timestamps from closing type and tracking number.
     */
    protected function buildChecklistAttributes(string $closingType, ?string $trackingNumber): array
    {
        $now = now();

        return [
            'resi_sent_at' => $trackingNumber ? $now : null,
            'crm_order_at' => $closingType === 'O' ? $now : null,
            'crm_repeat_at' => in_array($closingType, ['R', 'R_DB'], true) ? $now : null,
            'crm_fu_at' => $closingType === 'F' ? $now : null,
            'crm_fu_db_at' => in_array($closingType, ['F_DB', 'R_DB'], true) ? $now : null,
            'updated_by_user_id' => auth()->id(),
        ];
    }
}

