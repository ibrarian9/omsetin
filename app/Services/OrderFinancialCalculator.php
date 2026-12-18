<?php

namespace App\Services;

use App\Models\Courier;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\TeamUser;

class OrderFinancialCalculator
{
    public const COD_FEE_PERCENT = 0.03;
    public const COD_TAX_ON_FEE_PERCENT = 0.11;

    /**
     * Resolve billing tagihan (COGS) tier based on role and capital ownership in team:
     * - Ketua Tim / Upline (leader) atau tanpa advertiser -> Harga Entry Dealer (Modal Upline)
     * - Advertiser (non-leader, baik modal tim maupun JD) -> Harga Junior Dealer (Tagihan JD)
     */
    public function resolveBundleCogs(ProductBundle $bundle, ?Team $team = null, ?int $advertiserUserId = null): array
    {
        $isLeader = false;
        $isJuniorDealer = false;

        if (!$advertiserUserId) {
            $isLeader = true;
        } elseif ($team && (int) $team->leader_user_id === (int) $advertiserUserId) {
            $isLeader = true;
        } elseif ($team) {
            $member = $team->relationLoaded('activeMembers')
                ? $team->activeMembers->firstWhere('id', (int) $advertiserUserId)
                : null;

            if ($member) {
                $isLeader = ($member->pivot?->team_role === 'leader');
                $isJuniorDealer = !$isLeader && (bool) ($member->pivot?->is_junior_dealer ?? false);
            } else {
                $pivot = TeamUser::where('team_id', $team->id)
                    ->where('user_id', (int) $advertiserUserId)
                    ->where('is_active', true)
                    ->first()
                    ?? TeamUser::where('team_id', $team->id)
                        ->where('user_id', (int) $advertiserUserId)
                        ->first();
                $isLeader = ($pivot?->team_role === 'leader');
                $isJuniorDealer = !$isLeader && (bool) ($pivot?->is_junior_dealer ?? false);
            }
        } else {
            $pivots = TeamUser::where('user_id', (int) $advertiserUserId)
                ->where('is_active', true)
                ->get(['team_role', 'is_junior_dealer']);

            $isLeader = $pivots->contains(fn ($p) => $p->team_role === 'leader');
            $isJuniorDealer = !$isLeader && $pivots->contains(fn ($p) => (bool) $p->is_junior_dealer);
        }

        $entryPrice = (float) ($bundle->entry_dealer_cogs > 0 ? $bundle->entry_dealer_cogs : $bundle->cogs_price);
        $juniorPrice = (float) ($bundle->junior_dealer_cogs > 0 ? $bundle->junior_dealer_cogs : $bundle->cogs_price);

        // Semua Advertiser non-leader ditagih memakai harga JD (bukan harga Upline/Ketua Tim).
        $usesJdCogs = !$isLeader;

        $tierLabel = $isLeader
            ? 'Entry Dealer • Ketua Tim'
            : ($isJuniorDealer ? 'Junior Dealer • Modal Sendiri' : 'Tagihan JD • Advertiser');

        return [
            'tier' => $usesJdCogs ? 'junior_dealer' : 'entry_dealer',
            'tier_label' => $tierLabel,
            'cogs' => $usesJdCogs ? $juniorPrice : $entryPrice,
        ];
    }

    /**
     * Resolve total PV for a product bundle:
     * 1) Uses explicit bundle PV when populated (> 0)
     * 2) Falls back to summing component product PVs (product.pv * qty)
     */
    public function resolveBundlePv(ProductBundle $bundle): int
    {
        if ($bundle->pv !== null && (int) $bundle->pv > 0) {
            return (int) $bundle->pv;
        }

        $bundle->loadMissing('items.product');

        $sum = 0;
        foreach ($bundle->items as $item) {
            $unitPv = (int) ($item->product?->pv ?? 0);
            $sum += $unitPv * max(1, (int) $item->qty);
        }

        return max(0, $sum);
    }

    /**
     * Calculate payment fee amount based on payment method, product selling price (gross revenue), and shipping status.
     * - RETURN: Rp 0 (tidak ada tambahan biaya COD maupun biaya lainnya saat return).
     * - COD: otomatis 3,33% (3% fee + 11% PPN atas fee) dari harga produk.
     * - TRANSFER: Rp 0 (tidak dikenakan tagihan COD).
     */
    public function calculatePaymentFee(?PaymentMethod $paymentMethod, float $grossRevenue, ?string $shippingStatus = null): float
    {
        if (!$paymentMethod || $shippingStatus === 'return') {
            return 0.00;
        }

        $code = strtoupper((string) $paymentMethod->code);

        if ($code === 'TRANSFER') {
            return 0.00;
        }

        $feePercent = (float) $paymentMethod->fee_percent;
        $taxPercent = (float) $paymentMethod->tax_on_fee_percent;

        if ($code === 'COD') {
            $feePercent = $feePercent > 0 ? $feePercent : self::COD_FEE_PERCENT;
            $taxPercent = $taxPercent > 0 ? $taxPercent : self::COD_TAX_ON_FEE_PERCENT;
        }

        if ($feePercent <= 0) {
            return 0.00;
        }

        $baseFee = $grossRevenue * $feePercent;
        $taxAmount = $baseFee * $taxPercent;

        return round($baseFee + $taxAmount, 2);
    }

    /**
     * Normalize promo / other costs: return orders carry zero additional promo/other charges.
     */
    public function normalizePromoOtherCost(float $promoOtherCost, ?string $shippingStatus = null): float
    {
        if ($shippingStatus === 'return') {
            return 0.00;
        }

        return round(max(0.00, $promoOtherCost), 2);
    }

    /**
     * Calculate gross profit per order.
     * - Return COD: selalu tepat 2x ongkir (-2 * shipping_cost), tanpa biaya COD dan tanpa biaya lainnya.
     */
    public function calculateGrossProfit(
        string $shippingStatus,
        float $grossRevenue,
        float $cogsTotal,
        float $shippingCost,
        float $paymentFeeAmount,
        float $promoOtherCost,
        ?Courier $courier = null,
        ?PaymentMethod $paymentMethod = null
    ): float {
        if ($shippingStatus === 'return') {
            $isCod = $paymentMethod !== null && strtoupper((string) $paymentMethod->code) === 'COD';
            $multiplier = $isCod
                ? 2.00
                : ($courier ? (float) $courier->default_return_shipping_multiplier : 2.00);

            return -1 * round($shippingCost * $multiplier, 2);
        }

        return round($grossRevenue - $cogsTotal - $shippingCost - $paymentFeeAmount - $promoOtherCost, 2);
    }

    /**
     * Calculate pending payout for COD / reconcilable payment methods.
     */
    public function calculatePendingPayout(
        PaymentMethod $paymentMethod,
        string $shippingStatus,
        float $grossRevenue,
        float $shippingCost,
        float $paymentFeeAmount,
        string $reconciliationStatus = 'unreconciled'
    ): float {
        if (!$paymentMethod->requires_payout_reconciliation || $reconciliationStatus === 'matched') {
            return 0.00;
        }

        if (in_array($shippingStatus, ['dalam_proses', 'proses_cair'])) {
            return max(0.00, round($grossRevenue - $shippingCost - $paymentFeeAmount, 2));
        }

        return 0.00;
    }
}

