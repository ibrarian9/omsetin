<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['team_id', 'reconciliation_status', 'order_date'], 'orders_team_recon_date_idx');
            $table->index(['team_id', 'jd_payout_status', 'shipping_status'], 'orders_team_jd_status_idx');
            $table->index(['team_id', 'deleted_at', 'order_date'], 'orders_team_deleted_date_idx');
        });

        Schema::table('ad_daily_metrics', function (Blueprint $table) {
            $table->index(['team_id', 'advertiser_user_id', 'metric_date'], 'ad_metrics_team_adv_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ad_daily_metrics', function (Blueprint $table) {
            $table->dropIndex('ad_metrics_team_adv_date_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_team_deleted_date_idx');
            $table->dropIndex('orders_team_jd_status_idx');
            $table->dropIndex('orders_team_recon_date_idx');
        });
    }
};
