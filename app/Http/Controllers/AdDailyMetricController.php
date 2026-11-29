<?php

namespace App\Http\Controllers;

use App\Actions\Ads\DeleteAdDailyMetricAction;
use App\Actions\Ads\ToggleAdMetricVerificationAction;
use App\Actions\Ads\UpsertAdDailyMetricAction;
use App\Actions\Teams\TeamFilterOptionsAction;
use App\Http\Requests\Ads\BatchStoreAdDailyMetricRequest;
use App\Http\Requests\Ads\ParseAdDailyMetricRequest;
use App\Http\Requests\Ads\StoreAdDailyMetricRequest;
use App\Models\AdDailyMetric;
use App\Models\AdPlatform;
use App\Models\AiSetting;
use App\Models\Team;
use App\Services\AdDailyAnalysisQueryService;
use App\Services\NineRouterAdSpendParserService;
use App\Services\NineRouterOrderParserService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdDailyMetricController extends Controller
{
    public function __construct(
        protected AdDailyAnalysisQueryService $analysisQuery,
        protected TeamFilterOptionsAction $teamOptions,
        protected NineRouterAdSpendParserService $spendParser
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $selectedTeamId = $this->resolveScopedTeamId($request, $request->query('team_id'));
        $selectedAdvertiserId = $request->query('advertiser_id') ? (int) $request->query('advertiser_id') : null;

        $startDate = (string) $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = (string) $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());

        $teams = $this->teamOptions->accessibleTeams($user);
        $analysis = null;
        $resolveAnalysis = function () use (&$analysis, $user, $selectedTeamId, $selectedAdvertiserId, $startDate, $endDate, $teams) {
            return $analysis ??= $this->analysisQuery->buildAnalysisPayload(
                $user,
                $selectedTeamId,
                $selectedAdvertiserId,
                $startDate,
                $endDate,
                $teams
            );
        };

        return Inertia::render('Ads/DailyAnalysis', [
            'metrics' => fn () => $resolveAnalysis()['metrics'],
            'snapshots' => Inertia::defer(
                fn () => $this->analysisQuery->getSnapshotsKeyedByDate($selectedTeamId, $startDate, $endDate),
                'charts'
            ),
            'advertisers' => fn () => $resolveAnalysis()['advertisers'],
            'advertiserStats' => fn () => $resolveAnalysis()['advertiserStats'],
            'stats' => fn () => $resolveAnalysis()['stats'],
            'chartData' => Inertia::defer(
                fn () => $this->analysisQuery->getDeferredChartData($selectedTeamId, $selectedAdvertiserId, $startDate, $endDate),
                'charts'
            ),
            'teams' => fn () => $teams,
            'platforms' => fn () => AdPlatform::where('is_active', true)->get(['id', 'code', 'name', 'default_tax_percent']),
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'team_id' => ($selectedTeamId !== null && $selectedTeamId > 0) ? $selectedTeamId : null,
                'advertiser_id' => $selectedAdvertiserId,
            ],
            'permissions' => fn () => $user->teamPermissionProfile($selectedTeamId),
            'aiConfig' => fn () => (function () {
                $cfg = AiSetting::resolvedConfig();

                return [
                    'provider' => $cfg['provider'],
                    'default_model' => $cfg['default_model'],
                    'has_api_key' => $cfg['has_api_key'],
                    'curated_models' => NineRouterOrderParserService::CURATED_ANTIGRAVITY_MODELS,
                ];
            })(),
        ]);
    }

    public function parse(ParseAdDailyMetricRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();
        $scopedTeamId = $this->resolveScopedTeamId($request, $validated['team_id'] ?? null);
        if ($scopedTeamId === -1) {
            abort(403, 'Akun Anda belum terhubung ke tim aktif.');
        }

        $effectiveTeamId = (int) ($validated['team_id'] ?? $scopedTeamId ?: Team::where('is_active', true)->value('id'));
        $profile = $user->teamPermissionProfile($effectiveTeamId);

        if (!$profile['has_active_team'] || !$profile['can_input_ads']) {
            abort(403, 'Hanya Advertiser, Junior Dealer, Ketua Tim, Finance tim, Akuntansi, atau Owner yang dapat memproses input spend iklan.');
        }

        $defaultAdvId = $profile['lock_advertiser_to_self']
            ? (int) $user->id
            : ($validated['default_advertiser_user_id'] ?? null);

        $result = $this->spendParser->parseSpendText($validated['raw_text'], [
            'mode' => $validated['mode'] ?? 'ai',
            'model' => $validated['model'] ?? null,
            'team_id' => $effectiveTeamId,
            'default_advertiser_user_id' => $defaultAdvId,
            'default_ad_platform_id' => $validated['default_ad_platform_id'] ?? null,
            'default_tax_percent' => $validated['default_tax_percent'] ?? 1.00,
        ]);

        if ($profile['lock_advertiser_to_self'] && !empty($result['entries']) && is_array($result['entries'])) {
            $clamped = array_map(function (array $row) use ($user, $effectiveTeamId) {
                $row['team_id'] = $effectiveTeamId;
                $row['advertiser_user_id'] = (int) $user->id;
                $row['advertiser_name'] = $user->name;

                return $row;
            }, $result['entries']);
            $result['entries'] = $this->spendParser->annotateExistingConflicts($clamped);
        }

        return response()->json($result);
    }

    public function store(StoreAdDailyMetricRequest $request, UpsertAdDailyMetricAction $action): RedirectResponse
    {
        $action->executeSingle($request->validated(), $request->user(), $request);

        return back()->with('success', 'Data iklan harian per advertiser berhasil disimpan.');
    }

    public function batchStore(BatchStoreAdDailyMetricRequest $request, UpsertAdDailyMetricAction $action): RedirectResponse
    {
        $count = $action->executeBatch($request->validated('entries'), $request->user(), $request);

        return back()->with('success', "{$count} entri data iklan berhasil disimpan secara batch.");
    }

    public function verify(Request $request, AdDailyMetric $metric, ToggleAdMetricVerificationAction $action): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $metric->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat memverifikasi spend iklan.');
        }

        $action->execute($metric, $request);

        return back()->with('success', 'Status verifikasi akuntansi diperbarui.');
    }

    public function destroy(Request $request, AdDailyMetric $metric, DeleteAdDailyMetricAction $action): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $metric->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat menghapus data spend iklan.');
        }

        $metricDate = $action->execute($metric, $request);

        return back()->with('success', "Data spend iklan tanggal {$metricDate} berhasil dihapus.");
    }
}
