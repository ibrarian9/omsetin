<?php

namespace App\Actions\Orders;

use App\Enums\ClosingType;
use App\Enums\ShippingStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Services\OrderFinancialCalculator;
use Carbon\Carbon;

class OrderPayloadBuilder
{
    public function __construct(
        protected OrderFinancialCalculator $calculator,
        protected OrderJdPayoutSyncAction $jdPayoutSync
    ) {}

    /**
     * @param array<int, string> $reservedNumbers
     */
    public function generateUniqueOrderNumber(Team $team, Carbon $orderDate, array &$reservedNumbers = []): string
    {
        $prefix = strtoupper($team->code) . '-' . $orderDate->format('Ym') . '-';
        $latestNumber = Order::withTrashed()
            ->withoutGlobalScopes()
            ->where('order_number', 'like', "{$prefix}%")
            ->orderByDesc('order_number')
            ->value('order_number');

        $seq = 1;
        if ($latestNumber && preg_match('/-(\d+)$/', (string) $latestNumber, $m)) {
            $seq = ((int) $m[1]) + 1;
        }

        do {
            $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (
            in_array($candidate, $reservedNumbers, true)
            || Order::withTrashed()->withoutGlobalScopes()->where('order_number', $candidate)->exists()
        );

        $reservedNumbers[] = $candidate;

        return $candidate;
    }

    /**
     * Compute financial metrics & JD eligibility cleanly once for single or batch creation.
     *
     * @return array<string, mixed>
     */
    public function computeOrderFinancials(
        array $row,
        Team $team,
        ProductBundle $bundle,
        Courier $courier,
        PaymentMethod $paymentMethod
    ): array {
        $advUserId = !empty($row['advertiser_user_id']) ? (int) $row['advertiser_user_id'] : null;
        $cogsResolved = $this->calculator->resolveBundleCogs($bundle, $team, $advUserId);

        $grossRevenue = (float) $bundle->selling_price;
        $cogsTotal = (float) $cogsResolved['cogs'];
        $shippingCost = (float) $row['shipping_cost'];
        $promoOtherCost = $this->calculator->normalizePromoOtherCost(
            (float) ($row['promo_other_cost'] ?? $bundle->default_promo_cost),
            $row['shipping_status']
        );
        $totalBox = (float) $bundle->total_box;
        $totalPv = $this->calculator->resolveBundlePv($bundle);

        $paymentFee = $this->calculator->calculatePaymentFee($paymentMethod, $grossRevenue, $row['shipping_status']);
        $grossProfit = $this->calculator->calculateGrossProfit(
            $row['shipping_status'],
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
            $row['shipping_status'],
            $grossRevenue,
            $shippingCost,
            $paymentFee
        );

        $isJdEligible = $row['shipping_status'] === ShippingStatus::Terkirim->value
            && $this->jdPayoutSync->isMemberJuniorDealer($team, $advUserId);

        return [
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
            'is_jd_eligible' => $isJdEligible,
        ];
    }

    public function resolveFallbackProductId(): int
    {
        return (int) (Product::value('id') ?? Product::create([
            'sku' => 'BASE-BOX',
            'name' => 'Base Box',
            'type' => 'main',
            'box_equivalent' => 1,
            'base_selling_price' => 200000,
            'base_cogs_price' => 100000,
            'current_stock' => 1000,
        ])->id);
    }

    /**
     * @return array<string, mixed>
     */
    public function buildChecklistAttributes(string $closingType, ?string $trackingNumber, ?int $userId): array
    {
        $now = now();

        return [
            'resi_sent_at' => $trackingNumber ? $now : null,
            'crm_order_at' => $closingType === ClosingType::NewOrder->value ? $now : null,
            'crm_repeat_at' => in_array($closingType, [ClosingType::Repeat->value, ClosingType::RepeatDb->value], true) ? $now : null,
            'crm_fu_at' => $closingType === ClosingType::FollowUp->value ? $now : null,
            'crm_fu_db_at' => in_array($closingType, [ClosingType::FollowUpDb->value, ClosingType::RepeatDb->value], true) ? $now : null,
            'updated_by_user_id' => $userId,
        ];
    }
}

