<?php

namespace App\Http\Controllers;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Concerns\TeamScope;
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
use App\Services\ActivityLogger;
use App\Services\OrderFinancialCalculator;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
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
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request);

        $activeTab = in_array($request->query('tab'), ['daily', 'all'], true) ? $request->query('tab') : 'all';

        $baseQuery = Order::withoutGlobalScope(TeamScope::class);

        if ($teamId === -1) {
            $baseQuery->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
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

        $permissions = $user->teamPermissionProfile($teamId);

        // Auto-filter Daftar Order ke akun login sendiri khusus untuk JD & Advertiser (non-Manager)
        $shouldDefaultToSelf = false;
        if (!$permissions['is_manager'] && !$user->canAccessAllTeams()) {
            $shouldDefaultToSelf = (bool) ($permissions['is_advertiser'] || $permissions['is_junior_dealer']);
        }

        if ($request->query->has('advertiser_id')) {
            $rawAdv = trim((string) $request->query('advertiser_id', 'all'));
            $advertiserFilter = ($rawAdv === '' || $rawAdv === 'all') ? 'all' : (string) ((int) $rawAdv);
        } else {
            $advertiserFilter = $shouldDefaultToSelf ? (string) $user->id : 'all';
        }

        if ($advertiserFilter !== 'all') {
            $baseQuery->where('advertiser_user_id', (int) $advertiserFilter);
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
            ->when($teamId === -1, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($teamId !== null && $teamId > 0, fn ($q) => $q->where('team_id', $teamId))
            ->get(['team_id', 'user_id'])
            ->mapWithKeys(fn ($tu) => ["{$tu->team_id}_{$tu->user_id}" => true]);

        $isOrderJd = fn ($o) => $o->advertiser_user_id && $jdPairSet->has("{$o->team_id}_{$o->advertiser_user_id}");

        // Fast SQL rollups (avoids loading thousands of full Order models into memory)
        $dailyTrendRows = (clone $baseQuery)
            ->selectRaw('DATE(order_date) as d, COUNT(*) as orders_count, COALESCE(SUM(gross_revenue), 0) as daily_revenue, COALESCE(SUM(gross_profit), 0) as daily_profit')
            ->groupByRaw('DATE(order_date)')
            ->orderByRaw('DATE(order_date) DESC')
            ->get();

        $allDates = $dailyTrendRows->pluck('d')->values();

        $perPage = $this->resolvePerPage($request);
        $perPageDays = $perPage;
        $currentPage = max(1, (int) $request->query('page', 1));
        $pageDates = $allDates->slice(($currentPage - 1) * $perPageDays, $perPageDays)->values();

        $pageOrders = $pageDates->isNotEmpty()
            ? (clone $baseQuery)
                ->with(['customer', 'cs:id,name,cs_code', 'advertiser:id,name,cs_code', 'courier:id,code,name,tracking_url_template', 'paymentMethod:id,code,name', 'team:id,code,name', 'checklist', 'items:id,order_id,product_bundle_id,item_label', 'jdTransferredBy:id,name', 'jdPayoutRequest:id,request_code,status'])
                ->whereIn('order_date', $pageDates->all())
                ->latest('order_date')
                ->latest('id')
                ->get()
            : collect();

        $pageOrders->each(function ($o) use ($isOrderJd) {
            $o->setAttribute('tracking_url', $o->tracking_url);
            $o->setAttribute('advertiser_is_jd', $isOrderJd($o));
            $o->setAttribute('product_bundle_id', $o->items->first()?->product_bundle_id);
        });

        $ordersByDate = $pageOrders->groupBy(fn ($o) => Carbon::parse($o->order_date)->toDateString());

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
                    'O' => $dayOrders->filter(fn ($o) => (bool) $o->checklist?->crm_order_at)->count(),
                    'R' => $dayOrders->filter(fn ($o) => (bool) $o->checklist?->crm_repeat_at)->count(),
                    'F' => $dayOrders->filter(fn ($o) => (bool) $o->checklist?->crm_fu_at)->count(),
                    'F_DB' => $dayOrders->filter(fn ($o) => (bool) $o->checklist?->crm_fu_db_at)->count(),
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

        $allowedSorts = ['order_date', 'customer_name', 'gross_revenue', 'gross_profit', 'shipping_status'];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true)
            ? (string) $request->query('sort_by')
            : 'order_date';
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $ordersQuery = (clone $baseQuery)
            ->with(['customer', 'cs:id,name,cs_code', 'advertiser:id,name,cs_code', 'courier:id,code,name,tracking_url_template', 'paymentMethod:id,code,name', 'team:id,code,name', 'checklist', 'items:id,order_id,product_bundle_id,item_label', 'jdTransferredBy:id,name', 'jdPayoutRequest:id,request_code,status']);

        match ($sortBy) {
            'customer_name' => $ordersQuery->orderBy(
                Customer::withoutGlobalScopes()
                    ->select('name')
                    ->whereColumn('customers.id', 'orders.customer_id')
                    ->limit(1),
                $sortDir
            ),
            default => $ordersQuery->orderBy($sortBy, $sortDir),
        };

        $orders = $ordersQuery
            ->orderBy('id', $sortBy === 'order_date' ? $sortDir : 'desc')
            ->paginate($perPage, ['*'], 'order_page')
            ->appends(array_merge($request->except('order_page'), ['tab' => 'all', 'per_page' => $perPage]));

        $orders->getCollection()->transform(function ($o) use ($isOrderJd) {
            $o->setAttribute('tracking_url', $o->tracking_url);
            $o->setAttribute('advertiser_is_jd', $isOrderJd($o));
            $o->setAttribute('product_bundle_id', $o->items->first()?->product_bundle_id);
            return $o;
        });

        $statsRow = (clone $baseQuery)
            ->leftJoin('payment_methods as pm_stat', 'orders.payment_method_id', '=', 'pm_stat.id')
            ->selectRaw("
                COUNT(*) as total_orders,
                SUM(CASE WHEN orders.shipping_status = 'terkirim' THEN 1 ELSE 0 END) as delivered_count,
                SUM(CASE WHEN orders.shipping_status = 'dalam_proses' THEN 1 ELSE 0 END) as in_process_count,
                SUM(CASE WHEN orders.shipping_status = 'proses_cair' THEN 1 ELSE 0 END) as proses_cair_count,
                SUM(CASE WHEN orders.shipping_status = 'return' THEN 1 ELSE 0 END) as return_count,
                SUM(CASE WHEN orders.shipping_status = 'bermasalah' THEN 1 ELSE 0 END) as bermasalah_count,
                COALESCE(SUM(CASE WHEN orders.shipping_status != 'return' THEN orders.total_box ELSE 0 END), 0) as total_box,
                COALESCE(SUM(CASE WHEN orders.shipping_status != 'return' THEN orders.gross_revenue ELSE 0 END), 0) as total_revenue,
                COALESCE(SUM(orders.gross_profit), 0) as total_gross_profit,
                SUM(CASE WHEN UPPER(COALESCE(pm_stat.code, '')) = 'COD' THEN 1 ELSE 0 END) as cod_count
            ")
            ->first();

        $totalOrders = (int) ($statsRow?->total_orders ?? 0);
        $totalBox = round((float) ($statsRow?->total_box ?? 0), 2);
        $totalRevenue = round((float) ($statsRow?->total_revenue ?? 0), 2);
        $totalGrossProfit = round((float) ($statsRow?->total_gross_profit ?? 0), 2);
        $avgOrderValue = $totalOrders > 0 ? round($totalRevenue / $totalOrders, 2) : 0;
        $avgBoxPerOrder = $totalOrders > 0 ? round($totalBox / $totalOrders, 1) : 0;
        $profitMargin = $totalRevenue > 0 ? round(($totalGrossProfit / $totalRevenue) * 100, 1) : 0;

        $statusCounts = [
            'terkirim' => (int) ($statsRow?->delivered_count ?? 0),
            'dalam_proses' => (int) ($statsRow?->in_process_count ?? 0),
            'proses_cair' => (int) ($statsRow?->proses_cair_count ?? 0),
            'return' => (int) ($statsRow?->return_count ?? 0),
            'bermasalah' => (int) ($statsRow?->bermasalah_count ?? 0),
        ];

        $daysPagination = [
            'links' => $daysPaginator->linkCollection()->toArray(),
            'from' => $daysPaginator->firstItem(),
            'to' => $daysPaginator->lastItem(),
            'total' => $allDates->count(),
            'per_page' => $perPageDays,
            'total_orders_count' => $totalOrders,
        ];

        $deliveredCount = $statusCounts['terkirim'];
        $inProcessCount = $statusCounts['dalam_proses'];
        $returnCount = $statusCounts['return'];
        $deliverySuccessRate = $totalOrders > 0 ? round(($deliveredCount / $totalOrders) * 100, 1) : 0;
        $returnRate = $totalOrders > 0 ? round(($returnCount / $totalOrders) * 100, 1) : 0;

        $codCount = (int) ($statsRow?->cod_count ?? 0);
        $transferCount = $totalOrders - $codCount;
        $codPercent = $totalOrders > 0 ? round(($codCount / $totalOrders) * 100, 1) : 0;

        $jdStatsQuery = (clone $baseQuery);
        $applyJdExistsScope($jdStatsQuery);
        $jdStatsAgg = $jdStatsQuery->selectRaw("
            SUM(CASE WHEN orders.jd_payout_status = 'sudah_tf' THEN 1 ELSE 0 END) as disbursed_count,
            COALESCE(SUM(CASE WHEN orders.jd_payout_status = 'sudah_tf' THEN orders.gross_profit ELSE 0 END), 0) as disbursed_profit,
            SUM(CASE WHEN orders.shipping_status = 'terkirim' AND orders.jd_payout_status != 'sudah_tf' THEN 1 ELSE 0 END) as ready_count
        ")->first();

        $jdDisbursedCount = (int) ($jdStatsAgg?->disbursed_count ?? 0);
        $jdDisbursedProfit = round((float) ($jdStatsAgg?->disbursed_profit ?? 0), 2);
        $jdReadyCount = (int) ($jdStatsAgg?->ready_count ?? 0);

        $courierBreakdownRows = (clone $baseQuery)
            ->leftJoin('couriers as c_stat', 'orders.courier_id', '=', 'c_stat.id')
            ->selectRaw("UPPER(COALESCE(c_stat.code, 'LAINNYA')) as courier_code, COUNT(*) as orders_count")
            ->groupByRaw("UPPER(COALESCE(c_stat.code, 'LAINNYA'))")
            ->get();

        $dailyTrendAsc = $dailyTrendRows->sortBy('d')->values();
        $chartData = [
            'dates' => $dailyTrendAsc->map(fn ($r) => Carbon::parse($r->d)->format('d M'))->values()->toArray(),
            'dailyRevenue' => $dailyTrendAsc->map(fn ($r) => (float) $r->daily_revenue)->values()->toArray(),
            'dailyOrdersCount' => $dailyTrendAsc->map(fn ($r) => (int) $r->orders_count)->values()->toArray(),
            'dailyProfit' => $dailyTrendAsc->map(fn ($r) => (float) $r->daily_profit)->values()->toArray(),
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
                'labels' => $courierBreakdownRows->pluck('courier_code')->values()->toArray(),
                'data' => $courierBreakdownRows->pluck('orders_count')->map(fn ($n) => (int) $n)->values()->toArray(),
            ],
        ];

        $csQuery = User::where('global_role', 'member');
        $advQuery = User::where('global_role', 'member');
        if ($teamId === -1) {
            $csQuery->whereRaw('1 = 0');
            $advQuery->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $csQuery->whereHas('teams', fn ($q) => $q->where('teams.id', $teamId)->where(function ($sub) {
                $sub->where('team_user.is_cs', true)->orWhere('team_user.team_role', 'cs');
            }));
            $advQuery->whereHas('teams', fn ($q) => $q->where('teams.id', $teamId)->where(function ($sub) {
                $sub->where('team_user.is_advertiser', true)->orWhereIn('team_user.team_role', ['advertiser', 'leader']);
            }));
        }
        $csList = $csQuery->get(['id', 'name', 'cs_code']);
        $advertiserList = $advQuery->get(['id', 'name', 'cs_code']);
        $couriers = Courier::where('is_active', true)->get(['id', 'code', 'name']);
        $paymentMethods = PaymentMethod::all(['id', 'code', 'name', 'fee_percent', 'tax_on_fee_percent']);
        $bundles = ProductBundle::where('is_active', true)->orderBy('id')->get(['id', 'code', 'name', 'selling_price', 'entry_dealer_cogs', 'junior_dealer_cogs', 'total_box', 'default_promo_cost']);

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
                $request->only(['tab', 'status', 'payout_status', 'cs_id', 'search', 'start_date', 'end_date']),
                [
                    'advertiser_id' => $advertiserFilter,
                    'defaulted_to_self' => $shouldDefaultToSelf,
                    'per_page' => $perPage,
                    'sort_by' => $sortBy,
                    'sort_dir' => $sortDir,
                ]
            ),
            'csList' => $csList,
            'advertiserList' => $advertiserList,
            'couriers' => $couriers,
            'paymentMethods' => $paymentMethods,
            'bundles' => $bundles,
            'permissions' => $permissions,
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $activeTeamId = $this->resolveScopedTeamId($request);

        $bundles = ProductBundle::where('is_active', true)->with('bonusProduct')->orderBy('id')->get();
        $couriers = Courier::where('is_active', true)->get();
        $paymentMethods = PaymentMethod::all();
        $teams = $user->canAccessAllTeams()
            ? Team::where('is_active', true)->with('activeMembers')->get()
            : Team::whereIn('id', $user->activeTeamIds())->where('is_active', true)->with('activeMembers')->get();

        return Inertia::render('Orders/Create', [
            'bundles' => $bundles,
            'couriers' => $couriers,
            'paymentMethods' => $paymentMethods,
            'teams' => $teams,
            'activeTeamId' => $activeTeamId && $activeTeamId > 0 ? (string) $activeTeamId : '',
            'permissions' => $user->teamPermissionProfile($activeTeamId),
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

        $team = Team::with('activeMembers')->findOrFail($validated['team_id']);
        $this->authorizeOrderInputRow($request->user(), $team, $validated);

        $bundle = ProductBundle::findOrFail($validated['product_bundle_id']);
        $courier = Courier::findOrFail($validated['courier_id']);
        $paymentMethod = PaymentMethod::findOrFail($validated['payment_method_id']);

        $orderDate = Carbon::parse($validated['order_date']);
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

        [$order, $customer, $orderNumber] = DB::transaction(function () use (
            $team,
            $validated,
            $orderDate,
            $bundle,
            $courier,
            $paymentMethod,
            $grossRevenue,
            $cogsTotal,
            $cogsResolved,
            $shippingCost,
            $paymentFee,
            $promoOtherCost,
            $totalBox,
            $grossProfit,
            $pendingPayout,
            $isJdEligible
        ) {
            // Lock team row cleanly to serialize concurrent order_number generation
            Team::whereKey($team->id)->lockForUpdate()->first();

            $customer = $this->upsertCustomerFromPayload($validated, $team->id);
            $orderNumber = $this->generateUniqueOrderNumber($team, $orderDate);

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
                $this->buildChecklistAttributes($validated['closing_type'], $order->tracking_number)
            ));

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

            $this->rebuildSnapshot->execute($team->id, $order->order_date->toDateString());

            return [$order, $customer, $orderNumber];
        });

        $csUser = User::find($order->cs_user_id);
        $advUser = $order->advertiser_user_id ? User::find($order->advertiser_user_id) : null;
        app(ActivityLogger::class)->log(
            'order',
            'order_created',
            "Input order baru {$orderNumber} untuk {$customer->name} ({$bundle->name})",
            [
                'team_id' => $team->id,
                'subject' => $order,
                'subject_label' => "{$orderNumber} • {$customer->name}",
                'after' => [
                    'order_number' => $orderNumber,
                    'order_date' => $order->order_date?->toDateString(),
                    'customer' => $customer->name,
                    'cs' => $csUser?->name,
                    'advertiser' => $advUser?->name ?? 'Umum',
                    'bundle' => $bundle->name,
                    'payment' => $paymentMethod->code,
                    'shipping_status' => $order->shipping_status,
                    'gross_revenue' => (float) $order->gross_revenue,
                    'gross_profit' => (float) $order->gross_profit,
                ],
                'request' => $request,
            ]
        );

        return redirect()->route('orders.index')->with('success', "Order #{$orderNumber} berhasil disimpan.");
    }

    public function batchCreate(Request $request): Response
    {
        $user = $request->user();
        $activeTeamId = $this->resolveScopedTeamId($request);

        $bundles = ProductBundle::where('is_active', true)->orderBy('id')->get();
        $couriers = Courier::where('is_active', true)->get();
        $paymentMethods = PaymentMethod::all();
        $teams = $user->canAccessAllTeams()
            ? Team::where('is_active', true)->with('activeMembers')->get()
            : Team::whereIn('id', $user->activeTeamIds())->where('is_active', true)->with('activeMembers')->get();

        $csQuery = User::where('global_role', 'member');
        if ($activeTeamId === -1) {
            $csQuery->whereRaw('1 = 0');
        } elseif ($activeTeamId !== null) {
            $csQuery->whereHas('teams', fn ($q) => $q->where('teams.id', $activeTeamId)->where(function ($sub) {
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
            'activeTeamId' => $activeTeamId && $activeTeamId > 0 ? (string) $activeTeamId : '',
            'permissions' => $user->teamPermissionProfile($activeTeamId),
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

        $user = $request->user();
        foreach ($validated['orders'] as $row) {
            $team = $teams->get($row['team_id']);
            if (!$team) {
                abort(404, 'Tim tidak ditemukan.');
            }
            $this->authorizeOrderInputRow($user, $team, $row);
        }

        $affectedDatesByTeam = [];
        $batchSummaryByTeam = [];
        $reservedOrderNumbers = [];
        $createdCount = 0;

        DB::transaction(function () use ($validated, $bundles, $couriers, $paymentMethods, $teams, &$affectedDatesByTeam, &$batchSummaryByTeam, &$reservedOrderNumbers, &$createdCount) {
            $batchTeamIds = collect($validated['orders'])->pluck('team_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
            if (!empty($batchTeamIds)) {
                Team::whereIn('id', $batchTeamIds)->orderBy('id')->lockForUpdate()->get();
            }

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
                $orderNumber = $this->generateUniqueOrderNumber($team, $orderDate, $reservedOrderNumbers);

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
                if (!isset($batchSummaryByTeam[$team->id])) {
                    $batchSummaryByTeam[$team->id] = [
                        'count' => 0,
                        'total_revenue' => 0.0,
                        'sample_numbers' => [],
                    ];
                }
                $batchSummaryByTeam[$team->id]['count']++;
                $batchSummaryByTeam[$team->id]['total_revenue'] += $grossRevenue;
                if (count($batchSummaryByTeam[$team->id]['sample_numbers']) < 5) {
                    $batchSummaryByTeam[$team->id]['sample_numbers'][] = $orderNumber;
                }
                $createdCount++;
            }
        });

        foreach ($affectedDatesByTeam as $teamId => $dates) {
            foreach (array_keys($dates) as $date) {
                $this->rebuildSnapshot->execute((int) $teamId, $date);
            }
        }

        $logger = app(ActivityLogger::class);
        foreach ($batchSummaryByTeam as $teamId => $stats) {
            $sampleText = implode(', ', $stats['sample_numbers']);
            $logger->log(
                'order',
                'order_batch_created',
                "Input batch {$stats['count']} order baru (contoh: {$sampleText})",
                [
                    'team_id' => (int) $teamId,
                    'subject_type' => 'Order',
                    'subject_label' => "{$stats['count']} Order Batch",
                    'after' => [
                        'orders_count' => $stats['count'],
                        'total_revenue' => round($stats['total_revenue'], 2),
                        'sample_order_numbers' => $stats['sample_numbers'],
                    ],
                    'request' => $request,
                ]
            );
        }

        return redirect()->route('orders.index')->with('success', "{$createdCount} order baru berhasil disimpan secara batch.");
    }

    /**
     * Full order update restricted strictly to Owner, Accounting, Ketua Tim (Dealer), and Finance Tim.
     */
    public function update(Request $request, Order $order): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $order->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat mengubah data order.');
        }

        $validated = $request->validate([
            'order_date' => 'required|date',
            'customer_name' => 'required|string|max:150',
            'customer_phone' => 'required|string|max:25',
            'customer_address' => 'nullable|string',
            'customer_subdistrict' => 'nullable|string|max:100',
            'customer_city' => 'nullable|string|max:100',
            'customer_province' => 'nullable|string|max:100',
            'customer_postal_code' => 'nullable|string|max:10',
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
            'shipping_notes' => 'nullable|string|max:255',
        ]);

        $bundle = ProductBundle::findOrFail($validated['product_bundle_id']);
        $courier = Courier::findOrFail($validated['courier_id']);
        $paymentMethod = PaymentMethod::findOrFail($validated['payment_method_id']);

        $advUserId = !empty($validated['advertiser_user_id']) ? (int) $validated['advertiser_user_id'] : null;
        $grossRevenue = (float) $bundle->selling_price;
        $shippingCost = (float) $validated['shipping_cost'];
        $promoOtherCost = (float) ($validated['promo_other_cost'] ?? $bundle->default_promo_cost);
        $totalBox = (float) $bundle->total_box;
        $paymentFee = $this->calculator->calculatePaymentFee($paymentMethod, $grossRevenue);
        $newDate = Carbon::parse($validated['order_date'])->toDateString();

        [$lockedOrder, $beforeSnapshot, $cogsTotal, $grossProfit] = DB::transaction(function () use (
            $order,
            $validated,
            $bundle,
            $courier,
            $paymentMethod,
            $advUserId,
            $grossRevenue,
            $shippingCost,
            $promoOtherCost,
            $totalBox,
            $paymentFee,
            $newDate
        ) {
            $lockedOrder = Order::withoutGlobalScope(TeamScope::class)
                ->with(['customer', 'cs', 'advertiser', 'courier', 'paymentMethod', 'team.activeMembers', 'items.bundle'])
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldDate = $lockedOrder->order_date?->toDateString();
            $beforeSnapshot = [
                'order_date' => $oldDate,
                'customer_name' => $lockedOrder->customer?->name,
                'customer_phone' => $lockedOrder->customer?->phone_normalized,
                'cs' => $lockedOrder->cs?->name,
                'advertiser' => $lockedOrder->advertiser?->name ?? 'Umum',
                'bundle' => $lockedOrder->items->first()?->item_label,
                'courier' => $lockedOrder->courier?->code,
                'payment_method' => $lockedOrder->paymentMethod?->code,
                'shipping_cost' => (float) $lockedOrder->shipping_cost,
                'promo_other_cost' => (float) $lockedOrder->promo_other_cost,
                'shipping_status' => $lockedOrder->shipping_status,
                'gross_revenue' => (float) $lockedOrder->gross_revenue,
                'gross_profit' => (float) $lockedOrder->gross_profit,
            ];

            $team = $lockedOrder->team;
            $cogsResolved = $this->calculator->resolveBundleCogs($bundle, $team, $advUserId);
            $cogsTotal = (float) $cogsResolved['cogs'];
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
                $paymentFee,
                $lockedOrder->reconciliation_status
            );

            // Update or switch customer if phone changed, with pessimistic lock on target phone row
            $normalizedPhone = Customer::normalizePhone($validated['customer_phone']);
            if ($lockedOrder->customer && $lockedOrder->customer->phone_normalized === $normalizedPhone) {
                $customer = Customer::whereKey($lockedOrder->customer->id)->lockForUpdate()->firstOrFail();
                $customerUpdate = [
                    'name' => trim($validated['customer_name']),
                    'address_detail' => $validated['customer_address'] ?? $customer->address_detail,
                ];
                if (array_key_exists('customer_subdistrict', $validated)) {
                    $customerUpdate['subdistrict'] = $validated['customer_subdistrict'] ? trim($validated['customer_subdistrict']) : null;
                }
                if (array_key_exists('customer_city', $validated)) {
                    $customerUpdate['city'] = $validated['customer_city'] ? trim($validated['customer_city']) : null;
                }
                if (array_key_exists('customer_province', $validated)) {
                    $customerUpdate['province'] = $validated['customer_province'] ? trim($validated['customer_province']) : null;
                }
                if (array_key_exists('customer_postal_code', $validated)) {
                    $customerUpdate['postal_code'] = $validated['customer_postal_code'] ? mb_substr(trim($validated['customer_postal_code']), 0, 10) : null;
                }
                $customer->update($customerUpdate);
                $customerId = $customer->id;
            } else {
                $customer = Customer::where('phone_normalized', $normalizedPhone)->lockForUpdate()->first();
                if (!$customer) {
                    try {
                        $customer = Customer::create([
                            'phone_normalized' => $normalizedPhone,
                            'name' => trim($validated['customer_name']),
                            'address_detail' => $validated['customer_address'] ?? null,
                            'subdistrict' => $validated['customer_subdistrict'] ?? null,
                            'city' => $validated['customer_city'] ?? null,
                            'province' => $validated['customer_province'] ?? null,
                            'postal_code' => isset($validated['customer_postal_code']) ? mb_substr((string) $validated['customer_postal_code'], 0, 10) : null,
                            'first_lead_source' => $validated['lead_source_code'] ?? 'IKLAN',
                            'owned_by_team_id' => $lockedOrder->team_id,
                        ]);
                    } catch (UniqueConstraintViolationException) {
                        $customer = Customer::where('phone_normalized', $normalizedPhone)->lockForUpdate()->firstOrFail();
                    }
                }
                $customerUpdate = [
                    'name' => trim($validated['customer_name']),
                    'address_detail' => $validated['customer_address'] ?? $customer->address_detail,
                ];
                if (array_key_exists('customer_subdistrict', $validated)) {
                    $customerUpdate['subdistrict'] = $validated['customer_subdistrict'] ? trim($validated['customer_subdistrict']) : $customer->subdistrict;
                }
                if (array_key_exists('customer_city', $validated)) {
                    $customerUpdate['city'] = $validated['customer_city'] ? trim($validated['customer_city']) : $customer->city;
                }
                if (array_key_exists('customer_province', $validated)) {
                    $customerUpdate['province'] = $validated['customer_province'] ? trim($validated['customer_province']) : $customer->province;
                }
                if (array_key_exists('customer_postal_code', $validated)) {
                    $customerUpdate['postal_code'] = $validated['customer_postal_code'] ? mb_substr(trim($validated['customer_postal_code']), 0, 10) : $customer->postal_code;
                }
                $customer->update($customerUpdate);
                $customerId = $customer->id;
            }

            $jdPayoutStatus = $lockedOrder->jd_payout_status;
            $jdEligibleAt = $lockedOrder->jd_eligible_at;
            if ($jdPayoutStatus !== 'sudah_tf') {
                $isJdEligible = $validated['shipping_status'] === 'terkirim'
                    && $this->isMemberJuniorDealer($team, $advUserId);
                $jdPayoutStatus = $isJdEligible ? 'siap_cair' : 'belum_sampai';
                $jdEligibleAt = $isJdEligible ? ($jdEligibleAt ?? now()) : null;
            }

            $lockedOrder->update([
                'order_date' => $validated['order_date'],
                'customer_id' => $customerId,
                'cs_user_id' => (int) $validated['cs_user_id'],
                'advertiser_user_id' => $advUserId,
                'closing_type' => $validated['closing_type'],
                'lead_source_code' => $validated['lead_source_code'] ?? $lockedOrder->lead_source_code,
                'courier_id' => $courier->id,
                'tracking_number' => $validated['tracking_number'] ?? null,
                'shipping_status' => $validated['shipping_status'],
                'shipping_notes' => $validated['shipping_notes'] ?? null,
                'delivered_date' => $validated['shipping_status'] === 'terkirim' ? ($lockedOrder->delivered_date ?? $validated['order_date']) : null,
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
                'jd_payout_status' => $jdPayoutStatus,
                'jd_eligible_at' => $jdEligibleAt,
            ]);

            $defaultProductId = $bundle->eligible_bonus_product_id ?? Product::value('id') ?? 1;
            $firstItem = $lockedOrder->items()->first();
            if ($firstItem) {
                $firstItem->update([
                    'product_id' => $defaultProductId,
                    'product_bundle_id' => $bundle->id,
                    'item_label' => $bundle->name,
                    'box_qty' => $totalBox,
                    'unit_selling_price' => $grossRevenue,
                    'unit_cogs_price' => $cogsTotal,
                    'subtotal_revenue' => $grossRevenue,
                    'subtotal_cogs' => $cogsTotal,
                ]);
            } else {
                OrderItem::create([
                    'order_id' => $lockedOrder->id,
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
            }

            $this->syncOpenJdPayoutRequest($lockedOrder->fresh());

            if ($oldDate) {
                $this->rebuildSnapshot->execute((int) $lockedOrder->team_id, $oldDate);
            }
            if ($newDate !== $oldDate) {
                $this->rebuildSnapshot->execute((int) $lockedOrder->team_id, $newDate);
            }

            return [$lockedOrder, $beforeSnapshot, $cogsTotal, $grossProfit];
        });

        $actorUsers = User::whereIn('id', array_values(array_filter([(int) $validated['cs_user_id'], $advUserId])))
            ->get(['id', 'name'])
            ->keyBy('id');
        $csUser = $actorUsers->get((int) $validated['cs_user_id']);
        $advUser = $advUserId ? $actorUsers->get($advUserId) : null;
        app(ActivityLogger::class)->log(
            'order',
            'order_updated',
            "Mengubah detail order {$lockedOrder->order_number} ({$validated['customer_name']})",
            [
                'team_id' => (int) $lockedOrder->team_id,
                'subject' => $lockedOrder,
                'subject_label' => "{$lockedOrder->order_number} • {$validated['customer_name']}",
                'before' => $beforeSnapshot,
                'after' => [
                    'order_date' => $newDate,
                    'customer_name' => $validated['customer_name'],
                    'customer_phone' => Customer::normalizePhone($validated['customer_phone']),
                    'cs' => $csUser?->name,
                    'advertiser' => $advUser?->name ?? 'Umum',
                    'bundle' => $bundle->name,
                    'courier' => $courier->code,
                    'payment_method' => $paymentMethod->code,
                    'shipping_cost' => $shippingCost,
                    'promo_other_cost' => $promoOtherCost,
                    'shipping_status' => $validated['shipping_status'],
                    'gross_revenue' => $grossRevenue,
                    'gross_profit' => $grossProfit,
                ],
                'request' => $request,
            ]
        );

        return back()->with('success', "Order atas nama {$validated['customer_name']} berhasil diperbarui.");
    }

    public function show(Request $request, Order $order): Response
    {
        $user = $request->user();
        if (!$user->canAccessAllTeams() && !in_array((int) $order->team_id, $user->activeTeamIds(), true)) {
            abort(403, 'Anda tidak memiliki akses melihat detail order tim lain.');
        }

        $order->loadMissing([
            'customer',
            'cs:id,name,cs_code',
            'advertiser:id,name,cs_code',
            'courier:id,code,name,tracking_url_template',
            'paymentMethod:id,code,name',
            'team:id,code,name',
            'checklist',
            'items.bundle:id,code,name',
            'items.product:id,sku,name',
            'jdTransferredBy:id,name',
            'jdPayoutRequest:id,request_code,status',
            'bonusShipments.product:id,sku,name',
        ]);

        $order->setAttribute('tracking_url', $order->tracking_url);
        $order->setAttribute('advertiser_is_jd', $this->isMemberJuniorDealer($order->team, $order->advertiser_user_id ? (int) $order->advertiser_user_id : null));

        return Inertia::render('Orders/Show', [
            'order' => $order,
            'permissions' => $user->teamPermissionProfile((int) $order->team_id),
        ]);
    }

    /**
     * Delete order strictly allowed for Owner, Accounting, Ketua Tim (Dealer), and Finance Tim.
     */
    public function destroy(Request $request, Order $order): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $order->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat menghapus order.');
        }

        $deletedMeta = DB::transaction(function () use ($order) {
            $lockedOrder = Order::withoutGlobalScope(TeamScope::class)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->first();

            if (!$lockedOrder || $lockedOrder->trashed()) {
                return null;
            }

            $meta = $this->performOrderSoftDelete($lockedOrder);

            if ($meta['payout_request_id']) {
                $this->recalculateOpenJdPayoutRequest((int) $meta['payout_request_id']);
            }

            if ($meta['order_date']) {
                $this->rebuildSnapshot->execute($meta['team_id'], $meta['order_date']);
            }

            return $meta;
        });

        if (!$deletedMeta) {
            return back()->with('error', 'Order sudah dihapus sebelumnya.');
        }

        app(ActivityLogger::class)->log(
            'order',
            'order_deleted',
            "Menghapus order {$deletedMeta['order_number']} ({$deletedMeta['before']['customer']})",
            [
                'team_id' => $deletedMeta['team_id'],
                'subject_type' => Order::class,
                'subject_id' => $order->id,
                'subject_label' => $deletedMeta['order_number'],
                'before' => $deletedMeta['before'],
                'request' => $request,
            ]
        );

        return back()->with('success', "Order atas nama {$deletedMeta['before']['customer']} berhasil dihapus.");
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'exists:orders,id',
        ]);

        $user = $request->user();
        $payoutIds = [];
        $affectedDatesByTeam = [];
        $summaryByTeam = [];
        $deletedCount = 0;

        DB::transaction(function () use ($validated, $user, &$payoutIds, &$affectedDatesByTeam, &$summaryByTeam, &$deletedCount) {
            $lockedOrders = Order::withoutGlobalScope(TeamScope::class)
                ->whereIn('id', $validated['order_ids'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($lockedOrders as $order) {
                if (!$user->canManageTeamData((int) $order->team_id)) {
                    abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat menghapus order secara massal.');
                }
            }

            foreach ($lockedOrders as $order) {
                if ($order->trashed()) {
                    continue;
                }
                $meta = $this->performOrderSoftDelete($order);
                $deletedCount++;
                if ($meta['payout_request_id']) {
                    $payoutIds[$meta['payout_request_id']] = true;
                }
                if ($meta['order_date']) {
                    $affectedDatesByTeam[$meta['team_id']][$meta['order_date']] = true;
                }
                $summaryByTeam[$meta['team_id']]['count'] = ($summaryByTeam[$meta['team_id']]['count'] ?? 0) + 1;
                if (count($summaryByTeam[$meta['team_id']]['numbers'] ?? []) < 5) {
                    $summaryByTeam[$meta['team_id']]['numbers'][] = $meta['order_number'];
                }
            }

            foreach (array_keys($payoutIds) as $payoutId) {
                $this->recalculateOpenJdPayoutRequest((int) $payoutId);
            }

            foreach ($affectedDatesByTeam as $teamId => $dates) {
                foreach (array_keys($dates) as $date) {
                    $this->rebuildSnapshot->execute((int) $teamId, $date);
                }
            }
        });

        if ($deletedCount === 0) {
            return back()->with('error', 'Tidak ada order aktif yang dipilih.');
        }

        $logger = app(ActivityLogger::class);
        foreach ($summaryByTeam as $teamId => $stats) {
            $sampleText = implode(', ', $stats['numbers']);
            $logger->log(
                'order',
                'order_bulk_deleted',
                "Menghapus massal {$stats['count']} order (contoh: {$sampleText})",
                [
                    'team_id' => (int) $teamId,
                    'subject_type' => Order::class,
                    'subject_label' => "{$stats['count']} Order Dihapus",
                    'before' => [
                        'deleted_count' => $stats['count'],
                        'sample_order_numbers' => $stats['numbers'],
                    ],
                    'request' => $request,
                ]
            );
        }

        return back()->with('success', "{$deletedCount} order terpilih berhasil dihapus.");
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $order->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat mengubah status order.');
        }

        $validated = $request->validate([
            'shipping_status' => 'required|in:dalam_proses,terkirim,return,bermasalah,proses_cair',
            'shipping_notes' => 'nullable|string|max:255',
        ]);

        [$diff, $lockedOrder] = DB::transaction(function () use ($order, $validated) {
            $lockedOrder = Order::withoutGlobalScope(TeamScope::class)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $diff = $this->applyStatusChangeToOrder($lockedOrder, $validated['shipping_status'], $validated['shipping_notes'] ?? null);
            $this->syncOpenJdPayoutRequest($lockedOrder);
            if ($lockedOrder->order_date) {
                $this->rebuildSnapshot->execute((int) $lockedOrder->team_id, $lockedOrder->order_date->toDateString());
            }

            return [$diff, $lockedOrder];
        });

        app(ActivityLogger::class)->log(
            'order',
            'order_status_updated',
            "Mengubah status kirim order {$lockedOrder->order_number}: {$diff['before']['shipping_status']} → {$validated['shipping_status']}",
            [
                'team_id' => $lockedOrder->team_id,
                'subject' => $lockedOrder,
                'subject_label' => $lockedOrder->order_number,
                'before' => $diff['before'],
                'after' => $diff['after'],
                'request' => $request,
            ]
        );

        return back()->with('success', 'Status pengiriman berhasil diperbarui.');
    }

    public function bulkUpdateStatus(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'exists:orders,id',
            'shipping_status' => 'required|in:dalam_proses,terkirim,return,bermasalah,proses_cair',
            'shipping_notes' => 'nullable|string|max:255',
        ]);

        $user = $request->user();
        $affectedDatesByTeam = [];
        $summaryByTeam = [];
        $updatedCount = 0;

        DB::transaction(function () use ($validated, $user, &$affectedDatesByTeam, &$summaryByTeam, &$updatedCount) {
            $lockedOrders = Order::withoutGlobalScope(TeamScope::class)
                ->with(['courier', 'paymentMethod', 'team'])
                ->whereIn('id', $validated['order_ids'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($lockedOrders as $order) {
                if (!$user->canManageTeamData((int) $order->team_id)) {
                    abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat mengubah status order secara massal.');
                }
            }

            foreach ($lockedOrders as $order) {
                $this->applyStatusChangeToOrder($order, $validated['shipping_status'], $validated['shipping_notes'] ?? null);
                $this->syncOpenJdPayoutRequest($order);
                $updatedCount++;

                if ($order->order_date) {
                    $affectedDatesByTeam[(int) $order->team_id][$order->order_date->toDateString()] = true;
                }
                $summaryByTeam[(int) $order->team_id]['count'] = ($summaryByTeam[(int) $order->team_id]['count'] ?? 0) + 1;
                if (count($summaryByTeam[(int) $order->team_id]['numbers'] ?? []) < 5) {
                    $summaryByTeam[(int) $order->team_id]['numbers'][] = $order->order_number;
                }
            }

            foreach ($affectedDatesByTeam as $teamId => $dates) {
                foreach (array_keys($dates) as $date) {
                    $this->rebuildSnapshot->execute((int) $teamId, $date);
                }
            }
        });

        if ($updatedCount === 0) {
            return back()->with('error', 'Tidak ada order yang dipilih.');
        }

        $logger = app(ActivityLogger::class);
        foreach ($summaryByTeam as $teamId => $stats) {
            $sampleText = implode(', ', $stats['numbers']);
            $logger->log(
                'order',
                'order_bulk_status_updated',
                "Mengubah massal status {$stats['count']} order menjadi {$validated['shipping_status']} (contoh: {$sampleText})",
                [
                    'team_id' => (int) $teamId,
                    'subject_type' => Order::class,
                    'subject_label' => "{$stats['count']} Order → {$validated['shipping_status']}",
                    'after' => [
                        'shipping_status' => $validated['shipping_status'],
                        'updated_count' => $stats['count'],
                        'sample_order_numbers' => $stats['numbers'],
                    ],
                    'request' => $request,
                ]
            );
        }

        return back()->with('success', "Status {$updatedCount} order berhasil diubah menjadi {$validated['shipping_status']}.");
    }

    public function updatePaymentMethod(Request $request, Order $order): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $order->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat mengubah metode pembayaran order.');
        }

        $validated = $request->validate([
            'payment_method_id' => 'required|exists:payment_methods,id',
        ]);

        $paymentMethod = PaymentMethod::findOrFail($validated['payment_method_id']);

        [$lockedOrder, $beforePayment, $paymentFee, $grossProfit] = DB::transaction(function () use ($order, $paymentMethod) {
            $lockedOrder = Order::withoutGlobalScope(TeamScope::class)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedOrder->loadMissing(['courier', 'paymentMethod']);
            $beforePayment = [
                'payment_method' => $lockedOrder->paymentMethod?->code,
                'payment_fee_amount' => (float) $lockedOrder->payment_fee_amount,
                'gross_profit' => (float) $lockedOrder->gross_profit,
            ];

            $grossRevenue = (float) $lockedOrder->gross_revenue;
            $paymentFee = $this->calculator->calculatePaymentFee($paymentMethod, $grossRevenue);
            $grossProfit = $this->calculator->calculateGrossProfit(
                $lockedOrder->shipping_status,
                $grossRevenue,
                (float) $lockedOrder->cogs_total,
                (float) $lockedOrder->shipping_cost,
                $paymentFee,
                (float) $lockedOrder->promo_other_cost,
                $lockedOrder->courier
            );
            $pendingPayout = $this->calculator->calculatePendingPayout(
                $paymentMethod,
                $lockedOrder->shipping_status,
                $grossRevenue,
                (float) $lockedOrder->shipping_cost,
                $paymentFee,
                $lockedOrder->reconciliation_status
            );

            $lockedOrder->update([
                'payment_method_id' => $paymentMethod->id,
                'payment_fee_amount' => $paymentFee,
                'gross_profit' => $grossProfit,
                'pending_payout_amount' => $pendingPayout,
            ]);

            $this->syncOpenJdPayoutRequest($lockedOrder);
            if ($lockedOrder->order_date) {
                $this->rebuildSnapshot->execute((int) $lockedOrder->team_id, $lockedOrder->order_date->toDateString());
            }

            return [$lockedOrder, $beforePayment, $paymentFee, $grossProfit];
        });

        app(ActivityLogger::class)->log(
            'order',
            'order_payment_updated',
            "Mengubah metode bayar order {$lockedOrder->order_number}: {$beforePayment['payment_method']} → {$paymentMethod->code}",
            [
                'team_id' => $lockedOrder->team_id,
                'subject' => $lockedOrder,
                'subject_label' => $lockedOrder->order_number,
                'before' => $beforePayment,
                'after' => [
                    'payment_method' => $paymentMethod->code,
                    'payment_fee_amount' => (float) $paymentFee,
                    'gross_profit' => (float) $grossProfit,
                ],
                'request' => $request,
            ]
        );

        return back()->with('success', 'Metode pembayaran & tagihan COD otomatis berhasil diperbarui.');
    }

    public function updateChecklist(Request $request, Order $order): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $order->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat mengubah checklist order.');
        }

        $validated = $request->validate([
            'field' => 'required|in:crm_order,crm_repeat,crm_fu,crm_fu_db,resi_sent,delivered_to_cust,delivered_in_app',
            'value' => 'required|boolean',
        ]);

        $column = match ($validated['field']) {
            'crm_order' => 'crm_order_at',
            'crm_repeat' => 'crm_repeat_at',
            'crm_fu' => 'crm_fu_at',
            'crm_fu_db' => 'crm_fu_db_at',
            'resi_sent' => 'resi_sent_at',
            'delivered_to_cust' => 'delivered_to_cust_at',
            'delivered_in_app' => 'delivered_in_app_at',
        };

        $beforeChecked = DB::transaction(function () use ($order, $column, $validated) {
            Order::withoutGlobalScope(TeamScope::class)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $checklist = OrderChecklist::where('order_id', $order->id)->lockForUpdate()->first();
            if (!$checklist) {
                try {
                    $checklist = OrderChecklist::create(['order_id' => $order->id]);
                } catch (UniqueConstraintViolationException) {
                    $checklist = OrderChecklist::where('order_id', $order->id)->lockForUpdate()->firstOrFail();
                }
            }

            $before = (bool) $checklist->{$column};
            $checklist->update([
                $column => $validated['value'] ? now() : null,
                'updated_by_user_id' => auth()->id(),
            ]);

            return $before;
        });

        app(ActivityLogger::class)->log(
            'order',
            'order_checklist_updated',
            "Checklist {$validated['field']} pada order {$order->order_number} " . ($validated['value'] ? 'dicentang' : 'dibatalkan'),
            [
                'team_id' => $order->team_id,
                'subject' => $order,
                'subject_label' => $order->order_number,
                'before' => [$validated['field'] => $beforeChecked],
                'after' => [$validated['field'] => (bool) $validated['value']],
                'request' => $request,
            ]
        );

        return back()->with('success', 'Checklist CRM diperbarui.');
    }

    /**
     * Enforce role-based input boundaries:
     * - Owner, Accounting, Ketua Tim, Finance Tim: unrestricted within authorized teams.
     * - CS: can only input orders under their own cs_user_id.
     * - Advertiser / JD: can only input orders under their own advertiser_user_id (and own cs_user_id if self_cs).
     */
    protected function authorizeOrderInputRow(User $user, Team $team, array $row): void
    {
        $teamId = (int) $team->id;
        if ($user->canManageTeamData($teamId)) {
            return;
        }

        $profile = $user->teamPermissionProfile($teamId);
        if (!$profile['has_active_team'] || !$profile['can_input_order']) {
            abort(403, 'Akun Anda belum memiliki izin menginput order di tim ini.');
        }

        $csUserId = (int) ($row['cs_user_id'] ?? 0);
        $advUserId = !empty($row['advertiser_user_id']) ? (int) $row['advertiser_user_id'] : null;

        if ($profile['lock_cs_to_self'] && $csUserId !== (int) $user->id) {
            abort(403, 'Sesuai batasan peran Anda, Anda hanya dapat menginput order untuk akun CS Anda sendiri.');
        }

        if ($profile['lock_advertiser_to_self'] && $advUserId !== (int) $user->id) {
            abort(403, 'Sesuai batasan peran Anda, Anda hanya dapat menginput order atas nama akun pengiklan Anda sendiri.');
        }

        $team->loadMissing('activeMembers');
        if (!$profile['lock_cs_to_self']) {
            $validCs = $team->activeMembers->first(function ($m) use ($csUserId) {
                return (int) $m->id === $csUserId && ($m->pivot?->is_cs || $m->pivot?->team_role === 'cs');
            });
            if (!$validCs) {
                abort(403, 'CS yang dipilih harus merupakan CS aktif dalam tim Anda.');
            }
        }

        if (!$profile['lock_advertiser_to_self'] && $advUserId !== null) {
            $validAdv = $team->activeMembers->first(function ($m) use ($advUserId) {
                return (int) $m->id === $advUserId && ($m->pivot?->is_advertiser || in_array($m->pivot?->team_role, ['advertiser', 'leader'], true));
            });
            if (!$validAdv) {
                abort(403, 'Advertiser yang dipilih harus merupakan pengiklan aktif dalam tim Anda.');
            }
        }
    }

    protected function syncOpenJdPayoutRequest(Order $order): void
    {
        if (!$order->jd_payout_request_id) {
            return;
        }

        $payoutReq = JdPayoutRequest::withoutGlobalScopes()
            ->whereKey($order->jd_payout_request_id)
            ->lockForUpdate()
            ->first();
        if (!$payoutReq || $payoutReq->status === 'transferred') {
            return;
        }

        if ($order->shipping_status !== 'terkirim' && $order->jd_payout_status !== 'sudah_tf') {
            $order->update(['jd_payout_request_id' => null]);
        }

        $reqOrders = Order::withoutGlobalScope(TeamScope::class)
            ->where('jd_payout_request_id', $payoutReq->id)
            ->lockForUpdate()
            ->get(['id', 'gross_profit']);

        $grossProfitAmount = round((float) $reqOrders->sum('gross_profit'), 2);
        $payoutReq->update([
            'orders_count' => $reqOrders->count(),
            'gross_profit_amount' => $grossProfitAmount,
            'requested_amount' => max(0.0, $grossProfitAmount),
            'status' => $reqOrders->isEmpty() ? 'rejected' : $payoutReq->status,
        ]);
    }

    protected function upsertCustomerFromPayload(array $payload, int $teamId, string $defaultLeadSource = 'IKLAN'): Customer
    {
        $cleanPhone = Customer::normalizePhone($payload['customer_phone'] ?? '');
        $wasCreated = false;

        $customer = Customer::where('phone_normalized', $cleanPhone)->lockForUpdate()->first();

        if (!$customer) {
            try {
                $customer = Customer::create([
                    'phone_normalized' => $cleanPhone,
                    'name' => $payload['customer_name'],
                    'age' => $payload['customer_age'] ?? null,
                    'address_detail' => $payload['customer_address'] ?? null,
                    'subdistrict' => $payload['customer_subdistrict'] ?? null,
                    'city' => $payload['customer_city'] ?? null,
                    'province' => $payload['customer_province'] ?? null,
                    'postal_code' => isset($payload['customer_postal_code']) ? mb_substr((string) $payload['customer_postal_code'], 0, 10) : null,
                    'first_lead_source' => $payload['lead_source_code'] ?? $defaultLeadSource,
                    'owned_by_team_id' => $teamId,
                ]);
                $wasCreated = true;
            } catch (UniqueConstraintViolationException) {
                $customer = Customer::where('phone_normalized', $cleanPhone)->lockForUpdate()->firstOrFail();
            }
        }

        if (!$wasCreated) {
            $updates = array_filter([
                'age' => $payload['customer_age'] ?? null,
                'address_detail' => $payload['customer_address'] ?? null,
                'subdistrict' => $payload['customer_subdistrict'] ?? null,
                'city' => $payload['customer_city'] ?? null,
                'province' => $payload['customer_province'] ?? null,
                'postal_code' => isset($payload['customer_postal_code']) ? mb_substr((string) $payload['customer_postal_code'], 0, 10) : null,
            ], fn ($v) => $v !== null && $v !== '');

            if (!empty($updates)) {
                $customer->update($updates);
            }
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

    protected function generateUniqueOrderNumber(Team $team, Carbon $orderDate, array &$reservedNumbers = []): string
    {
        $prefix = strtoupper($team->code) . '-' . $orderDate->format('Ym') . '-';
        $latestNumber = Order::withTrashed()
            ->withoutGlobalScopes()
            ->where('order_number', 'like', "{$prefix}%")
            ->orderByDesc('order_number')
            ->value('order_number');

        $seq = 1;
        if ($latestNumber && preg_match('/-(\d+)$/', (string) $latestNumber, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        do {
            $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (
            in_array($candidate, $reservedNumbers, true)
            || Order::withTrashed()->withoutGlobalScopes()->where('order_number', $candidate)->exists()
        );

        $reservedNumbers[] = $candidate;

        return $candidate;
    }

    /**
     * @return array{before: array<string, mixed>, after: array<string, mixed>}
     */
    protected function applyStatusChangeToOrder(Order $order, string $newStatus, ?string $shippingNotes = null): array
    {
        $order->loadMissing(['courier', 'paymentMethod']);
        $beforeSnapshot = [
            'shipping_status' => $order->shipping_status,
            'gross_profit' => (float) $order->gross_profit,
            'jd_payout_status' => $order->jd_payout_status,
            'shipping_notes' => $order->shipping_notes,
        ];

        $grossProfit = $this->calculator->calculateGrossProfit(
            $newStatus,
            (float) $order->gross_revenue,
            (float) $order->cogs_total,
            (float) $order->shipping_cost,
            (float) $order->payment_fee_amount,
            (float) $order->promo_other_cost,
            $order->courier
        );

        $pendingPayout = $this->calculator->calculatePendingPayout(
            $order->paymentMethod,
            $newStatus,
            (float) $order->gross_revenue,
            (float) $order->shipping_cost,
            (float) $order->payment_fee_amount,
            $order->reconciliation_status
        );

        $updatePayload = [
            'shipping_status' => $newStatus,
            'shipping_notes' => $shippingNotes ?? $order->shipping_notes,
            'gross_profit' => $grossProfit,
            'pending_payout_amount' => $pendingPayout,
            'delivered_date' => $newStatus === 'terkirim' ? ($order->delivered_date ?? now()) : null,
        ];

        if ($newStatus !== 'terkirim' && $order->jd_payout_status !== 'sudah_tf') {
            $updatePayload['jd_payout_status'] = 'belum_sampai';
            $updatePayload['jd_eligible_at'] = null;
            $updatePayload['jd_eligible_by_user_id'] = null;
        } elseif ($newStatus === 'terkirim'
            && $order->jd_payout_status === 'belum_sampai'
            && $order->advertiser_user_id
        ) {
            $order->loadMissing('team');

            if ($this->isMemberJuniorDealer($order->team, (int) $order->advertiser_user_id)) {
                $updatePayload['jd_payout_status'] = 'siap_cair';
                $updatePayload['jd_eligible_at'] = $order->jd_eligible_at ?? now();
            }
        }

        $order->update($updatePayload);

        return [
            'before' => $beforeSnapshot,
            'after' => [
                'shipping_status' => $newStatus,
                'gross_profit' => (float) $grossProfit,
                'jd_payout_status' => $updatePayload['jd_payout_status'] ?? $order->jd_payout_status,
                'shipping_notes' => $updatePayload['shipping_notes'],
            ],
        ];
    }

    /**
     * @return array{order_number: string, team_id: int, order_date: ?string, payout_request_id: ?int, before: array<string, mixed>}
     */
    protected function performOrderSoftDelete(Order $order): array
    {
        $order->loadMissing(['customer', 'cs', 'advertiser', 'paymentMethod']);
        $orderNumber = $order->order_number;
        $teamId = (int) $order->team_id;
        $orderDate = $order->order_date?->toDateString();
        $payoutRequestId = $order->jd_payout_request_id;

        $beforeSnapshot = [
            'order_number' => $orderNumber,
            'order_date' => $orderDate,
            'customer' => $order->customer?->name,
            'cs' => $order->cs?->name,
            'advertiser' => $order->advertiser?->name ?? 'Umum',
            'payment' => $order->paymentMethod?->code,
            'shipping_status' => $order->shipping_status,
            'gross_revenue' => (float) $order->gross_revenue,
            'gross_profit' => (float) $order->gross_profit,
        ];

        DB::transaction(function () use ($order) {
            BonusShipment::withoutGlobalScopes()->where('order_id', $order->id)->delete();

            if ($order->customer && $order->customer->total_orders_count > 0) {
                $order->customer->decrement('total_orders_count');
            }

            if ($order->jd_payout_request_id) {
                $order->update(['jd_payout_request_id' => null]);
            }

            $order->delete();
        });

        return [
            'order_number' => $orderNumber,
            'team_id' => $teamId,
            'order_date' => $orderDate,
            'payout_request_id' => $payoutRequestId,
            'before' => $beforeSnapshot,
        ];
    }

    protected function recalculateOpenJdPayoutRequest(int $payoutRequestId): void
    {
        $payoutReq = JdPayoutRequest::withoutGlobalScopes()
            ->whereKey($payoutRequestId)
            ->lockForUpdate()
            ->first();
        if (!$payoutReq || $payoutReq->status === 'transferred') {
            return;
        }

        $reqOrders = Order::withoutGlobalScope(TeamScope::class)
            ->where('jd_payout_request_id', $payoutReq->id)
            ->lockForUpdate()
            ->get(['id', 'gross_profit']);
        $gp = round((float) $reqOrders->sum('gross_profit'), 2);
        $payoutReq->update([
            'orders_count' => $reqOrders->count(),
            'gross_profit_amount' => $gp,
            'requested_amount' => max(0.0, $gp),
            'status' => $reqOrders->isEmpty() ? 'rejected' : $payoutReq->status,
        ]);
    }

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
