<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('order_number', 40)->unique();
            $table->date('order_date')->index();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('cs_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('closing_type', ['O', 'F', 'R', 'F_DB', 'R_DB'])->default('O');
            $table->string('lead_source_code', 100)->nullable();
            $table->foreignId('courier_id')->constrained('couriers')->cascadeOnDelete();
            $table->string('tracking_number', 100)->nullable()->index();
            $table->enum('shipping_status', ['dalam_proses', 'terkirim', 'return', 'bermasalah', 'proses_cair'])->default('dalam_proses')->index();
            $table->string('shipping_notes', 255)->nullable();
            $table->date('delivered_date')->nullable();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->cascadeOnDelete();
            $table->decimal('gross_revenue', 15, 2)->default(0.00);
            $table->decimal('cogs_total', 15, 2)->default(0.00);
            $table->decimal('shipping_cost', 15, 2)->default(0.00);
            $table->decimal('payment_fee_amount', 15, 2)->default(0.00);
            $table->decimal('promo_other_cost', 15, 2)->default(0.00);
            $table->decimal('total_box', 8, 2)->default(0.00);
            $table->decimal('gross_profit', 15, 2)->default(0.00);
            $table->decimal('pending_payout_amount', 15, 2)->default(0.00);
            $table->enum('reconciliation_status', ['unreconciled', 'matched', 'discrepancy'])->default('unreconciled');
            $table->decimal('reconciliation_diff', 15, 2)->default(0.00);
            $table->text('reconciliation_notes')->nullable();
            $table->dateTime('verified_by_accounting_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['team_id', 'order_date']);
            $table->index(['team_id', 'cs_user_id', 'order_date']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('product_bundle_id')->nullable()->constrained('product_bundles')->nullOnDelete();
            $table->string('item_label', 150);
            $table->integer('qty')->default(1);
            $table->decimal('box_qty', 8, 2)->default(0.00);
            $table->decimal('unit_selling_price', 15, 2)->default(0.00);
            $table->decimal('unit_cogs_price', 15, 2)->default(0.00);
            $table->decimal('subtotal_revenue', 15, 2)->default(0.00);
            $table->decimal('subtotal_cogs', 15, 2)->default(0.00);
            $table->timestamps();
        });

        Schema::create('order_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete()->unique();
            $table->dateTime('resi_sent_at')->nullable();
            $table->dateTime('delivered_to_cust_at')->nullable();
            $table->dateTime('delivered_in_app_at')->nullable();
            $table->dateTime('fu_week_1_at')->nullable();
            $table->dateTime('fu_week_2_at')->nullable();
            $table->dateTime('fu_week_3_at')->nullable();
            $table->dateTime('fu_week_4_at')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('fu_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('bonus_shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->integer('quantity')->default(1);
            $table->string('tracking_number', 100)->nullable();
            $table->string('external_ref_id', 100)->nullable();
            $table->text('shipping_address')->nullable();
            $table->enum('status', ['pending', 'packed', 'shipped', 'delivered'])->default('pending');
            $table->decimal('unit_cost', 15, 2)->default(0.00);
            $table->dateTime('shipped_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bonus_shipments');
        Schema::dropIfExists('order_checklists');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};

