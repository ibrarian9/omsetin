<?php

namespace App\Http\Controllers;

use App\Models\BonusShipment;
use App\Models\Order;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FinanceController extends Controller
{
    public function codReconciliation(Request $request): Response
    {
        $activeTeamId = session('active_team_id');
        if (!$activeTeamId || $activeTeamId === 'all') {
            $azizTeam = Team::where('code', 'TIM-AZIZ')->first();
            $activeTeamId = $azizTeam ? (string)$azizTeam->id : null;
        }
        $teamId = ($activeTeamId === 'all' || !$activeTeamId) ? null : (int) $activeTeamId;

        $status = $request->query('status', 'unreconciled');
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        $baseQuery = Order::withoutGlobalScopes()
            ->whereHas('paymentMethod', fn($q) => $q->where('requires_payout_reconciliation', true))
            ->where('shipping_status', '!=', 'return');

        if ($teamId) {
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

        // Calculate detailed reconciliation stats for cards and charts
        $allCodOrders = (clone $baseQuery)->with('courier')->get();

        $totalUnreconciled = (float) $allCodOrders->where('reconciliation_status', 'unreconciled')->sum('pending_payout_amount');
        $totalMatched = (float) $allCodOrders->where('reconciliation_status', 'matched')->sum('pending_payout_amount');
        $totalDiscrepancy = (float) $allCodOrders->where('reconciliation_status', 'discrepancy')->sum('pending_payout_amount');
        $totalExpectedPayout = (float) $allCodOrders->sum('pending_payout_amount');
        $totalGrossRevenue = (float) $allCodOrders->sum('gross_revenue');
        $totalCodFee = (float) $allCodOrders->sum('payment_fee_amount');
        $totalShippingCost = (float) $allCodOrders->sum('shipping_cost');

        // Status Breakdown counts
        $statusCounts = [
            'unreconciled' => $allCodOrders->where('reconciliation_status', 'unreconciled')->count(),
            'matched' => $allCodOrders->where('reconciliation_status', 'matched')->count(),
            'discrepancy' => $allCodOrders->where('reconciliation_status', 'discrepancy')->count(),
        ];

        // Courier Breakdown for chart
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
        ]);
    }

    public function reconcileBatch(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (!$user->isAccounting() && !$user->isOwner()) {
            abort(403, 'Hanya Akuntansi dan Owner yang dapat merekonsiliasi pembayaran COD.');
        }

        $validated = $request->validate([
            'order_ids' => 'required|array',
            'order_ids.*' => 'exists:orders,id',
            'status' => 'required|in:matched,discrepancy',
            'notes' => 'nullable|string',
        ]);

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

        return back()->with('success', 'Rekonsiliasi pembayaran berhasil diperbarui.');
    }

    public function bonusShipments(Request $request): Response
    {
        $shipments = BonusShipment::withoutGlobalScopes()
            ->with(['order', 'customer', 'product', 'team'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Finance/BonusShipments', [
            'shipments' => $shipments,
        ]);
    }

    public function updateBonusStatus(Request $request, BonusShipment $shipment): RedirectResponse
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,packed,shipped,delivered',
            'tracking_number' => 'nullable|string|max:100',
        ]);

        $shipment->update([
            'status' => $validated['status'],
            'tracking_number' => $validated['tracking_number'] ?? $shipment->tracking_number,
            'shipped_at' => in_array($validated['status'], ['shipped', 'delivered']) ? ($shipment->shipped_at ?? now()) : null,
        ]);

        return back()->with('success', 'Status pengiriman bonus diperbarui.');
    }
}

