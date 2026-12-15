<?php

namespace App\Actions\Cs;

use App\Models\CsGoogleContactAccount;
use App\Models\CsGoogleContactSyncItem;
use App\Models\CsWhatsappSession;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\GoogleContactsService;
use App\Services\WaUnsavedContactParserService;
use App\Services\WhatsAppBridgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class SyncWaContactsToGoogleAction
{
    public function __construct(
        protected WhatsAppBridgeService $bridge,
        protected WaUnsavedContactParserService $parser,
        protected GoogleContactsService $googleContacts,
        protected ActivityLogger $activityLogger,
    ) {}

    /**
     * Resolve raw chat text (from WA Bridge or uploaded .txt), cross-check against Google Contacts
     * (when connected) + recent local sync history, and return the unsaved contact plan.
     *
     * @param array{
     *   start_date?: string|null,
     *   end_date?: string|null,
     *   raw_text?: string|null,
     *   only_promo_leads?: bool|null,
     *   reset_per_day?: bool|null,
     *   name_prefix?: string|null,
     *   name_template?: string|null,
     *   start_counter?: int|null,
     *   ignore_phones?: array<int, string>|null,
     *   check_google_contacts?: bool
     * } $options
     * @return array<string, mixed>
     */
    public function preview(
        Team $team,
        User $csUser,
        CsWhatsappSession $session,
        ?CsGoogleContactAccount $account,
        array $options = []
    ): array {
        [$startDate, $endDate] = $this->bridge->normalizeDateRange(
            $options['start_date'] ?? null,
            $options['end_date'] ?? null,
            $options['end_date'] ?? $options['start_date'] ?? null
        );

        $rawText = isset($options['raw_text']) ? (string) $options['raw_text'] : '';
        $source = $rawText !== '' ? 'txt_upload' : 'wa_bridge';
        $bridgeCsPhone = $session->cs_phone;

        if ($source === 'wa_bridge') {
            $export = $this->bridge->exportTextChats($session->session_key, $startDate, $csUser->name, $endDate);
            if (! ($export['reachable'] ?? false) || ! ($export['ok'] ?? false)) {
                throw new RuntimeException((string) ($export['error'] ?? 'Gagal mengambil chat mentah dari WA Bridge.'));
            }
            $rawText = (string) ($export['txt_content'] ?? '');
            if (! empty($export['cs_phone'])) {
                $bridgeCsPhone = (string) $export['cs_phone'];
            }
        }

        $onlyPromoLeads = array_key_exists('only_promo_leads', $options) && $options['only_promo_leads'] !== null
            ? (bool) $options['only_promo_leads']
            : ($account ? (bool) $account->only_promo_leads : true);

        $resetPerDay = array_key_exists('reset_per_day', $options) && $options['reset_per_day'] !== null
            ? (bool) $options['reset_per_day']
            : ($account ? (bool) $account->reset_per_day : true);

        $namePrefix = array_key_exists('name_prefix', $options) && filled($options['name_prefix'])
            ? (string) $options['name_prefix']
            : ($account ? (string) $account->name_prefix : 'A');

        $nameTemplate = array_key_exists('name_template', $options) && filled($options['name_template'])
            ? (string) $options['name_template']
            : ($account ? (string) ($account->name_template ?: WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE) : WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE);

        $startCounter = array_key_exists('start_counter', $options) && $options['start_counter'] !== null
            ? max(1, (int) $options['start_counter'])
            : ($account ? max(1, (int) $account->start_counter) : 1);

        $ignorePhones = array_key_exists('ignore_phones', $options) && is_array($options['ignore_phones'])
            ? $options['ignore_phones']
            : ($account ? (array) ($account->ignore_phones_json ?? []) : []);

        $existingPhones = [];
        $existingNames = [];
        $googleContactsCheckedCount = 0;
        $googleChecked = false;
        $googleWarning = null;

        $shouldCheckGoogle = $account !== null && (bool) ($options['check_google_contacts'] ?? true);
        if ($shouldCheckGoogle) {
            try {
                $liveGoogle = $this->googleContacts->listExistingContacts($account);
                $existingPhones = $liveGoogle['phones'];
                $existingNames = $liveGoogle['names'];
                $googleContactsCheckedCount = $liveGoogle['total_connections'];
                $googleChecked = true;
            } catch (Throwable $e) {
                $googleWarning = $e->getMessage();
            }
        }

        // Propagation-lag buffer: include contacts synced by this account within the last 30 minutes
        // (and all saved assigned names in range/recent history so sequential numbering never collides).
        if ($account !== null) {
            $recentLocal = CsGoogleContactSyncItem::query()
                ->where('cs_google_contact_account_id', $account->id)
                ->where('status', 'saved')
                ->where(function ($q) use ($startDate, $endDate) {
                    $q->where('synced_at', '>=', now()->subMinutes(30))
                        ->orWhereBetween('chat_date', [$startDate, $endDate]);
                })
                ->get(['customer_phone', 'assigned_name', 'synced_at']);

            foreach ($recentLocal as $row) {
                $existingNames[] = (string) $row->assigned_name;
                if (! $googleChecked || ($row->synced_at !== null && $row->synced_at->gte(now()->subMinutes(30)))) {
                    $existingPhones[] = (string) $row->customer_phone;
                }
            }
        }

        $parsed = $this->parser->parseRawChatText($rawText, [
            'only_promo_leads' => $onlyPromoLeads,
            'reset_per_day' => $resetPerDay,
            'start_counter' => $startCounter,
            'name_prefix' => $namePrefix,
            'name_template' => $nameTemplate,
            'cs_phone' => $bridgeCsPhone,
            'ignore_phones' => $ignorePhones,
            'existing_phones' => array_values(array_unique($existingPhones)),
            'existing_contact_names' => array_values(array_unique($existingNames)),
        ]);

        return [
            'ok' => true,
            'source' => $source,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'google_connected' => $account !== null,
            'google_checked' => $googleChecked,
            'google_contacts_checked_count' => $googleContactsCheckedCount,
            'google_warning' => $googleWarning,
            'settings' => [
                'only_promo_leads' => $onlyPromoLeads,
                'reset_per_day' => $resetPerDay,
                'name_prefix' => $this->parser->sanitizeNamePrefix($namePrefix),
                'name_template' => $this->parser->sanitizeNameTemplate($nameTemplate),
                'start_counter' => $startCounter,
            ],
            'cs_phone' => $parsed['cs_phone'],
            'total_blocks' => $parsed['total_blocks'],
            'unique_phones' => $parsed['unique_phones'],
            'skipped_saved' => $parsed['skipped_saved'],
            'skipped_non_promo' => $parsed['skipped_non_promo'],
            'unsaved_count' => $parsed['unsaved_count'],
            'items' => $parsed['items'],
        ];
    }

    /**
     * Execute full deduplicated import of unsaved WA contacts directly into Google Contacts.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function sync(
        ?User $actor,
        Team $team,
        User $csUser,
        CsWhatsappSession $session,
        CsGoogleContactAccount $account,
        array $options = [],
        string $triggerSource = 'manual',
        ?Request $request = null
    ): array {
        $lock = Cache::lock("wa-google-contacts-sync:{$account->id}", 120);
        if (! $lock->get()) {
            throw new RuntimeException('Sinkronisasi Google Contacts untuk CS ini sedang berjalan. Tunggu beberapa detik.');
        }

        try {
            $preview = $this->preview($team, $csUser, $session, $account, array_merge($options, [
                'check_google_contacts' => true,
            ]));

            // If Google Contacts live check failed (e.g., revoked token / disabled People API), fail loudly
            // before attempting batchCreate so we never create blind duplicates.
            if (! $preview['google_checked']) {
                $err = (string) ($preview['google_warning'] ?: 'Tidak dapat memverifikasi daftar Google Contacts saat ini.');
                $account->update([
                    'last_synced_at' => now(),
                    'last_sync_status' => 'failed',
                    'last_sync_summary' => $err,
                    'last_sync_saved_count' => 0,
                    'last_error' => $err,
                ]);

                throw new RuntimeException($err);
            }

            $itemsToCreate = $preview['items'];
            if (empty($itemsToCreate)) {
                $summaryText = "Tidak ada kontak baru yang perlu disave ({$preview['skipped_saved']} sudah tersimpan, {$preview['skipped_non_promo']} non-promo).";
                $account->update([
                    'last_synced_at' => now(),
                    'last_sync_status' => 'noop',
                    'last_sync_summary' => $summaryText,
                    'last_sync_saved_count' => 0,
                    'last_error' => null,
                ]);

                return array_merge($preview, [
                    'saved_count' => 0,
                    'failed_count' => 0,
                    'sync_status' => 'noop',
                    'summary_text' => $summaryText,
                    'account' => $account->fresh()->toFrontendArray(),
                ]);
            }

            $batchResult = $this->googleContacts->batchCreateContacts($account, $itemsToCreate);
            $now = now();
            $rowsToInsert = [];

            foreach ($batchResult['results'] as $res) {
                $rowsToInsert[] = [
                    'cs_google_contact_account_id' => $account->id,
                    'team_id' => $team->id,
                    'cs_user_id' => $csUser->id,
                    'cs_phone' => $preview['cs_phone'],
                    'chat_date' => $res['chat_date'],
                    'customer_phone' => $res['phone'],
                    'assigned_name' => $res['assigned_name'],
                    'original_wa_name' => $res['original_wa_name'] !== '' ? mb_substr($res['original_wa_name'], 0, 191) : null,
                    'google_resource_name' => $res['google_resource_name'],
                    'trigger_source' => $triggerSource,
                    'status' => $res['status'],
                    'error_message' => $res['error_message'] !== null ? mb_substr($res['error_message'], 0, 500) : null,
                    'synced_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($rowsToInsert)) {
                CsGoogleContactSyncItem::insert($rowsToInsert);
            }

            $savedCount = (int) $batchResult['saved_count'];
            $failedCount = (int) $batchResult['failed_count'];
            $syncStatus = $failedCount === 0 ? 'success' : ($savedCount > 0 ? 'partial' : 'failed');
            $firstErr = collect($batchResult['results'])->firstWhere('status', 'failed')['error_message'] ?? null;

            $summaryText = $failedCount === 0
                ? "Berhasil menyimpan {$savedCount} kontak baru ke Google Contacts ({$account->google_email})."
                : "Tersimpan {$savedCount} kontak, gagal {$failedCount} kontak" . ($firstErr ? " ({$firstErr})" : '.');

            $account->forceFill([
                'last_synced_at' => $now,
                'last_sync_status' => $syncStatus,
                'last_sync_summary' => mb_substr($summaryText, 0, 500),
                'last_sync_saved_count' => $savedCount,
                'total_saved_contacts' => (int) $account->total_saved_contacts + $savedCount,
                'last_error' => $failedCount > 0 ? $firstErr : null,
            ])->save();

            $this->activityLogger->log(
                'cs_wa_google_contacts',
                'google_contacts_synced',
                "Sinkronisasi Google Contacts CS {$csUser->name} ({$triggerSource}): {$savedCount} kontak disimpan, {$failedCount} gagal",
                [
                    'user' => $actor,
                    'team_id' => $team->id,
                    'subject' => $account,
                    'subject_label' => $account->google_email,
                    'metadata' => [
                        'trigger_source' => $triggerSource,
                        'start_date' => $preview['start_date'],
                        'end_date' => $preview['end_date'],
                        'saved_count' => $savedCount,
                        'failed_count' => $failedCount,
                        'skipped_saved' => $preview['skipped_saved'],
                        'skipped_non_promo' => $preview['skipped_non_promo'],
                    ],
                    'request' => $request,
                ]
            );

            return array_merge($preview, [
                'saved_count' => $savedCount,
                'failed_count' => $failedCount,
                'sync_status' => $syncStatus,
                'summary_text' => $summaryText,
                'sync_results' => $batchResult['results'],
                'account' => $account->fresh()->toFrontendArray(),
            ]);
        } catch (Throwable $e) {
            if ($account->last_sync_status !== 'failed') {
                $account->update([
                    'last_synced_at' => now(),
                    'last_sync_status' => 'failed',
                    'last_sync_summary' => mb_substr($e->getMessage(), 0, 500),
                    'last_sync_saved_count' => 0,
                    'last_error' => $e->getMessage(),
                ]);
            }

            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * Build a downloadable .vcf (vCard 3.0) file from the same deduplicated parser output.
     *
     * @param array<string, mixed> $options
     * @return array{filename: string, content: string, preview: array<string, mixed>}
     */
    public function buildVcf(
        Team $team,
        User $csUser,
        CsWhatsappSession $session,
        ?CsGoogleContactAccount $account,
        array $options = []
    ): array {
        $preview = $this->preview($team, $csUser, $session, $account, $options);
        $vcfContent = $this->parser->buildVcfContent($preview['items']);

        $dateSlug = $preview['start_date'] === $preview['end_date']
            ? $preview['end_date']
            : "{$preview['start_date']}-sd-{$preview['end_date']}";
        $rawFilename = "kontak-wa-belum-disave-{$csUser->name}-{$dateSlug}.vcf";
        $safeFilename = preg_replace('/[^a-zA-Z0-9_.\-]+/', '-', $rawFilename) ?: "kontak-wa-{$dateSlug}.vcf";

        return [
            'filename' => $safeFilename,
            'content' => $vcfContent,
            'preview' => $preview,
        ];
    }
}

