<?php

namespace App\Actions\Ads;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Models\AdDailyMetric;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpsertAdDailyMetricAction
{
    public function __construct(
        protected RebuildDailySnapshotAction $rebuildSnapshot,
        protected ActivityLogger $activityLogger
    ) {}

    public function executeSingle(array $validated, User $actor, Request $request): void
    {
        $computed = $this->computeSpendPayload($validated, $actor->id);
        $teamId = (int) $validated['team_id'];

        [$metric, $beforeSpend, $wasExisting] = DB::transaction(function () use ($actor, $validated, $teamId, $computed) {
            Team::whereKey($teamId)->lockForUpdate()->first();

            $existingMetric = $this->authorizeEntry($actor, $validated);
            $beforeSpend = $existingMetric ? [
                'spend_before_tax' => (float) $existingMetric->spend_before_tax,
                'tax_percent' => (float) $existingMetric->tax_percent,
                'total_spend_with_tax' => (float) $existingMetric->total_spend_with_tax,
                'total_chats' => (int) $existingMetric->total_chats,
            ] : null;

            $metric = AdDailyMetric::withoutGlobalScopes()->updateOrCreate(
                [
                    'team_id' => $teamId,
                    'metric_date' => $validated['metric_date'],
                    'ad_platform_id' => $validated['ad_platform_id'] ?? null,
                    'advertiser_user_id' => $validated['advertiser_user_id'] ?? null,
                    'campaign_name' => 'ALL',
                ],
                $computed
            );

            $this->rebuildSnapshot->execute($teamId, $validated['metric_date']);

            return [$metric, $beforeSpend, (bool) $existingMetric];
        });

        $advName = !empty($validated['advertiser_user_id'])
            ? (User::whereKey($validated['advertiser_user_id'])->value('name') ?? 'Umum Tim')
            : 'Umum Tim';

        $this->activityLogger->log(
            'ads',
            $wasExisting ? 'ad_spend_updated' : 'ad_spend_created',
            ($wasExisting ? 'Memperbarui' : 'Menginput') . " spend iklan {$validated['metric_date']} untuk {$advName} (Rp " . number_format($computed['total_spend_with_tax'], 0, ',', '.') . ", {$computed['total_chats']} chat)",
            [
                'team_id' => $teamId,
                'subject' => $metric,
                'subject_label' => "{$validated['metric_date']} • {$advName}",
                'before' => $beforeSpend,
                'after' => [
                    'spend_before_tax' => $computed['spend_before_tax'],
                    'tax_percent' => $computed['tax_percent'],
                    'total_spend_with_tax' => $computed['total_spend_with_tax'],
                    'total_chats' => $computed['total_chats'],
                ],
                'request' => $request,
            ]
        );
    }

    public function executeBatch(array $entries, User $actor, Request $request): int
    {
        $affectedDatesByTeam = [];
        $batchByTeam = [];

        DB::transaction(function () use ($entries, $actor, &$affectedDatesByTeam, &$batchByTeam) {
            $batchTeamIds = collect($entries)->pluck('team_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
            if (!empty($batchTeamIds)) {
                Team::whereIn('id', $batchTeamIds)->orderBy('id')->lockForUpdate()->get(['id']);
            }

            foreach ($entries as $entry) {
                $this->authorizeEntry($actor, $entry);
            }

            foreach ($entries as $entry) {
                $computed = $this->computeSpendPayload($entry, $actor->id);

                AdDailyMetric::withoutGlobalScopes()->updateOrCreate(
                    [
                        'team_id' => $entry['team_id'],
                        'metric_date' => $entry['metric_date'],
                        'ad_platform_id' => $entry['ad_platform_id'] ?? null,
                        'advertiser_user_id' => $entry['advertiser_user_id'] ?? null,
                        'campaign_name' => 'ALL',
                    ],
                    $computed
                );

                $teamId = (int) $entry['team_id'];
                $affectedDatesByTeam[$teamId][$entry['metric_date']] = true;
                if (!isset($batchByTeam[$teamId])) {
                    $batchByTeam[$teamId] = ['count' => 0, 'total_spend' => 0.0, 'total_chats' => 0];
                }
                $batchByTeam[$teamId]['count']++;
                $batchByTeam[$teamId]['total_spend'] += $computed['total_spend_with_tax'];
                $batchByTeam[$teamId]['total_chats'] += $computed['total_chats'];
            }

            foreach ($affectedDatesByTeam as $teamId => $dates) {
                foreach (array_keys($dates) as $date) {
                    $this->rebuildSnapshot->execute((int) $teamId, $date);
                }
            }
        });

        foreach ($batchByTeam as $teamId => $stats) {
            $this->activityLogger->log(
                'ads',
                'ad_spend_batch_saved',
                "Input batch {$stats['count']} entri spend iklan (Rp " . number_format($stats['total_spend'], 0, ',', '.') . ", {$stats['total_chats']} chat)",
                [
                    'team_id' => (int) $teamId,
                    'subject_type' => AdDailyMetric::class,
                    'subject_label' => "{$stats['count']} Entri Spend Batch",
                    'after' => [
                        'entries_count' => $stats['count'],
                        'total_spend_with_tax' => round($stats['total_spend'], 2),
                        'total_chats' => $stats['total_chats'],
                    ],
                    'request' => $request,
                ]
            );
        }

        return count($entries);
    }

    /**
     * Validate team & role boundaries for creating/updating AdDailyMetric.
     */
    public function authorizeEntry(User $user, array $entry): ?AdDailyMetric
    {
        $teamId = (int) $entry['team_id'];
        $advUserId = !empty($entry['advertiser_user_id']) ? (int) $entry['advertiser_user_id'] : null;

        $query = AdDailyMetric::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('metric_date', $entry['metric_date'])
            ->where('ad_platform_id', $entry['ad_platform_id'] ?? null)
            ->where('advertiser_user_id', $advUserId)
            ->where('campaign_name', 'ALL');

        if (DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $existingMetric = $query->first([
            'id', 'spend_before_tax', 'tax_percent', 'total_spend_with_tax', 'total_chats',
        ]);

        if ($user->canManageTeamData($teamId)) {
            return $existingMetric;
        }

        $profile = $user->teamPermissionProfile($teamId);
        if (!$profile['has_active_team'] || !$profile['can_input_ads']) {
            abort(403, 'Hanya Advertiser, Junior Dealer, Ketua Tim, Finance tim, Akuntansi, atau Owner yang dapat menginput spend iklan.');
        }

        if ($advUserId !== (int) $user->id) {
            abort(403, 'Sesuai batasan peran Anda, Anda hanya dapat menginput spend iklan untuk akun Anda sendiri.');
        }

        if ($existingMetric) {
            abort(403, 'Spend iklan untuk tanggal tersebut sudah terinput. Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat mengubah atau menghapus data.');
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function computeSpendPayload(array $entry, int $inputByUserId): array
    {
        $spendBeforeTax = (float) $entry['spend_before_tax'];
        $taxPercent = array_key_exists('tax_percent', $entry) && $entry['tax_percent'] !== null
            ? (float) $entry['tax_percent']
            : 1.00;
        $taxAmount = round($spendBeforeTax * ($taxPercent / 100), 2);
        $totalSpendWithTax = round($spendBeforeTax + $taxAmount, 2);
        $totalChats = (int) $entry['total_chats'];

        return [
            'spend_before_tax' => $spendBeforeTax,
            'tax_percent' => $taxPercent,
            'tax_amount' => $taxAmount,
            'total_spend_with_tax' => $totalSpendWithTax,
            'total_chats' => $totalChats,
            'cost_per_chat' => $totalChats > 0 ? round($totalSpendWithTax / $totalChats, 2) : 0.00,
            'input_by_user_id' => $inputByUserId,
        ];
    }
}

