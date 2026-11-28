<?php

namespace App\Http\Controllers;

use App\Concerns\TeamScope;
use App\Models\Order;
use App\Models\Team;
use App\Services\ProfitLossService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected ProfitLossService $profitLossService
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request);

        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());

        if ($teamId === -1) {
            $summary = $this->profitLossService->getSummary(-1, $startDate, $endDate);
            $dailyTrend = [];
        } else {
            $summary = $this->profitLossService->getSummary($teamId, $startDate, $endDate);
            $dailyTrend = $this->profitLossService->getDailyTrend($teamId, $startDate, $endDate);
        }

        $perPage = $this->resolvePerPage($request);
        $allowedSorts = ['order_date', 'gross_revenue', 'gross_profit', 'shipping_status'];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true)
            ? (string) $request->query('sort_by')
            : 'order_date';
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $recentOrdersQuery = Order::withoutGlobalScope(TeamScope::class)
            ->with(['customer', 'cs', 'courier', 'paymentMethod', 'team']);

        $recentOrdersQuery->orderBy($sortBy, $sortDir)->orderBy('id', 'desc');

        if ($teamId === -1) {
            $recentOrdersQuery->whereRaw('1 = 0');
        } elseif ($teamId !== null) {
            $recentOrdersQuery->where('team_id', $teamId);
        }

        $recentOrders = $recentOrdersQuery->paginate($perPage)->withQueryString();
        $recentOrders->getCollection()->transform(function ($o) {
            $o->setAttribute('tracking_url', $o->tracking_url);
            return $o;
        });

        $activeTeam = ($teamId !== null && $teamId > 0) ? Team::find($teamId) : null;

        return Inertia::render('Dashboard/Index', [
            'summary' => $summary,
            'dailyTrend' => $dailyTrend,
            'recentOrders' => $recentOrders,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'team_id' => $teamId === -1 ? 'none' : ($teamId ? (string) $teamId : 'all'),
                'per_page' => $perPage,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'activeTeam' => $activeTeam,
            'permissions' => $user->teamPermissionProfile($teamId),
        ]);
    }
}
