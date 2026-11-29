<?php

namespace App\Http\Requests\Ads;

use App\Http\Requests\Ads\Concerns\AdDailyMetricPayloadRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreAdDailyMetricRequest extends FormRequest
{
    use AdDailyMetricPayloadRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return $this->adMetricEntryRules();
    }
}

