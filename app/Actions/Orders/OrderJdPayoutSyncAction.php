<?php

namespace App\Actions\Orders;

use App\Concerns\TeamScope;
use App\Models\JdPayoutRequest;
use App\Models\Order;
use App\Models\Team;
use App\Models\TeamUser;

class OrderJdPayoutSyncAction
{
    public function isMemberJuniorDealer(?Team $team, ?int $advertiserUserId): bool
    {
        if (!$advertiserUserId || !$team) {
            return false;
        }
        if ((int) $team->leader_user_id === (int) $advertiserUserId) {
            return false;
        }

        $member = $team->relationLoaded('activeMembers')
            ? $team->activeMembers->firstWhere('id', (int) $advertiserUserId)
            : null;

        if ($member) {
            return $member->pivot?->team_role !== 'leader'
                && (bool) ($member->pivot?->is_junior_dealer ?? false);
        }

        return TeamUser::where('team_id', $team->id)
            ->where('user_id', (int) $advertiserUserId)
            ->where('is_active', true)
            ->where('team_role', '!=', 'leader')
            ->where('is_junior_dealer', true)
            ->exists();
    }

    public function syncOpenRequest(Order $order): void
    {
        if (!$order->jd_payout_request_id) {
            return;
        }

        $payoutReq = JdPayoutRequest::withoutGlobalScopes()
            ->whereKey($order->jd_payout_request_id)
            ->lockForUpdate()
            ->first();

        if (!$payoutReq || $payoutReq->status === 'transferred') {
            return;
        }

        if ($order->shipping_status !== 'terkirim' && $order->jd_payout_status !== 'sudah_tf') {
            $order->update(['jd_payout_request_id' => null]);
        }

        $this->recalculateLockedRequest($payoutReq);
    }

    public function recalculateOpenRequest(int $payoutRequestId): void
    {
        $payoutReq = JdPayoutRequest::withoutGlobalScopes()
            ->whereKey($payoutRequestId)
            ->lockForUpdate()
            ->first();

        if (!$payoutReq || $payoutReq->status === 'transferred') {
            return;
        }

        $this->recalculateLockedRequest($payoutReq);
    }

    protected function recalculateLockedRequest(JdPayoutRequest $payoutReq): void
    {
        $reqOrders = Order::withoutGlobalScope(TeamScope::class)
            ->where('jd_payout_request_id', $payoutReq->id)
            ->lockForUpdate()
            ->get(['id', 'gross_profit']);

        $grossProfitAmount = round((float) $reqOrders->sum('gross_profit'), 2);
        $payoutReq->update([
            'orders_count' => $reqOrders->count(),
            'gross_profit_amount' => $grossProfitAmount,
            'requested_amount' => max(0.0, $grossProfitAmount),
            'status' => $reqOrders->isEmpty() ? 'rejected' : $payoutReq->status,
        ]);
    }
}

