<?php

namespace App\Http\Requests\Orders;

use App\Http\Requests\Orders\Concerns\OrderPayloadRules;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderRequest extends FormRequest
{
    use OrderPayloadRules;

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
        return $this->orderRowRules(requireTeamId: false);
    }
}

