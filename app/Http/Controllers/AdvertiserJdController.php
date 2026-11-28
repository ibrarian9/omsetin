<?php

namespace App\Http\Controllers;

use App\Concerns\TeamScope;
use App\Models\AdDailyMetric;
use App\Models\JdPayoutRequest;
use App\Models\Order;
use App\Models\Team;
use App\Models\TeamUser;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdvertiserJdController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $selectedTeamId = $this->resolveScopedTeamId($request, $request->query('team_id'));

        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());
        $selectedAdvertiserId = $request->query('advertiser_id') ? (int) $request->query('advertiser_id') : null;
        $shippingStatus = $request->query('shipping_status', '');
        $payoutStatus = $request->query('payout_status', '');

        $teams = $user->canAccessAllTeams()
            ? Team::where('is_active', true)->with('activeMembers')->get()
            : Team::whereIn('id', $user->activeTeamIds())->where('is_active', true)->with('activeMembers')->get();

        $scopedTeams = match (true) {
            $selectedTeamId === -1 => collect(),
            $selectedTeamId !== null => $teams->where('id', $selectedTeamId)->values(),
            default => $teams,
        };

        // Build directory for non-leader team advertisers: includes both JD (modal sendiri) & Advertiser biasa (modal tim).
        // Ketua Tim (leader) excluded from this menu.
        $jdPairSet = [];
        $advertisersMeta = $scopedTeams->flatMap(function ($team) use (&$jdPairSet) {
            return $team->activeMembers
                ->filter(fn ($u) => ($u->pivot->is_advertiser || $u->pivot->team_role === 'advertiser')
                    && $u->pivot->team_role !== 'leader'
                    && (int) $u->id !== (int) $team->leader_user_id)
                ->map(function ($u) use ($team, &$jdPairSet) {
                    $isJd = (bool) ($u->pivot->is_junior_dealer ?? false);
                    if ($isJd) {
                        $jdPairSet["{$team->id}_{$u->id}"] = true;
                    }

                    return [
                        'id' => (int) $u->id,
                        'name' => $u->name,
                        'cs_code' => $u->cs_code ?? '-',
                        'team_role' => $u->pivot->team_role,
                        'is_leader' => false,
                        'is_junior_dealer' => $isJd,
                        'role_type_label' => $isJd ? 'JD (Modal Sendiri)' : 'Advertiser (Modal Tim)',
                        'cogs_tier' => $isJd ? 'junior_dealer' : 'entry_dealer',
                        'handling_mode' => $u->pivot->handling_mode ?? 'shared_cs',
                        'is_cs' => (bool) $u->pivot->is_cs,
                    ];
                });
        })->unique('id')->values();

        $monitorUserIds = $advertisersMeta->pluck('id')->all();
        $jdUserIds = $advertisersMeta->where('is_junior_dealer', true)->pluck('id')->all();
        $isOrderJd = fn ($o) => $o->advertiser_user_id && isset($jdPairSet["{$o->team_id}_{$o->advertiser_user_id}"]);

        // Fetch Ad Spend metrics for non-leader Advertisers & JDs (narrow columns)
        $adQuery = AdDailyMetric::withoutGlobalScopes()
            ->when($selectedTeamId === -1, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($selectedTeamId !== null && $selectedTeamId > 0, fn ($q) => $q->where('team_id', $selectedTeamId))
            ->when(!empty($monitorUserIds), fn ($q) => $q->whereIn('advertiser_user_id', $monitorUserIds), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('metric_date', [$startDate, $endDate]));
        $allAds = $adQuery->get(['id', 'advertiser_user_id', 'spend_before_tax', 'tax_amount', 'total_spend_with_tax', 'total_chats']);
        $adsByAdv = $allAds->groupBy(fn ($m) => (int) ($m->advertiser_user_id ?: 0));

        // Base filter scope WITHOUT eager loading relations (used for fast lean stats & paginated query below)
        $scopedOrdersBase = Order::withoutGlobalScope(TeamScope::class)
            ->when($selectedTeamId === -1, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($selectedTeamId !== null && $selectedTeamId > 0, fn ($q) => $q->where('team_id', $selectedTeamId))
            ->when(!empty($monitorUserIds), fn ($q) => $q->whereIn('advertiser_user_id', $monitorUserIds), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('order_date', [$startDate, $endDate]));

        // Lean columns ONLY (zero relations) for per-advertiser summary cards
        $allPeriodOrders = (clone $scopedOrdersBase)->get([
            'id', 'team_id', 'advertiser_user_id', 'shipping_status', 'jd_payout_status',
            'total_box', 'gross_revenue', 'cogs_total', 'gross_profit',
        ]);
        $ordersByAdv = $allPeriodOrders->groupBy(fn ($o) => (int) ($o->advertiser_user_id ?: 0));

        $advIdsInData = $advertisersMeta->pluck('id')->values();
        $fallbackUsers = User::whereIn('id', $advIdsInData)->get(['id', 'name', 'cs_code'])->keyBy('id');

        $advertiserSummaries = $advIdsInData->map(function ($advId) use ($advertisersMeta, $fallbackUsers, $adsByAdv, $ordersByAdv) {
            $meta = $advertisersMeta->firstWhere('id', (int) $advId);
            $userModel = $fallbackUsers->get((int) $advId);
            $isJd = (bool) ($meta['is_junior_dealer'] ?? false);

            $advAds = $adsByAdv->get((int) $advId, collect());
            $advOrders = $ordersByAdv->get((int) $advId, collect());

            $spendBeforeTax = (float) $advAds->sum('spend_before_tax');
            $taxAmount = (float) $advAds->sum('tax_amount');
            $adSpend = (float) $advAds->sum('total_spend_with_tax');
            $chats = (int) $advAds->sum('total_chats');
            $cpl = $chats > 0 ? round($adSpend / $chats, 2) : 0.00;

            $validOrders = $advOrders->where('shipping_status', '!=', 'return');
            $deliveredOrders = $advOrders->where('shipping_status', 'terkirim');
            $inProcessOrders = $advOrders->whereIn('shipping_status', ['dalam_proses', 'proses_cair', 'bermasalah']);
            $returnOrders = $advOrders->where('shipping_status', 'return');

            $totalOrdersCount = $advOrders->count();
            $deliveredCount = $deliveredOrders->count();
            $deliveredRate = $totalOrdersCount > 0 ? round(($deliveredCount / $totalOrdersCount) * 100, 1) : 0.0;

            $grossRevenue = (float) $validOrders->sum('gross_revenue');
            $cogsTotal = (float) $validOrders->sum('cogs_total');
            $grossProfit = (float) $advOrders->sum('gross_profit');
            $netProfit = round($grossProfit - $adSpend, 2);
            $roas = $adSpend > 0 ? round($grossRevenue / $adSpend, 2) : 0.0;

            $deliveredProfit = (float) $deliveredOrders->sum('gross_profit');

            // ONLY Junior Dealer (JD) orders can be marked cair / transferred
            $siapCair = $isJd ? $deliveredOrders->where('jd_payout_status', '!=', 'sudah_tf') : collect();
            $sudahTf = $isJd ? $advOrders->where('jd_payout_status', 'sudah_tf') : collect();

            return [
                'advertiser_id' => (int) $advId,
                'name' => $meta['name'] ?? ($userModel?->name ?? "Advertiser #{$advId}"),
                'cs_code' => $meta['cs_code'] ?? ($userModel?->cs_code ?? '-'),
                'team_role' => $meta['team_role'] ?? 'advertiser',
                'is_leader' => false,
                'is_junior_dealer' => $isJd,
                'role_type_label' => $isJd ? 'JD (Modal Sendiri)' : 'Advertiser (Modal Tim)',
                'cogs_tier' => $isJd ? 'junior_dealer' : 'entry_dealer',
                'handling_mode' => $meta['handling_mode'] ?? 'shared_cs',
                'ad_spend_before_tax' => round($spendBeforeTax, 2),
                'ad_tax_amount' => round($taxAmount, 2),
                'ad_spend' => round($adSpend, 2),
                'total_chats' => $chats,
                'cpl' => $cpl,
                'total_orders' => $totalOrdersCount,
                'total_box' => round((float) $validOrders->sum('total_box'), 2),
                'delivered_orders' => $deliveredCount,
                'in_process_orders' => $inProcessOrders->count(),
                'return_orders' => $returnOrders->count(),
                'delivered_rate' => $deliveredRate,
                'gross_revenue' => round($grossRevenue, 2),
                'cogs_total' => round($cogsTotal, 2),
                'gross_profit' => round($grossProfit, 2),
                'net_profit' => $netProfit,
                'roas' => $roas,
                'delivered_profit' => round($deliveredProfit, 2),
                'siap_cair_count' => $siapCair->count(),
                'siap_cair_profit' => round((float) $siapCair->sum('gross_profit'), 2),
                'siap_cair_order_ids' => $siapCair->pluck('id')->values()->all(),
                'sudah_tf_count' => $sudahTf->count(),
                'sudah_tf_profit' => round((float) $sudahTf->sum('gross_profit'), 2),
                'net_delivered_after_ads' => round($deliveredProfit - $adSpend, 2),
            ];
        })->sortByDesc(fn ($row) => ($row['is_junior_dealer'] ? 1000000000000 : 0) + $row['gross_revenue'])->values();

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

        $filteredScope = (clone $scopedOrdersBase)
            ->when($selectedAdvertiserId, fn ($q) => $q->where('advertiser_user_id', $selectedAdvertiserId))
            ->when($shippingStatus !== '', fn ($q) => $q->where('shipping_status', $shippingStatus))
            ->when($payoutStatus !== '', function ($q) use ($payoutStatus, $applyJdExistsScope) {
                if ($payoutStatus === 'non_jd') {
                    $q->whereNotExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('team_user')
                            ->whereColumn('team_user.team_id', 'orders.team_id')
                            ->whereColumn('team_user.user_id', 'orders.advertiser_user_id')
                            ->where('team_user.is_active', true)
                            ->where('team_user.is_junior_dealer', true)
                            ->where('team_user.team_role', '!=', 'leader');
                    });
                } elseif ($payoutStatus === 'belum_sampai') {
                    $applyJdExistsScope($q);
                    $q->where('shipping_status', '!=', 'terkirim')->where('jd_payout_status', '!=', 'sudah_tf');
                } elseif ($payoutStatus === 'siap_cair') {
                    $applyJdExistsScope($q);
                    $q->where('shipping_status', 'terkirim')->where('jd_payout_status', '!=', 'sudah_tf');
                } elseif ($payoutStatus === 'sudah_tf') {
                    $applyJdExistsScope($q);
                    $q->where('jd_payout_status', 'sudah_tf');
                }
            });

        // Single lean query for filtered KPIs (NO duplicate relation eager loading!)
        $filteredStatsOrders = (clone $filteredScope)->get([
            'id', 'team_id', 'advertiser_user_id', 'shipping_status', 'jd_payout_status',
            'total_box', 'gross_revenue', 'gross_profit',
        ]);
        $filteredAdSpend = (float) ($selectedAdvertiserId ? $adsByAdv->get($selectedAdvertiserId, collect()) : $allAds)->sum('total_spend_with_tax');
        $filteredChats = (int) ($selectedAdvertiserId ? $adsByAdv->get($selectedAdvertiserId, collect()) : $allAds)->sum('total_chats');

        $filteredValidOrders = $filteredStatsOrders->where('shipping_status', '!=', 'return');
        $filteredGrossRevenue = (float) $filteredValidOrders->sum('gross_revenue');
        $filteredGrossProfit = (float) $filteredStatsOrders->sum('gross_profit');
        $filteredDelivered = $filteredStatsOrders->where('shipping_status', 'terkirim');

        $siapCairOrders = $filteredDelivered->filter($isOrderJd)->where('jd_payout_status', '!=', 'sudah_tf');
        $sudahTfOrders = $filteredStatsOrders->filter($isOrderJd)->where('jd_payout_status', 'sudah_tf');
        $siapCairProfit = round((float) $siapCairOrders->sum('gross_profit'), 2);
        $sudahTfProfit = round((float) $sudahTfOrders->sum('gross_profit'), 2);

        $summary = [
            'totalOrders' => $filteredStatsOrders->count(),
            'totalBox' => round((float) $filteredValidOrders->sum('total_box'), 2),
            'deliveredCount' => $filteredDelivered->count(),
            'inProcessCount' => $filteredStatsOrders->whereIn('shipping_status', ['dalam_proses', 'proses_cair', 'bermasalah'])->count(),
            'returnCount' => $filteredStatsOrders->where('shipping_status', 'return')->count(),
            'grossRevenue' => round($filteredGrossRevenue, 2),
            'adSpend' => round($filteredAdSpend, 2),
            'totalChats' => $filteredChats,
            'avgCpl' => $filteredChats > 0 ? round($filteredAdSpend / $filteredChats, 2) : 0.0,
            'roas' => $filteredAdSpend > 0 ? round($filteredGrossRevenue / $filteredAdSpend, 2) : 0.0,
            'grossProfit' => round($filteredGrossProfit, 2),
            'netProfit' => round($filteredGrossProfit - $filteredAdSpend, 2),
            'deliveredProfit' => round((float) $filteredDelivered->sum('gross_profit'), 2),
            'siapCairCount' => $siapCairOrders->count(),
            'siapCairProfit' => $siapCairProfit,
            'sudahTfCount' => $sudahTfOrders->count(),
            'sudahTfProfit' => $sudahTfProfit,
        ];

        $perPage = $this->resolvePerPage($request);
        $orders = (clone $filteredScope)
            ->with([
                'customer:id,name,phone_normalized',
                'cs:id,name,cs_code',
                'advertiser:id,name,cs_code',
                'courier:id,code,name,tracking_url_template',
                'paymentMethod:id,code,name',
                'items:id,order_id,item_label,qty,box_qty',
                'jdPayoutRequest:id,request_code,status',
                'jdTransferredBy:id,name',
            ])
            ->latest('order_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();
        $orders->getCollection()->transform(function ($o) use ($isOrderJd) {
            $o->setAttribute('tracking_url', $o->tracking_url);
            $o->setAttribute('item_label', $o->items->first()?->item_label ?? 'Paket Order');
            $o->setAttribute('advertiser_is_jd', $isOrderJd($o));
            return $o;
        });

        // Fetch transfer / disbursement log history strictly for Junior Dealers (JD)
        $payoutLogs = JdPayoutRequest::withoutGlobalScopes()
            ->with([
                'advertiser:id,name,cs_code',
                'transferredBy:id,name',
                'team:id,name,code',
                'orders:id,order_number,order_date,gross_revenue,gross_profit,shipping_status,jd_payout_status,jd_payout_request_id',
            ])
            ->where('status', 'transferred')
            ->when($selectedTeamId === -1, fn ($q) => $q->whereRaw('1 = 0'))
            ->when($selectedTeamId !== null && $selectedTeamId > 0, fn ($q) => $q->where('team_id', $selectedTeamId))
            ->when(!empty($jdUserIds), fn ($q) => $q->whereIn('advertiser_user_id', $jdUserIds), fn ($q) => $q->whereRaw('1 = 0'))
            ->when($selectedAdvertiserId, fn ($q) => $q->where('advertiser_user_id', $selectedAdvertiserId))
            ->latest('transferred_at')
            ->latest('id')
            ->limit(100)
            ->get();

        return Inertia::render('AdvertiserJd/Index', [
            'summary' => $summary,
            'advertiserSummaries' => $advertiserSummaries,
            'orders' => $orders,
            'payoutLogs' => $payoutLogs,
            'teams' => $teams->map(fn ($t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name]),
            'advertisers' => $advertisersMeta,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'team_id' => $selectedTeamId !== null && $selectedTeamId > 0 ? $selectedTeamId : null,
                'advertiser_id' => $selectedAdvertiserId ?: '',
                'shipping_status' => $shippingStatus,
                'payout_status' => $payoutStatus,
                'per_page' => $perPage,
            ],
            'permissions' => [
                'canManagePayouts' => $this->canManagePayouts($user, $selectedTeamId),
                'canManageOrders' => $user->canManageTeamData($selectedTeamId),
                'currentUserId' => $user->id,
            ],
        ]);
    }

    /**
     * Langsung catat pencairan dana JD (Sudah Dicairkan / TF) per order atau batch order tanpa alur Minta Cair.
     * Hanya berlaku untuk order anggota bertipe Junior Dealer (JD / is_junior_dealer = true) yang paketnya sudah Terkirim.
     * Advertiser biasa (modal tim) dan Dealer tidak dapat dicairkan.
     */
    public function markTransferred(Request $request): RedirectResponse
    {
        if (!$this->canManagePayouts($request->user())) {
            abort(403, 'Hanya Owner, Akuntansi, Finance tim, atau Dealer yang dapat menandai pencairan dana (Sudah TF).');
        }

        $validated = $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'exists:orders,id',
            'transfer_reference' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
        ]);

        $transferredCount = 0;

        DB::transaction(function () use ($validated, $request, &$transferredCount) {
            $lockedOrders = Order::withoutGlobalScope(TeamScope::class)
                ->whereIn('id', $validated['order_ids'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($lockedOrders->isEmpty()) {
                throw ValidationException::withMessages([
                    'order_ids' => 'Order yang dipilih tidak ditemukan.',
                ]);
            }

            if (!$request->user()->canAccessAllTeams()) {
                foreach ($lockedOrders->pluck('team_id')->filter()->unique() as $ordTeamId) {
                    if (!$this->canManagePayouts($request->user(), (int) $ordTeamId)) {
                        abort(403, 'Anda hanya dapat mencairkan dana JD untuk tim Anda sendiri.');
                    }
                }
            }

            $this->ensureAllOrdersDelivered($lockedOrders);

            $ordersToTransfer = $lockedOrders->where('jd_payout_status', '!=', 'sudah_tf')->values();
            if ($ordersToTransfer->isEmpty()) {
                throw ValidationException::withMessages([
                    'order_ids' => 'Semua order yang dipilih sudah ditandai Sudah Dicairkan sebelumnya.',
                ]);
            }

            $transferredCount = $ordersToTransfer->count();
            $now = now();
            $userId = $request->user()->id;
            $ref = isset($validated['transfer_reference']) && trim($validated['transfer_reference']) !== ''
                ? trim($validated['transfer_reference'])
                : null;
            $notes = isset($validated['notes']) && trim($validated['notes']) !== ''
                ? trim($validated['notes'])
                : 'Dicatat cair (konfirmasi WhatsApp)';

            $grouped = $ordersToTransfer->groupBy(fn ($o) => "{$o->team_id}_{$o->advertiser_user_id}");
            $prefix = 'CAIR-' . $now->format('Ymd') . '-';

            $latestCode = JdPayoutRequest::withoutGlobalScopes()
                ->where('request_code', 'like', $prefix . '%')
                ->orderByDesc('request_code')
                ->lockForUpdate()
                ->value('request_code');

            $seq = 1;
            if ($latestCode && preg_match('/-(\d+)$/', (string) $latestCode, $m)) {
                $seq = ((int) $m[1]) + 1;
            }

            foreach ($grouped as $groupOrders) {
                $firstOrder = $groupOrders->first();
                $periodStart = $groupOrders->min('order_date');
                $periodEnd = $groupOrders->max('order_date');
                $grossProfitAmount = round((float) $groupOrders->sum('gross_profit'), 2);

                $adSpendRef = (float) AdDailyMetric::withoutGlobalScopes()
                    ->where('team_id', $firstOrder->team_id)
                    ->where('advertiser_user_id', $firstOrder->advertiser_user_id)
                    ->whereBetween('metric_date', [$periodStart, $periodEnd])
                    ->sum('total_spend_with_tax');

                do {
                    $code = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
                    $seq++;
                } while (JdPayoutRequest::withoutGlobalScopes()->where('request_code', $code)->exists());

                $payoutLog = JdPayoutRequest::create([
                    'request_code' => $code,
                    'team_id' => $firstOrder->team_id,
                    'advertiser_user_id' => $firstOrder->advertiser_user_id,
                    'requested_by_user_id' => $userId,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'orders_count' => $groupOrders->count(),
                    'gross_profit_amount' => $grossProfitAmount,
                    'ad_spend_reference' => round($adSpendRef, 2),
                    'requested_amount' => max(0.0, $grossProfitAmount),
                    'notes' => $notes,
                    'status' => 'transferred',
                    'approved_ready_by_user_id' => $userId,
                    'approved_ready_at' => $now,
                    'transferred_by_user_id' => $userId,
                    'transferred_at' => $now,
                    'transfer_reference' => $ref,
                ]);

                foreach ($groupOrders as $order) {
                    $order->update([
                        'jd_payout_status' => 'sudah_tf',
                        'jd_payout_request_id' => $payoutLog->id,
                        'jd_eligible_at' => $order->jd_eligible_at ?? $now,
                        'jd_eligible_by_user_id' => $order->jd_eligible_by_user_id ?? $userId,
                        'jd_transferred_at' => $now,
                        'jd_transferred_by_user_id' => $userId,
                        'jd_transfer_reference' => $ref ?: $order->jd_transfer_reference,
                    ]);
                }

                app(ActivityLogger::class)->log(
                    'finance',
                    'jd_payout_transferred',
                    "Mencatat pencairan JD {$code} untuk {$groupOrders->count()} order (Rp " . number_format($grossProfitAmount, 0, ',', '.') . ")",
                    [
                        'team_id' => (int) $firstOrder->team_id,
                        'subject' => $payoutLog,
                        'subject_label' => $code,
                        'after' => [
                            'request_code' => $code,
                            'orders_count' => $groupOrders->count(),
                            'gross_profit_amount' => $grossProfitAmount,
                            'transfer_reference' => $ref,
                        ],
                        'request' => $request,
                    ]
                );
            }
        });

        return back()->with('success', $transferredCount . ' order JD berhasil dicatat Sudah Dicairkan (TF).');
    }

    protected function canManagePayouts(User $user, ?int $teamId = null): bool
    {
        if ($user->isOwner() || $user->isAccounting()) {
            return true;
        }

        $query = TeamUser::where('user_id', $user->id)
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('team_role', 'leader')
                    ->orWhere('team_role', 'finance')
                    ->orWhere('is_finance', true);
            });

        if ($teamId !== null) {
            $query->where('team_id', $teamId);
        }

        return $query->exists();
    }

    protected function ensureAllOrdersDelivered($orders): void
    {
        // Hanya anggota bertipe Junior Dealer (JD / is_junior_dealer = true) yang bisa dicairkan;
        // Advertiser biasa (modal tim) & Dealer ditolak.
        $teamIds = $orders->pluck('team_id')->filter()->unique()->values();
        $jdKeys = TeamUser::whereIn('team_id', $teamIds)
            ->where('is_active', true)
            ->where('is_junior_dealer', true)
            ->where('team_role', '!=', 'leader')
            ->get(['team_id', 'user_id'])
            ->map(fn ($tu) => "{$tu->team_id}_{$tu->user_id}")
            ->flip();

        $nonJd = $orders->filter(function ($o) use ($jdKeys) {
            if (!$o->advertiser_user_id) {
                return true;
            }
            if ($o->cogs_tier === 'entry_dealer') {
                return true;
            }
            return !$jdKeys->has("{$o->team_id}_{$o->advertiser_user_id}");
        });

        if ($nonJd->isNotEmpty()) {
            $sampleList = $nonJd->take(3)->pluck('order_number')->implode(', ');
            throw ValidationException::withMessages([
                'order_ids' => "Order {$sampleList} milik Advertiser Modal Tim / Dealer, bukan Junior Dealer. Hanya order JD yang dapat dicairkan.",
            ]);
        }

        $notDelivered = $orders->where('shipping_status', '!=', 'terkirim');
        if ($notDelivered->isNotEmpty()) {
            $sampleList = $notDelivered->take(3)->pluck('order_number')->implode(', ');
            throw ValidationException::withMessages([
                'order_ids' => "Order {$sampleList} belum berstatus Terkirim (paket belum sampai). Hanya order dengan paket sudah sampai yang bisa dicatat cair / TF.",
            ]);
        }
    }
}
