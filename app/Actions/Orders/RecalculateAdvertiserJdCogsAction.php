<?php

namespace App\Actions\Orders;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Concerns\TeamScope;
use App\Models\Order;
use App\Services\OrderFinancialCalculator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Recalculates historical orders belonging to non-leader Advertisers from Entry Dealer
 * billing tier (`entry_dealer`) to JD billing tier (`junior_dealer`) and rebuilds
 * affected daily financial snapshots.
 */
class RecalculateAdvertiserJdCogsAction
{
    public function __construct(
        private OrderFinancialCalculator $calculator,
        private OrderJdPayoutSyncAction $jdPayoutSync,
        private RebuildDailySnapshotAction $rebuildSnapshot
    ) {}

    /**
     * @return array{
     *     inspected_orders: int,
     *     updated_orders: int,
     *     updated_items: int,
     *     rebuilt_snapshots: int,
     *     old_cogs_sum: float,
     *     new_cogs_sum: float,
     *     dry_run: bool
     * }
     */
    public function execute(?int $teamId = null, bool $dryRun = false): array
    {
        $stats = [
            'inspected_orders' => 0,
            'updated_orders' => 0,
            'updated_items' => 0,
            'rebuilt_snapshots' => 0,
            'old_cogs_sum' => 0.0,
            'new_cogs_sum' => 0.0,
            'dry_run' => $dryRun,
        ];

        $affectedSnapshotKeys = [];

        $query = Order::withoutGlobalScope(TeamScope::class)
            ->with([
                'team.activeMembers',
                'items.bundle',
                'courier',
                'paymentMethod',
            ])
            ->whereNotNull('advertiser_user_id');

        if ($teamId !== null) {
            $query->where('team_id', $teamId);
        }

        $query->chunkById(200, function ($orders) use (&$stats, &$affectedSnapshotKeys, $dryRun) {
            foreach ($orders as $order) {
                $stats['inspected_orders']++;

                $firstItem = $order->items->first();
                $bundle = $firstItem?->bundle;
                if (! $bundle) {
                    continue;
                }

                $resolved = $this->calculator->resolveBundleCogs(
                    $bundle,
                    $order->team,
                    (int) $order->advertiser_user_id
                );

                // Hanya sinkronkan order yang tier tagihannya belum sesuai aturan baru (mis. entry_dealer -> junior_dealer)
                if ($resolved['tier'] === $order->cogs_tier) {
                    continue;
                }

                $oldCogs = round((float) $order->cogs_total, 2);
                $newCogs = round((float) $resolved['cogs'], 2);
                $newProfit = $this->calculator->calculateGrossProfit(
                    (string) $order->shipping_status,
                    (float) $order->gross_revenue,
                    $newCogs,
                    (float) $order->shipping_cost,
                    (float) $order->payment_fee_amount,
                    (float) $order->promo_other_cost,
                    $order->courier,
                    $order->paymentMethod
                );

                $stats['updated_orders']++;
                $stats['updated_items'] += $firstItem ? 1 : 0;
                $stats['old_cogs_sum'] = round($stats['old_cogs_sum'] + $oldCogs, 2);
                $stats['new_cogs_sum'] = round($stats['new_cogs_sum'] + $newCogs, 2);

                $dateStr = $order->order_date instanceof Carbon
                    ? $order->order_date->toDateString()
                    : Carbon::parse((string) $order->order_date)->toDateString();

                $affectedSnapshotKeys["{$order->team_id}|{$dateStr}"] = [
                    'team_id' => (int) $order->team_id,
                    'date' => $dateStr,
                ];

                if (! $dryRun) {
                    DB::transaction(function () use ($order, $firstItem, $resolved, $newCogs, $newProfit) {
                        $locked = Order::withoutGlobalScope(TeamScope::class)
                            ->whereKey($order->id)
                            ->lockForUpdate()
                            ->first();

                        if (! $locked) {
                            return;
                        }

                        $locked->update([
                            'cogs_tier' => $resolved['tier'],
                            'cogs_total' => $newCogs,
                            'gross_profit' => $newProfit,
                        ]);

                        if ($firstItem) {
                            $firstItem->update([
                                'unit_cogs_price' => $newCogs,
                                'subtotal_cogs' => $newCogs,
                            ]);
                        }

                        if ($locked->jd_payout_request_id) {
                            $this->jdPayoutSync->recalculateOpenRequest((int) $locked->jd_payout_request_id);
                        }
                    });
                }
            }
        });

        if (! $dryRun) {
            foreach ($affectedSnapshotKeys as $pair) {
                $this->rebuildSnapshot->execute($pair['team_id'], $pair['date']);
                $stats['rebuilt_snapshots']++;
            }
        } else {
            $stats['rebuilt_snapshots'] = count($affectedSnapshotKeys);
        }

        return $stats;
    }
}

