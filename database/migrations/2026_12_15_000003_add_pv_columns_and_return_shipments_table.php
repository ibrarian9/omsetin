<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'pv')) {
            Schema::table('products', function (Blueprint $table) {
                $table->unsignedInteger('pv')->default(0)->after('box_equivalent');
            });
        }

        if (Schema::hasTable('orders') && ! Schema::hasColumn('orders', 'total_pv')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->unsignedInteger('total_pv')->default(0)->after('total_box');
            });
        }

        if (Schema::hasTable('order_items')) {
            Schema::table('order_items', function (Blueprint $table) {
                if (! Schema::hasColumn('order_items', 'unit_pv')) {
                    $table->unsignedInteger('unit_pv')->default(0)->after('box_qty');
                }
                if (! Schema::hasColumn('order_items', 'subtotal_pv')) {
                    $table->unsignedInteger('subtotal_pv')->default(0)->after('unit_pv');
                }
            });
        }

        if (Schema::hasTable('daily_financial_snapshots') && ! Schema::hasColumn('daily_financial_snapshots', 'total_pv')) {
            Schema::table('daily_financial_snapshots', function (Blueprint $table) {
                $table->unsignedInteger('total_pv')->default(0)->after('return_box');
            });
        }

        if (! Schema::hasTable('return_shipments')) {
            Schema::create('return_shipments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('team_id')->constrained()->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->string('order_ref', 64)->nullable();
                $table->string('tracking_number', 100)->nullable();
                $table->date('order_date')->nullable();
                $table->date('return_reported_date');
                $table->unsignedSmallInteger('days_to_return')->nullable();
                $table->string('customer_name', 150);
                $table->string('product_label', 191);
                $table->decimal('whole_boxes', 8, 2)->default(0.00);
                $table->unsignedSmallInteger('sachets')->default(0);
                $table->decimal('total_box', 8, 2)->default(0.00);
                $table->foreignId('pic_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('pic_name', 120);
                $table->string('division', 60)->default('Advertiser');
                $table->string('closing_type', 10)->default('O');
                $table->decimal('shipping_cost', 12, 2)->default(0.00);
                $table->decimal('return_shipping_cost', 12, 2)->default(0.00);
                $table->decimal('profit_loss', 12, 2)->default(0.00);
                $table->string('return_reason', 100)->default('Lainnya');
                $table->string('return_status', 60)->default('belum_diproses');
                $table->text('notes')->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['team_id', 'return_reported_date'], 'ret_ship_team_date_idx');
                $table->index(['team_id', 'return_status'], 'ret_ship_team_status_idx');
                $table->index(['order_id'], 'ret_ship_order_idx');
                $table->index(['tracking_number'], 'ret_ship_resi_idx');
            });
        }

        // Backfill base product PV values based on Produkv2 reference
        $baseProductPv = [
            'DVN-BOX' => 265,
            'SGLOW-BOX' => 260,
            'NOVIA-BOX' => 260,
            'EROJAN-BOX' => 199,
            'COFFIY-BOX' => 171,
            'COFFIY-5S' => 93,
            'COFFIY-1S' => 26,
            'BIOLINGZHI-BTL' => 167,
            'MERCH-TUMBLER' => 0,
            'MERCH-SCARF' => 0,
        ];

        foreach ($baseProductPv as $sku => $pv) {
            DB::table('products')->where('sku', $sku)->where('pv', 0)->update(['pv' => $pv]);
        }

        // Backfill missing bundle PV from component products where null
        $bundles = DB::table('product_bundles')->whereNull('pv')->get(['id']);
        foreach ($bundles as $bundle) {
            $computedPv = (int) DB::table('product_bundle_items as pbi')
                ->join('products as p', 'p.id', '=', 'pbi.product_id')
                ->where('pbi.product_bundle_id', $bundle->id)
                ->selectRaw('COALESCE(SUM(pbi.qty * p.pv), 0) as total_pv')
                ->value('total_pv');

            if ($computedPv > 0) {
                DB::table('product_bundles')->where('id', $bundle->id)->update(['pv' => $computedPv]);
            }
        }

        // Backfill order_items & orders PV for existing orders
        $bundlePvMap = DB::table('product_bundles')->pluck('pv', 'id')->map(fn ($v) => (int) ($v ?? 0))->all();
        $productPvMap = DB::table('products')->pluck('pv', 'id')->map(fn ($v) => (int) ($v ?? 0))->all();

        $orderPvTotals = [];
        DB::table('order_items')
            ->orderBy('id')
            ->chunkById(500, function ($items) use ($bundlePvMap, $productPvMap, &$orderPvTotals) {
                foreach ($items as $item) {
                    $qty = max(1, (int) ($item->qty ?? 1));
                    $unitPv = $item->product_bundle_id && isset($bundlePvMap[$item->product_bundle_id])
                        ? (int) $bundlePvMap[$item->product_bundle_id]
                        : (int) ($productPvMap[$item->product_id] ?? 0);
                    $subtotalPv = $unitPv * $qty;

                    if ((int) $item->unit_pv !== $unitPv || (int) $item->subtotal_pv !== $subtotalPv) {
                        DB::table('order_items')->where('id', $item->id)->update([
                            'unit_pv' => $unitPv,
                            'subtotal_pv' => $subtotalPv,
                        ]);
                    }

                    $orderPvTotals[$item->order_id] = ($orderPvTotals[$item->order_id] ?? 0) + $subtotalPv;
                }
            });

        foreach ($orderPvTotals as $orderId => $totalPv) {
            DB::table('orders')->where('id', $orderId)->update(['total_pv' => $totalPv]);
        }

        // Backfill daily_financial_snapshots.total_pv (excluding returned orders)
        $snapshots = DB::table('daily_financial_snapshots')->get(['id', 'team_id', 'snapshot_date']);
        foreach ($snapshots as $snap) {
            $snapPv = (int) DB::table('orders')
                ->whereNull('deleted_at')
                ->where('team_id', $snap->team_id)
                ->where('order_date', $snap->snapshot_date)
                ->where('shipping_status', '!=', 'return')
                ->sum('total_pv');

            DB::table('daily_financial_snapshots')->where('id', $snap->id)->update(['total_pv' => $snapPv]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('return_shipments');

        if (Schema::hasTable('daily_financial_snapshots') && Schema::hasColumn('daily_financial_snapshots', 'total_pv')) {
            Schema::table('daily_financial_snapshots', function (Blueprint $table) {
                $table->dropColumn('total_pv');
            });
        }

        if (Schema::hasTable('order_items')) {
            Schema::table('order_items', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['unit_pv', 'subtotal_pv'],
                    fn (string $c) => Schema::hasColumn('order_items', $c)
                ));
                if (! empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'total_pv')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('total_pv');
            });
        }

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'pv')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('pv');
            });
        }
    }
};

