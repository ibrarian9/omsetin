<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_platforms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->decimal('default_tax_percent', 5, 2)->default(11.00);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ad_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('ad_platform_id')->nullable()->constrained('ad_platforms')->nullOnDelete();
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

        Schema::create('ad_daily_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->date('metric_date')->index();
            $table->foreignId('ad_platform_id')->nullable()->constrained('ad_platforms')->nullOnDelete();
            $table->foreignId('advertiser_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('campaign_name', 150)->default('ALL');
            $table->decimal('planned_daily_budget', 15, 2)->default(0.00);
            $table->decimal('spend_before_tax', 15, 2)->default(0.00);
            $table->decimal('tax_percent', 5, 2)->default(11.00);
            $table->decimal('tax_amount', 15, 2)->default(0.00);
            $table->decimal('total_spend_with_tax', 15, 2)->default(0.00);
            $table->decimal('budget_variance', 15, 2)->default(0.00);
            $table->unsignedInteger('total_chats')->default(0);
            $table->decimal('cost_per_chat', 15, 2)->default(0.00);
            $table->foreignId('input_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_by_accounting_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'metric_date']);
        });

        Schema::create('operational_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->date('expense_date')->index();
            $table->enum('category', ['gaji_komisi_cs', 'packing_gudang', 'operasional_kantor', 'software_tools', 'pajak_admin', 'lainnya'])->default('lainnya');
            $table->string('description', 255);
            $table->decimal('amount', 15, 2)->default(0.00);
            $table->string('payment_source', 100)->nullable();
            $table->string('receipt_path', 255)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('daily_financial_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->date('snapshot_date')->index();
            $table->integer('total_orders')->default(0);
            $table->integer('delivered_orders')->default(0);
            $table->integer('return_orders')->default(0);
            $table->decimal('total_box', 10, 2)->default(0.00);
            $table->decimal('gross_revenue', 15, 2)->default(0.00);
            $table->decimal('cogs_total', 15, 2)->default(0.00);
            $table->decimal('shipping_total', 15, 2)->default(0.00);
            $table->decimal('cod_cc_fee_total', 15, 2)->default(0.00);
            $table->decimal('promo_cost_total', 15, 2)->default(0.00);
            $table->decimal('return_loss_total', 15, 2)->default(0.00);
            $table->decimal('gross_profit', 15, 2)->default(0.00);
            $table->decimal('planned_daily_budget_total', 15, 2)->default(0.00);
            $table->decimal('ad_spend_total', 15, 2)->default(0.00);
            $table->integer('total_chats')->default(0);
            $table->decimal('operational_expense_total', 15, 2)->default(0.00);
            $table->decimal('net_profit_after_ads', 15, 2)->default(0.00);
            $table->decimal('net_profit_final', 15, 2)->default(0.00);
            $table->timestamps();

            $table->unique(['team_id', 'snapshot_date'], 'team_snapshot_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_financial_snapshots');
        Schema::dropIfExists('operational_expenses');
        Schema::dropIfExists('ad_daily_metrics');
        Schema::dropIfExists('ad_budgets');
        Schema::dropIfExists('ad_platforms');
    }
};

