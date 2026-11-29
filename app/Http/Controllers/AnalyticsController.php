<?php

namespace App\Http\Controllers;

use App\Actions\Teams\TeamFilterOptionsAction;
use App\Services\AnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function __construct(
        protected AnalyticsService $analyticsService,
        protected TeamFilterOptionsAction $teamOptions
    ) {}

    public function productsAndRegions(Request $request): Response
    {
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request, $request->query('team_id'));

        $startDate = (string) $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = (string) $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());

        $advertiserId = $request->filled('advertiser_id') && is_numeric($request->query('advertiser_id'))
            ? (int) $request->query('advertiser_id')
            : null;
        $csId = $request->filled('cs_id') && is_numeric($request->query('cs_id'))
            ? (int) $request->query('cs_id')
            : null;
        $closingType = $request->filled('closing_type') ? (string) $request->query('closing_type') : null;

        $report = null;
        $resolveReport = function () use (&$report, $teamId, $startDate, $endDate, $advertiserId, $csId, $closingType) {
            return $report ??= $this->analyticsService->getProductsAndRegionsReport(
                $teamId,
                $startDate,
                $endDate,
                $advertiserId,
                $csId,
                $closingType
            );
        };

        return Inertia::render('Analytics/ProductsRegions', [
            'summary' => fn () => $resolveReport()['summary'],
            'products' => fn () => $resolveReport()['products'],
            'regions' => fn () => $resolveReport()['regions'],
            'charts' => Inertia::defer(
                fn () => $this->analyticsService->getDeferredChartsOnly(
                    $teamId,
                    $startDate,
                    $endDate,
                    $advertiserId,
                    $csId,
                    $closingType
                )
            ),
            'teams' => fn () => $this->teamOptions->accessibleTeams($user),
            'advertisers' => fn () => $this->teamOptions->advertiserUsersForTeam($teamId),
            'csList' => fn () => $this->teamOptions->csUsersForTeam($teamId),
            'filters' => [
                'team_id' => $teamId === -1 ? 'none' : ($teamId ? (string) $teamId : 'all'),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'advertiser_id' => $advertiserId ? (string) $advertiserId : '',
                'cs_id' => $csId ? (string) $csId : '',
                'closing_type' => $closingType ?: '',
            ],
        ]);
    }
}
