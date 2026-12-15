<?php

namespace App\Actions\Orders;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Concerns\TeamScope;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Services\ActivityLogger;
use App\Services\OrderFinancialCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpdateOrderPaymentMethodAction
{
    public function __construct(
        protected OrderFinancialCalculator $calculator,
        protected OrderJdPayoutSyncAction $jdPayoutSync,
        protected RebuildDailySnapshotAction $rebuildSnapshot,
        protected ActivityLogger $activityLogger
    ) {}

    public function execute(Order $order, int $paymentMethodId, Request $request): void
    {
        $paymentMethod = PaymentMethod::findOrFail($paymentMethodId);

        [$lockedOrder, $beforePayment, $paymentFee, $grossProfit] = DB::transaction(function () use ($order, $paymentMethod) {
            $lockedOrder = Order::withoutGlobalScope(TeamScope::class)
                ->with(['courier', 'paymentMethod:id,code'])
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $beforePayment = [
                'payment_method' => $lockedOrder->paymentMethod?->code,
                'payment_fee_amount' => (float) $lockedOrder->payment_fee_amount,
                'gross_profit' => (float) $lockedOrder->gross_profit,
            ];

            $grossRevenue = (float) $lockedOrder->gross_revenue;
            $paymentFee = $this->calculator->calculatePaymentFee($paymentMethod, $grossRevenue, $lockedOrder->shipping_status);
            $promoOtherCost = $this->calculator->normalizePromoOtherCost((float) $lockedOrder->promo_other_cost, $lockedOrder->shipping_status);
            $grossProfit = $this->calculator->calculateGrossProfit(
                $lockedOrder->shipping_status,
                $grossRevenue,
                (float) $lockedOrder->cogs_total,
                (float) $lockedOrder->shipping_cost,
                $paymentFee,
                $promoOtherCost,
                $lockedOrder->courier,
                $paymentMethod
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
                'promo_other_cost' => $promoOtherCost,
                'gross_profit' => $grossProfit,
                'pending_payout_amount' => $pendingPayout,
            ]);

            $this->jdPayoutSync->syncOpenRequest($lockedOrder);
            if ($lockedOrder->order_date) {
                $this->rebuildSnapshot->execute((int) $lockedOrder->team_id, $lockedOrder->order_date->toDateString());
            }

            return [$lockedOrder, $beforePayment, $paymentFee, $grossProfit];
        });

        $this->activityLogger->log(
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
    }
}

