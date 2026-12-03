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
use Illuminate\Support\Facades\Storage;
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
        $bridgeStatus = $this->bridge->getSessionStatus($session->session_key);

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
                'last_connected_at' => $nextStatus === 'connected' ? ($bridgeStatus['last_connected_at'] ?? $session->last_connected_at ?? now()) : $session->last_connected_at,
                'last_synced_at' => $bridgeStatus['last_synced_at'] ?? $session->last_synced_at,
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
                'last_connected_at' => $nextStatus === 'connected' ? now() : $session->last_connected_at,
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
        $bridgeRes = $this->bridge->fetchHistory($session->session_key, $startDate, $endDate, 40);

        if (!($bridgeRes['reachable'] ?? false)) {
            return response()->json([
                'ok' => false,
                'reachable' => false,
                'error' => $bridgeRes['error'] ?? 'WA Bridge tidak dapat dihubungi.',
            ], 422);
        }

        $requestedChats = (int) ($bridgeRes['requested_chats'] ?? 0);
        $messagesOnTarget = (int) ($bridgeRes['messages_in_range'] ?? $bridgeRes['messages_on_target_date'] ?? 0);
        $trackedCount = (int) ($bridgeRes['tracked_chats_count'] ?? 0);

        $notice = $messagesOnTarget > 0
            ? "Berhasil menemukan {$messagesOnTarget} pesan teks pada periode {$rangeLabel}."
            : ($requestedChats > 0
                ? "Permintaan riwayat sudah dikirim untuk {$requestedChats} percakapan aktif. Tunggu beberapa detik lalu cek lagi, atau gunakan Upload .txt jika riwayat di server WA terbatas."
                : ($trackedCount === 0
                    ? "WA baru terhubung & belum menerima sinkronisasi daftar chat dari HP. Tunggu 15–30 detik atau buka/kirim 1 chat di HP lalu klik Tarik Riwayat lagi."
                    : "Belum ada pesan di periode {$rangeLabel}. Coba pilih tanggal yang tersedia pada dropdown Rentang Tanggal atau gunakan Upload .txt."));

        return response()->json([
            'ok' => (bool) ($bridgeRes['ok'] ?? true),
            'reachable' => true,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'target_date' => $endDate,
            'requested_chats' => $requestedChats,
            'messages_on_target_date' => $messagesOnTarget,
            'messages_in_range' => $messagesOnTarget,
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
            'cs_phone' => $session->cs_phone,
            'cs_wa_name' => $session->cs_wa_name,
            'database_file' => $bridgePayload['database_file'] ?? ($session->cs_phone ? "phone-{$session->cs_phone}.sqlite" : null),
            'qr_data_url' => $bridgePayload['qr_data_url'] ?? null,
            'message_count_today' => (int) ($bridgePayload['message_count_today'] ?? 0),
            'available_dates' => array_values((array) ($bridgePayload['available_dates'] ?? [])),
            'tracked_chats_count' => (int) ($bridgePayload['tracked_chats_count'] ?? 0),
            'last_connected_at' => $session->last_connected_at?->toIso8601String(),
            'last_synced_at' => $session->last_synced_at?->toIso8601String(),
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
        $permissions = $user->teamPermissionProfile($teamId);

        $startDate = (string) $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = (string) $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());
        $defaultCsFilter = $permissions['lock_cs_to_self'] ? (string) $user->id : 'all';
        $requestedCsId = $request->query('cs_id');
        $csFilter = ($requestedCsId !== null && $requestedCsId !== '') ? (string) $requestedCsId : $defaultCsFilter;
        $idStatus = (string) $request->query('wa_id_status', 'all');
        $search = (string) $request->query('wa_search', '');
        $csPhoneFilter = trim((string) $request->query('wa_cs_phone', 'all')) ?: 'all';
        $format = in_array(strtolower((string) $request->query('format', 'xlsx')), ['xlsx', 'csv', 'txt'], true)
            ? strtolower((string) $request->query('format', 'xlsx'))
            : 'xlsx';

        $query = $this->waQuery->buildLeadsQuery($user, $teamId, $csFilter, $startDate, $endDate, $idStatus, $search, $csPhoneFilter);

        $scopeSlug = null;
        if ($csPhoneFilter !== 'all') {
            $scopeSlug = "phone-{$csPhoneFilter}";
        } elseif ($csFilter !== 'all' && is_numeric($csFilter)) {
            $scopeSlug = "cs-{$csFilter}";
        }

        return $exporter->download($query, $format, $startDate, $endDate, $scopeSlug);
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

    protected function normalizeOptionalPhone(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '' || trim($raw) === '-') {
            return null;
        }
        $norm = Customer::normalizePhone($raw);

        return strlen($norm) >= 8 ? substr($norm, 0, 30) : null;
    }
}

