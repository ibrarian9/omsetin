<?php

namespace App\Http\Controllers;

use App\Models\AiSetting;
use App\Models\Courier;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use App\Services\NineRouterOrderParserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AiOrderImportController extends Controller
{
    public function __construct(
        protected NineRouterOrderParserService $parser
    ) {}

    public function index(): Response
    {
        $bundles = ProductBundle::where('is_active', true)->orderBy('id')->get();
        $couriers = Courier::where('is_active', true)->get();
        $paymentMethods = PaymentMethod::all();
        $teams = Team::where('is_active', true)->with('activeMembers')->get();

        $activeTeamId = session('active_team_id');
        if (!$activeTeamId || $activeTeamId === 'all') {
            $azizTeam = Team::where('code', 'TIM-AZIZ')->first();
            $activeTeamId = $azizTeam ? (string) $azizTeam->id : null;
        }

        $csQuery = User::where('global_role', 'member');
        if ($activeTeamId && $activeTeamId !== 'all') {
            $csQuery->whereHas('teams', fn ($q) => $q->where('teams.id', (int) $activeTeamId)->where(function ($sub) {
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
            'activeTeamId' => $activeTeamId,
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

    public function parse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'raw_text' => 'required|string|min:5',
            'mode' => 'nullable|in:ai,local',
            'model' => 'nullable|string|max:150',
            'team_id' => 'nullable|exists:teams,id',
            'default_cs_user_id' => 'nullable|exists:users,id',
            'base_url' => 'nullable|url|max:255',
            'api_key' => 'nullable|string|max:500',
        ]);

        $result = $this->parser->parseOrdersText($validated['raw_text'], [
            'mode' => $validated['mode'] ?? 'ai',
            'model' => $validated['model'] ?? null,
            'team_id' => $validated['team_id'] ?? null,
            'default_cs_user_id' => $validated['default_cs_user_id'] ?? null,
            'base_url' => $validated['base_url'] ?? null,
            'api_key' => $validated['api_key'] ?? null,
        ]);

        return response()->json($result);
    }

    public function models(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'base_url' => 'nullable|url|max:255',
            'api_key' => 'nullable|string|max:500',
        ]);

        $result = $this->parser->fetchModels(
            $validated['base_url'] ?? null,
            $validated['api_key'] ?? null
        );

        return response()->json($result);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'base_url' => 'required|url|max:255',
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

        $record = AiSetting::updateOrCreate(
            ['id' => $existing?->id ?? 1],
            [
                'provider' => '9router',
                'base_url' => $normalizedBaseUrl,
                'default_model' => trim($validated['default_model']),
                'api_key' => $newApiKey,
                'updated_by_user_id' => auth()->id(),
            ]
        );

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

