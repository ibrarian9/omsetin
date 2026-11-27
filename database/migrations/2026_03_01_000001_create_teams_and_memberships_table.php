<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->foreignId('leader_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('min_members')->default(2);
            $table->unsignedTinyInteger('max_members')->default(10);
            $table->decimal('default_daily_ad_budget', 15, 2)->default(0.00);
            $table->decimal('monthly_revenue_target', 15, 2)->default(0.00);
            $table->decimal('monthly_box_target', 10, 2)->default(0.00);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('team_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('team_role', ['leader', 'cs', 'advertiser'])->default('cs');
            $table->unsignedInteger('daily_order_target')->default(0);
            $table->decimal('daily_box_target', 8, 2)->default(0.00);
            $table->date('joined_at')->nullable();
            $table->date('left_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['team_id', 'user_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_user');
        Schema::dropIfExists('teams');
    }
};

