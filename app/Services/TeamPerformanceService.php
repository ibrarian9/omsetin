<?php

namespace App\Services;

use App\Concerns\TeamScope;
use App\Models\AdDailyMetric;
use App\Models\CsDailyReport;
use App\Models\Order;
use App\Models\Team;
use App\Models\TeamUser;
use Carbon\Carbon;

class TeamPerformanceService
{
    public function __construct(
        protected ProfitLossService $profitLossService
    ) {}

    /**
     * Compare all teams ranking in bulk SQL (avoids per-team N+1 summary queries).
     */
    public function getTeamsComparison(string $startDate, string $endDate): array
    {
        $teams = Team::where('is_active', true)->with('leader:id,name')->get(['id', 'code', 'name', 'leader_user_id']);
        $teamIds = $teams->pluck('id')->all();

        $ordersByTeam = Order::withoutGlobalScope(TeamScope::class)
            ->whereBetween('order_date', [$startDate, $endDate])
            ->whereIn('team_id', $teamIds ?: [-1])
            ->groupBy('team_id')
            ->selectRaw("
                team_id,
                COUNT(*) as total_orders,
                SUM(CASE WHEN shipping_status = 'return' THEN 1 ELSE 0 END) as return_orders,
                COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN total_box ELSE 0 END), 0) as total_box,
                COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN gross_revenue ELSE 0 END), 0) as gross_revenue,
                COALESCE(SUM(gross_profit), 0) as gross_profit
            ")
            ->get()
            ->keyBy('team_id');

        $adsByTeam = AdDailyMetric::withoutGlobalScopes()
            ->whereBetween('metric_date', [$startDate, $endDate])
            ->whereIn('team_id', $teamIds ?: [-1])
            ->groupBy('team_id')
            ->selectRaw('team_id, COALESCE(SUM(total_spend_with_tax), 0) as ad_spend_total, COALESCE(SUM(total_chats), 0) as total_chats')
            ->get()
            ->keyBy('team_id');

        $comparison = [];
        foreach ($teams as $team) {
            $ord = $ordersByTeam->get($team->id);
            $ad = $adsByTeam->get($team->id);

            $totalOrders = (int) ($ord?->total_orders ?? 0);
            $returnOrders = (int) ($ord?->return_orders ?? 0);
            $totalBox = round((float) ($ord?->total_box ?? 0), 2);
            $grossRevenue = round((float) ($ord?->gross_revenue ?? 0), 2);
            $grossProfit = round((float) ($ord?->gross_profit ?? 0), 2);
            $adSpendTotal = (float) ($ad?->ad_spend_total ?? 0);
            $totalChats = (int) ($ad?->total_chats ?? 0);

            $roas = $adSpendTotal > 0 ? round($grossRevenue / $adSpendTotal, 2) : 0.00;
            $cpl = $totalChats > 0 ? round($adSpendTotal / $totalChats, 2) : 0.00;
            $returnRate = $totalOrders > 0 ? round(($returnOrders / $totalOrders) * 100, 2) : 0.00;
            $netProfitAfterAds = round($grossProfit - $adSpendTotal, 2);

            $comparison[] = [
                'team_id' => $team->id,
                'team_code' => $team->code,
                'team_name' => $team->name,
                'leader_name' => $team->leader?->name ?? '-',
                'total_orders' => $totalOrders,
                'total_box' => $totalBox,
                'gross_revenue' => $grossRevenue,
                'ad_spend_total' => $adSpendTotal,
                'roas' => $roas,
                'cpl' => $cpl,
                'return_rate' => $returnRate,
                'gross_profit' => $grossProfit,
                'net_profit_after_ads' => $netProfitAfterAds,
                'is_profitable' => $netProfitAfterAds >= 0,
            ];
        }

        usort($comparison, fn ($a, $b) => $b['net_profit_after_ads'] <=> $a['net_profit_after_ads']);

        return $comparison;
    }

    /**
     * Scorecard per member (CS & Hybrid Advertiser-CS) in a team.
     */
    public function getMembersScorecard(?int $teamId, string $startDate, string $endDate): array
    {
        $query = Order::withoutGlobalScope(TeamScope::class)
            ->with([
                'cs:id,name,cs_code',
                'advertiser:id,name,cs_code',
                'checklist:id,order_id,fu_week_1_at,fu_week_2_at,fu_week_3_at,fu_week_4_at,crm_order_at,crm_repeat_at,crm_fu_at,crm_fu_db_at',
            ])
            ->whereBetween('order_date', [$startDate, $endDate]);

        if ($teamId) {
            $query->where('team_id', $teamId);
        }

        $orders = $query->get([
            'id', 'team_id', 'cs_user_id', 'advertiser_user_id', 'closing_type',
            'shipping_status', 'total_box', 'gross_revenue', 'gross_profit',
        ]);
        $groupedByCs = $orders->groupBy('cs_user_id');

        $reportsQuery = CsDailyReport::withoutGlobalScope(TeamScope::class)
            ->with('cs:id,name,cs_code')
            ->whereBetween('report_date', [$startDate, $endDate]);
        if ($teamId) {
            $reportsQuery->where('team_id', $teamId);
        }
        $reportsByCs = $reportsQuery->get(['id', 'team_id', 'cs_user_id', 'incoming_chats', 'followup_chats'])->groupBy('cs_user_id');

        $membersMetaQuery = TeamUser::where('is_active', true);
        if ($teamId) {
            $membersMetaQuery->where('team_id', $teamId);
        }
        $membersMeta = $membersMetaQuery->get()->keyBy('user_id');

        $allCsIds = $groupedByCs->keys()->merge($reportsByCs->keys())->unique()->values();
        $scorecard = [];

        foreach ($allCsIds as $csUserId) {
            $csOrders = $groupedByCs->get($csUserId, collect());
            $csReports = $reportsByCs->get($csUserId, collect());
            $csUser = $csOrders->first()?->cs ?? $csReports->first()?->cs;
            if (!$csUser) continue;

            $meta = $membersMeta->get($csUser->id);

            $totalCount = $csOrders->count();
            $returnCount = $csOrders->where('shipping_status', 'return')->count();
            $deliveredCount = $csOrders->where('shipping_status', 'terkirim')->count();
            $validOrders = $csOrders->where('shipping_status', '!=', 'return');

            $totalRevenue = round((float) $validOrders->sum('gross_revenue'), 2);
            $totalBox = round((float) $validOrders->sum('total_box'), 2);
            $grossProfit = round((float) $csOrders->sum('gross_profit'), 2);

            $incomingChats = (int) $csReports->sum('incoming_chats');
            $followupChats = (int) $csReports->sum('followup_chats');
            $csClosingRate = $incomingChats > 0 ? round(($totalCount / $incomingChats) * 100, 1) : 0.0;

            // Breakdown asal iklan advertiser yang di-closing oleh CS ini
            $byAdvertiser = $csOrders->groupBy(fn($o) => $o->advertiser?->name ?? 'Organik / Umum')
                ->map->count()
                ->toArray();

            $closingTypes = [
                'O' => $csOrders->where('closing_type', 'O')->count(),
                'F' => $csOrders->where('closing_type', 'F')->count(),
                'R' => $csOrders->where('closing_type', 'R')->count(),
                'F_DB' => $csOrders->where('closing_type', 'F_DB')->count(),
                'R_DB' => $csOrders->where('closing_type', 'R_DB')->count(),
            ];

            $fu1Count = $csOrders->filter(fn($o) => $o->checklist && $o->checklist->fu_week_1_at)->count();
            $fu2Count = $csOrders->filter(fn($o) => $o->checklist && $o->checklist->fu_week_2_at)->count();
            $fu3Count = $csOrders->filter(fn($o) => $o->checklist && $o->checklist->fu_week_3_at)->count();
            $fu4Count = $csOrders->filter(fn($o) => $o->checklist && $o->checklist->fu_week_4_at)->count();

            $crmOrderCount = $csOrders->filter(fn($o) => $o->checklist && $o->checklist->crm_order_at)->count();
            $crmRepeatCount = $csOrders->filter(fn($o) => $o->checklist && $o->checklist->crm_repeat_at)->count();
            $crmFuCount = $csOrders->filter(fn($o) => $o->checklist && $o->checklist->crm_fu_at)->count();
            $crmFuDbCount = $csOrders->filter(fn($o) => $o->checklist && $o->checklist->crm_fu_db_at)->count();

            $scorecard[] = [
                'user_id' => $csUser->id,
                'name' => $csUser->name,
                'cs_code' => $csUser->cs_code ?? $csUser->name,
                'team_role' => $meta?->team_role ?? 'cs',
                'is_advertiser' => (bool) ($meta?->is_advertiser ?? false),
                'is_cs' => (bool) ($meta?->is_cs ?? true),
                'handling_mode' => $meta?->handling_mode ?? 'shared_cs',
                'by_advertiser' => $byAdvertiser,
                'total_orders' => $totalCount,
                'delivered_orders' => $deliveredCount,
                'return_orders' => $returnCount,
                'return_rate' => $totalCount > 0 ? round(($returnCount / $totalCount) * 100, 2) : 0,
                'total_box' => $totalBox,
                'gross_revenue' => $totalRevenue,
                'gross_profit' => $grossProfit,
                'incoming_chats' => $incomingChats,
                'followup_chats' => $followupChats,
                'cs_closing_rate' => $csClosingRate,
                'closing_breakdown' => $closingTypes,
                'fu_compliance' => [
                    'fu_1' => $fu1Count,
                    'fu_2' => $fu2Count,
                    'fu_3' => $fu3Count,
                    'fu_4' => $fu4Count,
                    'crm_order' => $crmOrderCount,
                    'crm_repeat' => $crmRepeatCount,
                    'crm_fu' => $crmFuCount,
                    'crm_fu_db' => $crmFuDbCount,
                ],
            ];
        }

        usort($scorecard, fn($a, $b) => $b['gross_revenue'] <=> $a['gross_revenue']);

        return $scorecard;
    }

    /**
     * Scorecard per Advertiser (Aziz + 2-5 Advertiser lain dengan budget, spend, chat, CPL, omset, & ROAS masing-masing).
     */
    public function getAdvertisersScorecard(?int $teamId, string $startDate, string $endDate): array
    {
        $advQuery = TeamUser::with('user:id,name,cs_code')
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('is_advertiser', true)
                    ->orWhereIn('team_role', ['advertiser', 'leader']);
            });

        if ($teamId) {
            $advQuery->where('team_id', $teamId);
        }

        $teamAdvertisers = $advQuery->get([
            'id', 'team_id', 'user_id', 'team_role', 'is_advertiser',
            'is_junior_dealer', 'is_cs', 'handling_mode',
        ]);

        $metricsQuery = AdDailyMetric::withoutGlobalScopes()
            ->whereBetween('metric_date', [$startDate, $endDate]);
        if ($teamId) {
            $metricsQuery->where('team_id', $teamId);
        }
        $metrics = $metricsQuery->get([
            'id', 'team_id', 'advertiser_user_id', 'spend_before_tax', 'tax_amount', 'total_spend_with_tax', 'total_chats',
        ])->groupBy('advertiser_user_id');

        $ordersQuery = Order::withoutGlobalScope(TeamScope::class)
            ->with('cs:id,name,cs_code')
            ->whereBetween('order_date', [$startDate, $endDate]);
        if ($teamId) {
            $ordersQuery->where('team_id', $teamId);
        }
        $ordersByAdv = $ordersQuery->get([
            'id', 'team_id', 'advertiser_user_id', 'cs_user_id', 'shipping_status',
            'total_box', 'gross_revenue', 'cogs_total', 'gross_profit',
        ])->groupBy('advertiser_user_id');

        $result = [];

        foreach ($teamAdvertisers as $member) {
            $user = $member->user;
            if (!$user) continue;

            $advMetrics = $metrics->get($user->id, collect());
            $advOrders = $ordersByAdv->get($user->id, collect());

            $adSpendBeforeTax = (float) $advMetrics->sum('spend_before_tax');
            $adTaxAmount = (float) $advMetrics->sum('tax_amount');
            $adSpend = (float) $advMetrics->sum('total_spend_with_tax');
            $totalChats = (int) $advMetrics->sum('total_chats');
            $cpl = $totalChats > 0 ? round($adSpend / $totalChats, 2) : 0.00;

            $totalOrders = $advOrders->count();
            $returnOrders = $advOrders->where('shipping_status', 'return')->count();
            $validOrders = $advOrders->where('shipping_status', '!=', 'return');
            $totalBox = round((float) $validOrders->sum('total_box'), 2);
            $grossRevenue = round((float) $validOrders->sum('gross_revenue'), 2);
            $grossProfit = round((float) $advOrders->sum('gross_profit'), 2);
            $netProfit = round($grossProfit - $adSpend, 2);
            $roas = $adSpend > 0 ? round($grossRevenue / $adSpend, 2) : 0.00;
            $closingRate = $totalChats > 0 ? round(($totalOrders / $totalChats) * 100, 1) : 0.0;
            $returnRate = $totalOrders > 0 ? round(($returnOrders / $totalOrders) * 100, 2) : 0.0;

            $csBreakdown = $advOrders->groupBy(fn($o) => $o->cs?->name ?? 'Lainnya')
                ->map->count()
                ->toArray();

            $csDetails = $advOrders->groupBy('cs_user_id')->map(function ($csOrders) use ($user, $grossRevenue) {
                $csUser = $csOrders->first()?->cs;
                $validCsOrders = $csOrders->where('shipping_status', '!=', 'return');
                $csRev = (float) $validCsOrders->sum('gross_revenue');
                $csCogs = (float) $validCsOrders->sum('cogs_total');
                $csGp = (float) $csOrders->sum('gross_profit');
                $csMarginPct = $csRev > 0 ? round((($csRev - $csCogs) / $csRev) * 100, 1) : 0.0;
                $sharePct = $grossRevenue > 0 ? round(($csRev / $grossRevenue) * 100, 1) : 0.0;

                return [
                    'cs_user_id' => $csUser?->id,
                    'name' => $csUser?->name ?? 'Tanpa CS',
                    'cs_code' => $csUser?->cs_code ?? '-',
                    'is_self_cs' => $csUser && ((int) $user->id === (int) $csUser->id),
                    'total_orders' => $csOrders->count(),
                    'return_orders' => $csOrders->where('shipping_status', 'return')->count(),
                    'total_box' => round((float) $validCsOrders->sum('total_box'), 2),
                    'gross_revenue' => round($csRev, 2),
                    'gross_profit' => round($csGp, 2),
                    'product_margin_percent' => $csMarginPct,
                    'share_percent' => $sharePct,
                ];
            })->sortByDesc('gross_revenue')->values()->toArray();

            $isLeader = $member->team_role === 'leader';
            $isJd = !$isLeader && (bool) $member->is_junior_dealer;

            $result[] = [
                'user_id' => $user->id,
                'name' => $user->name,
                'cs_code' => $user->cs_code ?? $user->name,
                'team_role' => $member->team_role,
                'is_leader' => $isLeader,
                'is_junior_dealer' => $isJd,
                'is_cs' => (bool) $member->is_cs,
                'handling_mode' => $member->handling_mode ?? 'shared_cs',
                'cogs_tier' => $isJd ? 'junior_dealer' : 'entry_dealer',
                'ad_spend_before_tax' => $adSpendBeforeTax,
                'ad_tax_amount' => $adTaxAmount,
                'ad_spend' => $adSpend,
                'total_chats' => $totalChats,
                'cpl' => $cpl,
                'closing_rate' => $closingRate,
                'total_orders' => $totalOrders,
                'return_orders' => $returnOrders,
                'return_rate' => $returnRate,
                'total_box' => $totalBox,
                'gross_revenue' => $grossRevenue,
                'gross_profit' => $grossProfit,
                'net_profit' => $netProfit,
                'is_profitable' => $netProfit >= 0,
                'roas' => $roas,
                'cs_breakdown' => $csBreakdown,
                'cs_details' => $csDetails,
            ];
        }

        usort($result, fn($a, $b) => $b['net_profit'] <=> $a['net_profit']);

        return $result;
    }
}
