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
     * - Ketua Tim (leader) / tanpa advertiser -> Harga Entry Dealer (Modal Tim)
     * - Advertiser Biasa (is_junior_dealer = false) -> Harga Entry Dealer (masih memakai modal Dealer/Ketua Tim)
     * - Junior Dealer / JD (is_junior_dealer = true, non-leader) -> Harga Junior Dealer (modal sendiri)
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

        $tierLabel = $isJuniorDealer
            ? 'Junior Dealer (Modal Sendiri)'
            : ($isLeader ? 'Entry Dealer (Ketua Tim)' : 'Entry Dealer (Adv Modal Tim)');

        return [
            'tier' => $isJuniorDealer ? 'junior_dealer' : 'entry_dealer',
            'tier_label' => $tierLabel,
            'cogs' => $isJuniorDealer ? $juniorPrice : $entryPrice,
        ];
    }

    /**
     * Calculate payment fee amount based on payment method and product selling price (gross revenue).
     * - COD: otomatis 3,33% (3% fee + 11% PPN atas fee) dari harga produk.
     * - TRANSFER: Rp 0 (tidak dikenakan tagihan COD).
     */
    public function calculatePaymentFee(PaymentMethod $paymentMethod, float $grossRevenue): float
    {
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
     * Calculate gross profit per order.
     */
    public function calculateGrossProfit(
        string $shippingStatus,
        float $grossRevenue,
        float $cogsTotal,
        float $shippingCost,
        float $paymentFeeAmount,
        float $promoOtherCost,
        ?Courier $courier = null
    ): float {
        if ($shippingStatus === 'return') {
            $multiplier = $courier ? (float) $courier->default_return_shipping_multiplier : 2.00;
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

