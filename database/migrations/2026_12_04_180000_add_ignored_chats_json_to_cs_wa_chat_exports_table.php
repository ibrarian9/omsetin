<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs_wa_chat_exports', function (Blueprint $table) {
            $table->json('ignored_chats_json')->nullable()->after('unmatched_count');
        });
    }

    public function down(): void
    {
        Schema::table('cs_wa_chat_exports', function (Blueprint $table) {
            $table->dropColumn('ignored_chats_json');
        });
    }
};

