<?php

namespace App\Http\Requests\Orders\Concerns;

use App\Enums\ClosingType;
use App\Enums\ShippingStatus;
use Illuminate\Validation\Rule;

trait OrderPayloadRules
{
    /**
     * Shared validation rules for single order creation, batch creation, and updates.
     *
     * @return array<string, array<int, mixed>|string>
     */
    protected function orderRowRules(bool $requireTeamId = true, string $prefix = ''): array
    {
        $rules = [
            "{$prefix}order_date" => 'required|date',
            "{$prefix}customer_name" => 'required|string|max:150',
            "{$prefix}customer_phone" => 'required|string|max:25',
            "{$prefix}customer_age" => 'nullable|integer|min:1|max:120',
            "{$prefix}customer_address" => 'nullable|string',
            "{$prefix}customer_subdistrict" => 'nullable|string|max:100',
            "{$prefix}customer_city" => 'nullable|string|max:100',
            "{$prefix}customer_province" => 'nullable|string|max:100',
            "{$prefix}customer_postal_code" => 'nullable|string|max:10',
            "{$prefix}shipping_notes" => 'nullable|string|max:255',
            "{$prefix}cs_user_id" => 'required|exists:users,id',
            "{$prefix}advertiser_user_id" => 'nullable|exists:users,id',
            "{$prefix}closing_type" => ['required', Rule::in(ClosingType::values())],
            "{$prefix}lead_source_code" => 'nullable|string|max:100',
            "{$prefix}product_bundle_id" => 'required|exists:product_bundles,id',
            "{$prefix}courier_id" => 'required|exists:couriers,id',
            "{$prefix}tracking_number" => 'nullable|string|max:100',
            "{$prefix}payment_method_id" => 'required|exists:payment_methods,id',
            "{$prefix}shipping_cost" => 'required|numeric|min:0',
            "{$prefix}promo_other_cost" => 'nullable|numeric|min:0',
            "{$prefix}shipping_status" => ['required', Rule::in(ShippingStatus::values())],
        ];

        if ($requireTeamId) {
            return ["{$prefix}team_id" => 'required|exists:teams,id'] + $rules;
        }

        return $rules;
    }
}

