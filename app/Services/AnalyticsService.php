<?php

namespace App\Services;

use App\Concerns\TeamScope;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Aggregates product sales, repeat/return behavior, and customer geographic distribution.
 */
class AnalyticsService
{
    /**
     * Request-local string normalization memoization (cleared per report call).
     *
     * @var array<string, string>
     */
    private array $localProvinceMemo = [];

    /**
     * @var array<string, string>
     */
    private array $localGenericRegionMemo = [];
    /**
     * Canonical mapping for common Indonesian province abbreviations and variants.
     *
     * @var array<string, string>
     */
    private const PROVINCE_ALIASES = [
        'nad' => 'Aceh',
        'aceh' => 'Aceh',
        'sumut' => 'Sumatera Utara',
        'sumatra utara' => 'Sumatera Utara',
        'sumatera utara' => 'Sumatera Utara',
        'sumbar' => 'Sumatera Barat',
        'sumatra barat' => 'Sumatera Barat',
        'sumatera barat' => 'Sumatera Barat',
        'riau' => 'Riau',
        'kepri' => 'Kepulauan Riau',
        'kep riau' => 'Kepulauan Riau',
        'kepulauan riau' => 'Kepulauan Riau',
        'jambi' => 'Jambi',
        'sumsel' => 'Sumatera Selatan',
        'sumatra selatan' => 'Sumatera Selatan',
        'sumatera selatan' => 'Sumatera Selatan',
        'babel' => 'Kepulauan Bangka Belitung',
        'bangka belitung' => 'Kepulauan Bangka Belitung',
        'kep bangka belitung' => 'Kepulauan Bangka Belitung',
        'kepulauan bangka belitung' => 'Kepulauan Bangka Belitung',
        'bengkulu' => 'Bengkulu',
        'lampung' => 'Lampung',
        'dki' => 'DKI Jakarta',
        'dki jakarta' => 'DKI Jakarta',
        'jakarta' => 'DKI Jakarta',
        'jakarta pusat' => 'DKI Jakarta',
        'jakarta barat' => 'DKI Jakarta',
        'jakarta timur' => 'DKI Jakarta',
        'jakarta selatan' => 'DKI Jakarta',
        'jakarta utara' => 'DKI Jakarta',
        'jabar' => 'Jawa Barat',
        'jawa barat' => 'Jawa Barat',
        'jawabarat' => 'Jawa Barat',
        'banten' => 'Banten',
        'jateng' => 'Jawa Tengah',
        'jawa tengah' => 'Jawa Tengah',
        'jawatengah' => 'Jawa Tengah',
        'diy' => 'DI Yogyakarta',
        'di yogyakarta' => 'DI Yogyakarta',
        'daerah istimewa yogyakarta' => 'DI Yogyakarta',
        'yogyakarta' => 'DI Yogyakarta',
        'jogja' => 'DI Yogyakarta',
        'jatim' => 'Jawa Timur',
        'jawa timur' => 'Jawa Timur',
        'jawatimur' => 'Jawa Timur',
        'bali' => 'Bali',
        'ntb' => 'Nusa Tenggara Barat',
        'nusa tenggara barat' => 'Nusa Tenggara Barat',
        'ntt' => 'Nusa Tenggara Timur',
        'nusa tenggara timur' => 'Nusa Tenggara Timur',
        'kalbar' => 'Kalimantan Barat',
        'kalimantan barat' => 'Kalimantan Barat',
        'kalteng' => 'Kalimantan Tengah',
        'kalimantan tengah' => 'Kalimantan Tengah',
        'kalsel' => 'Kalimantan Selatan',
        'kalimantan selatan' => 'Kalimantan Selatan',
        'kaltim' => 'Kalimantan Timur',
        'kalimantan timur' => 'Kalimantan Timur',
        'kaltara' => 'Kalimantan Utara',
        'kalimantan utara' => 'Kalimantan Utara',
        'sulut' => 'Sulawesi Utara',
        'sulawesi utara' => 'Sulawesi Utara',
        'sulteng' => 'Sulawesi Tengah',
        'sulawesi tengah' => 'Sulawesi Tengah',
        'sulsel' => 'Sulawesi Selatan',
        'sulawesi selatan' => 'Sulawesi Selatan',
        'sultra' => 'Sulawesi Tenggara',
        'sulawesi tenggara' => 'Sulawesi Tenggara',
        'gorontalo' => 'Gorontalo',
        'sulbar' => 'Sulawesi Barat',
        'sulawesi barat' => 'Sulawesi Barat',
        'maluku' => 'Maluku',
        'malut' => 'Maluku Utara',
        'maluku utara' => 'Maluku Utara',
        'papua' => 'Papua',
        'papua barat' => 'Papua Barat',
        'papua barat daya' => 'Papua Barat Daya',
        'papua tengah' => 'Papua Tengah',
        'papua pegunungan' => 'Papua Pegunungan',
        'papua selatan' => 'Papua Selatan',
    ];

    /**
     * Build consolidated product and geographic order analytics for the requested filters.
     *
     * @return array<string, mixed>
     */
    public function getProductsAndRegionsReport(
        ?int $teamId,
        string $startDate,
        string $endDate,
        ?int $advertiserId = null,
        ?int $csId = null,
        ?string $closingType = null
    ): array {
        if ($teamId === -1) {
            return $this->emptyReport();
        }

        $query = $this->buildScopedOrderQuery($teamId, $startDate, $endDate, $advertiserId, $csId, $closingType);

        $orders = new Collection();
        $totalOrders = 0;
        $totalBoxSum = 0.0;
        $deliveredBoxSum = 0.0;
        $inProcessBoxSum = 0.0;
        $returnBoxSum = 0.0;
        $totalPvSum = 0;
        $deliveredPvSum = 0;
        $inProcessPvSum = 0;
        $returnPvSum = 0;
        $grossRevenueSum = 0.0;
        $grossProfitSum = 0.0;
        $returnOrders = 0;
        $repeatOrders = 0;
        $followupOrders = 0;
        $newOrders = 0;
        $filledProvinceOrders = 0;
        $newBoxSum = 0.0;
        $followupBoxSum = 0.0;
        $repeatBoxSum = 0.0;
        $filledProvinceBoxSum = 0.0;

        $query->chunkById(500, function (Collection $chunk) use (
            &$orders,
            &$totalOrders,
            &$totalBoxSum,
            &$deliveredBoxSum,
            &$inProcessBoxSum,
            &$returnBoxSum,
            &$totalPvSum,
            &$deliveredPvSum,
            &$inProcessPvSum,
            &$returnPvSum,
            &$grossRevenueSum,
            &$grossProfitSum,
            &$returnOrders,
            &$repeatOrders,
            &$followupOrders,
            &$newOrders,
            &$filledProvinceOrders,
            &$newBoxSum,
            &$followupBoxSum,
            &$repeatBoxSum,
            &$filledProvinceBoxSum
        ) {
            foreach ($chunk as $order) {
                $orders->push($order);
                $totalOrders++;
                $orderBox = (float) $order->total_box;
                $grossProfitSum += (float) $order->gross_profit;

                if ($order->shipping_status === 'return') {
                    $returnOrders++;
                    $returnBoxSum += $orderBox;
                    $returnPvSum += (int) $order->total_pv;
                } else {
                    $totalBoxSum += $orderBox;
                    $totalPvSum += (int) $order->total_pv;
                    $grossRevenueSum += (float) $order->gross_revenue;
                    if ($order->shipping_status === 'terkirim') {
                        $deliveredBoxSum += $orderBox;
                        $deliveredPvSum += (int) $order->total_pv;
                    } else {
                        $inProcessBoxSum += $orderBox;
                        $inProcessPvSum += (int) $order->total_pv;
                    }
                }

                if ($order->closing_type === 'O') {
                    $newOrders++;
                    $newBoxSum += $orderBox;
                } elseif (in_array($order->closing_type, ['F', 'F_DB'], true)) {
                    $followupOrders++;
                    $followupBoxSum += $orderBox;
                } elseif (in_array($order->closing_type, ['R', 'R_DB'], true)) {
                    $repeatOrders++;
                    $repeatBoxSum += $orderBox;
                }

                if (trim((string) ($order->customer?->province ?? '')) !== '') {
                    $filledProvinceOrders++;
                    $filledProvinceBoxSum += $orderBox;
                }
            }
        });

        $this->localProvinceMemo = [];
        $this->localGenericRegionMemo = [];

        $products = $this->aggregateProducts($orders);
        $regionsByProvince = $this->aggregateRegions($orders, 'province');
        $regionsByCity = $this->aggregateRegions($orders, 'city');
        $regionsBySubdistrict = $this->aggregateRegions($orders, 'subdistrict');

        $allBoxSum = round($totalBoxSum + $returnBoxSum, 2);
        $topProduct = $products[0] ?? null;
        $topRepeatProduct = collect($products)
            ->sort(fn ($a, $b) => ($b['closing_box_R'] <=> $a['closing_box_R'])
                ?: ($b['closing_R'] <=> $a['closing_R'])
                ?: ($b['gross_revenue'] <=> $a['gross_revenue']))
            ->first();
        $highestReturnProduct = collect($products)
            ->filter(fn ($p) => $p['return_box'] > 0 || $p['return_orders'] > 0)
            ->sort(fn ($a, $b) => ($b['return_box'] <=> $a['return_box'])
                ?: ($b['return_orders'] <=> $a['return_orders']))
            ->first();
        $topProvince = collect($regionsByProvince)->first(fn ($r) => !$r['is_missing']) ?? ($regionsByProvince[0] ?? null);

        // Release temporary collections & caches immediately for Octane worker memory hygiene
        $this->localProvinceMemo = [];
        $this->localGenericRegionMemo = [];
        unset($orders);

        return [
            'summary' => [
                'total_orders' => $totalOrders,
                'total_box' => round($totalBoxSum, 2),
                'all_box' => $allBoxSum,
                'delivered_box' => round($deliveredBoxSum, 2),
                'in_process_box' => round($inProcessBoxSum, 2),
                'return_box' => round($returnBoxSum, 2),
                'total_pv' => $totalPvSum,
                'delivered_pv' => $deliveredPvSum,
                'in_process_pv' => $inProcessPvSum,
                'return_pv' => $returnPvSum,
                'gross_revenue' => round($grossRevenueSum, 2),
                'gross_profit' => round($grossProfitSum, 2),
                'new_orders' => $newOrders,
                'followup_orders' => $followupOrders,
                'repeat_orders' => $repeatOrders,
                'repeat_rate' => $totalOrders > 0 ? round(($repeatOrders / $totalOrders) * 100, 1) : 0.0,
                'new_box' => round($newBoxSum, 2),
                'followup_box' => round($followupBoxSum, 2),
                'repeat_box' => round($repeatBoxSum, 2),
                'repeat_box_rate' => $allBoxSum > 0 ? round(($repeatBoxSum / $allBoxSum) * 100, 1) : 0.0,
                'return_orders' => $returnOrders,
                'return_rate' => $totalOrders > 0 ? round(($returnOrders / $totalOrders) * 100, 1) : 0.0,
                'return_box_rate' => $allBoxSum > 0 ? round(($returnBoxSum / $allBoxSum) * 100, 1) : 0.0,
                'unique_products_count' => count($products),
                'unique_provinces_count' => collect($regionsByProvince)->where('is_missing', false)->count(),
                'province_coverage_rate' => $totalOrders > 0 ? round(($filledProvinceOrders / $totalOrders) * 100, 1) : 0.0,
                'province_box_coverage_rate' => $allBoxSum > 0 ? round(($filledProvinceBoxSum / $allBoxSum) * 100, 1) : 0.0,
                'top_product_name' => $topProduct['label'] ?? '-',
                'top_product_orders' => $topProduct['orders_count'] ?? 0,
                'top_product_box' => $topProduct['box_qty'] ?? 0,
                'top_repeat_product_name' => (($topRepeatProduct['closing_box_R'] ?? 0) > 0 || ($topRepeatProduct['closing_R'] ?? 0) > 0) ? $topRepeatProduct['label'] : '-',
                'top_repeat_product_count' => $topRepeatProduct['closing_R'] ?? 0,
                'top_repeat_product_box' => $topRepeatProduct['closing_box_R'] ?? 0,
                'top_return_product_name' => $highestReturnProduct['label'] ?? '-',
                'top_return_product_count' => $highestReturnProduct['return_orders'] ?? 0,
                'top_return_product_box' => $highestReturnProduct['return_box'] ?? 0,
                'top_province_name' => $topProvince && !$topProvince['is_missing'] ? $topProvince['region_name'] : '-',
                'top_province_orders' => $topProvince && !$topProvince['is_missing'] ? $topProvince['orders_count'] : 0,
                'top_province_box' => $topProvince && !$topProvince['is_missing'] ? $topProvince['box_qty'] : 0,
            ],
            'products' => $products,
            'regions' => [
                'province' => $regionsByProvince,
                'city' => $regionsByCity,
                'subdistrict' => $regionsBySubdistrict,
            ],
        ];
    }

    /**
     * Build only the Top-10 chart datasets cleanly (used for deferred Inertia chart loading).
     *
     * @return array<string, mixed>
     */
    public function getDeferredChartsOnly(
        ?int $teamId,
        string $startDate,
        string $endDate,
        ?int $advertiserId = null,
        ?int $csId = null,
        ?string $closingType = null
    ): array {
        if ($teamId === -1) {
            return $this->emptyReport()['charts'];
        }

        $query = $this->buildScopedOrderQuery($teamId, $startDate, $endDate, $advertiserId, $csId, $closingType);

        $orders = new Collection();
        $query->chunkById(500, function (Collection $chunk) use (&$orders) {
            foreach ($chunk as $order) {
                $orders->push($order);
            }
        });

        $this->localProvinceMemo = [];
        $this->localGenericRegionMemo = [];

        $products = $this->aggregateProducts($orders);
        $regionsByProvince = $this->aggregateRegions($orders, 'province');
        $charts = $this->buildChartsPayload($products, $regionsByProvince);

        $this->localProvinceMemo = [];
        $this->localGenericRegionMemo = [];
        unset($orders);

        return $charts;
    }

    /**
     * @return Builder<Order>
     */
    protected function buildScopedOrderQuery(
        ?int $teamId,
        string $startDate,
        string $endDate,
        ?int $advertiserId,
        ?int $csId,
        ?string $closingType
    ): Builder {
        $query = Order::withoutGlobalScope(TeamScope::class)
            ->select([
                'id', 'customer_id', 'shipping_status', 'closing_type',
                'total_box', 'total_pv', 'gross_revenue', 'cogs_total', 'gross_profit',
            ])
            ->with([
                'customer:id,name,province,city,subdistrict',
                'items:id,order_id,product_bundle_id,item_label,box_qty,unit_pv,subtotal_pv,subtotal_revenue,subtotal_cogs',
                'items.bundle:id,code,name,pv',
            ])
            ->whereBetween('order_date', [$startDate, $endDate]);

        if ($teamId !== null) {
            $query->where('team_id', $teamId);
        }
        if ($advertiserId !== null) {
            $query->where('advertiser_user_id', $advertiserId);
        }
        if ($csId !== null) {
            $query->where('cs_user_id', $csId);
        }
        if ($closingType !== null && $closingType !== '') {
            $query->where('closing_type', $closingType);
        }

        return $query;
    }

    /**
     * @param array<int, array<string, mixed>> $products
     * @param array<int, array<string, mixed>> $regionsByProvince
     * @return array<string, mixed>
     */
    protected function buildChartsPayload(array $products, array $regionsByProvince): array
    {
        $top10Products = array_slice($products, 0, 10);
        $top10Provinces = array_values(array_slice(array_filter($regionsByProvince, fn ($r) => !$r['is_missing']), 0, 10));

        return [
            'productLabels' => array_map(fn ($p) => $p['label'], $top10Products),
            'productNewAndFu' => array_map(fn ($p) => $p['closing_O'] + $p['closing_F'], $top10Products),
            'productRepeat' => array_map(fn ($p) => $p['closing_R'], $top10Products),
            'productReturn' => array_map(fn ($p) => $p['return_orders'], $top10Products),
            'productNewAndFuBox' => array_map(fn ($p) => round($p['active_closing_box_O'] + $p['active_closing_box_F'], 2), $top10Products),
            'productRepeatBox' => array_map(fn ($p) => round($p['active_closing_box_R'], 2), $top10Products),
            'productReturnBox' => array_map(fn ($p) => round($p['return_box'], 2), $top10Products),
            'provinceLabels' => array_map(fn ($r) => $r['region_name'], $top10Provinces),
            'provinceOrders' => array_map(fn ($r) => $r['orders_count'], $top10Provinces),
            'provinceRepeat' => array_map(fn ($r) => $r['closing_R'], $top10Provinces),
            'provinceReturn' => array_map(fn ($r) => $r['return_orders'], $top10Provinces),
            'provinceBox' => array_map(fn ($r) => round($r['box_qty'], 2), $top10Provinces),
            'provinceRepeatBox' => array_map(fn ($r) => round($r['active_closing_box_R'], 2), $top10Provinces),
            'provinceReturnBox' => array_map(fn ($r) => round($r['return_box'], 2), $top10Provinces),
        ];
    }

    /**
     * @param Collection<int, Order> $orders
     * @return array<int, array<string, mixed>>
     */
    protected function aggregateProducts(Collection $orders): array
    {
        $map = [];

        foreach ($orders as $order) {
            $isReturn = $order->shipping_status === 'return';
            $isDelivered = $order->shipping_status === 'terkirim';
            $isNew = $order->closing_type === 'O';
            $isFu = in_array($order->closing_type, ['F', 'F_DB'], true);
            $isRepeat = in_array($order->closing_type, ['R', 'R_DB'], true);

            $items = $order->items;
            if ($items->isEmpty()) {
                $orderBox = (float) $order->total_box;
                $this->accumulateProductRow($map, 'Paket Lainnya', null, [
                    'new_order_row' => true,
                    'is_return' => $isReturn,
                    'is_delivered' => $isDelivered,
                    'is_new' => $isNew,
                    'is_fu' => $isFu,
                    'is_repeat' => $isRepeat,
                    'item_box' => $orderBox,
                    'box_qty' => $isReturn ? 0.0 : $orderBox,
                    'delivered_box' => $isDelivered ? $orderBox : 0.0,
                    'in_process_box' => (!$isReturn && !$isDelivered) ? $orderBox : 0.0,
                    'return_box' => $isReturn ? $orderBox : 0.0,
                    'total_pv' => $isReturn ? 0 : (int) $order->total_pv,
                    'delivered_pv' => $isDelivered ? (int) $order->total_pv : 0,
                    'in_process_pv' => (!$isReturn && !$isDelivered) ? (int) $order->total_pv : 0,
                    'return_pv' => $isReturn ? (int) $order->total_pv : 0,
                    'unit_pv' => (int) $order->total_pv,
                    'revenue' => $isReturn ? 0.0 : (float) $order->gross_revenue,
                    'cogs' => $isReturn ? 0.0 : (float) $order->cogs_total,
                    'profit' => (float) $order->gross_profit,
                ]);
                continue;
            }

            $itemsRevSum = (float) $items->sum('subtotal_revenue');
            $itemsCount = $items->count();
            $seenLabels = [];

            foreach ($items as $item) {
                $label = trim((string) ($item->item_label ?: ($item->bundle?->name ?? 'Produk Lainnya')));
                $key = mb_strtolower($label);
                $countOrderOnce = !isset($seenLabels[$key]);
                $seenLabels[$key] = true;

                $share = $itemsRevSum > 0
                    ? ((float) $item->subtotal_revenue / $itemsRevSum)
                    : (1 / max(1, $itemsCount));

                $itemBox = (float) $item->box_qty;
                $itemPv = (int) ($item->subtotal_pv ?: ($item->bundle?->pv ?? $order->total_pv));
                $unitPv = (int) ($item->unit_pv ?: ($item->bundle?->pv ?? $itemPv));

                $this->accumulateProductRow($map, $label, $item->product_bundle_id, [
                    'new_order_row' => $countOrderOnce,
                    'is_return' => $isReturn,
                    'is_delivered' => $isDelivered,
                    'is_new' => $isNew,
                    'is_fu' => $isFu,
                    'is_repeat' => $isRepeat,
                    'item_box' => $itemBox,
                    'box_qty' => $isReturn ? 0.0 : $itemBox,
                    'delivered_box' => $isDelivered ? $itemBox : 0.0,
                    'in_process_box' => (!$isReturn && !$isDelivered) ? $itemBox : 0.0,
                    'return_box' => $isReturn ? $itemBox : 0.0,
                    'total_pv' => $isReturn ? 0 : $itemPv,
                    'delivered_pv' => $isDelivered ? $itemPv : 0,
                    'in_process_pv' => (!$isReturn && !$isDelivered) ? $itemPv : 0,
                    'return_pv' => $isReturn ? $itemPv : 0,
                    'unit_pv' => $unitPv,
                    'revenue' => $isReturn ? 0.0 : (float) $item->subtotal_revenue,
                    'cogs' => $isReturn ? 0.0 : (float) $item->subtotal_cogs,
                    'profit' => (float) $order->gross_profit * $share,
                ]);
            }
        }

        $totalAllOrders = max(1, $orders->count());
        $totalActiveBox = array_sum(array_column($map, 'box_qty'));
        $totalAllBox = array_sum(array_map(fn ($r) => $r['box_qty'] + $r['return_box'], $map));
        $result = [];

        foreach ($map as $row) {
            $cnt = max(1, $row['orders_count']);
            $allBox = round($row['box_qty'] + $row['return_box'], 2);
            $rev = round($row['revenue'], 2);
            $profit = round($row['profit'], 2);
            $boxShare = $totalActiveBox > 0
                ? round(($row['box_qty'] / $totalActiveBox) * 100, 1)
                : ($totalAllBox > 0 ? round(($allBox / $totalAllBox) * 100, 1) : 0.0);

            $result[] = [
                'label' => $row['label'],
                'product_bundle_id' => $row['product_bundle_id'],
                'orders_count' => $row['orders_count'],
                'order_share' => round(($row['orders_count'] / $totalAllOrders) * 100, 1),
                'box_qty' => round($row['box_qty'], 2),
                'all_box' => $allBox,
                'box_share' => $boxShare,
                'delivered_box' => round($row['delivered_box'], 2),
                'in_process_box' => round($row['in_process_box'], 2),
                'return_box' => round($row['return_box'], 2),
                'unit_pv' => (int) $row['unit_pv'],
                'total_pv' => (int) $row['total_pv'],
                'delivered_pv' => (int) $row['delivered_pv'],
                'in_process_pv' => (int) $row['in_process_pv'],
                'return_pv' => (int) $row['return_pv'],
                'closing_O' => $row['closing_O'],
                'closing_F' => $row['closing_F'],
                'closing_R' => $row['closing_R'],
                'closing_box_O' => round($row['closing_box_O'], 2),
                'closing_box_F' => round($row['closing_box_F'], 2),
                'closing_box_R' => round($row['closing_box_R'], 2),
                'active_closing_box_O' => round($row['active_closing_box_O'], 2),
                'active_closing_box_F' => round($row['active_closing_box_F'], 2),
                'active_closing_box_R' => round($row['active_closing_box_R'], 2),
                'repeat_rate' => round(($row['closing_R'] / $cnt) * 100, 1),
                'repeat_box_rate' => $allBox > 0 ? round(($row['closing_box_R'] / $allBox) * 100, 1) : 0.0,
                'delivered_orders' => $row['delivered_orders'],
                'in_process_orders' => max(0, $row['orders_count'] - $row['delivered_orders'] - $row['return_orders']),
                'return_orders' => $row['return_orders'],
                'return_rate' => round(($row['return_orders'] / $cnt) * 100, 1),
                'return_box_rate' => $allBox > 0 ? round(($row['return_box'] / $allBox) * 100, 1) : 0.0,
                'gross_revenue' => $rev,
                'cogs_total' => round($row['cogs'], 2),
                'gross_profit' => $profit,
                'margin_percent' => $rev > 0 ? round(($profit / $rev) * 100, 1) : 0.0,
            ];
        }

        usort(
            $result,
            fn ($a, $b) => ($b['box_qty'] <=> $a['box_qty'])
                ?: ($b['all_box'] <=> $a['all_box'])
                ?: ($b['gross_revenue'] <=> $a['gross_revenue'])
        );

        return $result;
    }

    /**
     * @param array<string, array<string, mixed>> $map
     * @param array<string, mixed> $delta
     */
    protected function accumulateProductRow(array &$map, string $label, ?int $bundleId, array $delta): void
    {
        $key = mb_strtolower($label);
        if (!isset($map[$key])) {
            $map[$key] = [
                'label' => $label,
                'product_bundle_id' => $bundleId,
                'orders_count' => 0,
                'box_qty' => 0.0,
                'delivered_box' => 0.0,
                'in_process_box' => 0.0,
                'return_box' => 0.0,
                'unit_pv' => (int) ($delta['unit_pv'] ?? 0),
                'total_pv' => 0,
                'delivered_pv' => 0,
                'in_process_pv' => 0,
                'return_pv' => 0,
                'closing_O' => 0,
                'closing_F' => 0,
                'closing_R' => 0,
                'closing_box_O' => 0.0,
                'closing_box_F' => 0.0,
                'closing_box_R' => 0.0,
                'active_closing_box_O' => 0.0,
                'active_closing_box_F' => 0.0,
                'active_closing_box_R' => 0.0,
                'delivered_orders' => 0,
                'return_orders' => 0,
                'revenue' => 0.0,
                'cogs' => 0.0,
                'profit' => 0.0,
            ];
        }

        if ($delta['new_order_row']) {
            $map[$key]['orders_count']++;
            if ($delta['is_return']) {
                $map[$key]['return_orders']++;
            }
            if ($delta['is_delivered']) {
                $map[$key]['delivered_orders']++;
            }
            if ($delta['is_new']) {
                $map[$key]['closing_O']++;
            }
            if ($delta['is_fu']) {
                $map[$key]['closing_F']++;
            }
            if ($delta['is_repeat']) {
                $map[$key]['closing_R']++;
            }
        }

        $itemBox = (float) ($delta['item_box'] ?? ($delta['box_qty'] + $delta['return_box']));
        if ($delta['is_new']) {
            $map[$key]['closing_box_O'] += $itemBox;
            if (!$delta['is_return']) {
                $map[$key]['active_closing_box_O'] += $itemBox;
            }
        }
        if ($delta['is_fu']) {
            $map[$key]['closing_box_F'] += $itemBox;
            if (!$delta['is_return']) {
                $map[$key]['active_closing_box_F'] += $itemBox;
            }
        }
        if ($delta['is_repeat']) {
            $map[$key]['closing_box_R'] += $itemBox;
            if (!$delta['is_return']) {
                $map[$key]['active_closing_box_R'] += $itemBox;
            }
        }

        $map[$key]['box_qty'] += $delta['box_qty'];
        $map[$key]['delivered_box'] += $delta['delivered_box'];
        $map[$key]['in_process_box'] += $delta['in_process_box'];
        $map[$key]['return_box'] += $delta['return_box'];
        $map[$key]['total_pv'] += (int) ($delta['total_pv'] ?? 0);
        $map[$key]['delivered_pv'] += (int) ($delta['delivered_pv'] ?? 0);
        $map[$key]['in_process_pv'] += (int) ($delta['in_process_pv'] ?? 0);
        $map[$key]['return_pv'] += (int) ($delta['return_pv'] ?? 0);
        if ($map[$key]['unit_pv'] === 0 && ! empty($delta['unit_pv'])) {
            $map[$key]['unit_pv'] = (int) $delta['unit_pv'];
        }
        $map[$key]['revenue'] += $delta['revenue'];
        $map[$key]['cogs'] += $delta['cogs'];
        $map[$key]['profit'] += $delta['profit'];
    }

    /**
     * @param Collection<int, Order> $orders
     * @return array<int, array<string, mixed>>
     */
    protected function aggregateRegions(Collection $orders, string $level): array
    {
        $map = [];

        foreach ($orders as $order) {
            $customer = $order->customer;
            $provinceName = $this->normalizeProvince((string) ($customer?->province ?? ''));
            $cityName = $this->normalizeGenericRegion((string) ($customer?->city ?? ''));
            $subdistrictName = $this->normalizeGenericRegion((string) ($customer?->subdistrict ?? ''));

            if ($level === 'province') {
                $display = $provinceName ?: 'Belum Diisi';
                $parent = '';
            } elseif ($level === 'city') {
                $display = $cityName ?: 'Belum Diisi';
                $parent = $provinceName ?: '';
            } else {
                $display = $subdistrictName ?: 'Belum Diisi';
                $parent = $cityName ?: ($provinceName ?: '');
            }

            $isMissing = $display === 'Belum Diisi';
            $key = $isMissing ? '__missing__' : mb_strtolower($display . '|' . $parent);

            if (!isset($map[$key])) {
                $map[$key] = [
                    'region_name' => $display,
                    'parent_region' => $parent,
                    'is_missing' => $isMissing,
                    'orders_count' => 0,
                    'customer_ids' => [],
                    'box_qty' => 0.0,
                    'delivered_box' => 0.0,
                    'in_process_box' => 0.0,
                    'return_box' => 0.0,
                    'closing_O' => 0,
                    'closing_F' => 0,
                    'closing_R' => 0,
                    'closing_box_O' => 0.0,
                    'closing_box_F' => 0.0,
                    'closing_box_R' => 0.0,
                    'active_closing_box_O' => 0.0,
                    'active_closing_box_F' => 0.0,
                    'active_closing_box_R' => 0.0,
                    'delivered_orders' => 0,
                    'return_orders' => 0,
                    'revenue' => 0.0,
                    'profit' => 0.0,
                    'product_boxes' => [],
                    'product_boxes_all' => [],
                ];
            }

            $isReturn = $order->shipping_status === 'return';
            $orderBox = (float) $order->total_box;
            $map[$key]['orders_count']++;
            if ($order->customer_id) {
                $map[$key]['customer_ids'][(int) $order->customer_id] = true;
            }
            if ($order->closing_type === 'O') {
                $map[$key]['closing_O']++;
                $map[$key]['closing_box_O'] += $orderBox;
                if (!$isReturn) {
                    $map[$key]['active_closing_box_O'] += $orderBox;
                }
            } elseif (in_array($order->closing_type, ['F', 'F_DB'], true)) {
                $map[$key]['closing_F']++;
                $map[$key]['closing_box_F'] += $orderBox;
                if (!$isReturn) {
                    $map[$key]['active_closing_box_F'] += $orderBox;
                }
            } elseif (in_array($order->closing_type, ['R', 'R_DB'], true)) {
                $map[$key]['closing_R']++;
                $map[$key]['closing_box_R'] += $orderBox;
                if (!$isReturn) {
                    $map[$key]['active_closing_box_R'] += $orderBox;
                }
            }

            if ($order->shipping_status === 'terkirim') {
                $map[$key]['delivered_orders']++;
                $map[$key]['delivered_box'] += $orderBox;
            } elseif ($isReturn) {
                $map[$key]['return_orders']++;
                $map[$key]['return_box'] += $orderBox;
            } else {
                $map[$key]['in_process_box'] += $orderBox;
            }

            if (!$isReturn) {
                $map[$key]['box_qty'] += $orderBox;
                $map[$key]['revenue'] += (float) $order->gross_revenue;
            }
            $map[$key]['profit'] += (float) $order->gross_profit;

            if ($order->items->isEmpty()) {
                $map[$key]['product_boxes_all']['Paket Lainnya'] = ($map[$key]['product_boxes_all']['Paket Lainnya'] ?? 0.0) + $orderBox;
                if (!$isReturn) {
                    $map[$key]['product_boxes']['Paket Lainnya'] = ($map[$key]['product_boxes']['Paket Lainnya'] ?? 0.0) + $orderBox;
                }
            } else {
                foreach ($order->items as $item) {
                    $itemLabel = trim((string) ($item->item_label ?: ($item->bundle?->name ?? 'Produk Lainnya')));
                    $itemBox = (float) $item->box_qty;
                    $map[$key]['product_boxes_all'][$itemLabel] = ($map[$key]['product_boxes_all'][$itemLabel] ?? 0.0) + $itemBox;
                    if (!$isReturn) {
                        $map[$key]['product_boxes'][$itemLabel] = ($map[$key]['product_boxes'][$itemLabel] ?? 0.0) + $itemBox;
                    }
                }
            }
        }

        $totalOrders = max(1, $orders->count());
        $totalActiveBox = array_sum(array_column($map, 'box_qty'));
        $totalAllBox = array_sum(array_map(fn ($r) => $r['box_qty'] + $r['return_box'], $map));
        $result = [];

        foreach ($map as $row) {
            $cnt = max(1, $row['orders_count']);
            $allBox = round($row['box_qty'] + $row['return_box'], 2);
            $boxMap = !empty($row['product_boxes']) ? $row['product_boxes'] : $row['product_boxes_all'];
            arsort($boxMap);
            $topProduct = array_key_first($boxMap) ?: '-';
            $topProductBox = $topProduct !== '-' ? round((float) $boxMap[$topProduct], 2) : 0.0;
            $boxShare = $totalActiveBox > 0
                ? round(($row['box_qty'] / $totalActiveBox) * 100, 1)
                : ($totalAllBox > 0 ? round(($allBox / $totalAllBox) * 100, 1) : 0.0);

            $result[] = [
                'region_name' => $row['region_name'],
                'parent_region' => $row['parent_region'],
                'is_missing' => $row['is_missing'],
                'orders_count' => $row['orders_count'],
                'order_share' => round(($row['orders_count'] / $totalOrders) * 100, 1),
                'unique_customers' => count($row['customer_ids']),
                'box_qty' => round($row['box_qty'], 2),
                'all_box' => $allBox,
                'box_share' => $boxShare,
                'delivered_box' => round($row['delivered_box'], 2),
                'in_process_box' => round($row['in_process_box'], 2),
                'return_box' => round($row['return_box'], 2),
                'closing_O' => $row['closing_O'],
                'closing_F' => $row['closing_F'],
                'closing_R' => $row['closing_R'],
                'closing_box_O' => round($row['closing_box_O'], 2),
                'closing_box_F' => round($row['closing_box_F'], 2),
                'closing_box_R' => round($row['closing_box_R'], 2),
                'active_closing_box_O' => round($row['active_closing_box_O'], 2),
                'active_closing_box_F' => round($row['active_closing_box_F'], 2),
                'active_closing_box_R' => round($row['active_closing_box_R'], 2),
                'repeat_rate' => round(($row['closing_R'] / $cnt) * 100, 1),
                'repeat_box_rate' => $allBox > 0 ? round(($row['closing_box_R'] / $allBox) * 100, 1) : 0.0,
                'delivered_orders' => $row['delivered_orders'],
                'return_orders' => $row['return_orders'],
                'return_rate' => round(($row['return_orders'] / $cnt) * 100, 1),
                'return_box_rate' => $allBox > 0 ? round(($row['return_box'] / $allBox) * 100, 1) : 0.0,
                'gross_revenue' => round($row['revenue'], 2),
                'gross_profit' => round($row['profit'], 2),
                'top_product' => $topProduct,
                'top_product_box' => $topProductBox,
            ];
        }

        usort($result, function ($a, $b) {
            if ($a['is_missing'] !== $b['is_missing']) {
                return $a['is_missing'] <=> $b['is_missing'];
            }
            return ($b['box_qty'] <=> $a['box_qty'])
                ?: ($b['all_box'] <=> $a['all_box'])
                ?: ($b['gross_revenue'] <=> $a['gross_revenue']);
        });

        return $result;
    }

    public function normalizeProvince(string $raw): string
    {
        if (isset($this->localProvinceMemo[$raw])) {
            return $this->localProvinceMemo[$raw];
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', str_replace(['.', ','], ' ', $raw)));
        if ($clean === '') {
            return $this->localProvinceMemo[$raw] = '';
        }

        $lookup = mb_strtolower($clean);
        if (isset(self::PROVINCE_ALIASES[$lookup])) {
            return $this->localProvinceMemo[$raw] = self::PROVINCE_ALIASES[$lookup];
        }

        return $this->localProvinceMemo[$raw] = mb_convert_case($lookup, MB_CASE_TITLE, 'UTF-8');
    }

    public function normalizeGenericRegion(string $raw): string
    {
        if (isset($this->localGenericRegionMemo[$raw])) {
            return $this->localGenericRegionMemo[$raw];
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', $raw));
        if ($clean === '') {
            return $this->localGenericRegionMemo[$raw] = '';
        }

        return $this->localGenericRegionMemo[$raw] = mb_convert_case(mb_strtolower($clean), MB_CASE_TITLE, 'UTF-8');
    }

    /**
     * @return array<string, mixed>
     */
    protected function emptyReport(): array
    {
        return [
            'summary' => [
                'total_orders' => 0,
                'total_box' => 0,
                'all_box' => 0,
                'delivered_box' => 0,
                'in_process_box' => 0,
                'return_box' => 0,
                'total_pv' => 0,
                'delivered_pv' => 0,
                'in_process_pv' => 0,
                'return_pv' => 0,
                'gross_revenue' => 0,
                'gross_profit' => 0,
                'new_orders' => 0,
                'followup_orders' => 0,
                'repeat_orders' => 0,
                'repeat_rate' => 0,
                'new_box' => 0,
                'followup_box' => 0,
                'repeat_box' => 0,
                'repeat_box_rate' => 0,
                'return_orders' => 0,
                'return_rate' => 0,
                'return_box_rate' => 0,
                'unique_products_count' => 0,
                'unique_provinces_count' => 0,
                'province_coverage_rate' => 0,
                'province_box_coverage_rate' => 0,
                'top_product_name' => '-',
                'top_product_orders' => 0,
                'top_product_box' => 0,
                'top_repeat_product_name' => '-',
                'top_repeat_product_count' => 0,
                'top_repeat_product_box' => 0,
                'top_return_product_name' => '-',
                'top_return_product_count' => 0,
                'top_return_product_box' => 0,
                'top_province_name' => '-',
                'top_province_orders' => 0,
                'top_province_box' => 0,
            ],
            'products' => [],
            'regions' => [
                'province' => [],
                'city' => [],
                'subdistrict' => [],
            ],
            'charts' => [
                'productLabels' => [],
                'productNewAndFu' => [],
                'productRepeat' => [],
                'productReturn' => [],
                'productNewAndFuBox' => [],
                'productRepeatBox' => [],
                'productReturnBox' => [],
                'provinceLabels' => [],
                'provinceOrders' => [],
                'provinceRepeat' => [],
                'provinceReturn' => [],
                'provinceBox' => [],
                'provinceRepeatBox' => [],
                'provinceReturnBox' => [],
            ],
        ];
    }
}

