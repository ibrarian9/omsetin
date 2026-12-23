<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\TeamPerformanceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeamPerformanceController extends Controller
{
    public function __construct(
        protected TeamPerformanceService $performanceService
    ) {}

    public function teams(Request $request): Response
    {
        $user = $request->user();
        $selectedTeamId = $this->resolveScopedTeamId($request, $request->query('team_id'));

        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());

        $comparison = $this->performanceService->getTeamsComparison($startDate, $endDate);
        if (!$user->canAccessAllTeams()) {
            $allowedIds = $user->activeTeamIds();
            $comparison = array_values(array_filter(
                $comparison,
                fn ($row) => in_array((int) ($row['team_id'] ?? 0), $allowedIds, true)
            ));
        }

        $advertisers = $selectedTeamId === -1
            ? []
            : $this->performanceService->getAdvertisersScorecard($selectedTeamId, $startDate, $endDate);

        $advCollection = collect($advertisers);
        $totalOrders = (int) $advCollection->sum('total_orders');
        $totalBox = round((float) $advCollection->sum('total_box'), 2);
        $deliveredBox = round((float) $advCollection->sum('delivered_box'), 2);
        $inProcessBox = round((float) $advCollection->sum('in_process_box'), 2);
        $returnBox = round((float) $advCollection->sum('return_box'), 2);
        $totalPv = (int) $advCollection->sum('total_pv');
        $deliveredPv = (int) $advCollection->sum('delivered_pv');
        $inProcessPv = (int) $advCollection->sum('in_process_pv');
        $returnPv = (int) $advCollection->sum('return_pv');
        $totalRevenue = round((float) $advCollection->sum('gross_revenue'), 2);
        $totalAdSpend = (float) $advCollection->sum('ad_spend');
        $totalChats = (int) $advCollection->sum('total_chats');
        $totalReturn = (int) $advCollection->sum('return_orders');
        $totalGrossProfit = (float) $advCollection->sum('gross_profit');
        $totalNetProfit = round($totalGrossProfit - $totalAdSpend, 2);

        $avgRoas = $totalAdSpend > 0 ? round($totalRevenue / $totalAdSpend, 2) : 0.00;
        $avgCpl = $totalChats > 0 ? round($totalAdSpend / $totalChats, 2) : 0.00;
        $avgReturnRate = $totalOrders > 0 ? round(($totalReturn / $totalOrders) * 100, 2) : 0.00;
        $topAdvertiser = $advCollection->first();

        $chartData = [
            'advNames' => $advCollection->pluck('name')->toArray(),
            'revenue' => $advCollection->pluck('gross_revenue')->toArray(),
            'adSpend' => $advCollection->pluck('ad_spend')->toArray(),
            'netProfit' => $advCollection->pluck('net_profit')->toArray(),
            'orders' => $advCollection->pluck('total_orders')->toArray(),
            'boxes' => $advCollection->pluck('total_box')->toArray(),
            'chats' => $advCollection->pluck('total_chats')->toArray(),
            'roas' => $advCollection->pluck('roas')->toArray(),
        ];

        return Inertia::render('Performance/TeamsComparison', [
            'comparison' => $comparison,
            'advertisers' => $advertisers,
            'summary' => [
                'totalAdvertisers' => $advCollection->count(),
                'totalOrders' => $totalOrders,
                'totalBox' => $totalBox,
                'deliveredBox' => $deliveredBox,
                'inProcessBox' => $inProcessBox,
                'returnBox' => $returnBox,
                'totalPv' => $totalPv,
                'deliveredPv' => $deliveredPv,
                'inProcessPv' => $inProcessPv,
                'returnPv' => $returnPv,
                'totalRevenue' => $totalRevenue,
                'totalAdSpend' => $totalAdSpend,
                'totalChats' => $totalChats,
                'avgCpl' => $avgCpl,
                'totalReturn' => $totalReturn,
                'avgReturnRate' => $avgReturnRate,
                'totalGrossProfit' => $totalGrossProfit,
                'totalNetProfit' => $totalNetProfit,
                'avgRoas' => $avgRoas,
                'topAdvertiserName' => $topAdvertiser['name'] ?? '-',
                'topAdvertiserProfit' => $topAdvertiser['net_profit'] ?? 0,
            ],
            'chartData' => $chartData,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }

    public function members(Request $request): Response
    {
        $user = $request->user();
        $selectedTeamId = $this->resolveScopedTeamId($request, $request->query('team_id'));

        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());

        if ($selectedTeamId === -1) {
            $scorecard = [];
            $advertiserScorecard = [];
        } else {
            $periodOrders = $this->performanceService->loadPeriodOrders($selectedTeamId, $startDate, $endDate);
            $scorecard = $this->performanceService->getMembersScorecard($selectedTeamId, $startDate, $endDate, $periodOrders);
            $advertiserScorecard = $this->performanceService->getAdvertisersScorecard($selectedTeamId, $startDate, $endDate, $periodOrders);
        }

        $scorecardCollection = collect($scorecard);
        $advCollection = collect($advertiserScorecard);

        $totalOrders = (int) $scorecardCollection->sum('total_orders');
        $totalBox = round((float) $scorecardCollection->sum('total_box'), 2);
        $allBox = round((float) $scorecardCollection->sum('all_box'), 2);
        $deliveredBox = round((float) $scorecardCollection->sum('delivered_box'), 2);
        $inProcessBox = round((float) $scorecardCollection->sum('in_process_box'), 2);
        $returnBox = round((float) $scorecardCollection->sum('return_box'), 2);
        $totalPv = (int) $scorecardCollection->sum('total_pv');
        $deliveredPv = (int) $scorecardCollection->sum('delivered_pv');
        $inProcessPv = (int) $scorecardCollection->sum('in_process_pv');
        $returnPv = (int) $scorecardCollection->sum('return_pv');
        $totalRevenue = round((float) $scorecardCollection->sum('gross_revenue'), 2);
        $totalProfit = (float) $scorecardCollection->sum('gross_profit');
        $totalReturn = (int) $scorecardCollection->sum('return_orders');
        $avgReturnRate = $totalOrders > 0 ? round(($totalReturn / $totalOrders) * 100, 2) : 0.00;
        $avgReturnBoxRate = $allBox > 0 ? round(($returnBox / $allBox) * 100, 2) : 0.00;

        $totalAdSpend = (float) $advCollection->sum('ad_spend');
        $totalNetProfitAfterAds = round($totalProfit - $totalAdSpend, 2);
        $totalIncomingChats = (int) $scorecardCollection->sum('incoming_chats');
        $totalFollowupChats = (int) $scorecardCollection->sum('followup_chats');
        $avgCsClosingRate = $totalIncomingChats > 0 ? round(($totalOrders / $totalIncomingChats) * 100, 1) : 0.0;
        $avgBoxClosingRate = $totalIncomingChats > 0 ? round(($totalBox / $totalIncomingChats) * 100, 1) : 0.0;

        $closingBreakdownTotal = [
            'O' => $scorecardCollection->sum('closing_breakdown.O'),
            'F' => $scorecardCollection->sum('closing_breakdown.F'),
            'R' => $scorecardCollection->sum('closing_breakdown.R'),
            'F_DB' => $scorecardCollection->sum('closing_breakdown.F_DB'),
            'R_DB' => $scorecardCollection->sum('closing_breakdown.R_DB'),
        ];

        $closingBoxBreakdownTotal = [
            'O' => round((float) $scorecardCollection->sum('closing_box_breakdown.O'), 2),
            'F' => round((float) $scorecardCollection->sum('closing_box_breakdown.F'), 2),
            'R' => round((float) $scorecardCollection->sum('closing_box_breakdown.R'), 2),
            'F_DB' => round((float) $scorecardCollection->sum('closing_box_breakdown.F_DB'), 2),
            'R_DB' => round((float) $scorecardCollection->sum('closing_box_breakdown.R_DB'), 2),
        ];

        $fuComplianceTotals = [
            'fu_1' => (int) $scorecardCollection->sum('fu_compliance.fu_1'),
            'fu_2' => (int) $scorecardCollection->sum('fu_compliance.fu_2'),
            'fu_3' => (int) $scorecardCollection->sum('fu_compliance.fu_3'),
            'fu_4' => (int) $scorecardCollection->sum('fu_compliance.fu_4'),
        ];

        // Chart Data per CS (memprioritaskan Box + menjaga kompatibilitas Orders)
        $chartData = [
            'csNames' => $scorecardCollection->pluck('name')->toArray(),
            'orders' => $scorecardCollection->pluck('total_orders')->toArray(),
            'boxes' => $scorecardCollection->pluck('total_box')->toArray(),
            'profits' => $scorecardCollection->pluck('gross_profit')->toArray(),
            'closing_O' => $scorecardCollection->pluck('closing_breakdown.O')->toArray(),
            'closing_F' => $scorecardCollection->pluck('closing_breakdown.F')->toArray(),
            'closing_R' => $scorecardCollection->pluck('closing_breakdown.R')->toArray(),
            'closing_box_O' => $scorecardCollection->pluck('closing_box_breakdown.O')->toArray(),
            'closing_box_F' => $scorecardCollection->pluck('closing_box_breakdown.F')->toArray(),
            'closing_box_R' => $scorecardCollection->pluck('closing_box_breakdown.R')->toArray(),
            'advNames' => $advCollection->pluck('name')->toArray(),
            'advSpend' => $advCollection->pluck('ad_spend')->toArray(),
            'advRevenue' => $advCollection->pluck('gross_revenue')->toArray(),
            'advNetProfit' => $advCollection->pluck('net_profit')->toArray(),
            'advBoxes' => $advCollection->pluck('total_box')->toArray(),
        ];

        $allActiveTeams = app(\App\Services\ReferenceDataCache::class)->activeTeams();
        $teams = $user->canAccessAllTeams()
            ? $allActiveTeams->map(fn ($t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name])->values()
            : $allActiveTeams
                ->whereIn('id', $user->activeTeamIds())
                ->map(fn ($t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name])
                ->values();

        return Inertia::render('Performance/MemberScorecard', [
            'scorecard' => $scorecard,
            'advertiserScorecard' => $advertiserScorecard,
            'summary' => [
                'totalOrders' => $totalOrders,
                'totalBox' => $totalBox,
                'allBox' => $allBox,
                'deliveredBox' => $deliveredBox,
                'inProcessBox' => $inProcessBox,
                'returnBox' => $returnBox,
                'totalPv' => $totalPv,
                'deliveredPv' => $deliveredPv,
                'inProcessPv' => $inProcessPv,
                'returnPv' => $returnPv,
                'totalRevenue' => $totalRevenue,
                'totalProfit' => $totalProfit,
                'totalAdSpend' => $totalAdSpend,
                'totalNetProfitAfterAds' => $totalNetProfitAfterAds,
                'totalReturn' => $totalReturn,
                'avgReturnRate' => $avgReturnRate,
                'avgReturnBoxRate' => $avgReturnBoxRate,
                'totalIncomingChats' => $totalIncomingChats,
                'totalFollowupChats' => $totalFollowupChats,
                'avgCsClosingRate' => $avgCsClosingRate,
                'avgBoxClosingRate' => $avgBoxClosingRate,
                'closingBreakdown' => $closingBreakdownTotal,
                'closingBoxBreakdown' => $closingBoxBreakdownTotal,
                'fuComplianceTotals' => $fuComplianceTotals,
                'totalCsCount' => $scorecardCollection->count(),
                'totalAdvCount' => $advCollection->count(),
            ],
            'chartData' => $chartData,
            'teams' => $teams,
            'filters' => [
                'team_id' => $selectedTeamId !== null && $selectedTeamId > 0 ? $selectedTeamId : null,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ]);
    }
}
