<?php

namespace App\Actions\Orders;

use App\Concerns\TeamScope;
use App\Models\AdDailyMetric;
use App\Models\JdPayoutRequest;
use App\Models\Order;
use App\Models\TeamUser;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarkJdOrdersTransferredAction
{
    public function __construct(
        protected ActivityLogger $activityLogger
    ) {}

    /**
     * Record JD profit transfer (Sudah Dicairkan / TF) for eligible delivered JD orders.
     *
     * @param array<int, int|string> $orderIds
     */
    public function execute(
        array $orderIds,
        ?string $transferReference,
        ?string $notes,
        User $actor,
        Request $request
    ): int {
        $transferredCount = 0;

        DB::transaction(function () use ($orderIds, $transferReference, $notes, $actor, $request, &$transferredCount) {
            $lockedOrders = Order::withoutGlobalScope(TeamScope::class)
                ->whereIn('id', $orderIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($lockedOrders->isEmpty()) {
                throw ValidationException::withMessages([
                    'order_ids' => 'Order yang dipilih tidak ditemukan.',
                ]);
            }

            foreach ($lockedOrders as $lockedOrder) {
                if (!$actor->canMarkOrderJdPayout($lockedOrder)) {
                    abort(403, 'Anda hanya dapat menandai pencairan dana untuk order Junior Dealer milik Anda sendiri atau tim yang Anda kelola.');
                }
            }

            $this->ensureAllOrdersEligible($lockedOrders);

            $ordersToTransfer = $lockedOrders->where('jd_payout_status', '!=', 'sudah_tf')->values();
            if ($ordersToTransfer->isEmpty()) {
                throw ValidationException::withMessages([
                    'order_ids' => 'Semua order yang dipilih sudah ditandai Sudah Dicairkan sebelumnya.',
                ]);
            }

            $transferredCount = $ordersToTransfer->count();
            $now = now();
            $userId = (int) $actor->id;
            $ref = is_string($transferReference) && trim($transferReference) !== ''
                ? trim($transferReference)
                : null;
            $cleanNotes = is_string($notes) && trim($notes) !== ''
                ? trim($notes)
                : 'Dicatat cair melalui Daftar Order';

            $grouped = $ordersToTransfer->groupBy(fn ($o) => "{$o->team_id}_{$o->advertiser_user_id}");
            $prefix = 'CAIR-' . $now->format('Ymd') . '-';

            $latestCode = JdPayoutRequest::withoutGlobalScopes()
                ->where('request_code', 'like', $prefix . '%')
                ->orderByDesc('request_code')
                ->lockForUpdate()
                ->value('request_code');

            $seq = 1;
            if ($latestCode && preg_match('/-(\d+)$/', (string) $latestCode, $m)) {
                $seq = ((int) $m[1]) + 1;
            }

            foreach ($grouped as $groupOrders) {
                $firstOrder = $groupOrders->first();
                $periodStart = $groupOrders->min('order_date');
                $periodEnd = $groupOrders->max('order_date');
                $grossProfitAmount = round((float) $groupOrders->sum('gross_profit'), 2);

                $adSpendRef = (float) AdDailyMetric::withoutGlobalScopes()
                    ->where('team_id', $firstOrder->team_id)
                    ->where('advertiser_user_id', $firstOrder->advertiser_user_id)
                    ->whereBetween('metric_date', [$periodStart, $periodEnd])
                    ->sum('total_spend_with_tax');

                do {
                    $code = $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
                    $seq++;
                } while (JdPayoutRequest::withoutGlobalScopes()->where('request_code', $code)->exists());

                $payoutLog = JdPayoutRequest::create([
                    'request_code' => $code,
                    'team_id' => $firstOrder->team_id,
                    'advertiser_user_id' => $firstOrder->advertiser_user_id,
                    'requested_by_user_id' => $userId,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'orders_count' => $groupOrders->count(),
                    'gross_profit_amount' => $grossProfitAmount,
                    'ad_spend_reference' => round($adSpendRef, 2),
                    'requested_amount' => max(0.0, $grossProfitAmount),
                    'notes' => $cleanNotes,
                    'status' => 'transferred',
                    'approved_ready_by_user_id' => $userId,
                    'approved_ready_at' => $now,
                    'transferred_by_user_id' => $userId,
                    'transferred_at' => $now,
                    'transfer_reference' => $ref,
                ]);

                foreach ($groupOrders as $order) {
                    $order->update([
                        'jd_payout_status' => 'sudah_tf',
                        'jd_payout_request_id' => $payoutLog->id,
                        'jd_eligible_at' => $order->jd_eligible_at ?? $now,
                        'jd_eligible_by_user_id' => $order->jd_eligible_by_user_id ?? $userId,
                        'jd_transferred_at' => $now,
                        'jd_transferred_by_user_id' => $userId,
                        'jd_transfer_reference' => $ref ?: $order->jd_transfer_reference,
                    ]);
                }

                $this->activityLogger->log(
                    'finance',
                    'jd_payout_transferred',
                    "Mencatat pencairan JD {$code} untuk {$groupOrders->count()} order (Rp " . number_format($grossProfitAmount, 0, ',', '.') . ")",
                    [
                        'team_id' => (int) $firstOrder->team_id,
                        'subject' => $payoutLog,
                        'subject_label' => $code,
                        'after' => [
                            'request_code' => $code,
                            'orders_count' => $groupOrders->count(),
                            'gross_profit_amount' => $grossProfitAmount,
                            'transfer_reference' => $ref,
                        ],
                        'request' => $request,
                    ]
                );
            }
        });

        return $transferredCount;
    }

    /**
     * Validate that every selected order belongs to an active Junior Dealer and has already been delivered.
     */
    protected function ensureAllOrdersEligible($orders): void
    {
        $teamIds = $orders->pluck('team_id')->filter()->unique()->values();
        $jdKeys = TeamUser::whereIn('team_id', $teamIds)
            ->where('is_active', true)
            ->where('is_junior_dealer', true)
            ->where('team_role', '!=', 'leader')
            ->get(['team_id', 'user_id'])
            ->map(fn ($tu) => "{$tu->team_id}_{$tu->user_id}")
            ->flip();

        $nonJd = $orders->filter(function ($o) use ($jdKeys) {
            if (!$o->advertiser_user_id || $o->cogs_tier === 'entry_dealer') {
                return true;
            }

            return !$jdKeys->has("{$o->team_id}_{$o->advertiser_user_id}");
        });

        if ($nonJd->isNotEmpty()) {
            $sampleList = $nonJd->take(3)->pluck('order_number')->implode(', ');
            throw ValidationException::withMessages([
                'order_ids' => "Order {$sampleList} bukan milik Junior Dealer (status JD Modal Sendiri belum aktif). Hanya order JD yang dapat dicairkan.",
            ]);
        }

        $notDelivered = $orders->where('shipping_status', '!=', 'terkirim');
        if ($notDelivered->isNotEmpty()) {
            $sampleList = $notDelivered->take(3)->pluck('order_number')->implode(', ');
            throw ValidationException::withMessages([
                'order_ids' => "Order {$sampleList} belum berstatus Terkirim (paket belum sampai). Hanya order dengan paket sudah sampai yang bisa dicatat cair / TF.",
            ]);
        }
    }
}

