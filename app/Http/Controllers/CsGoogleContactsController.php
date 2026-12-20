<?php

namespace App\Http\Controllers;

use App\Actions\Cs\ResolveCsTargetAction;
use App\Actions\Cs\SyncWaContactsToGoogleAction;
use App\Models\CsContactSavePreference;
use App\Models\CsGoogleContactAccount;
use App\Models\CsGoogleContactSyncItem;
use App\Services\ActivityLogger;
use App\Services\GoogleContactsService;
use App\Services\WaUnsavedContactParserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CsGoogleContactsController extends Controller
{
    public function __construct(
        protected ResolveCsTargetAction $resolver,
        protected GoogleContactsService $googleContacts,
        protected WaUnsavedContactParserService $parser,
        protected ActivityLogger $activityLogger,
    ) {}

    public function connect(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'cs_user_id' => ['required', 'integer', 'exists:users,id'],
            'return_route' => ['nullable', 'in:cs-activity.wa.workspace,cs-activity.index'],
        ]);

        $returnRoute = (string) ($validated['return_route'] ?? 'cs-activity.wa.workspace');
        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        if (! $this->googleContacts->isConfigured()) {
            return $this->redirectBackToWorkspace($returnRoute)->withErrors([
                'google_contacts' => 'Google OAuth belum dikonfigurasi (.env: GOOGLE_CLIENT_ID & GOOGLE_CLIENT_SECRET).',
            ]);
        }

        session([
            'google_auth_mode' => 'wa_contacts',
            'google_contacts_connect_context' => [
                'actor_id' => (int) $request->user()->id,
                'team_id' => (int) $resolved['team']->id,
                'cs_user_id' => (int) $resolved['csUser']->id,
                'return_route' => $returnRoute,
            ],
        ]);

        /** @var \Laravel\Socialite\Two\GoogleProvider $driver */
        $driver = Socialite::driver('google');

        return $driver
            ->scopes([
                'openid',
                'email',
                'profile',
                GoogleContactsService::CONTACTS_SCOPE,
            ])
            ->with([
                'access_type' => 'offline',
                'prompt' => 'consent select_account',
                'include_granted_scopes' => 'true',
            ])
            ->redirect();
    }

    /**
     * Handle OAuth redirect back from /auth/google/callback when mode === 'wa_contacts'.
     *
     * @param array<string, mixed>|null $context
     */
    public function handleOAuthCallback(Request $request, ?array $context): RedirectResponse
    {
        $returnRoute = in_array($context['return_route'] ?? '', ['cs-activity.wa.workspace', 'cs-activity.index'], true)
            ? (string) $context['return_route']
            : 'cs-activity.wa.workspace';

        $actor = Auth::user();
        if (! $actor || ! is_array($context) || (int) ($context['actor_id'] ?? 0) !== (int) $actor->id) {
            return redirect()->route('login')->withErrors([
                'oauth' => 'Sesi penautan Google Contacts tidak valid atau sudah berakhir. Silakan ulangi dari menu WA Business.',
            ]);
        }

        $teamId = (int) ($context['team_id'] ?? 0);
        $csUserId = (int) ($context['cs_user_id'] ?? 0);

        if (! $this->resolver->canAccessTarget($actor, $teamId, $csUserId)) {
            return $this->redirectBackToWorkspace($returnRoute)->withErrors([
                'google_contacts' => 'Anda tidak memiliki izin menghubungkan Google Contacts untuk CS tersebut.',
            ]);
        }

        if ($request->filled('error')) {
            return $this->redirectBackToWorkspace($returnRoute)->withErrors([
                'google_contacts' => 'Penautan akun Google Contacts dibatalkan.',
            ]);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            return $this->redirectBackToWorkspace($returnRoute)->withErrors([
                'google_contacts' => 'Gagal memverifikasi otorisasi Google Contacts. Silakan coba hubungkan ulang.',
            ]);
        }

        $googleEmail = strtolower(trim((string) $googleUser->getEmail()));
        $accessToken = trim((string) ($googleUser->token ?? ''));
        $refreshToken = trim((string) ($googleUser->refreshToken ?? ''));
        $expiresIn = (int) ($googleUser->expiresIn ?? 3600);
        $approvedScopes = array_values(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            (array) ($googleUser->approvedScopes ?? [])
        )));

        if ($googleEmail === '' || $accessToken === '') {
            return $this->redirectBackToWorkspace($returnRoute)->withErrors([
                'google_contacts' => 'Google tidak mengembalikan email atau token akses yang valid.',
            ]);
        }

        if (! empty($approvedScopes) && ! in_array(GoogleContactsService::CONTACTS_SCOPE, $approvedScopes, true)) {
            return $this->redirectBackToWorkspace($returnRoute)->withErrors([
                'google_contacts' => 'Izin akses Google Contacts belum dicentang pada layar persetujuan Google. Silakan hubungkan ulang dan centang izin Google Contacts.',
            ]);
        }

        $resolved = $this->resolver->resolveAndEnsureSession($actor, $teamId, $csUserId);
        $existing = CsGoogleContactAccount::where('cs_user_id', $csUserId)->first();
        $savedPreference = CsContactSavePreference::where('cs_user_id', $csUserId)->first();

        $attributes = [
            'team_id' => $resolved['team']->id,
            'connected_by_user_id' => $actor->id,
            'google_sub' => trim((string) $googleUser->getId()) ?: null,
            'google_email' => $googleEmail,
            'google_name' => trim((string) $googleUser->getName()) ?: null,
            'google_avatar' => $googleUser->getAvatar() ?: null,
            'access_token' => $accessToken,
            'token_expires_at' => now()->addSeconds(max(60, $expiresIn)),
            'scopes_json' => ! empty($approvedScopes) ? $approvedScopes : [GoogleContactsService::CONTACTS_SCOPE],
            'last_error' => null,
        ];

        if ($savedPreference) {
            $attributes = array_merge($attributes, $savedPreference->toRuleColumns());
        }

        if ($refreshToken !== '') {
            $attributes['refresh_token'] = $refreshToken;
        } elseif ($existing && $existing->google_email === $googleEmail && $existing->hasRefreshToken()) {
            // Keep previously stored refresh token when re-authorizing the same Gmail account
            $attributes['refresh_token'] = (string) $existing->refresh_token;
        } else {
            $attributes['refresh_token'] = null;
        }

        $account = CsGoogleContactAccount::updateOrCreate(
            ['cs_user_id' => $csUserId],
            $attributes
        );

        if (! $savedPreference) {
            CsContactSavePreference::saveForCs(
                (int) $resolved['team']->id,
                (int) $resolved['csUser']->id,
                [
                    'auto_sync_enabled' => (bool) $account->auto_sync_enabled,
                    'auto_sync_interval_minutes' => (int) ($account->auto_sync_interval_minutes ?: 1440),
                    'only_promo_leads' => (bool) $account->only_promo_leads,
                    'reset_per_day' => (bool) $account->reset_per_day,
                    'name_prefix' => (string) ($account->name_prefix ?: 'A'),
                    'name_template' => (string) ($account->name_template ?: WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE),
                    'start_counter' => max(1, (int) ($account->start_counter ?: 1)),
                    'ignore_phones_json' => array_values((array) ($account->ignore_phones_json ?? [])),
                ],
                (int) $actor->id
            );
        }

        $this->activityLogger->log(
            'cs_wa_google_contacts',
            'google_contacts_connected',
            "Menghubungkan Google Contacts ({$googleEmail}) untuk CS {$resolved['csUser']->name}",
            [
                'user' => $actor,
                'team_id' => $resolved['team']->id,
                'subject' => $account,
                'subject_label' => $googleEmail,
                'request' => $request,
            ]
        );

        $refreshNote = $account->hasRefreshToken()
            ? ' Auto-save latar belakang dalam kondisi nonaktif secara default dan bisa diaktifkan di Pengaturan.'
            : ' Catatan: refresh token tidak diberikan Google; jika sesi habis, hubungkan ulang akun.';

        return $this->redirectBackToWorkspace($returnRoute, $csUserId)->with(
            'success',
            "Akun Google Contacts ({$googleEmail}) berhasil terhubung untuk CS {$resolved['csUser']->name}.{$refreshNote}"
        );
    }

    public function disconnect(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'cs_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        $account = CsGoogleContactAccount::where('cs_user_id', $resolved['csUser']->id)->first();
        if (! $account) {
            return response()->json(['ok' => true, 'message' => 'Akun Google Contacts sudah tidak terhubung.']);
        }

        $email = $account->google_email;

        // Preserve saved naming/filter rules so reconnecting Google Contacts keeps user settings intact
        $savedPref = CsContactSavePreference::saveForCs(
            (int) $resolved['team']->id,
            (int) $resolved['csUser']->id,
            [
                'auto_sync_enabled' => (bool) $account->auto_sync_enabled,
                'auto_sync_interval_minutes' => (int) ($account->auto_sync_interval_minutes ?: 1440),
                'only_promo_leads' => (bool) $account->only_promo_leads,
                'reset_per_day' => (bool) $account->reset_per_day,
                'name_prefix' => (string) ($account->name_prefix ?: 'A'),
                'name_template' => (string) ($account->name_template ?: WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE),
                'start_counter' => max(1, (int) ($account->start_counter ?: 1)),
                'ignore_phones_json' => array_values((array) ($account->ignore_phones_json ?? [])),
            ],
            (int) $request->user()->id
        );

        $this->googleContacts->revokeToken($account->refresh_token ?: $account->access_token);
        $account->delete();

        $this->activityLogger->log(
            'cs_wa_google_contacts',
            'google_contacts_disconnected',
            "Memutuskan Google Contacts ({$email}) untuk CS {$resolved['csUser']->name}",
            [
                'user' => $request->user(),
                'team_id' => $resolved['team']->id,
                'subject_label' => $email,
                'request' => $request,
            ]
        );

        return response()->json([
            'ok' => true,
            'message' => "Akun Google Contacts ({$email}) berhasil diputuskan. Aturan simpan kontak Anda tetap tersimpan.",
            'preference' => $savedPref->toFrontendArray(),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'cs_user_id' => ['required', 'integer', 'exists:users,id'],
            'auto_sync_enabled' => ['required', 'boolean'],
            'auto_sync_interval_minutes' => ['required', 'integer', 'in:' . implode(',', CsGoogleContactAccount::ALLOWED_INTERVAL_MINUTES)],
            'only_promo_leads' => ['required', 'boolean'],
            'reset_per_day' => ['required', 'boolean'],
            'name_prefix' => ['nullable', 'string', 'max:12'],
            'name_template' => ['nullable', 'string', 'max:80'],
            'start_counter' => ['required', 'integer', 'min:1', 'max:999999'],
            'ignore_phones' => ['nullable'],
        ]);

        $rawTemplate = $validated['name_template'] ?? null;
        $sanitizedTemplate = filled($rawTemplate)
            ? $this->parser->sanitizeNameTemplate((string) $rawTemplate)
            : WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE;

        if (! $this->parser->hasCounterToken($sanitizedTemplate)) {
            return response()->json([
                'ok' => false,
                'error' => 'Format nama kontak harus menyertakan nomor urut {NO}, {NO2}, atau {NO3} agar setiap kontak punya nama unik.',
            ], 422);
        }

        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        $normalizedIgnores = $this->normalizeIgnorePhonesInput($validated['ignore_phones'] ?? []);

        $preference = CsContactSavePreference::saveForCs(
            (int) $resolved['team']->id,
            (int) $resolved['csUser']->id,
            [
                'auto_sync_enabled' => (bool) $validated['auto_sync_enabled'],
                'auto_sync_interval_minutes' => (int) $validated['auto_sync_interval_minutes'],
                'only_promo_leads' => (bool) $validated['only_promo_leads'],
                'reset_per_day' => (bool) $validated['reset_per_day'],
                'name_prefix' => $this->parser->sanitizeNamePrefix($validated['name_prefix'] ?? 'A'),
                'name_template' => $sanitizedTemplate,
                'start_counter' => (int) $validated['start_counter'],
                'ignore_phones_json' => $normalizedIgnores,
            ],
            (int) $request->user()->id
        );

        $account = CsGoogleContactAccount::where('cs_user_id', $resolved['csUser']->id)->first();

        $this->activityLogger->log(
            'cs_wa_google_contacts',
            'google_contacts_settings_updated',
            "Menyimpan aturan simpan kontak WA untuk CS {$resolved['csUser']->name}",
            [
                'user' => $request->user(),
                'team_id' => $resolved['team']->id,
                'subject' => $preference,
                'subject_label' => $resolved['csUser']->name,
                'after' => $preference->toRuleColumns(),
                'request' => $request,
            ]
        );

        return response()->json([
            'ok' => true,
            'message' => 'Pengaturan simpan kontak berhasil disimpan permanen.',
            'preference' => $preference->toFrontendArray(),
            'account' => $account?->toFrontendArray(),
        ]);
    }

    public function preview(Request $request, SyncWaContactsToGoogleAction $action): JsonResponse
    {
        $validated = $this->validateRunRequest($request);
        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        $account = CsGoogleContactAccount::where('cs_user_id', $resolved['csUser']->id)->first();
        $preference = CsContactSavePreference::where('cs_user_id', $resolved['csUser']->id)->first();
        $options = $this->applyPreferenceFallbacks(
            $this->extractRunOptions($request, $validated),
            $preference
        );

        try {
            $result = $action->preview(
                $resolved['team'],
                $resolved['csUser'],
                $resolved['session'],
                $account,
                $options
            );

            return response()->json($result);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    public function sync(Request $request, SyncWaContactsToGoogleAction $action): JsonResponse
    {
        $validated = $this->validateRunRequest($request);
        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        $account = CsGoogleContactAccount::where('cs_user_id', $resolved['csUser']->id)->first();
        if (! $account) {
            return response()->json([
                'ok' => false,
                'error' => 'Akun Google Contacts belum terhubung untuk CS ini. Klik "Hubungkan Akun Google Contacts" terlebih dahulu.',
            ], 422);
        }

        $options = $this->extractRunOptions($request, $validated);
        $savedPreference = $this->persistRunRuleOptionsIfPresent(
            (int) $resolved['team']->id,
            (int) $resolved['csUser']->id,
            $options,
            (int) $request->user()->id
        );
        $account->refresh();
        $triggerSource = filled($options['raw_text'] ?? null) ? 'txt_upload' : 'manual';

        try {
            $result = $action->sync(
                $request->user(),
                $resolved['team'],
                $resolved['csUser'],
                $resolved['session'],
                $account,
                $options,
                $triggerSource,
                $request
            );

            $recentItems = CsGoogleContactSyncItem::query()
                ->where('cs_user_id', $resolved['csUser']->id)
                ->orderByDesc('synced_at')
                ->orderByDesc('id')
                ->limit(30)
                ->get([
                    'id',
                    'cs_user_id',
                    'chat_date',
                    'customer_phone',
                    'assigned_name',
                    'original_wa_name',
                    'google_resource_name',
                    'trigger_source',
                    'status',
                    'error_message',
                    'synced_at',
                ])
                ->map(fn (CsGoogleContactSyncItem $item) => [
                    'id' => $item->id,
                    'cs_user_id' => $item->cs_user_id,
                    'chat_date' => $item->chat_date?->toDateString(),
                    'customer_phone' => $item->customer_phone,
                    'assigned_name' => $item->assigned_name,
                    'original_wa_name' => $item->original_wa_name,
                    'google_resource_name' => $item->google_resource_name,
                    'trigger_source' => $item->trigger_source,
                    'status' => $item->status,
                    'error_message' => $item->error_message,
                    'synced_at' => $item->synced_at?->toIso8601String(),
                ])
                ->all();

            return response()->json(array_merge($result, [
                'preference' => ($savedPreference ?? CsContactSavePreference::where('cs_user_id', $resolved['csUser']->id)->first())?->toFrontendArray(),
                'recent_items' => $recentItems,
            ]));
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
                'preference' => ($savedPreference ?? CsContactSavePreference::where('cs_user_id', $resolved['csUser']->id)->first())?->toFrontendArray(),
                'account' => $account->fresh()?->toFrontendArray(),
            ], 422);
        }
    }

    public function downloadVcf(Request $request, SyncWaContactsToGoogleAction $action): Response|JsonResponse
    {
        $validated = $this->validateRunRequest($request);
        $resolved = $this->resolver->resolveAndEnsureSession(
            $request->user(),
            (int) $validated['team_id'],
            (int) $validated['cs_user_id']
        );

        $account = CsGoogleContactAccount::where('cs_user_id', $resolved['csUser']->id)->first();
        $rawOptions = $this->extractRunOptions($request, $validated);
        $savedPref = $this->persistRunRuleOptionsIfPresent(
            (int) $resolved['team']->id,
            (int) $resolved['csUser']->id,
            $rawOptions,
            (int) $request->user()->id
        );
        $account?->refresh();
        $options = $this->applyPreferenceFallbacks(
            $rawOptions,
            $savedPref ?? CsContactSavePreference::where('cs_user_id', $resolved['csUser']->id)->first()
        );

        try {
            $built = $action->buildVcf(
                $resolved['team'],
                $resolved['csUser'],
                $resolved['session'],
                $account,
                $options
            );

            if ($built['preview']['unsaved_count'] === 0) {
                return response()->json([
                    'ok' => false,
                    'error' => 'Tidak ada kontak belum disave pada rentang/filter tersebut untuk diekspor ke .vcf.',
                ], 422);
            }

            return response($built['content'], 200, [
                'Content-Type' => 'text/vcard; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $built['filename'] . '"',
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateRunRequest(Request $request): array
    {
        return $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'cs_user_id' => ['required', 'integer', 'exists:users,id'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'txt_file' => ['nullable', 'file', 'mimes:txt', 'max:15360'],
            'only_promo_leads' => ['nullable', 'boolean'],
            'reset_per_day' => ['nullable', 'boolean'],
            'name_prefix' => ['nullable', 'string', 'max:12'],
            'name_template' => ['nullable', 'string', 'max:80'],
            'start_counter' => ['nullable', 'integer', 'min:1', 'max:999999'],
            'ignore_phones' => ['nullable'],
        ]);
    }

    /**
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    protected function extractRunOptions(Request $request, array $validated): array
    {
        $rawText = null;
        if ($request->hasFile('txt_file') && $request->file('txt_file')?->isValid()) {
            $rawText = (string) file_get_contents($request->file('txt_file')->getRealPath());
        }

        $nameTemplate = null;
        if (isset($validated['name_template']) && filled($validated['name_template'])) {
            $candidate = $this->parser->sanitizeNameTemplate((string) $validated['name_template']);
            if ($this->parser->hasCounterToken($candidate)) {
                $nameTemplate = $candidate;
            }
        }

        return [
            'start_date' => isset($validated['start_date']) ? (string) $validated['start_date'] : null,
            'end_date' => isset($validated['end_date']) ? (string) $validated['end_date'] : null,
            'raw_text' => $rawText,
            'only_promo_leads' => $request->has('only_promo_leads') ? $request->boolean('only_promo_leads') : null,
            'reset_per_day' => $request->has('reset_per_day') ? $request->boolean('reset_per_day') : null,
            'name_prefix' => $validated['name_prefix'] ?? null,
            'name_template' => $nameTemplate,
            'start_counter' => isset($validated['start_counter']) ? (int) $validated['start_counter'] : null,
            'ignore_phones' => $request->has('ignore_phones')
                ? $this->normalizeIgnorePhonesInput($validated['ignore_phones'])
                : null,
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function normalizeIgnorePhonesInput(mixed $raw): array
    {
        $parts = is_array($raw)
            ? $raw
            : (preg_split('/[\s,;]+/', trim((string) $raw)) ?: []);

        $normalized = [];
        foreach ($parts as $item) {
            $norm = $this->parser->normalizePhone((string) $item);
            if ($norm !== null) {
                $normalized[$norm] = true;
            }
        }

        return array_keys($normalized);
    }

    /**
     * Persist any rule options explicitly sent during sync/downloadVcf so users never have to
     * reconfigure naming/filter rules every time they save contacts.
     *
     * @param  array<string, mixed>  $options
     */
    protected function persistRunRuleOptionsIfPresent(
        int $teamId,
        int $csUserId,
        array $options,
        int $actorId
    ): ?CsContactSavePreference {
        $toPersist = [];

        if ($options['only_promo_leads'] !== null) {
            $toPersist['only_promo_leads'] = (bool) $options['only_promo_leads'];
        }
        if ($options['reset_per_day'] !== null) {
            $toPersist['reset_per_day'] = (bool) $options['reset_per_day'];
        }
        if ($options['name_prefix'] !== null && filled($options['name_prefix'])) {
            $toPersist['name_prefix'] = $this->parser->sanitizeNamePrefix((string) $options['name_prefix']);
        }
        if ($options['name_template'] !== null && filled($options['name_template'])) {
            $toPersist['name_template'] = (string) $options['name_template'];
        }
        if ($options['start_counter'] !== null) {
            $toPersist['start_counter'] = max(1, (int) $options['start_counter']);
        }
        if (is_array($options['ignore_phones'])) {
            $toPersist['ignore_phones_json'] = $options['ignore_phones'];
        }

        if (empty($toPersist)) {
            return null;
        }

        return CsContactSavePreference::saveForCs($teamId, $csUserId, $toPersist, $actorId);
    }

    /**
     * Apply saved CsContactSavePreference values as fallback when request omits rule options.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function applyPreferenceFallbacks(array $options, ?CsContactSavePreference $preference): array
    {
        if (! $preference) {
            return $options;
        }

        if ($options['only_promo_leads'] === null) {
            $options['only_promo_leads'] = (bool) $preference->only_promo_leads;
        }
        if ($options['reset_per_day'] === null) {
            $options['reset_per_day'] = (bool) $preference->reset_per_day;
        }
        if (! filled($options['name_prefix'])) {
            $options['name_prefix'] = (string) ($preference->name_prefix ?: 'A');
        }
        if (! filled($options['name_template'])) {
            $options['name_template'] = (string) ($preference->name_template ?: WaUnsavedContactParserService::DEFAULT_NAME_TEMPLATE);
        }
        if ($options['start_counter'] === null) {
            $options['start_counter'] = max(1, (int) ($preference->start_counter ?: 1));
        }
        if ($options['ignore_phones'] === null) {
            $options['ignore_phones'] = array_values((array) ($preference->ignore_phones_json ?? []));
        }

        return $options;
    }

    protected function redirectBackToWorkspace(string $returnRoute, ?int $csUserId = null): RedirectResponse
    {
        $query = $csUserId !== null && $csUserId > 0 ? ['cs_id' => $csUserId] : [];

        if ($returnRoute === 'cs-activity.index') {
            return redirect()->route('cs-activity.index', array_merge(['tab' => 'whatsapp'], $query));
        }

        return redirect()->route('cs-activity.wa.workspace', $query);
    }
}

