<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_daily_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->date('report_date');
            $table->foreignId('cs_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('incoming_chats')->default(0);
            $table->unsignedInteger('followup_chats')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('input_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['team_id', 'report_date', 'cs_user_id'], 'cs_daily_reports_team_date_cs_unique');
            $table->index(['team_id', 'report_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_daily_reports');
    }
};

