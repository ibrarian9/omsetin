<?php

namespace App\Http\Controllers;

use App\Models\BonusShipment;
use App\Models\Order;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $baseQuery = Order::withoutGlobalScopes()
            ->whereHas('paymentMethod', fn ($q) => $q->where('requires_payout_reconciliation', true))
            ->where('shipping_status', '!=', 'return');

        if ($teamId === -1) {
            $baseQuery->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $baseQuery->where('team_id', $teamId);
        }

        if ($startDate && $endDate) {
            $baseQuery->whereBetween('order_date', [$startDate, $endDate]);
        }

        $query = (clone $baseQuery)
            ->with(['customer', 'courier', 'paymentMethod', 'team']);

        if ($status !== 'all') {
            $query->where('reconciliation_status', $status);
        }

        $perPage = $this->resolvePerPage($request);
        $orders = $query->latest('order_date')->latest('id')->paginate($perPage)->withQueryString();

        $allCodOrders = (clone $baseQuery)->with('courier')->get();

        $totalUnreconciled = (float) $allCodOrders->where('reconciliation_status', 'unreconciled')->sum('pending_payout_amount');
        $totalMatched = (float) $allCodOrders->where('reconciliation_status', 'matched')->sum('pending_payout_amount');
        $totalDiscrepancy = (float) $allCodOrders->where('reconciliation_status', 'discrepancy')->sum('pending_payout_amount');
        $totalExpectedPayout = (float) $allCodOrders->sum('pending_payout_amount');
        $totalGrossRevenue = (float) $allCodOrders->sum('gross_revenue');
        $totalCodFee = (float) $allCodOrders->sum('payment_fee_amount');
        $totalShippingCost = (float) $allCodOrders->sum('shipping_cost');

        $statusCounts = [
            'unreconciled' => $allCodOrders->where('reconciliation_status', 'unreconciled')->count(),
            'matched' => $allCodOrders->where('reconciliation_status', 'matched')->count(),
            'discrepancy' => $allCodOrders->where('reconciliation_status', 'discrepancy')->count(),
        ];

        $courierBreakdown = [];
        foreach ($allCodOrders->groupBy('courier.code') as $courierCode => $cOrders) {
            $courierBreakdown[] = [
                'code' => strtoupper($courierCode ?: 'Lainnya'),
                'total_amount' => (float) $cOrders->sum('pending_payout_amount'),
                'count' => $cOrders->count(),
            ];
        }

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
                'totalOrders' => $allCodOrders->count(),
                'statusCounts' => $statusCounts,
                'courierBreakdown' => $courierBreakdown,
            ],
            'totalPending' => $totalUnreconciled,
            'filters' => [
                'status' => $status,
                'start_date' => $startDate ?? '',
                'end_date' => $endDate ?? '',
                'per_page' => $perPage,
            ],
            'permissions' => $user->teamPermissionProfile($teamId),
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

        $targetOrders = Order::withoutGlobalScopes()
            ->whereIn('id', $validated['order_ids'])
            ->get(['id', 'team_id', 'order_number', 'reconciliation_status', 'pending_payout_amount']);

        if (!$user->canAccessAllTeams()) {
            $hasUnauthorized = $targetOrders->contains(fn ($o) => !$user->canManageTeamData((int) $o->team_id));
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

        Order::withoutGlobalScopes()
            ->whereIn('id', $validated['order_ids'])
            ->update($updateData);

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
