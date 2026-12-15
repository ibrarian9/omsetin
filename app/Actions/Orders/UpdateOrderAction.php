<?php

namespace App\Actions\Orders;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Concerns\TeamScope;
use App\Enums\ShippingStatus;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\OrderFinancialCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpdateOrderAction
{
    public function __construct(
        protected OrderFinancialCalculator $calculator,
        protected UpsertCustomerFromPayloadAction $upsertCustomer,
        protected OrderPayloadBuilder $payloadBuilder,
        protected OrderJdPayoutSyncAction $jdPayoutSync,
        protected RebuildDailySnapshotAction $rebuildSnapshot,
        protected ActivityLogger $activityLogger
    ) {}

    public function execute(Order $order, array $validated, Request $request): Order
    {
        $bundle = ProductBundle::findOrFail($validated['product_bundle_id']);
        $courier = Courier::findOrFail($validated['courier_id']);
        $paymentMethod = PaymentMethod::findOrFail($validated['payment_method_id']);

        $advUserId = !empty($validated['advertiser_user_id']) ? (int) $validated['advertiser_user_id'] : null;
        $grossRevenue = (float) $bundle->selling_price;
        $shippingCost = (float) $validated['shipping_cost'];
        $promoOtherCost = $this->calculator->normalizePromoOtherCost(
            (float) ($validated['promo_other_cost'] ?? $bundle->default_promo_cost),
            $validated['shipping_status']
        );
        $totalBox = (float) $bundle->total_box;
        $totalPv = $this->calculator->resolveBundlePv($bundle);
        $paymentFee = $this->calculator->calculatePaymentFee($paymentMethod, $grossRevenue, $validated['shipping_status']);
        $newDate = Carbon::parse($validated['order_date'])->toDateString();

        [$lockedOrder, $beforeSnapshot, $grossProfit] = DB::transaction(function () use (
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
            $totalPv,
            $paymentFee,
            $newDate
        ) {
            $lockedOrder = Order::withoutGlobalScope(TeamScope::class)
                ->with(['customer', 'cs:id,name', 'advertiser:id,name', 'courier:id,code', 'paymentMethod:id,code', 'team.activeMembers', 'items'])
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
                $courier,
                $paymentMethod
            );
            $pendingPayout = $this->calculator->calculatePendingPayout(
                $paymentMethod,
                $validated['shipping_status'],
                $grossRevenue,
                $shippingCost,
                $paymentFee,
                $lockedOrder->reconciliation_status
            );

            $customer = $this->upsertCustomer->forOrderUpdate($validated, (int) $lockedOrder->team_id, $lockedOrder->customer);

            $jdPayoutStatus = $lockedOrder->jd_payout_status;
            $jdEligibleAt = $lockedOrder->jd_eligible_at;
            if ($jdPayoutStatus !== 'sudah_tf') {
                $isJdEligible = $validated['shipping_status'] === ShippingStatus::Terkirim->value
                    && $this->jdPayoutSync->isMemberJuniorDealer($team, $advUserId);
                $jdPayoutStatus = $isJdEligible ? 'siap_cair' : 'belum_sampai';
                $jdEligibleAt = $isJdEligible ? ($jdEligibleAt ?? now()) : null;
            }

            $lockedOrder->update([
                'order_date' => $validated['order_date'],
                'customer_id' => $customer->id,
                'cs_user_id' => (int) $validated['cs_user_id'],
                'advertiser_user_id' => $advUserId,
                'closing_type' => $validated['closing_type'],
                'lead_source_code' => $validated['lead_source_code'] ?? $lockedOrder->lead_source_code,
                'courier_id' => $courier->id,
                'tracking_number' => $validated['tracking_number'] ?? null,
                'shipping_status' => $validated['shipping_status'],
                'shipping_notes' => $validated['shipping_notes'] ?? null,
                'delivered_date' => $validated['shipping_status'] === ShippingStatus::Terkirim->value ? ($lockedOrder->delivered_date ?? $validated['order_date']) : null,
                'payment_method_id' => $paymentMethod->id,
                'gross_revenue' => $grossRevenue,
                'cogs_total' => $cogsTotal,
                'cogs_tier' => $cogsResolved['tier'],
                'shipping_cost' => $shippingCost,
                'payment_fee_amount' => $paymentFee,
                'promo_other_cost' => $promoOtherCost,
                'total_box' => $totalBox,
                'total_pv' => $totalPv,
                'gross_profit' => $grossProfit,
                'pending_payout_amount' => $pendingPayout,
                'jd_payout_status' => $jdPayoutStatus,
                'jd_eligible_at' => $jdEligibleAt,
            ]);

            $defaultProductId = $bundle->eligible_bonus_product_id ?? $this->payloadBuilder->resolveFallbackProductId();
            $firstItem = $lockedOrder->items->first();
            if ($firstItem) {
                $firstItem->update([
                    'product_id' => $defaultProductId,
                    'product_bundle_id' => $bundle->id,
                    'item_label' => $bundle->name,
                    'box_qty' => $totalBox,
                    'unit_pv' => $totalPv,
                    'subtotal_pv' => $totalPv,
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
                    'unit_pv' => $totalPv,
                    'subtotal_pv' => $totalPv,
                    'unit_selling_price' => $grossRevenue,
                    'unit_cogs_price' => $cogsTotal,
                    'subtotal_revenue' => $grossRevenue,
                    'subtotal_cogs' => $cogsTotal,
                ]);
            }

            $this->jdPayoutSync->syncOpenRequest($lockedOrder->fresh());

            if ($oldDate) {
                $this->rebuildSnapshot->execute((int) $lockedOrder->team_id, $oldDate);
            }
            if ($newDate !== $oldDate) {
                $this->rebuildSnapshot->execute((int) $lockedOrder->team_id, $newDate);
            }

            return [$lockedOrder, $beforeSnapshot, $grossProfit];
        });

        $actorUsers = User::whereIn('id', array_values(array_filter([(int) $validated['cs_user_id'], $advUserId])))
            ->get(['id', 'name'])
            ->keyBy('id');

        $this->activityLogger->log(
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
                    'cs' => $actorUsers->get((int) $validated['cs_user_id'])?->name,
                    'advertiser' => $advUserId ? ($actorUsers->get($advUserId)?->name ?? 'Umum') : 'Umum',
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

        return $lockedOrder;
    }
}

