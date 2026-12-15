<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_financial_snapshots', function (Blueprint $table) {
            if (!Schema::hasColumn('daily_financial_snapshots', 'delivered_box')) {
                $table->decimal('delivered_box', 10, 2)->default(0.00)->after('total_box');
            }
            if (!Schema::hasColumn('daily_financial_snapshots', 'in_process_box')) {
                $table->decimal('in_process_box', 10, 2)->default(0.00)->after('delivered_box');
            }
            if (!Schema::hasColumn('daily_financial_snapshots', 'return_box')) {
                $table->decimal('return_box', 10, 2)->default(0.00)->after('in_process_box');
            }
        });

        // Normalize existing return orders: no COD/payment fee and no promo/other cost on return;
        // COD return loss is strictly 2x ongkir (-2 * shipping_cost).
        $codPaymentIds = DB::table('payment_methods')
            ->whereRaw('UPPER(code) = ?', ['COD'])
            ->pluck('id')
            ->all();

        DB::table('orders')
            ->where('shipping_status', 'return')
            ->update([
                'payment_fee_amount' => 0.00,
                'promo_other_cost' => 0.00,
                'pending_payout_amount' => 0.00,
            ]);

        if (!empty($codPaymentIds)) {
            DB::table('orders')
                ->where('shipping_status', 'return')
                ->whereIn('payment_method_id', $codPaymentIds)
                ->update([
                    'gross_profit' => DB::raw('-1 * ROUND(shipping_cost * 2, 2)'),
                ]);
        }

        // Backfill daily_financial_snapshots box breakdown & return-aligned totals
        $snapshots = DB::table('daily_financial_snapshots')
            ->select(['id', 'team_id', 'snapshot_date', 'ad_spend_total', 'operational_expense_total'])
            ->get();

        foreach ($snapshots as $snap) {
            $agg = DB::table('orders')
                ->whereNull('deleted_at')
                ->where('team_id', $snap->team_id)
                ->where('order_date', $snap->snapshot_date)
                ->selectRaw("
                    COALESCE(SUM(CASE WHEN shipping_status = 'terkirim' THEN total_box ELSE 0 END), 0) as delivered_box,
                    COALESCE(SUM(CASE WHEN shipping_status NOT IN ('terkirim', 'return') THEN total_box ELSE 0 END), 0) as in_process_box,
                    COALESCE(SUM(CASE WHEN shipping_status = 'return' THEN total_box ELSE 0 END), 0) as return_box,
                    COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN shipping_cost ELSE 0 END), 0) as shipping_total,
                    COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN payment_fee_amount ELSE 0 END), 0) as cod_cc_fee_total,
                    COALESCE(SUM(CASE WHEN shipping_status != 'return' THEN promo_other_cost ELSE 0 END), 0) as promo_cost_total,
                    COALESCE(SUM(CASE WHEN shipping_status = 'return' THEN gross_profit ELSE 0 END), 0) as return_profit_raw,
                    COALESCE(SUM(gross_profit), 0) as gross_profit
                ")
                ->first();

            $grossProfit = round((float) ($agg->gross_profit ?? 0), 2);
            $adSpend = (float) ($snap->ad_spend_total ?? 0);
            $opEx = (float) ($snap->operational_expense_total ?? 0);
            $netAfterAds = round($grossProfit - $adSpend, 2);

            DB::table('daily_financial_snapshots')
                ->where('id', $snap->id)
                ->update([
                    'delivered_box' => round((float) ($agg->delivered_box ?? 0), 2),
                    'in_process_box' => round((float) ($agg->in_process_box ?? 0), 2),
                    'return_box' => round((float) ($agg->return_box ?? 0), 2),
                    'shipping_total' => round((float) ($agg->shipping_total ?? 0), 2),
                    'cod_cc_fee_total' => round((float) ($agg->cod_cc_fee_total ?? 0), 2),
                    'promo_cost_total' => round((float) ($agg->promo_cost_total ?? 0), 2),
                    'return_loss_total' => round(abs((float) ($agg->return_profit_raw ?? 0)), 2),
                    'gross_profit' => $grossProfit,
                    'net_profit_after_ads' => $netAfterAds,
                    'net_profit_final' => round($netAfterAds - $opEx, 2),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('daily_financial_snapshots', function (Blueprint $table) {
            $dropCols = array_values(array_filter(
                ['delivered_box', 'in_process_box', 'return_box'],
                fn (string $col) => Schema::hasColumn('daily_financial_snapshots', $col)
            ));
            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};

