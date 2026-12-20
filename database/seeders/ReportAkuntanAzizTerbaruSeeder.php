<?php

namespace Database\Seeders;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Models\AdDailyMetric;
use App\Models\AdPlatform;
use App\Models\BonusShipment;
use App\Models\Courier;
use App\Models\Customer;
use App\Models\DailyFinancialSnapshot;
use App\Models\JdPayoutRequest;
use App\Models\OperationalExpense;
use App\Models\Order;
use App\Models\OrderChecklist;
use App\Models\OrderItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\Team;
use App\Models\User;
use App\Services\OrderFinancialCalculator;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReportAkuntanAzizTerbaruSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/report_akuntan_aziz_terbaru.json');
        if (! file_exists($jsonPath)) {
            $this->command?->error("File dataset tidak ditemukan: {$jsonPath}");
            return;
        }

        $payload = json_decode((string) file_get_contents($jsonPath), true);
        $orderRows = is_array($payload['orders'] ?? null) ? $payload['orders'] : [];
        $adRows = is_array($payload['ad_metrics'] ?? null) ? $payload['ad_metrics'] : [];

        if (empty($orderRows)) {
            return;
        }

        $calculator = app(OrderFinancialCalculator::class);
        $rebuildSnapshot = app(RebuildDailySnapshotAction::class);

        $team = Team::where('code', 'TIM-AZIZ')->with('activeMembers')->firstOrFail();
        $azizLeader = User::where('email', 'de-aziz@gmail.com')->firstOrFail();

        // Hapus data transaksi lama khusus TIM-AZIZ sebelum import ulang dataset Report Akuntan Aziz Terbaru
        DB::transaction(function () use ($team) {
            DailyFinancialSnapshot::withoutGlobalScopes()->where('team_id', $team->id)->delete();
            BonusShipment::withoutGlobalScopes()->where('team_id', $team->id)->delete();

            $oldOrderIds = Order::withTrashed()->withoutGlobalScopes()
                ->where('team_id', $team->id)
                ->pluck('id')
                ->all();

            if (! empty($oldOrderIds)) {
                OrderChecklist::whereIn('order_id', $oldOrderIds)->delete();
                OrderItem::whereIn('order_id', $oldOrderIds)->delete();
                Order::withTrashed()->withoutGlobalScopes()->whereIn('id', $oldOrderIds)->forceDelete();
            }

            JdPayoutRequest::withoutGlobalScopes()->where('team_id', $team->id)->delete();
            AdDailyMetric::withoutGlobalScopes()->where('team_id', $team->id)->delete();
            OperationalExpense::withoutGlobalScopes()->where('team_id', $team->id)->delete();
            Customer::where('owned_by_team_id', $team->id)->delete();
        });

        $csByName = User::whereIn('email', ['cs-viona@gmail.com', 'cs-via@gmail.com', 'cs-yolan@gmail.com', 'cs-vira@gmail.com'])
            ->get()
            ->keyBy(fn (User $u) => mb_strtolower(trim($u->name)));

        $bundlesByName = ProductBundle::with(['bonusProduct', 'items.product'])
            ->get()
            ->keyBy(fn (ProductBundle $b) => $this->normalizeProductKey($b->name));

        $couriers = Courier::all();
        $paymentMethods = PaymentMethod::all()->keyBy(fn (PaymentMethod $pm) => strtoupper($pm->code));
        $metaPlatform = AdPlatform::where('code', 'meta_ads')->first() ?? AdPlatform::first();
        $fallbackProductId = Product::value('id') ?? 1;

        $affectedDates = [];

        DB::transaction(function () use (
            $orderRows,
            $adRows,
            $team,
            $azizLeader,
            $csByName,
            $bundlesByName,
            $couriers,
            $paymentMethods,
            $metaPlatform,
            $fallbackProductId,
            $calculator,
            &$affectedDates
        ) {
            foreach ($orderRows as $row) {
                $csKey = mb_strtolower(trim((string) ($row['cs_name'] ?? '')));
                $csUser = $csByName->get($csKey) ?? $csByName->first();
                if (! $csUser) {
                    continue;
                }

                $prodKey = $this->normalizeProductKey((string) ($row['product_name'] ?? ''));
                $bundle = $bundlesByName->get($prodKey);
                if (! $bundle) {
                    throw new \RuntimeException("Paket '{$row['product_name']}' tidak ditemukan di MasterDataSeeder.");
                }

                $courierRaw = mb_strtolower(trim((string) ($row['courier'] ?? 'jne')));
                $courier = match (true) {
                    str_contains($courierRaw, 'j&t') || str_contains($courierRaw, 'jnt') => $couriers->firstWhere('code', 'jnt'),
                    str_contains($courierRaw, 'lion') => $couriers->firstWhere('code', 'lion'),
                    str_contains($courierRaw, 'gosend') || str_contains($courierRaw, 'gojek') => $couriers->firstWhere('code', 'gosend') ?? $couriers->firstWhere('code', 'sameday'),
                    str_contains($courierRaw, 'shopee') || str_contains($courierRaw, 'shoope') => $couriers->firstWhere('code', 'shopee') ?? $couriers->firstWhere('code', 'spx'),
                    str_contains($courierRaw, 'spx') => $couriers->firstWhere('code', 'spx') ?? $couriers->firstWhere('code', 'shopee'),
                    str_contains($courierRaw, 'pos') => $couriers->firstWhere('code', 'pos'),
                    str_contains($courierRaw, 'ninja') => $couriers->firstWhere('code', 'ninja'),
                    str_contains($courierRaw, 'sicepat') => $couriers->firstWhere('code', 'sicepat'),
                    default => $couriers->firstWhere('code', 'jne'),
                } ?? $couriers->first();

                $payCode = strtoupper(trim((string) ($row['payment'] ?? 'COD')));
                $paymentMethod = match ($payCode) {
                    'TRANSFER' => $paymentMethods->get('TRANSFER'),
                    'CC' => $paymentMethods->get('CC'),
                    'TIKTOK' => $paymentMethods->get('TIKTOK'),
                    default => $paymentMethods->get('COD'),
                } ?? $paymentMethods->first();

                $phoneNorm = Customer::normalizePhone((string) ($row['customer_phone'] ?? ''));
                if ($phoneNorm === '') {
                    continue;
                }

                $leadId = trim((string) ($row['lead_id'] ?? '')) ?: 'META-ADS';
                $secondaryPhone = ! empty($row['secondary_phone']) ? Customer::normalizePhone((string) $row['secondary_phone']) : null;

                $customer = Customer::updateOrCreate(
                    ['phone_normalized' => $phoneNorm],
                    [
                        'name' => trim((string) ($row['customer_name'] ?? 'Customer')),
                        'secondary_phone' => $secondaryPhone ? substr($secondaryPhone, 0, 25) : null,
                        'age' => isset($row['customer_age']) && is_numeric($row['customer_age']) ? (int) $row['customer_age'] : null,
                        'province' => ! empty($row['customer_province']) ? trim((string) $row['customer_province']) : null,
                        'first_lead_source' => $leadId,
                        'owned_by_team_id' => $team->id,
                    ]
                );
                $customer->increment('total_orders_count');

                $statusRaw = mb_strtolower(trim((string) ($row['shipping_status'] ?? 'dalam_proses')));
                $shippingStatus = match (true) {
                    str_contains($statusRaw, 'terkirim') => 'terkirim',
                    str_contains($statusRaw, 'return') => 'return',
                    str_contains($statusRaw, 'bermasalah') || str_contains($statusRaw, 'pantau') => 'bermasalah',
                    str_contains($statusRaw, 'cair') => 'proses_cair',
                    default => 'dalam_proses',
                };

                $cogsResolved = $calculator->resolveBundleCogs($bundle, $team, $azizLeader->id);
                $grossRevenue = (float) $bundle->selling_price;
                $cogsTotal = (float) $cogsResolved['cogs'];
                $shippingCost = (float) ($row['shipping_cost'] ?? 0);
                $promoOtherCost = $calculator->normalizePromoOtherCost(
                    (float) ($row['promo_other_cost'] ?? 0),
                    $shippingStatus
                );
                $totalBox = (float) $bundle->total_box;
                $totalPv = $calculator->resolveBundlePv($bundle);

                $paymentFee = $calculator->calculatePaymentFee($paymentMethod, $grossRevenue, $shippingStatus);
                $grossProfit = $calculator->calculateGrossProfit(
                    $shippingStatus,
                    $grossRevenue,
                    $cogsTotal,
                    $shippingCost,
                    $paymentFee,
                    $promoOtherCost,
                    $courier,
                    $paymentMethod
                );
                $pendingPayout = $calculator->calculatePendingPayout(
                    $paymentMethod,
                    $shippingStatus,
                    $grossRevenue,
                    $shippingCost,
                    $paymentFee
                );

                $closingType = in_array($row['closing_type'] ?? 'O', ['O', 'F', 'R', 'F_DB', 'R_DB'], true)
                    ? $row['closing_type']
                    : 'O';

                $orderDateStr = (string) $row['order_date'];
                $orderDateObj = Carbon::parse($orderDateStr);
                $monthKey = (string) ($row['month_key'] ?? $orderDateObj->format('Ym'));
                $seq = str_pad((string) $row['row_no'], 4, '0', STR_PAD_LEFT);
                $orderNumber = "TIM-AZIZ-{$monthKey}-{$seq}";

                $order = Order::withoutGlobalScopes()->create([
                    'team_id' => $team->id,
                    'order_number' => $orderNumber,
                    'order_date' => $orderDateStr,
                    'customer_id' => $customer->id,
                    'cs_user_id' => $csUser->id,
                    'advertiser_user_id' => $azizLeader->id,
                    'created_by_user_id' => $csUser->id,
                    'closing_type' => $closingType,
                    'lead_source_code' => $leadId,
                    'courier_id' => $courier->id,
                    'tracking_number' => $row['tracking_number'] ?? null,
                    'shipping_status' => $shippingStatus,
                    'shipping_notes' => $row['shipping_notes'] ?? null,
                    'delivered_date' => $shippingStatus === 'terkirim' ? $orderDateStr : null,
                    'payment_method_id' => $paymentMethod->id,
                    'gross_revenue' => $grossRevenue,
                    'cogs_total' => $cogsTotal,
                    'cogs_tier' => $cogsResolved['tier'],
                    'shipping_cost' => $shippingCost,
                    'payment_fee_amount' => $paymentFee,
                    'promo_other_cost' => $promoOtherCost,
                    'total_box' => $totalBox,
                    'total_pv' => $totalPv,
                    'gross_profit' => $grossProfit,
                    'pending_payout_amount' => $pendingPayout,
                    'reconciliation_status' => 'unreconciled',
                    'jd_payout_status' => 'belum_sampai',
                ]);

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $bundle->eligible_bonus_product_id ?? $fallbackProductId,
                    'product_bundle_id' => $bundle->id,
                    'item_label' => $bundle->name,
                    'qty' => 1,
                    'box_qty' => $totalBox,
                    'unit_pv' => $totalPv,
                    'subtotal_pv' => $totalPv,
                    'unit_selling_price' => $grossRevenue,
                    'unit_cogs_price' => $cogsTotal,
                    'subtotal_revenue' => $grossRevenue,
                    'subtotal_cogs' => $cogsTotal,
                ]);

                OrderChecklist::create([
                    'order_id' => $order->id,
                    'resi_sent_at' => $order->tracking_number ? $orderDateObj : null,
                    'crm_order_at' => $closingType === 'O' ? $orderDateObj : null,
                    'crm_repeat_at' => in_array($closingType, ['R', 'R_DB'], true) ? $orderDateObj : null,
                    'crm_fu_at' => $closingType === 'F' ? $orderDateObj : null,
                    'crm_fu_db_at' => in_array($closingType, ['F_DB', 'R_DB'], true) ? $orderDateObj : null,
                ]);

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

                $affectedDates[$orderDateStr] = true;
            }

            // Seed daily ad spend & total chats from sheet November2026 & Desember 2026 (kolom Y, Z, AB, AC)
            if ($metaPlatform) {
                foreach ($adRows as $adRow) {
                    $metricDate = (string) ($adRow['metric_date'] ?? '');
                    if ($metricDate === '') {
                        continue;
                    }

                    $spendBeforeTax = round((float) ($adRow['spend_before_tax'] ?? 0), 2);
                    $taxPercent = round((float) ($adRow['tax_percent'] ?? 1.00), 2);
                    $taxAmount = round($spendBeforeTax * ($taxPercent / 100), 2);
                    $totalWithTax = round($spendBeforeTax + $taxAmount, 2);
                    $totalChats = max(0, (int) ($adRow['total_chats'] ?? 0));
                    $costPerChat = $totalChats > 0 ? round($totalWithTax / $totalChats, 2) : 0.00;

                    AdDailyMetric::withoutGlobalScopes()->updateOrCreate(
                        [
                            'team_id' => $team->id,
                            'metric_date' => $metricDate,
                            'ad_platform_id' => $metaPlatform->id,
                            'advertiser_user_id' => $azizLeader->id,
                        ],
                        [
                            'campaign_name' => (string) ($adRow['account_label'] ?? 'SVO Connect'),
                            'spend_before_tax' => $spendBeforeTax,
                            'tax_percent' => $taxPercent,
                            'tax_amount' => $taxAmount,
                            'total_spend_with_tax' => $totalWithTax,
                            'total_chats' => $totalChats,
                            'cost_per_chat' => $costPerChat,
                            'input_by_user_id' => $azizLeader->id,
                        ]
                    );

                    $affectedDates[$metricDate] = true;
                }
            }
        });

        foreach (array_keys($affectedDates) as $dateStr) {
            $rebuildSnapshot->execute($team->id, $dateStr);
        }
    }

    private function normalizeProductKey(string $name): string
    {
        $parts = array_filter(array_map(
            fn (string $p) => preg_replace('/\s+/', ' ', mb_strtolower(trim($p))) ?? '',
            explode('+', $name)
        ));
        sort($parts);

        return implode(' + ', $parts);
    }
}
