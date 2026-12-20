<?php

namespace App\Services;

use App\Concerns\TeamScope;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\TeamUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Encapsulates filtered order querying, rollups, daily grouping, and chart data
 * for OrderController::index without duplicating query logic or bypassing indexes.
 */
class OrdersIndexQueryService
{
    /**
     * Explicit column list covering all rendered table/modal fields, relationships, and tracking_url accessor.
     *
     * @var array<int, string>
     */
    private const ORDER_SELECT_COLUMNS = [
        'id',
        'team_id',
        'order_number',
        'order_date',
        'customer_id',
        'cs_user_id',
        'advertiser_user_id',
        'closing_type',
        'lead_source_code',
        'courier_id',
        'tracking_number',
        'shipping_status',
        'shipping_notes',
        'delivered_date',
        'payment_method_id',
        'gross_revenue',
        'cogs_total',
        'cogs_tier',
        'shipping_cost',
        'payment_fee_amount',
        'promo_other_cost',
        'total_box',
        'total_pv',
        'gross_profit',
        'pending_payout_amount',
        'reconciliation_status',
        'jd_payout_status',
        'jd_payout_request_id',
        'jd_transferred_at',
        'jd_transferred_by_user_id',
        'jd_transfer_reference',
    ];

    /**
     * @return array<int, string>
     */
    private const ORDER_RELATIONS = [
        'customer:id,name,phone_normalized,address_detail,subdistrict,city,province,postal_code',
        'cs:id,name,cs_code',
        'advertiser:id,name,cs_code',
        'courier:id,code,name,tracking_url_template',
        'paymentMethod:id,code,name',
        'team:id,code,name',
        'checklist:id,order_id,resi_sent_at,delivered_to_cust_at,delivered_in_app_at,crm_order_at,crm_repeat_at,crm_fu_at,crm_fu_db_at,fu_week_1_at,fu_week_2_at,fu_week_3_at,fu_week_4_at,fu_notes',
        'items:id,order_id,product_bundle_id,item_label,unit_pv,subtotal_pv',
        'jdTransferredBy:id,name',
        'jdPayoutRequest:id,request_code,status',
    ];

    /**
     * Build the base filtered query and resolved advertiser filter context.
     *
     * @return array{
     *     baseQuery: Builder<Order>,
     *     advertiserFilter: string,
     *     defaultedToSelf: bool
     * }
     */
    public function buildBaseQuery(Request $request, ?int $teamId, array $permissions): array
    {
        $user = $request->user();
        $baseQuery = Order::withoutGlobalScope(TeamScope::class)->forScopedTeam($teamId);

        if ($request->filled('status')) {
            $baseQuery->where('shipping_status', $request->query('status'));
        }

        if ($request->filled('payout_status')) {
            $this->applyPayoutStatusFilter($baseQuery, (string) $request->query('payout_status'));
        }

        if ($request->filled('cs_id')) {
            $baseQuery->where('cs_user_id', $request->query('cs_id'));
        }

        $shouldDefaultToSelf = !$permissions['is_manager']
            && !$user->canAccessAllTeams()
            && (bool) ($permissions['is_advertiser'] || $permissions['is_junior_dealer']);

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
            $search = trim((string) $request->query('search'));
            $baseQuery->where(function (Builder $q) use ($search) {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('tracking_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function (Builder $cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%")
                            ->orWhere('phone_normalized', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $baseQuery->whereBetween('order_date', [$request->query('start_date'), $request->query('end_date')]);
        }

        return [
            'baseQuery' => $baseQuery,
            'advertiserFilter' => $advertiserFilter,
            'defaultedToSelf' => $shouldDefaultToSelf,
        ];
    }

    /**
     * Build paginated flat order table rows.
     */
    public function getPaginatedOrders(
        Builder $baseQuery,
        Request $request,
        int $perPage,
        string $sortBy,
        string $sortDir,
        Collection $jdPairSet
    ): LengthAwarePaginator {
        $ordersQuery = (clone $baseQuery)
            ->select(self::ORDER_SELECT_COLUMNS)
            ->with(self::ORDER_RELATIONS);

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
            ->paginate($perPage, self::ORDER_SELECT_COLUMNS, 'order_page')
            ->appends(array_merge($request->except('order_page'), ['tab' => 'all', 'per_page' => $perPage]));

        $orders->getCollection()->transform(fn (Order $o) => $this->decorateOrderRow($o, $jdPairSet));

        return $orders;
    }

    /**
     * Build index-friendly daily SQL rollups (avoids wrapping indexed DATE column in SQL DATE()).
     *
     * @return Collection<int, object>
     */
    public function getDailyRollupRows(Builder $baseQuery): Collection
    {
        return (clone $baseQuery)
            ->selectRaw("order_date as d, COUNT(*) as orders_count, COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN total_box ELSE 0 END), 0) as daily_boxes, COALESCE(SUM(gross_revenue), 0) as daily_revenue, COALESCE(SUM(gross_profit), 0) as daily_profit")
            ->groupBy('order_date')
            ->orderByDesc('order_date')
            ->get();
    }

    /**
     * Build paginated day-grouped orders + summary counters for the daily tab.
     *
     * @return array{dailyGroups: Collection<int, array<string, mixed>>, daysPagination: array<string, mixed>}
     */
    public function getDailyGroupsAndPagination(
        Builder $baseQuery,
        Collection $dailyTrendRows,
        Request $request,
        int $perPage,
        Collection $jdPairSet
    ): array {
        $allDates = $dailyTrendRows->map(fn ($r) => is_string($r->d) ? $r->d : $r->d?->format('Y-m-d'))->filter()->values();
        $currentPage = max(1, (int) $request->query('page', 1));
        $pageDates = $allDates->slice(($currentPage - 1) * $perPage, $perPage)->values();

        $pageOrders = $pageDates->isNotEmpty()
            ? (clone $baseQuery)
                ->select(self::ORDER_SELECT_COLUMNS)
                ->with(self::ORDER_RELATIONS)
                ->whereIn('order_date', $pageDates->all())
                ->latest('order_date')
                ->latest('id')
                ->get()
            : collect();

        $pageOrders->each(fn (Order $o) => $this->decorateOrderRow($o, $jdPairSet));
        $ordersByDate = $pageOrders->groupBy(fn (Order $o) => $o->order_date?->format('Y-m-d') ?? '');
        $isOrderJd = fn (Order $o) => (bool) $o->getAttribute('advertiser_is_jd');

        $dailyGroups = $pageDates->map(function (string $dateStr) use ($ordersByDate, $isOrderJd) {
            $dayOrders = $ordersByDate->get($dateStr, collect())->values();
            $validDayOrders = $dayOrders->where('shipping_status', '!=', 'return');

            return [
                'date' => $dateStr,
                'total_orders' => $dayOrders->count(),
                'total_box' => round((float) $validDayOrders->sum('total_box'), 2),
                'delivered_box' => round((float) $dayOrders->where('shipping_status', 'terkirim')->sum('total_box'), 2),
                'in_process_box' => round((float) $dayOrders->whereNotIn('shipping_status', ['terkirim', 'return'])->sum('total_box'), 2),
                'return_box' => round((float) $dayOrders->where('shipping_status', 'return')->sum('total_box'), 2),
                'total_pv' => (int) $validDayOrders->sum('total_pv'),
                'gross_revenue' => round((float) $validDayOrders->sum('gross_revenue'), 2),
                'cogs_total' => round((float) $validDayOrders->sum('cogs_total'), 2),
                'gross_profit' => round((float) $dayOrders->sum('gross_profit'), 2),
                'delivered_count' => $dayOrders->where('shipping_status', 'terkirim')->count(),
                'in_process_count' => $dayOrders->whereNotIn('shipping_status', ['terkirim', 'return'])->count(),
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
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        ))->appends(array_merge($request->except('page'), ['tab' => 'daily', 'per_page' => $perPage]));

        return [
            'dailyGroups' => $dailyGroups,
            'daysPagination' => [
                'links' => $daysPaginator->linkCollection()->toArray(),
                'from' => $daysPaginator->firstItem(),
                'to' => $daysPaginator->lastItem(),
                'total' => $allDates->count(),
                'per_page' => $perPage,
                'total_orders_count' => (int) $dailyTrendRows->sum('orders_count'),
            ],
        ];
    }

    /**
     * Build SQL-aggregated KPI summary statistics.
     *
     * @return array<string, mixed>
     */
    public function getStats(Builder $baseQuery): array
    {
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
                COALESCE(SUM(CASE WHEN orders.shipping_status = 'terkirim' THEN orders.total_box ELSE 0 END), 0) as delivered_box,
                COALESCE(SUM(CASE WHEN orders.shipping_status NOT IN ('terkirim', 'return') THEN orders.total_box ELSE 0 END), 0) as in_process_box,
                COALESCE(SUM(CASE WHEN orders.shipping_status = 'return' THEN orders.total_box ELSE 0 END), 0) as return_box,
                COALESCE(SUM(CASE WHEN orders.shipping_status != 'return' THEN orders.total_pv ELSE 0 END), 0) as total_pv,
                COALESCE(SUM(CASE WHEN orders.shipping_status = 'terkirim' THEN orders.total_pv ELSE 0 END), 0) as delivered_pv,
                COALESCE(SUM(CASE WHEN orders.shipping_status NOT IN ('terkirim', 'return') THEN orders.total_pv ELSE 0 END), 0) as in_process_pv,
                COALESCE(SUM(CASE WHEN orders.shipping_status = 'return' THEN orders.total_pv ELSE 0 END), 0) as return_pv,
                COALESCE(SUM(CASE WHEN orders.shipping_status != 'return' THEN orders.gross_revenue ELSE 0 END), 0) as total_revenue,
                COALESCE(SUM(orders.gross_profit), 0) as total_gross_profit,
                SUM(CASE WHEN UPPER(COALESCE(pm_stat.code, '')) = 'COD' THEN 1 ELSE 0 END) as cod_count
            ")
            ->first();

        $totalOrders = (int) ($statsRow?->total_orders ?? 0);
        $totalBox = round((float) ($statsRow?->total_box ?? 0), 2);
        $deliveredBox = round((float) ($statsRow?->delivered_box ?? 0), 2);
        $inProcessBox = round((float) ($statsRow?->in_process_box ?? 0), 2);
        $returnBox = round((float) ($statsRow?->return_box ?? 0), 2);
        $totalBoxAll = round($deliveredBox + $inProcessBox + $returnBox, 2);
        $totalPv = (int) ($statsRow?->total_pv ?? 0);
        $deliveredPv = (int) ($statsRow?->delivered_pv ?? 0);
        $inProcessPv = (int) ($statsRow?->in_process_pv ?? 0);
        $returnPv = (int) ($statsRow?->return_pv ?? 0);
        $totalRevenue = round((float) ($statsRow?->total_revenue ?? 0), 2);
        $totalGrossProfit = round((float) ($statsRow?->total_gross_profit ?? 0), 2);

        $statusCounts = [
            'terkirim' => (int) ($statsRow?->delivered_count ?? 0),
            'dalam_proses' => (int) ($statsRow?->in_process_count ?? 0),
            'proses_cair' => (int) ($statsRow?->proses_cair_count ?? 0),
            'return' => (int) ($statsRow?->return_count ?? 0),
            'bermasalah' => (int) ($statsRow?->bermasalah_count ?? 0),
        ];

        $deliveredCount = $statusCounts['terkirim'];
        $returnCount = $statusCounts['return'];
        $codCount = (int) ($statsRow?->cod_count ?? 0);

        $jdStatsQuery = clone $baseQuery;
        $this->applyJdExistsScope($jdStatsQuery);
        $jdStatsAgg = $jdStatsQuery->selectRaw("
            SUM(CASE WHEN orders.jd_payout_status = 'sudah_tf' THEN 1 ELSE 0 END) as disbursed_count,
            COALESCE(SUM(CASE WHEN orders.jd_payout_status = 'sudah_tf' THEN orders.gross_profit ELSE 0 END), 0) as disbursed_profit,
            SUM(CASE WHEN orders.shipping_status = 'terkirim' AND orders.jd_payout_status != 'sudah_tf' THEN 1 ELSE 0 END) as ready_count
        ")->first();

        return [
            'totalOrders' => $totalOrders,
            'totalBox' => $totalBox,
            'deliveredBox' => $deliveredBox,
            'inProcessBox' => $inProcessBox,
            'returnBox' => $returnBox,
            'totalBoxAll' => $totalBoxAll,
            'totalPv' => $totalPv,
            'deliveredPv' => $deliveredPv,
            'inProcessPv' => $inProcessPv,
            'returnPv' => $returnPv,
            'totalRevenue' => $totalRevenue,
            'totalGrossProfit' => $totalGrossProfit,
            'avgOrderValue' => $totalOrders > 0 ? round($totalRevenue / $totalOrders, 2) : 0,
            'avgBoxPerOrder' => $totalOrders > 0 ? round($totalBox / $totalOrders, 1) : 0,
            'profitMargin' => $totalRevenue > 0 ? round(($totalGrossProfit / $totalRevenue) * 100, 1) : 0,
            'statusCounts' => $statusCounts,
            'deliveredCount' => $deliveredCount,
            'inProcessCount' => $statusCounts['dalam_proses'],
            'allInProcessCount' => $statusCounts['dalam_proses'] + $statusCounts['proses_cair'] + $statusCounts['bermasalah'],
            'returnCount' => $returnCount,
            'deliverySuccessRate' => $totalOrders > 0 ? round(($deliveredCount / $totalOrders) * 100, 1) : 0,
            'returnRate' => $totalOrders > 0 ? round(($returnCount / $totalOrders) * 100, 1) : 0,
            'codCount' => $codCount,
            'transferCount' => $totalOrders - $codCount,
            'codPercent' => $totalOrders > 0 ? round(($codCount / $totalOrders) * 100, 1) : 0,
            'jdDisbursedCount' => (int) ($jdStatsAgg?->disbursed_count ?? 0),
            'jdDisbursedProfit' => round((float) ($jdStatsAgg?->disbursed_profit ?? 0), 2),
            'jdReadyCount' => (int) ($jdStatsAgg?->ready_count ?? 0),
        ];
    }

    /**
     * Build deferred chart payloads directly from SQL rollups.
     *
     * @return array<string, mixed>
     */
    public function getChartData(Builder $baseQuery, ?Collection $dailyTrendRows = null): array
    {
        $dailyTrendRows ??= $this->getDailyRollupRows($baseQuery);
        $dailyTrendAsc = $dailyTrendRows->sortBy(fn ($r) => is_string($r->d) ? $r->d : $r->d?->format('Y-m-d'))->values();

        $statusAgg = (clone $baseQuery)
            ->selectRaw("
                SUM(CASE WHEN shipping_status = 'terkirim' THEN 1 ELSE 0 END) as delivered_count,
                SUM(CASE WHEN shipping_status = 'dalam_proses' THEN 1 ELSE 0 END) as in_process_count,
                SUM(CASE WHEN shipping_status = 'proses_cair' THEN 1 ELSE 0 END) as proses_cair_count,
                SUM(CASE WHEN shipping_status = 'return' THEN 1 ELSE 0 END) as return_count,
                SUM(CASE WHEN shipping_status = 'bermasalah' THEN 1 ELSE 0 END) as bermasalah_count
            ")
            ->first();

        $courierBreakdownRows = (clone $baseQuery)
            ->leftJoin('couriers as c_stat', 'orders.courier_id', '=', 'c_stat.id')
            ->selectRaw("UPPER(COALESCE(c_stat.code, 'LAINNYA')) as courier_code, COUNT(*) as orders_count")
            ->groupByRaw("UPPER(COALESCE(c_stat.code, 'LAINNYA'))")
            ->get();

        return [
            'dates' => $dailyTrendAsc->map(function ($r) {
                $d = is_string($r->d) ? \Carbon\Carbon::parse($r->d) : $r->d;

                return $d ? $d->format('d M') : '';
            })->values()->toArray(),
            'dailyRevenue' => $dailyTrendAsc->map(fn ($r) => (float) $r->daily_revenue)->values()->toArray(),
            'dailyOrdersCount' => $dailyTrendAsc->map(fn ($r) => (int) $r->orders_count)->values()->toArray(),
            'dailyBoxes' => $dailyTrendAsc->map(fn ($r) => round((float) ($r->daily_boxes ?? 0), 2))->values()->toArray(),
            'dailyProfit' => $dailyTrendAsc->map(fn ($r) => (float) $r->daily_profit)->values()->toArray(),
            'statusBreakdown' => [
                'labels' => ['Terkirim', 'Dalam Proses', 'Proses Cair', 'Return', 'Bermasalah'],
                'data' => [
                    (int) ($statusAgg?->delivered_count ?? 0),
                    (int) ($statusAgg?->in_process_count ?? 0),
                    (int) ($statusAgg?->proses_cair_count ?? 0),
                    (int) ($statusAgg?->return_count ?? 0),
                    (int) ($statusAgg?->bermasalah_count ?? 0),
                ],
            ],
            'courierBreakdown' => [
                'labels' => $courierBreakdownRows->pluck('courier_code')->values()->toArray(),
                'data' => $courierBreakdownRows->pluck('orders_count')->map(fn ($n) => (int) $n)->values()->toArray(),
            ],
        ];
    }

    /**
     * @return Collection<string, bool>
     */
    public function getJdPairSet(?int $teamId): Collection
    {
        return TeamUser::where('is_active', true)
            ->where('is_junior_dealer', true)
            ->where('team_role', '!=', 'leader')
            ->when($teamId === -1, fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->when($teamId !== null && $teamId > 0, fn (Builder $q) => $q->where('team_id', $teamId))
            ->get(['team_id', 'user_id'])
            ->mapWithKeys(fn ($tu) => ["{$tu->team_id}_{$tu->user_id}" => true]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getCatalogDropdowns(): array
    {
        return [
            'couriers' => Courier::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'paymentMethods' => PaymentMethod::all(['id', 'code', 'name', 'fee_percent', 'tax_on_fee_percent']),
            'bundles' => ProductBundle::where('is_active', true)->orderBy('id')->get([
                'id', 'code', 'name', 'selling_price', 'entry_dealer_cogs',
                'junior_dealer_cogs', 'total_box', 'pv', 'default_promo_cost',
            ]),
        ];
    }

    protected function applyPayoutStatusFilter(Builder $query, string $pStatus): void
    {
        if ($pStatus === 'sudah_tf') {
            $this->applyJdExistsScope($query);
            $query->where('jd_payout_status', 'sudah_tf');
        } elseif ($pStatus === 'siap_cair') {
            $this->applyJdExistsScope($query);
            $query->where('shipping_status', 'terkirim')->where('jd_payout_status', '!=', 'sudah_tf');
        } elseif ($pStatus === 'belum_sampai') {
            $this->applyJdExistsScope($query);
            $query->where('shipping_status', '!=', 'terkirim')->where('jd_payout_status', '!=', 'sudah_tf');
        } elseif ($pStatus === 'non_jd') {
            $this->applyJdExistsScope($query, negate: true);
        } elseif ($pStatus === 'cod_matched') {
            $query->where('reconciliation_status', 'matched');
        }
    }

    protected function applyJdExistsScope(Builder $query, bool $negate = false): void
    {
        $method = $negate ? 'whereNotExists' : 'whereExists';
        $query->{$method}(function ($sub) {
            $sub->selectRaw('1')
                ->from('team_user')
                ->whereColumn('team_user.team_id', 'orders.team_id')
                ->whereColumn('team_user.user_id', 'orders.advertiser_user_id')
                ->where('team_user.is_active', true)
                ->where('team_user.is_junior_dealer', true)
                ->where('team_user.team_role', '!=', 'leader');
        });
    }

    protected function decorateOrderRow(Order $order, Collection $jdPairSet): Order
    {
        $isJd = $order->advertiser_user_id
            && $jdPairSet->has("{$order->team_id}_{$order->advertiser_user_id}");

        $order->setAttribute('tracking_url', $order->tracking_url);
        $order->setAttribute('advertiser_is_jd', $isJd);
        $order->setAttribute('product_bundle_id', $order->items->first()?->product_bundle_id);

        return $order;
    }
}

