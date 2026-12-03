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

        $cleanTxt = (string) ($analysis['clean_txt'] ?? '');
        $finalCsPhone = $this->normalizeOptionalPhone($analysis['cs_phone'] ?? $effectiveCsPhone);

        if ($cleanTxt === '') {
            throw ValidationException::withMessages([
                'raw_text' => 'Tidak ada pesan teks yang tersisa setelah menyaring lampiran media.',
            ]);
        }

        $rawItems = is_array($analysis['items'] ?? null) ? $analysis['items'] : [];
        $items = array_values(array_filter($rawItems, function (array $row): bool {
            $code = trim((string) ($row['lead_code'] ?? ''));

            return $code !== '' && $code !== '-';
        }));
        $totalChatsInTxt = max(count($items), (int) ($analysis['total_chats_in_txt'] ?? count($items)));
        $matchedCount = count($items);
        $unmatchedCount = max(0, $totalChatsInTxt - $matchedCount);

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
            $items
        ): CsWaChatExport {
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

                if ($customerPhone !== null) {
                    CsWaChatLead::withoutGlobalScopes()->updateOrCreate(
                        [
                            'team_id' => $team->id,
                            'cs_user_id' => $csUser->id,
                            'export_date' => $leadDate,
                            'cs_phone' => $rowCsPhone,
                            'customer_phone' => $customerPhone,
                        ],
                        $attributes
                    );
                } else {
                    CsWaChatLead::withoutGlobalScopes()->create(array_merge($attributes, [
                        'team_id' => $team->id,
                        'cs_user_id' => $csUser->id,
                        'export_date' => $leadDate,
                        'customer_phone' => null,
                    ]));
                }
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
            'clean_txt_preview' => mb_substr($formattedTxt, 0, 12000),
            'download_txt_url' => route('cs-activity.wa.exports.download-txt', $export->id),
        ];
    }

    protected function normalizeOptionalPhone(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '' || trim($raw) === '-') {
            return null;
        }
        $normalized = Customer::normalizePhone($raw);

        return strlen($normalized) >= 8 ? substr($normalized, 0, 30) : null;
    }
}

