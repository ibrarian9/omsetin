<?php

namespace App\Http\Requests\Ads;

use Illuminate\Foundation\Http\FormRequest;

class ParseAdDailyMetricRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, string>
     */
    public function rules(): array
    {
        return [
            'raw_text' => 'required|string|min:5|max:250000',
            'mode' => 'nullable|in:ai,local',
            'model' => 'nullable|string|max:150',
            'team_id' => 'nullable|exists:teams,id',
            'default_advertiser_user_id' => 'nullable|exists:users,id',
            'default_ad_platform_id' => 'nullable|exists:ad_platforms,id',
            'default_tax_percent' => 'nullable|numeric|min:0|max:100',
        ];
    }
}

