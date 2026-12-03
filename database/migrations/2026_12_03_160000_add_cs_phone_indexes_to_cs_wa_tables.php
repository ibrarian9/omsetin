<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs_wa_chat_leads', function (Blueprint $table) {
            $table->index(
                ['team_id', 'cs_user_id', 'export_date', 'cs_phone', 'customer_phone'],
                'cs_wa_leads_team_cs_date_phone_idx'
            );
            $table->index(['team_id', 'cs_phone', 'export_date'], 'cs_wa_leads_team_phone_date_idx');
        });

        Schema::table('cs_wa_chat_exports', function (Blueprint $table) {
            $table->index(['team_id', 'cs_phone', 'export_date'], 'cs_wa_exports_team_phone_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('cs_wa_chat_leads', function (Blueprint $table) {
            $table->dropIndex('cs_wa_leads_team_cs_date_phone_idx');
            $table->dropIndex('cs_wa_leads_team_phone_date_idx');
        });

        Schema::table('cs_wa_chat_exports', function (Blueprint $table) {
            $table->dropIndex('cs_wa_exports_team_phone_date_idx');
        });
    }
};

