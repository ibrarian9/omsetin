<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'junior_dealer_cogs')) {
                $table->decimal('junior_dealer_cogs', 15, 2)->default(0.00)->after('base_cogs_price');
            }
            if (!Schema::hasColumn('products', 'entry_dealer_cogs')) {
                $table->decimal('entry_dealer_cogs', 15, 2)->default(0.00)->after('junior_dealer_cogs');
            }
        });

        Schema::table('product_bundles', function (Blueprint $table) {
            if (!Schema::hasColumn('product_bundles', 'pv')) {
                $table->integer('pv')->nullable()->after('total_box');
            }
            if (!Schema::hasColumn('product_bundles', 'junior_dealer_cogs')) {
                $table->decimal('junior_dealer_cogs', 15, 2)->default(0.00)->after('cogs_price');
            }
            if (!Schema::hasColumn('product_bundles', 'entry_dealer_cogs')) {
                $table->decimal('entry_dealer_cogs', 15, 2)->default(0.00)->after('junior_dealer_cogs');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'cogs_tier')) {
                $table->string('cogs_tier', 30)->nullable()->after('cogs_total');
            }
        });

        Schema::table('ad_platforms', function (Blueprint $table) {
            $table->decimal('default_tax_percent', 5, 2)->default(1.00)->change();
        });
        DB::table('ad_platforms')->update(['default_tax_percent' => 1.00]);

        Schema::table('ad_daily_metrics', function (Blueprint $table) {
            $table->decimal('tax_percent', 5, 2)->default(1.00)->change();
            $dropCols = array_values(array_filter([
                Schema::hasColumn('ad_daily_metrics', 'planned_daily_budget') ? 'planned_daily_budget' : null,
                Schema::hasColumn('ad_daily_metrics', 'budget_variance') ? 'budget_variance' : null,
            ]));
            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });

        Schema::table('daily_financial_snapshots', function (Blueprint $table) {
            if (Schema::hasColumn('daily_financial_snapshots', 'planned_daily_budget_total')) {
                $table->dropColumn('planned_daily_budget_total');
            }
        });

        Schema::table('teams', function (Blueprint $table) {
            if (Schema::hasColumn('teams', 'default_daily_ad_budget')) {
                $table->dropColumn('default_daily_ad_budget');
            }
        });

        Schema::table('team_user', function (Blueprint $table) {
            if (Schema::hasColumn('team_user', 'default_daily_ad_budget')) {
                $table->dropColumn('default_daily_ad_budget');
            }
        });

        Schema::dropIfExists('ad_budgets');
    }

    public function down(): void
    {
        if (!Schema::hasTable('ad_budgets')) {
            Schema::create('ad_budgets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
                $table->foreignId('ad_platform_id')->nullable()->constrained('ad_platforms')->nullOnDelete();
                $table->foreignId('advertiser_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedSmallInteger('period_year');
                $table->unsignedTinyInteger('period_month');
                $table->decimal('planned_monthly_budget', 15, 2)->default(0.00);
                $table->decimal('default_daily_budget', 15, 2)->default(0.00);
                $table->decimal('target_cpl', 15, 2)->nullable();
                $table->decimal('target_roas', 6, 2)->nullable();
                $table->unsignedTinyInteger('alert_threshold_percent')->default(80);
                $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->timestamps();
                $table->index(['team_id', 'period_year', 'period_month']);
            });
        }

        Schema::table('team_user', function (Blueprint $table) {
            $table->decimal('default_daily_ad_budget', 15, 2)->default(0.00)->after('daily_box_target');
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->decimal('default_daily_ad_budget', 15, 2)->default(0.00)->after('max_members');
        });

        Schema::table('daily_financial_snapshots', function (Blueprint $table) {
            $table->decimal('planned_daily_budget_total', 15, 2)->default(0.00)->after('gross_profit');
        });

        Schema::table('ad_daily_metrics', function (Blueprint $table) {
            $table->decimal('planned_daily_budget', 15, 2)->default(0.00)->after('campaign_name');
            $table->decimal('budget_variance', 15, 2)->default(0.00)->after('total_spend_with_tax');
            $table->decimal('tax_percent', 5, 2)->default(11.00)->change();
        });

        Schema::table('ad_platforms', function (Blueprint $table) {
            $table->decimal('default_tax_percent', 5, 2)->default(11.00)->change();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('cogs_tier');
        });

        Schema::table('product_bundles', function (Blueprint $table) {
            $table->dropColumn(['pv', 'junior_dealer_cogs', 'entry_dealer_cogs']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['junior_dealer_cogs', 'entry_dealer_cogs']);
        });
    }
};

