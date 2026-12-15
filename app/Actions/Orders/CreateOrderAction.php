<?php

namespace App\Actions\Orders;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Enums\ShippingStatus;
use App\Models\BonusShipment;
use App\Models\Courier;
use App\Models\Order;
use App\Models\OrderChecklist;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CreateOrderAction
{
    public function __construct(
        protected AuthorizeOrderInputRowAction $authorizeInputRow,
        protected UpsertCustomerFromPayloadAction $upsertCustomer,
        protected OrderPayloadBuilder $payloadBuilder,
        protected RebuildDailySnapshotAction $rebuildSnapshot,
        protected ActivityLogger $activityLogger
    ) {}

    public function execute(array $validated, User $actor, Request $request): Order
    {
        $team = Team::with('activeMembers')->findOrFail($validated['team_id']);
        $this->authorizeInputRow->execute($actor, $team, $validated);

        $bundle = ProductBundle::findOrFail($validated['product_bundle_id']);
        $courier = Courier::findOrFail($validated['courier_id']);
        $paymentMethod = PaymentMethod::findOrFail($validated['payment_method_id']);

        $orderDate = Carbon::parse($validated['order_date']);
        $computed = $this->payloadBuilder->computeOrderFinancials($validated, $team, $bundle, $courier, $paymentMethod);

        [$order, $customer, $orderNumber] = DB::transaction(function () use (
            $actor,
            $team,
            $validated,
            $orderDate,
            $bundle,
            $courier,
            $paymentMethod,
            $computed
        ) {
            Team::whereKey($team->id)->lockForUpdate()->first();

            $customer = $this->upsertCustomer->forNewOrder($validated, $team->id);
            $orderNumber = $this->payloadBuilder->generateUniqueOrderNumber($team, $orderDate);

            $order = Order::withoutGlobalScopes()->create([
                'team_id' => $team->id,
                'order_number' => $orderNumber,
                'order_date' => $validated['order_date'],
                'customer_id' => $customer->id,
                'cs_user_id' => $validated['cs_user_id'],
                'advertiser_user_id' => $validated['advertiser_user_id'] ?? null,
                'created_by_user_id' => $actor->id ?: $validated['cs_user_id'],
                'closing_type' => $validated['closing_type'],
                'lead_source_code' => $validated['lead_source_code'] ?? null,
                'courier_id' => $courier->id,
                'tracking_number' => $validated['tracking_number'] ?? null,
                'shipping_status' => $validated['shipping_status'],
                'shipping_notes' => $validated['shipping_notes'] ?? null,
                'delivered_date' => $validated['shipping_status'] === ShippingStatus::Terkirim->value ? $validated['order_date'] : null,
                'payment_method_id' => $paymentMethod->id,
                'gross_revenue' => $computed['gross_revenue'],
                'cogs_total' => $computed['cogs_total'],
                'cogs_tier' => $computed['cogs_tier'],
                'shipping_cost' => $computed['shipping_cost'],
                'payment_fee_amount' => $computed['payment_fee_amount'],
                'promo_other_cost' => $computed['promo_other_cost'],
                'total_box' => $computed['total_box'],
                'total_pv' => $computed['total_pv'],
                'gross_profit' => $computed['gross_profit'],
                'pending_payout_amount' => $computed['pending_payout_amount'],
                'reconciliation_status' => 'unreconciled',
                'jd_payout_status' => $computed['is_jd_eligible'] ? 'siap_cair' : 'belum_sampai',
                'jd_eligible_at' => $computed['is_jd_eligible'] ? now() : null,
            ]);

            $productId = $bundle->eligible_bonus_product_id ?? $this->payloadBuilder->resolveFallbackProductId();

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $productId,
                'product_bundle_id' => $bundle->id,
                'item_label' => $bundle->name,
                'qty' => 1,
                'box_qty' => $computed['total_box'],
                'unit_pv' => $computed['total_pv'],
                'subtotal_pv' => $computed['total_pv'],
                'unit_selling_price' => $computed['gross_revenue'],
                'unit_cogs_price' => $computed['cogs_total'],
                'subtotal_revenue' => $computed['gross_revenue'],
                'subtotal_cogs' => $computed['cogs_total'],
            ]);

            OrderChecklist::create(array_merge(
                ['order_id' => $order->id],
                $this->payloadBuilder->buildChecklistAttributes($validated['closing_type'], $order->tracking_number, $actor->id)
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

            $this->rebuildSnapshot->execute($team->id, $orderDate->toDateString());

            return [$order, $customer, $orderNumber];
        });

        $actorIds = array_values(array_filter([(int) $order->cs_user_id, $order->advertiser_user_id ? (int) $order->advertiser_user_id : null]));
        $actorUsers = User::whereIn('id', $actorIds)->get(['id', 'name'])->keyBy('id');

        $this->activityLogger->log(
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
                    'cs' => $actorUsers->get((int) $order->cs_user_id)?->name,
                    'advertiser' => $order->advertiser_user_id ? ($actorUsers->get((int) $order->advertiser_user_id)?->name ?? 'Umum') : 'Umum',
                    'bundle' => $bundle->name,
                    'payment' => $paymentMethod->code,
                    'shipping_status' => $order->shipping_status,
                    'gross_revenue' => (float) $order->gross_revenue,
                    'gross_profit' => (float) $order->gross_profit,
                ],
                'request' => $request,
            ]
        );

        return $order;
    }
}

