<?php

namespace App\Http\Controllers;

use App\Actions\Imports\ImportAccountantReportXlsxAction;
use App\Actions\Teams\TeamFilterOptionsAction;
use App\Models\AdPlatform;
use App\Services\MenuAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ExcelReportImportController extends Controller
{
    public function __construct(
        protected TeamFilterOptionsAction $teamOptions,
        protected MenuAccessService $menuAccess,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $activeTeamId = $this->resolveScopedTeamId($request);
        if ($activeTeamId === -1) {
            abort(403, 'Akun Anda belum terhubung ke tim aktif untuk mengakses impor Excel.');
        }

        $teams = $this->teamOptions->accessibleTeams($user, withActiveMembers: true);
        $adPlatforms = AdPlatform::orderBy('id')->get(['id', 'code', 'name', 'default_tax_percent']);
        $permissions = $user->teamPermissionProfile($activeTeamId);

        $canImportAdMetrics = $user->canManageTeamData($activeTeamId)
            || $this->menuAccess->canAccessMenu($user, 'ads_spend', $activeTeamId);
        $canImportProducts = $user->canManageTeamData($activeTeamId)
            || $this->menuAccess->canAccessMenu($user, 'products_catalog', $activeTeamId);

        return Inertia::render('Orders/ExcelImport', [
            'teams' => $teams,
            'adPlatforms' => $adPlatforms,
            'activeTeamId' => $activeTeamId && $activeTeamId > 0 ? (string) $activeTeamId : '',
            'permissions' => array_merge($permissions, [
                'can_import_ad_metrics' => $canImportAdMetrics,
                'can_import_products' => $canImportProducts,
            ]),
        ]);
    }

    public function preview(Request $request, ImportAccountantReportXlsxAction $action): JsonResponse
    {
        $validated = $this->validateUploadRequest($request);
        $file = $request->file('file');

        try {
            $result = $action->preview(
                $file->getRealPath(),
                $request->user(),
                $this->extractOptions($request, $validated)
            );

            return response()->json($result);
        } catch (Throwable $e) {
            if (method_exists($e, 'getStatusCode') && (int) $e->getStatusCode() === 403) {
                throw $e;
            }

            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    public function import(Request $request, ImportAccountantReportXlsxAction $action): JsonResponse
    {
        $validated = $this->validateUploadRequest($request);
        $file = $request->file('file');

        try {
            $result = $action->import(
                $file->getRealPath(),
                (string) $file->getClientOriginalName(),
                $request->user(),
                $this->extractOptions($request, $validated),
                $request
            );

            return response()->json($result);
        } catch (Throwable $e) {
            if (method_exists($e, 'getStatusCode') && (int) $e->getStatusCode() === 403) {
                throw $e;
            }

            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateUploadRequest(Request $request): array
    {
        return $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx', 'max:20480'],
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'advertiser_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'fallback_cs_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'ad_platform_id' => ['nullable', 'integer', 'exists:ad_platforms,id'],
            'selected_sheets' => ['nullable', 'array'],
            'selected_sheets.*' => ['string', 'max:120'],
            'import_orders' => ['nullable', 'boolean'],
            'import_ad_metrics' => ['nullable', 'boolean'],
            'import_products' => ['nullable', 'boolean'],
        ], [
            'file.required' => 'Pilih file Excel (.xlsx) terlebih dahulu.',
            'file.extensions' => 'File harus berformat Excel .xlsx (bukan .xls atau .csv).',
            'file.max' => 'Ukuran file maksimal 20 MB.',
        ]);
    }

    /**
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    protected function extractOptions(Request $request, array $validated): array
    {
        return [
            'team_id' => (int) $validated['team_id'],
            'advertiser_user_id' => isset($validated['advertiser_user_id']) ? (int) $validated['advertiser_user_id'] : null,
            'fallback_cs_user_id' => isset($validated['fallback_cs_user_id']) ? (int) $validated['fallback_cs_user_id'] : null,
            'ad_platform_id' => isset($validated['ad_platform_id']) ? (int) $validated['ad_platform_id'] : null,
            'selected_sheets' => $validated['selected_sheets'] ?? null,
            'import_orders' => $request->has('import_orders') ? $request->boolean('import_orders') : true,
            'import_ad_metrics' => $request->has('import_ad_metrics') ? $request->boolean('import_ad_metrics') : true,
            'import_products' => $request->has('import_products') ? $request->boolean('import_products') : true,
        ];
    }
}
