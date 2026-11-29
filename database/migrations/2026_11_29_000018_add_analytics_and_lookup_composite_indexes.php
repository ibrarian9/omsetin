<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['team_id', 'shipping_status', 'order_date'], 'orders_team_status_date_idx');
            $table->index(['team_id', 'deleted_at', 'advertiser_user_id', 'order_date'], 'orders_team_del_adv_date_idx');
        });

        Schema::table('operational_expenses', function (Blueprint $table) {
            $table->index(['team_id', 'expense_date'], 'op_expenses_team_date_idx');
        });

        Schema::table('ad_daily_metrics', function (Blueprint $table) {
            $table->index(['team_id', 'metric_date', 'ad_platform_id', 'advertiser_user_id'], 'ad_metrics_lookup_idx');
        });

        Schema::table('order_checklists', function (Blueprint $table) {
            $table->unique('order_id', 'order_checklists_order_unique');
        });
    }

    public function down(): void
    {
        Schema::table('order_checklists', function (Blueprint $table) {
            $table->dropUnique('order_checklists_order_unique');
        });

        Schema::table('ad_daily_metrics', function (Blueprint $table) {
            $table->dropIndex('ad_metrics_lookup_idx');
        });

        Schema::table('operational_expenses', function (Blueprint $table) {
            $table->dropIndex('op_expenses_team_date_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_team_del_adv_date_idx');
            $table->dropIndex('orders_team_status_date_idx');
        });
    }
};

