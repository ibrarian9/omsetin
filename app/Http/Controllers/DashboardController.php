<?php

namespace App\Http\Controllers;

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
        $activeTeamId = session('active_team_id');
        if (!$activeTeamId || $activeTeamId === 'all') {
            $azizTeam = Team::where('code', 'TIM-AZIZ')->first();
            $activeTeamId = $azizTeam ? (string)$azizTeam->id : null;
        }
        $teamId = ($activeTeamId === 'all' || !$activeTeamId) ? null : (int) $activeTeamId;

        // Date range filter: defaults to current month
        $startDate = $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());

        $summary = $this->profitLossService->getSummary($teamId, $startDate, $endDate);
        $dailyTrend = $this->profitLossService->getDailyTrend($teamId, $startDate, $endDate);

        // Recent orders (default 20, pilihan 20 / 50 / 100)
        $perPage = $this->resolvePerPage($request);
        $recentOrdersQuery = Order::withoutGlobalScopes()
            ->with(['customer', 'cs', 'courier', 'paymentMethod', 'team'])
            ->latest('order_date')
            ->latest('id');

        if ($teamId) {
            $recentOrdersQuery->where('team_id', $teamId);
        }

        $recentOrders = $recentOrdersQuery->paginate($perPage)->withQueryString();
        $recentOrders->getCollection()->transform(function ($o) {
            $o->setAttribute('tracking_url', $o->tracking_url);
            return $o;
        });

        $activeTeam = $teamId ? Team::find($teamId) : null;

        return Inertia::render('Dashboard/Index', [
            'summary' => $summary,
            'dailyTrend' => $dailyTrend,
            'recentOrders' => $recentOrders,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'team_id' => $activeTeamId,
                'per_page' => $perPage,
            ],
            'activeTeam' => $activeTeam,
        ]);
    }
}

