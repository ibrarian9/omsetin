<?php

namespace App\Http\Requests\Orders;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderChecklistRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Order|null $order */
        $order = $this->route('order');

        return $order !== null && (bool) $this->user()?->canManageTeamData((int) $order->team_id);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'field' => 'required|in:crm_order,crm_repeat,crm_fu,crm_fu_db,resi_sent,delivered_to_cust,delivered_in_app',
            'value' => 'required|boolean',
        ];
    }
}

