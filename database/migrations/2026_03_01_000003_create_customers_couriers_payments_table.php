<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('phone_normalized', 50)->index();
            $table->string('secondary_phone', 25)->nullable();
            $table->unsignedTinyInteger('age')->nullable();
            $table->text('address_detail')->nullable();
            $table->string('subdistrict', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('postal_code', 10)->nullable();
            $table->string('first_lead_source', 100)->nullable();
            $table->foreignId('owned_by_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->unsignedInteger('total_orders_count')->default(0);
            $table->timestamps();
        });

        Schema::create('couriers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->string('tracking_url_template', 255)->nullable();
            $table->decimal('default_return_shipping_multiplier', 4, 2)->default(2.00);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->decimal('fee_percent', 6, 4)->default(0.0000);
            $table->decimal('tax_on_fee_percent', 6, 4)->default(0.0000);
            $table->boolean('requires_payout_reconciliation')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('couriers');
        Schema::dropIfExists('customers');
    }
};
