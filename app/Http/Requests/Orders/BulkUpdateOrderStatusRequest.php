<?php

namespace App\Http\Requests\Orders;

use App\Enums\ShippingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkUpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'exists:orders,id',
            'shipping_status' => ['required', Rule::in(ShippingStatus::values())],
            'shipping_notes' => 'nullable|string|max:255',
        ];
    }
}

