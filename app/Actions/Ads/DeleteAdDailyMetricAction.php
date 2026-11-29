<?php

namespace App\Actions\Ads;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Models\AdDailyMetric;
use App\Models\Team;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeleteAdDailyMetricAction
{
    public function __construct(
        protected RebuildDailySnapshotAction $rebuildSnapshot,
        protected ActivityLogger $activityLogger
    ) {}

    public function execute(AdDailyMetric $metric, Request $request): string
    {
        $metric->loadMissing('advertiser:id,name');
        $metricId = (int) $metric->id;
        $teamId = (int) $metric->team_id;
        $advName = $metric->advertiser?->name ?? 'Umum Tim';
        $before = [
            'metric_date' => $metric->metric_date?->toDateString(),
            'advertiser' => $advName,
            'spend_before_tax' => (float) $metric->spend_before_tax,
            'tax_percent' => (float) $metric->tax_percent,
            'total_spend_with_tax' => (float) $metric->total_spend_with_tax,
            'total_chats' => (int) $metric->total_chats,
        ];

        $metricDate = DB::transaction(function () use ($metricId, $teamId) {
            Team::whereKey($teamId)->lockForUpdate()->first();
            $lockedMetric = AdDailyMetric::withoutGlobalScopes()->whereKey($metricId)->lockForUpdate()->firstOrFail();
            $date = $lockedMetric->metric_date?->toDateString() ?? '';
            $lockedMetric->delete();

            if ($date !== '') {
                $this->rebuildSnapshot->execute($teamId, $date);
            }

            return $date;
        });

        $this->activityLogger->log(
            'ads',
            'ad_spend_deleted',
            "Menghapus data spend iklan {$metricDate} untuk {$advName}",
            [
                'team_id' => $teamId,
                'subject_type' => AdDailyMetric::class,
                'subject_id' => $metricId,
                'subject_label' => "{$metricDate} • {$advName}",
                'before' => $before,
                'request' => $request,
            ]
        );

        return $metricDate;
    }
}

