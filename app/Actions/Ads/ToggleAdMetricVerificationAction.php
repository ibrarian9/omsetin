<?php

namespace App\Actions\Ads;

use App\Models\AdDailyMetric;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ToggleAdMetricVerificationAction
{
    public function __construct(
        protected ActivityLogger $activityLogger
    ) {}

    public function execute(AdDailyMetric $metric, Request $request): void
    {
        [$lockedMetric, $wasVerified] = DB::transaction(function () use ($metric) {
            $lockedMetric = AdDailyMetric::withoutGlobalScopes()
                ->whereKey($metric->id)
                ->lockForUpdate()
                ->firstOrFail();

            $wasVerified = (bool) $lockedMetric->verified_by_accounting_at;
            $lockedMetric->update([
                'verified_by_accounting_at' => $wasVerified ? null : now(),
            ]);

            return [$lockedMetric, $wasVerified];
        });

        $dateStr = $lockedMetric->metric_date->toDateString();

        $this->activityLogger->log(
            'ads',
            $wasVerified ? 'ad_spend_unverified' : 'ad_spend_verified',
            ($wasVerified ? 'Membatalkan verifikasi' : 'Memverifikasi') . " spend iklan tanggal {$dateStr}",
            [
                'team_id' => (int) $lockedMetric->team_id,
                'subject' => $lockedMetric,
                'subject_label' => $dateStr,
                'before' => ['verified' => $wasVerified],
                'after' => ['verified' => !$wasVerified],
                'request' => $request,
            ]
        );
    }
}

