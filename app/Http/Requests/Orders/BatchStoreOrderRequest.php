<?php

namespace App\Http\Requests\Orders;

use App\Http\Requests\Orders\Concerns\OrderPayloadRules;
use Illuminate\Foundation\Http\FormRequest;

class BatchStoreOrderRequest extends FormRequest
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
        return array_merge(
            ['orders' => 'required|array|min:1'],
            $this->orderRowRules(requireTeamId: true, prefix: 'orders.*.')
        );
    }
}

