<?php

namespace App\Actions\Cs;

use App\Models\CsWaChatExport;
use App\Models\CsWaChatLead;
use App\Models\CsWhatsappSession;
use App\Models\Customer;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NineRouterWaChatAnalyzerService;
use App\Services\WhatsAppBridgeService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExportAndAnalyzeWaChatsAction
{
    public function __construct(
        protected WhatsAppBridgeService $bridge,
        protected NineRouterWaChatAnalyzerService $analyzer,
        protected FormatWaLeadsTxtAction $txtFormatter,
        protected ActivityLogger $activityLogger,
    ) {}

    /**
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    public function execute(
        User $actor,
        Team $team,
        User $csUser,
        CsWhatsappSession $session,
        array $validated,
        ?UploadedFile $txtFile = null
    ): array {
        [$startDate, $endDate] = $this->bridge->normalizeDateRange(
            isset($validated['start_date']) ? (string) $validated['start_date'] : null,
            isset($validated['end_date']) ? (string) $validated['end_date'] : null,
            isset($validated['export_date']) ? (string) $validated['export_date'] : null
        );
        $exportDate = $endDate;
        $dateRangeLabel = $startDate === $endDate ? $startDate : "{$startDate} s/d {$endDate}";
        $sourceType = (string) $validated['source_type'];
        $inputCsPhone = $this->normalizeOptionalPhone($validated['cs_phone'] ?? null);

        $rawText = '';
        $originalFilename = null;
        $bridgeCsPhone = null;
        $databaseFile = null;

        if ($sourceType === 'wa_bridge') {
            $bridgeRes = $this->bridge->exportTextChats($session->session_key, $startDate, $csUser->name, $endDate);
            if (!($bridgeRes['reachable'] ?? false) || !($bridgeRes['ok'] ?? false)) {
                throw ValidationException::withMessages([
                    'wa_bridge' => $bridgeRes['error'] ?? 'Gagal mengambil chat teks dari WA Business Bridge.',
                ]);
            }

            $rawText = (string) ($bridgeRes['txt_content'] ?? '');
            $bridgeCsPhone = $this->normalizeOptionalPhone($bridgeRes['cs_phone'] ?? null);
            $databaseFile = !empty($bridgeRes['database_file']) ? (string) $bridgeRes['database_file'] : null;
            $originalFilename = $startDate === $endDate
                ? "wa-text-{$session->session_key}-{$endDate}.txt"
                : "wa-text-{$session->session_key}-{$startDate}-sd-{$endDate}.txt";

            $session->update([
                'status' => (string) ($bridgeRes['status'] ?? $session->status),
                'cs_phone' => $bridgeCsPhone ?? $session->cs_phone,
                'cs_wa_name' => $bridgeRes['cs_name'] ?? $session->cs_wa_name,
                'last_synced_at' => now(),
                'last_error' => null,
            ]);

            if ((int) ($bridgeRes['chat_count'] ?? 0) === 0) {
                $availableDates = collect($bridgeRes['available_dates'] ?? [])
                    ->pluck('date')
                    ->filter()
                    ->values();
                $rangeNote = $availableDates->isNotEmpty()
                    ? " Data tersedia tgl {$availableDates->last()} s/d {$availableDates->first()}."
                    : '';

                throw ValidationException::withMessages([
                    'wa_bridge' => "Belum ada chat terekam pada tanggal {$dateRangeLabel} di WA {$csUser->name}.{$rangeNote} Coba klik Tarik Riwayat atau pakai Upload .txt.",
                ]);
            }
        } elseif ($sourceType === 'txt_upload') {
            if (!$txtFile) {
                throw ValidationException::withMessages([
                    'txt_file' => 'Silakan pilih file .txt hasil export chat WhatsApp Business terlebih dahulu.',
                ]);
            }
            $originalFilename = Str::limit((string) $txtFile->getClientOriginalName(), 180, '');
            $rawText = (string) $txtFile->get();
        } else {
            $rawText = (string) ($validated['raw_text'] ?? '');
            $originalFilename = "wa-paste-{$session->session_key}-{$exportDate}.txt";
        }

        if (trim($rawText) === '') {
            throw ValidationException::withMessages([
                'raw_text' => 'Isi chat teks kosong. Pastikan chat teks hari itu sudah tersedia sebelum dianalisis.',
            ]);
        }

        $profile = $actor->teamPermissionProfile((int) $team->id);
        $canOverrideAi = (bool) ($profile['can_manage_ai_settings'] ?? false);

        $effectiveCsPhone = $bridgeCsPhone ?? $inputCsPhone ?? $this->normalizeOptionalPhone($session->cs_phone);

        $analysis = $this->analyzer->analyzeChatText($rawText, [
            'mode' => $validated['mode'] ?? 'ai',
            'model' => $validated['model'] ?? null,
            'cs_phone' => $effectiveCsPhone,
            'original_filename' => $originalFilename ?? '',
            'base_url' => $canOverrideAi ? ($validated['base_url'] ?? null) : null,
            'api_key' => $canOverrideAi ? ($validated['api_key'] ?? null) : null,
        ]);

        $rawItems = is_array($analysis['items'] ?? null) ? $analysis['items'] : [];
        $cleanTxt = (string) ($analysis['clean_txt'] ?? '');
        $finalCsPhone = $this->normalizeOptionalPhone($analysis['cs_phone'] ?? $effectiveCsPhone);

        if ($cleanTxt === '') {
            throw ValidationException::withMessages([
                'raw_text' => 'Tidak ada pesan teks yang tersisa setelah menyaring lampiran media.',
            ]);
        }

        $dedupedItems = [];
        foreach ($rawItems as $row) {
            if (!is_array($row)) {
                continue;
            }
            $code = trim((string) ($row['lead_code'] ?? ''));
            if ($code === '' || $code === '-') {
                continue;
            }
            $rowCustPhone = $this->normalizeOptionalPhone($row['customer_phone'] ?? null);
            $rowCsPhone = $this->normalizeOptionalPhone($row['cs_phone'] ?? $finalCsPhone);
            $rawItemDate = isset($row['chat_date']) && is_string($row['chat_date']) ? trim($row['chat_date']) : '';
            $rowDate = ($rawItemDate !== '' && $rawItemDate >= $startDate && $rawItemDate <= $endDate)
                ? $rawItemDate
                : $exportDate;

            $dedupKey = $rowCustPhone !== null
                ? "{$rowDate}|phone|{$rowCustPhone}|" . ($rowCsPhone ?? '')
                : "{$rowDate}|code|{$code}|" . ($rowCsPhone ?? '');
            $dedupedItems[$dedupKey] = $row;
        }
        $items = array_values($dedupedItems);

        $rawIgnored = is_array($analysis['ignored_items'] ?? null) ? $analysis['ignored_items'] : [];
        $ignoredChats = [];
        foreach ($rawIgnored as $ignRow) {
            if (!is_array($ignRow)) {
                continue;
            }
            $ignCustPhone = $this->normalizeOptionalPhone($ignRow['customer_phone'] ?? null);
            $ignCsPhone = $this->normalizeOptionalPhone($ignRow['cs_phone'] ?? $finalCsPhone);
            $rawIgnDate = isset($ignRow['chat_date']) && is_string($ignRow['chat_date']) ? trim($ignRow['chat_date']) : '';
            $ignDate = ($rawIgnDate !== '' && $rawIgnDate >= $startDate && $rawIgnDate <= $endDate)
                ? $rawIgnDate
                : $exportDate;

            $validDayKey = $ignCustPhone !== null
                ? "{$ignDate}|phone|{$ignCustPhone}|" . ($ignCsPhone ?? '')
                : null;
            if ($validDayKey !== null && isset($dedupedItems[$validDayKey])) {
                continue;
            }

            $ignDedupKey = $ignCustPhone !== null
                ? "{$ignDate}|phone|{$ignCustPhone}|" . ($ignCsPhone ?? '')
                : "{$ignDate}|snippet|" . mb_strtolower(trim((string) ($ignRow['top_snippet'] ?? $ignRow['customer_name'] ?? ''))) . '|' . ($ignCsPhone ?? '');

            $ignoredChats[$ignDedupKey] = [
                'chat_date' => $ignDate,
                'customer_phone' => $ignCustPhone,
                'customer_phone_raw' => !empty($ignRow['customer_phone_raw']) ? Str::limit((string) $ignRow['customer_phone_raw'], 60, '') : $ignCustPhone,
                'customer_name' => !empty($ignRow['customer_name']) ? Str::limit((string) $ignRow['customer_name'], 120, '') : null,
                'cs_phone' => $ignCsPhone,
                'first_message_time' => !empty($ignRow['first_message_time']) ? Str::limit((string) $ignRow['first_message_time'], 20, '') : null,
                'top_snippet' => !empty($ignRow['top_snippet']) ? Str::limit((string) $ignRow['top_snippet'], 240, '') : null,
                'extraction_source' => (string) ($ignRow['extraction_source'] ?? 'ai'),
                'ignore_reason' => Str::limit(trim((string) ($ignRow['ignore_reason'] ?? 'Tidak ditemukan kode ID 4-10 digit pada pesan Customer.')), 260, ''),
            ];
            if (count($ignoredChats) >= 200) {
                break;
            }
        }
        $ignoredChatsList = array_values($ignoredChats);

        $matchedCount = count($items);
        $totalChatsInTxt = max($matchedCount + count($ignoredChatsList), (int) ($analysis['total_chats_in_txt'] ?? $matchedCount));
        $unmatchedCount = max(count($ignoredChatsList), $totalChatsInTxt - $matchedCount);

        $formattedTxt = $this->txtFormatter->format($items, true, $finalCsPhone);
        $phoneFolder = $finalCsPhone ? "phone-{$finalCsPhone}" : "cs-{$csUser->id}";
        $storagePath = "wa-exports/{$team->id}/{$phoneFolder}/{$exportDate}/cs-{$csUser->id}-" . now()->format('His') . '-' . Str::lower(Str::random(6)) . '.txt';
        Storage::disk('local')->put($storagePath, $formattedTxt);

        $export = DB::transaction(function () use (
            $team,
            $csUser,
            $session,
            $startDate,
            $endDate,
            $exportDate,
            $finalCsPhone,
            $sourceType,
            $originalFilename,
            $storagePath,
            $analysis,
            $totalChatsInTxt,
            $matchedCount,
            $unmatchedCount,
            $actor,
            $items,
            $ignoredChatsList
        ): CsWaChatExport {
            // Serialize concurrent WA exports for the same team to avoid double cs_wa_chat_leads inserts
            Team::query()->whereKey($team->id)->lockForUpdate()->first();

            if ($finalCsPhone && (!$session->cs_phone || $sourceType !== 'wa_bridge')) {
                $session->update(['cs_phone' => $finalCsPhone]);
            }

            // Purge any legacy un-IDed rows for this CS & phone slot so switching numbers never overwrites another phone's data
            $purgeQuery = CsWaChatLead::withoutGlobalScopes()
                ->where('team_id', $team->id)
                ->where('cs_user_id', $csUser->id)
                ->whereBetween('export_date', [$startDate, $endDate]);

            if ($finalCsPhone !== null) {
                $purgeQuery->where(function ($q) use ($finalCsPhone): void {
                    $q->where('cs_phone', $finalCsPhone)->orWhereNull('cs_phone');
                });
            } else {
                $purgeQuery->whereNull('cs_phone');
            }

            $purgeQuery
                ->where(function ($q): void {
                    $q->where('has_lead_code', false)
                        ->orWhereNull('lead_code')
                        ->orWhere('lead_code', '');
                })
                ->delete();

            $exportRecord = CsWaChatExport::create([
                'team_id' => $team->id,
                'cs_user_id' => $csUser->id,
                'cs_whatsapp_session_id' => $session->id,
                'export_date' => $exportDate,
                'cs_phone' => $finalCsPhone,
                'source_type' => $sourceType,
                'original_filename' => $originalFilename,
                'txt_storage_path' => $storagePath,
                'total_chats_in_txt' => $totalChatsInTxt,
                'matched_id_count' => $matchedCount,
                'unmatched_count' => $unmatchedCount,
                'ignored_chats_json' => !empty($ignoredChatsList) ? $ignoredChatsList : null,
                'analysis_source' => (string) ($analysis['source'] ?? '9router_ai'),
                'ai_model_used' => Str::limit((string) ($analysis['model_used'] ?? ''), 120, ''),
                'ai_error' => !empty($analysis['ai_error']) ? Str::limit((string) $analysis['ai_error'], 500, '') : null,
                'analyzed_at' => now(),
                'created_by_user_id' => $actor->id,
            ]);

            foreach ($items as $item) {
                $customerPhone = $this->normalizeOptionalPhone($item['customer_phone'] ?? null);
                $leadCode = !empty($item['lead_code']) ? Str::limit((string) $item['lead_code'], 40, '') : null;
                if ($leadCode === null) {
                    continue;
                }
                $rowCsPhone = $this->normalizeOptionalPhone($item['cs_phone'] ?? $finalCsPhone);
                $rawItemDate = isset($item['chat_date']) && is_string($item['chat_date']) ? trim($item['chat_date']) : '';
                $leadDate = ($rawItemDate !== '' && $rawItemDate >= $startDate && $rawItemDate <= $endDate)
                    ? $rawItemDate
                    : $exportDate;

                $attributes = [
                    'export_id' => $exportRecord->id,
                    'lead_code' => $leadCode,
                    'has_lead_code' => true,
                    'customer_phone_raw' => !empty($item['customer_phone_raw']) ? Str::limit((string) $item['customer_phone_raw'], 60, '') : $customerPhone,
                    'customer_name' => !empty($item['customer_name']) ? Str::limit((string) $item['customer_name'], 120, '') : null,
                    'cs_phone' => $rowCsPhone,
                    'first_message_time' => !empty($item['first_message_time']) ? Str::limit((string) $item['first_message_time'], 20, '') : null,
                    'top_snippet' => !empty($item['top_snippet']) ? Str::limit((string) $item['top_snippet'], 300, '') : null,
                    'extraction_source' => (string) ($item['extraction_source'] ?? 'ai'),
                ];

                $this->upsertLeadRow(
                    $team->id,
                    $csUser->id,
                    $leadDate,
                    $leadCode,
                    $customerPhone,
                    $rowCsPhone,
                    $attributes
                );
            }

            return $exportRecord;
        });

        $this->activityLogger->log(
            'cs_wa_export',
            'cs_wa_chats_analyzed',
            "Mengekspor & menganalisis {$export->total_chats_in_txt} chat teks WA CS {$csUser->name} ({$dateRangeLabel}): {$matchedCount} ber-ID terbaru valid, {$unmatchedCount} diabaikan",
            [
                'team_id' => $team->id,
                'subject' => $export,
                'subject_label' => "{$csUser->name} • {$exportDate}",
                'after' => [
                    'export_date' => $exportDate,
                    'source_type' => $sourceType,
                    'cs_phone' => $finalCsPhone,
                    'matched_id_count' => $matchedCount,
                    'unmatched_count' => $unmatchedCount,
                    'analysis_source' => $export->analysis_source,
                ],
                'user' => $actor,
            ]
        );

        return [
            'ok' => true,
            'export_id' => $export->id,
            'cs_user_id' => $csUser->id,
            'export_date' => $exportDate,
            'cs_phone' => $finalCsPhone,
            'database_file' => $databaseFile ?? ($finalCsPhone ? "phone-{$finalCsPhone}.sqlite" : null),
            'source_type' => $sourceType,
            'analysis_source' => $export->analysis_source,
            'used_fallback' => (bool) ($analysis['used_fallback'] ?? false),
            'model_used' => $export->ai_model_used,
            'ai_error' => $export->ai_error,
            'total_chats_in_txt' => $export->total_chats_in_txt,
            'matched_id_count' => $matchedCount,
            'unmatched_count' => $unmatchedCount,
            'ignored_chats' => $ignoredChatsList,
            'clean_txt_preview' => mb_substr($formattedTxt, 0, 12000),
            'download_txt_url' => route('cs-activity.wa.exports.download-txt', $export->id),
        ];
    }

    /**
     * Upsert a single valid lead row while purging any stale duplicate rows for the same day/slot.
     *
     * @param array<string, mixed> $attributes
     */
    protected function upsertLeadRow(
        int $teamId,
        int $csUserId,
        string $leadDate,
        string $leadCode,
        ?string $customerPhone,
        ?string $rowCsPhone,
        array $attributes
    ): void {
        $existingQuery = CsWaChatLead::withoutGlobalScopes()
            ->where('team_id', $teamId)
            ->where('export_date', $leadDate);

        if ($customerPhone !== null) {
            $existingQuery->where('customer_phone', $customerPhone);
        } else {
            $existingQuery
                ->where(function ($q): void {
                    $q->whereNull('customer_phone')->orWhere('customer_phone', '');
                })
                ->where('has_lead_code', true)
                ->where('lead_code', $leadCode);
        }

        if ($rowCsPhone !== null) {
            $existingQuery->where(function ($q) use ($rowCsPhone, $csUserId): void {
                $q->where('cs_phone', $rowCsPhone)
                    ->orWhere(function ($q2) use ($csUserId): void {
                        $q2->where('cs_user_id', $csUserId)
                            ->where(function ($q3): void {
                                $q3->whereNull('cs_phone')->orWhere('cs_phone', '');
                            });
                    });
            });
        } else {
            $existingQuery
                ->where('cs_user_id', $csUserId)
                ->where(function ($q): void {
                    $q->whereNull('cs_phone')->orWhere('cs_phone', '');
                });
        }

        $matches = $existingQuery->orderByDesc('id')->get();
        $primary = $matches->first();

        if ($primary) {
            if ($matches->count() > 1) {
                $staleIds = $matches->slice(1)->pluck('id')->all();
                CsWaChatLead::withoutGlobalScopes()->whereIn('id', $staleIds)->delete();
            }

            $primary->update(array_merge($attributes, [
                'cs_user_id' => $csUserId,
                'export_date' => $leadDate,
                'customer_phone' => $customerPhone,
            ]));

            return;
        }

        CsWaChatLead::withoutGlobalScopes()->create(array_merge($attributes, [
            'team_id' => $teamId,
            'cs_user_id' => $csUserId,
            'export_date' => $leadDate,
            'customer_phone' => $customerPhone,
        ]));
    }

    protected function normalizeOptionalPhone(?string $raw): ?string
    {
        return Customer::normalizeOptionalPhone($raw, true, 30);
    }
}

