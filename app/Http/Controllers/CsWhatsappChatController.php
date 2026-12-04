<?php

namespace App\Http\Controllers;

use App\Actions\Cs\ExportAndAnalyzeWaChatsAction;
use App\Actions\Cs\ExportWaLeadsSpreadsheetAction;
use App\Actions\Cs\FormatWaLeadsTxtAction;
use App\Actions\Cs\ResolveCsTargetAction;
use App\Actions\Cs\SyncWaLeadsToCsDailyReportAction;
use App\Http\Requests\Cs\AnalyzeWaChatTextRequest;
use App\Http\Requests\Cs\SyncWaLeadsToReportRequest;
use App\Http\Requests\Cs\WaSessionTargetRequest;
use App\Models\CsWaChatExport;
use App\Models\CsWaChatLead;
use App\Models\CsWhatsappSession;
use App\Models\Customer;
use App\Services\ActivityLogger;
use App\Services\CsWaWorkspaceQueryService;
use App\Services\NineRouterWaChatAnalyzerService;
use App\Services\WhatsAppBridgeService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsWhatsappChatController extends Controller
{
    public function __construct(
        protected ResolveCsTargetAction $resolver,
        protected WhatsAppBridgeService $bridge,
        protected CsWaWorkspaceQueryService $waQuery,
        protected ActivityLogger $activityLogger,
    ) {}

    public function status(WaSessionTargetRequest $request): JsonResponse
    {
        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $request->validated('team_id'),
            (int) $request->validated('cs_user_id')
        );

        $session = $resolved['session'];
        $bridgeStatus = $this->bridge->getSessionStatus($session->session_key, $request->boolean('refresh'));

        if ($bridgeStatus['reachable'] ?? false) {
            $nextStatus = (string) ($bridgeStatus['status'] ?? $session->status);
            $livePhone = $this->normalizeOptionalPhone($bridgeStatus['cs_phone'] ?? null);
            $nextPhone = $livePhone ?? ($nextStatus === 'disconnected' ? null : $session->cs_phone);
            $nextWaName = !empty($bridgeStatus['cs_name'])
                ? (string) $bridgeStatus['cs_name']
                : ($nextStatus === 'disconnected' ? null : $session->cs_wa_name);
            $session->update([
                'status' => $nextStatus,
                'cs_phone' => $nextPhone,
                'cs_wa_name' => $nextWaName,
                'last_connected_at' => $nextStatus === 'connected'
                    ? ($this->parseBridgeTimestamp($bridgeStatus['last_connected_at'] ?? null) ?? $session->last_connected_at ?? now())
                    : $session->last_connected_at,
                'last_synced_at' => $this->parseBridgeTimestamp($bridgeStatus['last_synced_at'] ?? null) ?? $session->last_synced_at,
                'last_error' => $bridgeStatus['last_error'] ?? null,
            ]);
        }

        return response()->json([
            'ok' => (bool) ($bridgeStatus['ok'] ?? false),
            'reachable' => (bool) ($bridgeStatus['reachable'] ?? false),
            'error' => $bridgeStatus['error'] ?? null,
            'bridge_version' => $bridgeStatus['bridge_version'] ?? 1,
            'session' => $this->formatSessionPayload($session, $bridgeStatus),
        ]);
    }

    public function connect(WaSessionTargetRequest $request): JsonResponse
    {
        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $request->validated('team_id'),
            (int) $request->validated('cs_user_id')
        );

        $session = $resolved['session'];
        $bridgeRes = $this->bridge->connectSession(
            $session->session_key,
            (bool) $request->boolean('force_qr')
        );

        if ($bridgeRes['reachable'] ?? false) {
            $nextStatus = (string) ($bridgeRes['status'] ?? 'connecting');
            $livePhone = $this->normalizeOptionalPhone($bridgeRes['cs_phone'] ?? null);
            $nextPhone = $livePhone ?? (in_array($nextStatus, ['qr', 'disconnected'], true) ? null : $session->cs_phone);
            $nextWaName = !empty($bridgeRes['cs_name'])
                ? (string) $bridgeRes['cs_name']
                : (in_array($nextStatus, ['qr', 'disconnected'], true) ? null : $session->cs_wa_name);
            $session->update([
                'status' => $nextStatus,
                'cs_phone' => $nextPhone,
                'cs_wa_name' => $nextWaName,
                'last_connected_at' => $nextStatus === 'connected'
                    ? ($this->parseBridgeTimestamp($bridgeRes['last_connected_at'] ?? null) ?? now())
                    : $session->last_connected_at,
                'last_synced_at' => $this->parseBridgeTimestamp($bridgeRes['last_synced_at'] ?? null) ?? $session->last_synced_at,
                'last_error' => $bridgeRes['error'] ?? $bridgeRes['last_error'] ?? null,
            ]);
        } else {
            $session->update([
                'last_error' => $bridgeRes['error'] ?? 'WA Bridge belum aktif.',
            ]);
        }

        $this->activityLogger->log(
            'cs_wa_session',
            'cs_wa_connect_requested',
            "Memulai koneksi WA Business CS {$resolved['csUser']->name} ({$session->status})",
            [
                'team_id' => $resolved['team']->id,
                'subject' => $session,
                'subject_label' => $resolved['csUser']->name,
                'request' => $request,
            ]
        );

        return response()->json([
            'ok' => (bool) ($bridgeRes['ok'] ?? false),
            'reachable' => (bool) ($bridgeRes['reachable'] ?? false),
            'error' => $bridgeRes['error'] ?? null,
            'bridge_version' => $bridgeRes['bridge_version'] ?? 1,
            'session' => $this->formatSessionPayload($session, $bridgeRes),
        ]);
    }

    public function fetchHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'cs_user_id' => ['required', 'integer', 'exists:users,id'],
            'target_date' => ['required_without_all:start_date,end_date', 'nullable', 'date'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
        ]);

        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        [$startDate, $endDate] = $this->bridge->normalizeDateRange(
            isset($validated['start_date']) ? (string) $validated['start_date'] : null,
            isset($validated['end_date']) ? (string) $validated['end_date'] : null,
            isset($validated['target_date']) ? (string) $validated['target_date'] : null
        );
        $rangeLabel = $startDate === $endDate ? $startDate : "{$startDate} s/d {$endDate}";
        $session = $resolved['session'];
        $bridgeRes = $this->bridge->fetchHistory($session->session_key, $startDate, $endDate, 150);

        if (!($bridgeRes['reachable'] ?? false)) {
            return response()->json([
                'ok' => false,
                'reachable' => false,
                'error' => $bridgeRes['error'] ?? 'WA Bridge tidak dapat dihubungi.',
            ], 422);
        }

        $requestedChats = (int) ($bridgeRes['requested_chats'] ?? 0);
        $messagesOnTarget = (int) ($bridgeRes['messages_in_range'] ?? $bridgeRes['messages_on_target_date'] ?? 0);
        $chatsOnTarget = (int) ($bridgeRes['chats_in_range'] ?? 0);
        $trackedCount = (int) ($bridgeRes['tracked_chats_count'] ?? 0);
        $chatSuffix = $chatsOnTarget > 0 ? " dari {$chatsOnTarget} chat customer" : '';

        $notice = $messagesOnTarget > 0
            ? "Berhasil menemukan {$messagesOnTarget} pesan teks{$chatSuffix} pada periode {$rangeLabel}."
            : ($requestedChats > 0
                ? "Permintaan riwayat lama sudah dikirim untuk {$requestedChats} percakapan. Jika chat terbaru setelah terputus belum masuk, klik Scan QR Ulang pada Langkah 1 atau gunakan Upload .txt."
                : ($trackedCount === 0
                    ? "WA belum menerima sinkronisasi daftar chat dari HP. Klik Scan QR Ulang pada Langkah 1 atau buka 1 chat di HP lalu klik Tarik Riwayat lagi."
                    : "Belum ada pesan di periode {$rangeLabel}. Klik Scan QR Ulang untuk menarik chat terbaru dari HP, pilih tanggal lain, atau gunakan Upload .txt."));

        return response()->json([
            'ok' => (bool) ($bridgeRes['ok'] ?? true),
            'reachable' => true,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'target_date' => $endDate,
            'requested_chats' => $requestedChats,
            'messages_on_target_date' => $messagesOnTarget,
            'messages_in_range' => $messagesOnTarget,
            'chats_in_range' => $chatsOnTarget,
            'notice' => $notice,
            'error' => $bridgeRes['error'] ?? null,
            'bridge_version' => $bridgeRes['bridge_version'] ?? 1,
            'session' => $this->formatSessionPayload($session, $bridgeRes),
        ]);
    }

    /**
     * @param array<string, mixed> $bridgePayload
     * @return array<string, mixed>
     */
    protected function formatSessionPayload(CsWhatsappSession $session, array $bridgePayload): array
    {
        return [
            'id' => $session->id,
            'cs_user_id' => $session->cs_user_id,
            'session_key' => $session->session_key,
            'status' => $session->status,
            'socket_open' => (bool) ($bridgePayload['socket_open'] ?? ($session->status === 'connected')),
            'cs_phone' => $session->cs_phone,
            'cs_wa_name' => $session->cs_wa_name,
            'database_file' => $bridgePayload['database_file'] ?? ($session->cs_phone ? "phone-{$session->cs_phone}.sqlite" : null),
            'qr_data_url' => $bridgePayload['qr_data_url'] ?? null,
            'message_count_today' => (int) ($bridgePayload['message_count_today'] ?? 0),
            'last_message_time_today' => $bridgePayload['last_message_time_today'] ?? null,
            'last_message_at' => $bridgePayload['last_message_at'] ?? null,
            'available_dates' => array_values((array) ($bridgePayload['available_dates'] ?? [])),
            'tracked_chats_count' => (int) ($bridgePayload['tracked_chats_count'] ?? 0),
            'syncing_history' => (bool) ($bridgePayload['syncing_history'] ?? false),
            'last_connected_at' => $session->last_connected_at?->toIso8601String(),
            'last_synced_at' => $session->last_synced_at?->toIso8601String(),
            'last_history_sync_at' => $this->parseBridgeTimestamp($bridgePayload['last_history_sync_at'] ?? null)?->toIso8601String(),
            'last_checked_at' => $bridgePayload['last_checked_at'] ?? null,
            'last_error' => $session->last_error,
        ];
    }

    public function disconnect(WaSessionTargetRequest $request): JsonResponse
    {
        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $request->validated('team_id'),
            (int) $request->validated('cs_user_id')
        );

        $session = $resolved['session'];
        $bridgeRes = $this->bridge->disconnectSession($session->session_key, true);

        $session->update([
            'status' => 'disconnected',
            'cs_phone' => null,
            'cs_wa_name' => null,
            'last_error' => null,
        ]);

        $this->activityLogger->log(
            'cs_wa_session',
            'cs_wa_disconnected',
            "Memutuskan koneksi WA Business CS {$resolved['csUser']->name}",
            [
                'team_id' => $resolved['team']->id,
                'subject' => $session,
                'subject_label' => $resolved['csUser']->name,
                'request' => $request,
            ]
        );

        return response()->json([
            'ok' => true,
            'reachable' => (bool) ($bridgeRes['reachable'] ?? false),
            'session' => [
                'id' => $session->id,
                'cs_user_id' => $session->cs_user_id,
                'session_key' => $session->session_key,
                'status' => 'disconnected',
                'cs_phone' => null,
                'cs_wa_name' => null,
                'database_file' => null,
                'qr_data_url' => null,
                'message_count_today' => 0,
            ],
        ]);
    }

    public function updateCsPhone(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'cs_user_id' => ['required', 'integer', 'exists:users,id'],
            'cs_phone' => ['required', 'string', 'min:8', 'max:30'],
        ]);

        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        $normalized = $this->normalizeOptionalPhone($validated['cs_phone']);
        if (!$normalized) {
            return back()->withErrors(['cs_phone' => 'Nomor HP WA Business CS tidak valid.']);
        }

        $resolved['session']->update(['cs_phone' => $normalized]);

        return back()->with('success', "Nomor HP WA CS {$resolved['csUser']->name} ({$normalized}) berhasil disimpan.");
    }

    public function previewBridgeTxt(
        Request $request,
        NineRouterWaChatAnalyzerService $analyzer,
        FormatWaLeadsTxtAction $txtFormatter
    ): JsonResponse|Response {
        $validated = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'cs_user_id' => ['required', 'integer', 'exists:users,id'],
            'export_date' => ['nullable', 'date'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'download' => ['nullable', 'boolean'],
            'mode' => ['nullable', 'in:ai,local'],
            'model' => ['nullable', 'string', 'max:150'],
        ]);

        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        [$startDate, $endDate] = $this->bridge->normalizeDateRange(
            isset($validated['start_date']) ? (string) $validated['start_date'] : null,
            isset($validated['end_date']) ? (string) $validated['end_date'] : null,
            isset($validated['export_date']) ? (string) $validated['export_date'] : null
        );
        $rangeLabel = $startDate === $endDate ? $startDate : "{$startDate} s/d {$endDate}";
        $res = $this->bridge->exportTextChats($resolved['session']->session_key, $startDate, $resolved['csUser']->name, $endDate);

        if (!($res['reachable'] ?? false) || !($res['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'reachable' => (bool) ($res['reachable'] ?? false),
                'error' => $res['error'] ?? 'Gagal mengambil export chat teks dari WA Bridge.',
            ], 422);
        }

        $rawTxtContent = (string) ($res['txt_content'] ?? '');
        $chatCount = (int) ($res['chat_count'] ?? 0);
        $csPhone = $this->normalizeOptionalPhone($res['cs_phone'] ?? null) ?? $resolved['session']->cs_phone;

        if ($chatCount === 0 || trim($rawTxtContent) === '') {
            $availableDates = collect($res['available_dates'] ?? [])
                ->pluck('date')
                ->filter()
                ->values();
            $rangeNote = $availableDates->isNotEmpty()
                ? " Data tersedia tgl {$availableDates->last()} s/d {$availableDates->first()}."
                : '';

            return response()->json([
                'ok' => false,
                'reachable' => true,
                'chat_count' => 0,
                'available_dates' => $res['available_dates'] ?? [],
                'error' => "Belum ada chat teks WA terekam pada periode {$rangeLabel}.{$rangeNote} Tunggu beberapa detik setelah scan QR atau klik Tarik Riwayat dulu.",
            ], 422);
        }

        if (!empty($validated['download'])) {
            $dateSlug = $startDate === $endDate ? $endDate : "{$startDate}-sd-{$endDate}";
            $sanitizedRaw = trim($analyzer->sanitizeTextOnlyContent($rawTxtContent));
            $downloadBody = $sanitizedRaw !== '' ? $sanitizedRaw : trim($rawTxtContent);
            $phoneTag = $csPhone ? "-{$csPhone}" : '';
            $filename = "wa-chat-mentah-{$resolved['csUser']->name}{$phoneTag}-{$dateSlug}.txt";
            $safeFilename = preg_replace('/[^a-zA-Z0-9_.\-]+/', '-', $filename) ?: "wa-chat-mentah-{$dateSlug}.txt";

            return response($downloadBody, 200, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $safeFilename . '"',
                'X-Omsetin-Export-Mode' => 'raw-text',
            ]);
        }

        $analysis = $analyzer->analyzeChatText($rawTxtContent, [
            'mode' => $validated['mode'] ?? 'ai',
            'model' => $validated['model'] ?? null,
            'cs_phone' => $csPhone,
        ]);

        $formattedTxt = $txtFormatter->format(
            is_array($analysis['items'] ?? null) ? $analysis['items'] : [],
            true,
            $this->normalizeOptionalPhone($analysis['cs_phone'] ?? null) ?? $csPhone
        );

        return response()->json([
            'ok' => true,
            'date' => $endDate,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'cs_phone' => $this->normalizeOptionalPhone($analysis['cs_phone'] ?? null) ?? $csPhone,
            'chat_count' => $chatCount,
            'message_count' => (int) ($res['message_count'] ?? 0),
            'txt_content' => $formattedTxt,
        ]);
    }

    public function analyzeAndStore(AnalyzeWaChatTextRequest $request, ExportAndAnalyzeWaChatsAction $action): JsonResponse
    {
        $validated = $request->validated();
        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        $result = $action->execute(
            $request->user(),
            $resolved['team'],
            $resolved['csUser'],
            $resolved['session'],
            $validated,
            $request->file('txt_file')
        );

        return response()->json($result);
    }

    public function syncToDailyReport(SyncWaLeadsToReportRequest $request, SyncWaLeadsToCsDailyReportAction $action): RedirectResponse
    {
        $validated = $request->validated();
        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        $result = $action->execute(
            $request->user(),
            $resolved['team'],
            $resolved['csUser'],
            (string) $validated['report_date'],
            (string) ($validated['count_mode'] ?? 'matched_only')
        );

        return back()->with(
            'success',
            "Report Chat Harian CS {$resolved['csUser']->name} ({$result['report_date']}) disinkronkan: {$result['count']} chat masuk."
        );
    }

    public function downloadTxt(Request $request, CsWaChatExport $export): StreamedResponse
    {
        if (!$this->resolver->canAccessTarget($request->user(), (int) $export->team_id, (int) $export->cs_user_id)) {
            abort(403, 'Anda tidak memiliki akses mengunduh file .txt export chat ini.');
        }

        $path = (string) $export->txt_storage_path;
        if ($path === '' || !Storage::disk('local')->exists($path)) {
            abort(404, 'File .txt export chat tidak ditemukan.');
        }

        $dateStr = $export->export_date?->toDateString() ?? 'export';
        $phoneSlug = $export->cs_phone ? "-{$export->cs_phone}" : '';
        $filename = "wa-hasil-id-cs{$export->cs_user_id}{$phoneSlug}-{$dateStr}-{$export->id}.txt";

        return Storage::disk('local')->download($path, $filename, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    public function exportSpreadsheet(Request $request, ExportWaLeadsSpreadsheetAction $exporter): BinaryFileResponse
    {
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request);
        $filters = $this->waQuery->resolveLeadFilters($request, $user, $teamId);

        $format = in_array(strtolower((string) $request->query('format', 'xlsx')), ['xlsx', 'csv', 'txt'], true)
            ? strtolower((string) $request->query('format', 'xlsx'))
            : 'xlsx';

        $query = $this->waQuery->buildLeadsQueryFromFilters($user, $teamId, $filters);

        $scopeParts = [];
        if ($filters['cs_phone'] !== 'all') {
            $scopeParts[] = 'phone-' . $filters['cs_phone'];
        } elseif ($filters['cs_id'] !== 'all' && is_numeric($filters['cs_id'])) {
            $scopeParts[] = 'cs-' . $filters['cs_id'];
        }
        $scopeSlug = !empty($scopeParts) ? implode('_', $scopeParts) : null;

        return $exporter->download(
            $query,
            $format,
            $filters['effective_start_date'],
            $filters['effective_end_date'],
            $scopeSlug
        );
    }

    public function destroyLead(Request $request, CsWaChatLead $lead): RedirectResponse
    {
        if (!$this->resolver->canAccessTarget($request->user(), (int) $lead->team_id, (int) $lead->cs_user_id)) {
            abort(403, 'Anda tidak memiliki izin menghapus data ID chat WA ini.');
        }

        $leadId = $lead->id;
        $teamId = (int) $lead->team_id;
        $label = trim(($lead->lead_code ? "ID {$lead->lead_code}" : 'Tanpa ID') . ' • ' . ($lead->customer_phone ?? '-'));
        $lead->delete();

        $this->activityLogger->log(
            'cs_wa_export',
            'cs_wa_lead_deleted',
            "Menghapus baris ID chat WA ({$label})",
            [
                'team_id' => $teamId,
                'subject_type' => CsWaChatLead::class,
                'subject_id' => $leadId,
                'subject_label' => $label,
                'request' => $request,
            ]
        );

        return back()->with('success', 'Entri ID chat WA berhasil dihapus.');
    }

    public function bulkDestroyLeads(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1', 'max:500'],
            'lead_ids.*' => ['integer', 'distinct'],
        ]);

        $user = $request->user();
        $leadIds = array_values(array_unique(array_map('intval', $validated['lead_ids'])));
        $leads = CsWaChatLead::withoutGlobalScopes()
            ->whereIn('id', $leadIds)
            ->get(['id', 'team_id', 'cs_user_id', 'lead_code', 'customer_phone']);

        if ($leads->isEmpty()) {
            return back()->with('error', 'Tidak ada data ID chat WA yang dipilih.');
        }

        foreach ($leads as $lead) {
            if (!$this->resolver->canAccessTarget($user, (int) $lead->team_id, (int) $lead->cs_user_id)) {
                abort(403, 'Sebagian data ID chat WA berada di luar akses Anda.');
            }
        }

        $deletedCount = DB::transaction(static function () use ($leads): int {
            return CsWaChatLead::withoutGlobalScopes()
                ->whereIn('id', $leads->pluck('id')->all())
                ->delete();
        });

        $sampleCodes = $leads->pluck('lead_code')->filter()->unique()->take(5)->implode(', ');
        $this->activityLogger->log(
            'cs_wa_export',
            'cs_wa_leads_bulk_deleted',
            "Menghapus {$deletedCount} baris ID chat WA secara batch" . ($sampleCodes !== '' ? " (ID: {$sampleCodes})" : ''),
            [
                'team_id' => (int) $leads->first()->team_id,
                'after' => ['deleted_count' => $deletedCount, 'lead_ids' => $leads->pluck('id')->all()],
                'request' => $request,
            ]
        );

        return back()->with('success', "{$deletedCount} baris ID chat WA terpilih berhasil dihapus.");
    }

    public function destroyAllLeads(Request $request): RedirectResponse
    {
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request);
        $filters = $this->waQuery->resolveLeadFilters($request, $user, $teamId);
        $includeIgnored = $request->boolean('include_ignored') || $filters['id_status'] === 'without_id';

        $mutationQuery = $this->waQuery->buildLeadsMutationQueryFromFilters($user, $teamId, $filters);

        $scopePairs = (clone $mutationQuery)
            ->select(['team_id', 'cs_user_id'])
            ->distinct()
            ->get();

        foreach ($scopePairs as $pair) {
            if (!$this->resolver->canAccessTarget($user, (int) $pair->team_id, (int) $pair->cs_user_id)) {
                abort(403, 'Sebagian data ID chat WA berada di luar akses Anda.');
            }
        }

        $leadIds = (clone $mutationQuery)->pluck('id')->all();

        $deletedLeadsCount = 0;
        $clearedIgnoredCount = 0;

        DB::transaction(function () use ($leadIds, $includeIgnored, $user, $teamId, $filters, &$deletedLeadsCount, &$clearedIgnoredCount): void {
            foreach (array_chunk($leadIds, 500) as $chunk) {
                $deletedLeadsCount += CsWaChatLead::withoutGlobalScopes()
                    ->whereIn('id', $chunk)
                    ->delete();
            }

            if ($includeIgnored) {
                $clearedIgnoredCount = $this->waQuery->purgeIgnoredChatsFromFilters($user, $teamId, $filters);
            }
        });

        if ($deletedLeadsCount === 0 && $clearedIgnoredCount === 0) {
            return back()->with('error', 'Tidak ada data ID chat WA pada filter aktif untuk dihapus.');
        }

        $dateLabel = $filters['effective_start_date'] === $filters['effective_end_date']
            ? $filters['effective_start_date']
            : "{$filters['effective_start_date']} s/d {$filters['effective_end_date']}";
        $auditTeamId = (int) ($scopePairs->first()?->team_id ?? ($teamId && $teamId > 0 ? $teamId : 0));

        $this->activityLogger->log(
            'cs_wa_export',
            'cs_wa_leads_deleted_all',
            "Menghapus semua data hasil koleksi ID chat WA sesuai filter ({$dateLabel}): {$deletedLeadsCount} baris ID valid"
                . ($clearedIgnoredCount > 0 ? " & {$clearedIgnoredCount} catatan chat diabaikan" : ''),
            [
                'team_id' => $auditTeamId > 0 ? $auditTeamId : null,
                'after' => [
                    'deleted_leads_count' => $deletedLeadsCount,
                    'cleared_ignored_count' => $clearedIgnoredCount,
                    'filters' => [
                        'date_from' => $filters['effective_start_date'],
                        'date_to' => $filters['effective_end_date'],
                        'cs_id' => $filters['cs_id'],
                        'cs_phone' => $filters['cs_phone'],
                        'source' => $filters['source'],
                        'id_status' => $filters['id_status'],
                        'search' => $filters['search'],
                    ],
                ],
                'request' => $request,
            ]
        );

        $parts = [];
        if ($deletedLeadsCount > 0) {
            $parts[] = "{$deletedLeadsCount} baris ID chat WA";
        }
        if ($clearedIgnoredCount > 0) {
            $parts[] = "{$clearedIgnoredCount} catatan chat diabaikan";
        }

        return back()->with('success', 'Berhasil menghapus semua data pada filter aktif (' . implode(' & ', $parts) . ').');
    }

    public function destroyCsPhone(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cs_phone' => ['nullable', 'string', 'max:30'],
            'cs_phones' => ['nullable', 'array', 'max:50'],
            'cs_phones.*' => ['string', 'max:30'],
            'cs_id' => ['nullable', 'string', 'max:30'],
        ]);

        $rawPhones = [];
        if (!empty($validated['cs_phone'])) {
            $rawPhones[] = (string) $validated['cs_phone'];
        }
        if (!empty($validated['cs_phones']) && is_array($validated['cs_phones'])) {
            foreach ($validated['cs_phones'] as $p) {
                $rawPhones[] = (string) $p;
            }
        }

        $targetPhones = array_values(array_unique(array_filter(
            array_map(static fn (string $v): string => trim($v), $rawPhones),
            static fn (string $v): bool => $v !== '' && $v !== '-' && $v !== 'all'
        )));

        if (empty($targetPhones)) {
            return back()->withErrors(['cs_phone' => 'Pilih minimal satu nomor WA CS yang sudah tidak terhubung.']);
        }

        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request);
        $permissions = $user->teamPermissionProfile($teamId);
        $csFilter = $permissions['lock_cs_to_self']
            ? (string) $user->id
            : ((isset($validated['cs_id']) && $validated['cs_id'] !== '') ? (string) $validated['cs_id'] : 'all');

        // Verify none of the targeted phones is currently connected live in DB or WA Bridge
        $bridgeHealth = $this->bridge->health();
        $liveConnectedPhones = collect($bridgeHealth['sessions'] ?? [])
            ->filter(fn ($s) => ($s['status'] ?? null) === 'connected' && !empty($s['cs_phone']))
            ->pluck('cs_phone')
            ->all();

        foreach ($targetPhones as $phone) {
            $hasDbConnected = (clone $this->waQuery->scopedSessionsForCsPhone($user, $teamId, $csFilter, $phone))
                ->where('status', 'connected')
                ->exists();
            if ($hasDbConnected || in_array($phone, $liveConnectedPhones, true)) {
                return back()->withErrors([
                    'cs_phone' => "Nomor {$phone} masih dalam status terhubung. Putuskan koneksinya terlebih dahulu sebelum dihapus.",
                ]);
            }
        }

        $purgedSummary = DB::transaction(function () use ($user, $teamId, $csFilter, $targetPhones): array {
            $leadsDeleted = 0;
            $exportsDeleted = 0;
            $sessionsReset = 0;
            $storagePaths = [];

            foreach ($targetPhones as $phone) {
                $exportsQuery = $this->waQuery->scopedExportsForCsPhone($user, $teamId, $csFilter, $phone);
                $paths = (clone $exportsQuery)->whereNotNull('txt_storage_path')->pluck('txt_storage_path')->all();
                foreach ($paths as $path) {
                    if (is_string($path) && $path !== '') {
                        $storagePaths[] = $path;
                    }
                }
                $exportsDeleted += $exportsQuery->delete();
                $leadsDeleted += $this->waQuery->scopedLeadsForCsPhone($user, $teamId, $csFilter, $phone)->delete();
                $sessionsReset += (clone $this->waQuery->scopedSessionsForCsPhone($user, $teamId, $csFilter, $phone))
                    ->where('status', '!=', 'connected')
                    ->update([
                        'cs_phone' => null,
                        'cs_wa_name' => null,
                        'status' => 'disconnected',
                        'last_error' => null,
                    ]);
            }

            return [
                'leads_deleted' => $leadsDeleted,
                'exports_deleted' => $exportsDeleted,
                'sessions_reset' => $sessionsReset,
                'storage_paths' => array_values(array_unique($storagePaths)),
            ];
        });

        foreach ($purgedSummary['storage_paths'] as $storagePath) {
            if (Storage::disk('local')->exists($storagePath)) {
                Storage::disk('local')->delete($storagePath);
            }
        }

        foreach ($targetPhones as $phone) {
            $stillUsedElsewhere = CsWhatsappSession::query()
                ->where('cs_phone', $phone)
                ->where('status', 'connected')
                ->exists();
            if (!$stillUsedElsewhere) {
                $this->bridge->purgePhoneDatabase($phone);
            }
        }

        $phoneLabel = implode(', ', $targetPhones);
        $this->activityLogger->log(
            'cs_wa_session',
            'cs_wa_phone_purged',
            "Menghapus nomor WA CS yang tidak terhubung ({$phoneLabel}): {$purgedSummary['leads_deleted']} baris ID & {$purgedSummary['exports_deleted']} arsip",
            [
                'team_id' => $teamId && $teamId > 0 ? $teamId : null,
                'after' => [
                    'phones' => $targetPhones,
                    'leads_deleted' => $purgedSummary['leads_deleted'],
                    'exports_deleted' => $purgedSummary['exports_deleted'],
                    'sessions_reset' => $purgedSummary['sessions_reset'],
                ],
                'request' => $request,
            ]
        );

        $countPhones = count($targetPhones);

        return back()->with(
            'success',
            ($countPhones === 1 ? "Nomor WA {$phoneLabel}" : "{$countPhones} nomor WA nonaktif")
            . " berhasil dihapus ({$purgedSummary['leads_deleted']} baris ID & {$purgedSummary['exports_deleted']} arsip export dibersihkan)."
        );
    }

    protected function parseBridgeTimestamp(mixed $raw): ?Carbon
    {
        if (!is_string($raw) && !$raw instanceof Carbon) {
            return null;
        }
        $trimmed = $raw instanceof Carbon ? $raw->toIso8601String() : trim($raw);
        if ($trimmed === '') {
            return null;
        }

        try {
            return Carbon::parse($trimmed)->timezone((string) config('app.timezone', 'Asia/Jakarta'));
        } catch (Throwable) {
            return null;
        }
    }

    protected function normalizeOptionalPhone(?string $raw): ?string
    {
        return Customer::normalizeOptionalPhone($raw, true, 30);
    }
}

