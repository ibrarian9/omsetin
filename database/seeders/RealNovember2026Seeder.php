<?php

namespace Database\Seeders;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Models\AdDailyMetric;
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

class RealNovember2026Seeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/november_2026_orders.json');
        if (!file_exists($jsonPath)) {
            $this->command?->error("File dataset tidak ditemukan: {$jsonPath}");
            return;
        }

        $rows = json_decode(file_get_contents($jsonPath), true);
        if (!is_array($rows) || empty($rows)) {
            return;
        }

        // Hapus seluruh data transaksi lama sebelum import data real November 2026
        DB::transaction(function () {
            DailyFinancialSnapshot::query()->delete();
            BonusShipment::query()->delete();
            OrderChecklist::query()->delete();
            OrderItem::query()->delete();
            Order::withoutGlobalScopes()->forceDelete();
            JdPayoutRequest::withoutGlobalScopes()->delete();
            AdDailyMetric::withoutGlobalScopes()->delete();
            OperationalExpense::withoutGlobalScopes()->delete();
            Customer::query()->delete();
        });

        $calculator = app(OrderFinancialCalculator::class);
        $rebuildSnapshot = app(RebuildDailySnapshotAction::class);

        $team = Team::where('code', 'TIM-AZIZ')->with('activeMembers')->firstOrFail();
        $azizLeader = User::where('email', 'de-aziz@gmail.com')->firstOrFail();

        $csByName = User::whereIn('email', ['cs-viona@gmail.com', 'cs-via@gmail.com', 'cs-yolan@gmail.com', 'cs-vira@gmail.com'])
            ->get()
            ->keyBy(fn (User $u) => mb_strtolower(trim($u->name)));

        $bundlesByName = ProductBundle::with('bonusProduct')
            ->get()
            ->keyBy(fn (ProductBundle $b) => $this->normalizeProductKey($b->name));

        $couriers = Courier::all();
        $paymentMethods = PaymentMethod::all()->keyBy(fn (PaymentMethod $pm) => strtoupper($pm->code));
        $fallbackProductId = Product::value('id') ?? 1;

        $affectedDates = [];

        DB::transaction(function () use (
            $rows,
            $team,
            $azizLeader,
            $csByName,
            $bundlesByName,
            $couriers,
            $paymentMethods,
            $fallbackProductId,
            $calculator,
            &$affectedDates
        ) {
            foreach ($rows as $row) {
                $csKey = mb_strtolower(trim((string) ($row['cs_name'] ?? '')));
                $csUser = $csByName->get($csKey) ?? $csByName->first();
                if (!$csUser) {
                    continue;
                }

                $prodKey = $this->normalizeProductKey((string) ($row['product_name'] ?? ''));
                $bundle = $bundlesByName->get($prodKey);
                if (!$bundle) {
                    throw new \RuntimeException("Paket '{$row['product_name']}' tidak ditemukan di MasterDataSeeder.");
                }

                $courierRaw = mb_strtolower(trim((string) ($row['courier'] ?? 'jne')));
                $courier = match (true) {
                    str_contains($courierRaw, 'j&t') || str_contains($courierRaw, 'jnt') => $couriers->firstWhere('code', 'jnt'),
                    str_contains($courierRaw, 'lion') => $couriers->firstWhere('code', 'lion'),
                    default => $couriers->firstWhere('code', 'jne'),
                } ?? $couriers->first();

                $payCode = strtoupper(trim((string) ($row['payment'] ?? 'COD')));
                $paymentMethod = $paymentMethods->get($payCode === 'TRANSFER' ? 'TRANSFER' : 'COD')
                    ?? $paymentMethods->first();

                $phoneNorm = Customer::normalizePhone((string) ($row['customer_phone'] ?? ''));
                if ($phoneNorm === '') {
                    continue;
                }

                $leadId = trim((string) ($row['lead_id'] ?? '')) ?: 'META-ADS';
                $secondaryPhone = !empty($row['secondary_phone']) ? Customer::normalizePhone((string) $row['secondary_phone']) : null;

                $customer = Customer::updateOrCreate(
                    ['phone_normalized' => $phoneNorm],
                    [
                        'name' => trim((string) ($row['customer_name'] ?? 'Customer')),
                        'secondary_phone' => $secondaryPhone ? substr($secondaryPhone, 0, 25) : null,
                        'age' => isset($row['customer_age']) && is_numeric($row['customer_age']) ? (int) $row['customer_age'] : null,
                        'province' => !empty($row['customer_province']) ? trim((string) $row['customer_province']) : null,
                        'first_lead_source' => $leadId,
                        'owned_by_team_id' => $team->id,
                    ]
                );
                $customer->increment('total_orders_count');

                $cogsResolved = $calculator->resolveBundleCogs($bundle, $team, $azizLeader->id);
                $grossRevenue = (float) $bundle->selling_price;
                $cogsTotal = (float) $cogsResolved['cogs'];
                $shippingCost = (float) ($row['shipping_cost'] ?? 0);
                $promoOtherCost = (float) ($row['promo_other_cost'] ?? 0);
                $totalBox = (float) $bundle->total_box;
                $totalPv = $calculator->resolveBundlePv($bundle);

                $statusRaw = mb_strtolower(trim((string) ($row['shipping_status'] ?? 'dalam_proses')));
                $shippingStatus = match (true) {
                    str_contains($statusRaw, 'terkirim') => 'terkirim',
                    str_contains($statusRaw, 'return') => 'return',
                    str_contains($statusRaw, 'bermasalah') => 'bermasalah',
                    str_contains($statusRaw, 'cair') => 'proses_cair',
                    default => 'dalam_proses',
                };

                $paymentFee = $calculator->calculatePaymentFee($paymentMethod, $grossRevenue);
                $grossProfit = $calculator->calculateGrossProfit(
                    $shippingStatus,
                    $grossRevenue,
                    $cogsTotal,
                    $shippingCost,
                    $paymentFee,
                    $promoOtherCost,
                    $courier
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
                $seq = str_pad((string) $row['row_no'], 4, '0', STR_PAD_LEFT);
                $orderNumber = 'TIM-AZIZ-202611-' . $seq;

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
                    'shipping_notes' => null,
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

