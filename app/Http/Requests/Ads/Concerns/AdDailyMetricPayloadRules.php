<?php

namespace App\Http\Requests\Ads\Concerns;

trait AdDailyMetricPayloadRules
{
    /**
     * Shared validation rules for single and batch ad daily spend entries.
     *
     * @return array<string, string>
     */
    protected function adMetricEntryRules(string $prefix = ''): array
    {
        return [
            "{$prefix}team_id" => 'required|exists:teams,id',
            "{$prefix}metric_date" => 'required|date',
            "{$prefix}ad_platform_id" => 'nullable|exists:ad_platforms,id',
            "{$prefix}advertiser_user_id" => 'nullable|exists:users,id',
            "{$prefix}spend_before_tax" => 'required|numeric|min:0',
            "{$prefix}tax_percent" => 'nullable|numeric|min:0',
            "{$prefix}total_chats" => 'required|integer|min:0',
        ];
    }
}

