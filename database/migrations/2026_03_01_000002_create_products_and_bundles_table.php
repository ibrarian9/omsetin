<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 50)->unique();
            $table->string('name', 150);
            $table->enum('type', ['main', 'merchandise', 'packaging'])->default('main');
            $table->decimal('box_equivalent', 8, 2)->default(1.00);
            $table->decimal('base_selling_price', 15, 2)->default(0.00);
            $table->decimal('base_cogs_price', 15, 2)->default(0.00);
            $table->integer('current_stock')->default(0);
            $table->integer('min_stock_alert')->default(10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_bundles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->decimal('selling_price', 15, 2)->default(0.00);
            $table->decimal('cogs_price', 15, 2)->default(0.00);
            $table->decimal('total_box', 8, 2)->default(1.00);
            $table->decimal('default_promo_cost', 15, 2)->default(0.00);
            $table->foreignId('eligible_bonus_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_bundle_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_bundle_id')->constrained('product_bundles')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->integer('qty')->default(1);
            $table->timestamps();
        });

        Schema::create('product_price_histories', function (Blueprint $table) {
            $table->id();
            $table->string('priceable_type', 100);
            $table->unsignedBigInteger('priceable_id');
            $table->decimal('selling_price', 15, 2);
            $table->decimal('cogs_price', 15, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['priceable_type', 'priceable_id', 'effective_from'], 'price_hist_lookup_idx');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->enum('movement_type', ['restock', 'order_out', 'return_in', 'damage', 'adjustment']);
            $table->integer('quantity');
            $table->decimal('unit_cost', 15, 2)->default(0.00);
            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('product_price_histories');
        Schema::dropIfExists('product_bundle_items');
        Schema::dropIfExists('product_bundles');
        Schema::dropIfExists('products');
    }
};

