<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cs_google_contact_accounts')) {
            Schema::create('cs_google_contact_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('team_id')->constrained()->cascadeOnDelete();
                $table->foreignId('cs_user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->foreignId('connected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('google_sub', 191)->nullable();
                $table->string('google_email', 191);
                $table->string('google_name', 191)->nullable();
                $table->string('google_avatar', 500)->nullable();
                $table->text('access_token');
                $table->text('refresh_token')->nullable();
                $table->timestamp('token_expires_at')->nullable();
                $table->json('scopes_json')->nullable();

                // Auto-save & naming settings (default OFF; daily/weekly/minute intervals supported)
                $table->boolean('auto_sync_enabled')->default(false);
                $table->unsignedSmallInteger('auto_sync_interval_minutes')->default(1440);
                $table->boolean('only_promo_leads')->default(true);
                $table->boolean('reset_per_day')->default(true);
                $table->string('name_prefix', 16)->default('A');
                $table->unsignedInteger('start_counter')->default(1);
                $table->json('ignore_phones_json')->nullable();

                // Sync telemetry
                $table->timestamp('last_synced_at')->nullable();
                $table->string('last_sync_status', 32)->nullable();
                $table->string('last_sync_summary', 500)->nullable();
                $table->unsignedInteger('last_sync_saved_count')->default(0);
                $table->unsignedInteger('total_saved_contacts')->default(0);
                $table->text('last_error')->nullable();
                $table->timestamps();

                $table->index(['team_id', 'cs_user_id'], 'cs_gcontacts_team_cs_idx');
                $table->index(['auto_sync_enabled', 'last_synced_at'], 'cs_gcontacts_autosync_idx');
            });
        }

        if (! Schema::hasTable('cs_google_contact_sync_items')) {
            Schema::create('cs_google_contact_sync_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('cs_google_contact_account_id');
                $table->foreign('cs_google_contact_account_id', 'cs_gcontact_items_account_fk')
                    ->references('id')
                    ->on('cs_google_contact_accounts')
                    ->cascadeOnDelete();
                $table->foreignId('team_id')->constrained()->cascadeOnDelete();
                $table->foreignId('cs_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('cs_phone', 32)->nullable();
                $table->date('chat_date');
                $table->string('customer_phone', 32);
                $table->string('assigned_name', 120);
                $table->string('original_wa_name', 191)->nullable();
                $table->string('google_resource_name', 191)->nullable();
                $table->string('trigger_source', 32)->default('manual');
                $table->string('status', 24)->default('saved');
                $table->string('error_message', 500)->nullable();
                $table->timestamp('synced_at');
                $table->timestamps();

                $table->index(['cs_google_contact_account_id', 'customer_phone'], 'cs_gcontact_items_acct_phone_idx');
                $table->index(['cs_user_id', 'chat_date'], 'cs_gcontact_items_cs_date_idx');
                $table->index(['synced_at'], 'cs_gcontact_items_synced_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_google_contact_sync_items');
        Schema::dropIfExists('cs_google_contact_accounts');
    }
};
