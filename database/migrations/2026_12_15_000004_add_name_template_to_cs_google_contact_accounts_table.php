<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cs_google_contact_accounts') && ! Schema::hasColumn('cs_google_contact_accounts', 'name_template')) {
            Schema::table('cs_google_contact_accounts', function (Blueprint $table) {
                $table->string('name_template', 80)
                    ->default('{PREFIX}{NO}-{D}{MMM}{YY}')
                    ->after('name_prefix');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cs_google_contact_accounts') && Schema::hasColumn('cs_google_contact_accounts', 'name_template')) {
            Schema::table('cs_google_contact_accounts', function (Blueprint $table) {
                $table->dropColumn('name_template');
            });
        }
    }
};

