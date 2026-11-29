<?php

namespace App\Actions\Orders;

use App\Concerns\TeamScope;
use App\Models\Order;
use App\Models\OrderChecklist;
use App\Services\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpdateOrderChecklistAction
{
    public function __construct(
        protected ActivityLogger $activityLogger
    ) {}

    public function execute(Order $order, string $field, bool $value, ?int $actorId, Request $request): void
    {
        $column = match ($field) {
            'crm_order' => 'crm_order_at',
            'crm_repeat' => 'crm_repeat_at',
            'crm_fu' => 'crm_fu_at',
            'crm_fu_db' => 'crm_fu_db_at',
            'resi_sent' => 'resi_sent_at',
            'delivered_to_cust' => 'delivered_to_cust_at',
            'delivered_in_app' => 'delivered_in_app_at',
        };

        $beforeChecked = DB::transaction(function () use ($order, $column, $value, $actorId) {
            Order::withoutGlobalScope(TeamScope::class)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $checklist = OrderChecklist::where('order_id', $order->id)->lockForUpdate()->first();
            if (!$checklist) {
                try {
                    $checklist = OrderChecklist::create(['order_id' => $order->id]);
                } catch (UniqueConstraintViolationException) {
                    $checklist = OrderChecklist::where('order_id', $order->id)->lockForUpdate()->firstOrFail();
                }
            }

            $before = (bool) $checklist->{$column};
            $checklist->update([
                $column => $value ? now() : null,
                'updated_by_user_id' => $actorId,
            ]);

            return $before;
        });

        $this->activityLogger->log(
            'order',
            'order_checklist_updated',
            "Checklist {$field} pada order {$order->order_number} " . ($value ? 'dicentang' : 'dibatalkan'),
            [
                'team_id' => $order->team_id,
                'subject' => $order,
                'subject_label' => $order->order_number,
                'before' => [$field => $beforeChecked],
                'after' => [$field => $value],
                'request' => $request,
            ]
        );
    }
}

