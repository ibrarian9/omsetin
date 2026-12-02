<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_whatsapp_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('cs_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('session_key', 64)->unique();
            $table->string('cs_phone', 30)->nullable();
            $table->string('cs_wa_name', 120)->nullable();
            $table->string('status', 30)->default('disconnected');
            $table->timestamp('last_connected_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->unique('cs_user_id', 'cs_wa_sessions_cs_user_unique');
            $table->index(['team_id', 'status'], 'cs_wa_sessions_team_status_idx');
        });

        Schema::create('cs_wa_chat_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('cs_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cs_whatsapp_session_id')->nullable()->constrained('cs_whatsapp_sessions')->nullOnDelete();
            $table->date('export_date');
            $table->string('cs_phone', 30)->nullable();
            $table->string('source_type', 30)->default('wa_bridge');
            $table->string('original_filename', 180)->nullable();
            $table->string('txt_storage_path', 255)->nullable();
            $table->unsignedInteger('total_chats_in_txt')->default(0);
            $table->unsignedInteger('matched_id_count')->default(0);
            $table->unsignedInteger('unmatched_count')->default(0);
            $table->string('analysis_source', 40)->nullable();
            $table->string('ai_model_used', 120)->nullable();
            $table->string('ai_error', 500)->nullable();
            $table->timestamp('analyzed_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'export_date', 'cs_user_id'], 'cs_wa_exports_team_date_cs_idx');
        });

        Schema::create('cs_wa_chat_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('export_id')->constrained('cs_wa_chat_exports')->cascadeOnDelete();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('cs_user_id')->constrained('users')->cascadeOnDelete();
            $table->date('export_date');
            $table->string('lead_code', 40)->nullable();
            $table->boolean('has_lead_code')->default(false);
            $table->string('customer_phone', 30)->nullable();
            $table->string('customer_phone_raw', 60)->nullable();
            $table->string('customer_name', 120)->nullable();
            $table->string('cs_phone', 30)->nullable();
            $table->string('first_message_time', 20)->nullable();
            $table->string('top_snippet', 300)->nullable();
            $table->string('extraction_source', 30)->default('ai');
            $table->timestamps();

            $table->index(['team_id', 'export_date', 'cs_user_id'], 'cs_wa_leads_team_date_cs_idx');
            $table->index(['export_date', 'lead_code'], 'cs_wa_leads_date_code_idx');
            $table->index(['team_id', 'export_date', 'has_lead_code'], 'cs_wa_leads_team_date_matched_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_wa_chat_leads');
        Schema::dropIfExists('cs_wa_chat_exports');
        Schema::dropIfExists('cs_whatsapp_sessions');
    }
};

