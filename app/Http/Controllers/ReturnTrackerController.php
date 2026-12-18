<?php

namespace App\Http\Controllers;

use App\Concerns\TeamScope;
use App\Models\AiSetting;
use App\Models\Order;
use App\Models\ReturnShipment;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\NineRouterOrderParserService;
use App\Services\NineRouterReturnParserService;
use App\Services\ReturnTrackerService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReturnTrackerController extends Controller
{
    public function __construct(
        protected ReturnTrackerService $trackerService,
        protected ActivityLogger $activityLogger,
        protected NineRouterReturnParserService $returnParser,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request);

        $availableYears = ReturnShipment::withoutGlobalScope(TeamScope::class)
            ->forScopedTeam($teamId)
            ->get(['return_reported_date'])
            ->map(fn (ReturnShipment $r) => (int) ($r->return_reported_date?->year ?? 0))
            ->filter(fn (int $y) => $y > 2000)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        $currentYear = (int) now()->year;
        if (! in_array($currentYear, $availableYears, true)) {
            array_unshift($availableYears, $currentYear);
            rsort($availableYears);
        }

        $selectedYear = $request->filled('year')
            ? (int) $request->query('year')
            : ($availableYears[0] ?? $currentYear);
        $selectedMonth = $request->filled('month') && $request->query('month') !== 'all'
            ? max(1, min(12, (int) $request->query('month')))
            : null;
        $statusFilter = trim((string) $request->query('status', ''));
        $divisionFilter = trim((string) $request->query('division', ''));
        $picFilter = trim((string) $request->query('pic', ''));
        $productFilter = trim((string) $request->query('product', ''));
        $reasonFilter = trim((string) $request->query('reason', ''));
        $search = trim((string) $request->query('search', ''));
        $perPage = $this->resolvePerPage($request);

        $yearBaseQuery = ReturnShipment::withoutGlobalScope(TeamScope::class)
            ->forScopedTeam($teamId)
            ->whereBetween('return_reported_date', ["{$selectedYear}-01-01", "{$selectedYear}-12-31"]);

        $yearRows = (clone $yearBaseQuery)
            ->orderByDesc('return_reported_date')
            ->orderByDesc('id')
            ->get();

        $filteredQuery = $this->applyFilters(clone $yearBaseQuery, [
            'month' => $selectedMonth,
            'year' => $selectedYear,
            'status' => $statusFilter,
            'division' => $divisionFilter,
            'pic' => $picFilter,
            'product' => $productFilter,
            'reason' => $reasonFilter,
            'search' => $search,
        ]);

        $filteredRows = (clone $filteredQuery)->get();
        $summary = $this->trackerService->buildSummary($filteredRows);
        $recap = $this->trackerService->buildMonthlyRecap($yearRows);

        $returns = (clone $filteredQuery)
            ->with([
                'team:id,code,name',
                'pic:id,name,cs_code',
                'order:id,order_number,tracking_number,shipping_status',
            ])
            ->orderByDesc('return_reported_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        // Count return orders in `orders` not yet tracked in `return_shipments`
        $unsyncedReturnOrdersCount = $this->buildUnsyncedOrdersQuery($teamId)->count();

        // Team members for PIC dropdown
        $teams = $user->canAccessAllTeams()
            ? Team::where('is_active', true)->with(['members' => fn ($q) => $q->orderBy('name')])->get(['id', 'code', 'name'])
            : Team::whereIn('id', $user->activeTeamIds())->where('is_active', true)->with(['members' => fn ($q) => $q->orderBy('name')])->get(['id', 'code', 'name']);

        $defaultTeamId = $teamId !== null && $teamId > 0
            ? $teamId
            : ($teams->first()?->id ?? null);

        $picOptions = $yearRows->pluck('pic_name')
            ->merge($teams->flatMap(fn (Team $t) => $t->members->pluck('name')))
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $teamMembers = $teams->flatMap(function (Team $t) {
            return $t->members->map(function (User $m) use ($t) {
                $division = 'Customer Service';
                if ($m->pivot?->is_junior_dealer) {
                    $division = 'Junior Dealer';
                } elseif ($m->pivot?->is_advertiser || in_array($m->pivot?->team_role, ['advertiser', 'leader'], true)) {
                    $division = 'Advertiser';
                }

                return [
                    'id' => $m->id,
                    'team_id' => $t->id,
                    'name' => $m->name,
                    'division' => $division,
                ];
            });
        })->unique(fn ($m) => $m['team_id'] . ':' . $m['id'])->values()->all();

        $canManage = $user->canAccessAllTeams()
            || ($defaultTeamId !== null && $user->canManageTeamData((int) $defaultTeamId));

        $aiResolved = AiSetting::resolvedConfig();

        return Inertia::render('Returns/Index', [
            'returns' => $returns,
            'summary' => $summary,
            'recap' => $recap,
            'unsyncedReturnOrdersCount' => $unsyncedReturnOrdersCount,
            'availableYears' => $availableYears,
            'teams' => $teams->map(fn (Team $t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name])->values(),
            'defaultTeamId' => $defaultTeamId,
            'teamMembers' => $teamMembers,
            'aiConfig' => [
                'default_model' => $aiResolved['default_model'],
                'curated_models' => NineRouterOrderParserService::CURATED_ANTIGRAVITY_MODELS,
            ],
            'options' => [
                'statuses' => collect(ReturnShipment::STATUS_LABELS)->map(fn ($label, $key) => [
                    'key' => $key,
                    'label' => $label,
                ])->values(),
                'reasons' => ReturnShipment::REASONS,
                'divisions' => ReturnShipment::DIVISIONS,
                'products' => ReturnShipment::PRODUCT_OPTIONS,
                'pics' => $picOptions,
            ],
            'filters' => [
                'year' => $selectedYear,
                'month' => $selectedMonth ? (string) $selectedMonth : 'all',
                'status' => $statusFilter,
                'division' => $divisionFilter,
                'pic' => $picFilter,
                'product' => $productFilter,
                'reason' => $reasonFilter,
                'search' => $search,
                'per_page' => $perPage,
            ],
            'permissions' => [
                'can_create' => $user->canAccessAllTeams() || ! empty($user->activeTeamIds()),
                'can_manage' => $canManage,
                'can_delete' => $canManage,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $this->validateReturnPayload($request);

        $teamId = $this->resolveAuthorizedTeamIdForWrite($request, isset($validated['team_id']) ? (int) $validated['team_id'] : null);
        $derived = ReturnShipment::calculateDerivedMetrics(
            (float) $validated['whole_boxes'],
            (int) $validated['sachets'],
            (float) $validated['shipping_cost'],
            (float) $validated['return_shipping_cost'],
            $validated['order_date'] ?? null,
            (string) $validated['return_reported_date']
        );

        $orderId = $this->resolveLinkedOrderId($teamId, $validated['order_id'] ?? null, $validated['tracking_number'] ?? null);

        $record = ReturnShipment::withoutGlobalScopes()->create([
            'team_id' => $teamId,
            'order_id' => $orderId,
            'order_ref' => $validated['order_ref'] ?? null,
            'tracking_number' => $validated['tracking_number'] ?? null,
            'order_date' => $validated['order_date'] ?? null,
            'return_reported_date' => $validated['return_reported_date'],
            'days_to_return' => $derived['days_to_return'],
            'customer_name' => $validated['customer_name'],
            'product_label' => $validated['product_label'],
            'whole_boxes' => round((float) $validated['whole_boxes'], 2),
            'sachets' => (int) $validated['sachets'],
            'total_box' => $derived['total_box'],
            'pic_user_id' => $validated['pic_user_id'] ?? null,
            'pic_name' => $validated['pic_name'],
            'division' => $validated['division'],
            'closing_type' => $validated['closing_type'],
            'shipping_cost' => round((float) $validated['shipping_cost'], 2),
            'return_shipping_cost' => round((float) $validated['return_shipping_cost'], 2),
            'profit_loss' => $derived['profit_loss'],
            'return_reason' => $validated['return_reason'],
            'return_status' => ReturnShipment::normalizeStatusKey($validated['return_status']),
            'notes' => $validated['notes'] ?? null,
            'created_by_user_id' => $user->id,
            'updated_by_user_id' => $user->id,
        ]);

        $this->activityLogger->log(
            'return_tracker',
            'return_created',
            "Mencatat paket return {$record->customer_name} ({$record->product_label}, {$record->total_box} box)",
            [
                'team_id' => $teamId,
                'subject' => $record,
                'subject_label' => "{$record->customer_name} • " . ($record->tracking_number ?: 'Tanpa Resi'),
                'after' => [
                    'customer_name' => $record->customer_name,
                    'product_label' => $record->product_label,
                    'total_box' => (float) $record->total_box,
                    'profit_loss' => (float) $record->profit_loss,
                    'return_status' => $record->return_status,
                ],
                'request' => $request,
            ]
        );

        return back()->with('success', "Data return {$record->customer_name} berhasil dicatat.");
    }

    public function aiParse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'raw_text' => ['nullable', 'string', 'max:250000'],
            'file' => ['nullable', 'file', 'mimes:xlsx,csv,txt,tsv', 'max:10240'],
            'mode' => ['nullable', 'in:ai,local'],
            'model' => ['nullable', 'string', 'max:150'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
        ]);

        if (trim((string) ($validated['raw_text'] ?? '')) === '' && ! $request->hasFile('file')) {
            throw ValidationException::withMessages([
                'raw_text' => 'Harap tempel teks laporan return atau unggah file Excel/CSV/TXT.',
            ]);
        }

        $teamId = $this->resolveAuthorizedTeamIdForWrite(
            $request,
            isset($validated['team_id']) ? (int) $validated['team_id'] : null
        );

        $result = $this->returnParser->parseReturnsInput(
            $validated['raw_text'] ?? null,
            $request->file('file'),
            [
                'mode' => $validated['mode'] ?? 'ai',
                'model' => $validated['model'] ?? null,
                'team_id' => $teamId,
            ]
        );

        return response()->json($result);
    }

    public function batchStore(Request $request): RedirectResponse
    {
        $user = $request->user();
        $allowedStatuses = array_keys(ReturnShipment::STATUS_LABELS);

        $validated = $request->validate([
            'skip_existing' => ['nullable', 'boolean'],
            'entries' => ['required', 'array', 'min:1', 'max:500'],
            'entries.*.team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'entries.*.order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'entries.*.order_ref' => ['nullable', 'string', 'max:64'],
            'entries.*.tracking_number' => ['nullable', 'string', 'max:100'],
            'entries.*.order_date' => ['nullable', 'date'],
            'entries.*.return_reported_date' => ['required', 'date'],
            'entries.*.customer_name' => ['required', 'string', 'max:150'],
            'entries.*.product_label' => ['required', 'string', 'max:191'],
            'entries.*.whole_boxes' => ['required', 'numeric', 'min:0', 'max:9999'],
            'entries.*.sachets' => ['required', 'integer', 'min:0', 'max:999'],
            'entries.*.pic_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'entries.*.pic_name' => ['required', 'string', 'max:120'],
            'entries.*.division' => ['required', 'string', 'max:60'],
            'entries.*.closing_type' => ['required', 'string', 'in:O,F,R,F_DB,R_DB'],
            'entries.*.shipping_cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'entries.*.return_shipping_cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'entries.*.return_reason' => ['required', 'string', 'max:100'],
            'entries.*.return_status' => ['required', 'string', 'in:' . implode(',', $allowedStatuses)],
            'entries.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $skipExisting = (bool) ($validated['skip_existing'] ?? true);

        // Enforce team authorization upfront across all submitted rows before writing
        $preparedRows = [];
        foreach ($validated['entries'] as $row) {
            $teamId = $this->resolveAuthorizedTeamIdForWrite(
                $request,
                isset($row['team_id']) ? (int) $row['team_id'] : null
            );
            $row['resolved_team_id'] = $teamId;
            $preparedRows[] = $row;
        }

        $createdCount = 0;
        $skippedCount = 0;
        $affectedTeams = [];

        DB::transaction(function () use ($preparedRows, $skipExisting, $user, &$createdCount, &$skippedCount, &$affectedTeams) {
            $teamIds = collect($preparedRows)->pluck('resolved_team_id')->unique()->values()->all();

            $existingResis = ReturnShipment::withoutGlobalScope(TeamScope::class)
                ->whereIn('team_id', $teamIds)
                ->whereNotNull('tracking_number')
                ->where('tracking_number', '!=', '')
                ->get(['team_id', 'tracking_number'])
                ->mapWithKeys(fn (ReturnShipment $r) => [
                    $r->team_id . '|' . strtoupper(trim((string) $r->tracking_number)) => true,
                ])
                ->all();

            $existingOrders = ReturnShipment::withoutGlobalScope(TeamScope::class)
                ->whereIn('team_id', $teamIds)
                ->whereNotNull('order_id')
                ->get(['team_id', 'order_id'])
                ->mapWithKeys(fn (ReturnShipment $r) => [$r->team_id . '|' . $r->order_id => true])
                ->all();

            $existingComposites = ReturnShipment::withoutGlobalScope(TeamScope::class)
                ->whereIn('team_id', $teamIds)
                ->get(['team_id', 'customer_name', 'return_reported_date', 'order_ref'])
                ->mapWithKeys(fn (ReturnShipment $r) => [
                    $r->team_id . '|' . mb_strtolower(trim($r->customer_name)) . '|' . ($r->return_reported_date?->toDateString() ?? '') . '|' . strtoupper(trim((string) ($r->order_ref ?? ''))) => true,
                ])
                ->all();

            foreach ($preparedRows as $row) {
                $teamId = (int) $row['resolved_team_id'];
                $tracking = trim((string) ($row['tracking_number'] ?? '')) ?: null;
                $orderRef = trim((string) ($row['order_ref'] ?? '')) ?: null;
                $orderId = $this->resolveLinkedOrderId($teamId, $row['order_id'] ?? null, $tracking);

                $resiKey = $tracking ? ($teamId . '|' . strtoupper($tracking)) : null;
                $orderKey = $orderId ? ($teamId . '|' . $orderId) : null;
                $compositeKey = $teamId . '|' . mb_strtolower(trim((string) $row['customer_name'])) . '|' . $row['return_reported_date'] . '|' . strtoupper((string) ($orderRef ?? ''));

                if ($skipExisting && (
                    ($resiKey !== null && isset($existingResis[$resiKey]))
                    || ($orderKey !== null && isset($existingOrders[$orderKey]))
                    || isset($existingComposites[$compositeKey])
                )) {
                    $skippedCount++;
                    continue;
                }

                $derived = ReturnShipment::calculateDerivedMetrics(
                    (float) $row['whole_boxes'],
                    (int) $row['sachets'],
                    (float) $row['shipping_cost'],
                    (float) $row['return_shipping_cost'],
                    $row['order_date'] ?? null,
                    (string) $row['return_reported_date']
                );

                ReturnShipment::withoutGlobalScopes()->create([
                    'team_id' => $teamId,
                    'order_id' => $orderId,
                    'order_ref' => $orderRef,
                    'tracking_number' => $tracking,
                    'order_date' => $row['order_date'] ?? null,
                    'return_reported_date' => $row['return_reported_date'],
                    'days_to_return' => $derived['days_to_return'],
                    'customer_name' => trim((string) $row['customer_name']),
                    'product_label' => trim((string) $row['product_label']),
                    'whole_boxes' => round((float) $row['whole_boxes'], 2),
                    'sachets' => (int) $row['sachets'],
                    'total_box' => $derived['total_box'],
                    'pic_user_id' => $row['pic_user_id'] ?? null,
                    'pic_name' => trim((string) $row['pic_name']),
                    'division' => trim((string) $row['division']),
                    'closing_type' => $row['closing_type'],
                    'shipping_cost' => round((float) $row['shipping_cost'], 2),
                    'return_shipping_cost' => round((float) $row['return_shipping_cost'], 2),
                    'profit_loss' => $derived['profit_loss'],
                    'return_reason' => trim((string) $row['return_reason']),
                    'return_status' => ReturnShipment::normalizeStatusKey((string) $row['return_status']),
                    'notes' => $row['notes'] ?? null,
                    'created_by_user_id' => $user->id,
                    'updated_by_user_id' => $user->id,
                ]);

                if ($resiKey !== null) {
                    $existingResis[$resiKey] = true;
                }
                if ($orderKey !== null) {
                    $existingOrders[$orderKey] = true;
                }
                $existingComposites[$compositeKey] = true;

                $createdCount++;
                $affectedTeams[$teamId] = true;
            }
        });

        if ($createdCount > 0) {
            $primaryTeamId = (int) (array_key_first($affectedTeams) ?? 0);
            $this->activityLogger->log(
                'return_tracker',
                'return_batch_imported',
                "Mengimpor {$createdCount} paket return via AI/Upload" . ($skippedCount > 0 ? " ({$skippedCount} duplikat dilewati)" : ''),
                [
                    'team_id' => $primaryTeamId ?: null,
                    'after' => [
                        'created_count' => $createdCount,
                        'skipped_count' => $skippedCount,
                    ],
                    'request' => $request,
                ]
            );
        }

        if ($createdCount === 0 && $skippedCount > 0) {
            return back()->with('warning', "Semua {$skippedCount} baris return dilewati karena sudah tercatat di sistem.");
        }

        return back()->with(
            'success',
            "Berhasil mengimpor {$createdCount} paket return." . ($skippedCount > 0 ? " ({$skippedCount} duplikat dilewati)." : '')
        );
    }

    public function update(Request $request, ReturnShipment $returnShipment): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeRecordAccess($user, $returnShipment);

        $validated = $this->validateReturnPayload($request);
        $derived = ReturnShipment::calculateDerivedMetrics(
            (float) $validated['whole_boxes'],
            (int) $validated['sachets'],
            (float) $validated['shipping_cost'],
            (float) $validated['return_shipping_cost'],
            $validated['order_date'] ?? null,
            (string) $validated['return_reported_date']
        );

        $before = [
            'return_status' => $returnShipment->return_status,
            'total_box' => (float) $returnShipment->total_box,
            'profit_loss' => (float) $returnShipment->profit_loss,
            'return_reason' => $returnShipment->return_reason,
        ];

        $orderId = $this->resolveLinkedOrderId(
            (int) $returnShipment->team_id,
            $validated['order_id'] ?? $returnShipment->order_id,
            $validated['tracking_number'] ?? null
        );

        $returnShipment->update([
            'order_id' => $orderId,
            'order_ref' => $validated['order_ref'] ?? null,
            'tracking_number' => $validated['tracking_number'] ?? null,
            'order_date' => $validated['order_date'] ?? null,
            'return_reported_date' => $validated['return_reported_date'],
            'days_to_return' => $derived['days_to_return'],
            'customer_name' => $validated['customer_name'],
            'product_label' => $validated['product_label'],
            'whole_boxes' => round((float) $validated['whole_boxes'], 2),
            'sachets' => (int) $validated['sachets'],
            'total_box' => $derived['total_box'],
            'pic_user_id' => $validated['pic_user_id'] ?? null,
            'pic_name' => $validated['pic_name'],
            'division' => $validated['division'],
            'closing_type' => $validated['closing_type'],
            'shipping_cost' => round((float) $validated['shipping_cost'], 2),
            'return_shipping_cost' => round((float) $validated['return_shipping_cost'], 2),
            'profit_loss' => $derived['profit_loss'],
            'return_reason' => $validated['return_reason'],
            'return_status' => ReturnShipment::normalizeStatusKey($validated['return_status']),
            'notes' => $validated['notes'] ?? null,
            'updated_by_user_id' => $user->id,
        ]);

        $this->activityLogger->log(
            'return_tracker',
            'return_updated',
            "Memperbarui data return {$returnShipment->customer_name}",
            [
                'team_id' => (int) $returnShipment->team_id,
                'subject' => $returnShipment,
                'subject_label' => "{$returnShipment->customer_name} • " . ($returnShipment->tracking_number ?: 'Tanpa Resi'),
                'before' => $before,
                'after' => [
                    'return_status' => $returnShipment->return_status,
                    'total_box' => (float) $returnShipment->total_box,
                    'profit_loss' => (float) $returnShipment->profit_loss,
                    'return_reason' => $returnShipment->return_reason,
                ],
                'request' => $request,
            ]
        );

        return back()->with('success', "Data return {$returnShipment->customer_name} berhasil diperbarui.");
    }

    public function updateStatus(Request $request, ReturnShipment $returnShipment): RedirectResponse
    {
        $user = $request->user();
        $this->authorizeRecordAccess($user, $returnShipment);

        $allowedKeys = array_keys(ReturnShipment::STATUS_LABELS);
        $validated = $request->validate([
            'return_status' => ['required', 'string', 'in:' . implode(',', $allowedKeys)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $oldStatus = $returnShipment->return_status;
        $returnShipment->update([
            'return_status' => $validated['return_status'],
            'notes' => array_key_exists('notes', $validated) && $validated['notes'] !== null
                ? $validated['notes']
                : $returnShipment->notes,
            'updated_by_user_id' => $user->id,
        ]);

        $newLabel = ReturnShipment::STATUS_LABELS[$validated['return_status']] ?? $validated['return_status'];

        $this->activityLogger->log(
            'return_tracker',
            'return_status_updated',
            "Mengubah posisi paket return {$returnShipment->customer_name}: {$oldStatus} -> {$validated['return_status']}",
            [
                'team_id' => (int) $returnShipment->team_id,
                'subject' => $returnShipment,
                'subject_label' => "{$returnShipment->customer_name} -> {$newLabel}",
                'before' => ['return_status' => $oldStatus],
                'after' => ['return_status' => $validated['return_status']],
                'request' => $request,
            ]
        );

        return back()->with('success', "Status paket return {$returnShipment->customer_name} diperbarui ke {$newLabel}.");
    }

    public function destroy(Request $request, ReturnShipment $returnShipment): RedirectResponse
    {
        $user = $request->user();
        if (! $user->canAccessAllTeams() && ! $user->canManageTeamData((int) $returnShipment->team_id)) {
            abort(403, 'Hanya Owner, Akuntansi, Ketua Tim, atau Finance yang dapat menghapus catatan return.');
        }

        $label = "{$returnShipment->customer_name} • " . ($returnShipment->tracking_number ?: 'Tanpa Resi');
        $teamId = (int) $returnShipment->team_id;
        $returnShipment->delete();

        $this->activityLogger->log(
            'return_tracker',
            'return_deleted',
            "Menghapus catatan tracker return {$label}",
            [
                'team_id' => $teamId,
                'subject_type' => ReturnShipment::class,
                'subject_label' => $label,
                'request' => $request,
            ]
        );

        return back()->with('success', 'Catatan return berhasil dihapus.');
    }

    /**
     * Pull all orders with shipping_status = 'return' in scoped team that are not yet tracked in return_shipments.
     */
    public function syncFromOrders(Request $request): RedirectResponse
    {
        $user = $request->user();
        $teamId = $this->resolveScopedTeamId($request);
        if ($teamId === -1) {
            abort(403, 'Akun Anda belum terhubung ke tim aktif.');
        }

        $unsyncedOrders = $this->buildUnsyncedOrdersQuery($teamId)
            ->with([
                'customer:id,name',
                'cs:id,name',
                'advertiser:id,name',
                'team.members',
                'items:id,order_id,item_label,box_qty',
            ])
            ->get();

        if ($unsyncedOrders->isEmpty()) {
            return back()->with('status', 'Seluruh order berstatus Return sudah tercatat di Tracker Return.');
        }

        $createdCount = 0;

        DB::transaction(function () use ($unsyncedOrders, $user, &$createdCount) {
            foreach ($unsyncedOrders as $order) {
                $totalBoxVal = round((float) $order->total_box, 2);
                $wholeBoxes = floor($totalBoxVal);
                $sachets = (int) round(($totalBoxVal - $wholeBoxes) * 10);

                $picUser = $order->cs ?? $order->advertiser;
                $picName = $picUser?->name ?? 'Lainnya';
                $division = 'Customer Service';

                if ($picUser && $order->team) {
                    $member = $order->team->members->firstWhere('id', $picUser->id);
                    if ($member?->pivot?->is_junior_dealer) {
                        $division = 'Junior Dealer';
                    } elseif ($member?->pivot?->is_advertiser && ! $member?->pivot?->is_cs) {
                        $division = 'Advertiser';
                    } elseif ($member?->pivot?->is_advertiser && $member?->pivot?->is_cs) {
                        $division = 'Advertiser';
                    }
                }

                $shippingCost = round((float) $order->shipping_cost, 2);
                $returnReportedDate = $order->updated_at?->toDateString() ?? now()->toDateString();
                $orderDateStr = $order->order_date?->toDateString();

                $derived = ReturnShipment::calculateDerivedMetrics(
                    $wholeBoxes,
                    $sachets,
                    $shippingCost,
                    $shippingCost,
                    $orderDateStr,
                    $returnReportedDate
                );

                $productLabel = trim((string) ($order->items->first()?->item_label ?? 'Lainnya'));

                ReturnShipment::withoutGlobalScopes()->create([
                    'team_id' => $order->team_id,
                    'order_id' => $order->id,
                    'order_ref' => $order->order_number,
                    'tracking_number' => $order->tracking_number,
                    'order_date' => $orderDateStr,
                    'return_reported_date' => $returnReportedDate,
                    'days_to_return' => $derived['days_to_return'],
                    'customer_name' => $order->customer?->name ?? 'Customer',
                    'product_label' => $productLabel,
                    'whole_boxes' => $wholeBoxes,
                    'sachets' => $sachets,
                    'total_box' => $derived['total_box'],
                    'pic_user_id' => $picUser?->id,
                    'pic_name' => $picName,
                    'division' => $division,
                    'closing_type' => $order->closing_type ?: 'O',
                    'shipping_cost' => $shippingCost,
                    'return_shipping_cost' => $shippingCost,
                    'profit_loss' => $derived['profit_loss'],
                    'return_reason' => 'Lainnya',
                    'return_status' => 'proses_dikembalikan',
                    'notes' => $order->shipping_notes,
                    'created_by_user_id' => $user->id,
                    'updated_by_user_id' => $user->id,
                ]);

                $createdCount++;
            }
        });

        $this->activityLogger->log(
            'return_tracker',
            'return_synced_from_orders',
            "Menarik otomatis {$createdCount} order berstatus Return ke Tracker Return",
            [
                'team_id' => $teamId && $teamId > 0 ? $teamId : null,
                'after' => ['synced_count' => $createdCount],
                'request' => $request,
            ]
        );

        return back()->with('success', "Berhasil menarik {$createdCount} order Return ke Tracker Return.");
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $teamId = $this->resolveScopedTeamId($request);
        $selectedYear = $request->filled('year') ? (int) $request->query('year') : (int) now()->year;
        $selectedMonth = $request->filled('month') && $request->query('month') !== 'all'
            ? max(1, min(12, (int) $request->query('month')))
            : null;

        $query = ReturnShipment::withoutGlobalScope(TeamScope::class)
            ->forScopedTeam($teamId)
            ->whereBetween('return_reported_date', ["{$selectedYear}-01-01", "{$selectedYear}-12-31"]);

        $query = $this->applyFilters($query, [
            'month' => $selectedMonth,
            'year' => $selectedYear,
            'status' => trim((string) $request->query('status', '')),
            'division' => trim((string) $request->query('division', '')),
            'pic' => trim((string) $request->query('pic', '')),
            'product' => trim((string) $request->query('product', '')),
            'reason' => trim((string) $request->query('reason', '')),
            'search' => trim((string) $request->query('search', '')),
        ]);

        $rows = $query->orderByDesc('return_reported_date')->orderByDesc('id')->get();
        $filename = "tracker-return-{$selectedYear}" . ($selectedMonth ? '-' . str_pad((string) $selectedMonth, 2, '0', STR_PAD_LEFT) : '') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'No', 'Order ID', 'Nomor Resi', 'Tgl Order', 'Tgl Return', 'Selisih Hari',
                'Nama Customer', 'Produk', 'Box Utuh', 'Sachet', 'Jml Box',
                'PIC', 'Divisi', 'Tipe', 'Ongkos Kirim', 'Ongkos Balik', 'Kerugian Profit',
                'Alasan Return', 'Status Return', 'Catatan',
            ]);

            foreach ($rows as $idx => $row) {
                fputcsv($out, [
                    $idx + 1,
                    $this->safeCsvCell($row->order_ref),
                    $this->safeCsvCell($row->tracking_number),
                    $row->order_date?->toDateString() ?? '',
                    $row->return_reported_date?->toDateString() ?? '',
                    $row->days_to_return ?? '',
                    $this->safeCsvCell($row->customer_name),
                    $this->safeCsvCell($row->product_label),
                    (float) $row->whole_boxes,
                    (int) $row->sachets,
                    (float) $row->total_box,
                    $this->safeCsvCell($row->pic_name),
                    $this->safeCsvCell($row->division),
                    $this->safeCsvCell($row->closing_type),
                    (float) $row->shipping_cost,
                    (float) $row->return_shipping_cost,
                    (float) $row->profit_loss,
                    $this->safeCsvCell($row->return_reason),
                    ReturnShipment::STATUS_LABELS[$row->return_status] ?? $row->return_status,
                    $this->safeCsvCell($row->notes),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param Builder<ReturnShipment> $query
     * @param array<string, mixed> $filters
     * @return Builder<ReturnShipment>
     */
    protected function applyFilters(Builder $query, array $filters): Builder
    {
        if (! empty($filters['month']) && ! empty($filters['year'])) {
            $m = str_pad((string) $filters['month'], 2, '0', STR_PAD_LEFT);
            $start = "{$filters['year']}-{$m}-01";
            $end = date('Y-m-t', strtotime($start));
            $query->whereBetween('return_reported_date', [$start, $end]);
        }

        if (! empty($filters['status'])) {
            $query->where('return_status', $filters['status']);
        }

        if (! empty($filters['division'])) {
            $query->where('division', $filters['division']);
        }

        if (! empty($filters['pic'])) {
            $query->where('pic_name', $filters['pic']);
        }

        if (! empty($filters['product'])) {
            $prod = $filters['product'];
            $query->where('product_label', 'like', "%{$prod}%");
        }

        if (! empty($filters['reason'])) {
            $query->where('return_reason', $filters['reason']);
        }

        if (! empty($filters['search'])) {
            $term = $filters['search'];
            $query->where(function (Builder $q) use ($term) {
                $q->where('customer_name', 'like', "%{$term}%")
                    ->orWhere('tracking_number', 'like', "%{$term}%")
                    ->orWhere('order_ref', 'like', "%{$term}%")
                    ->orWhere('pic_name', 'like', "%{$term}%")
                    ->orWhere('product_label', 'like', "%{$term}%");
            });
        }

        return $query;
    }

    /**
     * @return Builder<Order>
     */
    protected function buildUnsyncedOrdersQuery(?int $teamId): Builder
    {
        return Order::withoutGlobalScope(TeamScope::class)
            ->forScopedTeam($teamId)
            ->where('shipping_status', 'return')
            ->whereDoesntHave('returnShipment', fn (Builder $rq) => $rq->withoutGlobalScope(TeamScope::class))
            ->where(function (Builder $q) {
                $q->whereNull('tracking_number')
                    ->orWhere('tracking_number', '')
                    ->orWhereNotIn('tracking_number', function ($sub) {
                        $sub->select('tracking_number')
                            ->from('return_shipments')
                            ->whereNotNull('tracking_number')
                            ->whereColumn('return_shipments.team_id', 'orders.team_id');
                    });
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateReturnPayload(Request $request): array
    {
        $allowedStatuses = array_keys(ReturnShipment::STATUS_LABELS);

        return $request->validate([
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'order_ref' => ['nullable', 'string', 'max:64'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'order_date' => ['nullable', 'date'],
            'return_reported_date' => ['required', 'date'],
            'customer_name' => ['required', 'string', 'max:150'],
            'product_label' => ['required', 'string', 'max:191'],
            'whole_boxes' => ['required', 'numeric', 'min:0', 'max:9999'],
            'sachets' => ['required', 'integer', 'min:0', 'max:999'],
            'pic_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'pic_name' => ['required', 'string', 'max:120'],
            'division' => ['required', 'string', 'max:60'],
            'closing_type' => ['required', 'string', 'in:O,F,R,F_DB,R_DB'],
            'shipping_cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'return_shipping_cost' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'return_reason' => ['required', 'string', 'max:100'],
            'return_status' => ['required', 'string', 'in:' . implode(',', $allowedStatuses)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    protected function resolveAuthorizedTeamIdForWrite(Request $request, ?int $requestedTeamId): int
    {
        $user = $request->user();
        $scopedTeamId = $this->resolveScopedTeamId($request, $requestedTeamId);

        if ($scopedTeamId !== null && $scopedTeamId > 0) {
            return $scopedTeamId;
        }

        if ($user->canAccessAllTeams()) {
            $fallback = Team::where('is_active', true)->value('id');
            if ($fallback) {
                return (int) $fallback;
            }
        }

        $activeIds = $user->activeTeamIds();
        if (! empty($activeIds)) {
            return (int) $activeIds[0];
        }

        abort(403, 'Akun Anda belum terhubung ke tim aktif.');
    }

    protected function authorizeRecordAccess(User $user, ReturnShipment $record): void
    {
        if ($user->canAccessAllTeams()) {
            return;
        }

        if (! in_array((int) $record->team_id, $user->activeTeamIds(), true)) {
            abort(403, 'Anda tidak memiliki izin mengakses data return tim lain.');
        }
    }

    protected function resolveLinkedOrderId(int $teamId, mixed $explicitOrderId, ?string $trackingNumber): ?int
    {
        if (! empty($explicitOrderId)) {
            $exists = Order::withoutGlobalScope(TeamScope::class)
                ->where('id', (int) $explicitOrderId)
                ->where('team_id', $teamId)
                ->exists();

            return $exists ? (int) $explicitOrderId : null;
        }

        $resi = trim((string) $trackingNumber);
        if ($resi === '') {
            return null;
        }

        $matchedId = Order::withoutGlobalScope(TeamScope::class)
            ->where('team_id', $teamId)
            ->where('tracking_number', $resi)
            ->value('id');

        return $matchedId ? (int) $matchedId : null;
    }

    protected function safeCsvCell(?string $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $text;
        }

        return $text;
    }
}
