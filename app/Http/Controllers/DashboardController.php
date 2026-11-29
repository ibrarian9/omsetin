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

        $startDate = (string) $request->query('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = (string) $request->query('end_date', Carbon::now()->endOfMonth()->toDateString());

        $perPage = $this->resolvePerPage($request);
        $allowedSorts = ['order_date', 'gross_revenue', 'gross_profit', 'shipping_status'];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true)
            ? (string) $request->query('sort_by')
            : 'order_date';
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $selectColumns = [
            'id',
            'team_id',
            'order_number',
            'order_date',
            'customer_id',
            'cs_user_id',
            'courier_id',
            'payment_method_id',
            'tracking_number',
            'gross_revenue',
            'gross_profit',
            'shipping_status',
        ];

        $recentOrders = Order::withoutGlobalScope(TeamScope::class)
            ->forScopedTeam($teamId)
            ->select($selectColumns)
            ->with([
                'customer:id,name,phone_normalized',
                'cs:id,name',
                'courier:id,code,tracking_url_template',
                'paymentMethod:id,code,name',
                'team:id,code,name',
                'items:id,order_id,item_label',
            ])
            ->orderBy($sortBy, $sortDir)
            ->orderBy('id', 'desc')
            ->paginate($perPage, $selectColumns)
            ->withQueryString();

        $recentOrders->getCollection()->transform(function (Order $o) {
            $o->setAttribute('tracking_url', $o->tracking_url);
            $o->setAttribute('item_label', $o->items->first()?->item_label);

            return $o;
        });

        return Inertia::render('Dashboard/Index', [
            'summary' => fn () => $this->profitLossService->getSummary($teamId === -1 ? -1 : $teamId, $startDate, $endDate),
            'dailyTrend' => Inertia::defer(
                fn () => $teamId === -1
                    ? []
                    : $this->profitLossService->getDailyTrend($teamId, $startDate, $endDate)
            ),
            'recentOrders' => $recentOrders,
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'team_id' => $teamId === -1 ? 'none' : ($teamId ? (string) $teamId : 'all'),
                'per_page' => $perPage,
                'sort_by' => $sortBy,
                'sort_dir' => $sortDir,
            ],
            'activeTeam' => fn () => ($teamId !== null && $teamId > 0)
                ? Team::find($teamId, ['id', 'code', 'name', 'monthly_revenue_target', 'monthly_box_target'])
                : null,
            'permissions' => fn () => $user->teamPermissionProfile($teamId),
        ]);
    }
}
