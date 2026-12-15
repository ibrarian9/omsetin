<?php

namespace App\Services;

use App\Models\ReturnShipment;
use Illuminate\Support\Collection;

/**
 * Stateless analytics & monthly recap builder for Tracker Return (matching Tracker_Return_Aziz_Team.xlsx REKAP).
 */
class ReturnTrackerService
{
    /**
     * @var array<int, string>
     */
    public const MONTH_NAMES = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Build KPI summary for currently filtered return shipment rows.
     *
     * @param Collection<int, ReturnShipment> $rows
     * @return array<string, mixed>
     */
    public function buildSummary(Collection $rows): array
    {
        $totalCases = $rows->count();
        $totalBox = round((float) $rows->sum('total_box'), 2);
        $totalWholeBoxes = round((float) $rows->sum('whole_boxes'), 2);
        $totalSachets = (int) $rows->sum('sachets');
        $totalShippingCost = round((float) $rows->sum('shipping_cost'), 2);
        $totalReturnShippingCost = round((float) $rows->sum('return_shipping_cost'), 2);
        $totalProfitLoss = round((float) $rows->sum('profit_loss'), 2);

        $daysValues = $rows->pluck('days_to_return')->filter(fn ($v) => $v !== null)->values();
        $avgDaysToReturn = $daysValues->isNotEmpty() ? round((float) $daysValues->avg(), 1) : 0.0;

        $completedCount = $rows->where('return_status', 'selesai')->count();
        $pendingCount = $totalCases - $completedCount;

        $reasonCounts = $rows->groupBy(fn (ReturnShipment $r) => trim((string) $r->return_reason) ?: 'Lainnya')
            ->map->count()
            ->sortDesc();
        $topReason = $reasonCounts->keys()->first() ?? '-';
        $topReasonCount = (int) ($reasonCounts->first() ?? 0);

        $picBoxTotals = $rows->groupBy(fn (ReturnShipment $r) => trim((string) $r->pic_name) ?: 'Lainnya')
            ->map(fn (Collection $grp) => round((float) $grp->sum('total_box'), 2))
            ->sortDesc();
        $topPicName = $picBoxTotals->keys()->first() ?? '-';
        $topPicBox = (float) ($picBoxTotals->first() ?? 0);

        return [
            'total_cases' => $totalCases,
            'total_box' => $totalBox,
            'total_whole_boxes' => $totalWholeBoxes,
            'total_sachets' => $totalSachets,
            'total_shipping_cost' => $totalShippingCost,
            'total_return_shipping_cost' => $totalReturnShippingCost,
            'total_profit_loss' => $totalProfitLoss,
            'avg_days_to_return' => $avgDaysToReturn,
            'pending_count' => $pendingCount,
            'completed_count' => $completedCount,
            'top_reason' => $topReason,
            'top_reason_count' => $topReasonCount,
            'top_pic_name' => $topPicName,
            'top_pic_box' => $topPicBox,
        ];
    }

    /**
     * Build full 12-month matrix recaps (Per PIC Box, Per PIC Loss, Per Product, Per Division, Per Status, Per Reason).
     *
     * @param Collection<int, ReturnShipment> $yearRows
     * @return array<string, mixed>
     */
    public function buildMonthlyRecap(Collection $yearRows): array
    {
        $zeroMonths = array_fill(1, 12, 0.0);

        $picBoxMap = [];
        $picLossMap = [];
        $productMap = [];
        $divisionMap = [];

        foreach (ReturnShipment::RECAP_PRODUCTS as $canonicalProd) {
            $productMap[$canonicalProd] = [
                'product' => $canonicalProd,
                'months' => $zeroMonths,
                'total' => 0.0,
            ];
        }

        foreach (['Advertiser', 'Customer Service', 'Junior Dealer'] as $canonicalDiv) {
            $divisionMap[$canonicalDiv] = [
                'division' => $canonicalDiv,
                'months' => $zeroMonths,
                'total' => 0.0,
                'profit_loss' => 0.0,
                'cases' => 0,
            ];
        }

        $statusMap = [];
        foreach (ReturnShipment::STATUS_LABELS as $statusKey => $label) {
            $statusMap[$statusKey] = [
                'key' => $statusKey,
                'label' => $label,
                'count' => 0,
                'total_box' => 0.0,
                'profit_loss' => 0.0,
            ];
        }

        $reasonMap = [];

        foreach ($yearRows as $row) {
            $month = (int) ($row->return_reported_date?->month ?? 0);
            if ($month < 1 || $month > 12) {
                continue;
            }

            $box = (float) $row->total_box;
            $loss = (float) $row->profit_loss;
            $pic = trim((string) $row->pic_name) ?: 'Lainnya';
            $division = trim((string) $row->division) ?: 'Lainnya';

            // 1. Per PIC (Box & Loss)
            if (! isset($picBoxMap[$pic])) {
                $picBoxMap[$pic] = [
                    'pic_name' => $pic,
                    'division' => $division,
                    'months' => $zeroMonths,
                    'total' => 0.0,
                    'cases' => 0,
                ];
                $picLossMap[$pic] = [
                    'pic_name' => $pic,
                    'division' => $division,
                    'months' => $zeroMonths,
                    'total' => 0.0,
                    'cases' => 0,
                ];
            }
            $picBoxMap[$pic]['months'][$month] = round($picBoxMap[$pic]['months'][$month] + $box, 2);
            $picBoxMap[$pic]['total'] = round($picBoxMap[$pic]['total'] + $box, 2);
            $picBoxMap[$pic]['cases']++;

            $picLossMap[$pic]['months'][$month] = round($picLossMap[$pic]['months'][$month] + $loss, 2);
            $picLossMap[$pic]['total'] = round($picLossMap[$pic]['total'] + $loss, 2);
            $picLossMap[$pic]['cases']++;

            // 2. Per Product (bundles counted in each component product matching Excel REKAP note)
            $matchedProducts = ReturnShipment::matchedRecapProducts((string) $row->product_label);
            if (empty($matchedProducts)) {
                $matchedProducts = [trim((string) $row->product_label) ?: 'Lainnya'];
            }
            foreach ($matchedProducts as $prodKey) {
                if (! isset($productMap[$prodKey])) {
                    $productMap[$prodKey] = [
                        'product' => $prodKey,
                        'months' => $zeroMonths,
                        'total' => 0.0,
                    ];
                }
                $productMap[$prodKey]['months'][$month] = round($productMap[$prodKey]['months'][$month] + $box, 2);
                $productMap[$prodKey]['total'] = round($productMap[$prodKey]['total'] + $box, 2);
            }

            // 3. Per Division
            if (! isset($divisionMap[$division])) {
                $divisionMap[$division] = [
                    'division' => $division,
                    'months' => $zeroMonths,
                    'total' => 0.0,
                    'profit_loss' => 0.0,
                    'cases' => 0,
                ];
            }
            $divisionMap[$division]['months'][$month] = round($divisionMap[$division]['months'][$month] + $box, 2);
            $divisionMap[$division]['total'] = round($divisionMap[$division]['total'] + $box, 2);
            $divisionMap[$division]['profit_loss'] = round($divisionMap[$division]['profit_loss'] + $loss, 2);
            $divisionMap[$division]['cases']++;

            // 4. Per Status
            $stKey = ReturnShipment::normalizeStatusKey((string) $row->return_status);
            if (isset($statusMap[$stKey])) {
                $statusMap[$stKey]['count']++;
                $statusMap[$stKey]['total_box'] = round($statusMap[$stKey]['total_box'] + $box, 2);
                $statusMap[$stKey]['profit_loss'] = round($statusMap[$stKey]['profit_loss'] + $loss, 2);
            }

            // 5. Per Reason
            $reason = trim((string) $row->return_reason) ?: 'Lainnya';
            if (! isset($reasonMap[$reason])) {
                $reasonMap[$reason] = [
                    'reason' => $reason,
                    'count' => 0,
                    'total_box' => 0.0,
                    'profit_loss' => 0.0,
                ];
            }
            $reasonMap[$reason]['count']++;
            $reasonMap[$reason]['total_box'] = round($reasonMap[$reason]['total_box'] + $box, 2);
            $reasonMap[$reason]['profit_loss'] = round($reasonMap[$reason]['profit_loss'] + $loss, 2);
        }

        $picBoxRows = array_values($picBoxMap);
        usort($picBoxRows, fn ($a, $b) => $b['total'] <=> $a['total'] ?: strcmp($a['pic_name'], $b['pic_name']));

        $picLossRows = array_values($picLossMap);
        usort($picLossRows, fn ($a, $b) => $b['total'] <=> $a['total'] ?: strcmp($a['pic_name'], $b['pic_name']));

        $reasonRows = array_values($reasonMap);
        usort($reasonRows, fn ($a, $b) => $b['count'] <=> $a['count'] ?: $b['profit_loss'] <=> $a['profit_loss']);

        return [
            'months' => self::MONTH_NAMES,
            'by_pic_box' => $picBoxRows,
            'by_pic_box_totals' => $this->sumMonthColumns($picBoxRows),
            'by_pic_loss' => $picLossRows,
            'by_pic_loss_totals' => $this->sumMonthColumns($picLossRows),
            'by_product' => array_values($productMap),
            'by_product_totals' => $this->sumMonthColumns(array_values($productMap)),
            'by_division' => array_values($divisionMap),
            'by_division_totals' => $this->sumMonthColumns(array_values($divisionMap)),
            'by_status' => array_values($statusMap),
            'by_reason' => $reasonRows,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array{months: array<int, float>, total: float}
     */
    protected function sumMonthColumns(array $rows): array
    {
        $totals = array_fill(1, 12, 0.0);
        $grand = 0.0;

        foreach ($rows as $row) {
            foreach ($row['months'] as $m => $val) {
                $totals[$m] = round($totals[$m] + (float) $val, 2);
            }
            $grand = round($grand + (float) ($row['total'] ?? 0), 2);
        }

        return [
            'months' => $totals,
            'total' => $grand,
        ];
    }
}

