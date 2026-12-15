<?php

namespace App\Actions\Orders;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Enums\ShippingStatus;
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

class BatchCreateOrdersAction
{
    public function __construct(
        protected AuthorizeOrderInputRowAction $authorizeInputRow,
        protected UpsertCustomerFromPayloadAction $upsertCustomer,
        protected OrderPayloadBuilder $payloadBuilder,
        protected RebuildDailySnapshotAction $rebuildSnapshot,
        protected ActivityLogger $activityLogger
    ) {}

    public function execute(array $orderRows, User $actor, Request $request): int
    {
        $teamIds = collect($orderRows)->pluck('team_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $bundleIds = collect($orderRows)->pluck('product_bundle_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $courierIds = collect($orderRows)->pluck('courier_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $paymentIds = collect($orderRows)->pluck('payment_method_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $teams = Team::with('activeMembers')->whereIn('id', $teamIds)->get()->keyBy('id');
        $bundles = ProductBundle::whereIn('id', $bundleIds)->get()->keyBy('id');
        $couriers = Courier::whereIn('id', $courierIds)->get()->keyBy('id');
        $paymentMethods = PaymentMethod::whereIn('id', $paymentIds)->get()->keyBy('id');

        foreach ($orderRows as $row) {
            $team = $teams->get($row['team_id']);
            if (!$team) {
                abort(404, 'Tim tidak ditemukan.');
            }
            $this->authorizeInputRow->execute($actor, $team, $row);
        }

        // Resolve fallback base product ID ONCE outside the batch loop (eliminates N+1 query inside loop)
        $fallbackProductId = $this->payloadBuilder->resolveFallbackProductId();

        $affectedDatesByTeam = [];
        $batchSummaryByTeam = [];
        $reservedOrderNumbers = [];
        $createdCount = 0;

        DB::transaction(function () use (
            $orderRows,
            $actor,
            $teamIds,
            $bundles,
            $couriers,
            $paymentMethods,
            $teams,
            $fallbackProductId,
            &$affectedDatesByTeam,
            &$batchSummaryByTeam,
            &$reservedOrderNumbers,
            &$createdCount
        ) {
            if (!empty($teamIds)) {
                Team::whereIn('id', $teamIds)->orderBy('id')->lockForUpdate()->get(['id']);
            }

            foreach ($orderRows as $row) {
                $team = $teams->get($row['team_id']);
                $bundle = $bundles->get($row['product_bundle_id']);
                $courier = $couriers->get($row['courier_id']);
                $paymentMethod = $paymentMethods->get($row['payment_method_id']);

                if (!$team || !$bundle || !$courier || !$paymentMethod) {
                    continue;
                }

                $customer = $this->upsertCustomer->forNewOrder($row, $team->id, 'META-ADS');
                $orderDate = Carbon::parse($row['order_date']);
                $orderNumber = $this->payloadBuilder->generateUniqueOrderNumber($team, $orderDate, $reservedOrderNumbers);
                $computed = $this->payloadBuilder->computeOrderFinancials($row, $team, $bundle, $courier, $paymentMethod);

                $order = Order::withoutGlobalScopes()->create([
                    'team_id' => $team->id,
                    'order_number' => $orderNumber,
                    'order_date' => $row['order_date'],
                    'customer_id' => $customer->id,
                    'cs_user_id' => $row['cs_user_id'],
                    'advertiser_user_id' => $row['advertiser_user_id'] ?? null,
                    'created_by_user_id' => $actor->id ?: $row['cs_user_id'],
                    'closing_type' => $row['closing_type'],
                    'lead_source_code' => $row['lead_source_code'] ?? 'META-ADS',
                    'courier_id' => $courier->id,
                    'tracking_number' => $row['tracking_number'] ?? null,
                    'shipping_status' => $row['shipping_status'],
                    'shipping_notes' => $row['shipping_notes'] ?? null,
                    'delivered_date' => $row['shipping_status'] === ShippingStatus::Terkirim->value ? $row['order_date'] : null,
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

                $productId = $bundle->eligible_bonus_product_id ?? $fallbackProductId;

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
                    $this->payloadBuilder->buildChecklistAttributes($row['closing_type'], $order->tracking_number, $actor->id)
                ));

                $affectedDatesByTeam[$team->id][$orderDate->toDateString()] = true;
                if (!isset($batchSummaryByTeam[$team->id])) {
                    $batchSummaryByTeam[$team->id] = [
                        'count' => 0,
                        'total_revenue' => 0.0,
                        'sample_numbers' => [],
                    ];
                }
                $batchSummaryByTeam[$team->id]['count']++;
                $batchSummaryByTeam[$team->id]['total_revenue'] += $computed['gross_revenue'];
                if (count($batchSummaryByTeam[$team->id]['sample_numbers']) < 5) {
                    $batchSummaryByTeam[$team->id]['sample_numbers'][] = $orderNumber;
                }
                $createdCount++;
            }
        });

        foreach ($affectedDatesByTeam as $teamId => $dates) {
            foreach (array_keys($dates) as $date) {
                $this->rebuildSnapshot->execute((int) $teamId, $date);
            }
        }

        foreach ($batchSummaryByTeam as $teamId => $stats) {
            $sampleText = implode(', ', $stats['sample_numbers']);
            $this->activityLogger->log(
                'order',
                'order_batch_created',
                "Input batch {$stats['count']} order baru (contoh: {$sampleText})",
                [
                    'team_id' => (int) $teamId,
                    'subject_type' => 'Order',
                    'subject_label' => "{$stats['count']} Order Batch",
                    'after' => [
                        'orders_count' => $stats['count'],
                        'total_revenue' => round($stats['total_revenue'], 2),
                        'sample_order_numbers' => $stats['sample_numbers'],
                    ],
                    'request' => $request,
                ]
            );
        }

        return $createdCount;
    }
}

