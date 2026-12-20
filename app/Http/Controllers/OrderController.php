<?php

namespace App\Http\Controllers;

use App\Actions\Orders\BatchCreateOrdersAction;
use App\Actions\Orders\CreateOrderAction;
use App\Actions\Orders\DeleteOrdersAction;
use App\Actions\Orders\MarkJdOrdersTransferredAction;
use App\Actions\Orders\OrderJdPayoutSyncAction;
use App\Actions\Orders\UpdateOrderAction;
use App\Actions\Orders\UpdateOrderChecklistAction;
use App\Actions\Orders\UpdateOrderPaymentMethodAction;
use App\Actions\Orders\UpdateOrderStatusAction;
use App\Actions\Teams\TeamFilterOptionsAction;
use App\Http\Requests\Orders\BatchStoreOrderRequest;
use App\Http\Requests\Orders\BulkOrderIdsRequest;
use App\Http\Requests\Orders\BulkUpdateOrderStatusRequest;
use App\Http\Requests\Orders\MarkJdOrdersTransferredRequest;
use App\Http\Requests\Orders\StoreOrderRequest;
use App\Http\Requests\Orders\UpdateOrderChecklistRequest;
use App\Http\Requests\Orders\UpdateOrderPaymentMethodRequest;
use App\Http\Requests\Orders\UpdateOrderRequest;
use App\Http\Requests\Orders\UpdateOrderStatusRequest;
use App\Models\Courier;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\ProductBundle;
use App\Services\OrdersIndexQueryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function __construct(
        protected OrdersIndexQueryService $indexQuery,
        protected TeamFilterOptionsAction $teamOptions,
        protected OrderJdPayoutSyncAction $jdPayoutSync
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request);
        $permissions = $user->teamPermissionProfile($teamId);

        $activeTab = in_array($request->query('tab'), ['daily', 'all'], true) ? (string) $request->query('tab') : 'all';
        $perPage = $this->resolvePerPage($request);
        $allowedSorts = ['order_date', 'customer_name', 'gross_revenue', 'gross_profit', 'shipping_status'];
        $sortBy = in_array($request->query('sort_by'), $allowedSorts, true) ? (string) $request->query('sort_by') : 'order_date';
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $queryCtx = $this->indexQuery->buildBaseQuery($request, $teamId, $permissions);
        $baseQuery = $queryCtx['baseQuery'];

        $jdPairSet = null;
        $resolveJdPairSet = function () use (&$jdPairSet, $teamId) {
            return $jdPairSet ??= $this->indexQuery->getJdPairSet($teamId);
        };

        $dailyRollup = null;
        $resolveDailyRollup = function () use (&$dailyRollup, $baseQuery) {
            return $dailyRollup ??= $this->indexQuery->getDailyRollupRows($baseQuery);
        };

        $dailyBundle = null;
        $resolveDailyBundle = function () use (&$dailyBundle, $baseQuery, $resolveDailyRollup, $request, $perPage, $resolveJdPairSet) {
            return $dailyBundle ??= $this->indexQuery->getDailyGroupsAndPagination(
                $baseQuery,
                $resolveDailyRollup(),
                $request,
                $perPage,
                $resolveJdPairSet()
            );
        };

        $dropdowns = null;
        $resolveDropdowns = function () use (&$dropdowns) {
            return $dropdowns ??= $this->indexQuery->getCatalogDropdowns();
        };

        return Inertia::render('Orders/Index', [
            'orders' => fn () => $this->indexQuery->getPaginatedOrders(
                $baseQuery,
                $request,
                $perPage,
                $sortBy,
                $sortDir,
                $resolveJdPairSet()
            ),
            'dailyGroups' => fn () => $resolveDailyBundle()['dailyGroups'],
            'daysPagination' => fn () => $resolveDailyBundle()['daysPagination'],
            'activeTab' => $activeTab,
            'stats' => fn () => $this->indexQuery->getStats($baseQuery),
            'chartData' => Inertia::defer(
                fn () => $this->indexQuery->getChartData($baseQuery, $resolveDailyRollup())
            ),
            'filters' => array_merge(
                $request->only(['tab', 'status', 'payout_status', 'cs_id', 'search', 'start_date', 'end_date']),
                [
                    'advertiser_id' => $queryCtx['advertiserFilter'],
                    'defaulted_to_self' => $queryCtx['defaultedToSelf'],
                    'per_page' => $perPage,
                    'sort_by' => $sortBy,
                    'sort_dir' => $sortDir,
                ]
            ),
            'csList' => fn () => $this->teamOptions->csUsersForTeam($teamId),
            'advertiserList' => fn () => $this->teamOptions->advertiserUsersForTeam($teamId),
            'couriers' => fn () => $resolveDropdowns()['couriers'],
            'paymentMethods' => fn () => $resolveDropdowns()['paymentMethods'],
            'bundles' => fn () => $resolveDropdowns()['bundles'],
            'permissions' => fn () => $permissions,
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $activeTeamId = $this->resolveScopedTeamId($request);

        return Inertia::render('Orders/Create', [
            'bundles' => ProductBundle::where('is_active', true)->with('bonusProduct:id,sku,name')->orderBy('id')->get(),
            'couriers' => Courier::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'paymentMethods' => PaymentMethod::all(['id', 'code', 'name', 'fee_percent', 'tax_on_fee_percent']),
            'teams' => $this->teamOptions->accessibleTeams($user, withActiveMembers: true),
            'activeTeamId' => $activeTeamId && $activeTeamId > 0 ? (string) $activeTeamId : '',
            'permissions' => $user->teamPermissionProfile($activeTeamId),
        ]);
    }

    public function store(StoreOrderRequest $request, CreateOrderAction $action): RedirectResponse
    {
        $order = $action->execute($request->validated(), $request->user(), $request);
        $message = "Order #{$order->order_number} berhasil disimpan.";

        if (app(\App\Services\MenuAccessService::class)->canAccessMenu($request->user(), 'orders_list')) {
            return redirect()->route('orders.index')->with('success', $message);
        }

        return back()->with('success', $message);
    }

    public function batchCreate(Request $request): Response
    {
        $user = $request->user();
        $activeTeamId = $this->resolveScopedTeamId($request);

        return Inertia::render('Orders/BatchCreate', [
            'bundles' => ProductBundle::where('is_active', true)->orderBy('id')->get(['id', 'code', 'name', 'selling_price', 'entry_dealer_cogs', 'junior_dealer_cogs', 'total_box', 'pv', 'default_promo_cost']),
            'couriers' => Courier::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'paymentMethods' => PaymentMethod::all(['id', 'code', 'name', 'fee_percent', 'tax_on_fee_percent']),
            'teams' => $this->teamOptions->accessibleTeams($user, withActiveMembers: true),
            'csUsers' => $this->teamOptions->csUsersForTeam($activeTeamId),
            'activeTeamId' => $activeTeamId && $activeTeamId > 0 ? (string) $activeTeamId : '',
            'permissions' => $user->teamPermissionProfile($activeTeamId),
        ]);
    }

    public function batchStore(BatchStoreOrderRequest $request, BatchCreateOrdersAction $action): RedirectResponse
    {
        $createdCount = $action->execute($request->validated('orders'), $request->user(), $request);
        $message = "{$createdCount} order baru berhasil disimpan secara batch.";

        if (app(\App\Services\MenuAccessService::class)->canAccessMenu($request->user(), 'orders_list')) {
            return redirect()->route('orders.index')->with('success', $message);
        }

        return back()->with('success', $message);
    }

    public function update(UpdateOrderRequest $request, Order $order, UpdateOrderAction $action): RedirectResponse
    {
        $validated = $request->validated();
        $action->execute($order, $validated, $request);

        return back()->with('success', "Order atas nama {$validated['customer_name']} berhasil diperbarui.");
    }

    public function show(Request $request, Order $order): Response
    {
        $user = $request->user();
        if (!$user->canAccessAllTeams() && !in_array((int) $order->team_id, $user->activeTeamIds(), true)) {
            abort(403, 'Anda tidak memiliki akses melihat detail order tim lain.');
        }

        $order->loadMissing([
            'customer',
            'cs:id,name,cs_code',
            'advertiser:id,name,cs_code',
            'courier:id,code,name,tracking_url_template',
            'paymentMethod:id,code,name',
            'team:id,code,name,leader_user_id',
            'checklist',
            'items.bundle:id,code,name',
            'items.product:id,sku,name',
            'jdTransferredBy:id,name',
            'jdPayoutRequest:id,request_code,status',
            'bonusShipments.product:id,sku,name',
        ]);

        $order->setAttribute('tracking_url', $order->tracking_url);
        $order->setAttribute('advertiser_is_jd', $this->jdPayoutSync->isMemberJuniorDealer($order->team, $order->advertiser_user_id ? (int) $order->advertiser_user_id : null));

        return Inertia::render('Orders/Show', [
            'order' => $order,
            'permissions' => $user->teamPermissionProfile((int) $order->team_id),
        ]);
    }

    public function destroy(Request $request, Order $order, DeleteOrdersAction $action): RedirectResponse
    {
        if (!$request->user()->canManageTeamData((int) $order->team_id)) {
            abort(403, 'Hanya Finance tim, Ketua Tim (Dealer), Akuntansi, atau Owner yang dapat menghapus order.');
        }

        $customerName = $action->executeSingle($order, $request);
        if ($customerName === null) {
            return back()->with('error', 'Order sudah dihapus sebelumnya.');
        }

        return back()->with('success', "Order atas nama {$customerName} berhasil dihapus.");
    }

    public function bulkDestroy(BulkOrderIdsRequest $request, DeleteOrdersAction $action): RedirectResponse
    {
        $deletedCount = $action->executeBulk($request->validated('order_ids'), $request->user(), $request);
        if ($deletedCount === 0) {
            return back()->with('error', 'Tidak ada order aktif yang dipilih.');
        }

        return back()->with('success', "{$deletedCount} order terpilih berhasil dihapus.");
    }

    public function updateStatus(UpdateOrderStatusRequest $request, Order $order, UpdateOrderStatusAction $action): RedirectResponse
    {
        $validated = $request->validated();
        $action->executeSingle($order, $validated['shipping_status'], $validated['shipping_notes'] ?? null, $request);

        return back()->with('success', 'Status pengiriman berhasil diperbarui.');
    }

    public function bulkUpdateStatus(BulkUpdateOrderStatusRequest $request, UpdateOrderStatusAction $action): RedirectResponse
    {
        $validated = $request->validated();
        $updatedCount = $action->executeBulk(
            $validated['order_ids'],
            $validated['shipping_status'],
            $validated['shipping_notes'] ?? null,
            $request->user(),
            $request
        );

        if ($updatedCount === 0) {
            return back()->with('error', 'Tidak ada order yang dipilih.');
        }

        return back()->with('success', "Status {$updatedCount} order berhasil diubah menjadi {$validated['shipping_status']}.");
    }

    public function markTransferred(MarkJdOrdersTransferredRequest $request, MarkJdOrdersTransferredAction $action): RedirectResponse
    {
        $validated = $request->validated();
        $transferredCount = $action->execute(
            $validated['order_ids'],
            $validated['transfer_reference'] ?? null,
            $validated['notes'] ?? null,
            $request->user(),
            $request
        );

        return back()->with('success', "{$transferredCount} order JD berhasil dicatat Sudah Dicairkan (TF).");
    }

    public function updatePaymentMethod(
        UpdateOrderPaymentMethodRequest $request,
        Order $order,
        UpdateOrderPaymentMethodAction $action
    ): RedirectResponse {
        $action->execute($order, (int) $request->validated('payment_method_id'), $request);

        return back()->with('success', 'Metode pembayaran & tagihan COD otomatis berhasil diperbarui.');
    }

    public function updateChecklist(
        UpdateOrderChecklistRequest $request,
        Order $order,
        UpdateOrderChecklistAction $action
    ): RedirectResponse {
        $validated = $request->validated();
        $action->execute($order, $validated['field'], (bool) $validated['value'], $request->user()?->id, $request);

        return back()->with('success', 'Checklist CRM diperbarui.');
    }
}
