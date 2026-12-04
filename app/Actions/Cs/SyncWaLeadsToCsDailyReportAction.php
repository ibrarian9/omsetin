<?php

namespace App\Actions\Cs;

use App\Models\CsDailyReport;
use App\Models\CsWaChatExport;
use App\Models\CsWaChatLead;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SyncWaLeadsToCsDailyReportAction
{
    public function __construct(
        protected ActivityLogger $activityLogger
    ) {}

    /**
     * Sync collected daily WA chat leads count into CsDailyReport.incoming_chats.
     *
     * @return array{report: CsDailyReport, count: int, report_date: string}
     */
    public function execute(User $actor, Team $team, User $csUser, string $rawDate, string $countMode = 'matched_only'): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $reportDate = Carbon::parse($rawDate, $tz)->timezone($tz)->toDateString();

        $matchedLeads = CsWaChatLead::withoutGlobalScopes()
            ->where('team_id', $team->id)
            ->where('cs_user_id', $csUser->id)
            ->where('export_date', $reportDate)
            ->withLeadCodeOnly()
            ->get(['cs_phone', 'customer_phone', 'lead_code']);

        $uniqueMatchedCount = $matchedLeads
            ->map(function (CsWaChatLead $lead): string {
                $csPhone = trim((string) ($lead->cs_phone ?? ''));
                $custPhone = trim((string) ($lead->customer_phone ?? ''));
                $identity = $custPhone !== '' ? "p:{$custPhone}" : ('c:' . trim((string) ($lead->lead_code ?? '')));

                return "{$csPhone}|{$identity}";
            })
            ->unique()
            ->count();

        if ($countMode === 'matched_only') {
            $chatCount = $uniqueMatchedCount;
        } else {
            // Only read single-day exports so multi-day range (-sd-) exports never inflate a single date's report count
            $latestSingleDayTotal = (int) (CsWaChatExport::withoutGlobalScopes()
                ->where('team_id', $team->id)
                ->where('cs_user_id', $csUser->id)
                ->whereDate('export_date', $reportDate)
                ->where(function ($q): void {
                    $q->whereNull('original_filename')
                        ->orWhere('original_filename', 'not like', '%-sd-%');
                })
                ->orderByDesc('id')
                ->value('total_chats_in_txt') ?? 0);
            $chatCount = max($uniqueMatchedCount, $latestSingleDayTotal);
        }

        $modeLabel = $countMode === 'matched_only' ? 'chat ber-ID' : 'seluruh chat unik';

        $beforeSnapshot = null;
        $wasUpdate = false;

        $report = DB::transaction(function () use ($team, $csUser, $reportDate, $chatCount, $actor, $modeLabel, &$beforeSnapshot, &$wasUpdate) {
            Team::whereKey($team->id)->lockForUpdate()->first();

            $existing = CsDailyReport::withoutGlobalScopes()
                ->where('team_id', $team->id)
                ->where('report_date', $reportDate)
                ->where('cs_user_id', $csUser->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $wasUpdate = true;
                $beforeSnapshot = [
                    'incoming_chats' => (int) $existing->incoming_chats,
                    'followup_chats' => (int) $existing->followup_chats,
                    'notes' => $existing->notes,
                ];
            }

            $notes = $existing?->notes ?: "Sinkron otomatis dari export WA CS ({$chatCount} {$modeLabel})";

            return CsDailyReport::withoutGlobalScopes()->updateOrCreate(
                [
                    'team_id' => $team->id,
                    'report_date' => $reportDate,
                    'cs_user_id' => $csUser->id,
                ],
                [
                    'incoming_chats' => $chatCount,
                    'followup_chats' => (int) ($existing?->followup_chats ?? 0),
                    'notes' => $notes,
                    'input_by_user_id' => $existing?->input_by_user_id ?? $actor->id,
                    'updated_by_user_id' => $actor->id,
                ]
            );
        });

        $this->activityLogger->log(
            'cs_report',
            $wasUpdate ? 'cs_report_updated' : 'cs_report_created',
            "Menyinkronkan {$chatCount} chat ({$modeLabel}) dari rekap WA CS {$csUser->name} tanggal {$reportDate} ke Report Chat Harian",
            [
                'team_id' => $team->id,
                'subject' => $report,
                'subject_label' => "{$csUser->name} • {$reportDate}",
                'before' => $beforeSnapshot,
                'after' => [
                    'report_date' => $reportDate,
                    'cs' => $csUser->name,
                    'incoming_chats' => $chatCount,
                    'sync_mode' => $countMode,
                ],
                'user' => $actor,
            ]
        );

        return [
            'report' => $report,
            'count' => $chatCount,
            'report_date' => $reportDate,
        ];
    }
}

