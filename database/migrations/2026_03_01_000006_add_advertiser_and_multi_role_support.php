<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('team_user', function (Blueprint $table) {
            $table->boolean('is_advertiser')->default(false)->after('team_role');
            $table->boolean('is_cs')->default(false)->after('is_advertiser');
            $table->decimal('default_daily_ad_budget', 15, 2)->default(0.00)->after('daily_box_target');
            $table->string('handling_mode', 30)->nullable()->after('default_daily_ad_budget'); // shared_cs, dedicated_cs, self_cs
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('advertiser_user_id')->nullable()->after('cs_user_id')->constrained('users')->nullOnDelete();
            $table->index(['team_id', 'advertiser_user_id', 'order_date'], 'orders_team_adv_date_idx');
        });

        Schema::table('ad_budgets', function (Blueprint $table) {
            $table->foreignId('advertiser_user_id')->nullable()->after('ad_platform_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ad_budgets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('advertiser_user_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_team_adv_date_idx');
            $table->dropConstrainedForeignId('advertiser_user_id');
        });

        Schema::table('team_user', function (Blueprint $table) {
            $table->dropColumn(['is_advertiser', 'is_cs', 'default_daily_ad_budget', 'handling_mode']);
        });
    }
};

