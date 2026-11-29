<?php

namespace App\Actions\Orders;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Concerns\TeamScope;
use App\Models\BonusShipment;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeleteOrdersAction
{
    public function __construct(
        protected OrderJdPayoutSyncAction $jdPayoutSync,
        protected RebuildDailySnapshotAction $rebuildSnapshot,
        protected ActivityLogger $activityLogger
    ) {}

    public function executeSingle(Order $order, Request $request): ?string
    {
        $deletedMeta = DB::transaction(function () use ($order) {
            $lockedOrder = Order::withoutGlobalScope(TeamScope::class)
                ->with(['customer:id,name,total_orders_count', 'cs:id,name', 'advertiser:id,name', 'paymentMethod:id,code'])
                ->whereKey($order->id)
                ->lockForUpdate()
                ->first();

            if (!$lockedOrder || $lockedOrder->trashed()) {
                return null;
            }

            $meta = [
                'order_number' => $lockedOrder->order_number,
                'team_id' => (int) $lockedOrder->team_id,
                'order_date' => $lockedOrder->order_date?->toDateString(),
                'payout_request_id' => $lockedOrder->jd_payout_request_id,
                'before' => [
                    'order_number' => $lockedOrder->order_number,
                    'order_date' => $lockedOrder->order_date?->toDateString(),
                    'customer' => $lockedOrder->customer?->name,
                    'cs' => $lockedOrder->cs?->name,
                    'advertiser' => $lockedOrder->advertiser?->name ?? 'Umum',
                    'payment' => $lockedOrder->paymentMethod?->code,
                    'shipping_status' => $lockedOrder->shipping_status,
                    'gross_revenue' => (float) $lockedOrder->gross_revenue,
                    'gross_profit' => (float) $lockedOrder->gross_profit,
                ],
            ];

            $this->batchDeleteLockedOrders(collect([$lockedOrder]));

            if ($meta['payout_request_id']) {
                $this->jdPayoutSync->recalculateOpenRequest((int) $meta['payout_request_id']);
            }

            if ($meta['order_date']) {
                $this->rebuildSnapshot->execute($meta['team_id'], $meta['order_date']);
            }

            return $meta;
        });

        if (!$deletedMeta) {
            return null;
        }

        $customerName = $deletedMeta['before']['customer'] ?? '-';
        $this->activityLogger->log(
            'order',
            'order_deleted',
            "Menghapus order {$deletedMeta['order_number']} ({$customerName})",
            [
                'team_id' => $deletedMeta['team_id'],
                'subject_type' => Order::class,
                'subject_id' => $order->id,
                'subject_label' => $deletedMeta['order_number'],
                'before' => $deletedMeta['before'],
                'request' => $request,
            ]
        );

        return $customerName;
    }

    public function executeBulk(array $orderIds, User $actor, Request $request): int
    {
        $summaryByTeam = [];
        $deletedCount = 0;

        DB::transaction(function () use ($orderIds, $actor, &$summaryByTeam, &$deletedCount) {
            $lockedOrders = Order::withoutGlobalScope(TeamScope::class)
                ->with(['customer:id,total_orders_count'])
                ->whereIn('id', $orderIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'team_id', 'order_number', 'order_date', 'customer_id', 'jd_payout_request_id', 'deleted_at']);

            foreach ($lockedOrders as $order) {
                if (!$actor->canManageTeamData((int) $order->team_id)) {
                    abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat menghapus order secara massal.');
                }
            }

            $activeOrders = $lockedOrders->reject(fn (Order $o) => $o->trashed())->values();
            if ($activeOrders->isEmpty()) {
                return;
            }

            $deletedCount = $activeOrders->count();
            $payoutIds = [];
            $affectedDatesByTeam = [];

            foreach ($activeOrders as $order) {
                if ($order->jd_payout_request_id) {
                    $payoutIds[(int) $order->jd_payout_request_id] = true;
                }
                if ($order->order_date) {
                    $affectedDatesByTeam[(int) $order->team_id][$order->order_date->toDateString()] = true;
                }
                $summaryByTeam[(int) $order->team_id]['count'] = ($summaryByTeam[(int) $order->team_id]['count'] ?? 0) + 1;
                if (count($summaryByTeam[(int) $order->team_id]['numbers'] ?? []) < 5) {
                    $summaryByTeam[(int) $order->team_id]['numbers'][] = $order->order_number;
                }
            }

            $this->batchDeleteLockedOrders($activeOrders);

            foreach (array_keys($payoutIds) as $payoutId) {
                $this->jdPayoutSync->recalculateOpenRequest((int) $payoutId);
            }

            foreach ($affectedDatesByTeam as $teamId => $dates) {
                foreach (array_keys($dates) as $date) {
                    $this->rebuildSnapshot->execute((int) $teamId, $date);
                }
            }
        });

        if ($deletedCount === 0) {
            return 0;
        }

        foreach ($summaryByTeam as $teamId => $stats) {
            $sampleText = implode(', ', $stats['numbers']);
            $this->activityLogger->log(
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

        return $deletedCount;
    }

    /**
     * Perform batched SQL cleanup across bonus shipments, customer order counters, JD links, and soft-deletes.
     *
     * @param \Illuminate\Support\Collection<int, Order> $lockedOrders
     */
    protected function batchDeleteLockedOrders($lockedOrders): void
    {
        $orderIds = $lockedOrders->pluck('id')->all();
        if (empty($orderIds)) {
            return;
        }

        BonusShipment::withoutGlobalScopes()->whereIn('order_id', $orderIds)->delete();

        $decrementByCustomer = [];
        $payoutLinkedOrderIds = [];

        foreach ($lockedOrders as $order) {
            if ($order->customer && $order->customer->total_orders_count > 0) {
                $cid = (int) $order->customer_id;
                $decrementByCustomer[$cid] = ($decrementByCustomer[$cid] ?? 0) + 1;
            }
            if ($order->jd_payout_request_id) {
                $payoutLinkedOrderIds[] = (int) $order->id;
            }
        }

        foreach ($decrementByCustomer as $customerId => $count) {
            Customer::whereKey($customerId)
                ->update([
                    'total_orders_count' => DB::raw('GREATEST(0, CAST(total_orders_count AS SIGNED) - ' . ((int) $count) . ')'),
                ]);
        }

        if (!empty($payoutLinkedOrderIds)) {
            Order::withoutGlobalScopes()
                ->whereIn('id', $payoutLinkedOrderIds)
                ->update(['jd_payout_request_id' => null]);
        }

        Order::withoutGlobalScopes()->whereIn('id', $orderIds)->delete();
    }
}

