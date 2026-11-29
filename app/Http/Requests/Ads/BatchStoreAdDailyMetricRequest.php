<?php

namespace App\Http\Requests\Ads;

use App\Http\Requests\Ads\Concerns\AdDailyMetricPayloadRules;
use Illuminate\Foundation\Http\FormRequest;

class BatchStoreAdDailyMetricRequest extends FormRequest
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
        return array_merge(
            ['entries' => 'required|array|min:1'],
            $this->adMetricEntryRules('entries.*.')
        );
    }
}

