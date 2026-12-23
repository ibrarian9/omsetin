<?php

namespace App\Actions\Imports;

use App\Actions\Orders\OrderPayloadBuilder;
use App\Actions\Orders\UpsertCustomerFromPayloadAction;
use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Enums\ShippingStatus;
use App\Models\AdDailyMetric;
use App\Models\AdPlatform;
use App\Models\BonusShipment;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderChecklist;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\Team;
use App\Models\User;
use App\Services\AccountantReportWorkbookParser;
use App\Services\ActivityLogger;
use App\Services\MenuAccessService;
use App\Services\OrderFinancialCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Preview and execute multi-portion imports from Report Akuntan .xlsx workbooks:
 *  - Portion 1: Product bundles & PV catalog (Produkv2 / Produk)
 *  - Portion 2: Orders, Customers, Items, Checklists, Bonus Shipments, JD Payout & COD Recon (A..X)
 *  - Portion 3: Daily Ad Spend & Incoming Chats (Y..AC)
 *
 * Automatically skips any record that already exists in the system (zero duplicates).
 */
class ImportAccountantReportXlsxAction
{
    public function __construct(
        protected AccountantReportWorkbookParser $parser,
        protected OrderPayloadBuilder $payloadBuilder,
        protected OrderFinancialCalculator $calculator,
        protected UpsertCustomerFromPayloadAction $upsertCustomer,
        protected RebuildDailySnapshotAction $rebuildSnapshot,
        protected MenuAccessService $menuAccess,
        protected ActivityLogger $activityLogger,
    ) {}

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function preview(string $filePath, User $actor, array $options): array
    {
        $plan = $this->analyze($filePath, $actor, $options);

        return $this->formatResponse($plan, imported: false);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function import(
        string $filePath,
        string $originalFilename,
        User $actor,
        array $options,
        ?Request $request = null
    ): array {
        $teamId = (int) ($options['team_id'] ?? 0);

        $executedPlan = DB::transaction(function () use ($filePath, $actor, $options, $teamId) {
            // Serialize team imports so concurrent uploads never bypass duplicate detection
            Team::whereKey($teamId)->lockForUpdate()->firstOrFail();

            $plan = $this->analyze($filePath, $actor, $options);
            $team = $plan['team'];
            $advertiserUser = $plan['advertiser_user'];
            $adPlatform = $plan['ad_platform'];
            $fallbackProductId = $this->payloadBuilder->resolveFallbackProductId();
            $productModelsBySku = Product::all()->keyBy('sku');
            $bundlesByKey = $plan['bundles_by_key'];
            $reservedOrderNumbers = [];
            $affectedDates = [];

            $importedProducts = 0;
            $importedOrders = 0;
            $importedAds = 0;

            // 1. Portion 1: Insert brand-new ProductBundles (existing bundles skipped)
            if ($plan['import_products'] && $plan['can_import_products']) {
                foreach ($plan['products'] as &$prodRow) {
                    if ($prodRow['status'] !== 'new') {
                        continue;
                    }

                    $bundle = $this->createProductBundleFromExcel($prodRow, $productModelsBySku);
                    $bundlesByKey[$prodRow['normalized_key']] = $bundle;
                    $importedProducts++;
                }
                unset($prodRow);
                if ($importedProducts > 0) {
                    app(\App\Services\ReferenceDataCache::class)->forgetCatalog();
                }
            }

            // 2. Portion 2: Insert brand-new Orders (existing duplicates skipped automatically)
            if ($plan['import_orders']) {
                foreach ($plan['orders'] as $row) {
                    if ($row['status'] !== 'new') {
                        continue;
                    }

                    $bundle = $bundlesByKey[$row['resolved_bundle_key'] ?? $row['product_normalized_key']] ?? null;
                    if (! $bundle) {
                        continue;
                    }

                    /** @var Courier $courier */
                    $courier = $row['_courier'];
                    /** @var PaymentMethod $paymentMethod */
                    $paymentMethod = $row['_payment_method'];
                    /** @var User $csUser */
                    $csUser = $row['_cs_user'];

                    $orderDateStr = (string) $row['order_date'];
                    $orderDateObj = Carbon::parse($orderDateStr);

                    $payload = [
                        'team_id' => $team->id,
                        'order_date' => $orderDateStr,
                        'advertiser_user_id' => $advertiserUser?->id,
                        'cs_user_id' => $csUser->id,
                        'closing_type' => $row['closing_type'],
                        'lead_source_code' => $row['lead_id'],
                        'customer_name' => $row['customer_name'],
                        'customer_age' => $row['customer_age'],
                        'customer_phone' => $row['customer_phone'],
                        'customer_subdistrict' => $row['customer_subdistrict'] ?? null,
                        'customer_city' => $row['customer_city'] ?? null,
                        'customer_province' => $this->normalizeProvince($row['customer_province'] ?? null),
                        'shipping_cost' => $row['shipping_cost'],
                        'promo_other_cost' => $row['promo_other_cost'],
                        'shipping_status' => $row['shipping_status'],
                    ];

                    $computed = $this->payloadBuilder->computeOrderFinancials(
                        $payload,
                        $team,
                        $bundle,
                        $courier,
                        $paymentMethod
                    );

                    $customer = $this->upsertCustomer->forNewOrder($payload, $team->id, (string) $row['lead_id']);
                    if (! empty($row['secondary_phone'])) {
                        $secNorm = Customer::normalizePhone((string) $row['secondary_phone']);
                        if ($secNorm !== '' && blank($customer->secondary_phone)) {
                            $customer->update(['secondary_phone' => substr($secNorm, 0, 25)]);
                        }
                    }

                    $orderNumber = $this->payloadBuilder->generateUniqueOrderNumber(
                        $team,
                        $orderDateObj,
                        $reservedOrderNumbers
                    );

                    $jdPayoutStatus = $computed['is_jd_eligible']
                        ? ($row['is_transferred'] ? 'sudah_tf' : 'siap_cair')
                        : 'belum_sampai';
                    $reconciliationStatus = ($paymentMethod->code === 'COD' && $row['is_cod_matched'])
                        ? 'matched'
                        : 'unreconciled';

                    $order = Order::withoutGlobalScopes()->create([
                        'team_id' => $team->id,
                        'order_number' => $orderNumber,
                        'order_date' => $orderDateStr,
                        'customer_id' => $customer->id,
                        'cs_user_id' => $csUser->id,
                        'advertiser_user_id' => $advertiserUser?->id,
                        'created_by_user_id' => $actor->id ?: $csUser->id,
                        'closing_type' => $row['closing_type'],
                        'lead_source_code' => $row['lead_id'],
                        'courier_id' => $courier->id,
                        'tracking_number' => $row['tracking_number'],
                        'shipping_status' => $row['shipping_status'],
                        'shipping_notes' => $row['shipping_notes'] ?? null,
                        'delivered_date' => $row['shipping_status'] === ShippingStatus::Terkirim->value ? $orderDateStr : null,
                        'payment_method_id' => $paymentMethod->id,
                        'gross_revenue' => $computed['gross_revenue'],
                        'cogs_total' => $computed['cogs_total'],
                        'cogs_tier' => $computed['cogs_tier'],
                        'shipping_cost' => $computed['shipping_cost'],
                        'payment_fee_amount' => $computed['payment_fee_amount'],
                        'promo_other_cost' => $computed['promo_other_cost'],
                        'total_box' => $computed['total_box'],
                        'total_pv' => $computed['total_pv'],
                        'gross_profit' => $computed['gross_profit'],
                        'pending_payout_amount' => $computed['pending_payout_amount'],
                        'reconciliation_status' => $reconciliationStatus,
                        'verified_by_accounting_at' => $reconciliationStatus === 'matched' ? now() : null,
                        'jd_payout_status' => $jdPayoutStatus,
                        'jd_eligible_at' => $computed['is_jd_eligible'] ? $orderDateObj : null,
                        'jd_transferred_at' => $jdPayoutStatus === 'sudah_tf' ? $orderDateObj : null,
                        'jd_transferred_by_user_id' => $jdPayoutStatus === 'sudah_tf' ? $actor->id : null,
                    ]);

                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $bundle->eligible_bonus_product_id ?? $fallbackProductId,
                        'product_bundle_id' => $bundle->id,
                        'item_label' => $bundle->name,
                        'qty' => 1,
                        'box_qty' => $computed['total_box'],
                        'unit_pv' => $computed['total_pv'],
                        'subtotal_pv' => $computed['total_pv'],
                        'unit_selling_price' => $computed['gross_revenue'],
                        'unit_cogs_price' => $computed['cogs_total'],
                        'subtotal_revenue' => $computed['gross_revenue'],
                        'subtotal_cogs' => $computed['cogs_total'],
                    ]);

                    OrderChecklist::create(array_merge(
                        ['order_id' => $order->id],
                        $this->payloadBuilder->buildChecklistAttributes(
                            (string) $row['closing_type'],
                            $order->tracking_number,
                            $actor->id
                        )
                    ));

                    if ($bundle->eligible_bonus_product_id) {
                        BonusShipment::create([
                            'team_id' => $team->id,
                            'order_id' => $order->id,
                            'customer_id' => $customer->id,
                            'product_id' => $bundle->eligible_bonus_product_id,
                            'quantity' => 1,
                            'status' => 'pending',
                            'shipping_address' => $customer->province,
                            'unit_cost' => 30000.00,
                        ]);
                    }

                    $importedOrders++;
                    $affectedDates[$orderDateStr] = true;
                }
            }

            // 3. Portion 3: Insert brand-new Daily Ad Metrics (existing dates skipped automatically)
            if ($plan['import_ad_metrics'] && $plan['can_import_ad_metrics'] && $adPlatform && $advertiserUser) {
                foreach ($plan['ad_metrics'] as $adRow) {
                    if ($adRow['status'] !== 'new') {
                        continue;
                    }

                    AdDailyMetric::withoutGlobalScopes()->create([
                        'team_id' => $team->id,
                        'metric_date' => $adRow['metric_date'],
                        'ad_platform_id' => $adPlatform->id,
                        'advertiser_user_id' => $advertiserUser->id,
                        'campaign_name' => $adRow['account_label'],
                        'spend_before_tax' => $adRow['spend_before_tax'],
                        'tax_percent' => $adRow['tax_percent'],
                        'tax_amount' => $adRow['tax_amount'],
                        'total_spend_with_tax' => $adRow['total_spend_with_tax'],
                        'total_chats' => $adRow['total_chats'],
                        'cost_per_chat' => $adRow['cost_per_chat'],
                        'input_by_user_id' => $actor->id,
                    ]);

                    $importedAds++;
                    $affectedDates[(string) $adRow['metric_date']] = true;
                }
            }

            // 4. Rebuild daily financial snapshots for every newly touched date
            foreach (array_keys($affectedDates) as $dateStr) {
                $this->rebuildSnapshot->execute($team->id, $dateStr);
            }

            $plan['imported_counts'] = [
                'orders' => $importedOrders,
                'ad_metrics' => $importedAds,
                'products' => $importedProducts,
                'rebuilt_dates_count' => count($affectedDates),
            ];

            return $plan;
        });

        $counts = $executedPlan['imported_counts'];
        $summary = $executedPlan['summary'];

        $this->activityLogger->log(
            'order',
            'excel_report_imported',
            "Upload Excel {$originalFilename} ke {$executedPlan['team']->name}: {$counts['orders']} order baru ({$summary['orders']['duplicate']} skip), {$counts['ad_metrics']} spend iklan ({$summary['ad_metrics']['duplicate']} skip), {$counts['products']} paket baru",
            [
                'user' => $actor,
                'team_id' => (int) $executedPlan['team']->id,
                'subject' => $executedPlan['team'],
                'subject_label' => $originalFilename,
                'metadata' => [
                    'filename' => $originalFilename,
                    'imported_orders' => $counts['orders'],
                    'skipped_orders' => $summary['orders']['duplicate'],
                    'imported_ad_metrics' => $counts['ad_metrics'],
                    'skipped_ad_metrics' => $summary['ad_metrics']['duplicate'],
                    'imported_products' => $counts['products'],
                    'rebuilt_dates_count' => $counts['rebuilt_dates_count'],
                ],
                'request' => $request,
            ]
        );

        return $this->formatResponse($executedPlan, imported: true);
    }

    /**
     * Parse workbook and classify every item in each portion into: new | duplicate | invalid.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    protected function analyze(string $filePath, User $actor, array $options): array
    {
        $teamId = (int) ($options['team_id'] ?? 0);
        $team = Team::with(['activeMembers', 'members'])->findOrFail($teamId);

        if (! $actor->canAccessAllTeams() && ! in_array($team->id, $actor->activeTeamIds(), true)) {
            abort(403, 'Anda tidak memiliki akses mengimpor data ke tim tersebut.');
        }

        $permissions = $actor->teamPermissionProfile($team->id);
        $canManageTeam = $actor->canManageTeamData($team->id);
        if (! $canManageTeam && (! $permissions['has_active_team'] || ! $permissions['can_input_order'])) {
            abort(403, 'Akun Anda belum memiliki izin menginput order di tim ini.');
        }

        $canImportAdMetrics = $canManageTeam || $this->menuAccess->canAccessMenu($actor, 'ads_spend', $team->id);
        $canImportProducts = $canManageTeam || $this->menuAccess->canAccessMenu($actor, 'products_catalog', $team->id);

        $importOrders = (bool) ($options['import_orders'] ?? true);
        $importAdMetrics = $canImportAdMetrics && (bool) ($options['import_ad_metrics'] ?? true);
        $importProducts = $canImportProducts && (bool) ($options['import_products'] ?? true);

        // Resolve advertiser (enforcing lock_advertiser_to_self boundary)
        $requestedAdvId = ! empty($options['advertiser_user_id']) ? (int) $options['advertiser_user_id'] : null;
        if ($permissions['lock_advertiser_to_self']) {
            $advertiserUser = $actor;
        } elseif ($requestedAdvId !== null) {
            $advertiserUser = $team->activeMembers->firstWhere('id', $requestedAdvId)
                ?? User::find($requestedAdvId);
        } else {
            $advertiserUser = $team->activeMembers->firstWhere('id', $team->leader_user_id)
                ?? $team->activeMembers->first(fn (User $m) => $m->pivot?->is_advertiser || in_array($m->pivot?->team_role, ['advertiser', 'leader'], true))
                ?? User::find($team->leader_user_id);
        }

        // Resolve fallback CS (enforcing lock_cs_to_self boundary)
        $requestedFallbackCsId = ! empty($options['fallback_cs_user_id']) ? (int) $options['fallback_cs_user_id'] : null;
        $fallbackCsUser = $permissions['lock_cs_to_self']
            ? $actor
            : ($requestedFallbackCsId !== null ? $team->activeMembers->firstWhere('id', $requestedFallbackCsId) : null);

        // Resolve Ad Platform
        $requestedPlatformId = ! empty($options['ad_platform_id']) ? (int) $options['ad_platform_id'] : null;
        $adPlatform = $requestedPlatformId
            ? AdPlatform::find($requestedPlatformId)
            : (AdPlatform::where('code', 'meta_ads')->first() ?? AdPlatform::first());

        $parsed = $this->parser->parse($filePath, $options['selected_sheets'] ?? null);

        // Load catalog & team lookups
        $bundlesByKey = ProductBundle::with(['bonusProduct', 'items.product'])
            ->get()
            ->keyBy(fn (ProductBundle $b) => AccountantReportWorkbookParser::normalizeProductKey($b->name))
            ->all();

        $bundlesBySynonymKey = [];
        foreach ($bundlesByKey as $bKey => $bundleModel) {
            $synKey = $this->toSynonymProductKey($bKey);
            $bundlesBySynonymKey[$synKey] ??= ['key' => $bKey, 'bundle' => $bundleModel];
        }

        $couriers = Courier::all();
        $paymentMethods = PaymentMethod::all()->keyBy(fn (PaymentMethod $pm) => strtoupper($pm->code));
        $csLookup = $this->buildTeamCsLookup($team);

        // --- Classify Portion 1: Products ---
        $productRows = [];
        $virtualExcelBundles = [];
        $prodNew = 0;
        $prodDup = 0;

        foreach ($parsed['products'] as $prod) {
            $key = $prod['normalized_key'];
            $exists = isset($bundlesByKey[$key]);

            if ($exists) {
                $prodDup++;
                $status = 'duplicate';
                $reason = 'Sudah ada di Master Produk (otomatis skip)';
            } else {
                $prodNew++;
                $status = 'new';
                $reason = 'Paket baru siap ditambahkan ke Master Produk';
                if ($importProducts) {
                    $virtualExcelBundles[$key] = $prod;
                }
            }

            $productRows[] = array_merge($prod, [
                'status' => $status,
                'reason' => $reason,
            ]);
        }

        // --- Load existing DB orders for accurate, zero-false-positive deduplication ---
        $existingOrders = Order::withoutGlobalScopes()
            ->where('team_id', $team->id)
            ->with([
                'customer:id,phone_normalized',
                'paymentMethod:id,code',
                'items:id,order_id,item_label',
            ])
            ->get(['id', 'order_date', 'customer_id', 'tracking_number', 'shipping_cost', 'payment_method_id']);

        $existingResiPhoneSet = [];
        $existingCompositeMultiset = [];

        foreach ($existingOrders as $existing) {
            $phoneNorm = (string) ($existing->customer?->phone_normalized ?? '');
            $dateStr = $existing->order_date?->toDateString() ?? (string) $existing->order_date;
            $resiNorm = $this->normalizeResiForDedup($existing->tracking_number);

            if ($resiNorm !== null && $phoneNorm !== '') {
                $existingResiPhoneSet["{$resiNorm}|{$phoneNorm}"] = true;
            }

            $firstItemLabel = (string) ($existing->items->first()?->item_label ?? '');
            $bundleKey = AccountantReportWorkbookParser::normalizeProductKey($firstItemLabel);
            $payCode = strtoupper((string) ($existing->paymentMethod?->code ?? 'COD'));
            $shipRounded = (int) round((float) $existing->shipping_cost);

            if ($phoneNorm !== '' && $bundleKey !== '') {
                $compKey = "{$dateStr}|{$phoneNorm}|{$bundleKey}|{$shipRounded}|{$payCode}";
                $existingCompositeMultiset[$compKey] = ($existingCompositeMultiset[$compKey] ?? 0) + 1;
            }
        }

        // --- Classify Portion 2: Orders ---
        $classifiedOrders = [];
        $seenInFileResiPhone = [];
        $seenInFileNoResi = [];
        $ordNew = 0;
        $ordDup = 0;
        $ordInvalid = 0;
        $newOmset = 0.0;
        $newBox = 0.0;
        $newPv = 0;

        foreach ($parsed['orders'] as $row) {
            $phoneNorm = Customer::normalizePhone((string) ($row['customer_phone'] ?? ''));
            $bundleKey = (string) $row['product_normalized_key'];
            $synonymMatch = $bundlesBySynonymKey[$this->toSynonymProductKey($bundleKey)] ?? null;
            $existingBundle = $bundlesByKey[$bundleKey] ?? ($synonymMatch['bundle'] ?? null);
            $resolvedBundleKey = isset($bundlesByKey[$bundleKey])
                ? $bundleKey
                : ($synonymMatch['key'] ?? $bundleKey);
            $virtualBundle = ! $existingBundle ? ($virtualExcelBundles[$bundleKey] ?? null) : null;

            // Resolve CS user
            $csUser = null;
            if ($permissions['lock_cs_to_self']) {
                $excelCsKey = mb_strtolower(trim((string) $row['cs_name']));
                $actorAliases = $this->userMatchKeys($actor);
                if ($excelCsKey === '' || in_array($excelCsKey, $actorAliases, true)) {
                    $csUser = $actor;
                }
            } else {
                $csUser = $this->matchCsUser((string) $row['cs_name'], $csLookup) ?? $fallbackCsUser;
            }

            $courier = $this->matchCourier((string) $row['courier'], $couriers);
            $paymentMethod = $paymentMethods->get($row['payment']) ?? $paymentMethods->first();

            $estimatedOmset = $existingBundle
                ? (float) $existingBundle->selling_price
                : ($virtualBundle ? (float) $virtualBundle['selling_price'] : (float) $row['excel_omset']);
            $estimatedBox = $existingBundle
                ? (float) $existingBundle->total_box
                : ($virtualBundle ? (float) $virtualBundle['total_box'] : (float) $row['excel_box']);
            $estimatedPv = $existingBundle
                ? $this->calculator->resolveBundlePv($existingBundle)
                : ($virtualBundle ? (int) ($virtualBundle['pv'] ?? $row['excel_pv']) : (int) $row['excel_pv']);

            // Validate required fields first
            $status = 'new';
            $reason = 'Siap diimpor';

            if ($phoneNorm === '') {
                $status = 'invalid';
                $reason = 'Nomor HP customer kosong atau tidak valid';
            } elseif (! $existingBundle && ! $virtualBundle) {
                $status = 'invalid';
                $reason = $row['product_name'] === ''
                    ? 'Kolom Orderan / Paket produk kosong'
                    : "Paket '{$row['product_name']}' belum ada di Master Produk (aktifkan Porsi Master Paket Baru atau tambahkan paket di Master Produk)";
            } elseif (! $csUser) {
                $status = 'invalid';
                $reason = $permissions['lock_cs_to_self']
                    ? "Order milik CS '{$row['cs_name']}' (akun Anda terkunci ke CS sendiri)"
                    : "CS '{$row['cs_name']}' belum ditemukan di tim {$team->name} — pilih CS Default (Cadangan)";
            } elseif (! $courier || ! $paymentMethod) {
                $status = 'invalid';
                $reason = 'Master Kurir atau Metode Pembayaran belum tersedia';
            } else {
                // Duplicate detection:
                // 1. (normalized_resi + phone_normalized) in DB or earlier in same uploaded file
                // 2. Multiset composite (date + phone + normalized_bundle + rounded_shipping + payment_code) in DB
                $resiNorm = $this->normalizeResiForDedup($row['tracking_number']);
                $resiPhoneKey = ($resiNorm !== null) ? "{$resiNorm}|{$phoneNorm}" : null;
                $shipRounded = (int) round((float) $row['shipping_cost']);
                $payCode = strtoupper((string) $paymentMethod->code);
                $compKey = "{$row['order_date']}|{$phoneNorm}|{$resolvedBundleKey}|{$shipRounded}|{$payCode}";
                $noResiExactKey = "{$compKey}|" . mb_strtolower((string) $row['customer_name']) . '|' . mb_strtolower((string) $row['lead_id']);

                if ($resiPhoneKey !== null && isset($existingResiPhoneSet[$resiPhoneKey])) {
                    $status = 'duplicate';
                    $reason = 'Sudah ada di sistem (Resi & No HP sama)';
                    if (($existingCompositeMultiset[$compKey] ?? 0) > 0) {
                        $existingCompositeMultiset[$compKey]--;
                    }
                } elseif (($existingCompositeMultiset[$compKey] ?? 0) > 0) {
                    $existingCompositeMultiset[$compKey]--;
                    $status = 'duplicate';
                    $reason = 'Sudah ada di sistem (Tanggal, HP, Paket & Ongkir sama)';
                } elseif ($resiPhoneKey !== null && isset($seenInFileResiPhone[$resiPhoneKey])) {
                    $status = 'duplicate';
                    $reason = 'Baris ganda di dalam file Excel (Resi & No HP sama)';
                } elseif ($resiPhoneKey === null && isset($seenInFileNoResi[$noResiExactKey])) {
                    $status = 'duplicate';
                    $reason = 'Baris ganda tanpa resi di dalam file Excel';
                } else {
                    if ($resiPhoneKey !== null) {
                        $seenInFileResiPhone[$resiPhoneKey] = true;
                    } else {
                        $seenInFileNoResi[$noResiExactKey] = true;
                    }
                }
            }

            if ($status === 'new') {
                $ordNew++;
                if ($row['shipping_status'] !== ShippingStatus::Return->value) {
                    $newOmset += $estimatedOmset;
                    $newBox += $estimatedBox;
                    $newPv += $estimatedPv;
                }
            } elseif ($status === 'duplicate') {
                $ordDup++;
            } else {
                $ordInvalid++;
            }

            $classifiedOrders[] = array_merge($row, [
                'resolved_bundle_key' => $resolvedBundleKey,
                'phone_normalized' => $phoneNorm,
                'cs_matched_name' => $csUser?->name,
                'estimated_omset' => round($estimatedOmset, 2),
                'estimated_box' => round($estimatedBox, 2),
                'estimated_pv' => $estimatedPv,
                'status' => $status,
                'reason' => $reason,
                '_courier' => $courier,
                '_payment_method' => $paymentMethod,
                '_cs_user' => $csUser,
            ]);
        }

        // --- Classify Portion 3: Daily Ad Metrics ---
        $existingAdDates = [];
        if ($adPlatform && $advertiserUser) {
            $existingAdDates = AdDailyMetric::withoutGlobalScopes()
                ->where('team_id', $team->id)
                ->where('ad_platform_id', $adPlatform->id)
                ->where('advertiser_user_id', $advertiserUser->id)
                ->pluck('metric_date')
                ->map(static fn ($d) => $d instanceof Carbon ? $d->toDateString() : substr((string) $d, 0, 10))
                ->flip()
                ->all();
        }

        $classifiedAds = [];
        $seenAdDatesInFile = [];
        $adNew = 0;
        $adDup = 0;
        $adInvalid = 0;
        $newSpendWithTax = 0.0;
        $newChats = 0;

        foreach ($parsed['ad_metrics'] as $adRow) {
            $dateStr = (string) $adRow['metric_date'];
            $status = 'new';
            $reason = 'Siap diimpor';

            if (! $adPlatform || ! $advertiserUser) {
                $status = 'invalid';
                $reason = 'Pengiklan atau Platform Iklan belum dipilih';
            } elseif (isset($existingAdDates[$dateStr])) {
                $status = 'duplicate';
                $reason = 'Spend iklan tanggal ini sudah ada di sistem (otomatis skip)';
            } elseif (isset($seenAdDatesInFile[$dateStr])) {
                $status = 'duplicate';
                $reason = 'Tanggal ganda di dalam file Excel (otomatis skip)';
            } else {
                $seenAdDatesInFile[$dateStr] = true;
            }

            if ($status === 'new') {
                $adNew++;
                $newSpendWithTax += (float) $adRow['total_spend_with_tax'];
                $newChats += (int) $adRow['total_chats'];
            } elseif ($status === 'duplicate') {
                $adDup++;
            } else {
                $adInvalid++;
            }

            $classifiedAds[] = array_merge($adRow, [
                'status' => $status,
                'reason' => $reason,
            ]);
        }

        return [
            'team' => $team,
            'advertiser_user' => $advertiserUser,
            'ad_platform' => $adPlatform,
            'bundles_by_key' => $bundlesByKey,
            'import_orders' => $importOrders,
            'import_ad_metrics' => $importAdMetrics,
            'import_products' => $importProducts,
            'can_import_ad_metrics' => $canImportAdMetrics,
            'can_import_products' => $canImportProducts,
            'sheets' => $parsed['sheets'],
            'products' => $productRows,
            'orders' => $classifiedOrders,
            'ad_metrics' => $classifiedAds,
            'summary' => [
                'orders' => [
                    'total' => count($classifiedOrders),
                    'new' => $ordNew,
                    'duplicate' => $ordDup,
                    'invalid' => $ordInvalid,
                    'imported' => 0,
                    'new_omset' => round($newOmset, 2),
                    'new_box' => round($newBox, 2),
                    'new_pv' => $newPv,
                ],
                'ad_metrics' => [
                    'total' => count($classifiedAds),
                    'new' => $adNew,
                    'duplicate' => $adDup,
                    'invalid' => $adInvalid,
                    'imported' => 0,
                    'new_spend_with_tax' => round($newSpendWithTax, 2),
                    'new_chats' => $newChats,
                ],
                'products' => [
                    'total' => count($productRows),
                    'new' => $prodNew,
                    'duplicate' => $prodDup,
                    'imported' => 0,
                ],
                'rebuilt_dates_count' => 0,
            ],
        ];
    }

    /**
     * Format clean JSON payload without internal Eloquent objects.
     *
     * @param array<string, mixed> $plan
     * @return array<string, mixed>
     */
    protected function formatResponse(array $plan, bool $imported): array
    {
        $summary = $plan['summary'];
        if ($imported && isset($plan['imported_counts'])) {
            $summary['orders']['imported'] = $plan['imported_counts']['orders'];
            $summary['ad_metrics']['imported'] = $plan['imported_counts']['ad_metrics'];
            $summary['products']['imported'] = $plan['imported_counts']['products'];
            $summary['rebuilt_dates_count'] = $plan['imported_counts']['rebuilt_dates_count'];
        }

        $previewOrdersLimit = 200;
        $previewOrders = array_map(
            static fn (array $row): array => [
                'sheet' => $row['sheet'],
                'excel_row' => $row['excel_row'],
                'order_date' => $row['order_date'],
                'customer_name' => $row['customer_name'],
                'customer_phone' => $row['customer_phone'],
                'product_name' => $row['product_name'],
                'cs_name' => $row['cs_matched_name'] ?: $row['cs_name'],
                'courier' => $row['courier'],
                'payment' => $row['payment'],
                'tracking_number' => $row['tracking_number'],
                'shipping_status' => $row['shipping_status'],
                'estimated_omset' => $row['estimated_omset'],
                'estimated_box' => $row['estimated_box'],
                'estimated_pv' => $row['estimated_pv'],
                'status' => $row['status'],
                'reason' => $row['reason'],
            ],
            array_slice($plan['orders'], 0, $previewOrdersLimit)
        );

        return [
            'ok' => true,
            'executed' => $imported,
            'team_id' => $plan['team']->id,
            'team_name' => $plan['team']->name,
            'sheets' => $plan['sheets'],
            'summary' => $summary,
            'preview' => [
                'orders' => $previewOrders,
                'orders_truncated' => count($plan['orders']) > $previewOrdersLimit,
                'ad_metrics' => array_slice($plan['ad_metrics'], 0, 120),
                'products' => array_slice($plan['products'], 0, 200),
            ],
        ];
    }

    protected function normalizeResiForDedup(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $alnum = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($raw))) ?? '';

        return strlen($alnum) >= 5 ? $alnum : null;
    }

    /**
     * @return array<string, User>
     */
    protected function buildTeamCsLookup(Team $team): array
    {
        $lookup = [];

        // Prioritize active members first, then allow historical/inactive team members (e.g. Vira in Nov 2026)
        foreach ($team->activeMembers as $member) {
            foreach ($this->userMatchKeys($member) as $key) {
                if (! isset($lookup[$key]) || $member->pivot?->is_cs || $member->pivot?->team_role === 'cs') {
                    $lookup[$key] = $member;
                }
            }
        }

        foreach ($team->members as $member) {
            foreach ($this->userMatchKeys($member) as $key) {
                if (! isset($lookup[$key])) {
                    $lookup[$key] = $member;
                }
            }
        }

        return $lookup;
    }

    protected function toSynonymProductKey(string $normalizedKey): string
    {
        return str_replace(['botol', 'sachet'], ['box', 'sc'], $normalizedKey);
    }

    protected function normalizeProvince(?string $raw): ?string
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '' || $trimmed === '-') {
            return null;
        }

        $lower = mb_strtolower(preg_replace('/\s+/', ' ', $trimmed) ?? $trimmed);
        $aliases = [
            'aceh' => 'Aceh', 'nad' => 'Aceh',
            'sumut' => 'Sumatera Utara', 'sumatera utara' => 'Sumatera Utara',
            'sumbar' => 'Sumatera Barat', 'sumatera barat' => 'Sumatera Barat',
            'riau' => 'Riau',
            'kepri' => 'Kepulauan Riau', 'kepulauan riau' => 'Kepulauan Riau',
            'jambi' => 'Jambi',
            'sumsel' => 'Sumatera Selatan', 'sumatera selatan' => 'Sumatera Selatan',
            'babel' => 'Kepulauan Bangka Belitung', 'bangka belitung' => 'Kepulauan Bangka Belitung', 'kepulauan bangka belitung' => 'Kepulauan Bangka Belitung',
            'bengkulu' => 'Bengkulu',
            'lampung' => 'Lampung',
            'dki' => 'DKI Jakarta', 'dki jakarta' => 'DKI Jakarta', 'jakarta' => 'DKI Jakarta',
            'jabar' => 'Jawa Barat', 'jawa barat' => 'Jawa Barat',
            'banten' => 'Banten',
            'jateng' => 'Jawa Tengah', 'jawa tengah' => 'Jawa Tengah',
            'diy' => 'DI Yogyakarta', 'di yogyakarta' => 'DI Yogyakarta', 'yogyakarta' => 'DI Yogyakarta', 'jogja' => 'DI Yogyakarta',
            'jatim' => 'Jawa Timur', 'jawa timur' => 'Jawa Timur',
            'bali' => 'Bali',
            'ntb' => 'Nusa Tenggara Barat', 'nusa tenggara barat' => 'Nusa Tenggara Barat',
            'ntt' => 'Nusa Tenggara Timur', 'nusa tenggara timur' => 'Nusa Tenggara Timur',
            'kalbar' => 'Kalimantan Barat', 'kalimantan barat' => 'Kalimantan Barat',
            'kalteng' => 'Kalimantan Tengah', 'kalimantan tengah' => 'Kalimantan Tengah',
            'kalsel' => 'Kalimantan Selatan', 'kalimantan selatan' => 'Kalimantan Selatan',
            'kaltim' => 'Kalimantan Timur', 'kalimantan timur' => 'Kalimantan Timur',
            'kaltara' => 'Kalimantan Utara', 'kalimantan utara' => 'Kalimantan Utara',
            'sulut' => 'Sulawesi Utara', 'sulawesi utara' => 'Sulawesi Utara',
            'sulteng' => 'Sulawesi Tengah', 'sulawesi tengah' => 'Sulawesi Tengah',
            'sulsel' => 'Sulawesi Selatan', 'sulawesi selatan' => 'Sulawesi Selatan',
            'sultra' => 'Sulawesi Tenggara', 'sulawesi tenggara' => 'Sulawesi Tenggara',
            'gorontalo' => 'Gorontalo',
            'sulbar' => 'Sulawesi Barat', 'sulawesi barat' => 'Sulawesi Barat',
            'maluku' => 'Maluku',
            'malut' => 'Maluku Utara', 'maluku utara' => 'Maluku Utara',
            'papua' => 'Papua', 'jayapura' => 'Papua',
            'papua barat' => 'Papua Barat',
            'papua barat daya' => 'Papua Barat Daya',
            'papua tengah' => 'Papua Tengah',
            'papua pegunungan' => 'Papua Pegunungan',
            'papua selatan' => 'Papua Selatan',
        ];

        return $aliases[$lower] ?? Str::title($lower);
    }

    /**
     * @return array<int, string>
     */
    protected function userMatchKeys(User $user): array
    {
        $keys = [];
        $full = mb_strtolower(trim((string) $user->name));
        if ($full !== '') {
            $keys[] = $full;
            $firstWord = explode(' ', $full)[0] ?? '';
            if ($firstWord !== '' && strlen($firstWord) >= 2) {
                $keys[] = $firstWord;
            }
        }
        if (filled($user->cs_code)) {
            $keys[] = mb_strtolower(trim((string) $user->cs_code));
        }
        foreach ((array) ($user->aliases_json ?? []) as $alias) {
            $clean = mb_strtolower(trim((string) $alias));
            if ($clean !== '') {
                $keys[] = $clean;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @param array<string, User> $csLookup
     */
    protected function matchCsUser(string $rawCsName, array $csLookup): ?User
    {
        $clean = mb_strtolower(trim($rawCsName));
        if ($clean === '') {
            return null;
        }
        if (isset($csLookup[$clean])) {
            return $csLookup[$clean];
        }
        $firstWord = explode(' ', $clean)[0] ?? '';
        if ($firstWord !== '' && isset($csLookup[$firstWord])) {
            return $csLookup[$firstWord];
        }

        return null;
    }

    protected function matchCourier(string $rawCourier, $couriers): ?Courier
    {
        $lower = mb_strtolower(trim($rawCourier));

        if ($lower !== '') {
            $normalizedRaw = preg_replace('/[^a-z0-9]/', '', $lower) ?? $lower;

            // 1. Dynamic match against database couriers (code or name) so Owner-added couriers work automatically
            foreach ($couriers as $c) {
                $codeLower = mb_strtolower(trim((string) $c->code));
                $nameLower = mb_strtolower(trim((string) $c->name));
                $normCode = preg_replace('/[^a-z0-9]/', '', $codeLower) ?? $codeLower;
                $normName = preg_replace('/[^a-z0-9]/', '', $nameLower) ?? $nameLower;

                if (
                    $lower === $codeLower
                    || $lower === $nameLower
                    || ($normCode !== '' && strlen($normCode) >= 3 && ($normalizedRaw === $normCode || str_contains($normalizedRaw, $normCode)))
                    || ($nameLower !== '' && str_contains($lower, $nameLower))
                    || ($normName !== '' && strlen($normName) >= 4 && str_contains($normalizedRaw, $normName))
                ) {
                    return $c;
                }
            }
        }

        // 2. Legacy alias fallbacks
        return match (true) {
            str_contains($lower, 'j&t') || str_contains($lower, 'jnt') => $couriers->firstWhere('code', 'jnt'),
            str_contains($lower, 'lion') => $couriers->firstWhere('code', 'lion'),
            str_contains($lower, 'gosend') || str_contains($lower, 'go-send') || str_contains($lower, 'gojek') => $couriers->firstWhere('code', 'gosend') ?? $couriers->firstWhere('code', 'sameday'),
            str_contains($lower, 'shopee') || str_contains($lower, 'shoope') => $couriers->firstWhere('code', 'shopee') ?? $couriers->firstWhere('code', 'spx'),
            str_contains($lower, 'spx') => $couriers->firstWhere('code', 'spx') ?? $couriers->firstWhere('code', 'shopee'),
            str_contains($lower, 'pos indonesia') || str_contains($lower, 'pt pos') || preg_match('/\bpos\b/u', $lower) === 1 => $couriers->firstWhere('code', 'pos'),
            str_contains($lower, 'ninja') => $couriers->firstWhere('code', 'ninja'),
            str_contains($lower, 'sicepat') => $couriers->firstWhere('code', 'sicepat'),
            default => $couriers->firstWhere('code', 'jne'),
        } ?? $couriers->first();
    }

    /**
     * Create a missing ProductBundle cleanly from Produkv2 / Produk sheet definition.
     *
     * @param array<string, mixed> $prodRow
     * @param \Illuminate\Support\Collection<string, Product> $productModelsBySku
     */
    protected function createProductBundleFromExcel(array $prodRow, $productModelsBySku): ProductBundle
    {
        $baseCode = strtoupper(Str::slug((string) $prodRow['name'], '-'));
        $baseCode = substr($baseCode !== '' ? $baseCode : 'PAKET-XLSX', 0, 52);
        $code = $baseCode;
        $suffix = 2;

        while (ProductBundle::withTrashed()->where('code', $code)->exists()) {
            $code = substr($baseCode, 0, 48) . '-' . $suffix;
            $suffix++;
        }

        $edCogs = (float) ($prodRow['entry_dealer_cogs'] ?? 0);
        $jdCogs = (float) ($prodRow['junior_dealer_cogs'] ?? $edCogs);

        $bundle = ProductBundle::create([
            'code' => $code,
            'name' => (string) $prodRow['name'],
            'selling_price' => (float) $prodRow['selling_price'],
            'cogs_price' => $edCogs > 0 ? $edCogs : $jdCogs,
            'junior_dealer_cogs' => $jdCogs > 0 ? $jdCogs : $edCogs,
            'entry_dealer_cogs' => $edCogs > 0 ? $edCogs : $jdCogs,
            'total_box' => max(0.1, (float) ($prodRow['total_box'] ?? 1)),
            'pv' => $prodRow['pv'] !== null ? (int) $prodRow['pv'] : null,
            'default_promo_cost' => 0,
            'is_active' => true,
        ]);

        // Best-effort attach known base SKU components for PV/product analytics
        $parts = explode('+', (string) $prodRow['name']);
        $qtyBySku = [];
        foreach ($parts as $part) {
            $lower = strtolower(trim($part));
            $qty = 1;
            if (preg_match('/(\d+)/', $lower, $m)) {
                $qty = max(1, (int) $m[1]);
            }

            $sku = match (true) {
                str_contains($lower, 'dvn') => 'DVN-BOX',
                str_contains($lower, 'erojan') => 'EROJAN-BOX',
                str_contains($lower, 'sglow') => 'SGLOW-BOX',
                str_contains($lower, 'novia') => 'NOVIA-BOX',
                str_contains($lower, 'biolingzhi') || str_contains($lower, 'blz') => 'BIOLINGZHI-BTL',
                str_contains($lower, 'tumbler') => 'MERCH-TUMBLER',
                str_contains($lower, 'coffiy') && (str_contains($lower, '5 sc') || str_contains($lower, '5s')) => 'COFFIY-5S',
                str_contains($lower, 'coffiy') && str_contains($lower, 'sc') => 'COFFIY-1S',
                str_contains($lower, 'coffiy') => 'COFFIY-BOX',
                default => null,
            };

            if ($sku === 'COFFIY-5S') {
                $qty = 1;
            }

            if ($sku !== null && $productModelsBySku->has($sku)) {
                $qtyBySku[$sku] = ($qtyBySku[$sku] ?? 0) + $qty;
            }
        }

        foreach ($qtyBySku as $sku => $qty) {
            ProductBundleItem::updateOrCreate(
                [
                    'product_bundle_id' => $bundle->id,
                    'product_id' => $productModelsBySku->get($sku)->id,
                ],
                ['qty' => $qty]
            );
        }

        return $bundle->load(['bonusProduct', 'items.product']);
    }
}
