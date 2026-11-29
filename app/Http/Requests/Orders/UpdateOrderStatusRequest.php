<?php

namespace App\Http\Requests\Orders;

use App\Enums\ShippingStatus;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStatusRequest extends FormRequest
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
            'shipping_status' => ['required', Rule::in(ShippingStatus::values())],
            'shipping_notes' => 'nullable|string|max:255',
        ];
    }
}

