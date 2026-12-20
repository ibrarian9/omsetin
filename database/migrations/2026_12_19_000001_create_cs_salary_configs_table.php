<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_salary_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('scope_key', 64);
            $table->decimal('flat_salary', 14, 2)->default(1500000);
            $table->decimal('commission_per_box', 12, 2)->default(15000);
            $table->decimal('bonus_amount', 14, 2)->default(500000);
            $table->decimal('bonus_box_step', 10, 2)->default(50);
            $table->string('box_basis', 40)->default('active_minus_prev_return');
            $table->boolean('allow_negative_box')->default(false);
            $table->decimal('custom_adjustment', 14, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['team_id', 'scope_key'], 'cs_salary_configs_team_scope_unique');
            $table->index(['team_id', 'user_id'], 'cs_salary_configs_team_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_salary_configs');
    }
};

