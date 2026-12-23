<?php

namespace App\Http\Controllers;

use App\Models\AiSetting;
use App\Models\Courier;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Concerns\InteractsWithNineRouter;
use App\Services\NineRouterOrderParserService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AiOrderImportController extends Controller
{
    public function __construct(
        protected NineRouterOrderParserService $parser
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $activeTeamId = $this->resolveScopedTeamId($request);
        if ($activeTeamId === -1) {
            abort(403, 'Akun Anda belum terhubung ke tim aktif untuk mengakses impor order AI.');
        }

        $permissions = $user->teamPermissionProfile($activeTeamId);

        $refCache = app(\App\Services\ReferenceDataCache::class);
        $bundles = $refCache->activeBundlesCompact();
        $couriers = $refCache->activeCouriers();
        $paymentMethods = $refCache->paymentMethods();
        $teams = $user->canAccessAllTeams()
            ? Team::where('is_active', true)->with('activeMembers')->get()
            : Team::whereIn('id', $user->activeTeamIds())->where('is_active', true)->with('activeMembers')->get();

        $csQuery = User::where('global_role', 'member');
        if ($activeTeamId === -1) {
            $csQuery->whereRaw('1 = 0');
        } elseif ($activeTeamId !== null) {
            $csQuery->whereHas('teams', fn ($q) => $q->where('teams.id', $activeTeamId)->where(function ($sub) {
                $sub->where('team_user.is_cs', true)->orWhere('team_user.team_role', 'cs');
            }));
        }
        $csUsers = $csQuery->get(['id', 'name', 'cs_code']);

        $resolved = AiSetting::resolvedConfig();

        return Inertia::render('Orders/AiImport', [
            'bundles' => $bundles,
            'couriers' => $couriers,
            'paymentMethods' => $paymentMethods,
            'teams' => $teams,
            'csUsers' => $csUsers,
            'activeTeamId' => $activeTeamId && $activeTeamId > 0 ? (string) $activeTeamId : '',
            'permissions' => $user->teamPermissionProfile($activeTeamId),
            'aiConfig' => [
                'provider' => $resolved['provider'],
                'base_url' => $resolved['base_url'],
                'default_model' => $resolved['default_model'],
                'has_api_key' => $resolved['has_api_key'],
                'masked_api_key' => $resolved['masked_api_key'],
                'curated_models' => NineRouterOrderParserService::CURATED_ANTIGRAVITY_MODELS,
            ],
        ]);
    }

    /**
     * Shared validation rules for external 9Router base URLs (with SSRF guard).
     *
     * @return array<int, mixed>
     */
    protected function baseUrlValidationRules(bool $required = false): array
    {
        $allowPrivate = (bool) config('services.nine_router.allow_private_urls', false);

        return [
            $required ? 'required' : 'nullable',
            'url:http,https',
            'max:255',
            function (string $attribute, mixed $value, Closure $fail) use ($allowPrivate): void {
                $error = InteractsWithNineRouter::validateExternalBaseUrl(
                    is_string($value) ? $value : null,
                    $allowPrivate
                );

                if ($error !== null) {
                    $fail($error);
                }
            },
        ];
    }

    public function parse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'raw_text' => 'required|string|min:5|max:250000',
            'mode' => 'nullable|in:ai,local',
            'model' => 'nullable|string|max:150',
            'team_id' => 'nullable|exists:teams,id',
            'default_cs_user_id' => 'nullable|exists:users,id',
            'base_url' => $this->baseUrlValidationRules(),
            'api_key' => 'nullable|string|max:500',
        ]);

        $user = $request->user();
        $scopedTeamId = $this->resolveScopedTeamId($request, $validated['team_id'] ?? null);
        if ($scopedTeamId === -1) {
            abort(403, 'Akun Anda belum terhubung ke tim aktif untuk melakukan impor order.');
        }

        $effectiveTeamId = $validated['team_id'] ?? $scopedTeamId;
        $profile = $user->teamPermissionProfile((int) $effectiveTeamId);
        if (!$profile['can_input_order']) {
            abort(403, 'Akun Anda tidak memiliki izin menginput order di tim ini.');
        }

        $canOverrideAiCredentials = (bool) ($profile['can_manage_ai_settings'] ?? false);

        $result = $this->parser->parseOrdersText($validated['raw_text'], [
            'mode' => $validated['mode'] ?? 'ai',
            'model' => $validated['model'] ?? null,
            'team_id' => $effectiveTeamId,
            'default_cs_user_id' => $profile['lock_cs_to_self'] ? $user->id : ($validated['default_cs_user_id'] ?? null),
            'base_url' => $canOverrideAiCredentials ? ($validated['base_url'] ?? null) : null,
            'api_key' => $canOverrideAiCredentials ? ($validated['api_key'] ?? null) : null,
        ]);

        // Clamp parsed drafts automatically to the user's allowed role portion for CS / Adv / JD
        if (!$profile['is_manager'] && !empty($result['orders']) && is_array($result['orders'])) {
            $result['orders'] = array_map(function (array $row) use ($profile, $user, $effectiveTeamId) {
                $row['team_id'] = (int) $effectiveTeamId;
                if ($profile['lock_advertiser_to_self']) {
                    $row['advertiser_user_id'] = $user->id;
                }
                if ($profile['lock_cs_to_self']) {
                    $row['cs_user_id'] = $user->id;
                }
                return $row;
            }, $result['orders']);
        }

        return response()->json($result);
    }

    public function models(Request $request): JsonResponse
    {
        $user = $request->user();
        $scopedTeamId = $this->resolveScopedTeamId($request);
        if ($scopedTeamId === -1) {
            abort(403, 'Akun Anda belum terhubung ke tim aktif untuk memuat model AI.');
        }

        $profile = $user->teamPermissionProfile($scopedTeamId);
        if (!$profile['can_input_order'] && !$profile['can_manage_ai_settings']) {
            abort(403, 'Akun Anda tidak memiliki izin mengakses konfigurasi model AI.');
        }

        $validated = $request->validate([
            'base_url' => $this->baseUrlValidationRules(),
            'api_key' => 'nullable|string|max:500',
        ]);

        $canOverrideAiCredentials = (bool) ($profile['can_manage_ai_settings'] ?? false);

        $result = $this->parser->fetchModels(
            $canOverrideAiCredentials ? ($validated['base_url'] ?? null) : null,
            $canOverrideAiCredentials ? ($validated['api_key'] ?? null) : null
        );

        return response()->json($result);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->isOwner()) {
            abort(403, 'Hanya Super Admin (Owner) yang dapat mengubah pengaturan endpoint & API key AI global.');
        }

        $validated = $request->validate([
            'base_url' => $this->baseUrlValidationRules(required: true),
            'default_model' => 'required|string|max:150',
            'api_key' => 'nullable|string|max:500',
            'clear_api_key' => 'nullable|boolean',
        ]);

        $existing = AiSetting::query()->latest('id')->first();
        $normalizedBaseUrl = $this->parser->normalizeBaseUrl($validated['base_url']);

        $newApiKey = $existing?->api_key;
        if (!empty($validated['clear_api_key'])) {
            $newApiKey = null;
        } elseif (!empty($validated['api_key'])) {
            $newApiKey = trim($validated['api_key']);
        }

        $payload = [
            'provider' => '9router',
            'base_url' => $normalizedBaseUrl,
            'default_model' => trim($validated['default_model']),
            'api_key' => $newApiKey,
            'updated_by_user_id' => auth()->id(),
        ];

        if ($existing) {
            $existing->update($payload);
            $record = $existing;
        } else {
            $record = AiSetting::create($payload);
        }

        app(ActivityLogger::class)->log('ai_setting', 'ai_settings_updated', 'Memperbarui konfigurasi endpoint & model 9Router AI', [
            'subject' => $record,
            'subject_label' => $record->default_model,
            'after' => [
                'base_url' => $record->base_url,
                'default_model' => $record->default_model,
                'has_api_key' => !empty($record->api_key),
            ],
            'request' => $request,
        ]);

        return response()->json([
            'ok' => true,
            'message' => 'Konfigurasi 9Router & model Antigravity IDE berhasil disimpan.',
            'aiConfig' => [
                'provider' => $record->provider,
                'base_url' => $record->base_url,
                'default_model' => $record->default_model,
                'has_api_key' => !empty($record->api_key),
                'masked_api_key' => AiSetting::maskKey($record->api_key),
            ],
        ]);
    }
}
