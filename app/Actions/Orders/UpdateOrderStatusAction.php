<?php

namespace App\Actions\Orders;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Concerns\TeamScope;
use App\Enums\ShippingStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\OrderFinancialCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpdateOrderStatusAction
{
    public function __construct(
        protected OrderFinancialCalculator $calculator,
        protected OrderJdPayoutSyncAction $jdPayoutSync,
        protected RebuildDailySnapshotAction $rebuildSnapshot,
        protected ActivityLogger $activityLogger
    ) {}

    public function executeSingle(Order $order, string $newStatus, ?string $shippingNotes, Request $request): void
    {
        [$diff, $lockedOrder] = DB::transaction(function () use ($order, $newStatus, $shippingNotes) {
            $lockedOrder = Order::withoutGlobalScope(TeamScope::class)
                ->with(['courier', 'paymentMethod', 'team'])
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $diff = $this->applyStatusChange($lockedOrder, $newStatus, $shippingNotes);
            $this->jdPayoutSync->syncOpenRequest($lockedOrder);

            if ($lockedOrder->order_date) {
                $this->rebuildSnapshot->execute((int) $lockedOrder->team_id, $lockedOrder->order_date->toDateString());
            }

            return [$diff, $lockedOrder];
        });

        $this->activityLogger->log(
            'order',
            'order_status_updated',
            "Mengubah status kirim order {$lockedOrder->order_number}: {$diff['before']['shipping_status']} → {$newStatus}",
            [
                'team_id' => $lockedOrder->team_id,
                'subject' => $lockedOrder,
                'subject_label' => $lockedOrder->order_number,
                'before' => $diff['before'],
                'after' => $diff['after'],
                'request' => $request,
            ]
        );
    }

    public function executeBulk(array $orderIds, string $newStatus, ?string $shippingNotes, User $actor, Request $request): int
    {
        $affectedDatesByTeam = [];
        $summaryByTeam = [];
        $updatedCount = 0;

        DB::transaction(function () use ($orderIds, $newStatus, $shippingNotes, $actor, &$affectedDatesByTeam, &$summaryByTeam, &$updatedCount) {
            $lockedOrders = Order::withoutGlobalScope(TeamScope::class)
                ->with(['courier', 'paymentMethod', 'team'])
                ->whereIn('id', $orderIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($lockedOrders as $order) {
                if (!$actor->canUpdateOrderStatus($order)) {
                    abort(403, 'Anda hanya dapat mengubah status order milik akun Anda sendiri atau tim yang Anda kelola.');
                }
            }

            foreach ($lockedOrders as $order) {
                $this->applyStatusChange($order, $newStatus, $shippingNotes);
                $this->jdPayoutSync->syncOpenRequest($order);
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
            return 0;
        }

        foreach ($summaryByTeam as $teamId => $stats) {
            $sampleText = implode(', ', $stats['numbers']);
            $this->activityLogger->log(
                'order',
                'order_bulk_status_updated',
                "Mengubah massal status {$stats['count']} order menjadi {$newStatus} (contoh: {$sampleText})",
                [
                    'team_id' => (int) $teamId,
                    'subject_type' => Order::class,
                    'subject_label' => "{$stats['count']} Order → {$newStatus}",
                    'after' => [
                        'shipping_status' => $newStatus,
                        'updated_count' => $stats['count'],
                        'sample_order_numbers' => $stats['numbers'],
                    ],
                    'request' => $request,
                ]
            );
        }

        return $updatedCount;
    }

    /**
     * @return array{before: array<string, mixed>, after: array<string, mixed>}
     */
    protected function applyStatusChange(Order $order, string $newStatus, ?string $shippingNotes = null): array
    {
        $beforeSnapshot = [
            'shipping_status' => $order->shipping_status,
            'payment_fee_amount' => (float) $order->payment_fee_amount,
            'promo_other_cost' => (float) $order->promo_other_cost,
            'gross_profit' => (float) $order->gross_profit,
            'jd_payout_status' => $order->jd_payout_status,
            'shipping_notes' => $order->shipping_notes,
        ];

        $paymentFee = $this->calculator->calculatePaymentFee(
            $order->paymentMethod,
            (float) $order->gross_revenue,
            $newStatus
        );
        $promoOtherCost = $this->calculator->normalizePromoOtherCost(
            (float) $order->promo_other_cost,
            $newStatus
        );

        $grossProfit = $this->calculator->calculateGrossProfit(
            $newStatus,
            (float) $order->gross_revenue,
            (float) $order->cogs_total,
            (float) $order->shipping_cost,
            $paymentFee,
            $promoOtherCost,
            $order->courier,
            $order->paymentMethod
        );

        $pendingPayout = $this->calculator->calculatePendingPayout(
            $order->paymentMethod,
            $newStatus,
            (float) $order->gross_revenue,
            (float) $order->shipping_cost,
            $paymentFee,
            $order->reconciliation_status
        );

        $updatePayload = [
            'shipping_status' => $newStatus,
            'shipping_notes' => $shippingNotes ?? $order->shipping_notes,
            'payment_fee_amount' => $paymentFee,
            'promo_other_cost' => $promoOtherCost,
            'gross_profit' => $grossProfit,
            'pending_payout_amount' => $pendingPayout,
            'delivered_date' => $newStatus === ShippingStatus::Terkirim->value ? ($order->delivered_date ?? now()) : null,
        ];

        if ($newStatus !== ShippingStatus::Terkirim->value && $order->jd_payout_status !== 'sudah_tf') {
            $updatePayload['jd_payout_status'] = 'belum_sampai';
            $updatePayload['jd_eligible_at'] = null;
            $updatePayload['jd_eligible_by_user_id'] = null;
        } elseif (
            $newStatus === ShippingStatus::Terkirim->value
            && $order->jd_payout_status === 'belum_sampai'
            && $order->advertiser_user_id
        ) {
            if ($this->jdPayoutSync->isMemberJuniorDealer($order->team, (int) $order->advertiser_user_id)) {
                $updatePayload['jd_payout_status'] = 'siap_cair';
                $updatePayload['jd_eligible_at'] = $order->jd_eligible_at ?? now();
            }
        }

        $order->update($updatePayload);

        return [
            'before' => $beforeSnapshot,
            'after' => [
                'shipping_status' => $newStatus,
                'payment_fee_amount' => (float) $paymentFee,
                'promo_other_cost' => (float) $promoOtherCost,
                'gross_profit' => (float) $grossProfit,
                'jd_payout_status' => $updatePayload['jd_payout_status'] ?? $order->jd_payout_status,
                'shipping_notes' => $updatePayload['shipping_notes'],
            ],
        ];
    }
}

