<?php

namespace App\Services;

use App\Models\AdDailyMetric;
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
     * Compare all teams ranking by Revenue, Box, Ad Spend, ROAS, Return Rate, and Net Profit.
     */
    public function getTeamsComparison(string $startDate, string $endDate): array
    {
        $teams = Team::where('is_active', true)->with('leader')->get();
        $comparison = [];

        foreach ($teams as $team) {
            $summary = $this->profitLossService->getSummary($team->id, $startDate, $endDate);
            $comparison[] = [
                'team_id' => $team->id,
                'team_code' => $team->code,
                'team_name' => $team->name,
                'leader_name' => $team->leader?->name ?? '-',
                'total_orders' => $summary['total_orders'],
                'total_box' => $summary['total_box'],
                'gross_revenue' => $summary['gross_revenue'],
                'ad_spend_total' => $summary['ad_spend_total'],
                'roas' => $summary['roas'],
                'cpl' => $summary['cpl'],
                'return_rate' => $summary['return_rate'],
                'gross_profit' => $summary['gross_profit'],
                'net_profit_after_ads' => $summary['net_profit_after_ads'],
                'is_profitable' => $summary['is_profitable_after_ads'],
            ];
        }

        usort($comparison, fn($a, $b) => $b['net_profit_after_ads'] <=> $a['net_profit_after_ads']);

        return $comparison;
    }

    /**
     * Scorecard per member (CS & Hybrid Advertiser-CS) in a team.
     */
    public function getMembersScorecard(?int $teamId, string $startDate, string $endDate): array
    {
        $query = Order::withoutGlobalScopes()
            ->with(['cs', 'advertiser', 'checklist'])
            ->whereBetween('order_date', [$startDate, $endDate]);

        if ($teamId) {
            $query->where('team_id', $teamId);
        }

        $orders = $query->get();
        $groupedByCs = $orders->groupBy('cs_user_id');

        $membersMetaQuery = TeamUser::where('is_active', true);
        if ($teamId) {
            $membersMetaQuery->where('team_id', $teamId);
        }
        $membersMeta = $membersMetaQuery->get()->keyBy('user_id');

        $scorecard = [];

        foreach ($groupedByCs as $csUserId => $csOrders) {
            $csUser = $csOrders->first()?->cs;
            if (!$csUser) continue;

            $meta = $membersMeta->get($csUser->id);

            $totalCount = $csOrders->count();
            $returnCount = $csOrders->where('shipping_status', 'return')->count();
            $deliveredCount = $csOrders->where('shipping_status', 'terkirim')->count();
            $validOrders = $csOrders->where('shipping_status', '!=', 'return');

            $totalRevenue = round((float) $validOrders->sum('gross_revenue'), 2);
            $totalBox = round((float) $validOrders->sum('total_box'), 2);
            $grossProfit = round((float) $csOrders->sum('gross_profit'), 2);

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
        $advQuery = TeamUser::with('user')
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('is_advertiser', true)
                    ->orWhereIn('team_role', ['advertiser', 'leader']);
            });

        if ($teamId) {
            $advQuery->where('team_id', $teamId);
        }

        $teamAdvertisers = $advQuery->get();

        $metricsQuery = AdDailyMetric::withoutGlobalScopes()
            ->whereBetween('metric_date', [$startDate, $endDate]);
        if ($teamId) {
            $metricsQuery->where('team_id', $teamId);
        }
        $metrics = $metricsQuery->get()->groupBy('advertiser_user_id');

        $ordersQuery = Order::withoutGlobalScopes()
            ->with('cs')
            ->whereBetween('order_date', [$startDate, $endDate]);
        if ($teamId) {
            $ordersQuery->where('team_id', $teamId);
        }
        $ordersByAdv = $ordersQuery->get()->groupBy('advertiser_user_id');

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
