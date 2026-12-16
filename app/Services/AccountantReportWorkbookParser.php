<?php

namespace App\Services;

/**
 * Parses Report Akuntan .xlsx workbooks (such as Report Akuntan Aziz Terbaru.xlsx & contoh.xlsx)
 * into three cleanly separated portions:
 *  1. Product bundles & PV catalog (Produkv2 / Produk sheets)
 *  2. Monthly order transactions (columns A..X on each monthly sheet)
 *  3. Daily ad spend & incoming chats (columns Y..AC on each monthly sheet)
 */
class AccountantReportWorkbookParser
{
    public function __construct(
        protected XlsxWorkbookReader $reader
    ) {}

    /**
     * @param array<int, string>|null $selectedSheets Optional subset of transaction sheet names to parse.
     * @return array{
     *   sheets: array<int, array{name: string, type: string, orders_count: int, ad_metrics_count: int, products_count: int}>,
     *   products: array<int, array<string, mixed>>,
     *   orders: array<int, array<string, mixed>>,
     *   ad_metrics: array<int, array<string, mixed>>
     * }
     */
    public function parse(string $filePath, ?array $selectedSheets = null): array
    {
        $rawSheets = $this->reader->readWorkbook($filePath);

        $selectedLookup = null;
        if (is_array($selectedSheets) && ! empty($selectedSheets)) {
            $selectedLookup = array_fill_keys(array_map('trim', $selectedSheets), true);
        }

        $sheetSummaries = [];
        $productsByKey = [];
        $orders = [];
        $adMetrics = [];

        // Pass 1: parse product sheets first (Produkv2 prioritized over Produk for JD/ED COGS)
        $orderedSheets = $rawSheets;
        usort($orderedSheets, static function (array $a, array $b): int {
            $pa = strtolower($a['name']) === 'produkv2' ? 0 : (strtolower($a['name']) === 'produk' ? 1 : 2);
            $pb = strtolower($b['name']) === 'produkv2' ? 0 : (strtolower($b['name']) === 'produk' ? 1 : 2);

            return $pa <=> $pb;
        });

        $productCountBySheet = [];
        foreach ($orderedSheets as $sheet) {
            if (! $this->isProductSheet($sheet['name'], $sheet['rows'])) {
                continue;
            }
            $parsedProducts = $this->parseProductSheet($sheet['name'], $sheet['rows']);
            $productCountBySheet[$sheet['name']] = count($parsedProducts);

            foreach ($parsedProducts as $prod) {
                $key = $prod['normalized_key'];
                if (! isset($productsByKey[$key])) {
                    $productsByKey[$key] = $prod;
                } else {
                    // Fill missing PV or COGS from secondary sheet if primary was blank
                    if ($productsByKey[$key]['pv'] === null && $prod['pv'] !== null) {
                        $productsByKey[$key]['pv'] = $prod['pv'];
                    }
                    if ($productsByKey[$key]['entry_dealer_cogs'] <= 0 && $prod['entry_dealer_cogs'] > 0) {
                        $productsByKey[$key]['entry_dealer_cogs'] = $prod['entry_dealer_cogs'];
                    }
                    if ($productsByKey[$key]['junior_dealer_cogs'] <= 0 && $prod['junior_dealer_cogs'] > 0) {
                        $productsByKey[$key]['junior_dealer_cogs'] = $prod['junior_dealer_cogs'];
                    }
                }
            }
        }

        // Pass 2: iterate sheets in original workbook order to build summaries + extract orders & ad metrics
        foreach ($rawSheets as $sheet) {
            $name = $sheet['name'];
            $rows = $sheet['rows'];

            if ($this->isProductSheet($name, $rows)) {
                $sheetSummaries[] = [
                    'name' => $name,
                    'type' => 'products',
                    'orders_count' => 0,
                    'ad_metrics_count' => 0,
                    'products_count' => $productCountBySheet[$name] ?? 0,
                ];

                continue;
            }

            if ($this->isTransactionSheet($rows)) {
                $sheetOrders = $this->parseTransactionOrders($name, $rows);
                $sheetAds = $this->parseTransactionAdMetrics($name, $rows);

                $sheetSummaries[] = [
                    'name' => $name,
                    'type' => 'transactions',
                    'orders_count' => count($sheetOrders),
                    'ad_metrics_count' => count($sheetAds),
                    'products_count' => 0,
                ];

                if ($selectedLookup === null || isset($selectedLookup[$name])) {
                    array_push($orders, ...$sheetOrders);
                    array_push($adMetrics, ...$sheetAds);
                }

                continue;
            }

            $sheetSummaries[] = [
                'name' => $name,
                'type' => 'other',
                'orders_count' => 0,
                'ad_metrics_count' => 0,
                'products_count' => 0,
            ];
        }

        return [
            'sheets' => $sheetSummaries,
            'products' => array_values($productsByKey),
            'orders' => $orders,
            'ad_metrics' => $adMetrics,
        ];
    }

    public static function normalizeProductKey(string $name): string
    {
        $parts = array_filter(array_map(
            static fn (string $p): string => preg_replace('/\s+/', ' ', mb_strtolower(trim($p))) ?? '',
            explode('+', $name)
        ));
        sort($parts);

        return implode(' + ', $parts);
    }

    public static function normalizeClosingType(?string $raw): string
    {
        $clean = strtoupper(trim(preg_replace('/[\s\-_]+/', '_', (string) $raw) ?? ''));

        return match (true) {
            $clean === 'R_DB' || $clean === 'REPEAT_DB' => 'R_DB',
            $clean === 'F_DB' || $clean === 'FU_DB' || $clean === 'FOLLOWUP_DB' => 'F_DB',
            $clean === 'R' || $clean === 'REPEAT' => 'R',
            $clean === 'F' || $clean === 'FU' || $clean === 'FOLLOW_UP' || $clean === 'FOLLOWUP' => 'F',
            default => 'O',
        };
    }

    public static function normalizeShippingStatus(?string $raw): string
    {
        $lower = mb_strtolower(trim((string) $raw));

        return match (true) {
            str_contains($lower, 'terkirim') || str_contains($lower, 'selesai') => 'terkirim',
            str_contains($lower, 'return') || str_contains($lower, 'retur') => 'return',
            str_contains($lower, 'bermasalah') || str_contains($lower, 'pantau') || str_contains($lower, 'kendala') => 'bermasalah',
            str_contains($lower, 'cair') => 'proses_cair',
            default => 'dalam_proses',
        };
    }

    public static function normalizePaymentCode(?string $raw): string
    {
        $upper = strtoupper(trim((string) $raw));

        return match (true) {
            str_contains($upper, 'TRANSFER') || $upper === 'TF' || str_contains($upper, 'TRF') => 'TRANSFER',
            $upper === 'CC' || str_contains($upper, 'CREDIT') || str_contains($upper, 'KARTU') => 'CC',
            str_contains($upper, 'TIKTOK') => 'TIKTOK',
            default => 'COD',
        };
    }

    public static function normalizeTrackingNumber(?string $raw): ?string
    {
        $clean = XlsxWorkbookReader::cleanIdentifierString($raw);
        if ($clean === '' || $clean === '0' || $clean === '-') {
            return null;
        }

        return substr($clean, 0, 100);
    }

    public static function parseTruthyFlag(?string $raw): bool
    {
        $lower = mb_strtolower(trim((string) $raw));

        return in_array($lower, ['1', 'true', 'yes', 'ya', 'sudah', 'cair', 'matched', 'v', '✓'], true);
    }

    /**
     * @param array<int, array<string, string>> $rows
     */
    protected function isProductSheet(string $sheetName, array $rows): bool
    {
        $lowerName = mb_strtolower(trim($sheetName));
        if (in_array($lowerName, ['produkv2', 'produk', 'master produk', 'katalog'], true)) {
            return true;
        }

        $row1 = array_map(static fn (string $v): string => mb_strtolower(trim($v)), $rows[1] ?? []);
        $joined = implode(' | ', $row1);

        return (str_contains($joined, 'nama produk') || str_contains($joined, 'nama barang'))
            && str_contains($joined, 'omset')
            && ! str_contains($joined, 'tanggal order');
    }

    /**
     * @param array<int, array<string, string>> $rows
     */
    protected function detectTransactionHeaderRow(array $rows): ?int
    {
        foreach ([1, 2, 3, 4] as $rNum) {
            if (! isset($rows[$rNum])) {
                continue;
            }
            $joined = mb_strtolower(implode(' | ', $rows[$rNum]));
            if (str_contains($joined, 'tanggal order') && (str_contains($joined, 'nama customer') || str_contains($joined, 'nomer telfon') || str_contains($joined, 'nomor telfon'))) {
                return $rNum;
            }
        }

        return null;
    }

    /**
     * @param array<int, array<string, string>> $rows
     */
    protected function isTransactionSheet(array $rows): bool
    {
        return $this->detectTransactionHeaderRow($rows) !== null;
    }

    /**
     * @param array<int, array<string, string>> $rows
     * @return array<int, array<string, mixed>>
     */
    protected function parseProductSheet(string $sheetName, array $rows): array
    {
        $row1 = $rows[1] ?? [];
        $colName = 'A';
        $colOmset = 'B';
        $colBox = 'C';
        $colPv = 'D';
        $colJd = null;
        $colEd = null;
        $colTagihan = null;

        foreach ($row1 as $col => $headerRaw) {
            $h = mb_strtolower(trim($headerRaw));
            if (str_contains($h, 'nama produk') || str_contains($h, 'nama barang')) {
                $colName = $col;
            } elseif (str_contains($h, 'omset')) {
                $colOmset = $col;
            } elseif (str_contains($h, 'total box') || $h === 'box') {
                $colBox = $col;
            } elseif ($h === 'pv') {
                $colPv = $col;
            } elseif (str_contains($h, 'junior dealer')) {
                $colJd = $col;
            } elseif (str_contains($h, 'entry dealer')) {
                $colEd = $col;
            } elseif (str_contains($h, 'tagihan')) {
                $colTagihan = $col;
            }
        }

        $items = [];
        foreach ($rows as $rowNum => $cells) {
            if ($rowNum <= 1) {
                continue;
            }

            $rawName = trim((string) ($cells[$colName] ?? ''));
            if ($rawName === '' || stripos($rawName, 'effective date') !== false || stripos($rawName, 'nama ') === 0) {
                continue;
            }

            $omset = round(XlsxWorkbookReader::parseExcelNumber($cells[$colOmset] ?? null), 2);
            if ($omset <= 0) {
                continue;
            }

            $box = round(XlsxWorkbookReader::parseExcelNumber($cells[$colBox] ?? null), 2);
            $pvRaw = isset($cells[$colPv]) && trim($cells[$colPv]) !== '' ? XlsxWorkbookReader::parseExcelNumber($cells[$colPv]) : null;
            $pv = ($pvRaw !== null && $pvRaw > 0) ? (int) round($pvRaw) : null;

            $jdCogs = $colJd !== null ? round(XlsxWorkbookReader::parseExcelNumber($cells[$colJd] ?? null), 2) : 0.0;
            $edCogs = $colEd !== null ? round(XlsxWorkbookReader::parseExcelNumber($cells[$colEd] ?? null), 2) : 0.0;
            $tagihan = $colTagihan !== null ? round(XlsxWorkbookReader::parseExcelNumber($cells[$colTagihan] ?? null), 2) : 0.0;

            if ($edCogs <= 0 && $tagihan > 0) {
                $edCogs = $tagihan;
            }
            if ($jdCogs <= 0 && $edCogs > 0) {
                $jdCogs = $edCogs;
            }
            if ($edCogs <= 0 && $jdCogs > 0) {
                $edCogs = $jdCogs;
            }

            $cleanName = preg_replace('/\s+/', ' ', $rawName) ?? $rawName;
            $normKey = self::normalizeProductKey($cleanName);
            if ($normKey === '') {
                continue;
            }

            $items[] = [
                'name' => $cleanName,
                'normalized_key' => $normKey,
                'selling_price' => $omset,
                'total_box' => $box > 0 ? $box : 1.0,
                'pv' => $pv,
                'junior_dealer_cogs' => $jdCogs,
                'entry_dealer_cogs' => $edCogs,
                'source_sheet' => $sheetName,
                'excel_row' => $rowNum,
            ];
        }

        return $items;
    }

    /**
     * @param array<int, array<string, string>> $rows
     * @return array<int, array<string, mixed>>
     */
    protected function parseTransactionOrders(string $sheetName, array $rows): array
    {
        $cols = $this->resolveOrderColumns($rows);
        $dataStartRow = $cols['data_start_row'];
        $orders = [];

        foreach ($rows as $rowNum => $cells) {
            if ($rowNum < $dataStartRow) {
                continue;
            }

            $orderDate = XlsxWorkbookReader::parseExcelDate($cells[$cols['order_date']] ?? null);
            $customerName = trim((string) ($cells[$cols['customer_name']] ?? ''));
            $rawPhoneCell = trim((string) ($cells[$cols['phone']] ?? ''));
            $productName = trim(preg_replace('/\s+/', ' ', (string) ($cells[$cols['product_name']] ?? '')) ?? '');

            // Skip blank template rows (sheets often contain 1,000 pre-formatted formula rows)
            if ($orderDate === null || ($customerName === '' && $rawPhoneCell === '' && $productName === '')) {
                continue;
            }

            [$primaryPhone, $secondaryPhone] = $this->splitPhoneNumbers($rawPhoneCell);

            $rawAge = XlsxWorkbookReader::cleanIdentifierString($cells[$cols['age']] ?? null);
            $age = ($rawAge !== '' && is_numeric($rawAge) && (int) $rawAge >= 1 && (int) $rawAge <= 120)
                ? (int) $rawAge
                : null;

            $provinceRaw = trim((string) ($cells[$cols['province']] ?? ''));
            $province = ($provinceRaw !== '' && $provinceRaw !== '-') ? $provinceRaw : null;
            $cityRaw = $cols['city'] !== null ? trim((string) ($cells[$cols['city']] ?? '')) : '';
            $city = ($cityRaw !== '' && $cityRaw !== '-') ? $cityRaw : null;
            $subdistrictRaw = $cols['subdistrict'] !== null ? trim((string) ($cells[$cols['subdistrict']] ?? '')) : '';
            $subdistrict = ($subdistrictRaw !== '' && $subdistrictRaw !== '-') ? $subdistrictRaw : null;

            $leadId = XlsxWorkbookReader::cleanIdentifierString($cells[$cols['lead_id']] ?? null);
            $trackingNumber = self::normalizeTrackingNumber($cells[$cols['tracking_number']] ?? null);
            $shippingStatusRaw = trim((string) ($cells[$cols['shipping_status']] ?? ''));
            $shippingStatus = self::normalizeShippingStatus($shippingStatusRaw);
            $shippingNotes = str_contains(mb_strtolower($shippingStatusRaw), 'pantau')
                ? 'Pantau Pengiriman (Import Excel)'
                : null;
            $closingType = self::normalizeClosingType($cells[$cols['closing_type']] ?? null);
            $csName = trim((string) ($cells[$cols['cs_name']] ?? ''));
            $shippingCost = max(0.0, round(XlsxWorkbookReader::parseExcelNumber($cells[$cols['shipping_cost']] ?? null), 2));
            $courier = trim((string) ($cells[$cols['courier']] ?? '')) ?: 'JNE';
            $paymentCode = self::normalizePaymentCode($cells[$cols['payment']] ?? null);
            $promoOtherCost = max(0.0, round(XlsxWorkbookReader::parseExcelNumber($cells[$cols['promo_other_cost']] ?? null), 2));

            $excelOmset = max(0.0, round(XlsxWorkbookReader::parseExcelNumber($cells[$cols['omset']] ?? null), 2));
            $excelCogs = max(0.0, round(XlsxWorkbookReader::parseExcelNumber($cells[$cols['tagihan']] ?? null), 2));
            $excelBox = max(0.0, round(XlsxWorkbookReader::parseExcelNumber($cells[$cols['total_box']] ?? null), 2));
            $excelPv = (int) round(max(0.0, XlsxWorkbookReader::parseExcelNumber($cells[$cols['pv']] ?? null)));

            $isTransferred = self::parseTruthyFlag($cells[$cols['transferred_flag']] ?? null);
            $isCodMatched = self::parseTruthyFlag($cells[$cols['cod_dana_flag']] ?? null);

            $orders[] = [
                'sheet' => $sheetName,
                'excel_row' => $rowNum,
                'row_no' => (int) round(XlsxWorkbookReader::parseExcelNumber($cells['A'] ?? $rowNum)),
                'order_date' => $orderDate,
                'is_transferred' => $isTransferred,
                'shipping_status' => $shippingStatus,
                'shipping_notes' => $shippingNotes,
                'is_cod_matched' => $isCodMatched,
                'tracking_number' => $trackingNumber,
                'customer_name' => $customerName !== '' ? $customerName : 'Customer',
                'customer_age' => $age,
                'customer_province' => $province,
                'customer_city' => $city,
                'customer_subdistrict' => $subdistrict,
                'lead_id' => $leadId !== '' ? $leadId : 'META-ADS',
                'customer_phone' => $primaryPhone,
                'secondary_phone' => $secondaryPhone,
                'product_name' => $productName,
                'product_normalized_key' => self::normalizeProductKey($productName),
                'closing_type' => $closingType,
                'cs_name' => $csName,
                'shipping_cost' => $shippingCost,
                'courier' => $courier,
                'payment' => $paymentCode,
                'promo_other_cost' => $promoOtherCost,
                'excel_omset' => $excelOmset,
                'excel_cogs' => $excelCogs,
                'excel_box' => $excelBox,
                'excel_pv' => $excelPv,
            ];
        }

        return $orders;
    }

    /**
     * @param array<int, array<string, string>> $rows
     * @return array<int, array<string, mixed>>
     */
    protected function parseTransactionAdMetrics(string $sheetName, array $rows): array
    {
        $headerRow = $this->detectTransactionHeaderRow($rows) ?? 1;
        $subHeaderRow = $headerRow + 1;
        $headerCells = $rows[$headerRow] ?? [];
        $subCells = $rows[$subHeaderRow] ?? [];

        $hasSubHeader = isset($subCells['L']) || isset($subCells['S']) || isset($subCells['W']) || isset($subCells['Y']) || isset($subCells['AC']) || isset($subCells['AI']);
        $dataStartRow = $hasSubHeader ? ($headerRow + 2) : ($headerRow + 1);

        $colDate = null;
        $colTotalIklan = null;
        $colTotalChat = null;
        $colPpnDirect = null;

        // Scan right-side columns dynamically (works whether ads start at Y or AI or elsewhere)
        foreach ($headerCells as $col => $headerRaw) {
            $colIdx = XlsxWorkbookReader::columnLettersToIndex($col);
            if ($colIdx < 20) {
                continue;
            }
            $h = mb_strtolower(trim($headerRaw));
            $sub = mb_strtolower(trim((string) ($subCells[$col] ?? '')));

            if ($colDate === null && $h === 'tanggal' && ($sub === 'total' || $colIdx >= 25)) {
                $colDate = $col;

                continue;
            }
            if ($colDate === null) {
                continue;
            }

            if ($colTotalIklan === null && str_contains($h, 'total iklan')) {
                $colTotalIklan = $col;
            } elseif ($colPpnDirect === null && (str_contains($h, 'iklan harian') || str_contains($h, '+ ppn'))) {
                $colPpnDirect = $col;
            } elseif ($colTotalChat === null && str_contains($h, 'total chat')) {
                $colTotalChat = $col;
            }
        }

        if ($colDate === null) {
            return [];
        }

        $dateIdx = XlsxWorkbookReader::columnLettersToIndex($colDate);
        $spendCols = [];
        $accountLabels = [];
        $includesTaxAlready = false;

        if ($colTotalIklan !== null) {
            $endSpendIdx = XlsxWorkbookReader::columnLettersToIndex($colTotalIklan) - 1;
            for ($i = $dateIdx + 1; $i <= $endSpendIdx; $i++) {
                $colLet = XlsxWorkbookReader::indexToColumnLetters($i);
                $spendCols[] = $colLet;
                $lbl = trim((string) ($headerCells[$colLet] ?? ''));
                if ($lbl !== '') {
                    $accountLabels[] = ucwords(mb_strtolower($lbl));
                }
            }
        } elseif ($colPpnDirect !== null) {
            $spendCols[] = $colPpnDirect;
            $lbl = trim((string) ($headerCells[$colPpnDirect] ?? ''));
            if ($lbl !== '') {
                $accountLabels[] = ucwords(mb_strtolower($lbl));
            }
            $includesTaxAlready = str_contains(mb_strtolower($lbl), 'ppn');
        }

        if (empty($spendCols)) {
            $spendCols = [XlsxWorkbookReader::indexToColumnLetters($dateIdx + 1)];
        }
        $colTotalChat ??= XlsxWorkbookReader::indexToColumnLetters($dateIdx + ($colTotalIklan !== null ? 4 : 2));
        $accountLabel = ! empty($accountLabels) ? implode(' + ', $accountLabels) : 'Meta Ads';

        $ads = [];
        foreach ($rows as $rowNum => $cells) {
            if ($rowNum < $dataStartRow) {
                continue;
            }

            $rawDate = trim((string) ($cells[$colDate] ?? ''));
            if ($rawDate === '' || strtoupper($rawDate) === 'TOTAL') {
                continue;
            }

            $metricDate = XlsxWorkbookReader::parseExcelDate($rawDate);
            if ($metricDate === null) {
                continue;
            }

            $spendSum = 0.0;
            foreach ($spendCols as $sCol) {
                $spendSum += max(0.0, XlsxWorkbookReader::parseExcelNumber($cells[$sCol] ?? null));
            }
            $spendSum = round($spendSum, 2);
            $totalChats = (int) round(max(0.0, XlsxWorkbookReader::parseExcelNumber($cells[$colTotalChat] ?? null)));

            if ($spendSum <= 0 && $totalChats <= 0) {
                continue;
            }

            if ($includesTaxAlready) {
                $taxPercent = 1.00;
                $totalSpendWithTax = $spendSum;
                $spendBeforeTax = round($totalSpendWithTax / 1.01, 2);
                $taxAmount = round($totalSpendWithTax - $spendBeforeTax, 2);
            } else {
                $spendBeforeTax = $spendSum;
                $totalIklanCell = $colTotalIklan !== null
                    ? max(0.0, round(XlsxWorkbookReader::parseExcelNumber($cells[$colTotalIklan] ?? null), 2))
                    : 0.0;

                $taxPercent = 1.00;
                if ($spendBeforeTax > 0 && $totalIklanCell >= $spendBeforeTax) {
                    $derivedTax = round((($totalIklanCell - $spendBeforeTax) / $spendBeforeTax) * 100, 2);
                    if ($derivedTax >= 0 && $derivedTax <= 25) {
                        $taxPercent = $derivedTax;
                    }
                }

                $taxAmount = round($spendBeforeTax * ($taxPercent / 100), 2);
                $totalSpendWithTax = round($spendBeforeTax + $taxAmount, 2);
            }

            $costPerChat = $totalChats > 0 ? round($totalSpendWithTax / $totalChats, 2) : 0.00;

            $ads[] = [
                'sheet' => $sheetName,
                'excel_row' => $rowNum,
                'metric_date' => $metricDate,
                'account_label' => substr($accountLabel, 0, 120),
                'spend_before_tax' => $spendBeforeTax,
                'tax_percent' => $taxPercent,
                'tax_amount' => $taxAmount,
                'total_spend_with_tax' => $totalSpendWithTax,
                'total_chats' => $totalChats,
                'cost_per_chat' => $costPerChat,
            ];
        }

        return $ads;
    }

    /**
     * @param array<int, array<string, string>> $rows
     * @return array<string, mixed>
     */
    protected function resolveOrderColumns(array $rows): array
    {
        $headerRow = $this->detectTransactionHeaderRow($rows) ?? 1;
        $subHeaderRow = $headerRow + 1;
        $headerCells = $rows[$headerRow] ?? [];
        $subCells = $rows[$subHeaderRow] ?? [];

        // Detect right-side "Tanggal" ad spend boundary so multi-letter order columns (AA, AB, AD...) still map accurately
        $adsBoundaryColIdx = 999;
        foreach ($headerCells as $col => $rawLabel) {
            $idx = XlsxWorkbookReader::columnLettersToIndex($col);
            $h = mb_strtolower(trim($rawLabel));
            $sub = mb_strtolower(trim((string) ($subCells[$col] ?? '')));
            if ($idx >= 20 && $h === 'tanggal' && ($sub === 'total' || $idx >= 25)) {
                $adsBoundaryColIdx = $idx;
                break;
            }
        }

        $hasSubHeader = isset($subCells['L']) || isset($subCells['S']) || isset($subCells['W']) || isset($subCells['AC']) || isset($subCells['Y']) || isset($subCells['AI']);
        $map = [
            'order_date' => 'B',
            'transferred_flag' => 'C',
            'shipping_status' => 'D',
            'cod_dana_flag' => 'E',
            'tracking_number' => 'F',
            'customer_name' => 'G',
            'age' => 'H',
            'subdistrict' => null,
            'city' => null,
            'province' => 'I',
            'lead_id' => 'J',
            'phone' => 'K',
            'product_name' => 'L',
            'closing_type' => 'M',
            'cs_name' => 'N',
            'shipping_cost' => 'O',
            'courier' => 'P',
            'omset' => 'Q',
            'payment' => 'S',
            'tagihan' => 'T',
            'total_box' => 'V',
            'promo_other_cost' => 'W',
            'pv' => 'X',
            'data_start_row' => $hasSubHeader ? ($headerRow + 2) : ($headerRow + 1),
        ];

        $headerRows = [$headerCells, $subCells];
        foreach ($headerRows as $cells) {
            foreach ($cells as $col => $rawLabel) {
                $idx = XlsxWorkbookReader::columnLettersToIndex($col);
                if ($idx >= $adsBoundaryColIdx) {
                    continue;
                }

                $h = mb_strtolower(trim(preg_replace('/\s+/', ' ', $rawLabel) ?? $rawLabel));
                if ($h === '' || $h === 'total' || $h === 'biaya cod/cc') {
                    continue;
                }

                if (str_contains($h, 'tanggal order')) {
                    $map['order_date'] = $col;
                } elseif (str_contains($h, 'sudah di tf')) {
                    $map['transferred_flag'] = $col;
                } elseif (str_contains($h, 'status pengiriman')) {
                    $map['shipping_status'] = $col;
                } elseif ($h === 'dana') {
                    $map['cod_dana_flag'] = $col;
                } elseif ($h === 'nomor resi' || $h === 'no resi' || $h === 'resi') {
                    $map['tracking_number'] = $col;
                } elseif (str_contains($h, 'nama customer')) {
                    $map['customer_name'] = $col;
                } elseif ($h === 'usia') {
                    $map['age'] = $col;
                } elseif (str_contains($h, 'kecamatan')) {
                    $map['subdistrict'] = $col;
                } elseif (str_contains($h, 'kota/kab') || str_contains($h, 'kabupaten')) {
                    $map['city'] = $col;
                } elseif (str_contains($h, 'provinsi')) {
                    $map['province'] = $col;
                } elseif ($h === 'id') {
                    $map['lead_id'] = $col;
                } elseif (str_contains($h, 'telfon') || str_contains($h, 'telepon') || str_contains($h, 'no hp')) {
                    $map['phone'] = $col;
                } elseif ($h === 'orderan' || str_contains($h, 'pesanan')) {
                    $map['product_name'] = $col;
                } elseif (str_contains($h, 'onthespot') || str_contains($h, 'repeat')) {
                    $map['closing_type'] = $col;
                } elseif ($h === 'cs' || $h === 'nama cs') {
                    $map['cs_name'] = $col;
                } elseif ($h === 'ongkir') {
                    $map['shipping_cost'] = $col;
                } elseif (str_contains($h, 'ekspedisi') || str_contains($h, 'kurir')) {
                    $map['courier'] = $col;
                } elseif ($h === 'omset') {
                    $map['omset'] = $col;
                } elseif (str_contains($h, 'cod/tf') || str_contains($h, 'metode')) {
                    $map['payment'] = $col;
                } elseif ($h === 'tagihan') {
                    $map['tagihan'] = $col;
                } elseif (str_contains($h, 'total box')) {
                    $map['total_box'] = $col;
                } elseif (str_contains($h, 'tagihan lain') || str_contains($h, 'promo')) {
                    $map['promo_other_cost'] = $col;
                } elseif ($h === 'pv') {
                    $map['pv'] = $col;
                }
            }
        }

        return $map;
    }

    /**
     * @return array{0: string, 1: string|null}
     */
    protected function splitPhoneNumbers(string $raw): array
    {
        $clean = trim($raw);
        if ($clean === '' || $clean === '-') {
            return ['', null];
        }

        $parts = preg_split('/[\/,;\n]+/', $clean) ?: [$clean];
        $filtered = array_values(array_filter(array_map('trim', $parts), static fn (string $p): bool => $p !== '' && $p !== '-'));

        return [
            $filtered[0] ?? '',
            $filtered[1] ?? null,
        ];
    }
}
