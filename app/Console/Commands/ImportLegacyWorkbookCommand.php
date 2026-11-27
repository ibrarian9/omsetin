<?php

namespace App\Console\Commands;

use App\Actions\Reports\RebuildDailySnapshotAction;
use App\Models\AdDailyMetric;
use App\Models\BonusShipment;
use App\Models\Courier;
use App\Models\Customer;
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
use DateTimeInterface;
use Illuminate\Console\Command;
use OpenSpout\Reader\XLSX\Reader;

class ImportLegacyWorkbookCommand extends Command
{
    protected $signature = 'app:import-legacy-workbook {path? : Path file workbook Excel} {--team=TIM-AZIZ : Kode Tim target}';
    protected $description = 'Migrasi data historis 4.437 transaksi dari Orderan Closing Aziz 2025.xlsx';

    protected array $csMap = [];
    protected array $bundleMap = [];
    protected array $courierMap = [];
    protected array $paymentMap = [];
    protected array $sheetDateMap = [
        'MARET 2025' => ['year' => 2025, 'month' => 3],
        'APRIL 2025' => ['year' => 2025, 'month' => 4],
        'MEI 2025' => ['year' => 2025, 'month' => 5],
        'JUNI 2025' => ['year' => 2025, 'month' => 6],
        'JULI 2025' => ['year' => 2025, 'month' => 7],
        'AGUSTUS 2025' => ['year' => 2025, 'month' => 8],
        'September 2025' => ['year' => 2025, 'month' => 9],
        'Oktober 2025' => ['year' => 2025, 'month' => 10],
        'November 2025' => ['year' => 2025, 'month' => 11],
        'desember2025' => ['year' => 2025, 'month' => 12],
        'januari2026' => ['year' => 2026, 'month' => 1],
        'februari2026' => ['year' => 2026, 'month' => 2],
        'Maret2026' => ['year' => 2026, 'month' => 3],
        'april2026' => ['year' => 2026, 'month' => 4],
        'mei2026' => ['year' => 2026, 'month' => 5],
        'juni2026' => ['year' => 2026, 'month' => 6],
        'Juli2026' => ['year' => 2026, 'month' => 7],
        'agustus 2026' => ['year' => 2026, 'month' => 8],
    ];

    public function handle(OrderFinancialCalculator $calculator, RebuildDailySnapshotAction $rebuildSnapshot): int
    {
        $filePath = $this->argument('path') ?? base_path('Orderan Closing Aziz 2025.xlsx');

        if (!file_exists($filePath)) {
            $this->error("File tidak ditemukan di: {$filePath}");
            return 1;
        }

        $teamCode = $this->option('team') ?? 'TIM-AZIZ';
        $team = Team::where('code', $teamCode)->first();
        if (!$team) {
            $this->error("Tim dengan kode {$teamCode} belum ada. Jalankan seeder terlebih dahulu.");
            return 1;
        }

        $this->info("Memulai impor dari {$filePath} ke Tim [{$team->name}]...");

        $this->cacheMasterData();

        $reader = new Reader();
        $reader->open($filePath);

        $totalOrdersCount = 0;
        $totalAdMetricsCount = 0;
        $totalBonusCount = 0;
        $processedDates = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $sheetName = $sheet->getName();

            // Skip template or master product sheets
            if ($sheetName === 'Produk' || $sheetName === 'exp') {
                continue;
            }

            // Handle Tumbler Sheet
            if ($sheetName === 'tumbler') {
                $this->info("Memproses Sheet Bonus Tumbler...");
                $totalBonusCount += $this->importTumblerSheet($sheet, $team);
                continue;
            }

            if (!isset($this->sheetDateMap[$sheetName])) {
                $this->warn("Sheet [{$sheetName}] dilewati (tidak dikenali sebagai sheet bulanan).");
                continue;
            }

            $sheetInfo = $this->sheetDateMap[$sheetName];
            $this->info("Memproses Sheet [{$sheetName}] ({$sheetInfo['year']}-" . str_pad($sheetInfo['month'], 2, '0', STR_PAD_LEFT) . ")...");

            $colMap = [];
            $adColMap = [];
            $rowNum = 0;

            foreach ($sheet->getRowIterator() as $row) {
                $rowNum++;
                $cells = $row->toArray();

                // Detect header from Row 2 and Row 3
                if ($rowNum === 2) {
                    $colMap = $this->detectHeaderColumns($cells);
                    $adColMap = $this->detectAdColumns($cells);
                    continue;
                }

                if ($rowNum === 3) {
                    // Refine orderan column from Row 3 if not found in Row 2
                    if (!isset($colMap['package_name'])) {
                        foreach ($cells as $idx => $val) {
                            if (is_string($val) && strtolower(trim($val)) === 'orderan') {
                                $colMap['package_name'] = $idx;
                                break;
                            }
                        }
                    }
                    continue;
                }

                // Process transaction row (row 4+)
                $rawOrderDate = $cells[$colMap['order_date'] ?? 1] ?? null;
                $packageName = trim((string)($cells[$colMap['package_name'] ?? 22] ?? ''));

                // Skip if date and package are completely empty
                if (empty($rawOrderDate) && empty($packageName)) {
                    continue;
                }

                $orderDate = $this->parseDate($rawOrderDate, $sheetInfo['year'], $sheetInfo['month']);
                if (!$orderDate) {
                    continue;
                }

                // Customer Data
                $customerName = trim((string)($cells[$colMap['customer_name'] ?? 15] ?? 'Customer ' . ($totalOrdersCount + 1)));
                $customerName = mb_substr($customerName, 0, 150);
                $rawPhone = (string)($cells[$colMap['customer_phone'] ?? 21] ?? '');
                $phone = $this->normalizePhone($rawPhone);
                if (empty($phone)) {
                    $phone = '62800' . str_pad($totalOrdersCount + 1, 7, '0', STR_PAD_LEFT);
                }

                $customer = Customer::firstOrCreate(
                    ['phone_normalized' => $phone],
                    [
                        'name' => $customerName ?: 'Customer',
                        'owned_by_team_id' => $team->id,
                        'city' => mb_substr(trim((string)($cells[$colMap['city'] ?? 18] ?? '')), 0, 100),
                        'province' => mb_substr(trim((string)($cells[$colMap['province'] ?? 19] ?? '')), 0, 100),
                    ]
                );
                $customer->increment('total_orders_count');

                // CS Matching
                $rawCsName = trim((string)($cells[$colMap['cs_name'] ?? 13] ?? ''));
                $csUser = $this->matchCsUser($rawCsName, $team);

                // Closing Type
                $closingType = strtoupper(trim((string)($cells[$colMap['closing_type'] ?? 23] ?? 'O')));
                if (!in_array($closingType, ['O', 'F', 'R', 'F_DB', 'R_DB'])) {
                    $closingType = str_starts_with($closingType, 'R') ? 'R' : (str_starts_with($closingType, 'F') ? 'F' : 'O');
                }

                // Bundle / Product
                $bundle = $this->matchBundle($packageName);
                $bundleTotalBox = $bundle ? (float)$bundle->total_box : 1.00;
                $defaultSelling = $bundle ? (float)$bundle->selling_price : 999000.00;
                $defaultCogs = $bundle ? (float)$bundle->cogs_price : 481000.00;

                // Revenue, HPP, Ongkir
                $rawOmset = $cells[$colMap['omset'] ?? 26] ?? null;
                $grossRevenue = $this->parseMoney($rawOmset, $defaultSelling);

                $rawTagihan = $cells[$colMap['cogs'] ?? 29] ?? null;
                $cogsTotal = $this->parseMoney($rawTagihan, $defaultCogs);

                $rawOngkir = $cells[$colMap['shipping_cost'] ?? 24] ?? null;
                $shippingCost = $this->parseMoney($rawOngkir, 0.00);

                $rawPromo = $cells[$colMap['promo_cost'] ?? 32] ?? null;
                $promoOtherCost = $this->parseMoney($rawPromo, 0.00);

                // Ekspedisi
                $rawCourier = trim((string)($cells[$colMap['courier'] ?? 25] ?? 'jne'));
                $courier = $this->matchCourier($rawCourier);

                // Pembayaran
                $rawPayment = strtoupper(trim((string)($cells[$colMap['payment_method'] ?? 28] ?? 'COD')));
                $paymentMethod = $this->matchPayment($rawPayment);

                // Status
                $rawStatus = strtolower(trim((string)($cells[$colMap['shipping_status'] ?? 3] ?? 'terkirim')));
                $shippingStatus = match ($rawStatus) {
                    'return' => 'return',
                    'bermasalah' => 'bermasalah',
                    'proses cair', 'proses_cair' => 'proses_cair',
                    'dalam proses', 'dalam_proses' => 'dalam_proses',
                    default => 'terkirim',
                };

                $trackingNumber = mb_substr(trim((string)($cells[$colMap['tracking_number'] ?? 14] ?? '')), 0, 100);
                if (str_starts_with($trackingNumber, '=')) {
                    $trackingNumber = '';
                }

                $shippingNotes = mb_substr(trim((string)($cells[$colMap['shipping_notes'] ?? 4] ?? '')), 0, 255);
                $leadSourceCode = mb_substr(trim((string)($cells[$colMap['lead_source'] ?? 20] ?? 'IKLAN')), 0, 100);

                // Financial Formulas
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

                $orderDateObj = Carbon::parse($orderDate);
                $orderNumber = strtoupper($team->code) . '-' . $orderDateObj->format('Ym') . '-' . str_pad($totalOrdersCount + 1, 4, '0', STR_PAD_LEFT);

                $order = Order::withoutGlobalScopes()->create([
                    'team_id' => $team->id,
                    'order_number' => $orderNumber,
                    'order_date' => $orderDate,
                    'customer_id' => $customer->id,
                    'cs_user_id' => $csUser->id,
                    'created_by_user_id' => $team->leader_user_id ?? $csUser->id,
                    'closing_type' => $closingType,
                    'lead_source_code' => trim((string)($cells[$colMap['lead_source'] ?? 20] ?? 'IKLAN')),
                    'courier_id' => $courier->id,
                    'tracking_number' => $trackingNumber ?: null,
                    'shipping_status' => $shippingStatus,
                    'shipping_notes' => $shippingNotes ?: null,
                    'payment_method_id' => $paymentMethod->id,
                    'gross_revenue' => $grossRevenue,
                    'cogs_total' => $cogsTotal,
                    'shipping_cost' => $shippingCost,
                    'payment_fee_amount' => $paymentFee,
                    'promo_other_cost' => $promoOtherCost,
                    'total_box' => $bundleTotalBox,
                    'gross_profit' => $grossProfit,
                    'pending_payout_amount' => $pendingPayout,
                    'reconciliation_status' => $shippingStatus === 'terkirim' ? 'matched' : 'unreconciled',
                ]);

                // Order Item
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $bundle?->eligible_bonus_product_id ?? 1,
                    'product_bundle_id' => $bundle?->id,
                    'item_label' => $packageName ?: ($bundle?->name ?? 'Paket Standard'),
                    'qty' => 1,
                    'box_qty' => $bundleTotalBox,
                    'unit_selling_price' => $grossRevenue,
                    'unit_cogs_price' => $cogsTotal,
                    'subtotal_revenue' => $grossRevenue,
                    'subtotal_cogs' => $cogsTotal,
                ]);

                // Checklist CRM
                OrderChecklist::create([
                    'order_id' => $order->id,
                    'resi_sent_at' => !empty($cells[$colMap['resi_sent'] ?? 6]) ? $orderDateObj : null,
                    'delivered_to_cust_at' => !empty($cells[$colMap['delivered_cust'] ?? 7]) ? $orderDateObj : null,
                    'delivered_in_app_at' => !empty($cells[$colMap['delivered_app'] ?? 8]) ? $orderDateObj : null,
                    'crm_order_at' => $closingType === 'O' ? $orderDateObj : null,
                    'crm_repeat_at' => in_array($closingType, ['R', 'R_DB'], true) ? $orderDateObj : null,
                    'crm_fu_at' => $closingType === 'F' ? $orderDateObj : null,
                    'crm_fu_db_at' => in_array($closingType, ['F_DB', 'R_DB'], true) ? $orderDateObj : null,
                    'fu_week_1_at' => !empty($cells[$colMap['fu_1'] ?? 9]) ? $orderDateObj : null,
                    'fu_week_2_at' => !empty($cells[$colMap['fu_2'] ?? 10]) ? $orderDateObj : null,
                    'fu_week_3_at' => !empty($cells[$colMap['fu_3'] ?? 11]) ? $orderDateObj : null,
                    'fu_week_4_at' => !empty($cells[$colMap['fu_4'] ?? 12]) ? $orderDateObj : null,
                ]);

                $totalOrdersCount++;
                $processedDates[$orderDate] = true;

                // Process Daily Ad Metrics on the right side of the row if present
                if (isset($adColMap['metric_date']) && isset($adColMap['ad_spend'])) {
                    $rawAdDate = $cells[$adColMap['metric_date']] ?? null;
                    $rawAdSpend = $cells[$adColMap['ad_spend']] ?? null;
                    $rawChats = $cells[$adColMap['total_chats'] ?? 0] ?? null;

                    if (!empty($rawAdSpend) && is_numeric($rawAdSpend) && (float)$rawAdSpend > 0) {
                        $adDate = $this->parseDate($rawAdDate, $sheetInfo['year'], $sheetInfo['month']);
                        if ($adDate) {
                            $totalSpendWithTax = (float)$rawAdSpend;
                            $spendBeforeTax = round($totalSpendWithTax / 1.01, 2);
                            $taxAmount = round($totalSpendWithTax - $spendBeforeTax, 2);
                            $totalChats = is_numeric($rawChats) ? (int)$rawChats : 0;
                            $costPerChat = $totalChats > 0 ? round($totalSpendWithTax / $totalChats, 2) : 0.00;

                            AdDailyMetric::withoutGlobalScopes()->updateOrCreate(
                                [
                                    'team_id' => $team->id,
                                    'metric_date' => $adDate,
                                    'campaign_name' => 'ALL',
                                ],
                                [
                                    'spend_before_tax' => $spendBeforeTax,
                                    'tax_percent' => 1.00,
                                    'tax_amount' => $taxAmount,
                                    'total_spend_with_tax' => $totalSpendWithTax,
                                    'total_chats' => $totalChats,
                                    'cost_per_chat' => $costPerChat,
                                    'verified_by_accounting_at' => now(),
                                ]
                            );
                            $totalAdMetricsCount++;
                            $processedDates[$adDate] = true;
                        }
                    }
                }
            }
        }

        $reader->close();

        // Rebuild Financial Snapshots for all processed dates
        $this->info("Menghitung ulang DailyFinancialSnapshot untuk " . count($processedDates) . " tanggal...");
        $bar = $this->output->createProgressBar(count($processedDates));
        foreach (array_keys($processedDates) as $date) {
            $rebuildSnapshot->execute($team->id, $date);
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();

        $this->info("==========================================");
        $this->info("MIGRASI DATA EXCEL SELESAI DENGAN SUKSES!");
        $this->info("Total Order Terimpor    : {$totalOrdersCount} transaksi");
        $this->info("Total Metrik Iklan Harian: {$totalAdMetricsCount} hari");
        $this->info("Total Bonus Tumbler     : {$totalBonusCount} entri");
        $this->info("Tim Target              : {$team->name} ({$team->code})");
        $this->info("==========================================");

        return 0;
    }

    protected function detectHeaderColumns(array $cells): array
    {
        $map = [];
        foreach ($cells as $idx => $val) {
            $h = strtolower(trim((string)$val));
            if ($h === 'tanggal order') $map['order_date'] = $idx;
            elseif ($h === 'status pengiriman') $map['shipping_status'] = $idx;
            elseif ($h === 'keterangan') $map['shipping_notes'] = $idx;
            elseif ($h === 'tanggal sampai') $map['delivered_date'] = $idx;
            elseif ($h === 'resi sudah dikirim') $map['resi_sent'] = $idx;
            elseif ($h === 'paket sampai di cust') $map['delivered_cust'] = $idx;
            elseif ($h === 'paket sudah sampai di apk') $map['delivered_app'] = $idx;
            elseif ($h === 'fu minggu 1') $map['fu_1'] = $idx;
            elseif ($h === 'fu minggu 2') $map['fu_2'] = $idx;
            elseif ($h === 'fu minggu 3') $map['fu_3'] = $idx;
            elseif ($h === 'fu minggu 4') $map['fu_4'] = $idx;
            elseif ($h === 'nama cs') $map['cs_name'] = $idx;
            elseif ($h === 'nama customer') $map['customer_name'] = $idx;
            elseif ($h === 'nomer telfon' || $h === 'no hp' || $h === 'telepon') $map['customer_phone'] = $idx;
            elseif ($h === 'nomor resi' || $h === 'no resi') $map['tracking_number'] = $idx;
            elseif ($h === 'alamat (kota/kab)') $map['city'] = $idx;
            elseif ($h === 'alamat (provinsi)') $map['province'] = $idx;
            elseif ($h === 'id') $map['lead_source'] = $idx;
            elseif (str_contains($h, 'closing') || str_contains($h, 'fu / onthespot')) $map['closing_type'] = $idx;
            elseif ($h === 'ongkir') $map['shipping_cost'] = $idx;
            elseif ($h === 'ekspedisi') $map['courier'] = $idx;
            elseif ($h === 'omset') $map['omset'] = $idx;
            elseif ($h === 'pembayaran') $map['payment_method'] = $idx;
            elseif ($h === 'tagihan') $map['cogs'] = $idx;
            elseif ($h === 'profit') $map['profit'] = $idx;
            elseif ($h === 'total box') $map['total_box'] = $idx;
            elseif (str_contains($h, 'promo') || str_contains($h, 'tagihan lain')) $map['promo_cost'] = $idx;
            elseif ($h === 'orderan' || $h === 'produk') $map['package_name'] = $idx;
        }
        return $map;
    }

    protected function detectAdColumns(array $cells): array
    {
        $map = [];
        foreach ($cells as $idx => $val) {
            $h = strtolower(trim((string)$val));
            if ($h === 'tanggal' && $idx >= 28) $map['metric_date'] = $idx;
            elseif (str_contains($h, 'iklan harian')) $map['ad_spend'] = $idx;
            elseif ($h === 'total chat') $map['total_chats'] = $idx;
        }
        return $map;
    }

    protected function parseDate(mixed $val, int $sheetYear, int $sheetMonth): ?string
    {
        if (empty($val)) return null;

        if ($val instanceof DateTimeInterface) {
            $day = (int)$val->format('d');
            // Fix month misalignment: use sheet year and month
            return sprintf('%04d-%02d-%02d', $sheetYear, $sheetMonth, min($day, 28));
        }

        $str = trim((string)$val);
        if (str_starts_with($str, '=')) {
            return null;
        }

        // Try standard Y-m-d
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $str, $m)) {
            $day = (int)$m[3];
            return sprintf('%04d-%02d-%02d', $sheetYear, $sheetMonth, min($day, 28));
        }

        // Try Indonesian formats: "1 Nove 2025", "01 Maret 2026", "1-Mar-2025"
        $monthPatterns = [
            'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5,
            'jun' => 6, 'jul' => 7, 'agu' => 8, 'sep' => 9, 'okt' => 10, 'nov' => 11, 'des' => 12
        ];

        if (preg_match('/(\d{1,2})\s+([a-zA-Z]+)\s+(\d{4})?/', $str, $m)) {
            $day = (int)$m[1];
            $monthStr = strtolower(substr($m[2], 0, 3));
            $month = $monthPatterns[$monthStr] ?? $sheetMonth;
            $year = !empty($m[3]) ? (int)$m[3] : $sheetYear;
            return sprintf('%04d-%02d-%02d', $year, $month, min($day, 28));
        }

        // Excel numeric serial
        if (is_numeric($val) && (float)$val > 40000 && (float)$val < 50000) {
            $unix = ((float)$val - 25569) * 86400;
            $day = (int)gmdate('d', (int)$unix);
            return sprintf('%04d-%02d-%02d', $sheetYear, $sheetMonth, min($day, 28));
        }

        return sprintf('%04d-%02d-01', $sheetYear, $sheetMonth);
    }

    protected function parseMoney(mixed $val, float $default = 0.00): float
    {
        if ($val === null || $val === '') return $default;
        if (is_numeric($val)) return (float)$val;
        $str = trim((string)$val);
        if (str_starts_with($str, '=')) return $default;
        $clean = preg_replace('/[^0-9]/', '', $str);
        return $clean !== '' ? (float)$clean : $default;
    }

    protected function normalizePhone(string $raw): string
    {
        $clean = preg_replace('/[^0-9]/', '', $raw);
        if (empty($clean)) return '';
        if (str_starts_with($clean, '0')) {
            $clean = '62' . substr($clean, 1);
        } elseif (!str_starts_with($clean, '62')) {
            $clean = '62' . $clean;
        }
        if (strlen($clean) > 20) {
            $clean = substr($clean, 0, 20);
        }
        return $clean;
    }

    protected function cacheMasterData(): void
    {
        foreach (User::all() as $u) {
            $this->csMap[strtolower(trim($u->name))] = $u;
            if (!empty($u->aliases_json)) {
                foreach ($u->aliases_json as $alias) {
                    $this->csMap[strtolower(trim($alias))] = $u;
                }
            }
        }

        foreach (ProductBundle::all() as $b) {
            $this->bundleMap[strtolower(trim($b->name))] = $b;
        }

        foreach (Courier::all() as $c) {
            $this->courierMap[strtolower(trim($c->code))] = $c;
        }

        foreach (PaymentMethod::all() as $p) {
            $this->paymentMap[strtoupper(trim($p->code))] = $p;
        }
    }

    protected function matchCsUser(string $name, Team $team): User
    {
        $key = strtolower(trim($name));
        if (isset($this->csMap[$key])) {
            return $this->csMap[$key];
        }

        // Fuzzy match
        foreach ($this->csMap as $alias => $user) {
            if (str_contains($key, $alias) || str_contains($alias, $key)) {
                return $user;
            }
        }

        return $team->leader ?? User::first();
    }

    protected function matchBundle(string $name): ?ProductBundle
    {
        $key = strtolower(trim($name));
        if (isset($this->bundleMap[$key])) {
            return $this->bundleMap[$key];
        }

        foreach ($this->bundleMap as $bName => $bundle) {
            if (str_contains($key, $bName) || str_contains($bName, $key)) {
                return $bundle;
            }
        }

        return ProductBundle::first();
    }

    protected function matchCourier(string $code): Courier
    {
        $key = strtolower(trim($code));
        if (str_contains($key, 'jne')) return $this->courierMap['jne'] ?? Courier::first();
        if (str_contains($key, 'j&t') || str_contains($key, 'jnt')) return $this->courierMap['jnt'] ?? Courier::first();
        if (str_contains($key, 'lion')) return $this->courierMap['lion'] ?? Courier::first();
        if (str_contains($key, 'spx')) return $this->courierMap['spx'] ?? Courier::first();
        if (str_contains($key, 'ninja')) return $this->courierMap['ninja'] ?? Courier::first();
        if (str_contains($key, 'sicepat')) return $this->courierMap['sicepat'] ?? Courier::first();
        return $this->courierMap['jne'] ?? Courier::first();
    }

    protected function matchPayment(string $code): PaymentMethod
    {
        $key = strtoupper(trim($code));
        if (str_contains($key, 'COD')) return $this->paymentMap['COD'] ?? PaymentMethod::first();
        if (str_contains($key, 'TF') || str_contains($key, 'TRANSFER')) return $this->paymentMap['TRANSFER'] ?? PaymentMethod::first();
        if (str_contains($key, 'CC')) return $this->paymentMap['CC'] ?? PaymentMethod::first();
        if (str_contains($key, 'TIKTOK')) return $this->paymentMap['TIKTOK'] ?? PaymentMethod::first();
        return $this->paymentMap['COD'] ?? PaymentMethod::first();
    }

    protected function importTumblerSheet($sheet, Team $team): int
    {
        $count = 0;
        $tumblerProduct = Product::where('sku', 'MERCH-TUMBLER')->first();
        if (!$tumblerProduct) return 0;

        $r = 0;
        foreach ($sheet->getRowIterator() as $row) {
            $r++;
            if ($r === 1) continue;
            $cells = $row->toArray();

            $custName = trim((string)($cells[0] ?? ''));
            if (empty($custName)) continue;

            $phone = $this->normalizePhone((string)($cells[1] ?? ''));
            $resi = trim((string)($cells[2] ?? ''));
            $extId = trim((string)($cells[3] ?? ''));
            $address = trim((string)($cells[5] ?? ''));

            $customer = Customer::firstOrCreate(
                ['phone_normalized' => $phone ?: '62800' . str_pad($count + 1, 7, '0', STR_PAD_LEFT)],
                ['name' => $custName, 'address_detail' => $address, 'owned_by_team_id' => $team->id]
            );

            BonusShipment::create([
                'team_id' => $team->id,
                'customer_id' => $customer->id,
                'product_id' => $tumblerProduct->id,
                'quantity' => 1,
                'tracking_number' => $resi ?: null,
                'external_ref_id' => $extId ?: null,
                'shipping_address' => $address ?: null,
                'status' => $resi ? 'shipped' : 'pending',
                'unit_cost' => 30000.00,
            ]);

            $count++;
        }

        return $count;
    }
}
