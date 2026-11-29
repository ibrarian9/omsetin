<?php

namespace App\Http\Requests\Orders;

use App\Http\Requests\Orders\Concerns\OrderPayloadRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    use OrderPayloadRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->orderRowRules(requireTeamId: true);
    }
}

