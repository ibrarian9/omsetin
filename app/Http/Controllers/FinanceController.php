<?php

namespace App\Http\Controllers;

use App\Concerns\TeamScope;
use App\Models\BonusShipment;
use App\Models\Order;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FinanceController extends Controller
{
    public function codReconciliation(Request $request): Response
    {
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request);

        $status = $request->query('status', 'unreconciled');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $permissions = $user->teamPermissionProfile($teamId);
        // Default advertiser filter:
        // - Adv, JD, atau Dealer/Ketua Tim -> default filter ke akun sendiri yang sedang login
        // - CS (serta Finance, Akuntansi, Owner) -> tampil semua ('all')
        $shouldDefaultToSelf = false;
        if (!$permissions['is_manager'] && !$user->canAccessAllTeams()) {
            $shouldDefaultToSelf = (bool) ($permissions['is_advertiser'] || $permissions['is_junior_dealer']);
        } elseif ($permissions['team_role'] === 'leader') {
            $shouldDefaultToSelf = true;
        }

        if ($request->query->has('advertiser_id')) {
            $rawAdv = trim((string) $request->query('advertiser_id', 'all'));
            $advertiserFilter = ($rawAdv === '' || $rawAdv === 'all') ? 'all' : (string) ((int) $rawAdv);
        } else {
            $advertiserFilter = $shouldDefaultToSelf ? (string) $user->id : 'all';
        }

        $csFilter = $request->filled('cs_id') ? (string) ((int) $request->query('cs_id')) : '';

        $baseQuery = Order::withoutGlobalScope(TeamScope::class)
            ->whereHas('paymentMethod', fn ($q) => $q->where('requires_payout_reconciliation', true))
            ->where('shipping_status', '!=', 'return');

        if ($teamId === -1) {
            $baseQuery->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $baseQuery->where('team_id', $teamId);
        }

        if ($advertiserFilter !== 'all') {
            $baseQuery->where('advertiser_user_id', (int) $advertiserFilter);
        }

        if ($csFilter !== '') {
            $baseQuery->where('cs_user_id', (int) $csFilter);
        }

        if ($startDate && $endDate) {
            $baseQuery->whereBetween('order_date', [$startDate, $endDate]);
        }

        $query = (clone $baseQuery)
            ->with(['customer', 'courier', 'paymentMethod', 'team', 'advertiser:id,name,cs_code', 'cs:id,name,cs_code']);

        if ($status !== 'all') {
            $query->where('reconciliation_status', $status);
        }

        $perPage = $this->resolvePerPage($request);
        $allowedSorts = ['order_date', 'gross_revenue', 'pending_payout_amount', 'shipping_status', 'reconciliation_status'];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true)
            ? (string) $request->query('sort_by')
            : 'order_date';
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $orders = $query->orderBy($sortBy, $sortDir)
            ->orderBy('id', $sortBy === 'order_date' ? $sortDir : 'desc')
            ->paginate($perPage)
            ->withQueryString();

        // SQL aggregation by reconciliation_status & courier (eliminates hydrating full COD order collection)
        $statusAgg = (clone $baseQuery)
            ->groupBy('reconciliation_status')
            ->selectRaw('
                reconciliation_status,
                COUNT(*) as cnt,
                COALESCE(SUM(pending_payout_amount), 0) as sum_payout,
                COALESCE(SUM(gross_revenue), 0) as sum_revenue,
                COALESCE(SUM(payment_fee_amount), 0) as sum_cod_fee,
                COALESCE(SUM(shipping_cost), 0) as sum_shipping
            ')
            ->get()
            ->keyBy('reconciliation_status');

        $totalUnreconciled = (float) ($statusAgg->get('unreconciled')?->sum_payout ?? 0);
        $totalMatched = (float) ($statusAgg->get('matched')?->sum_payout ?? 0);
        $totalDiscrepancy = (float) ($statusAgg->get('discrepancy')?->sum_payout ?? 0);
        $totalExpectedPayout = $totalUnreconciled + $totalMatched + $totalDiscrepancy;
        $totalGrossRevenue = (float) $statusAgg->sum('sum_revenue');
        $totalCodFee = (float) $statusAgg->sum('sum_cod_fee');
        $totalShippingCost = (float) $statusAgg->sum('sum_shipping');
        $totalCodOrdersCount = (int) $statusAgg->sum('cnt');

        $statusCounts = [
            'unreconciled' => (int) ($statusAgg->get('unreconciled')?->cnt ?? 0),
            'matched' => (int) ($statusAgg->get('matched')?->cnt ?? 0),
            'discrepancy' => (int) ($statusAgg->get('discrepancy')?->cnt ?? 0),
        ];

        $courierBreakdown = (clone $baseQuery)
            ->leftJoin('couriers as cr', 'orders.courier_id', '=', 'cr.id')
            ->groupByRaw("UPPER(COALESCE(cr.code, 'LAINNYA'))")
            ->selectRaw("
                UPPER(COALESCE(cr.code, 'LAINNYA')) as code,
                COUNT(*) as count,
                COALESCE(SUM(orders.pending_payout_amount), 0) as total_amount
            ")
            ->get()
            ->map(fn ($row) => [
                'code' => (string) $row->code,
                'total_amount' => (float) $row->total_amount,
                'count' => (int) $row->count,
            ])
            ->values()
            ->all();

        $advQuery = User::where('global_role', 'member');
        $csQuery = User::where('global_role', 'member');
        if ($teamId === -1) {
            $advQuery->whereRaw('1 = 0');
            $csQuery->whereRaw('1 = 0');
        } else {
            $advQuery->whereHas('teams', function ($q) use ($teamId) {
                $q->where('team_user.is_active', true)
                    ->when($teamId !== null, fn ($tq) => $tq->where('teams.id', $teamId))
                    ->where(function ($sub) {
                        $sub->where('team_user.is_advertiser', true)
                            ->orWhere('team_user.is_junior_dealer', true)
                            ->orWhereIn('team_user.team_role', ['advertiser', 'leader']);
                    });
            });
            $csQuery->whereHas('teams', function ($q) use ($teamId) {
                $q->where('team_user.is_active', true)
                    ->when($teamId !== null, fn ($tq) => $tq->where('teams.id', $teamId))
                    ->where(function ($sub) {
                        $sub->where('team_user.is_cs', true)
                            ->orWhere('team_user.team_role', 'cs');
                    });
            });
        }
        $advertiserList = $advQuery->orderBy('name')->get(['id', 'name', 'cs_code']);
        $csList = $csQuery->orderBy('name')->get(['id', 'name', 'cs_code']);

        return Inertia::render('Finance/CodReconciliation', [
            'orders' => $orders,
            'stats' => [
                'totalExpectedPayout' => $totalExpectedPayout,
                'totalUnreconciled' => $totalUnreconciled,
                'totalMatched' => $totalMatched,
                'totalDiscrepancy' => $totalDiscrepancy,
                'totalGrossRevenue' => $totalGrossRevenue,
                'totalCodFee' => $totalCodFee,
                'totalShippingCost' => $totalShippingCost,
                'totalOrders' => $totalCodOrdersCount,
                'statusCounts' => $statusCounts,
                'courierBreakdown' => $courierBreakdown,
            ],
            'totalPending' => $totalUnreconciled,
            'advertiserList' => $advertiserList,
            'csList' => $csList,
            'filters' => [
                'status' => $status,
                'advertiser_id' => $advertiserFilter,
                'cs_id' => $csFilter,
                'defaulted_to_self' => $shouldDefaultToSelf,
                'start_date' => $startDate ?? '',
                'end_date' => $endDate ?? '',
                'per_page' => $perPage,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'permissions' => $permissions,
        ]);
    }

    public function reconcileBatch(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (!$user->canManageTeamData()) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat merekonsiliasi pembayaran COD.');
        }

        $validated = $request->validate([
            'order_ids' => 'required|array',
            'order_ids.*' => 'exists:orders,id',
            'status' => 'required|in:matched,discrepancy',
            'notes' => 'nullable|string',
        ]);

        $targetOrders = DB::transaction(function () use ($validated, $user) {
            $lockedOrders = Order::withoutGlobalScope(TeamScope::class)
                ->whereIn('id', $validated['order_ids'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'team_id', 'order_number', 'reconciliation_status', 'pending_payout_amount']);

            if (!$user->canAccessAllTeams()) {
                $hasUnauthorized = $lockedOrders->contains(fn ($o) => !$user->canManageTeamData((int) $o->team_id));
                if ($hasUnauthorized) {
                    abort(403, 'Anda hanya dapat merekonsiliasi order milik tim Anda sendiri.');
                }
            }

            $updateData = [
                'reconciliation_status' => $validated['status'],
                'reconciliation_notes' => $validated['notes'] ?? null,
                'verified_by_accounting_at' => now(),
            ];

            if ($validated['status'] === 'matched') {
                $updateData['pending_payout_amount'] = 0.00;
            }

            if ($lockedOrders->isNotEmpty()) {
                Order::withoutGlobalScope(TeamScope::class)
                    ->whereIn('id', $lockedOrders->pluck('id')->all())
                    ->update($updateData);
            }

            return $lockedOrders;
        });

        $logger = app(ActivityLogger::class);
        foreach ($targetOrders->groupBy('team_id') as $teamId => $teamOrders) {
            $orderNumbers = $teamOrders->take(5)->pluck('order_number')->all();
            $logger->log(
                'finance',
                'cod_reconciled',
                "Rekonsiliasi COD {$teamOrders->count()} order ke status {$validated['status']}",
                [
                    'team_id' => (int) $teamId,
                    'subject_type' => 'Order',
                    'subject_label' => "{$teamOrders->count()} Order COD",
                    'after' => [
                        'status' => $validated['status'],
                        'orders_count' => $teamOrders->count(),
                        'sample_orders' => $orderNumbers,
                        'notes' => $validated['notes'] ?? null,
                    ],
                    'request' => $request,
                ]
            );
        }

        return back()->with('success', 'Rekonsiliasi pembayaran berhasil diperbarui.');
    }

    public function bonusShipments(Request $request): Response
    {
        $teamId = $this->resolveScopedTeamId($request);

        $query = BonusShipment::withoutGlobalScopes()
            ->with(['order', 'customer', 'product', 'team'])
            ->latest();

        if ($teamId === -1) {
            $query->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $query->where('team_id', $teamId);
        }

        $shipments = $query->paginate(20)->withQueryString();

        return Inertia::render('Finance/BonusShipments', [
            'shipments' => $shipments,
            'permissions' => $request->user()->teamPermissionProfile($teamId),
        ]);
    }

    public function updateBonusStatus(Request $request, BonusShipment $shipment): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $shipment->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat mengubah status pengiriman bonus.');
        }

        $validated = $request->validate([
            'status' => 'required|in:pending,packed,shipped,delivered',
            'tracking_number' => 'nullable|string|max:100',
        ]);

        $before = ['status' => $shipment->status, 'tracking_number' => $shipment->tracking_number];

        $shipment->update([
            'status' => $validated['status'],
            'tracking_number' => $validated['tracking_number'] ?? $shipment->tracking_number,
            'shipped_at' => in_array($validated['status'], ['shipped', 'delivered']) ? ($shipment->shipped_at ?? now()) : null,
        ]);

        app(ActivityLogger::class)->log(
            'finance',
            'bonus_status_updated',
            "Memperbarui pengiriman bonus #{$shipment->id}: {$before['status']} → {$validated['status']}",
            [
                'team_id' => $shipment->team_id,
                'subject' => $shipment,
                'subject_label' => "Bonus #{$shipment->id}",
                'before' => $before,
                'after' => ['status' => $validated['status'], 'tracking_number' => $shipment->tracking_number],
                'request' => $request,
            ]
        );

        return back()->with('success', 'Status pengiriman bonus diperbarui.');
    }
}
