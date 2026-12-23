<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_user', function (Blueprint $table) {
            $table->index(['user_id', 'is_active'], 'team_user_user_active_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index(['team_id', 'deleted_at', 'order_date', 'id'], 'orders_team_del_date_id_idx');
            $table->index(['team_id', 'deleted_at', 'cs_user_id', 'order_date'], 'orders_team_del_cs_date_idx');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->index(['product_bundle_id'], 'order_items_bundle_idx');
            $table->index(['product_id'], 'order_items_product_idx');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->index(['owned_by_team_id', 'phone_normalized'], 'customers_team_phone_idx');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_team_phone_idx');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('order_items_product_idx');
            $table->dropIndex('order_items_bundle_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_team_del_cs_date_idx');
            $table->dropIndex('orders_team_del_date_id_idx');
        });

        Schema::table('team_user', function (Blueprint $table) {
            $table->dropIndex('team_user_user_active_idx');
        });
    }
};

