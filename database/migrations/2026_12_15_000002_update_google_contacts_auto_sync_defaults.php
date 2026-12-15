<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cs_google_contact_accounts')) {
            Schema::table('cs_google_contact_accounts', function (Blueprint $table) {
                $table->boolean('auto_sync_enabled')->default(false)->change();
                $table->unsignedSmallInteger('auto_sync_interval_minutes')->default(1440)->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cs_google_contact_accounts')) {
            Schema::table('cs_google_contact_accounts', function (Blueprint $table) {
                $table->boolean('auto_sync_enabled')->default(true)->change();
                $table->unsignedSmallInteger('auto_sync_interval_minutes')->default(15)->change();
            });
        }
    }
};

