<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\User;
use App\Services\AnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function __construct(
        protected AnalyticsService $analyticsService
    ) {}

    public function productsAndRegions(Request $request): Response
    {
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request, $request->query('team_id'));

        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());

        $advertiserId = $request->filled('advertiser_id') && is_numeric($request->query('advertiser_id'))
            ? (int) $request->query('advertiser_id')
            : null;
        $csId = $request->filled('cs_id') && is_numeric($request->query('cs_id'))
            ? (int) $request->query('cs_id')
            : null;
        $closingType = $request->filled('closing_type') ? (string) $request->query('closing_type') : null;

        $report = $this->analyticsService->getProductsAndRegionsReport(
            $teamId,
            $startDate,
            $endDate,
            $advertiserId,
            $csId,
            $closingType
        );

        $teams = $user->canAccessAllTeams()
            ? Team::where('is_active', true)->get(['id', 'code', 'name'])
            : Team::whereIn('id', $user->activeTeamIds())->where('is_active', true)->get(['id', 'code', 'name']);

        $advQuery = User::where('global_role', 'member');
        $csQuery = User::where('global_role', 'member');
        if ($teamId === -1) {
            $advQuery->whereRaw('1 = 0');
            $csQuery->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $advQuery->whereHas('teams', fn ($q) => $q->where('teams.id', $teamId)->where(function ($sub) {
                $sub->where('team_user.is_advertiser', true)->orWhereIn('team_user.team_role', ['advertiser', 'leader']);
            }));
            $csQuery->whereHas('teams', fn ($q) => $q->where('teams.id', $teamId)->where(function ($sub) {
                $sub->where('team_user.is_cs', true)->orWhere('team_user.team_role', 'cs');
            }));
        }

        return Inertia::render('Analytics/ProductsRegions', [
            'summary' => $report['summary'],
            'products' => $report['products'],
            'regions' => $report['regions'],
            'charts' => $report['charts'],
            'teams' => $teams,
            'advertisers' => $advQuery->orderBy('name')->get(['id', 'name', 'cs_code']),
            'csList' => $csQuery->orderBy('name')->get(['id', 'name', 'cs_code']),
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

